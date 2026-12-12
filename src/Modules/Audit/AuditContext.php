<?php

declare(strict_types=1);

namespace App\Modules\Audit;

/**
 * Contexte technique minimal de la requête en cours (adresse IP, navigateur), rempli par AuditContextMiddleware.
 * En ligne de commande il reste vide et le journal note « console ».
 */
final class AuditContext
{
    public ?string $ip = null;
    public ?string $userAgent = null;
    public bool $console = PHP_SAPI === 'cli';

    public function fill(string $ip, ?string $userAgent): void
    {
        $this->ip = substr($ip, 0, 45);
        $this->userAgent = $userAgent === null ? null : mb_substr($userAgent, 0, 160);
        $this->console = false;
    }
}
