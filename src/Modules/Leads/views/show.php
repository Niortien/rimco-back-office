<?php
/**
 * @var App\Core\View\View                                                                          $view
 * @var App\Modules\Leads\Lead                                                                       $lead
 * @var list<array{type: string, payload: array<string, mixed>, auteur: ?string, created_at: string}> $history
 * @var string                                                                                       $csrfToken
 * @var list<App\Modules\Entretien\RendezVous>                                                      $rendezVous rendez-vous d'atelier créés depuis cette demande
 * @var bool                                                                                         $canCreateRendezVous
 */
$details = [
    'Type' => $lead->type->label(),
    'Site' => $lead->siteNom,
    'Téléphone' => $lead->telephone,
    'E-mail' => $lead->email,
    'Modèle' => $lead->modele,
    'Agence' => $lead->agence,
    'Date souhaitée' => $lead->dateSouhaitee !== null ? format_date($lead->dateSouhaitee) : null,
    'Reçue le' => format_datetime($lead->createdAt),
    'Campagne' => $lead->utmCampaign,
    'Provenance' => implode(' / ', array_filter([$lead->utmSource, $lead->utmMedium])) ?: null,
];
?>
<p class="mb-5"><a class="inline-flex min-h-11 items-center gap-1 rounded-full bg-surface/70 pr-5 pl-3 text-ink shadow-card hover:text-primary-deep" href="/leads"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-4']) ?>Toutes les demandes</a></p>

<div class="mb-4 flex flex-wrap items-baseline justify-between gap-3">
    <h1 class="m-0"><?= e($lead->nomComplet()) ?></h1>
    <span class="badge badge--<?= e(strtolower($lead->statut->value)) ?>"><?= e($lead->statut->label()) ?></span>
</div>

<div class="grid gap-4 min-[900px]:grid-cols-[3fr_2fr]">
    <section class="card" aria-labelledby="infos">
        <h2 id="infos">Informations</h2>
        <dl class="m-0 grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-2">
            <?php foreach ($details as $label => $value) : ?>
                <?php if ($value !== null && $value !== '') : ?>
                    <dt class="text-[0.8125rem] text-muted"><?= e($label) ?></dt>
                    <dd class="m-0 break-words"><?= e($value) ?></dd>
                <?php endif ?>
            <?php endforeach ?>
        </dl>

        <?php if ($lead->type === App\Shared\Enums\TypeLead::Sav || $rendezVous !== []) : ?>
            <h3>Atelier</h3>
            <?php if ($rendezVous !== []) : ?>
                <ul class="m-0 mb-3 grid list-none gap-2 p-0">
                    <?php foreach ($rendezVous as $rdv) : ?>
                        <li class="flex flex-wrap items-center gap-2">
                            <a href="/entretien/<?= e($rdv->id) ?>"><?= e($rdv->type->label()) ?> · <?= e(format_date($rdv->jour())) ?><?= $rdv->heure() !== null ? ' à ' . e($rdv->heure()) : '' ?></a>
                            <span class="badge badge--<?= e(strtolower($rdv->statut->value)) ?>"><?= e($rdv->statut->label()) ?></span>
                        </li>
                    <?php endforeach ?>
                </ul>
            <?php endif ?>
            <?php if ($lead->type === App\Shared\Enums\TypeLead::Sav && $canCreateRendezVous) : ?>
                <a class="btn btn-primary gap-1.5" href="/entretien/nouveau?lead=<?= e($lead->id) ?>"><?= $view->partial('partials/icon', ['name' => 'sav', 'class' => 'size-4']) ?>Créer un rendez-vous</a>
            <?php endif ?>
        <?php endif ?>

        <?php if ($lead->message !== null) : ?>
            <h3>Message</h3>
            <p class="m-0 break-words"><?= nl2br(e($lead->message)) ?></p>
        <?php endif ?>
    </section>

    <section class="card" aria-labelledby="suivi">
        <h2 id="suivi">Suivi</h2>

        <?php if ($lead->statut->nextAllowed() === []) : ?>
            <p class="m-0 text-muted">Demande clôturée.</p>
        <?php else : ?>
            <form method="post" action="/leads/<?= e($lead->id) ?>/statut" class="form" data-loading-submit>
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                <label class="field">
                    <span>Nouveau statut</span>
                    <select name="statut" required>
                        <?php foreach ($lead->statut->nextAllowed() as $statut) : ?>
                            <option value="<?= e($statut->value) ?>"><?= e($statut->label()) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label class="field">
                    <span>Note (facultatif)</span>
                    <textarea name="note" rows="3" maxlength="1000" placeholder="Ex. rappelé, RDV jeudi 10 h à l'agence de Cocody"></textarea>
                </label>
                <button type="submit" class="btn btn-primary">Enregistrer</button>
            </form>
        <?php endif ?>

        <h3>Historique</h3>
        <ol class="m-0 grid list-none gap-3 p-0">
            <?php foreach ($history as $event) : ?>
                <li class="border-l-2 border-dashed border-slate pl-3">
                    <time class="block text-[0.8125rem] text-muted"><?= e(format_datetime($event['created_at'])) ?></time>
                    <?php if ($event['type'] === 'CREATION') : ?>
                        Demande reçue
                    <?php elseif ($event['type'] === 'STATUT') : ?>
                        <?= e($event['auteur'] ?? 'Quelqu\'un') ?> :
                        <?= e(App\Shared\Enums\StatutLead::tryFrom((string) ($event['payload']['de'] ?? ''))?->label() ?? '?') ?>
                        → <?= e(App\Shared\Enums\StatutLead::tryFrom((string) ($event['payload']['vers'] ?? ''))?->label() ?? '?') ?>
                        <?php if (!empty($event['payload']['note'])) : ?>
                            <q><?= e((string) $event['payload']['note']) ?></q>
                        <?php endif ?>
                    <?php elseif ($event['type'] === 'RENDEZ_VOUS') : ?>
                        <?= e($event['auteur'] ?? 'Quelqu\'un') ?> : rendez-vous d'atelier créé
                        <?php if (is_string($event['payload']['id'] ?? null)) : ?>
                            (<a href="/entretien/<?= e($event['payload']['id']) ?>">voir</a>)
                        <?php endif ?>
                    <?php else : ?>
                        <?= e($event['type']) ?>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ol>
    </section>
</div>
