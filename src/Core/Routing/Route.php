<?php

declare(strict_types=1);

namespace App\Core\Routing;

use LogicException;

final class Route
{
    private readonly string $pattern;

    /**
     * @param list<string>                     $methods
     * @param array{0: class-string, 1: string} $handler
     * @param list<string>                     $middleware
     */
    public function __construct(
        public readonly array $methods,
        public readonly string $path,
        public readonly array $handler,
        public readonly array $middleware,
    ) {
        $this->pattern = self::compile($path);
    }

    /**
     * @return array<string, string>|null paramètres du chemin, ou null si la route ne correspond pas
     */
    public function match(string $path): ?array
    {
        if (preg_match($this->pattern, $path, $matches) !== 1) {
            return null;
        }

        return array_filter($matches, static fn(int|string $key): bool => is_string($key), ARRAY_FILTER_USE_KEY);
    }

    /**
     * « /leads/{id:\d+} » devient « #^/leads/(?P<id>\d+)$#u ». Sans contrainte : [^/]+.
     * Les parties fixes du chemin sont échappées (un « . » reste un point).
     */
    private static function compile(string $path): string
    {
        $regex = '';
        $length = strlen($path);
        $i = 0;

        while ($i < $length) {
            if ($path[$i] !== '{') {
                $regex .= preg_quote($path[$i], '#');
                $i++;
                continue;
            }

            // Lecture jusqu'à l'accolade fermante correspondante : la contrainte peut elle-même
            // contenir des accolades, ex. {id:[0-9a-f]{8}-...}
            $depth = 1;
            $end = $i + 1;

            while ($end < $length && $depth > 0) {
                $depth += match ($path[$end]) {
                    '{' => 1,
                    '}' => -1,
                    default => 0,
                };
                $end++;
            }

            if ($depth !== 0) {
                throw new LogicException(sprintf('Accolade non fermée dans la route « %s ».', $path));
            }

            [$name, $constraint] = array_pad(explode(':', substr($path, $i + 1, $end - $i - 2), 2), 2, '[^/]+');

            if (preg_match('/^[a-zA-Z_]\w*$/', $name) !== 1) {
                throw new LogicException(sprintf('Nom de paramètre invalide « %s » dans la route « %s ».', $name, $path));
            }

            $regex .= sprintf('(?P<%s>%s)', $name, $constraint);
            $i = $end;
        }

        return '#^' . $regex . '$#u';
    }
}
