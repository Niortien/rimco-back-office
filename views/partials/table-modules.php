<?php
/**
 * Précharge en parallèle les modules JS des tableaux (TanStack Table + Query).
 *
 * Sans cela, le navigateur les découvre en cascade : module de la page → data-table.js → query-client.js
 * → tanstack.js, soit quatre allers-retours réseau l'un après l'autre avant que le tableau soit interactif.
 *
 * Les adresses doivent être EXACTEMENT celles que résolvent les `import` (sans « ?v= ») :
 * une adresse différente ferait télécharger le module deux fois.
 */
$modules = [
    '/assets/js/vendor/tanstack.js',
    '/assets/js/core/data-table.js',
    '/assets/js/core/query-client.js',
    '/assets/js/core/api.js',
    '/assets/js/core/loader.js',
    '/assets/js/core/toast.js',
];
?>
<?php foreach ($modules as $module) : ?>
<link rel="modulepreload" href="<?= e($module) ?>">
<?php endforeach ?>
