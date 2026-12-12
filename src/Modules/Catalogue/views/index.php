<?php
/**
 * @var App\Core\View\View                         $view
 * @var list<App\Modules\Catalogue\Marque>        $marques
 * @var array<string, array<string, mixed>>       $logos      logos (format MediaService::present()), par identifiant d'image
 * @var array<string, string>                      $siteNoms   identifiant de site → nom
 * @var list<App\Modules\Catalogue\Modele>        $modeles
 * @var App\Shared\Pagination                      $pagination
 * @var array{data: list<array<string, mixed>>, meta: array<string, int>} $initialPage
 * @var array<string, string>                      $query
 * @var list<App\Shared\Enums\StatutPublication>  $statuts
 * @var list<App\Shared\Enums\CategorieVehicule>  $categories
 * @var bool                                       $canManageMarques
 * @var bool                                       $canEdit
 *
 * Sans JavaScript : tableau HTML + pagination classique.
 * Avec JavaScript : catalogue-table.js remplace [data-catalogue-table] par le tableau TanStack
 * (tri par colonne, filtres instantanés), en réutilisant #catalogue-initial.
 */
$selected = static fn (string $key, string $value): string => ($query[$key] ?? '') === $value ? ' selected' : '';
$initiales = static fn (string $nom): string => mb_strtoupper(mb_substr($nom, 0, 2));
?>
<div class="mb-4 flex flex-wrap items-baseline justify-between gap-3">
    <h1 class="m-0">Catalogue</h1>
    <div class="flex flex-wrap gap-2">
        <?php if ($canManageMarques) : ?>
            <a class="btn btn-outline" href="/catalogue/marques/nouvelle">Nouvelle marque</a>
        <?php endif ?>
        <?php if ($canEdit) : ?>
            <a class="btn btn-primary" href="/catalogue/modeles/nouveau">Nouveau modèle</a>
        <?php endif ?>
    </div>
</div>

<section class="mb-8" aria-labelledby="marques-titre">
    <h2 id="marques-titre" class="sr-only">Marques</h2>
    <?php if ($marques === []) : ?>
        <p class="rounded-card border border-dashed border-slate bg-surface/60 p-8 text-center text-muted">
            Aucune marque pour tes sites.<?= $canManageMarques ? ' Commence par créer une marque.' : '' ?>
        </p>
    <?php else : ?>
        <ul class="stagger m-0 grid list-none gap-4 p-0 sm:grid-cols-2 lg:grid-cols-3">
            <?php foreach ($marques as $marque) : ?>
                <?php
                $logo = $marque->logoMediaId !== null ? ($logos[$marque->logoMediaId] ?? null) : null;
                $active = ($query['marque'] ?? '') === $marque->id;
                ?>
                <!-- Marque dont les modèles sont affichés : fond sable + contour graphite (aria-current, mis à jour par catalogue-table.js) -->
                <li class="group card flex flex-col gap-4 ring-graphite transition-[background-color,box-shadow] motion-safe:animate-rise aria-[current=true]:bg-sand aria-[current=true]:ring-2" data-marque-card="<?= e($marque->id) ?>"<?= $active ? ' aria-current="true"' : '' ?>>
                    <div class="flex items-center gap-4">
                        <span class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-2xl bg-sand text-lg font-medium text-ink group-aria-[current=true]:bg-surface">
                            <?php if ($logo !== null) : ?>
                                <img class="size-full object-contain p-1.5" src="<?= e((string) $logo['src']) ?>" srcset="<?= e((string) $logo['srcset']) ?>" sizes="64px"
                                     width="<?= e((int) $logo['width']) ?>" height="<?= e((int) $logo['height']) ?>" alt="" loading="lazy" decoding="async">
                            <?php else : ?>
                                <span aria-hidden="true"><?= e($initiales($marque->nom)) ?></span>
                            <?php endif ?>
                        </span>
                        <div class="min-w-0">
                            <h3 class="m-0 text-xl font-light"><?= e($marque->nom) ?></h3>
                            <p class="m-0 text-[0.8125rem] text-muted">
                                <?= e($marque->nombrePublies) ?> publié<?= $marque->nombrePublies > 1 ? 's' : '' ?>
                                sur <?= e($marque->nombreModeles) ?> modèle<?= $marque->nombreModeles > 1 ? 's' : '' ?>
                            </p>
                        </div>
                        <span class="ml-auto hidden shrink-0 rounded-full bg-graphite px-3 py-0.5 text-[0.8125rem] font-medium text-white group-aria-[current=true]:inline-block">Affichée</span>
                        <?php if (!$marque->actif) : ?>
                            <span class="badge ml-auto">Désactivée</span>
                        <?php endif ?>
                    </div>

                    <div>
                        <p class="m-0 mb-1 text-[0.8125rem] text-muted">Sites</p>
                        <?php if ($marque->siteIds === []) : ?>
                            <p class="m-0 text-[0.875rem] text-muted">Aucun site : la marque n'est affichée nulle part.</p>
                        <?php else : ?>
                            <ul class="m-0 flex list-none flex-wrap gap-1.5 p-0">
                                <?php foreach ($marque->siteIds as $siteId) : ?>
                                    <li class="rounded-full bg-sand px-3 py-0.5 text-[0.8125rem] group-aria-[current=true]:bg-surface"><?= e($siteNoms[$siteId] ?? '—') ?></li>
                                <?php endforeach ?>
                            </ul>
                        <?php endif ?>
                    </div>

                    <div class="mt-auto flex flex-wrap gap-2">
                        <a class="btn btn-outline btn-sm" href="/catalogue?marque=<?= e($marque->id) ?>" aria-label="Voir les modèles <?= e($marque->nom) ?>">Voir les modèles</a>
                        <?php if ($canManageMarques) : ?>
                            <a class="btn btn-text btn-sm" href="/catalogue/marques/<?= e($marque->id) ?>" aria-label="Modifier la marque <?= e($marque->nom) ?>">Modifier</a>
                        <?php endif ?>
                    </div>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>

<section aria-labelledby="modeles-titre">
    <div class="mb-3 flex flex-wrap items-baseline justify-between gap-3">
        <h2 id="modeles-titre" class="m-0">Modèles</h2>
        <p class="m-0 text-muted" data-catalogue-count><?= e($pagination->total) ?> modèle<?= $pagination->total > 1 ? 's' : '' ?></p>
    </div>

    <form method="get" action="/catalogue" class="mb-5 flex flex-wrap items-end gap-3 rounded-card bg-surface/60 p-4 shadow-card" role="search" aria-label="Filtrer les modèles" data-catalogue-filters data-loading-submit>
        <label class="field min-w-40 flex-1">
            <span>Recherche</span>
            <input type="search" name="q" value="<?= e($query['q'] ?? '') ?>" placeholder="Nom, accroche, marque">
        </label>

        <label class="field min-w-40 flex-1">
            <span>Marque</span>
            <select name="marque">
                <option value="">Toutes</option>
                <?php foreach ($marques as $marque) : ?>
                    <option value="<?= e($marque->id) ?>"<?= $selected('marque', $marque->id) ?>><?= e($marque->nom) ?></option>
                <?php endforeach ?>
            </select>
        </label>

        <label class="field min-w-40 flex-1">
            <span>Catégorie</span>
            <select name="categorie">
                <option value="">Toutes</option>
                <?php foreach ($categories as $categorie) : ?>
                    <option value="<?= e($categorie->value) ?>"<?= $selected('categorie', $categorie->value) ?>><?= e($categorie->label()) ?></option>
                <?php endforeach ?>
            </select>
        </label>

        <label class="field min-w-40 flex-1">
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
            <a class="btn btn-text" href="/catalogue">Effacer</a>
        <?php endif ?>
    </form>

    <div class="group" data-catalogue-table aria-live="polite">
    <?php if ($modeles === []) : ?>
        <p class="rounded-card border border-dashed border-slate bg-surface/60 p-8 text-center text-muted">Aucun modèle pour ces critères.</p>
    <?php else : ?>
        <div class="overflow-x-auto rounded-card bg-surface/80 shadow-card group-aria-busy:opacity-60 group-aria-busy:transition-opacity">
            <table class="w-full border-collapse text-[0.9375rem]">
                <caption class="sr-only">Modèles du catalogue</caption>
                <thead>
                <tr>
                    <th scope="col" class="th">Marque</th>
                    <th scope="col" class="th">Modèle</th>
                    <th scope="col" class="th">Catégorie</th>
                    <th scope="col" class="th">Statut</th>
                    <th scope="col" class="th">Versions</th>
                    <th scope="col" class="th">À partir de</th>
                    <th scope="col" class="th">Modifié le</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($modeles as $modele) : ?>
                    <tr class="hover:bg-row-hover">
                        <td class="td"><?= e($modele->marqueNom) ?></td>
                        <td class="td"><a href="/catalogue/modeles/<?= e($modele->id) ?>"><?= e($modele->nom) ?></a></td>
                        <td class="td"><?= e($modele->categorie->label()) ?></td>
                        <td class="td"><span class="badge badge--<?= e(strtolower($modele->statut->value)) ?>"><?= e($modele->statut->label()) ?></span></td>
                        <td class="td"><?= e($modele->nombreVersions) ?></td>
                        <td class="td"><?= e(format_prix($modele->prixAPartirDe)) ?></td>
                        <td class="td"><?= e(format_datetime($modele->updatedAt)) ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>

        <?= $view->partial('partials/pagination', ['pagination' => $pagination, 'query' => $query, 'basePath' => '/catalogue']) ?>
    <?php endif ?>
    </div>
</section>

<?php /* JSON non exécutable (autorisé par la CSP) ; les drapeaux JSON_HEX_* empêchent toute sortie de la balise. */ ?>
<script type="application/json" id="catalogue-initial"><?= json_encode(
    $initialPage,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
) ?></script>
<?= $view->partial('partials/table-modules') ?>
<script type="module" src="<?= e(asset('js/modules/catalogue-table.js')) ?>"></script>
