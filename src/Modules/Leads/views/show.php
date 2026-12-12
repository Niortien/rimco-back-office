<?php
/**
 * @var App\Core\View\View                                                                          $view
 * @var App\Modules\Leads\Lead                                                                       $lead
 * @var list<array{type: string, payload: array<string, mixed>, auteur: ?string, created_at: string}> $history
 * @var list<array{canal: App\Modules\Leads\CanalContact, resultat: App\Modules\Leads\ResultatContact, note: ?string, auteur: ?string, created_at: string}> $activities
 * @var App\Modules\Leads\TestDrive|null                                                             $testDrive
 * @var bool                                                                                         $canUpdate
 * @var bool                                                                                         $canAssign
 * @var list<array{id: string, nom: string}>                                                         $assignable
 * @var list<App\Shared\Enums\MotifPerte>                                                            $motifs
 * @var string                                                                                       $now
 * @var string                                                                                       $csrfToken
 * @var list<App\Modules\Entretien\RendezVous>                                                      $rendezVous rendez-vous d'atelier créés depuis cette demande
 * @var bool                                                                                         $canCreateRendezVous
 */
use App\Modules\Leads\CanalContact;
use App\Modules\Leads\ResultatContact;
use App\Modules\Leads\StatutEssai;
use App\Shared\Enums\MotifPerte;
use App\Shared\Enums\StatutLead;
use App\Shared\Enums\TypeLead;

$details = [
    'Type' => $lead->type->label(),
    'Site' => $lead->siteNom,
    'Téléphone' => $lead->telephone,
    'E-mail' => $lead->email,
    'Modèle' => $lead->modele,
    'Agence' => $lead->agence,
    'Date souhaitée' => $lead->dateSouhaitee !== null ? format_date($lead->dateSouhaitee) : null,
    'Reçue le' => format_datetime($lead->createdAt),
    'Commercial' => $lead->assigneNom ?? 'Non attribuée',
    'Dernier contact' => $lead->dernierContactAt !== null ? format_datetime($lead->dernierContactAt) : 'Jamais',
    'Motif de perte' => $lead->motifPerte?->label(),
    'Campagne' => $lead->utmCampaign,
    'Provenance' => implode(' / ', array_filter([$lead->utmSource, $lead->utmMedium])) ?: null,
];
$csrf = '<input type="hidden" name="_csrf" value="' . e($csrfToken) . '">';
$base = '/leads/' . $lead->id;
$essaiStatut = $testDrive->statut ?? StatutEssai::AConfirmer;
$showEssai = $testDrive !== null || $lead->type === TypeLead::Essai;
$digits = preg_replace('/\D+/', '', $lead->telephone) ?? '';
$whatsapp = strlen($digits) === 10 ? '225' . $digits : $digits;
?>
<p class="mb-5"><a class="inline-flex min-h-11 items-center gap-1 rounded-full bg-surface/70 pr-5 pl-3 text-ink shadow-card hover:text-primary-deep" href="/leads"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-4']) ?>Toutes les demandes</a></p>

<div class="mb-4 flex flex-wrap items-baseline justify-between gap-3">
    <h1 class="m-0"><?= e($lead->nomComplet()) ?></h1>
    <span class="<?= e($lead->statut->badgeClass()) ?>"><?= e($lead->statut->label()) ?></span>
</div>

<?php if ($lead->doublonDe !== null) : ?>
    <p class="mb-4 rounded-card border border-dashed border-slate bg-surface/70 p-4" role="note">
        Même numéro déjà reçu sur ce site il y a moins de 30 jours.
        <a href="/leads/<?= e($lead->doublonDe) ?>">Voir la demande précédente</a> avant de rappeler.
    </p>
<?php endif ?>

<?php if ($lead->prochaineAction !== null) : ?>
    <p class="mb-4 rounded-card p-4 shadow-card <?= $lead->relanceEnRetard($now) ? 'bg-primary text-white' : 'bg-surface/80' ?>">
        <strong>Prochaine action :</strong> <?= e($lead->prochaineAction) ?>
        <?php if ($lead->prochaineActionLe !== null) : ?>
            · <?= e(format_datetime($lead->prochaineActionLe)) ?><?= $lead->relanceEnRetard($now) ? ' (en retard)' : '' ?>
        <?php endif ?>
    </p>
<?php endif ?>

<div class="grid gap-4 min-[900px]:grid-cols-[3fr_2fr]">
    <div class="grid content-start gap-4">
        <section class="card" aria-labelledby="infos">
            <h2 id="infos">Informations</h2>
            <p class="mb-4 flex flex-wrap gap-2">
                <a class="btn btn-primary btn-sm" href="tel:<?= e($lead->telephone) ?>">Appeler</a>
                <?php if ($whatsapp !== '') : ?>
                    <a class="btn btn-outline btn-sm" href="https://wa.me/<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a>
                <?php endif ?>
                <?php if ($lead->email !== null) : ?>
                    <a class="btn btn-outline btn-sm" href="mailto:<?= e($lead->email) ?>">E-mail</a>
                <?php endif ?>
            </p>
            <dl class="m-0 grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-2">
                <?php foreach ($details as $label => $value) : ?>
                    <?php if ($value !== null && $value !== '') : ?>
                        <dt class="text-[0.8125rem] text-muted"><?= e($label) ?></dt>
                        <dd class="m-0 break-words"><?= e($value) ?></dd>
                    <?php endif ?>
                <?php endforeach ?>
            </dl>

            <?php if ($lead->message !== null) : ?>
                <h3>Message</h3>
                <p class="m-0 break-words"><?= nl2br(e($lead->message)) ?></p>
            <?php endif ?>

            <?php if ($lead->type === TypeLead::Sav || $rendezVous !== []) : ?>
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
                <?php if ($lead->type === TypeLead::Sav && $canCreateRendezVous) : ?>
                    <a class="btn btn-primary gap-1.5" href="/entretien/nouveau?lead=<?= e($lead->id) ?>"><?= $view->partial('partials/icon', ['name' => 'sav', 'class' => 'size-4']) ?>Créer un rendez-vous</a>
                <?php endif ?>
            <?php endif ?>
        </section>

        <?php if ($showEssai) : ?>
            <section class="card" aria-labelledby="essai">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="essai" class="m-0">Essai routier</h2>
                    <span class="<?= e($essaiStatut->badgeClass()) ?>"><?= e($essaiStatut->label()) ?></span>
                </div>
                <dl class="mt-3 mb-0 grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-2">
                    <?php if (($testDrive->modele ?? $lead->modele) !== null) : ?>
                        <dt class="text-[0.8125rem] text-muted">Modèle</dt><dd class="m-0"><?= e($testDrive->modele ?? $lead->modele) ?></dd>
                    <?php endif ?>
                    <?php if (($testDrive->dateSouhaitee ?? null) !== null) : ?>
                        <dt class="text-[0.8125rem] text-muted">Souhaité le</dt><dd class="m-0"><?= e(format_date($testDrive->dateSouhaitee)) ?></dd>
                    <?php endif ?>
                    <?php if (($testDrive->datePrevue ?? null) !== null) : ?>
                        <dt class="text-[0.8125rem] text-muted">Prévu le</dt><dd class="m-0"><?= e(format_datetime($testDrive->datePrevue)) ?></dd>
                    <?php endif ?>
                    <?php if (($testDrive->confirmePar ?? null) !== null) : ?>
                        <dt class="text-[0.8125rem] text-muted">Confirmé par</dt><dd class="m-0"><?= e($testDrive->confirmePar) ?><?= $testDrive->confirmeAt !== null ? ', le ' . e(format_datetime($testDrive->confirmeAt)) : '' ?></dd>
                    <?php endif ?>
                    <?php if (($testDrive->note ?? null) !== null) : ?>
                        <dt class="text-[0.8125rem] text-muted">Note</dt><dd class="m-0 break-words"><?= e($testDrive->note) ?></dd>
                    <?php endif ?>
                </dl>
                <?php if ($essaiStatut === StatutEssai::AConfirmer) : ?>
                    <p class="mt-3 mb-0 text-[0.875rem] text-muted">Demande du client : rien n'est confirmé tant que tu ne l'as pas appelé et fixé l'heure.</p>
                <?php endif ?>

                <?php if ($canUpdate && $essaiStatut->nextAllowed() !== []) : ?>
                    <form method="post" action="<?= e($base) ?>/essai" class="form mt-4" data-loading-submit>
                        <?= $csrf ?>
                        <label class="field">
                            <span>Action</span>
                            <select name="statut" required>
                                <?php foreach ($essaiStatut->nextAllowed() as $next) : ?>
                                    <option value="<?= e($next->value) ?>"><?= e($next === StatutEssai::Confirme && $essaiStatut === StatutEssai::Confirme ? 'Changer la date' : $next->label()) ?></option>
                                <?php endforeach ?>
                            </select>
                        </label>
                        <label class="field">
                            <span>Date et heure (pour confirmer)</span>
                            <input type="datetime-local" name="datePrevue" value="<?= e($testDrive?->datePrevue !== null ? str_replace(' ', 'T', substr($testDrive->datePrevue, 0, 16)) : '') ?>">
                        </label>
                        <label class="field">
                            <span>Note (facultatif)</span>
                            <input type="text" name="note" maxlength="1000" placeholder="Ex. véhicule de démonstration réservé">
                        </label>
                        <button type="submit" class="btn btn-primary justify-self-start">Enregistrer l'essai</button>
                    </form>
                <?php endif ?>
            </section>
        <?php endif ?>
    </div>

    <div class="grid content-start gap-4">
        <?php if ($canAssign) : ?>
            <section class="card" aria-labelledby="attribution">
                <h2 id="attribution">Attribution</h2>
                <?php if ($assignable === []) : ?>
                    <p class="m-0 text-muted">Aucun commercial actif n'est rattaché à ce site. Rattache-en un dans <a href="/utilisateurs">Utilisateurs</a>.</p>
                <?php else : ?>
                    <form method="post" action="<?= e($base) ?>/attribution" class="form" data-loading-submit>
                        <?= $csrf ?>
                        <label class="field">
                            <span>Commercial</span>
                            <select name="commercial">
                                <option value="">Personne</option>
                                <?php foreach ($assignable as $commercial) : ?>
                                    <option value="<?= e($commercial['id']) ?>"<?= $commercial['id'] === $lead->assigneId ? ' selected' : '' ?>><?= e($commercial['nom']) ?></option>
                                <?php endforeach ?>
                            </select>
                        </label>
                        <button type="submit" class="btn btn-outline justify-self-start">Attribuer</button>
                    </form>
                <?php endif ?>
            </section>
        <?php endif ?>

        <?php if ($canUpdate && !$lead->statut->isClosed()) : ?>
            <section class="card" aria-labelledby="contact">
                <h2 id="contact">Noter un contact</h2>
                <form method="post" action="<?= e($base) ?>/contact" class="form" data-loading-submit>
                    <?= $csrf ?>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="field">
                            <span>Canal</span>
                            <select name="canal" required>
                                <?php foreach (CanalContact::cases() as $canal) : ?>
                                    <option value="<?= e($canal->value) ?>"><?= e($canal->label()) ?></option>
                                <?php endforeach ?>
                            </select>
                        </label>
                        <label class="field">
                            <span>Résultat</span>
                            <select name="resultat" required>
                                <?php foreach (ResultatContact::cases() as $resultat) : ?>
                                    <option value="<?= e($resultat->value) ?>"><?= e($resultat->label()) ?></option>
                                <?php endforeach ?>
                            </select>
                        </label>
                    </div>
                    <label class="field">
                        <span>Note (facultatif)</span>
                        <textarea name="note" rows="2" maxlength="1000" placeholder="Ex. intéressé par la version GT-Line, budget 18 M"></textarea>
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="field">
                            <span>Prochaine action</span>
                            <input type="text" name="prochaineAction" maxlength="160" value="<?= e($lead->prochaineAction ?? '') ?>" placeholder="Ex. envoyer le devis">
                        </label>
                        <label class="field">
                            <span>Pour le</span>
                            <input type="datetime-local" name="prochaineActionLe" value="<?= e($lead->prochaineActionLe !== null ? str_replace(' ', 'T', substr($lead->prochaineActionLe, 0, 16)) : '') ?>">
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary justify-self-start">Enregistrer le contact</button>
                </form>
            </section>
        <?php endif ?>

        <section class="card" aria-labelledby="suivi">
            <h2 id="suivi">Statut</h2>

            <?php if ($lead->statut->nextAllowed() === []) : ?>
                <p class="m-0 text-muted">Demande clôturée.</p>
            <?php elseif ($canUpdate) : ?>
                <form method="post" action="<?= e($base) ?>/statut" class="form" data-loading-submit>
                    <?= $csrf ?>
                    <label class="field">
                        <span>Nouveau statut</span>
                        <select name="statut" required>
                            <?php foreach ($lead->statut->nextAllowed() as $statut) : ?>
                                <option value="<?= e($statut->value) ?>"><?= e($statut->label()) ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <?php if ($lead->statut->canMoveTo(StatutLead::Perdu)) : ?>
                        <label class="field">
                            <span>Motif (obligatoire si « Perdu »)</span>
                            <select name="motif">
                                <option value="">—</option>
                                <?php foreach ($motifs as $motif) : ?>
                                    <option value="<?= e($motif->value) ?>"><?= e($motif->label()) ?></option>
                                <?php endforeach ?>
                            </select>
                        </label>
                    <?php endif ?>
                    <label class="field">
                        <span>Note (facultatif)</span>
                        <textarea name="note" rows="2" maxlength="1000" placeholder="Ex. RDV jeudi 10 h à l'agence de Cocody"></textarea>
                    </label>
                    <button type="submit" class="btn btn-primary justify-self-start">Enregistrer</button>
                </form>
            <?php endif ?>
        </section>

        <section class="card" aria-labelledby="historique">
            <h2 id="historique">Historique</h2>
            <?php if ($activities !== []) : ?>
                <h3 class="mt-0">Contacts</h3>
                <ol class="m-0 mb-4 grid list-none gap-3 p-0">
                    <?php foreach ($activities as $activity) : ?>
                        <li class="border-l-2 border-slate pl-3">
                            <time class="block text-[0.8125rem] text-muted"><?= e(format_datetime($activity['created_at'])) ?> · <?= e($activity['auteur'] ?? 'Quelqu\'un') ?></time>
                            <?= e($activity['canal']->label()) ?> : <?= e(mb_strtolower($activity['resultat']->label())) ?>
                            <?php if ($activity['note'] !== null) : ?><q><?= e($activity['note']) ?></q><?php endif ?>
                        </li>
                    <?php endforeach ?>
                </ol>
                <h3>Évènements</h3>
            <?php endif ?>
            <ol class="m-0 grid list-none gap-3 p-0">
                <?php foreach ($history as $event) : ?>
                    <?php $payload = $event['payload']; ?>
                    <li class="border-l-2 border-dashed border-slate pl-3">
                        <time class="block text-[0.8125rem] text-muted"><?= e(format_datetime($event['created_at'])) ?></time>
                        <?php if ($event['type'] === 'CREATION') : ?>
                            Demande reçue
                        <?php elseif ($event['type'] === 'DOUBLON') : ?>
                            Doublon possible (même numéro)
                            <?php if (is_string($payload['de'] ?? null)) : ?>(<a href="/leads/<?= e($payload['de']) ?>">demande précédente</a>)<?php endif ?>
                        <?php elseif ($event['type'] === 'ATTRIBUTION') : ?>
                            <?php if (is_string($payload['vers'] ?? null)) : ?>
                                Attribuée à <?= e($payload['vers']) ?><?= ($payload['auto'] ?? false) === true ? ' (règle automatique)' : ' par ' . e($event['auteur'] ?? 'quelqu\'un') ?>
                            <?php else : ?>
                                Attribution retirée par <?= e($event['auteur'] ?? 'quelqu\'un') ?>
                            <?php endif ?>
                        <?php elseif ($event['type'] === 'STATUT') : ?>
                            <?= e($event['auteur'] ?? 'Quelqu\'un') ?> :
                            <?= e(StatutLead::fromAny((string) ($payload['de'] ?? ''))?->label() ?? '?') ?>
                            → <?= e(StatutLead::fromAny((string) ($payload['vers'] ?? ''))?->label() ?? '?') ?>
                            <?php if (is_string($payload['motif'] ?? null)) : ?>
                                (<?= e(MotifPerte::tryFrom($payload['motif'])?->label() ?? '') ?>)
                            <?php endif ?>
                            <?php if (!empty($payload['note'])) : ?>
                                <q><?= e((string) $payload['note']) ?></q>
                            <?php endif ?>
                        <?php elseif ($event['type'] === 'ESSAI') : ?>
                            <?= e($event['auteur'] ?? 'Quelqu\'un') ?> : essai <?= e(mb_strtolower(StatutEssai::tryFrom((string) ($payload['statut'] ?? ''))?->label() ?? '?')) ?>
                            <?php if (is_string($payload['date'] ?? null)) : ?>pour le <?= e(format_datetime($payload['date'])) ?><?php endif ?>
                        <?php elseif ($event['type'] === 'RENDEZ_VOUS') : ?>
                            <?= e($event['auteur'] ?? 'Quelqu\'un') ?> : rendez-vous d'atelier créé
                            <?php if (is_string($payload['id'] ?? null)) : ?>
                                (<a href="/entretien/<?= e($payload['id']) ?>">voir</a>)
                            <?php endif ?>
                        <?php else : ?>
                            <?= e($event['type']) ?>
                        <?php endif ?>
                    </li>
                <?php endforeach ?>
            </ol>
        </section>
    </div>
</div>
