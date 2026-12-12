<?php
/**
 * Tableau de bord. Mise en page « bento » : 4 colonnes sur grand écran, 2 sur tablette, 1 sur mobile.
 *
 * Les graphiques sont des SVG rendus ici, côté serveur : lisibles sans JavaScript. La CSP interdit tout style en ligne ;
 * les largeurs et les angles passent donc par les attributs SVG (x, width, height, stroke-dasharray, transform).
 * Chaque graphique a une alternative textuelle (role="img" + aria-label) et une légende : la couleur ne porte jamais
 * l'information seule (formes, hachures, contours, valeurs écrites).
 *
 * @var App\Core\View\View                  $view
 * @var App\Modules\Dashboard\DashboardData $data
 */

use App\Shared\Enums\PhaseLead;

$nombre = static fn (int $n): string => number_format($n, 0, ',', ' ');
$pourcent = static fn (float $p): string => number_format($p, fmod($p, 1.0) === 0.0 ? 0 : 1, ',', '');
$plural = static fn (int $n, string $one, string $many): string => $n > 1 ? $many : $one;

// Style de chaque statut, écrit en entier (jamais construit par concaténation : Tailwind ne le détecterait pas).
// 'rect' : classes de la pastille SVG · 'swatch' : puce de la légende · 'text' : couleur du pourcentage dans la pastille.
$styles = [
    PhaseLead::Nouveau->value => ['rect' => 'fill-primary', 'swatch' => 'bg-primary', 'text' => 'fill-white'],
    PhaseLead::EnCours->value => ['rect' => 'fill-graphite', 'swatch' => 'bg-graphite', 'text' => 'fill-white'],
    PhaseLead::Avance->value => ['rect' => 'fill-surface/70', 'swatch' => 'hatch border border-slate bg-surface/70', 'text' => 'fill-ink'],
    PhaseLead::Converti->value => ['rect' => 'fill-surface/50 stroke-ink', 'swatch' => 'border-2 border-ink bg-surface/50', 'text' => 'fill-ink'],
    PhaseLead::Perdu->value => ['rect' => 'fill-sand-deep', 'swatch' => 'bg-sand-deep', 'text' => 'fill-ink'],
];

$pillsLabel = 'Répartition des demandes par statut : ' . implode(', ', array_map(
    static fn (array $row): string => $row['label'] . ' ' . $row['share'] . ' % (' . $row['count'] . ')',
    $data->statusRows,
));

$weekLabel = 'Demandes reçues par jour sur les 7 derniers jours : ' . implode(', ', array_map(
    static fn (array $day): string => ($day['today'] ? "aujourd'hui " : '') . $day['name'] . ' ' . $day['count'],
    $data->week,
));

$funnelLabel = 'Entonnoir des demandes : ' . implode(', ', array_map(
    static fn (array $step): string => $step['label'] . ' ' . $step['share'] . ' % (' . $step['count'] . ')',
    $data->funnel,
));

$conversionText = $pourcent($data->conversion);
$gaugeLabel = 'Taux de conversion : ' . $conversionText . ' % (' . $data->gagne . ' convertie' . ($data->gagne > 1 ? 's' : '') . ' sur ' . $data->total . ' demande' . ($data->total > 1 ? 's' : '') . ')';
$nouveauxRestants = max(0, $data->nouveau - count($data->recentNew));
// Demandes encore ouvertes : les trois premières étapes de l'entonnoir (Nouveau, Contacté, Rendez-vous fixé)
$enCours = array_sum(array_map(static fn (array $step): int => $step['count'], array_slice($data->funnel, 0, 3)));

// Libellés courts des types, pour les pastilles étroites du calendrier
$shortTypes = ['DEVIS' => 'Devis', 'ESSAI' => 'Essai', 'SAV' => 'SAV', 'LOCATION' => 'Location', 'CONTACT' => 'Contact'];

// Pastille d'une demande dans le calendrier : « Prénom N. » + type · modèle, lignes tronquées par « … »
// (jamais de mot coupé au milieu). Le nom complet reste dans l'info-bulle et le nom accessible du lien.
$calendarPill = static function (App\Modules\Leads\Lead $lead) use ($shortTypes): string {
    $dark = $lead->type === App\Shared\Enums\TypeLead::Essai;
    $shortName = $lead->prenom . ' ' . mb_strtoupper(mb_substr($lead->nom, 0, 1)) . '.';
    $typeLabel = $shortTypes[$lead->type->value] ?? $lead->type->label();
    $full = $lead->nomComplet() . ' — ' . $typeLabel . ($lead->modele !== null ? ' · ' . $lead->modele : '');
    $look = $dark ? 'bg-graphite text-white hover:text-white' : 'bg-surface text-ink shadow-card hover:text-ink';
    $subLook = $dark ? 'text-white/75' : 'text-muted';
    // Colonnes étroites (grand écran) : seulement le type, le modèle reste dans l'info-bulle. Mobile : type · modèle.
    $model = $lead->modele !== null ? '<span class="md:hidden"> · ' . e($lead->modele) . '</span>' : '';

    return '<a class="block min-h-11 rounded-2xl px-2.5 py-2 text-xs leading-snug md:px-1.5 ' . $look . ' transition-transform motion-safe:hover:-translate-y-0.5"'
        . ' href="/leads/' . e($lead->id) . '" title="' . e($full) . '" aria-label="' . e($full) . '">'
        . '<span class="block truncate text-xs font-medium xl:hidden">' . e($shortName) . '</span>'
        . '<span class="hidden truncate text-sm font-medium xl:block">' . e($lead->nomComplet()) . '</span>'
        . '<span class="block truncate ' . $subLook . '">' . e($typeLabel) . $model . '</span>'
        . '</a>';
};

// Pastille de chaque rubrique des grands chiffres
$bigNumbers = [
    ['value' => $data->total, 'label' => 'Demandes', 'icon' => 'users'],
    ['value' => $data->nouveau, 'label' => 'À traiter', 'icon' => 'inbox'],
    ['value' => $data->gagne, 'label' => 'Converties', 'icon' => 'trophy'],
];
?>
<h1 class="mb-6">Bonjour, <?= e($data->firstName) ?></h1>

<div class="mb-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end lg:gap-14">
    <section aria-labelledby="repartition" class="min-w-0">
        <h2 id="repartition" class="sr-only">Répartition des demandes par statut</h2>

        <svg class="h-auto w-full" viewBox="0 0 640 44" role="img" aria-label="<?= e($pillsLabel) ?>">
            <defs>
                <pattern id="hachure" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                    <line x1="0" y1="0" x2="0" y2="7" class="stroke-slate" stroke-width="1.5"/>
                </pattern>
            </defs>
            <g class="stagger">
                <?php foreach ($data->statusRows as $row) : ?>
                    <g class="origin-left [transform-box:fill-box] motion-safe:animate-grow-x">
                        <rect x="<?= e($row['x']) ?>" y="0.75" width="<?= e($row['width']) ?>" height="42.5" rx="21.25" class="<?= e($styles[$row['statut']->value]['rect']) ?>" stroke-width="1.5"/>
                        <?php if ($row['statut'] === PhaseLead::Avance) : ?>
                            <rect x="<?= e($row['x']) ?>" y="0.75" width="<?= e($row['width']) ?>" height="42.5" rx="21.25" fill="url(#hachure)" class="stroke-slate" stroke-width="1"/>
                        <?php endif ?>
                    </g>
                <?php endforeach ?>
            </g>
            <g class="motion-safe:animate-fade-in" aria-hidden="true">
                <?php foreach ($data->statusRows as $row) : ?>
                    <text x="<?= e($row['x'] + 20) ?>" y="22.5" dominant-baseline="central" class="<?= e($styles[$row['statut']->value]['text']) ?> text-[17px] max-sm:hidden"><?= e($row['share']) ?> %</text>
                <?php endforeach ?>
            </g>
        </svg>

        <ul class="mt-4 flex list-none flex-wrap gap-x-5 gap-y-2 p-0 text-[0.8125rem]">
            <?php foreach ($data->statusRows as $row) : ?>
                <li class="flex items-center gap-2">
                    <span class="inline-block h-3.5 w-6 shrink-0 rounded-full <?= e($styles[$row['statut']->value]['swatch']) ?>" aria-hidden="true"></span>
                    <span><?= e($row['label']) ?></span>
                    <strong class="font-medium"><?= e($row['share']) ?> %</strong>
                    <span class="text-muted">(<?= e($nombre($row['count'])) ?>)</span>
                </li>
            <?php endforeach ?>
        </ul>
    </section>

    <section aria-labelledby="chiffres">
        <h2 id="chiffres" class="sr-only">Chiffres clés</h2>
        <dl class="m-0 flex flex-wrap gap-x-10 gap-y-4">
            <?php foreach ($bigNumbers as $big) : ?>
                <div class="flex flex-col-reverse gap-1">
                    <dt class="flex items-center gap-2 text-[0.8125rem]">
                        <span class="grid size-7 place-items-center rounded-full bg-sand text-ink"><?= $view->partial('partials/icon', ['name' => $big['icon'], 'class' => 'size-4']) ?></span>
                        <?= e($big['label']) ?>
                    </dt>
                    <dd class="m-0 text-[3.5rem] leading-none font-light tracking-tight tabular-nums md:text-[4rem]"><?= e($nombre($big['value'])) ?></dd>
                </div>
            <?php endforeach ?>
        </dl>
    </section>
</div>

<div class="stagger grid gap-4 md:grid-cols-2 xl:grid-cols-4">
    <?php /* ---- Compte ---- */ ?>
    <section class="card flex flex-col motion-safe:animate-rise" aria-labelledby="compte">
        <h2 id="compte" class="mb-5">Compte</h2>
        <div class="grid flex-1 place-items-center gap-3 py-2 text-center">
            <span class="grid size-28 place-items-center rounded-full bg-linear-to-br from-primary to-primary-deep text-4xl font-light tracking-wide text-white shadow-glow" aria-hidden="true"><?= e($data->initials) ?></span>
            <div>
                <p class="m-0 text-2xl leading-tight font-light break-words"><?= e($data->userName) ?></p>
                <p class="mt-1 mb-0 text-muted"><?= e($data->roleLabel) ?></p>
            </div>
            <p class="m-0 rounded-full bg-sand px-4 py-1.5 text-[0.8125rem]">
                <?= e($data->siteCount) ?> <?= e($plural($data->siteCount, 'site visible', 'sites visibles')) ?>
            </p>
        </div>
    </section>

    <?php /* ---- Cette semaine : barres fines en pointillés, une par jour ---- */ ?>
    <section class="card motion-safe:animate-rise" aria-labelledby="semaine">
        <div class="flex items-start justify-between gap-3">
            <h2 id="semaine">Cette semaine</h2>
            <a class="icon-btn -mt-1 -mr-1" href="/leads" aria-label="Voir toutes les demandes"><?= $view->partial('partials/icon', ['name' => 'arrow-up-right', 'class' => 'size-5']) ?></a>
        </div>
        <p class="m-0 flex items-end gap-3">
            <span class="text-[3.25rem] leading-none font-light tabular-nums"><?= e($nombre($data->weekTotal)) ?></span>
            <span class="pb-1 text-[0.8125rem] leading-tight text-muted">demandes reçues<br>ces 7 derniers jours</span>
        </p>

        <svg class="mt-3 h-auto w-full" viewBox="0 0 270 172" role="img" aria-label="<?= e($weekLabel) ?>">
            <?php foreach ($data->week as $i => $day) : ?>
                <?php $cx = round(22 + $i * 37.67, 2); ?>
                <line x1="<?= e($cx) ?>" y1="36" x2="<?= e($cx) ?>" y2="128" class="stroke-slate opacity-70" stroke-width="3" stroke-linecap="round" stroke-dasharray="0.1 8" aria-hidden="true"/>
            <?php endforeach ?>
            <g class="stagger">
                <?php foreach ($data->week as $i => $day) : ?>
                    <?php if ($day['height'] > 0) : ?>
                        <rect x="<?= e(round(18 + $i * 37.67, 2)) ?>" y="<?= e(128 - $day['height']) ?>" width="8" height="<?= e($day['height']) ?>" rx="4"
                              class="<?= $day['today'] ? 'fill-primary' : 'fill-graphite' ?> origin-bottom [transform-box:fill-box] motion-safe:animate-grow-y"/>
                    <?php endif ?>
                <?php endforeach ?>
            </g>
            <?php foreach ($data->week as $i => $day) : ?>
                <?php $cx = round(22 + $i * 37.67, 2); ?>
                <circle cx="<?= e($cx) ?>" cy="142" r="3" class="<?= $day['today'] ? 'fill-primary' : 'fill-ink' ?>" aria-hidden="true"/>
                <text x="<?= e($cx) ?>" y="164" text-anchor="middle" class="<?= $day['today'] ? 'fill-ink font-medium' : 'fill-muted' ?> text-[12px]" aria-hidden="true"><?= e($day['initial']) ?></text>
                <?php if ($day['today']) : ?>
                    <?php $top = 128 - $day['height']; ?>
                    <g class="motion-safe:animate-fade-in" aria-hidden="true">
                        <rect x="<?= e($cx - 22) ?>" y="<?= e($top - 34) ?>" width="44" height="24" rx="12" class="fill-primary"/>
                        <text x="<?= e($cx) ?>" y="<?= e($top - 22) ?>" text-anchor="middle" dominant-baseline="central" class="fill-white text-[13px] font-medium"><?= e($day['count']) ?></text>
                    </g>
                <?php endif ?>
            <?php endforeach ?>
        </svg>
    </section>

    <?php /* ---- Taux de conversion : jauge circulaire à fines graduations ---- */ ?>
    <section class="card motion-safe:animate-rise" aria-labelledby="conversion">
        <div class="flex items-start justify-between gap-3">
            <h2 id="conversion">Taux de conversion</h2>
            <a class="icon-btn -mt-1 -mr-1" href="/leads?statut=CONVERTI" aria-label="Voir les demandes converties"><?= $view->partial('partials/icon', ['name' => 'arrow-up-right', 'class' => 'size-5']) ?></a>
        </div>
        <div class="relative mx-auto aspect-square w-full max-w-[210px]">
            <svg class="size-full" viewBox="0 0 200 200" role="img" aria-label="<?= e($gaugeLabel) ?>">
                <circle cx="100" cy="100" r="92" fill="none" class="stroke-slate" stroke-width="7" stroke-dasharray="1.4 5.02" transform="rotate(-90 100 100)"/>
                <circle cx="100" cy="100" r="78" fill="none" class="stroke-slate/35" stroke-width="16"/>
                <?php if ($data->gaugeArc > 0) : ?>
                    <g class="origin-center [transform-box:fill-box] motion-safe:animate-sweep">
                        <circle cx="100" cy="100" r="78" fill="none" class="stroke-primary" stroke-width="16" stroke-linecap="round"
                                stroke-dasharray="<?= e($data->gaugeArc) ?> <?= e(round($data->gaugeCircumference, 2)) ?>" transform="rotate(-90 100 100)"/>
                    </g>
                <?php endif ?>
            </svg>
            <div class="absolute inset-0 grid place-content-center text-center" aria-hidden="true">
                <p class="m-0 text-[2.75rem] leading-none font-light tabular-nums"><?= e($conversionText) ?><span class="text-2xl">%</span></p>
                <p class="mt-1 mb-0 text-[0.8125rem] text-muted">converties</p>
            </div>
        </div>
        <p class="mt-3 mb-0 text-center text-[0.8125rem] text-muted"><?= e($nombre($data->gagne)) ?> convertie<?= $data->gagne > 1 ? 's' : '' ?> sur <?= e($nombre($data->total)) ?> demande<?= $data->total > 1 ? 's' : '' ?></p>
    </section>

    <?php /* ---- Entonnoir : barres segmentées, pourcentages au-dessus ---- */ ?>
    <section class="card motion-safe:animate-rise" aria-labelledby="entonnoir">
        <div class="flex items-baseline justify-between gap-3">
            <h2 id="entonnoir">Entonnoir</h2>
            <p class="m-0 text-right text-[2.5rem] leading-none font-light tabular-nums"><?= e($nombre($enCours)) ?><span class="block text-[0.8125rem] leading-tight font-normal text-muted">en cours</span></p>
        </div>

        <svg class="mt-3 h-auto w-full" viewBox="0 0 300 66" role="img" aria-label="<?= e($funnelLabel) ?>">
            <g aria-hidden="true">
                <?php foreach ($data->funnel as $step) : ?>
                    <text x="<?= e($step['x'] + 4) ?>" y="12" class="fill-ink text-[13px]"><?= e($step['share']) ?>%</text>
                <?php endforeach ?>
            </g>
            <g class="stagger">
                <?php
                $funnelStyles = [
                    'fill-primary',
                    'fill-graphite',
                    'fill-slate',
                    'fill-surface/50 stroke-ink',
                ];
                foreach ($data->funnel as $i => $step) : ?>
                    <rect x="<?= e($step['x']) ?>" y="22" width="<?= e($step['width']) ?>" height="42" rx="21" stroke-width="1.5"
                          class="<?= e($funnelStyles[$i]) ?> origin-left [transform-box:fill-box] motion-safe:animate-grow-x"/>
                <?php endforeach ?>
            </g>
        </svg>

        <ol class="mt-3 mb-0 grid list-none gap-1.5 p-0 text-[0.8125rem]">
            <?php
            $funnelSwatches = ['bg-primary', 'bg-graphite', 'bg-slate', 'border-2 border-ink bg-surface/50'];
            foreach ($data->funnel as $i => $step) : ?>
                <li class="flex items-center gap-2">
                    <span class="inline-block h-3.5 w-6 shrink-0 rounded-full <?= e($funnelSwatches[$i]) ?>" aria-hidden="true"></span>
                    <span class="flex-1"><?= e($step['label']) ?></span>
                    <strong class="font-medium tabular-nums"><?= e($step['share']) ?> %</strong>
                    <span class="w-8 text-right text-muted tabular-nums"><?= e($nombre($step['count'])) ?></span>
                </li>
            <?php endforeach ?>
        </ol>
    </section>

    <?php /* ---- Calendrier de la semaine : demandes avec une date souhaitée ---- */ ?>
    <?php if ($data->showLeadDetails) : ?>
    <section class="card motion-safe:animate-rise md:col-span-2 xl:col-span-4 xl:p-8" id="calendrier" aria-labelledby="calendrier-titre">
        <div class="mb-5 flex items-center justify-between gap-3">
            <a class="icon-btn" href="/?semaine=<?= e($data->previousWeekParam) ?>#calendrier" aria-label="Semaine précédente"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-5']) ?></a>
            <div class="min-w-0 text-center">
                <h2 id="calendrier-titre" class="m-0 text-xl"><?= e($data->weekLabel) ?></h2>
                <p class="m-0 text-[0.8125rem] text-muted">
                    <?= e($data->calendarCount) ?> <?= e($plural($data->calendarCount, 'demande avec une date souhaitée', 'demandes avec une date souhaitée')) ?>
                </p>
                <?php if (!$data->isCurrentWeek) : ?>
                    <a class="btn btn-outline btn-sm mt-2" href="/#calendrier">Revenir à cette semaine</a>
                <?php endif ?>
            </div>
            <a class="icon-btn" href="/?semaine=<?= e($data->nextWeekParam) ?>#calendrier" aria-label="Semaine suivante"><?= $view->partial('partials/icon', ['name' => 'chevron-right', 'class' => 'size-5']) ?></a>
        </div>

        <?php if ($data->calendarCount === 0) : ?>
            <div class="grid place-items-center gap-2 rounded-2xl border border-dashed border-slate px-4 py-10 text-center">
                <span class="grid size-12 place-items-center rounded-full bg-sand"><?= $view->partial('partials/icon', ['name' => 'location', 'class' => 'size-6']) ?></span>
                <p class="m-0 text-lg font-light">Rien de prévu sur ces 7 jours</p>
                <p class="m-0 max-w-sm text-[0.8125rem] text-muted">Les essais, rendez-vous SAV et locations dont le client a choisi une date apparaissent ici.</p>
            </div>
        <?php else : ?>
            <ol class="m-0 grid list-none gap-3 p-0 md:grid-cols-7 md:gap-0">
                <?php foreach ($data->calendar as $day) : ?>
                    <li class="min-w-0 md:border-l md:border-dashed md:border-slate md:px-1 md:first:border-l-0 <?= $day['leads'] === [] ? 'max-md:hidden' : '' ?>">
                        <p class="m-0 mb-2 flex items-center gap-2 md:grid md:justify-items-center md:gap-0.5 md:text-center">
                            <span class="text-[0.8125rem] <?= $day['today'] ? 'font-medium text-ink' : 'text-muted' ?>"><?= e($day['name']) ?></span>
                            <span class="grid size-8 place-items-center rounded-full text-base tabular-nums <?= $day['today'] ? 'bg-graphite font-medium text-white' : '' ?>">
                                <?= e($day['number']) ?>
                                <?php if ($day['today']) : ?><span class="sr-only"> (aujourd'hui)</span><?php endif ?>
                            </span>
                        </p>
                        <?php $visibleLeads = array_slice($day['leads'], 0, 4); ?>
                        <?php $hiddenLeads = array_slice($day['leads'], 4); ?>
                        <ul class="m-0 grid list-none grid-cols-1 gap-1.5 p-0">
                            <?php foreach ($visibleLeads as $lead) : ?>
                                <li><?= $calendarPill($lead) ?></li>
                            <?php endforeach ?>
                        </ul>
                        <?php if ($hiddenLeads !== []) : ?>
                            <?php /* Au-delà de 4 demandes par jour : le reste est replié (la cellule garde une hauteur raisonnable) */ ?>
                            <details class="mt-1.5">
                                <summary class="grid min-h-11 list-none place-items-center rounded-full px-2 text-center text-xs text-muted hover:text-ink md:min-h-8 [&::-webkit-details-marker]:hidden">
                                    +<?= e(count($hiddenLeads)) ?> <?= count($hiddenLeads) > 1 ? 'autres' : 'autre' ?>
                                </summary>
                                <ul class="m-0 mt-1.5 grid list-none grid-cols-1 gap-1.5 p-0">
                                    <?php foreach ($hiddenLeads as $lead) : ?>
                                        <li><?= $calendarPill($lead) ?></li>
                                    <?php endforeach ?>
                                </ul>
                            </details>
                        <?php endif ?>
                    </li>
                <?php endforeach ?>
            </ol>
        <?php endif ?>
    </section>

    <?php /* ---- Par site : accordéon natif (details / summary), séparateurs en pointillés ---- */ ?>
    <?php endif ?>

    <section class="card motion-safe:animate-rise md:col-span-2" aria-labelledby="par-site">
        <h2 id="par-site" class="mb-2">Par site</h2>

        <?php if ($data->sites === []) : ?>
            <p class="m-0 rounded-2xl border border-dashed border-slate p-4 text-center text-muted">Aucun site ne vous est attribué pour le moment.</p>
        <?php else : ?>
            <div class="border-t border-dashed border-slate">
                <?php foreach ($data->sites as $i => $site) : ?>
                    <details class="group border-b border-dashed border-slate" name="par-site"<?= $i === 0 ? ' open' : '' ?>>
                        <summary class="flex min-h-12 list-none items-center justify-between gap-3 rounded-xl py-2 text-base marker:hidden [&::-webkit-details-marker]:hidden">
                            <span class="min-w-0 flex-1 break-words"><?= e($site['nom']) ?></span>
                            <span class="rounded-full bg-sand px-3 py-0.5 text-[0.8125rem] tabular-nums"><?= e($nombre($site['total'])) ?> <span class="sr-only"><?= e($plural($site['total'], 'demande', 'demandes')) ?></span></span>
                            <?= $view->partial('partials/icon', ['name' => 'chevron-down', 'class' => 'size-5 shrink-0 transition-transform group-open:rotate-180']) ?>
                        </summary>
                        <div class="pb-4">
                            <dl class="m-0 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-[0.8125rem]">
                                <?php foreach ($site['statuts'] as $statut) : ?>
                                    <dt class="text-muted"><?= e($statut['label']) ?></dt>
                                    <dd class="m-0 text-right font-medium tabular-nums"><?= e($nombre($statut['count'])) ?></dd>
                                <?php endforeach ?>
                            </dl>
                            <p class="mt-3 mb-0"><a class="btn btn-outline btn-sm" href="/leads?site=<?= e($site['id']) ?>">Voir les demandes<span class="sr-only"> de <?= e($site['nom']) ?></span></a></p>
                        </div>
                    </details>
                <?php endforeach ?>
            </div>
        <?php endif ?>

        <p class="mt-4 mb-0 flex items-center gap-2 text-[0.9375rem]">
            <?= $view->partial('partials/icon', ['name' => 'image', 'class' => 'size-5 shrink-0 text-muted']) ?>
            <a class="inline-flex min-h-11 items-center text-ink hover:text-primary-deep" href="/medias">Médiathèque : <?= e($nombre($data->mediaCount)) ?> <?= e($plural($data->mediaCount, 'image', 'images')) ?></a>
        </p>
    </section>

    <?php /* ---- À traiter : les nouvelles demandes les plus récentes (carte sombre) ---- */ ?>
    <?php if ($data->showLeadDetails) : ?>
    <section class="card-dark flex flex-col motion-safe:animate-rise md:col-span-2" aria-labelledby="a-traiter">
        <div class="mb-4 flex items-baseline justify-between gap-3">
            <h2 id="a-traiter" class="m-0">À traiter</h2>
            <p class="m-0 text-[2rem] leading-none font-light tabular-nums" aria-label="<?= e(count($data->recentNew)) ?> affichées sur <?= e($data->nouveau) ?>"><?= e(count($data->recentNew)) ?>/<?= e($data->nouveau) ?></p>
        </div>

        <?php if ($data->recentNew === []) : ?>
            <div class="grid flex-1 place-content-center place-items-center gap-2 py-8 text-center">
                <span class="grid size-14 place-items-center rounded-full bg-white/10"><?= $view->partial('partials/icon', ['name' => 'check', 'class' => 'size-7']) ?></span>
                <p class="m-0 text-xl font-light">Tout est à jour</p>
                <p class="m-0 max-w-[16rem] text-[0.8125rem] text-white/75">Aucune nouvelle demande en attente. Les prochaines apparaîtront ici.</p>
            </div>
        <?php else : ?>
            <ul class="m-0 grid list-none grid-cols-1 gap-1 p-0">
                <?php foreach ($data->recentNew as $i => $lead) : ?>
                    <li>
                        <a class="flex min-h-14 items-center gap-3 rounded-2xl p-2 transition-transform hover:bg-white/10 motion-safe:hover:translate-x-0.5" href="/leads/<?= e($lead->id) ?>">
                            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-white/10"><?= $view->partial('partials/icon', ['name' => strtolower($lead->type->value), 'class' => 'size-5']) ?></span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-[0.9375rem] leading-tight break-words"><?= e($lead->nomComplet()) ?></span>
                                <span class="block text-xs leading-snug text-white/75"><?= e($lead->type->label()) ?> · <?= e($data->recentTimes[$i] ?? '') ?></span>
                            </span>
                            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-white text-graphite">
                                <?= $view->partial('partials/icon', ['name' => 'arrow-up-right', 'class' => 'size-4']) ?>
                                <span class="sr-only">Ouvrir la demande</span>
                            </span>
                        </a>
                    </li>
                <?php endforeach ?>
            </ul>
            <p class="mt-4 mb-0 flex flex-wrap items-center justify-between gap-2 text-[0.8125rem] text-white/75">
                <?php if ($nouveauxRestants > 0) : ?>
                    <span>+ <?= e($nouveauxRestants) ?> autre<?= $nouveauxRestants > 1 ? 's' : '' ?></span>
                <?php else : ?>
                    <span></span>
                <?php endif ?>
                <a class="btn btn-outline btn-sm border-white/50 text-white hover:bg-white/10 hover:text-white" href="/leads?statut=NOUVEAU">Voir les nouvelles demandes</a>
            </p>
        <?php endif ?>
    </section>
    <?php endif ?>
</div>

<script type="module" src="<?= e(asset('js/modules/dashboard-calendar.js')) ?>"></script>
