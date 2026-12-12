<?php

declare(strict_types=1);

namespace App\Core\View;

use LogicException;
use Throwable;

/**
 * Rend des gabarits PHP. Les gabarits n'affichent que des données déjà préparées :
 * aucune requête SQL, aucune règle métier, et toute valeur passe par e().
 *
 *   'Leads::index'   → src/Modules/Leads/views/index.php
 *   'errors/error'   → views/errors/error.php
 */
final class View
{
    /** @var array<string, mixed> */
    private array $shared = [];

    public function __construct(private readonly string $basePath)
    {
        // Permet aux gabarits d'inclure un morceau réutilisable : $view->partial('partials/pagination', [...])
        $this->shared['view'] = $this;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function partial(string $template, array $data = []): string
    {
        return $this->render($template, $data, null);
    }

    /**
     * Donnée disponible dans tous les gabarits (utilisateur connecté, jeton CSRF…).
     */
    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = [], ?string $layout = 'layouts/admin'): string
    {
        $data = [...$this->shared, ...$data];
        $content = $this->renderFile($this->resolve($template), $data);

        if ($layout === null) {
            return $content;
        }

        return $this->renderFile($this->resolve($layout), [...$data, 'content' => $content]);
    }

    private function resolve(string $template): string
    {
        if (str_contains($template, '::')) {
            [$module, $name] = explode('::', $template, 2);
            $file = sprintf('%s/src/Modules/%s/views/%s.php', $this->basePath, $module, $name);
        } else {
            $file = sprintf('%s/views/%s.php', $this->basePath, $template);
        }

        if (!is_file($file)) {
            throw new LogicException(sprintf('Gabarit introuvable : %s', $template));
        }

        return $file;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderFile(string $file, array $data): string
    {
        $level = ob_get_level();
        ob_start();

        try {
            (static function (string $__file, array $__data): void {
                extract($__data, EXTR_SKIP);
                require $__file;
            })($file, $data);

            return (string) ob_get_clean();
        } catch (Throwable $exception) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            throw $exception;
        }
    }
}
