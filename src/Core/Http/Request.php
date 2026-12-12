<?php

declare(strict_types=1);

namespace App\Core\Http;

use App\Shared\Uuid;
use JsonException;

/**
 * Requête HTTP immuable. Les middlewares y ajoutent des « attributs »
 * (site authentifié, utilisateur connecté) avec withAttribute().
 */
final class Request
{
    /** @var array<string, mixed>|null */
    private ?array $parsedBody = null;

    /**
     * @param array<string, mixed>  $query
     * @param array<string, mixed>  $form
     * @param array<string, string> $headers  noms en minuscules
     * @param array<string, mixed>  $files
     * @param array<string, mixed>  $server
     * @param array<string, mixed>  $attributes
     * @param array<string, string> $routeParams
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly array $query = [],
        private readonly array $form = [],
        private readonly array $headers = [],
        private readonly array $files = [],
        private readonly array $server = [],
        private readonly string $rawBody = '',
        private array $attributes = [],
        private array $routeParams = [],
    ) {}

    public static function fromGlobals(): self
    {
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }

        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $key => $name) {
            if (isset($_SERVER[$key])) {
                $headers[$name] = (string) $_SERVER[$key];
            }
        }

        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path = rawurldecode((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'));

        return new self(
            method: $method,
            path: self::normalizePath($path),
            query: $_GET,
            form: $_POST,
            headers: $headers,
            files: $_FILES,
            server: $_SERVER,
            rawBody: str_contains($headers['content-type'] ?? '', 'application/json')
                ? (string) file_get_contents('php://input')
                : '',
        );
    }

    /**
     * Chemin et query string tels que reçus (non décodés), pour reconstruire une adresse de redirection.
     */
    public function rawUri(): string
    {
        $uri = (string) ($this->server['REQUEST_URI'] ?? '/');

        return str_starts_with($uri, '/') && !preg_match('/[\x00-\x20\x7F]/', $uri) ? $uri : '/';
    }

    public static function normalizePath(string $path): string
    {
        $path = '/' . trim($path, '/');

        return $path === '/' ? '/' : $path;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /**
     * Corps de la requête : JSON si le Content-Type l'indique, sinon les champs du formulaire.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->parsedBody !== null) {
            return $this->parsedBody;
        }

        if ($this->isJson()) {
            // Un BOM UTF-8 en tête (ajouté par certains outils Windows) n'est pas du JSON : on le tolère.
            $raw = str_starts_with($this->rawBody, "\xEF\xBB\xBF") ? substr($this->rawBody, 3) : $this->rawBody;

            try {
                $decoded = $raw === '' ? [] : json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw HttpException::badRequest('Le corps de la requête n\'est pas un JSON valide.', 'INVALID_JSON');
            }

            if (!is_array($decoded)) {
                throw HttpException::badRequest('Le corps JSON doit être un objet.', 'INVALID_JSON');
            }

            /** @var array<string, mixed> $decoded */
            return $this->parsedBody = $decoded;
        }

        return $this->parsedBody = $this->form;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>|null fichier tel que fourni par PHP ($_FILES[...])
     */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;

        return is_array($file) ? $file : null;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * Adresse du client. On ne lit volontairement pas X-Forwarded-For : ce header
     * se falsifie. Derrière un CDN, configurer le serveur web (mod_remoteip / real_ip).
     */
    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function isSecure(): bool
    {
        $https = $this->server['HTTPS'] ?? '';

        return ($https !== '' && $https !== 'off') || (int) ($this->server['SERVER_PORT'] ?? 0) === 443;
    }

    public function isJson(): bool
    {
        return str_contains($this->header('content-type') ?? '', 'application/json');
    }

    public function expectsJson(): bool
    {
        return str_starts_with($this->path, '/api/')
            || str_contains($this->header('accept') ?? '', 'application/json')
            || $this->header('x-requested-with') === 'XMLHttpRequest';
    }

    public function isReadOnly(): bool
    {
        return in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true);
    }

    public function withAttribute(string $name, mixed $value): self
    {
        $clone = clone $this;
        $clone->attributes[$name] = $value;

        return $clone;
    }

    public function attribute(string $name, mixed $default = null): mixed
    {
        return $this->attributes[$name] ?? $default;
    }

    /**
     * @param array<string, string> $params
     */
    public function withRouteParams(array $params): self
    {
        $clone = clone $this;
        $clone->routeParams = $params;

        return $clone;
    }

    public function param(string $name): string
    {
        return $this->routeParams[$name] ?? throw HttpException::notFound();
    }

    /**
     * Paramètre d'URL qui doit être un UUID valide, sinon 404 (jamais d'erreur SQL).
     */
    public function uuidParam(string $name): string
    {
        $value = strtolower($this->param($name));

        return Uuid::isValid($value) ? $value : throw HttpException::notFound();
    }
}
