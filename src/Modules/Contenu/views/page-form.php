<?php
/**
 * Page fixe d'un site : création et modification (lecture seule pour un commercial).
 *
 * Même disposition que l'article, sur toute la largeur et sans défilement en 1366 × 768 : à gauche (2/3) titre, adresse
 * et ordre côte à côte puis le texte qui remplit la hauteur ; à droite (1/3) site, référencement, aide et aperçu ;
 * en bas une rangée d'images défilante et les boutons alignés à droite. Une seule colonne sur mobile.
 *
 * @var App\Core\View\View                         $view
 * @var App\Modules\Contenu\Page|null              $page
 * @var bool                                       $canEdit
 * @var list<App\Modules\Sites\Site>               $sites
 * @var string                                     $siteId
 * @var list<array<string, mixed>>                 $images
 * @var array<string, mixed>|null                  $image
 * @var string                                     $apercu
 * @var array<string, mixed>|null                  $old
 * @var array<string, string>                      $errors
 * @var string                                     $csrfToken
 */

use App\Modules\Contenu\Markdown;
use App\Shared\Enums\StatutPublication;

$isNew = $page === null;
$readonly = !$canEdit;
$value = static function (string $key, mixed $default) use ($old): string {
    $raw = $old !== null ? ($old[$key] ?? '') : $default;

    return is_scalar($raw) ? (string) $raw : '';
};
$invalid = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="page-' . e($key) . '-error"' : '';
$error = static fn (string $key): string => isset($errors[$key])
    ? '<span class="text-error-ink" id="page-' . e($key) . '-error">' . e($errors[$key]) . '</span>'
    : '';
?>
<div class="mb-4 flex flex-wrap items-center gap-x-5 gap-y-2">
    <a class="inline-flex min-h-11 items-center gap-1 rounded-full bg-surface/70 pr-5 pl-3 text-ink shadow-card hover:text-primary-deep" href="/contenu/pages"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-4']) ?>Pages</a>
    <div class="min-w-0 flex-1">
        <?php if (!$isNew) : ?>
            <p class="m-0 text-muted"><?= e($page->siteNom) ?> · <code>/<?= e($page->slug) ?></code></p>
        <?php endif ?>
        <h1 class="m-0 truncate text-2xl md:text-3xl"><?= e($isNew ? 'Nouvelle page' : $page->titre) ?></h1>
    </div>

    <?php if (!$isNew) : ?>
        <div class="flex flex-wrap items-center gap-2">
            <span class="badge badge--<?= e(strtolower($page->statut->value)) ?>"><?= e($page->statut->label()) ?></span>
            <?php if ($canEdit) : ?>
                <?php foreach ($page->statut->nextAllowed() as $statut) : ?>
                    <form method="post" action="/contenu/pages/<?= e($page->id) ?>/statut" class="m-0" data-loading-submit>
                        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="statut" value="<?= e($statut->value) ?>">
                        <button type="submit" class="btn <?= $statut === StatutPublication::Publie ? 'btn-primary' : 'btn-outline' ?>"><?= e($statut->actionLabel()) ?></button>
                    </form>
                <?php endforeach ?>
            <?php endif ?>
        </div>
    <?php endif ?>
</div>

<?php if ($readonly) : ?>
    <p class="alert bg-sand/70 py-2 text-ink">Lecture seule : ton rôle permet de consulter le contenu, pas de le modifier.</p>
<?php endif ?>

<form method="post" action="<?= $isNew ? '/contenu/pages' : '/contenu/pages/' . e($page->id) ?>" class="card form" data-loading-submit>
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <fieldset class="contents"<?= $readonly ? ' disabled' : '' ?>>
        <legend class="sr-only">Page</legend>

        <div class="grid gap-x-6 gap-y-4 lg:grid-cols-[2fr_1fr]">
            <div class="grid min-w-0 grid-rows-[auto_1fr] gap-4">
                <div class="grid gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_7rem]">
                    <label class="field">
                        <span>Titre *</span>
                        <input type="text" name="titre" maxlength="160" required<?= $isNew ? ' autofocus' : '' ?> value="<?= e($value('titre', $page->titre ?? '')) ?>" placeholder="Ex. À propos"<?= $invalid('titre') ?>>
                        <?= $error('titre') ?>
                    </label>
                    <label class="field">
                        <span>Adresse (vide = d'après le titre)</span>
                        <input type="text" name="slug" maxlength="120" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="<?= e($value('slug', $page->slug ?? '')) ?>" placeholder="a-propos"<?= $invalid('slug') ?>>
                        <?= $error('slug') ?>
                    </label>
                    <label class="field">
                        <span>Ordre</span>
                        <input type="number" name="ordre" min="0" max="9999" value="<?= e($value('ordre', (string) ($page->ordre ?? 0))) ?>"<?= $invalid('ordre') ?>>
                        <?= $error('ordre') ?>
                    </label>
                </div>

                <?= $view->partial('Contenu::_corps', [
                    'value' => $value('corps', $page->corps ?? ''),
                    'error' => $errors['corps'] ?? null,
                    'maxLength' => Markdown::MAX_LENGTH,
                ]) ?>
            </div>

            <div class="grid min-w-0 content-start gap-4">
                <?php if ($isNew) : ?>
                    <label class="field">
                        <span>Site *</span>
                        <select name="site" required<?= $invalid('site') ?>>
                            <?php if (count($sites) !== 1) : ?>
                                <option value="">Choisir un site</option>
                            <?php endif ?>
                            <?php foreach ($sites as $site) : ?>
                                <option value="<?= e($site->id) ?>"<?= $siteId === $site->id ? ' selected' : '' ?>><?= e($site->nom) ?></option>
                            <?php endforeach ?>
                        </select>
                        <?= $error('site') ?>
                    </label>
                <?php else : ?>
                    <p class="m-0 text-[0.875rem] text-muted">
                        Site <strong class="font-medium text-ink"><?= e($page->siteNom) ?></strong><br>
                        <?= e($page->auteurNom ?? 'Auteur inconnu') ?> · modifiée le <?= e(format_datetime($page->updatedAt)) ?>
                    </p>
                <?php endif ?>

                <label class="field">
                    <span>Titre pour Google (70 car., vide = titre)</span>
                    <input type="text" name="seoTitre" maxlength="70" value="<?= e($value('seoTitre', $page->seoTitre ?? '')) ?>"<?= $invalid('seoTitre') ?>>
                    <?= $error('seoTitre') ?>
                </label>

                <label class="field">
                    <span>Description pour Google (160 car.)</span>
                    <textarea name="metaDescription" rows="2" maxlength="160" class="resize-y"<?= $invalid('metaDescription') ?>><?= e($value('metaDescription', $page->metaDescription ?? '')) ?></textarea>
                    <?= $error('metaDescription') ?>
                </label>

                <?= $view->partial('Contenu::_apercu', ['apercu' => $apercu, 'readonly' => $readonly]) ?>
            </div>
        </div>

        <div class="flex flex-col gap-4 lg:flex-row lg:items-end">
            <div class="min-w-0 flex-1">
                <?php if ($readonly) : ?>
                    <?php if ($image !== null) : ?>
                        <img class="h-28 w-auto rounded-2xl bg-thumb object-cover" src="<?= e((string) $image['src']) ?>" srcset="<?= e((string) $image['srcset']) ?>" sizes="200px"
                             width="<?= e((int) $image['width']) ?>" height="<?= e((int) $image['height']) ?>" alt="<?= e((string) $image['alt']) ?>" loading="lazy" decoding="async">
                    <?php else : ?>
                        <p class="m-0 text-muted">Aucune image.</p>
                    <?php endif ?>
                <?php else : ?>
                    <?= $view->partial('Contenu::_image-picker', [
                        'name' => 'image',
                        'legend' => 'Image d\'en-tête',
                        'hint' => $isNew ? 'images partagées et de tes sites (vérifiée selon le site choisi).' : 'images partagées et de ' . $page->siteNom . '.',
                        'images' => $images,
                        'selected' => $value('image', $page->imageMediaId ?? ''),
                        'error' => $errors['image'] ?? null,
                        'compact' => true,
                    ]) ?>
                <?php endif ?>
            </div>

            <?php if ($canEdit) : ?>
                <div class="flex shrink-0 flex-wrap justify-end gap-2">
                    <a class="btn btn-outline" href="/contenu/pages">Annuler</a>
                    <?php if ($isNew) : ?>
                        <button type="submit" class="btn btn-outline">Créer le brouillon</button>
                        <button type="submit" class="btn btn-primary" name="publier" value="1">Créer et publier</button>
                    <?php else : ?>
                        <button type="submit" class="btn btn-primary">Enregistrer</button>
                    <?php endif ?>
                </div>
            <?php endif ?>
        </div>
    </fieldset>
</form>

<?php if (!$isNew && $canEdit) : ?>
    <div class="mt-4 flex flex-wrap items-center justify-end gap-3">
        <?php if ($page->statut->canBeDeleted()) : ?>
            <form method="post" action="/contenu/pages/<?= e($page->id) ?>/supprimer" class="m-0" data-confirm="Supprimer définitivement le brouillon « <?= e($page->titre) ?> » ?" data-loading-submit>
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                <button type="submit" class="btn btn-error">Supprimer le brouillon</button>
            </form>
        <?php else : ?>
            <p class="m-0 text-[0.875rem] text-muted">Une page déjà publiée ne se supprime pas : archive-la (elle disparaît alors du site).</p>
        <?php endif ?>
    </div>
<?php endif ?>

<script type="module" src="<?= e(asset('js/modules/contenu.js')) ?>"></script>
