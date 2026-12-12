<?php
/**
 * En-tête des listes du contenu : titre, onglets Articles / Pages, bouton de création.
 *
 * @var App\Core\View\View $view
 * @var string             $actif      « articles » ou « pages »
 * @var bool               $canCreate
 */
$onglets = ['articles' => ['/contenu', 'Articles'], 'pages' => ['/contenu/pages', 'Pages']];
?>
<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
        <h1 class="m-0">Contenu</h1>
        <nav class="rounded-full bg-surface/60 p-1.5 shadow-card" aria-label="Type de contenu">
            <div class="flex gap-1">
                <?php foreach ($onglets as $cle => [$href, $libelle]) : ?>
                    <a class="nav-pill" href="<?= e($href) ?>"<?= $actif === $cle ? ' aria-current="page"' : '' ?>><?= e($libelle) ?></a>
                <?php endforeach ?>
            </div>
        </nav>
    </div>
    <?php if ($canCreate) : ?>
        <a class="btn btn-primary" href="<?= $actif === 'articles' ? '/contenu/articles/nouveau' : '/contenu/pages/nouvelle' ?>"><?= $actif === 'articles' ? 'Nouvel article' : 'Nouvelle page' ?></a>
    <?php endif ?>
</div>
