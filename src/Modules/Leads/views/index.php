<?php
/**
 * @var App\Core\View\View                     $view
 * @var list<App\Modules\Leads\Lead>          $leads
 * @var App\Shared\Pagination                  $pagination
 * @var array<string, string>                  $query
 * @var list<App\Modules\Sites\Site>          $sites
 * @var list<App\Shared\Enums\StatutLead>     $statuts
 * @var list<App\Shared\Enums\TypeLead>       $types
 * @var array{data: list<array<string, string|bool>>, meta: array<string, int>} $initialPage
 * @var list<array{id: string, nom: string, sites: list<string>}> $commercials (vide pour un commercial : il ne voit que les siennes)
 * @var bool                                    $canExport
 * @var bool                                    $canAssign
 * @var string                                  $csrfToken
 *
 * Sans JavaScript : tableau HTML + pagination classique ci-dessous.
 * Avec JavaScript : leads-table.js remplace [data-leads-table] par le tableau TanStack
 * (tri par colonne, filtres instantanés, rafraîchissement automatique), en réutilisant #leads-initial.
 */
$selected = static fn (string $key, string $value): string => ($query[$key] ?? '') === $value ? ' selected' : '';
?>
<div class="mb-4 flex flex-wrap items-baseline justify-between gap-3">
    <h1 class="m-0"><?= $commercials === [] && !$canAssign ? 'Mes demandes' : 'Demandes' ?></h1>
    <div class="flex flex-wrap items-center gap-3">
        <?php if ($canAssign) : ?>
            <a class="btn btn-text" href="/leads/regles">Attribution automatique</a>
        <?php endif ?>
        <p class="m-0 text-muted" data-leads-count><?= e($pagination->total) ?> demande<?= $pagination->total > 1 ? 's' : '' ?></p>
    </div>
</div>

<form method="get" action="/leads" class="mb-5 flex flex-wrap items-end gap-3 rounded-card bg-surface/60 p-4 shadow-card" role="search" aria-label="Filtrer les demandes" data-leads-filters data-loading-submit>
    <label class="field min-w-40 flex-1">
        <span>Recherche</span>
        <input type="search" name="q" value="<?= e($query['q'] ?? '') ?>" placeholder="Nom, téléphone, e-mail">
    </label>

    <label class="field min-w-40 flex-1">
        <span>Site</span>
        <select name="site">
            <option value="">Tous</option>
            <?php foreach ($sites as $site) : ?>
                <option value="<?= e($site->id) ?>"<?= $selected('site', $site->id) ?>><?= e($site->nom) ?></option>
            <?php endforeach ?>
        </select>
    </label>

    <label class="field min-w-40 flex-1">
        <span>Type</span>
        <select name="type">
            <option value="">Tous</option>
            <?php foreach ($types as $type) : ?>
                <option value="<?= e($type->value) ?>"<?= $selected('type', $type->value) ?>><?= e($type->label()) ?></option>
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

    <?php if ($commercials !== []) : ?>
        <label class="field min-w-40 flex-1">
            <span>Commercial</span>
            <select name="assigne">
                <option value="">Tous</option>
                <option value="aucun"<?= $selected('assigne', 'aucun') ?>>Non attribuées</option>
                <?php foreach ($commercials as $commercial) : ?>
                    <option value="<?= e($commercial['id']) ?>"<?= $selected('assigne', $commercial['id']) ?>><?= e($commercial['nom']) ?></option>
                <?php endforeach ?>
            </select>
        </label>
    <?php endif ?>

    <label class="field min-w-40 flex-1">
        <span>Relance</span>
        <select name="relance">
            <option value="">Toutes</option>
            <option value="retard"<?= $selected('relance', 'retard') ?>>En retard</option>
        </select>
    </label>

    <button type="submit" class="btn btn-outline">Filtrer</button>
    <?php if ($query !== []) : ?>
        <a class="btn btn-text" href="/leads">Effacer</a>
    <?php endif ?>
</form>

<div class="group" data-leads-table aria-live="polite">
<?php if ($leads === []) : ?>
    <p class="rounded-card border border-dashed border-slate bg-surface/60 p-8 text-center text-muted">Aucune demande pour ces critères.</p>
<?php else : ?>
    <div class="overflow-x-auto rounded-card bg-surface/80 shadow-card group-aria-busy:opacity-60 group-aria-busy:transition-opacity">
        <table class="w-full border-collapse text-[0.9375rem]">
            <thead>
            <tr>
                <th scope="col" class="th">Reçue le</th>
                <th scope="col" class="th">Client</th>
                <th scope="col" class="th">Téléphone</th>
                <th scope="col" class="th">Type</th>
                <th scope="col" class="th">Site</th>
                <th scope="col" class="th">Statut</th>
                <th scope="col" class="th">Commercial</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($leads as $lead) : ?>
                <tr class="hover:bg-row-hover">
                    <td class="td"><?= e(format_datetime($lead->createdAt)) ?></td>
                    <td class="td"><a href="/leads/<?= e($lead->id) ?>"><?= e($lead->nomComplet()) ?></a></td>
                    <td class="td"><a href="tel:<?= e($lead->telephone) ?>"><?= e($lead->telephone) ?></a></td>
                    <td class="td"><?= e($lead->type->label()) ?></td>
                    <td class="td"><?= e($lead->siteNom) ?></td>
                    <td class="td"><span class="<?= e($lead->statut->badgeClass()) ?>"><?= e($lead->statut->label()) ?></span><?= $lead->doublonDe !== null ? ' <span class="badge">Doublon ?</span>' : '' ?></td>
                    <td class="td"><?= e($lead->assigneNom ?? '—') ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>

    <?= $view->partial('partials/pagination', ['pagination' => $pagination, 'query' => $query, 'basePath' => '/leads']) ?>
<?php endif ?>
</div>

<?php if ($canExport) : ?>
    <details class="mt-6 rounded-card bg-surface/60 p-4 shadow-card">
        <summary class="cursor-pointer font-medium">Exporter en CSV</summary>
        <form method="post" action="/leads/export" class="form mt-3" data-leads-export>
            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
            <?php foreach (['statut', 'type', 'site', 'assigne', 'relance', 'q'] as $key) : ?>
                <input type="hidden" name="<?= e($key) ?>" value="<?= e($query[$key] ?? '') ?>">
            <?php endforeach ?>
            <p class="m-0 text-[0.875rem] text-muted">
                Le fichier contient les coordonnées des clients des filtres en cours (5 000 lignes au plus).
                L'export est enregistré dans le journal d'audit. Garde le fichier dans un espace protégé et supprime-le après usage.
            </p>
            <label class="flex items-center gap-2 text-[0.875rem]"><input class="size-5 accent-primary-deep" type="checkbox" name="confirmer" value="1" required> Je confirme avoir besoin de ces données</label>
            <button type="submit" class="btn btn-outline justify-self-start">Télécharger le CSV</button>
        </form>
    </details>
<?php endif ?>

<?php /* JSON non exécutable (autorisé par la CSP) ; les drapeaux JSON_HEX_* empêchent toute sortie de la balise. */ ?>
<script type="application/json" id="leads-initial"><?= json_encode(
    $initialPage,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
) ?></script>
<?= $view->partial('partials/table-modules') ?>
<script type="module" src="<?= e(asset('js/modules/leads-table.js')) ?>"></script>
