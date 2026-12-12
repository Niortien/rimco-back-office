<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Database;
use App\Core\Http\HttpException;
use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Modules\Audit\AuditAction;
use App\Modules\Audit\AuditLog;
use App\Modules\Sites\SiteRepository;
use App\Shared\Auth\Authorizer;
use App\Shared\Enums\Permission;
use App\Shared\Enums\Role;

/**
 * Gestion des comptes par un Super Admin : invitation, rôle, sites, activation, liens de réinitialisation, MFA.
 * Chaque méthode vérifie la permission users.manage (en plus de la route) et écrit dans le journal d'audit.
 *
 * Garde-fous : on ne modifie pas son propre rôle ni ne se désactive soi-même ; le dernier Super Admin actif
 * ne peut être ni rétrogradé ni désactivé (sinon plus personne ne pourrait gérer les accès).
 */
final class UserAdminService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly UserTokenRepository $tokens,
        private readonly SiteRepository $sites,
        private readonly Validator $validator,
        private readonly AuditLog $audit,
        private readonly AuthService $auth,
        private readonly Database $db,
    ) {}

    /**
     * @return list<UserSummary>
     */
    public function list(User $actor): array
    {
        Authorizer::require($actor, Permission::UsersManage);

        return $this->users->listForAdmin();
    }

    public function find(User $actor, string $id): UserSummary
    {
        Authorizer::require($actor, Permission::UsersManage);

        return $this->users->findSummary($id) ?? throw HttpException::notFound('Utilisateur introuvable.');
    }

    /**
     * @param array<string, mixed> $input email, nom, role, sites[]
     *
     * @return array{id: string, token: string} le jeton en clair n'est retourné qu'ici (affiché une fois)
     */
    public function invite(User $actor, array $input): array
    {
        Authorizer::require($actor, Permission::UsersManage);
        $data = $this->validator->validate($input, UserSchema::invite());

        /** @var Role $role */
        $role = $data['role'];
        $siteIds = $this->validSiteIds($role, $data['sites'] ?? []);

        if ($this->users->emailExists((string) $data['email'])) {
            throw new ValidationException(['email' => 'Un compte existe déjà avec cet e-mail.']);
        }

        $result = $this->db->transaction(function () use ($actor, $data, $role, $siteIds): array {
            $id = $this->users->createInvited((string) $data['email'], (string) $data['nom'], $role, $siteIds, $actor->id);

            return ['id' => $id, 'token' => $this->tokens->issue($id, TokenType::Invitation, $actor->id)];
        });

        $this->audit->record($actor->id, AuditAction::UtilisateurInvite, 'user', $result['id'], contexte: [
            'role' => $role->value,
            'sites' => count($siteIds),
        ]);

        return $result;
    }

    /**
     * Nouveau lien d'invitation (l'ancien ne marche plus). Seulement pour un compte qui n'a pas encore de mot de passe.
     */
    public function reinvite(User $actor, string $id): string
    {
        $target = $this->find($actor, $id);

        if (!$target->invitationEnAttente || !$target->actif) {
            throw HttpException::conflict('Ce compte a déjà accepté son invitation : crée plutôt un lien de réinitialisation.');
        }

        $token = $this->tokens->issue($id, TokenType::Invitation, $actor->id);
        $this->audit->record($actor->id, AuditAction::UtilisateurInvite, 'user', $id, contexte: ['nouveau_lien' => true]);

        return $token;
    }

    public function changeRole(User $actor, string $id, mixed $role): void
    {
        $target = $this->find($actor, $id);
        $newRole = $role instanceof Role ? $role : Role::tryFrom(is_string($role) ? $role : '');

        if ($newRole === null) {
            throw new ValidationException(['role' => 'Rôle inconnu.']);
        }

        if ($target->id === $actor->id) {
            throw HttpException::forbidden('Tu ne peux pas modifier ton propre rôle : demande à un autre Super Admin.');
        }

        if ($newRole === $target->role) {
            return;
        }

        $this->assertNotLastSuperAdmin($target, 'rétrograder');
        $this->users->updateRole($id, $newRole);
        $this->audit->record($actor->id, AuditAction::RoleModifie, 'user', $id, contexte: [
            'ancien' => $target->role->value,
            'nouveau' => $newRole->value,
        ]);
    }

    /**
     * @param mixed $siteIds liste d'identifiants de sites
     */
    public function changeSites(User $actor, string $id, mixed $siteIds): void
    {
        $target = $this->find($actor, $id);
        $data = $this->validator->validate(['sites' => $siteIds === [] ? null : $siteIds], ['sites' => ['nullable', 'uuids']]);
        $ids = $this->validSiteIds($target->role, $data['sites'] ?? []);

        $this->users->updateSites($id, $ids);
        $this->audit->record($actor->id, AuditAction::SitesModifies, 'user', $id, contexte: [
            'avant' => count($target->siteIds),
            'apres' => count($ids),
            'ajoutes' => array_values(array_diff($ids, $target->siteIds)),
            'retires' => array_values(array_diff($target->siteIds, $ids)),
        ]);
    }

    public function setActive(User $actor, string $id, bool $actif): void
    {
        $target = $this->find($actor, $id);

        if ($target->id === $actor->id) {
            throw HttpException::forbidden('Tu ne peux pas désactiver ton propre compte.');
        }

        if ($target->actif === $actif) {
            return;
        }

        if (!$actif) {
            $this->assertNotLastSuperAdmin($target, 'désactiver');
        }

        // Un compte désactivé ne passe plus AuthMiddleware : ses sessions ouvertes tombent à la requête suivante.
        $this->users->setActive($id, $actif);
        $this->audit->record($actor->id, $actif ? AuditAction::UtilisateurActive : AuditAction::UtilisateurDesactive, 'user', $id);
    }

    /**
     * Lien de réinitialisation du mot de passe (2 h), à transmettre à la personne par un canal sûr.
     */
    public function createResetLink(User $actor, string $id): string
    {
        $target = $this->find($actor, $id);

        if (!$target->actif || $target->invitationEnAttente) {
            throw HttpException::conflict('Compte désactivé ou invitation non acceptée : pas de réinitialisation possible.');
        }

        $token = $this->tokens->issue($id, TokenType::Reinitialisation, $actor->id);
        $this->audit->record($actor->id, AuditAction::LienReinitialisationCree, 'user', $id);

        return $token;
    }

    /**
     * Retire la double authentification (téléphone perdu). La personne devra la reconfigurer à la connexion
     * suivante si son rôle l'exige.
     */
    public function resetMfa(User $actor, string $id): void
    {
        $target = $this->find($actor, $id);

        if ($target->id === $actor->id) {
            throw HttpException::forbidden('Demande à un autre Super Admin de réinitialiser ta double authentification.');
        }

        $this->users->resetMfa($id);
        $this->audit->record($actor->id, AuditAction::MfaReinitialisee, 'user', $id);
    }

    // ---- Côté personne invitée (pas de session) ---------------------------------------------------------------------

    /**
     * Accepte une invitation ou une réinitialisation : choisit le mot de passe et consomme le jeton.
     *
     * @param array<string, mixed> $input password, password_confirmation
     */
    public function redeem(string $token, TokenType $type, array $input): string
    {
        $userId = $this->tokens->findUserId($token, $type) ?? throw HttpException::notFound('Lien invalide ou expiré.');

        $this->db->transaction(function () use ($token, $type, $userId, $input): void {
            if (!$this->tokens->consume($token, $type)) {
                throw HttpException::notFound('Lien invalide ou expiré.');
            }

            $this->auth->setPassword($userId, $input);
        });

        $this->audit->record(
            $userId,
            $type === TokenType::Invitation ? AuditAction::InvitationAcceptee : AuditAction::MotDePasseModifie,
            'user',
            $userId,
            contexte: ['via' => $type === TokenType::Invitation ? 'invitation' : 'lien de réinitialisation'],
        );

        return $userId;
    }

    /**
     * Un Super Admin voit tous les sites sans attribution : ses sites sont ignorés (liste vide).
     *
     * @param mixed $requested
     *
     * @return list<string>
     */
    private function validSiteIds(Role $role, mixed $requested): array
    {
        if ($role->seesAllSites() || !is_array($requested)) {
            return [];
        }

        $known = array_map(static fn($site): string => $site->id, $this->sites->all());
        $ids = array_values(array_unique(array_filter($requested, 'is_string')));
        $unknown = array_diff($ids, $known);

        if ($unknown !== []) {
            throw new ValidationException(['sites' => 'Site inconnu.']);
        }

        return $ids;
    }

    private function assertNotLastSuperAdmin(UserSummary $target, string $verbe): void
    {
        if ($target->role === Role::SuperAdmin && $target->actif && !$target->invitationEnAttente && $this->users->countActiveSuperAdmins() <= 1) {
            throw HttpException::conflict(sprintf('Impossible de %s le dernier Super Admin actif : invite d\'abord un autre Super Admin.', $verbe));
        }
    }
}
