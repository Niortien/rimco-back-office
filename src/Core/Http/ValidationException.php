<?php

declare(strict_types=1);

namespace App\Core\Http;

/**
 * Données invalides (422). Les erreurs sont indexées par nom de champ pour que
 * les formulaires puissent afficher chaque message sous le bon champ.
 */
final class ValidationException extends HttpException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(422, 'Certaines informations sont invalides.', 'VALIDATION_FAILED', ['fields' => $errors]);
    }
}
