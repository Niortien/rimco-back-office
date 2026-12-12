<?php
/**
 * @var App\Core\View\View              $view
 * @var string                          $content
 * @var string                          $csrfToken
 * @var App\Modules\Users\User          $currentUser
 * @var string|null                     $flashSuccess
 * @var string|null                     $flashError
 * @var string|null                     $title
 * @var string                          $currentPath
 */
// Accueil : lien actif seulement sur « / » exactement (tout chemin commence par « / »). Autres rubriques : par préfixe.
$active = static fn (string $prefix): string => $currentPath === $prefix || ($prefix !== '/' && str_starts_with($currentPath, $prefix . '/'))
    ? ' aria-current="page"'
    : '';
// Menu selon les permissions du rôle (le serveur revérifie chaque page : masquer un lien ne protège rien).
$can = static fn (App\Shared\Enums\Permission $p): bool => $currentUser->can($p);
$initials = implode('', array_map(
    static fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)),
    array_slice(preg_split('/\s+/u', trim($currentUser->nom), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'], 0, 2),
));
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="<?= e($csrfToken) ?>">
    <title><?= e(($title ?? null) ? $title . ' · ' : '') ?>RIMCO Back-office</title>
    <link rel="preload" href="/assets/fonts/outfit-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="icon" href="<?= e(asset('img/favicon-32.png')) ?>" sizes="32x32" type="image/png">
    <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body>
<a class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-50 focus:rounded-full focus:bg-surface focus:px-4 focus:py-2" href="#contenu">Aller au contenu</a>

<!-- Une seule ligne dès 1280 px (logo, menu, compte) : icônes du menu seulement en très grand écran, nom du compte dès xl -->
<header class="mx-auto flex w-full max-w-[1280px] flex-wrap items-center gap-x-3 gap-y-3 px-4 pt-5 md:px-6">
    <a class="inline-flex min-h-11 items-center gap-2 rounded-full border border-ink/40 py-1 pr-5 pl-1.5 text-ink hover:text-ink" href="/">
        <img class="size-9" src="<?= e(asset('img/rimco-logo.webp')) ?>" alt="" width="144" height="144">
        <span class="text-lg leading-none"><strong class="font-semibold tracking-[0.04em]">RIMCO</strong> <span class="font-light">Back-office</span></span>
    </a>

    <div class="ml-auto flex items-center gap-2 md:order-last md:ml-0">
        <a class="hidden items-center gap-2 pr-1 text-right text-[0.8125rem] leading-tight text-ink xl:grid" href="/compte" title="Mon compte">
            <span class="font-medium"><?= e($currentUser->nom) ?></span>
            <span class="text-muted"><?= e($currentUser->role->label()) ?></span>
        </a>
        <?php $unread = (int) ($unreadNotifications ?? 0); ?>
        <a href="/notifications" class="icon-btn relative" aria-label="Notifications<?= $unread > 0 ? ' (' . $unread . ' non lue' . ($unread > 1 ? 's' : '') . ')' : '' ?>" title="Notifications">
            <?= $view->partial('partials/icon', ['name' => 'bell', 'class' => 'size-5']) ?>
            <?php if ($unread > 0) : ?>
                <span class="absolute -top-0.5 -right-0.5 grid min-w-5 place-items-center rounded-full bg-primary px-1 text-[0.6875rem] font-semibold leading-5 text-white" aria-hidden="true"><?= $unread > 99 ? '99+' : e($unread) ?></span>
            <?php endif ?>
        </a>
        <span class="sr-only">Connecté : <?= e($currentUser->nom) ?>, <?= e($currentUser->role->label()) ?></span>
        <a href="/compte" title="Mon compte · <?= e($currentUser->nom . ' · ' . $currentUser->role->label()) ?>" aria-label="Mon compte" class="grid size-11 place-items-center rounded-full bg-graphite text-[0.9375rem] font-medium tracking-wide text-white hover:text-white"><?= e($initials) ?></a>
        <form class="m-0" method="post" action="/logout" data-loading-submit>
            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
            <button type="submit" class="icon-btn [&:disabled>svg]:hidden" aria-label="Se déconnecter" title="Se déconnecter"><?= $view->partial('partials/icon', ['name' => 'logout', 'class' => 'size-5']) ?></button>
        </form>
    </div>

    <nav class="order-last w-full overflow-x-auto rounded-full [scrollbar-width:none] bg-surface/60 p-1.5 shadow-card md:order-none md:ml-auto md:w-auto" aria-label="Navigation principale">
        <div class="flex min-w-max gap-1">
            <a class="nav-pill" href="/"<?= $active('/') ?>>Tableau de bord</a>
            <?php if ($currentUser->role->canReadLeads()) : ?>
                <a class="nav-pill" href="/leads"<?= $active('/leads') ?>>Demandes</a>
            <?php endif ?>
            <?php if ($can(App\Shared\Enums\Permission::EntretienManage)) : ?>
                <a class="nav-pill gap-1.5" href="/entretien"<?= $active('/entretien') ?>><?= $view->partial('partials/icon', ['name' => 'sav', 'class' => 'hidden size-4 2xl:block']) ?>Entretien</a>
            <?php endif ?>
            <a class="nav-pill gap-1.5" href="/catalogue"<?= $active('/catalogue') ?>><?= $view->partial('partials/icon', ['name' => 'catalogue', 'class' => 'hidden size-4 2xl:block']) ?>Catalogue</a>
            <a class="nav-pill gap-1.5" href="/contenu"<?= $active('/contenu') ?>><?= $view->partial('partials/icon', ['name' => 'contenu', 'class' => 'hidden size-4 2xl:block']) ?>Contenu</a>
            <?php if ($can(App\Shared\Enums\Permission::MediaManage)) : ?>
                <a class="nav-pill" href="/medias"<?= $active('/medias') ?>>Médiathèque</a>
            <?php endif ?>
            <?php if ($can(App\Shared\Enums\Permission::UsersManage)) : ?>
                <a class="nav-pill" href="/utilisateurs"<?= $active('/utilisateurs') ?>>Utilisateurs</a>
            <?php endif ?>
            <?php if ($can(App\Shared\Enums\Permission::AuditRead)) : ?>
                <a class="nav-pill" href="/audit"<?= $active('/audit') ?>>Journal</a>
            <?php endif ?>
            <?php if ($can(App\Shared\Enums\Permission::ApiDocsRead)) : ?>
                <a class="nav-pill" href="/api-docs"<?= $active('/api-docs') ?>>API</a>
            <?php endif ?>
        </div>
    </nav>
</header>

<main id="contenu" class="mx-auto w-full max-w-[1280px] px-4 pt-8 pb-12 md:px-6 lg:pt-5 lg:pb-5">
    <?php /* Messages après une action : transformés en toasts par flash-toasts.js (restent visibles sans JS). */ ?>
    <?php if ($flashSuccess) : ?>
        <p class="alert alert--success" role="status" data-flash="success"><?= e($flashSuccess) ?></p>
    <?php endif ?>
    <?php if ($flashError) : ?>
        <p class="alert alert--error" role="alert" data-flash="error"><?= e($flashError) ?></p>
    <?php endif ?>

    <?= $content ?>
</main>
<script type="module" src="<?= e(asset('js/core/flash-toasts.js')) ?>"></script>
<script type="module" src="<?= e(asset('js/core/loading-submit.js')) ?>"></script>
</body>
</html>
