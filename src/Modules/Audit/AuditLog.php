<?php

declare(strict_types=1);

namespace App\Modules\Audit;

use App\Core\Logger;
use Throwable;

/**
 * Écrit une ligne dans le journal d'audit. Jamais de mot de passe, jeton, secret, code, e-mail ni téléphone :
 * les clés suspectes du contexte sont supprimées et les valeurs sont masquées (Logger::redact).
 *
 * Une panne du journal ne doit pas bloquer l'action de l'utilisateur : l'erreur part dans le journal fichier.
 */
final class AuditLog
{
    /** Clés de contexte refusées (sous-chaînes, sans tenir compte de la casse). */
    private const string FORBIDDEN_KEYS = '/pass|token|jeton|secret|code|otp|email|e-mail|mail|telephone|phone|cle|key/i';
    private const int MAX_VALUE_LENGTH = 200;

    public function __construct(
        private readonly AuditRepository $repository,
        private readonly AuditContext $context,
        private readonly Logger $logger,
    ) {}

    /**
     * @param array<string, mixed> $contexte informations utiles à l'enquête (identifiants, anciennes / nouvelles valeurs)
     */
    public function record(
        ?string $userId,
        AuditAction $action,
        ?string $ressourceType = null,
        ?string $ressourceId = null,
        AuditResultat $resultat = AuditResultat::Succes,
        array $contexte = [],
    ): void {
        $clean = self::sanitize($contexte);

        if ($this->context->console) {
            $clean['via'] = 'console';
        }

        try {
            $this->repository->insert([
                'user_id' => $userId,
                'action' => $action->value,
                'ressource_type' => $ressourceType,
                'ressource_id' => $ressourceId,
                'resultat' => $resultat->value,
                'ip' => $this->context->ip,
                'user_agent' => $this->context->userAgent,
                'contexte' => $clean === [] ? null : json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ]);
        } catch (Throwable $exception) {
            $this->logger->error('Journal d\'audit indisponible', ['action' => $action->value, 'erreur' => $exception->getMessage()]);
        }
    }

    /**
     * Retire les clés sensibles, masque e-mails et téléphones, coupe les valeurs longues (2 niveaux au plus).
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<string, mixed>
     */
    public static function sanitize(array $data, int $depth = 0): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            $key = (string) $key;

            if (preg_match(self::FORBIDDEN_KEYS, $key) === 1) {
                continue;
            }

            $clean[$key] = match (true) {
                is_array($value) => $depth >= 1 ? '[…]' : self::sanitize($value, $depth + 1),
                is_bool($value), is_int($value), is_float($value), $value === null => $value,
                is_scalar($value) => mb_substr(Logger::redact((string) $value), 0, self::MAX_VALUE_LENGTH),
                $value instanceof \BackedEnum => $value->value,
                default => '[objet]',
            };
        }

        return $clean;
    }
}
