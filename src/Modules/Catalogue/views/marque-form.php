<?php
/**
 * Création / modification d'une marque (administrateur).
 *
 * @var App\Core\View\View                     $view
 * @var App\Modules\Catalogue\Marque|null     $marque   null = nouvelle marque
 * @var list<App\Modules\Sites\Site>          $sites
 * @var list<array<string, mixed>>             $images   images proposées pour le logo (format MediaService::present())
 * @var array<string, mixed>|null              $old      valeurs saisies d'un envoi refusé
 * @var array<string, string>                  $errors
 * @var string                                 $csrfToken
 */
$value = static function (string $key, mixed $default) use ($old): string {
    $raw = $old !== null ? ($old[$key] ?? '') : $default;

    return is_scalar($raw) ? (string) $raw : '';
};
$invalid = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="marque-' . e($key) . '-error"' : '';
$error = static fn (string $key): string => isset($errors[$key])
    ? '<span class="text-error-ink" id="marque-' . e($key) . '-error">' . e($errors[$key]) . '</span>'
    : '';
$checkedSites = $old !== null ? (is_array($old['sites'] ?? null) ? $old['sites'] : []) : ($marque?->siteIds ?? []);
$actif = $old !== null ? ($old['actif'] ?? '1') === '1' : ($marque?->actif ?? true);
$action = $marque === null ? '/catalogue/marques' : '/catalogue/marques/' . $marque->id;
?>
<p class="mb-5"><a class="inline-flex min-h-11 items-center gap-1 rounded-full bg-surface/70 pr-5 pl-3 text-ink shadow-card hover:text-primary-deep" href="/catalogue"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-4']) ?>Catalogue</a></p>

<h1 class="mb-5"><?= $marque === null ? 'Nouvelle marque' : e($marque->nom) ?></h1>

<form method="post" action="<?= e($action) ?>" class="grid gap-4 min-[900px]:grid-cols-[3fr_2fr]" data-loading-submit>
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">

    <section class="card form" aria-labelledby="identite">
        <h2 id="identite" class="m-0">Identité</h2>

        <label class="field">
            <span>Nom *</span>
            <input type="text" name="nom" maxlength="80" required value="<?= e($value('nom', $marque?->nom ?? '')) ?>" placeholder="Ex. Kia"<?= $invalid('nom') ?>>
            <?= $error('nom') ?>
        </label>

        <label class="field">
            <span>Adresse sur les sites (vide = déduite du nom)</span>
            <input type="text" name="slug" maxlength="80" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="<?= e($value('slug', $marque?->slug ?? '')) ?>" placeholder="Ex. kia"<?= $invalid('slug') ?>>
            <?= $error('slug') ?>
        </label>

        <label class="field">
            <span>Description</span>
            <textarea name="description" rows="4" maxlength="2000"<?= $invalid('description') ?>><?= e($value('description', $marque?->description ?? '')) ?></textarea>
            <?= $error('description') ?>
        </label>

        <div class="grid gap-4 sm:grid-cols-2">
            <label class="field">
                <span>Ordre d'affichage</span>
                <input type="number" name="ordre" min="0" max="9999" value="<?= e($value('ordre', $marque?->ordre ?? 0)) ?>"<?= $invalid('ordre') ?>>
                <?= $error('ordre') ?>
            </label>
            <div class="flex items-end pb-2">
                <input type="hidden" name="actif" value="0">
                <label class="inline-flex min-h-11 items-center gap-2 text-ink">
                    <input class="size-5 accent-primary-deep" type="checkbox" name="actif" value="1"<?= $actif ? ' checked' : '' ?>>
                    Marque active (servie aux sites)
                </label>
            </div>
        </div>

        <fieldset class="m-0 grid gap-2 border-0 p-0"<?= isset($errors['sites']) ? ' aria-describedby="marque-sites-error"' : '' ?>>
            <legend class="mb-1 p-0 text-[0.8125rem] font-medium text-muted">Sites qui affichent cette marque</legend>
            <?= $error('sites') ?>
            <?php foreach ($sites as $site) : ?>
                <label class="inline-flex min-h-11 items-center gap-2">
                    <input class="size-5 accent-primary-deep" type="checkbox" name="sites[]" value="<?= e($site->id) ?>"<?= in_array($site->id, $checkedSites, true) ? ' checked' : '' ?>>
                    <?= e($site->nom) ?> <span class="text-muted">(<?= e($site->domaine) ?>)</span>
                </label>
            <?php endforeach ?>
        </fieldset>
    </section>

    <section class="card" aria-labelledby="logo-titre">
        <h2 id="logo-titre">Logo</h2>
        <?= $view->partial('Catalogue::_image-picker', [
            'name' => 'logo',
            'legend' => 'Choisir le logo dans la médiathèque',
            'hint' => 'Une image partagée, ou une image d\'un des sites cochés.',
            'images' => $images,
            'selected' => $value('logo', $marque?->logoMediaId ?? ''),
            'error' => $errors['logo'] ?? null,
        ]) ?>
    </section>

    <div class="flex flex-wrap gap-3 min-[900px]:col-span-2">
        <button type="submit" class="btn btn-primary"><?= $marque === null ? 'Créer la marque' : 'Enregistrer' ?></button>
        <a class="btn btn-outline" href="/catalogue">Annuler</a>
    </div>
</form>

<?php if ($marque !== null) : ?>
    <section class="card mt-8" aria-labelledby="zone-suppression">
        <h2 id="zone-suppression">Supprimer la marque</h2>
        <?php if ($marque->nombreModeles > 0) : ?>
            <p class="m-0 text-muted">
                Cette marque a <?= e($marque->nombreModeles) ?> modèle<?= $marque->nombreModeles > 1 ? 's' : '' ?> : elle ne peut pas être supprimée.
                Pour la retirer des sites, décoche « Marque active » ci-dessus.
            </p>
        <?php else : ?>
            <form method="post" action="/catalogue/marques/<?= e($marque->id) ?>/supprimer" class="flex flex-wrap items-center gap-3" data-confirm="Supprimer définitivement la marque <?= e($marque->nom) ?> ?" data-loading-submit>
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                <p class="m-0 text-muted">Aucun modèle : la suppression est définitive.</p>
                <button type="submit" class="btn btn-error">Supprimer la marque</button>
            </form>
        <?php endif ?>
    </section>
<?php endif ?>

<script type="module" src="<?= e(asset('js/modules/catalogue.js')) ?>"></script>
