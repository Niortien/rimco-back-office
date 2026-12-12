<?php

declare(strict_types=1);

/*
 * Style de code : PER Coding Style (successeur de PSR-12, publié par le PHP-FIG)
 * + règles qui rendent le code plus sûr (types stricts, imports propres).
 *   composer lint   → vérifie
 *   composer fix    → corrige
 */

$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__ . '/src', __DIR__ . '/bin', __DIR__ . '/config', __DIR__ . '/routes', __DIR__ . '/tests', __DIR__ . '/public'])
    ->exclude(['media', 'assets'])
    ->notPath('#/views/#');

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@PER-CS' => true,
        'declare_strict_types' => true,
        'strict_comparison' => true,
        'strict_param' => true,
        'no_unused_imports' => true,
        'ordered_imports' => ['imports_order' => ['class', 'function', 'const'], 'sort_algorithm' => 'alpha'],
        'single_quote' => true,
        'trailing_comma_in_multiline' => ['elements' => ['arrays', 'arguments', 'parameters']],
    ])
    ->setFinder($finder);
