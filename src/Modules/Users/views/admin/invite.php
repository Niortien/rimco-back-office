<?php
/**
 * @var App\Core\View\View              $view
 * @var list<App\Shared\Enums\Role>     $roles
 * @var list<App\Modules\Sites\Site>    $sites
 * @var array<string, mixed>            $old
 * @var array<string, string>           $errors
 * @var string                          $csrfToken
 */
$value = static fn (string $key): string => is_string($old[$key] ?? null) ? $old[$key] : '';
$error = static fn (string $key): string => isset($errors[$key])
    ? '<span class="text-error-ink" id="invite-' . e($key) . '-error">' . e($errors[$key]) . '</span>'
    : '';
$invalid = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="invite-' . e($key) . '-error"' : '';
$checked = is_array($old['sites'] ?? null) ? $old['sites'] : [];
?>
<p class="mb-5"><a class="inline-flex min-h-11 items-center gap-1 rounded-full bg-surface/70 pr-5 pl-3 text-ink shadow-card hover:text-primary-deep" href="/utilisateurs"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-4']) ?>Utilisateurs</a></p>
<h1 class="mb-2">Inviter un utilisateur</h1>
<p class="mt-0 mb-5 max-w-3xl text-muted">Un lien personnel, valable 72 heures et utilisable une fois, sera affiché après l'enregistrement. Transmets-le à la personne par un canal sûr : elle y choisira son mot de passe.</p>

<form method="post" action="/utilisateurs" class="grid gap-4 min-[900px]:grid-cols-2" novalidate data-loading-submit>
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">

    <section class="card form" aria-labelledby="identite">
        <h2 id="identite" class="m-0">Identité</h2>
        <label class="field">
            <span>Nom complet *</span>
            <input type="text" name="nom" maxlength="120" required value="<?= e($value('nom')) ?>"<?= $invalid('nom') ?>>
            <?= $error('nom') ?>
        </label>
        <label class="field">
            <span>E-mail professionnel *</span>
            <input type="email" name="email" maxlength="190" required value="<?= e($value('email')) ?>" autocomplete="off"<?= $invalid('email') ?>>
            <?= $error('email') ?>
        </label>
        <fieldset class="m-0 grid gap-2 border-0 p-0"<?= isset($errors['role']) ? ' aria-describedby="invite-role-error"' : '' ?>>
            <legend class="mb-1 font-medium">Rôle *</legend>
            <?php foreach ($roles as $role) : ?>
                <label class="flex items-start gap-3">
                    <input class="mt-1 size-5 accent-primary-deep" type="radio" name="role" value="<?= e($role->value) ?>"<?= $value('role') === $role->value ? ' checked' : '' ?> required>
                    <span><strong><?= e($role->label()) ?></strong><br><span class="text-[0.875rem] text-muted"><?= e($role->description()) ?></span></span>
                </label>
            <?php endforeach ?>
            <?= $error('role') ?>
        </fieldset>
    </section>

    <section class="card form" aria-labelledby="perimetre">
        <h2 id="perimetre" class="m-0">Sites attribués</h2>
        <p class="m-0 text-[0.875rem] text-muted">La personne ne voit que les données de ces sites. Ignoré pour un Super Admin (tous les sites).</p>
        <fieldset class="m-0 grid gap-2 border-0 p-0"<?= isset($errors['sites']) ? ' aria-describedby="invite-sites-error"' : '' ?>>
            <legend class="sr-only">Sites</legend>
            <?php foreach ($sites as $site) : ?>
                <label class="flex items-center gap-3">
                    <input class="size-5 accent-primary-deep" type="checkbox" name="sites[]" value="<?= e($site->id) ?>"<?= in_array($site->id, $checked, true) ? ' checked' : '' ?>>
                    <span><?= e($site->nom) ?> <span class="text-muted">· <?= e($site->domaine) ?></span></span>
                </label>
            <?php endforeach ?>
            <?= $error('sites') ?>
        </fieldset>
        <button type="submit" class="btn btn-primary">Créer l'invitation</button>
    </section>
</form>
