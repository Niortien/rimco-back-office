<?php
/**
 * @var App\Core\View\View        $view
 * @var App\Modules\Users\User   $user
 * @var list<string>              $siteNoms
 * @var array<string, string>     $errors
 * @var int                       $minLength
 * @var string                    $csrfToken
 */
$error = static fn (string $key): string => isset($errors[$key])
    ? '<span class="text-error-ink" id="compte-' . e($key) . '-error">' . e($errors[$key]) . '</span>'
    : '';
$invalid = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="compte-' . e($key) . '-error"' : '';
?>
<h1 class="mb-5">Mon compte</h1>

<div class="grid gap-4 min-[900px]:grid-cols-2">
    <section class="card" aria-labelledby="profil">
        <h2 id="profil" class="mt-0">Profil</h2>
        <dl class="m-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
            <dt class="text-muted">Nom</dt><dd class="m-0"><?= e($user->nom) ?></dd>
            <dt class="text-muted">E-mail</dt><dd class="m-0"><?= e($user->email) ?></dd>
            <dt class="text-muted">Rôle</dt><dd class="m-0"><?= e($user->role->label()) ?></dd>
            <dt class="text-muted">Sites</dt>
            <dd class="m-0"><?= $user->role->seesAllSites() ? 'Tous les sites' : ($siteNoms === [] ? 'Aucun site attribué' : e(implode(', ', $siteNoms))) ?></dd>
        </dl>
        <p class="mb-0 text-[0.875rem] text-muted"><?= e($user->role->description()) ?></p>
    </section>

    <section class="card" aria-labelledby="mfa">
        <h2 id="mfa" class="mt-0">Double authentification</h2>
        <?php if ($user->mfaEnabled) : ?>
            <p><span class="badge badge--gagne">Activée</span></p>
            <p class="mb-0 text-muted">Un code de ton application est demandé à chaque connexion. Téléphone perdu : demande à un Super Admin de la réinitialiser.</p>
        <?php else : ?>
            <p><span class="badge">Désactivée</span><?= $user->role->requiresMfa() ? ' <strong>Obligatoire pour ton rôle.</strong>' : '' ?></p>
            <p class="text-muted">Ajoute un code à 6 chiffres (application d'authentification) en plus du mot de passe.</p>
            <a class="btn btn-primary" href="/compte/mfa">Configurer</a>
        <?php endif ?>
    </section>

    <section class="card min-[900px]:col-span-2" aria-labelledby="mot-de-passe">
        <h2 id="mot-de-passe" class="mt-0">Changer de mot de passe</h2>
        <form method="post" action="/compte/mot-de-passe" class="form max-w-md" novalidate data-loading-submit>
            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
            <label class="field">
                <span>Mot de passe actuel</span>
                <input type="password" name="current_password" autocomplete="current-password" maxlength="200" required<?= $invalid('current_password') ?>>
                <?= $error('current_password') ?>
            </label>
            <label class="field">
                <span>Nouveau mot de passe (<?= e($minLength) ?> caractères minimum)</span>
                <input type="password" name="password" autocomplete="new-password" minlength="<?= e($minLength) ?>" maxlength="72" required<?= $invalid('password') ?>>
                <?= $error('password') ?>
            </label>
            <label class="field">
                <span>Confirmation</span>
                <input type="password" name="password_confirmation" autocomplete="new-password" maxlength="72" required<?= $invalid('password_confirmation') ?>>
                <?= $error('password_confirmation') ?>
            </label>
            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </form>
    </section>
</div>
