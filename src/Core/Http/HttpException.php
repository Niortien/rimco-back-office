<?php

declare(strict_types=1);

namespace App\Core\Http;

use RuntimeException;

/**
 * Erreur volontaire, avec un code HTTP et un code métier stable que les sites peuvent tester
 * (ex. INVALID_API_KEY). Le Kernel la transforme en réponse JSON ou en page d'erreur.
 */
class HttpException extends RuntimeException
{
    /**
     * @param array<string, mixed>  $details
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly string $errorCode = 'HTTP_ERROR',
        public readonly array $details = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message, $status);
    }

    public static function notFound(string $message = 'Ressource introuvable.'): self
    {
        return new self(404, $message, 'NOT_FOUND');
    }

    public static function forbidden(string $message = 'Accès refusé.'): self
    {
        return new self(403, $message, 'FORBIDDEN');
    }

    public static function unauthorized(string $message = 'Authentification requise.', string $code = 'UNAUTHENTICATED'): self
    {
        return new self(401, $message, $code);
    }

    public static function badRequest(string $message, string $code = 'BAD_REQUEST'): self
    {
        return new self(400, $message, $code);
    }

    public static function conflict(string $message, string $code = 'CONFLICT'): self
    {
        return new self(409, $message, $code);
    }

    public static function tooManyRequests(int $retryAfter): self
    {
        return new self(
            429,
            'Trop de requêtes. Réessaie dans quelques instants.',
            'TOO_MANY_REQUESTS',
            ['retryAfter' => $retryAfter],
            ['Retry-After' => (string) $retryAfter],
        );
    }
}
