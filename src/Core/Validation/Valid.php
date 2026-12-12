<?php

declare(strict_types=1);

namespace App\Core\Validation;

/**
 * Résultat d'une règle réussie : transporte la valeur nettoyée ou convertie.
 */
final readonly class Valid
{
    public function __construct(public mixed $value) {}
}
