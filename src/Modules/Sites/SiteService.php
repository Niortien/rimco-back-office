<?php

declare(strict_types=1);

namespace App\Modules\Sites;

use App\Core\Http\HttpException;
use App\Core\Validation\Validator;
use App\Shared\Uuid;

final class SiteService
{
    private const string KEY_PREFIX = 'rk_';

    public function __construct(
        private readonly SiteRepository $sites,
        private readonly Validator $validator,
    ) {}

    /**
     * Crée un site et retourne sa clé API EN CLAIR. Elle n'est affichée qu'une fois :
     * seule son empreinte est enregistrée.
     *
     * @param array<string, mixed> $input
     *
     * @return array{site: Site, apiKey: string}
     */
    public function create(array $input): array
    {
        $data = $this->validator->validate($input, SiteSchema::create());

        if ($this->sites->findByCode((string) $data['code']) !== null) {
            throw HttpException::conflict(sprintf('Le site « %s » existe déjà.', $data['code']));
        }

        $apiKey = self::generateKey();
        $site = new Site(Uuid::v7(), (string) $data['code'], (string) $data['nom'], (string) $data['domaine'], true);
        $this->sites->create($site, hash('sha256', $apiKey));

        return ['site' => $site, 'apiKey' => $apiKey];
    }

    /**
     * Remplace la clé d'un site (en cas de fuite). L'ancienne cesse de fonctionner immédiatement.
     */
    public function rotateKey(string $code): string
    {
        $site = $this->sites->findByCode($code) ?? throw HttpException::notFound(sprintf('Site « %s » introuvable.', $code));
        $apiKey = self::generateKey();
        $this->sites->replaceKeyHash($site->id, hash('sha256', $apiKey));

        return $apiKey;
    }

    private static function generateKey(): string
    {
        return self::KEY_PREFIX . bin2hex(random_bytes(32));
    }
}
