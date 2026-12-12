<?php
/**
 * @var App\Core\View\View                                      $view
 * @var list<App\Modules\Leads\AssignmentRule>                  $rules
 * @var list<App\Modules\Sites\Site>                            $sites
 * @var list<array{id: string, nom: string, sites: list<string>}> $commercials
 * @var list<App\Shared\Enums\TypeLead>                         $types
 * @var list<App\Modules\Leads\ModeAttribution>                 $modes
 * @var string                                                  $csrfToken
 */
$csrf = '<input type="hidden" name="_csrf" value="' . e($csrfToken) . '">';
?>
<p class="mb-5"><a class="inline-flex min-h-11 items-center gap-1 rounded-full bg-surface/70 pr-5 pl-3 text-ink shadow-card hover:text-primary-deep" href="/leads"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-4']) ?>Demandes</a></p>

<h1>Attribution automatique</h1>
<p class="max-w-3xl text-muted">
    À la réception d'une demande, la première règle active qui correspond (priorité la plus petite d'abord) choisit le commercial.
    Sans règle qui correspond, ou sans commercial actif rattaché au site, la demande reste « Nouveau » et s'attribue à la main.
    Le commercial reçoit une notification dans le back-office.
</p>

<div class="grid gap-4 min-[1000px]:grid-cols-[3fr_2fr]">
    <section class="card" aria-labelledby="regles">
        <h2 id="regles">Règles</h2>
        <?php if ($rules === []) : ?>
            <p class="m-0 text-muted">Aucune règle : toutes les demandes arrivent « Nouveau », sans commercial.</p>
        <?php else : ?>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-[0.9375rem]">
                    <thead>
                    <tr>
                        <th scope="col" class="th">Priorité</th>
                        <th scope="col" class="th">Site</th>
                        <th scope="col" class="th">Si…</th>
                        <th scope="col" class="th">Alors</th>
                        <th scope="col" class="th">État</th>
                        <th scope="col" class="th"><span class="sr-only">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rules as $rule) : ?>
                        <tr class="<?= $rule->actif ? '' : 'opacity-60' ?>">
                            <td class="td tabular-nums"><?= e($rule->priorite) ?></td>
                            <td class="td"><?= e($rule->siteNom) ?></td>
                            <td class="td"><?= e(implode(' · ', array_filter([$rule->type?->label() ?? 'Tous types', $rule->agence !== null ? 'agence ' . $rule->agence : null]))) ?></td>
                            <td class="td"><?= e($rule->mode === App\Modules\Leads\ModeAttribution::Fixe ? ($rule->userNom ?? '?') : $rule->mode->label()) ?></td>
                            <td class="td"><?= $rule->actif ? 'Active' : 'Désactivée' ?></td>
                            <td class="td">
                                <div class="flex flex-wrap gap-2">
                                    <form method="post" action="/leads/regles/<?= e($rule->id) ?>/basculer" class="m-0">
                                        <?= $csrf ?>
                                        <button type="submit" class="btn btn-text btn-sm"><?= $rule->actif ? 'Désactiver' : 'Activer' ?></button>
                                    </form>
                                    <form method="post" action="/leads/regles/<?= e($rule->id) ?>/supprimer" class="m-0 flex items-center gap-2">
                                        <?= $csrf ?>
                                        <label class="flex items-center gap-1 text-[0.8125rem]"><input class="size-4 accent-primary-deep" type="checkbox" name="confirmer" value="1" required> Confirmer</label>
                                        <button type="submit" class="btn btn-text btn-sm">Supprimer</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
    </section>

    <section class="card" aria-labelledby="ajout">
        <h2 id="ajout">Ajouter une règle</h2>
        <form method="post" action="/leads/regles" class="form" data-loading-submit>
            <?= $csrf ?>
            <label class="field">
                <span>Site</span>
                <select name="site" required>
                    <?php foreach ($sites as $site) : ?>
                        <option value="<?= e($site->id) ?>"><?= e($site->nom) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label class="field">
                <span>Type de demande</span>
                <select name="type">
                    <option value="">Tous les types</option>
                    <?php foreach ($types as $type) : ?>
                        <option value="<?= e($type->value) ?>"><?= e($type->label()) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label class="field">
                <span>Agence (facultatif, telle qu'envoyée par le formulaire)</span>
                <input type="text" name="agence" maxlength="120" placeholder="Ex. Marcory">
            </label>
            <label class="field">
                <span>Attribuer</span>
                <select name="mode" required>
                    <?php foreach ($modes as $mode) : ?>
                        <option value="<?= e($mode->value) ?>"><?= e($mode->label()) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label class="field">
                <span>Commercial (si « un commercial désigné »)</span>
                <select name="commercial">
                    <option value="">—</option>
                    <?php foreach ($commercials as $commercial) : ?>
                        <option value="<?= e($commercial['id']) ?>"><?= e($commercial['nom']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label class="field">
                <span>Priorité (1 = essayée en premier)</span>
                <input type="number" name="priorite" min="1" max="999" value="100">
            </label>
            <button type="submit" class="btn btn-primary justify-self-start">Ajouter la règle</button>
        </form>
    </section>
</div>
