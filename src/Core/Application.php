<?php

declare(strict_types=1);

namespace App\Core;

use LogicException;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Démarre l'application et fournit les objets dont elle a besoin (conteneur).
 *
 * Les classes sans configuration sont construites automatiquement à partir des types
 * de leur constructeur. Celles qui ont besoin de configuration (base de données,
 * chemins, limites) ont une « fabrique » explicite dans config/services.php.
 * Chaque objet est créé une seule fois par requête.
 */
final class Application
{
    /** @var array<string, object> */
    private array $instances = [];

    /**
     * @param array<string, mixed>                       $config
     * @param array<class-string, callable(self): object> $factories
     */
    private function __construct(
        public readonly string $basePath,
        private readonly array $config,
        private readonly array $factories,
    ) {}

    public static function boot(string $basePath): self
    {
        Env::load($basePath . '/.env');

        $config = [
            'app' => require $basePath . '/config/app.php',
            'database' => require $basePath . '/config/database.php',
            'middleware' => require $basePath . '/config/middleware.php',
        ];

        // Hors mode debug, aucune erreur PHP (avertissement, chemin de fichier…) n'est affichée : elles vont au journal.
        $debug = $config['app']['debug'] === true;
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('display_startup_errors', $debug ? '1' : '0');
        ini_set('log_errors', '1');

        ProductionGuard::enforce($config['app'], $config['database']);

        date_default_timezone_set((string) $config['app']['timezone']);

        /** @var array<class-string, callable(self): object> $factories */
        $factories = require $basePath . '/config/services.php';

        return new self($basePath, $config, $factories);
    }

    /**
     * Lit une valeur de configuration avec la notation pointée : config('app.media.widths').
     */
    public function config(string $key, mixed $default = null): mixed
    {
        $value = $this->config;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public function path(string $relative = ''): string
    {
        return $relative === '' ? $this->basePath : $this->basePath . '/' . ltrim($relative, '/');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    public function get(string $id): object
    {
        if (isset($this->instances[$id])) {
            /** @var T */
            return $this->instances[$id];
        }

        $object = isset($this->factories[$id]) ? ($this->factories[$id])($this) : $this->autowire($id);

        if (!$object instanceof $id) {
            throw new LogicException(sprintf('La fabrique de %s retourne un objet du mauvais type.', $id));
        }

        $this->instances[$id] = $object;

        return $object;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function autowire(string $class): object
    {
        $reflection = new ReflectionClass($class);

        if (!$reflection->isInstantiable()) {
            throw new LogicException(sprintf('%s ne peut pas être instancié : ajoute une fabrique dans config/services.php.', $class));
        }

        $constructor = $reflection->getConstructor();

        if ($constructor === null) {
            return $reflection->newInstance();
        }

        $arguments = [];

        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                /** @var class-string $dependency */
                $dependency = $type->getName();
                $arguments[] = $this->get($dependency);
                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();
                continue;
            }

            throw new LogicException(sprintf(
                'Impossible de fournir $%s à %s : ajoute une fabrique dans config/services.php.',
                $parameter->getName(),
                $class,
            ));
        }

        return $reflection->newInstanceArgs($arguments);
    }
}
