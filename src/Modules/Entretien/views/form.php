<?php
/**
 * Rendez-vous d'atelier : création et fiche (modification, statut, assignation, compte rendu).
 *
 * Disposition sur toute la largeur, SANS défilement de page en 1366 × 768 : à gauche (2/3) client sur une ligne,
 * véhicule sur une ligne, intervention et souhait du client sur une ligne, puis la description (et le compte rendu)
 * qui remplissent la hauteur ; à droite (1/3) site, créneau confirmé et durée, assignation, montant, note d'historique ;
 * boutons alignés à droite. Une seule colonne sur mobile. L'historique est sous le formulaire.
 *
 * Les boutons de statut de l'en-tête envoient LE MÊME formulaire (attribut form="rdv-form") avec « transition » :
 * ce qui vient d'être saisi (compte rendu avant « Terminer », créneau avant « Confirmer ») est enregistré d'abord.
 *
 * @var App\Core\View\View                               $view
 * @var App\Modules\Entretien\RendezVous|null            $rdv
 * @var App\Modules\Leads\Lead|null                      $lead       demande d'origine (création depuis une demande)
 * @var list<App\Modules\Sites\Site>                     $sites
 * @var list<App\Shared\Enums\TypeIntervention>          $types
 * @var list<int>                                        $durees
 * @var list<array{id: string, nom: string, role: string}> $users
 * @var list<array{id: string, nom: string, marque: string}> $modeles
 * @var list<array{type: string, payload: array<string, mixed>, auteur: ?string, created_at: string}> $history
 * @var bool                                             $canDelete
 * @var App\Modules\Entretien\EntretienPlanning          $planning
 * @var array<string, mixed>|null                        $old
 * @var array<string, string>                            $errors
 * @var string                                           $csrfToken
 */

use App\Shared\Enums\Role;
use App\Shared\Enums\StatutRendezVous;
use App\Shared\Enums\TypeIntervention;

$isNew = $rdv === null;
$value = static function (string $key, mixed $default) use ($old): string {
    $raw = $old !== null && array_key_exists($key, $old) ? $old[$key] : ($old !== null && $default === null ? '' : $default);

    return is_scalar($raw) ? (string) $raw : '';
};
$invalid = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="rdv-' . e($key) . '-error"' : '';
$error = static fn (string $key): string => isset($errors[$key])
    ? '<span class="text-error-ink" id="rdv-' . e($key) . '-error">' . e($errors[$key]) . '</span>'
    : '';
$local = static fn (string $date): string => $date === '' ? '' : substr(str_replace(' ', 'T', $date), 0, 16);
$modelesParMarque = [];
foreach ($modeles as $modele) {
    $modelesParMarque[$modele['marque']][] = $modele;
}
$modeleChoisi = $value('modele', $rdv?->modeleId);
$assigneChoisi = $value('assigne', $rdv?->assigneId);
$dureeChoisie = $value('dureeMinutes', $rdv?->dureeMinutes);
$typeChoisi = $value('type', $rdv->type->value ?? TypeIntervention::Revision->value);
$roles = ['ADMIN' => Role::Admin->label(), 'MANAGER' => Role::Manager->label(), 'COMMERCIAL' => Role::Commercial->label()];
$montant = $rdv?->montantFacture !== null ? number_format($rdv->montantFacture, 0, ',', ' ') : null;
$labelStatut = static fn (?string $v): string => StatutRendezVous::tryFrom((string) $v)?->label() ?? '?';
?>
<div class="mb-3 flex flex-wrap items-center gap-x-5 gap-y-2">
    <a class="inline-flex min-h-11 items-center gap-1 rounded-full bg-surface/70 pr-5 pl-3 text-ink shadow-card hover:text-primary-deep" href="/entretien"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-4']) ?>Entretien</a>
    <div class="min-w-0 flex-1">
        <?php if (!$isNew) : ?>
            <p class="m-0 truncate text-[0.875rem] text-muted"><?= e($rdv->siteNom) ?> · <?= e($rdv->type->label()) ?><?= $rdv->immatriculation !== null ? ' · ' . e($rdv->immatriculation) : '' ?></p>
        <?php elseif ($lead !== null) : ?>
            <p class="m-0 truncate text-[0.875rem] text-muted">Depuis la demande de <a href="/leads/<?= e($lead->id) ?>"><?= e($lead->nomComplet()) ?></a> (<?= e($lead->siteNom) ?>)</p>
        <?php endif ?>
        <h1 class="m-0 truncate text-2xl md:text-3xl"><?= e($isNew ? 'Nouveau rendez-vous' : $rdv->nomComplet()) ?></h1>
    </div>

    <?php if (!$isNew) : ?>
        <div class="flex flex-wrap items-center gap-2">
            <span class="badge badge--<?= e(strtolower($rdv->statut->value)) ?>"><?= e($rdv->statut->label()) ?></span>
            <?php foreach ($rdv->statut->nextAllowed() as $statut) : ?>
                <?php $principal = in_array($statut, [StatutRendezVous::Confirme, StatutRendezVous::EnAtelier, StatutRendezVous::Termine, StatutRendezVous::Restitue], true)
                    && !($rdv->statut === StatutRendezVous::Termine && $statut === StatutRendezVous::EnAtelier); ?>
                <button type="submit" form="rdv-form" name="transition" value="<?= e($statut->value) ?>" class="btn <?= $principal ? 'btn-primary' : 'btn-outline' ?>">
                    <?= e($rdv->statut === StatutRendezVous::Termine && $statut === StatutRendezVous::EnAtelier ? 'Reprendre en atelier' : $statut->actionLabel()) ?>
                </button>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</div>

<form method="post" id="rdv-form" action="<?= $isNew ? '/entretien' : '/entretien/' . e($rdv->id) ?>" class="card form" data-loading-submit>
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <?php if ($isNew && $value('lead', null) !== '') : ?>
        <input type="hidden" name="lead" value="<?= e($value('lead', null)) ?>">
    <?php endif ?>

    <div class="grid gap-x-6 gap-y-4 lg:grid-cols-[2fr_1fr]">
        <div class="grid min-w-0 grid-rows-[auto_auto_auto_1fr] gap-4">
            <fieldset class="m-0 grid min-w-0 gap-3 border-0 p-0 sm:grid-cols-2 xl:grid-cols-4">
                <legend class="sr-only">Client</legend>
                <label class="field">
                    <span>Prénom *</span>
                    <input type="text" name="prenom" maxlength="80" required autocomplete="off"<?= $isNew && $value('prenom', null) === '' ? ' autofocus' : '' ?> value="<?= e($value('prenom', $rdv?->prenom)) ?>"<?= $invalid('prenom') ?>>
                    <?= $error('prenom') ?>
                </label>
                <label class="field">
                    <span>Nom *</span>
                    <input type="text" name="nom" maxlength="80" required autocomplete="off" value="<?= e($value('nom', $rdv?->nom)) ?>"<?= $invalid('nom') ?>>
                    <?= $error('nom') ?>
                </label>
                <label class="field">
                    <span>Téléphone *</span>
                    <input type="tel" name="telephone" maxlength="20" required value="<?= e($value('telephone', $rdv?->telephone)) ?>" placeholder="+225 07 00 00 00 00"<?= $invalid('telephone') ?>>
                    <?= $error('telephone') ?>
                </label>
                <label class="field">
                    <span>E-mail</span>
                    <input type="email" name="email" maxlength="190" value="<?= e($value('email', $rdv?->email)) ?>"<?= $invalid('email') ?>>
                    <?= $error('email') ?>
                </label>
            </fieldset>

            <fieldset class="m-0 grid min-w-0 gap-3 border-0 p-0 sm:grid-cols-2 xl:grid-cols-[1.4fr_1.4fr_1fr_0.8fr_0.6fr]">
                <legend class="sr-only">Véhicule</legend>
                <label class="field">
                    <span>Modèle du catalogue</span>
                    <select name="modele"<?= $invalid('modele') ?>>
                        <option value="">Hors catalogue</option>
                        <?php foreach ($modelesParMarque as $marque => $liste) : ?>
                            <optgroup label="<?= e($marque) ?>">
                                <?php foreach ($liste as $modele) : ?>
                                    <option value="<?= e($modele['id']) ?>"<?= $modeleChoisi === $modele['id'] ? ' selected' : '' ?>><?= e($marque . ' ' . $modele['nom']) ?></option>
                                <?php endforeach ?>
                            </optgroup>
                        <?php endforeach ?>
                    </select>
                    <?= $error('modele') ?>
                </label>
                <label class="field">
                    <span>Véhicule (marque, modèle)</span>
                    <input type="text" name="vehicule" maxlength="120" value="<?= e($value('vehicule', $rdv?->vehicule)) ?>" placeholder="Kia Sportage 1.6 T-GDi"<?= $invalid('vehicule') ?>>
                    <?= $error('vehicule') ?>
                </label>
                <label class="field">
                    <span>Immatriculation</span>
                    <input type="text" name="immatriculation" maxlength="20" class="uppercase" value="<?= e($value('immatriculation', $rdv?->immatriculation)) ?>" placeholder="1234 AB 01"<?= $invalid('immatriculation') ?>>
                    <?= $error('immatriculation') ?>
                </label>
                <label class="field">
                    <span>Kilométrage</span>
                    <input type="number" name="kilometrage" min="0" max="2000000" step="1" inputmode="numeric" value="<?= e($value('kilometrage', $rdv?->kilometrage)) ?>"<?= $invalid('kilometrage') ?>>
                    <?= $error('kilometrage') ?>
                </label>
                <label class="field">
                    <span>Année</span>
                    <input type="number" name="annee" min="1950" max="2100" step="1" inputmode="numeric" value="<?= e($value('annee', $rdv?->annee)) ?>"<?= $invalid('annee') ?>>
                    <?= $error('annee') ?>
                </label>
            </fieldset>

            <fieldset class="m-0 grid min-w-0 gap-3 border-0 p-0 sm:grid-cols-2 xl:grid-cols-[1.3fr_1.3fr_1fr_0.8fr]">
                <legend class="sr-only">Intervention et souhait du client</legend>
                <label class="field">
                    <span>Intervention *</span>
                    <select name="type" required<?= $invalid('type') ?>>
                        <?php foreach ($types as $type) : ?>
                            <option value="<?= e($type->value) ?>"<?= $typeChoisi === $type->value ? ' selected' : '' ?>><?= e($type->label()) ?></option>
                        <?php endforeach ?>
                    </select>
                    <?= $error('type') ?>
                </label>
                <label class="field">
                    <span>Agence / atelier</span>
                    <input type="text" name="agence" maxlength="120" value="<?= e($value('agence', $rdv?->agence)) ?>" placeholder="Atelier Marcory – Zone 4"<?= $invalid('agence') ?>>
                    <?= $error('agence') ?>
                </label>
                <label class="field">
                    <span>Date souhaitée</span>
                    <input type="date" name="dateSouhaitee" value="<?= e($value('dateSouhaitee', $rdv?->dateSouhaitee)) ?>"<?= $invalid('dateSouhaitee') ?>>
                    <?= $error('dateSouhaitee') ?>
                </label>
                <label class="field">
                    <span>Heure souhaitée</span>
                    <input type="time" name="heureSouhaitee" value="<?= e($value('heureSouhaitee', $rdv?->heureSouhaitee)) ?>"<?= $invalid('heureSouhaitee') ?>>
                    <?= $error('heureSouhaitee') ?>
                </label>
            </fieldset>

            <div class="grid min-h-0 gap-4 <?= $isNew ? '' : 'sm:grid-cols-2' ?>">
                <label class="field min-h-0 grid-rows-[auto_1fr_auto]">
                    <span>Besoin du client</span>
                    <textarea name="description" rows="4" maxlength="2000" class="h-full min-h-36 resize-y leading-relaxed" placeholder="Bruits, voyants, travaux demandés…"<?= $invalid('description') ?>><?= e($value('description', $rdv?->description)) ?></textarea>
                    <?= $error('description') ?>
                </label>
                <?php if (!$isNew) : ?>
                    <label class="field min-h-0 grid-rows-[auto_1fr_auto]">
                        <span>Compte rendu d'intervention <?= $rdv->statut === StatutRendezVous::EnAtelier ? '(obligatoire pour terminer)' : '' ?></span>
                        <textarea name="compteRendu" rows="4" maxlength="4000" class="h-full min-h-36 resize-y leading-relaxed" placeholder="Travaux réalisés, pièces remplacées, conseils au client…"<?= $invalid('compteRendu') ?>><?= e($value('compteRendu', $rdv->compteRendu)) ?></textarea>
                        <?= $error('compteRendu') ?>
                    </label>
                <?php endif ?>
            </div>
        </div>

        <!-- Planification, assignation et suivi -->
        <div class="grid min-w-0 content-start gap-4">
            <?php if ($isNew) : ?>
                <label class="field">
                    <span>Site *</span>
                    <select name="site" required<?= $lead !== null ? ' disabled' : '' ?><?= $invalid('site') ?>>
                        <?php if (count($sites) !== 1) : ?>
                            <option value="">Choisir un site</option>
                        <?php endif ?>
                        <?php foreach ($sites as $site) : ?>
                            <option value="<?= e($site->id) ?>"<?= $value('site', null) === $site->id ? ' selected' : '' ?>><?= e($site->nom) ?></option>
                        <?php endforeach ?>
                    </select>
                    <?php if ($lead !== null) : ?>
                        <input type="hidden" name="site" value="<?= e($lead->siteId) ?>">
                    <?php endif ?>
                    <?= $error('site') ?>
                </label>
            <?php else : ?>
                <p class="m-0 text-[0.875rem] text-muted">
                    Site <strong class="font-medium text-ink"><?= e($rdv->siteNom) ?></strong> · créé le <?= e(format_datetime($rdv->createdAt)) ?><br>
                    Consentement du client le <?= e(format_datetime($rdv->consentementAt)) ?>
                    <?php if ($rdv->leadId !== null) : ?> · <a href="/leads/<?= e($rdv->leadId) ?>">demande d'origine</a><?php endif ?>
                </p>
            <?php endif ?>

            <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_8rem] lg:grid-cols-1 xl:grid-cols-[minmax(0,1fr)_8rem]">
                <label class="field">
                    <span>Créneau confirmé</span>
                    <input type="datetime-local" name="debutConfirme" step="900" value="<?= e($local($value('debutConfirme', $rdv?->debutConfirme))) ?>" aria-describedby="creneau-aide"<?= $invalid('debutConfirme') ?>>
                    <?= $error('debutConfirme') ?>
                </label>
                <label class="field">
                    <span>Durée</span>
                    <select name="dureeMinutes" aria-describedby="creneau-aide"<?= $invalid('dureeMinutes') ?>>
                        <option value="">Auto</option>
                        <?php foreach ($durees as $duree) : ?>
                            <option value="<?= e($duree) ?>"<?= $dureeChoisie === (string) $duree ? ' selected' : '' ?>><?= e($planning->dureeLabel($duree)) ?></option>
                        <?php endforeach ?>
                    </select>
                    <?= $error('dureeMinutes') ?>
                </label>
            </div>
            <p class="-mt-2 mb-0 text-[0.75rem] text-muted" id="creneau-aide">
                <?= $isNew ? 'Rempli : le rendez-vous est créé confirmé.' : 'Vide au moment de « Confirmer » : date et heure souhaitées reprises.' ?> Durée « Auto » : durée habituelle de l'intervention.
            </p>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                <label class="field">
                    <span>Conseiller / technicien</span>
                    <select name="assigne"<?= $invalid('assigne') ?>>
                        <option value="">Personne</option>
                        <?php foreach ($users as $u) : ?>
                            <option value="<?= e($u['id']) ?>"<?= $assigneChoisi === $u['id'] ? ' selected' : '' ?>><?= e($u['nom']) ?> (<?= e($roles[$u['role']] ?? $u['role']) ?>)</option>
                        <?php endforeach ?>
                    </select>
                    <?= $error('assigne') ?>
                </label>
                <label class="field">
                    <span>Montant facturé (FCFA)</span>
                    <input type="text" name="montantFacture" maxlength="20" inputmode="numeric" value="<?= e($value('montantFacture', $montant)) ?>" placeholder="125 000"<?= $invalid('montantFacture') ?>>
                    <?= $error('montantFacture') ?>
                </label>
            </div>

            <label class="field">
                <span>Note pour l'historique</span>
                <input type="text" name="note" maxlength="500" value="<?= e($value('note', '')) ?>" placeholder="Ex. client rappelé, pièce commandée"<?= $invalid('note') ?>>
                <?= $error('note') ?>
            </label>

            <?php if ($isNew) : ?>
                <label class="flex items-start gap-2 text-[0.8125rem] text-muted">
                    <input type="checkbox" name="consentement" value="1" class="mt-0.5 size-5 shrink-0 accent-primary"<?= $value('consentement', '') === '1' ? ' checked' : '' ?> required<?= $invalid('consentement') ?>>
                    <span>Le client accepte que ses coordonnées servent à organiser ce rendez-vous et à le recontacter. *</span>
                </label>
                <?= $error('consentement') ?>
            <?php endif ?>
        </div>
    </div>

    <div class="flex flex-wrap justify-end gap-2">
        <a class="btn btn-outline" href="<?= $isNew ? '/entretien' : '/entretien/' . e($rdv->id) ?>">Annuler</a>
        <button type="submit" class="btn btn-primary"><?= $isNew ? 'Créer le rendez-vous' : 'Enregistrer' ?></button>
    </div>
</form>

<?php if (!$isNew) : ?>
    <div class="mt-4 grid gap-4 <?= $canDelete ? 'md:grid-cols-[2fr_1fr]' : '' ?>">
        <section class="card" aria-labelledby="historique-titre">
            <h2 id="historique-titre" class="text-xl">Historique</h2>
            <ol class="m-0 grid list-none gap-3 p-0">
                <?php foreach ($history as $event) : ?>
                    <?php $p = $event['payload']; $qui = $event['auteur'] ?? ($event['type'] === 'CREATION' && ($p['source'] ?? '') === 'SITE' ? 'Site' : 'Quelqu\'un'); ?>
                    <li class="border-l-2 border-dashed border-slate pl-3">
                        <time class="block text-[0.8125rem] text-muted"><?= e(format_datetime($event['created_at'])) ?> · <?= e($qui) ?></time>
                        <?php if ($event['type'] === 'CREATION') : ?>
                            <?= e(match ($p['source'] ?? '') {
                                'SITE' => 'Demande reçue du formulaire du site' . (isset($p['site']) ? ' (' . $p['site'] . ')' : ''),
                                'DEMANDE' => 'Rendez-vous créé depuis une demande SAV',
                                default => 'Rendez-vous créé dans le back-office',
                            }) ?> — <?= e($labelStatut(is_string($p['statut'] ?? null) ? $p['statut'] : 'DEMANDE')) ?>
                        <?php elseif ($event['type'] === 'STATUT') : ?>
                            <?= e($labelStatut(is_string($p['de'] ?? null) ? $p['de'] : null)) ?> → <?= e($labelStatut(is_string($p['vers'] ?? null) ? $p['vers'] : null)) ?>
                        <?php elseif ($event['type'] === 'ASSIGNATION') : ?>
                            Assigné à <?= e(is_string($p['vers'] ?? null) ? $p['vers'] : 'personne') ?><?= is_string($p['de'] ?? null) ? ' (avant : ' . e($p['de']) . ')' : '' ?>
                        <?php elseif ($event['type'] === 'CRENEAU') : ?>
                            Créneau fixé au <?= e(format_datetime(is_string($p['vers'] ?? null) ? $p['vers'] : null)) ?>
                        <?php elseif ($event['type'] === 'REPROGRAMMATION') : ?>
                            Reprogrammé : <?= e(format_datetime(is_string($p['de'] ?? null) ? $p['de'] : null)) ?> → <?= e(is_string($p['vers'] ?? null) ? format_datetime($p['vers']) : 'sans créneau') ?>
                        <?php elseif ($event['type'] === 'COMPTE_RENDU') : ?>
                            Compte rendu : <q><?= e(is_string($p['extrait'] ?? null) ? $p['extrait'] : '') ?></q>
                        <?php elseif ($event['type'] === 'MONTANT') : ?>
                            Montant facturé : <?= e(is_int($p['vers'] ?? null) ? number_format($p['vers'], 0, ',', ' ') . ' FCFA' : 'retiré') ?>
                        <?php elseif ($event['type'] === 'NOTE') : ?>
                            Note
                        <?php else : ?>
                            <?= e($event['type']) ?>
                        <?php endif ?>
                        <?php if (is_string($p['note'] ?? null) && $p['note'] !== '') : ?>
                            <q class="block text-muted"><?= e($p['note']) ?></q>
                        <?php endif ?>
                    </li>
                <?php endforeach ?>
            </ol>
        </section>

        <?php if ($canDelete) : ?>
            <section class="card content-start" aria-labelledby="supprimer-titre">
                <h2 id="supprimer-titre" class="text-xl">Supprimer</h2>
                <form method="post" action="/entretien/<?= e($rdv->id) ?>/supprimer" class="m-0" data-confirm="Supprimer définitivement le rendez-vous annulé de <?= e($rdv->nomComplet()) ?> ?" data-loading-submit>
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                    <p class="mt-0 text-[0.875rem] text-muted">Rendez-vous annulé : il peut être effacé avec son historique.</p>
                    <button type="submit" class="btn btn-error">Supprimer le rendez-vous</button>
                </form>
            </section>
        <?php endif ?>
    </div>
<?php endif ?>

<script type="module" src="<?= e(asset('js/modules/entretien.js')) ?>"></script>
