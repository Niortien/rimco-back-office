<?php
/**
 * Atelier : planning de la semaine (rendu serveur, lundi → samedi, + dimanche s'il porte un rendez-vous)
 * puis la liste de tous les rendez-vous (tableau serveur TanStack, filtres site / statut / type / recherche).
 *
 * Sans JavaScript : tableau HTML + pagination classique ; avec : entretien-table.js remplace [data-entretien-table].
 *
 * @var App\Core\View\View                               $view
 * @var array<string, mixed>                             $week       EntretienService::week()
 * @var App\Modules\Entretien\EntretienPlanning          $planning
 * @var list<App\Modules\Entretien\RendezVous>           $items
 * @var App\Shared\Pagination                            $pagination
 * @var array{data: list<array<string, mixed>>, meta: array<string, int>} $initialPage
 * @var array<string, string>                            $query
 * @var string|null                                      $semaine
 * @var list<App\Modules\Sites\Site>                     $sites
 * @var list<App\Shared\Enums\StatutRendezVous>          $statuts
 * @var list<App\Shared\Enums\TypeIntervention>          $types
 * @var bool                                             $canCreate
 */

$selected = static fn (string $key, string $value): string => ($query[$key] ?? '') === $value ? ' selected' : '';
// Pastille du planning, par statut : classes écrites en entier. Le statut est aussi écrit dans la pastille (jamais la couleur seule).
$pillLook = [
    'DEMANDE' => 'border border-dashed border-field-border bg-surface/40 text-ink hover:text-ink',
    'CONFIRME' => 'bg-surface text-ink shadow-card hover:text-ink',
    'EN_ATELIER' => 'bg-graphite text-white hover:text-white',
    'TERMINE' => 'bg-success-bg text-success-ink hover:text-success-ink',
    'RESTITUE' => 'bg-sand/70 text-muted hover:text-ink',
    'ABSENT' => 'bg-status-perdu-bg text-status-perdu-ink line-through hover:text-ink',
    'ANNULE' => 'bg-status-perdu-bg text-status-perdu-ink line-through hover:text-ink',
];
$weekQuery = static fn (string $monday): string => '/entretien?' . http_build_query(['semaine' => $monday] + $query) . '#planning';
$plural = static fn (int $n, string $one, string $many): string => $n > 1 ? $many : $one;
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="m-0">Entretien</h1>
    <?php if ($canCreate) : ?>
        <a class="btn btn-primary" href="/entretien/nouveau">Nouveau rendez-vous</a>
    <?php endif ?>
</div>

<section class="card mb-6" id="planning" aria-labelledby="planning-titre">
    <div class="mb-4 flex items-center justify-between gap-3">
        <a class="icon-btn" href="<?= e($weekQuery((string) $week['previous'])) ?>" aria-label="Semaine précédente"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-5']) ?></a>
        <div class="min-w-0 text-center">
            <h2 id="planning-titre" class="m-0 text-xl">Planning · <?= e($week['label']) ?></h2>
            <p class="m-0 text-[0.8125rem] text-muted">
                <?= e($week['count']) ?> <?= e($plural((int) $week['count'], 'rendez-vous', 'rendez-vous')) ?> (annulés masqués) ·
                pointillés = demande sans créneau confirmé, à l'heure souhaitée par le client
            </p>
            <?php if (!$week['isCurrent']) : ?>
                <a class="btn btn-outline btn-sm mt-2" href="/entretien#planning">Revenir à cette semaine</a>
            <?php endif ?>
        </div>
        <a class="icon-btn" href="<?= e($weekQuery((string) $week['next'])) ?>" aria-label="Semaine suivante"><?= $view->partial('partials/icon', ['name' => 'chevron-right', 'class' => 'size-5']) ?></a>
    </div>

    <?php if ($week['count'] === 0) : ?>
        <div class="grid place-items-center gap-2 rounded-2xl border border-dashed border-slate px-4 py-8 text-center">
            <span class="grid size-12 place-items-center rounded-full bg-sand"><?= $view->partial('partials/icon', ['name' => 'sav', 'class' => 'size-6']) ?></span>
            <p class="m-0 text-lg font-light">Aucun rendez-vous d'atelier cette semaine</p>
        </div>
    <?php else : ?>
        <ol class="m-0 grid list-none gap-3 p-0 <?= count($week['days']) === 7 ? 'md:grid-cols-7' : 'md:grid-cols-6' ?> md:gap-0">
            <?php foreach ($week['days'] as $day) : ?>
                <li class="min-w-0 md:border-l md:border-dashed md:border-slate md:px-1.5 md:first:border-l-0 <?= $day['items'] === [] ? 'max-md:hidden' : '' ?>">
                    <p class="m-0 mb-2 flex items-center gap-2 md:grid md:justify-items-center md:gap-0.5 md:text-center">
                        <span class="text-[0.8125rem] <?= $day['today'] ? 'font-medium text-ink' : 'text-muted' ?>"><?= e($day['name']) ?></span>
                        <span class="grid size-8 place-items-center rounded-full text-base tabular-nums <?= $day['today'] ? 'bg-graphite font-medium text-white' : '' ?>">
                            <?= e($day['number']) ?>
                            <?php if ($day['today']) : ?><span class="sr-only"> (aujourd'hui)</span><?php endif ?>
                        </span>
                        <?php if ($canCreate) : ?>
                            <a class="ml-auto text-xs text-muted hover:text-primary-deep md:ml-0" href="/entretien/nouveau?date=<?= e($day['date']) ?>" aria-label="Nouveau rendez-vous le <?= e(format_date($day['date'])) ?>">+ RDV</a>
                        <?php endif ?>
                    </p>
                    <ul class="m-0 grid list-none grid-cols-1 gap-1.5 p-0">
                        <?php foreach ($day['items'] as $item) : ?>
                            <?php
                            $rdv = $item['rdv'];
                            $horaire = $item['heure'] === null ? 'Heure libre' : $item['heure'] . ($item['fin'] !== null ? '–' . $item['fin'] : '');
                            $court = $rdv->prenom . ' ' . mb_strtoupper(mb_substr($rdv->nom, 0, 1)) . '.';
                            $full = $horaire . ' · ' . $rdv->nomComplet() . ' — ' . $rdv->type->label()
                                . ($rdv->vehiculeLabel() !== null ? ' · ' . $rdv->vehiculeLabel() : '')
                                . ($rdv->immatriculation !== null ? ' (' . $rdv->immatriculation . ')' : '')
                                . ' — ' . $rdv->statut->label() . ' · ' . $rdv->siteNom;
                            ?>
                            <li>
                                <a class="block min-h-11 rounded-2xl px-2.5 py-1.5 text-xs leading-snug transition-transform motion-safe:hover:-translate-y-0.5 md:px-2 <?= $pillLook[$rdv->statut->value] ?? $pillLook['CONFIRME'] ?>"
                                   href="/entretien/<?= e($rdv->id) ?>" title="<?= e($full) ?>" aria-label="<?= e($full) ?>">
                                    <span class="block truncate font-medium tabular-nums"><?= e($horaire) ?></span>
                                    <span class="block truncate text-[0.8125rem]"><?= e($court) ?></span>
                                    <span class="block truncate opacity-80"><?= e($rdv->type->label()) ?> · <?= e($rdv->statut->label()) ?></span>
                                </a>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </li>
            <?php endforeach ?>
        </ol>
    <?php endif ?>
</section>

<section aria-labelledby="liste-titre">
    <div class="mb-3 flex flex-wrap items-baseline justify-between gap-3">
        <h2 id="liste-titre" class="m-0">Tous les rendez-vous</h2>
        <p class="m-0 text-muted" data-entretien-count><?= e($pagination->total) ?> rendez-vous</p>
    </div>

    <form method="get" action="/entretien" class="mb-5 flex flex-wrap items-end gap-3 rounded-card bg-surface/60 p-4 shadow-card" role="search" aria-label="Filtrer les rendez-vous" data-entretien-filters data-loading-submit>
        <?php if ($semaine !== null) : ?>
            <input type="hidden" name="semaine" value="<?= e($semaine) ?>">
        <?php endif ?>
        <label class="field min-w-40 flex-[2]">
            <span>Recherche</span>
            <input type="search" name="q" value="<?= e($query['q'] ?? '') ?>" placeholder="Nom, téléphone, immatriculation">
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
            <span>Statut</span>
            <select name="statut">
                <option value="">Tous</option>
                <?php foreach ($statuts as $statut) : ?>
                    <option value="<?= e($statut->value) ?>"<?= $selected('statut', $statut->value) ?>><?= e($statut->label()) ?></option>
                <?php endforeach ?>
            </select>
        </label>

        <label class="field min-w-36 flex-1">
            <span>Intervention</span>
            <select name="type">
                <option value="">Toutes</option>
                <?php foreach ($types as $type) : ?>
                    <option value="<?= e($type->value) ?>"<?= $selected('type', $type->value) ?>><?= e($type->label()) ?></option>
                <?php endforeach ?>
            </select>
        </label>

        <button type="submit" class="btn btn-outline">Filtrer</button>
        <?php if ($query !== []) : ?>
            <a class="btn btn-text" href="/entretien">Effacer</a>
        <?php endif ?>
    </form>

    <div class="group" data-entretien-table aria-live="polite">
    <?php if ($items === []) : ?>
        <p class="rounded-card border border-dashed border-slate bg-surface/60 p-8 text-center text-muted">Aucun rendez-vous pour ces critères.</p>
    <?php else : ?>
        <div class="overflow-x-auto rounded-card bg-surface/80 shadow-card group-aria-busy:opacity-60 group-aria-busy:transition-opacity">
            <table class="w-full border-collapse text-[0.9375rem]">
                <caption class="sr-only">Rendez-vous d'atelier</caption>
                <thead>
                <tr>
                    <th scope="col" class="th">Créneau</th>
                    <th scope="col" class="th">Client</th>
                    <th scope="col" class="th">Véhicule</th>
                    <th scope="col" class="th">Immatriculation</th>
                    <th scope="col" class="th">Intervention</th>
                    <th scope="col" class="th">Site</th>
                    <th scope="col" class="th">Statut</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $rdv) : ?>
                    <tr class="hover:bg-row-hover">
                        <td class="td"><?= e(format_date($rdv->jour())) ?><?= $rdv->heure() !== null ? ' à ' . e($rdv->heure()) : '' ?><?= $rdv->debutConfirme === null ? ' (souhait)' : '' ?></td>
                        <td class="td"><a href="/entretien/<?= e($rdv->id) ?>"><?= e($rdv->nomComplet()) ?></a></td>
                        <td class="td"><?= e($rdv->vehiculeLabel() ?? '—') ?></td>
                        <td class="td"><?= e($rdv->immatriculation ?? '—') ?></td>
                        <td class="td"><?= e($rdv->type->label()) ?></td>
                        <td class="td"><?= e($rdv->siteNom) ?></td>
                        <td class="td"><span class="badge badge--<?= e(strtolower($rdv->statut->value)) ?>"><?= e($rdv->statut->label()) ?></span></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>

        <?= $view->partial('partials/pagination', ['pagination' => $pagination, 'query' => $query, 'basePath' => '/entretien']) ?>
    <?php endif ?>
    </div>
</section>

<?php /* JSON non exécutable (autorisé par la CSP) ; les drapeaux JSON_HEX_* empêchent toute sortie de la balise. */ ?>
<script type="application/json" id="entretien-initial"><?= json_encode(
    $initialPage,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
) ?></script>
<?= $view->partial('partials/table-modules') ?>
<script type="module" src="<?= e(asset('js/modules/entretien-table.js')) ?>"></script>
