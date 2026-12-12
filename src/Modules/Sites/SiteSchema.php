<?php

declare(strict_types=1);

namespace App\Modules\Sites;

final class SiteSchema
{
    /**
     * @return array<string, list<string>>
     */
    public static function create(): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9-]{1,38}$/'],
            'nom' => ['required', 'string', 'max:120'],
            'domaine' => ['required', 'string', 'max:190', 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/'],
        ];
    }
}
