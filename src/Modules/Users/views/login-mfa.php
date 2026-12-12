<?php
/**
 * @var string      $csrfToken
 * @var string|null $flashError
 */
?>
<h1 class="text-center">Code de vérification</h1>
<p class="text-center text-muted">Ouvre ton application d'authentification et saisis le code à 6 chiffres. Un code de secours marche aussi (une seule fois).</p>

<?php if ($flashError) : ?>
    <p class="alert alert--error" role="alert" data-flash="error"><?= e($flashError) ?></p>
<?php endif ?>

<form method="post" action="/login/mfa" class="form" novalidate data-loading-submit>
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <label class="field">
        <span>Code</span>
        <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required autofocus>
    </label>
    <button type="submit" class="btn btn-primary btn-block">Vérifier</button>
</form>
<p class="mt-6 mb-0 text-center"><a href="/login">Revenir à la connexion</a></p>
