<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Core\Http\HttpException;
use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Modules\Audit\AuditAction;
use App\Modules\Audit\AuditLog;
use App\Modules\Users\User;
use App\Shared\Auth\Authorizer;
use App\Shared\Enums\Permission;
use App\Shared\Enums\TypeLead;

/**
 * Attribution automatique des demandes et gestion des règles (Super Admin).
 */
final class AssignmentService
{
    public function __construct(
        private readonly AssignmentRepository $rules,
        private readonly Validator $validator,
        private readonly AuditLog $audit,
    ) {}

    /**
     * Commercial à qui attribuer une nouvelle demande, selon la première règle active qui correspond.
     * À appeler dans une transaction (les règles du site sont verrouillées). Null : personne, la demande reste « Nouveau ».
     *
     * @return array{id: string, nom: string}|null
     */
    public function pickAssignee(string $siteId, TypeLead $type, ?string $agence): ?array
    {
        $commercials = $this->rules->commercialsForSite($siteId);

        if ($commercials === []) {
            return null;
        }

        foreach ($this->rules->activeForSiteForUpdate($siteId) as $rule) {
            if ($rule->type !== null && $rule->type !== $type) {
                continue;
            }

            if ($rule->agence !== null && mb_strtolower(trim($rule->agence)) !== mb_strtolower(trim((string) $agence))) {
                continue;
            }

            if ($rule->mode === ModeAttribution::Fixe) {
                foreach ($commercials as $commercial) {
                    if ($commercial['id'] === $rule->userId) {
                        return $commercial;
                    }
                }

                continue; // commercial désactivé ou retiré du site : règle suivante
            }

            $next = self::nextInTurn($commercials, $rule->dernierUserId);
            $this->rules->rememberLast($rule->id, $next['id']);

            return $next;
        }

        return null;
    }

    /**
     * Commercial suivant dans l'ordre du tourniquet (le premier si le précédent a disparu).
     *
     * @param non-empty-list<array{id: string, nom: string}> $commercials
     *
     * @return array{id: string, nom: string}
     */
    public static function nextInTurn(array $commercials, ?string $lastId): array
    {
        foreach ($commercials as $index => $commercial) {
            if ($commercial['id'] === $lastId) {
                return $commercials[($index + 1) % count($commercials)];
            }
        }

        return $commercials[0];
    }

    /**
     * @return list<AssignmentRule>
     */
    public function list(User $user): array
    {
        Authorizer::require($user, Permission::LeadsAssign);

        return $this->rules->all($user->visibleSiteIds());
    }

    /**
     * @return list<array{id: string, nom: string, sites: list<string>}>
     */
    public function commercials(User $user): array
    {
        return $this->rules->commercials($user->visibleSiteIds());
    }

    /**
     * @param array<string, mixed> $input
     */
    public function create(User $user, array $input): string
    {
        Authorizer::require($user, Permission::LeadsAssign);
        $data = $this->validator->validate($input, [
            'site' => ['required', 'uuid'],
            'type' => ['nullable', 'enum:' . TypeLead::class],
            'agence' => ['nullable', 'string', 'max:120'],
            'mode' => ['required', 'enum:' . ModeAttribution::class],
            'commercial' => ['nullable', 'uuid'],
            'priorite' => ['nullable', 'int', 'min:1', 'max:999'],
        ]);

        /** @var string $siteId */
        $siteId = $data['site'];

        if (!$user->canAccessSite($siteId)) {
            throw new ValidationException(['site' => 'Site inconnu.']);
        }

        /** @var ModeAttribution $mode */
        $mode = $data['mode'];
        $commercialId = is_string($data['commercial']) ? $data['commercial'] : null;

        if ($mode === ModeAttribution::Fixe) {
            $ids = array_column($this->rules->commercialsForSite($siteId), 'id');

            if ($commercialId === null || !in_array($commercialId, $ids, true)) {
                throw new ValidationException(['commercial' => 'Choisis un commercial actif rattaché à ce site.']);
            }
        } else {
            $commercialId = null;
        }

        $type = $data['type'] instanceof TypeLead ? $data['type']->value : null;
        $id = $this->rules->create($siteId, $type, $data['agence'], $mode, $commercialId, is_int($data['priorite']) ? $data['priorite'] : 100);

        $this->audit->record($user->id, AuditAction::RegleAttributionModifiee, 'regle_attribution', $id, contexte: [
            'operation' => 'creation',
            'mode' => $mode->value,
            'type' => $type,
        ]);

        return $id;
    }

    public function toggle(User $user, string $id): void
    {
        $rule = $this->ruleFor($user, $id);
        $this->rules->setActive($id, !$rule->actif);
        $this->audit->record($user->id, AuditAction::RegleAttributionModifiee, 'regle_attribution', $id, contexte: [
            'operation' => $rule->actif ? 'desactivation' : 'activation',
        ]);
    }

    public function delete(User $user, string $id): void
    {
        $this->ruleFor($user, $id);
        $this->rules->delete($id);
        $this->audit->record($user->id, AuditAction::RegleAttributionModifiee, 'regle_attribution', $id, contexte: [
            'operation' => 'suppression',
        ]);
    }

    private function ruleFor(User $user, string $id): AssignmentRule
    {
        Authorizer::require($user, Permission::LeadsAssign);
        $rule = $this->rules->find($id);

        if ($rule === null || !$user->canAccessSite($rule->siteId)) {
            throw HttpException::notFound('Règle introuvable.');
        }

        return $rule;
    }
}
