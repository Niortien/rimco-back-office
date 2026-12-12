<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

final readonly class Notification
{
    public function __construct(
        public string $id,
        public string $type,
        public string $titre,
        public ?string $lien,
        public bool $lue,
        public string $createdAt,
    ) {}
}
