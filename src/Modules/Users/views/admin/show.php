<?php
/**
 * @var App\Core\View\View                   $view
 * @var App\Modules\Users\UserSummary        $target
 * @var bool                                 $isSelf
 * @var list<App\Shared\Enums\Role>          $roles
 * @var list<App\Modules\Sites\Site>         $sites
 * @var list<App\Modules\Audit\AuditEntry>   $history
 * @var string                               $csrfToken
 *
 * Chaque action sensible exige la case « Je confirme » (vérifiée par le serveur).
 */
$confirm = static fn (string $id): string => '<label class="flex items-center gap-2 text-[0.875rem]"><input class="size-5 accent-primary-deep" type="checkbox" name="confirmer" value="1" required id="' . e($id) . '"> Je confirme</label>';
$csrf = '<input type="hidden" name="_csrf" value="' . e($csrfToken) . '">';
$base = '/utilisateurs/' . $target->id;
?>
<p class="mb-5"><a class="inline-flex min-h-11 items-center gap-1 rounded-full bg-surface/70 pr-5 pl-3 text-ink shadow-card hover:text-primary-deep" href="/utilisateurs"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-4']) ?>Utilisateurs</a></p>

<div class="mb-5 flex flex-wrap items-baseline gap-3">
    <h1 class="m-0"><?= e($target->nom) ?></h1>
    <span class="badge <?= $target->actif ? ($target->invitationEnAttente ? 'badge--nouveau' : 'badge--gagne') : 'badge--perdu' ?>"><?= e($target->statutLabel()) ?></span>
    <?php if ($isSelf) : ?><span class="text-muted">(ton compte)</span><?php endif ?>
</div>
<p class="mt-0 mb-5 text-muted"><?= e($target->email) ?> · créé le <?= e(format_datetime($target->createdAt)) ?> · dernière connexion : <?= e($target->lastLoginAt !== null ? format_datetime($target->lastLoginAt) : 'jamais') ?></p>

<div class="grid gap-4 min-[900px]:grid-cols-2">
    <section class="card" aria-labelledby="role">
        <h2 id="role" class="mt-0">Rôle</h2>
        <?php if ($isSelf) : ?>
            <p class="mb-0 text-muted"><?= e($target->role->label()) ?>. Ton propre rôle ne peut être modifié que par un autre Super Admin.</p>
        <?php else : ?>
            <form method="post" action="<?= e($base) ?>/role" class="form" data-loading-submit>
                <?= $csrf ?>
                <fieldset class="m-0 grid gap-2 border-0 p-0">
                    <legend class="sr-only">Rôle</legend>
                    <?php foreach ($roles as $role) : ?>
                        <label class="flex items-start gap-3">
                            <input class="mt-1 size-5 accent-primary-deep" type="radio" name="role" value="<?= e($role->value) ?>"<?= $role === $target->role ? ' checked' : '' ?>>
                            <span><strong><?= e($role->label()) ?></strong><br><span class="text-[0.875rem] text-muted"><?= e($role->description()) ?></span></span>
                        </label>
                    <?php endforeach ?>
                </fieldset>
                <?= $confirm('confirmer-role') ?>
                <button type="submit" class="btn btn-primary">Changer le rôle</button>
            </form>
        <?php endif ?>
    </section>

    <section class="card" aria-labelledby="sites">
        <h2 id="sites" class="mt-0">Sites attribués</h2>
        <?php if ($target->role->seesAllSites()) : ?>
            <p class="mb-0 text-muted">Super Admin : accès à tous les sites, sans attribution.</p>
        <?php else : ?>
            <form method="post" action="<?= e($base) ?>/sites" class="form" data-loading-submit>
                <?= $csrf ?>
                <fieldset class="m-0 grid gap-2 border-0 p-0">
                    <legend class="sr-only">Sites</legend>
                    <?php foreach ($sites as $site) : ?>
                        <label class="flex items-center gap-3">
                            <input class="size-5 accent-primary-deep" type="checkbox" name="sites[]" value="<?= e($site->id) ?>"<?= in_array($site->id, $target->siteIds, true) ? ' checked' : '' ?>>
                            <span><?= e($site->nom) ?></span>
                        </label>
                    <?php endforeach ?>
                </fieldset>
                <?= $confirm('confirmer-sites') ?>
                <button type="submit" class="btn btn-primary">Enregistrer les sites</button>
            </form>
        <?php endif ?>
    </section>

    <section class="card" aria-labelledby="acces">
        <h2 id="acces" class="mt-0">Accès</h2>
        <div class="grid gap-5">
            <?php if ($target->invitationEnAttente && $target->actif) : ?>
                <form method="post" action="<?= e($base) ?>/invitation" class="grid gap-2" data-loading-submit>
                    <?= $csrf ?>
                    <p class="m-0 text-[0.875rem] text-muted">Invitation pas encore acceptée. Un nouveau lien remplace l'ancien.</p>
                    <button type="submit" class="btn btn-outline justify-self-start">Nouveau lien d'invitation</button>
                </form>
            <?php elseif ($target->actif) : ?>
                <form method="post" action="<?= e($base) ?>/reinitialisation" class="grid gap-2" data-loading-submit>
                    <?= $csrf ?>
                    <p class="m-0 text-[0.875rem] text-muted">Mot de passe oublié : crée un lien valable 2 h, à transmettre à la personne.</p>
                    <button type="submit" class="btn btn-outline justify-self-start">Créer un lien de réinitialisation</button>
                </form>
            <?php endif ?>

            <?php if (!$isSelf) : ?>
                <form method="post" action="<?= e($base) ?>/<?= $target->actif ? 'desactiver' : 'activer' ?>" class="grid gap-2" data-loading-submit>
                    <?= $csrf ?>
                    <p class="m-0 text-[0.875rem] text-muted"><?= $target->actif ? 'Désactiver ferme ses sessions et bloque la connexion. Rien n\'est supprimé.' : 'Le compte retrouve ses droits actuels.' ?></p>
                    <?= $confirm('confirmer-actif') ?>
                    <button type="submit" class="btn btn-outline justify-self-start"><?= $target->actif ? 'Désactiver le compte' : 'Réactiver le compte' ?></button>
                </form>
            <?php endif ?>
        </div>
    </section>

    <section class="card" aria-labelledby="mfa">
        <h2 id="mfa" class="mt-0">Double authentification</h2>
        <p><?= $target->mfaEnabled ? 'Activée.' : 'Non configurée.' ?><?= $target->role->requiresMfa() ? ' Obligatoire pour ce rôle.' : '' ?></p>
        <?php if ($target->mfaEnabled && !$isSelf) : ?>
            <form method="post" action="<?= e($base) ?>/mfa/reinitialiser" class="grid gap-2" data-loading-submit>
                <?= $csrf ?>
                <p class="m-0 text-[0.875rem] text-muted">Téléphone perdu : retire la double authentification. Vérifie d'abord l'identité de la personne.</p>
                <?= $confirm('confirmer-mfa') ?>
                <button type="submit" class="btn btn-outline justify-self-start">Réinitialiser</button>
            </form>
        <?php endif ?>
    </section>

    <section class="card min-[900px]:col-span-2" aria-labelledby="historique">
        <h2 id="historique" class="mt-0">Historique du compte</h2>
        <?php if ($history === []) : ?>
            <p class="mb-0 text-muted">Aucun événement enregistré.</p>
        <?php else : ?>
            <ol class="m-0 grid list-none gap-2 p-0">
                <?php foreach ($history as $entry) : ?>
                    <li class="flex flex-wrap gap-x-3 text-[0.9375rem]">
                        <span class="tabular-nums text-muted"><?= e(format_datetime($entry->createdAt)) ?></span>
                        <span><?= e($entry->action?->label() ?? $entry->actionValue) ?></span>
                        <span class="text-muted">par <?= e($entry->userNom ?? 'système') ?></span>
                        <?php if (isset($entry->contexte['ancien'], $entry->contexte['nouveau'])) : ?>
                            <span class="text-muted">(<?= e(App\Shared\Enums\Role::tryFrom((string) $entry->contexte['ancien'])?->label() ?? (string) $entry->contexte['ancien']) ?> → <?= e(App\Shared\Enums\Role::tryFrom((string) $entry->contexte['nouveau'])?->label() ?? (string) $entry->contexte['nouveau']) ?>)</span>
                        <?php endif ?>
                    </li>
                <?php endforeach ?>
            </ol>
            <p class="mb-0 mt-4"><a href="/audit?user=<?= e($target->id) ?>">Actions faites par ce compte dans le journal</a></p>
        <?php endif ?>
    </section>
</div>
