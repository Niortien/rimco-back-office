<?php
/**
 * @var string      $csrfToken
 * @var string      $email
 * @var string|null $flashError
 * @var string|null $flashSuccess
 */
?>
<h1 class="text-center">Connexion</h1>

<?php if ($flashSuccess) : ?>
    <p class="alert alert--success" role="status" data-flash="success"><?= e($flashSuccess) ?></p>
<?php endif ?>
<?php if ($flashError) : ?>
    <p class="alert alert--error" role="alert" data-flash="error"><?= e($flashError) ?></p>
<?php endif ?>

<form method="post" action="/login" class="form" novalidate data-loading-submit>
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">

    <label class="field">
        <span>E-mail</span>
        <input type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus>
    </label>

    <label class="field">
        <span>Mot de passe</span>
        <input type="password" name="password" autocomplete="current-password" required>
    </label>

    <button type="submit" class="btn btn-primary btn-block">Se connecter</button>
</form>
