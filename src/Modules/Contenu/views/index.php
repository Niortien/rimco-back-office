<?php
/**
 * Liste des articles (actualités, promotions, événements, conseils) de tous les sites visibles.
 *
 * Sans JavaScript : tableau HTML + pagination classique.
 * Avec JavaScript : contenu-table.js remplace [data-contenu-table] par le tableau TanStack
 * (tri par colonne, filtres instantanés), en réutilisant #contenu-initial.
 *
 * @var App\Core\View\View                          $view
 * @var list<App\Modules\Contenu\Article>           $articles
 * @var App\Shared\Pagination                       $pagination
 * @var DateTimeImmutable                           $now
 * @var array{data: list<array<string, mixed>>, meta: array<string, int>} $initialPage
 * @var array<string, string>                       $query
 * @var list<App\Modules\Sites\Site>                $sites
 * @var list<App\Shared\Enums\TypeArticle>          $types
 * @var list<App\Shared\Enums\StatutPublication>    $statuts
 * @var bool                                        $canCreate
 */
$selected = static fn (string $key, string $value): string => ($query[$key] ?? '') === $value ? ' selected' : '';
?>
<?= $view->partial('Contenu::_onglets', ['actif' => 'articles', 'canCreate' => $canCreate]) ?>

<section aria-labelledby="articles-titre">
    <div class="mb-3 flex flex-wrap items-baseline justify-between gap-3">
        <h2 id="articles-titre" class="m-0">Articles</h2>
        <p class="m-0 text-muted" data-contenu-count><?= e($pagination->total) ?> article<?= $pagination->total > 1 ? 's' : '' ?></p>
    </div>

    <form method="get" action="/contenu" class="mb-5 flex flex-wrap items-end gap-3 rounded-card bg-surface/60 p-4 shadow-card" role="search" aria-label="Filtrer les articles" data-contenu-filters data-loading-submit>
        <label class="field min-w-40 flex-[2]">
            <span>Recherche</span>
            <input type="search" name="q" value="<?= e($query['q'] ?? '') ?>" placeholder="Titre, chapô, adresse">
        </label>

        <?php if (count($sites) > 1) : ?>
            <label class="field min-w-40 flex-1">
                <span>Site</span>
                <select name="site">
                    <option value="">Tous</option>
                    <?php foreach ($sites as $site) : ?>
                        <option value="<?= e($site->id) ?>"<?= $selected('site', $site->id) ?>><?= e($site->nom) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
        <?php endif ?>

        <label class="field min-w-36 flex-1">
            <span>Type</span>
            <select name="type">
                <option value="">Tous</option>
                <?php foreach ($types as $type) : ?>
                    <option value="<?= e($type->value) ?>"<?= $selected('type', $type->value) ?>><?= e($type->label()) ?></option>
                <?php endforeach ?>
            </select>
        </label>

        <label class="field min-w-36 flex-1">
            <span>Statut</span>
            <select name="statut">
                <option value="">Tous</option>
                <?php foreach ($statuts as $statut) : ?>
                    <option value="<?= e($statut->value) ?>"<?= $selected('statut', $statut->value) ?>><?= e($statut->label()) ?></option>
                <?php endforeach ?>
            </select>
        </label>

        <button type="submit" class="btn btn-outline">Filtrer</button>
        <?php if ($query !== []) : ?>
            <a class="btn btn-text" href="/contenu">Effacer</a>
        <?php endif ?>
    </form>

    <div class="group" data-contenu-table="articles" aria-live="polite">
    <?php if ($articles === []) : ?>
        <p class="rounded-card border border-dashed border-slate bg-surface/60 p-8 text-center text-muted">Aucun article pour ces critères.</p>
    <?php else : ?>
        <div class="overflow-x-auto rounded-card bg-surface/80 shadow-card group-aria-busy:opacity-60 group-aria-busy:transition-opacity">
            <table class="w-full border-collapse text-[0.9375rem]">
                <caption class="sr-only">Articles</caption>
                <thead>
                <tr>
                    <th scope="col" class="th">Titre</th>
                    <th scope="col" class="th">Site</th>
                    <th scope="col" class="th">Type</th>
                    <th scope="col" class="th">État</th>
                    <th scope="col" class="th">Publication</th>
                    <th scope="col" class="th">Modifié le</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($articles as $article) : ?>
                    <?php $etat = $article->etat($now); ?>
                    <tr class="hover:bg-row-hover">
                        <td class="td whitespace-normal"><a href="/contenu/articles/<?= e($article->id) ?>"><?= e($article->titre) ?></a></td>
                        <td class="td"><?= e($article->siteNom) ?></td>
                        <td class="td"><?= e($article->type->label()) ?></td>
                        <td class="td"><span class="badge badge--<?= e(strtolower($etat->value)) ?>"><?= e($etat->label()) ?></span></td>
                        <td class="td"><?= e(format_datetime($article->publieLe)) ?></td>
                        <td class="td"><?= e(format_datetime($article->updatedAt)) ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>

        <?= $view->partial('partials/pagination', ['pagination' => $pagination, 'query' => $query, 'basePath' => '/contenu']) ?>
    <?php endif ?>
    </div>
</section>

<?php /* JSON non exécutable (autorisé par la CSP) ; les drapeaux JSON_HEX_* empêchent toute sortie de la balise. */ ?>
<script type="application/json" id="contenu-initial"><?= json_encode(
    $initialPage,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
) ?></script>
<?= $view->partial('partials/table-modules') ?>
<script type="module" src="<?= e(asset('js/modules/contenu-table.js')) ?>"></script>
