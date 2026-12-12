<?php

declare(strict_types=1);

namespace App\Modules\Leads;

enum CanalContact: string
{
    case Appel = 'APPEL';
    case Whatsapp = 'WHATSAPP';
    case Sms = 'SMS';
    case Email = 'EMAIL';
    case Visite = 'VISITE';

    public function label(): string
    {
        return match ($this) {
            self::Appel => 'Appel',
            self::Whatsapp => 'WhatsApp',
            self::Sms => 'SMS',
            self::Email => 'E-mail',
            self::Visite => 'Visite en agence',
        };
    }
}
