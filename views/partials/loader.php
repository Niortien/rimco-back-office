<?php
/**
 * Indicateur de chargement : logo RIMCO + balle FlyonUI (`loading loading-ball`).
 * Équivalent JavaScript : public/assets/js/core/loader.js (même rendu, mêmes classes).
 *
 * Usage : <?= $view->partial('partials/loader', ['size' => 'lg', 'label' => 'Chargement des demandes…']) ?>
 *
 * @var string|null $size  xs | sm | md (défaut) | lg | xl
 * @var string|null $label texte lu par les lecteurs d'écran (défaut « Chargement… »)
 */
// Classes écrites en entier : Tailwind ne détecte pas les noms construits par concaténation.
$sizes = [
    'xs' => ['ball' => 'loading-xs', 'logo' => 'size-5'],
    'sm' => ['ball' => 'loading-sm', 'logo' => 'size-7'],
    'md' => ['ball' => '', 'logo' => 'size-10'],
    'lg' => ['ball' => 'loading-lg', 'logo' => 'size-14'],
    'xl' => ['ball' => 'loading-xl', 'logo' => 'size-18'],
];
$choice = $sizes[$size ?? 'md'] ?? $sizes['md'];
$label ??= 'Chargement…';
?>
<span class="inline-flex flex-col items-center gap-1.5 text-primary" role="status">
    <img class="<?= e($choice['logo']) ?>" src="<?= e(asset('img/rimco-logo.webp')) ?>" alt="" width="144" height="144">
    <span class="loading loading-ball <?= e($choice['ball']) ?>" aria-hidden="true"></span>
    <span class="sr-only"><?= e($label) ?></span>
</span>
