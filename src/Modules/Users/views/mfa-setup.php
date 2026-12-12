<?php
/**
 * @var string      $secret   clé à saisir dans l'application (groupes de 4 caractères)
 * @var string      $uri      lien otpauth:// (pour les applications qui acceptent un lien)
 * @var bool        $required
 * @var string|null $error
 * @var string      $csrfToken
 */
?>
<h1 class="mb-3">Double authentification</h1>
<?php if ($required) : ?>
    <p class="alert alert--error" role="status">Ton rôle donne accès aux réglages de la plateforme : la double authentification est obligatoire avant de continuer.</p>
<?php endif ?>

<div class="grid gap-4 min-[900px]:grid-cols-2">
    <section class="card" aria-labelledby="etape-1">
        <h2 id="etape-1" class="mt-0">1. Ajoute le compte dans ton application</h2>
        <p class="text-muted">Dans ton application d'authentification (Google Authenticator, Microsoft Authenticator, 2FAS, Aegis…), choisis « Saisir une clé » et recopie :</p>
        <p class="m-0 rounded-card bg-surface p-4 text-center font-mono text-lg tracking-wider select-all"><?= e($secret) ?></p>
        <p class="mb-0 text-[0.875rem] text-muted">Type : basé sur l'heure · 6 chiffres · 30 secondes. Ne communique jamais cette clé.</p>
        <details class="mt-3 text-[0.875rem]">
            <summary>Lien otpauth (applications qui l'acceptent)</summary>
            <p class="mb-0 break-all font-mono select-all"><?= e($uri) ?></p>
        </details>
    </section>

    <section class="card" aria-labelledby="etape-2">
        <h2 id="etape-2" class="mt-0">2. Saisis le code affiché</h2>
        <?php if ($error !== null) : ?>
            <p class="alert alert--error" role="alert"><?= e($error) ?></p>
        <?php endif ?>
        <form method="post" action="/compte/mfa" class="form" novalidate data-loading-submit>
            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
            <label class="field">
                <span>Code à 6 chiffres</span>
                <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus>
            </label>
            <button type="submit" class="btn btn-primary">Activer</button>
        </form>
    </section>
</div>
