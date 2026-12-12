<?php
/**
 * Page Swagger UI. Tout est servi depuis le back-office (aucun CDN) et initialisé par un fichier JS
 * externe : la politique de sécurité (CSP) interdit les scripts écrits dans la page.
 */
?>
<div class="mb-4 flex flex-wrap items-baseline justify-between gap-3">
    <h1 class="m-0">Documentation de l'API</h1>
    <a class="btn btn-outline" href="/api-docs/openapi.json" download="rimco-openapi.json">Télécharger la spécification (OpenAPI)</a>
</div>

<p class="mb-4 text-muted">
    « Try it out » permet d'appeler l'API depuis cette page. Pour l'API des sites, clique sur « Authorize »
    et colle une clé de site. Les endpoints du back-office utilisent ta session actuelle.
</p>

<link rel="stylesheet" href="<?= e(asset('vendor/swagger-ui/swagger-ui.css')) ?>">
<div id="swagger-ui" class="rounded-card bg-surface/85 px-4 py-3 shadow-card"></div>

<script src="<?= e(asset('vendor/swagger-ui/swagger-ui-bundle.js')) ?>"></script>
<script type="module" src="<?= e(asset('js/modules/api-docs.js')) ?>"></script>
