<?php
/**
 * Invitation acceptée ou lien de réinitialisation : la personne choisit son mot de passe.
 *
 * @var string                $csrfToken
 * @var string                $heading
 * @var string                $action
 * @var array<string, string> $errors
 * @var int                   $minLength
 */
$error = static fn (string $key): string => isset($errors[$key])
    ? '<span class="text-error-ink" id="pwd-' . e($key) . '-error">' . e($errors[$key]) . '</span>'
    : '';
$invalid = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="pwd-' . e($key) . '-error"' : '';
?>
<h1 class="text-center"><?= e($heading) ?></h1>
<p class="text-center text-muted">Choisis un mot de passe d'au moins <?= e($minLength) ?> caractères, que tu n'utilises nulle part ailleurs.</p>

<form method="post" action="<?= e($action) ?>" class="form" novalidate data-loading-submit>
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <label class="field">
        <span>Nouveau mot de passe</span>
        <input type="password" name="password" autocomplete="new-password" minlength="<?= e($minLength) ?>" maxlength="72" required autofocus<?= $invalid('password') ?>>
        <?= $error('password') ?>
    </label>
    <label class="field">
        <span>Confirmation</span>
        <input type="password" name="password_confirmation" autocomplete="new-password" maxlength="72" required<?= $invalid('password_confirmation') ?>>
        <?= $error('password_confirmation') ?>
    </label>
    <button type="submit" class="btn btn-primary btn-block">Enregistrer</button>
</form>
