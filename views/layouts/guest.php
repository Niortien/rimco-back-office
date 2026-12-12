<?php
/**
 * Mise en page sans menu : connexion et pages d'erreur (même fond et même langage que le back-office).
 *
 * @var string      $content
 * @var string|null $title
 */
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e(($title ?? null) ? $title . ' · ' : '') ?>RIMCO Back-office</title>
    <link rel="preload" href="/assets/fonts/outfit-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="icon" href="<?= e(asset('img/favicon-32.png')) ?>" sizes="32x32" type="image/png">
    <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="grid min-h-dvh place-items-center p-4">
<main class="w-full max-w-md rounded-card bg-surface/80 px-6 py-8 shadow-card sm:px-10 sm:py-10">
    <p class="mb-8 flex justify-center">
        <span class="inline-flex min-h-11 items-center gap-2 rounded-full border border-ink/40 py-1 pr-5 pl-1.5 text-lg leading-none">
            <img class="size-9" src="<?= e(asset('img/rimco-logo.webp')) ?>" alt="" width="144" height="144">
            <span><strong class="font-semibold tracking-[0.04em]">RIMCO</strong> <span class="font-light">Back-office</span></span>
        </span>
    </p>
    <?= $content ?>
</main>
<script type="module" src="<?= e(asset('js/core/flash-toasts.js')) ?>"></script>
<script type="module" src="<?= e(asset('js/core/loading-submit.js')) ?>"></script>
</body>
</html>
