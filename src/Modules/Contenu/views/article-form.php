<?php
/**
 * Article : création et modification (lecture seule pour un commercial).
 *
 * Disposition sur toute la largeur, SANS défilement de page en 1366 × 768 : à gauche (2/3) titre + type, adresse + chapô
 * côte à côte puis le texte qui remplit la hauteur ; à droite (1/3) site, dates de publication / fin, modèle lié, aide et
 * aperçu ; en bas une rangée d'images défilante et les boutons alignés à droite. Une seule colonne sur mobile.
 * Les changements de statut (publier / planifier, archiver…) sont des formulaires séparés, dans l'en-tête.
 *
 * @var App\Core\View\View                         $view
 * @var App\Modules\Contenu\Article|null           $article
 * @var bool                                       $canEdit
 * @var App\Shared\Enums\EtatArticle|null          $etat
 * @var list<App\Modules\Sites\Site>               $sites       sites où l'utilisateur peut écrire
 * @var string                                     $siteId      site présélectionné (création)
 * @var list<App\Shared\Enums\TypeArticle>         $types
 * @var list<array<string, mixed>>                 $images      images proposées (format MediaService::present())
 * @var array<string, mixed>|null                  $image       image actuelle
 * @var list<array{id: string, nom: string, marque: string}> $modeles
 * @var string                                     $apercu      HTML sûr du corps enregistré
 * @var array<string, mixed>|null                  $old
 * @var array<string, string>                      $errors
 * @var string                                     $csrfToken
 */

use App\Modules\Contenu\Markdown;
use App\Shared\Enums\StatutPublication;

$isNew = $article === null;
$readonly = !$canEdit;
$value = static function (string $key, mixed $default) use ($old): string {
    $raw = $old !== null ? ($old[$key] ?? '') : $default;

    return is_scalar($raw) ? (string) $raw : '';
};
$invalid = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="article-' . e($key) . '-error"' : '';
$error = static fn (string $key): string => isset($errors[$key])
    ? '<span class="text-error-ink" id="article-' . e($key) . '-error">' . e($errors[$key]) . '</span>'
    : '';
// « 2026-11-20 09:30:00 » → « 2026-11-20T09:30 » (valeur d'un <input type="datetime-local">)
$local = static fn (?string $date): string => $date === null || $date === '' ? '' : substr(str_replace(' ', 'T', $date), 0, 16);
$modelesParMarque = [];
foreach ($modeles as $modele) {
    $modelesParMarque[$modele['marque']][] = $modele;
}
$modeleChoisi = $value('modele', $article->modeleId ?? '');
$futur = $article !== null && $article->publieLe !== null && $article->publieLe > date('Y-m-d H:i:s');
?>
<div class="mb-4 flex flex-wrap items-center gap-x-5 gap-y-2">
    <a class="inline-flex min-h-11 items-center gap-1 rounded-full bg-surface/70 pr-5 pl-3 text-ink shadow-card hover:text-primary-deep" href="/contenu"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-4']) ?>Articles</a>
    <div class="min-w-0 flex-1">
        <?php if (!$isNew) : ?>
            <p class="m-0 text-muted"><?= e($article->siteNom) ?> · <?= e($article->type->label()) ?></p>
        <?php endif ?>
        <h1 class="m-0 truncate text-2xl md:text-3xl"><?= e($isNew ? 'Nouvel article' : $article->titre) ?></h1>
    </div>

    <?php if (!$isNew && $etat !== null) : ?>
        <div class="flex flex-wrap items-center gap-2">
            <span class="badge badge--<?= e(strtolower($etat->value)) ?>"><?= e($etat->label()) ?></span>
            <?php if ($canEdit) : ?>
                <?php foreach ($article->statut->nextAllowed() as $statut) : ?>
                    <form method="post" action="/contenu/articles/<?= e($article->id) ?>/statut" class="m-0" data-loading-submit>
                        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="statut" value="<?= e($statut->value) ?>">
                        <button type="submit" class="btn <?= $statut === StatutPublication::Publie ? 'btn-primary' : 'btn-outline' ?>">
                            <?= e($statut === StatutPublication::Publie && $futur ? 'Planifier' : $statut->actionLabel()) ?>
                        </button>
                    </form>
                <?php endforeach ?>
            <?php endif ?>
        </div>
    <?php endif ?>
</div>

<?php if ($readonly) : ?>
    <p class="alert bg-sand/70 py-2 text-ink">Lecture seule : ton rôle permet de consulter le contenu, pas de le modifier.</p>
<?php endif ?>

<form method="post" action="<?= $isNew ? '/contenu/articles' : '/contenu/articles/' . e($article->id) ?>" class="card form" data-loading-submit>
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <fieldset class="contents"<?= $readonly ? ' disabled' : '' ?>>
        <legend class="sr-only">Article</legend>

        <div class="grid gap-x-6 gap-y-4 lg:grid-cols-[2fr_1fr]">
            <!-- Rédaction : champs courts côte à côte, puis le texte qui remplit la hauteur de la colonne -->
            <div class="grid min-w-0 grid-rows-[auto_auto_1fr] gap-4">
                <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_12rem]">
                    <label class="field">
                        <span>Titre *</span>
                        <input type="text" name="titre" maxlength="160" required<?= $isNew ? ' autofocus' : '' ?> value="<?= e($value('titre', $article->titre ?? '')) ?>" placeholder="Ex. Portes ouvertes Kia le 6 décembre"<?= $invalid('titre') ?>>
                        <?= $error('titre') ?>
                    </label>
                    <label class="field">
                        <span>Type *</span>
                        <select name="type" required<?= $invalid('type') ?>>
                            <?php foreach ($types as $type) : ?>
                                <option value="<?= e($type->value) ?>"<?= $value('type', $article->type->value ?? 'ACTUALITE') === $type->value ? ' selected' : '' ?>><?= e($type->label()) ?></option>
                            <?php endforeach ?>
                        </select>
                        <?= $error('type') ?>
                    </label>
                </div>

                <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                    <label class="field">
                        <span>Adresse (vide = d'après le titre)</span>
                        <input type="text" name="slug" maxlength="120" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="<?= e($value('slug', $article->slug ?? '')) ?>" placeholder="portes-ouvertes"<?= $invalid('slug') ?>>
                        <?= $error('slug') ?>
                    </label>
                    <label class="field">
                        <span>Chapô (résumé affiché dans les listes)</span>
                        <input type="text" name="chapo" maxlength="400" value="<?= e($value('chapo', $article->chapo ?? '')) ?>"<?= $invalid('chapo') ?>>
                        <?= $error('chapo') ?>
                    </label>
                </div>

                <?= $view->partial('Contenu::_corps', [
                    'value' => $value('corps', $article->corps ?? ''),
                    'error' => $errors['corps'] ?? null,
                    'maxLength' => Markdown::MAX_LENGTH,
                ]) ?>
            </div>

            <!-- Panneau publication -->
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
                        Site <strong class="font-medium text-ink"><?= e($article->siteNom) ?></strong> · <code>/<?= e($article->slug) ?></code><br>
                        <?= e($article->auteurNom ?? 'Auteur inconnu') ?> · modifié le <?= e(format_datetime($article->updatedAt)) ?>
                    </p>
                <?php endif ?>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                    <label class="field">
                        <span>Publication</span>
                        <input type="datetime-local" name="publieLe" value="<?= e($local($value('publieLe', $article->publieLe ?? ''))) ?>" aria-describedby="dates-aide"<?= $invalid('publieLe') ?>>
                        <?= $error('publieLe') ?>
                    </label>
                    <label class="field">
                        <span>Fin (promo, événement)</span>
                        <input type="datetime-local" name="finLe" value="<?= e($local($value('finLe', $article->finLe ?? ''))) ?>" aria-describedby="dates-aide"<?= $invalid('finLe') ?>>
                        <?= $error('finLe') ?>
                    </label>
                </div>
                <p class="-mt-2 mb-0 text-[0.75rem] text-muted" id="dates-aide">Vide = à la publication · future = planifié · après la fin : retiré du site.</p>

                <label class="field">
                    <span>Modèle concerné (promotion)</span>
                    <select name="modele"<?= $invalid('modele') ?>>
                        <option value="">Aucun</option>
                        <?php if ($readonly && $article?->modeleId !== null) : ?>
                            <option value="<?= e($article->modeleId) ?>" selected><?= e($article->modeleNom ?? 'Modèle') ?></option>
                        <?php endif ?>
                        <?php foreach ($modelesParMarque as $marque => $liste) : ?>
                            <optgroup label="<?= e($marque) ?>">
                                <?php foreach ($liste as $modele) : ?>
                                    <option value="<?= e($modele['id']) ?>"<?= $modeleChoisi === $modele['id'] ? ' selected' : '' ?>><?= e($modele['nom']) ?></option>
                                <?php endforeach ?>
                            </optgroup>
                        <?php endforeach ?>
                    </select>
                    <?= $error('modele') ?>
                </label>

                <?= $view->partial('Contenu::_apercu', ['apercu' => $apercu, 'readonly' => $readonly]) ?>
            </div>
        </div>

        <!-- Bandeau d'images (une rangée défilante) et boutons, alignés à droite -->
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
                        'legend' => 'Image principale',
                        'hint' => $isNew ? 'images partagées et de tes sites (vérifiée selon le site choisi).' : 'images partagées et de ' . $article->siteNom . '.',
                        'images' => $images,
                        'selected' => $value('image', $article->imageMediaId ?? ''),
                        'error' => $errors['image'] ?? null,
                        'compact' => true,
                    ]) ?>
                <?php endif ?>
            </div>

            <?php if ($canEdit) : ?>
                <div class="flex shrink-0 flex-wrap justify-end gap-2">
                    <a class="btn btn-outline" href="/contenu">Annuler</a>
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

<?php if (!$isNew && ($sites !== [] || $canEdit)) : ?>
    <div class="mt-4 grid gap-4 md:grid-cols-2">
        <?php if ($sites !== []) : ?>
            <section class="card" aria-labelledby="dupliquer-titre">
                <h2 id="dupliquer-titre" class="text-xl">Dupliquer</h2>
                <form method="post" action="/contenu/articles/<?= e($article->id) ?>/dupliquer" class="flex flex-wrap items-end gap-3" data-loading-submit>
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                    <label class="field min-w-48 flex-1">
                        <span>Copier en brouillon sur le site</span>
                        <select name="site" required>
                            <?php foreach ($sites as $site) : ?>
                                <option value="<?= e($site->id) ?>"<?= $site->id === $article->siteId ? ' selected' : '' ?>><?= e($site->nom) ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <button type="submit" class="btn btn-outline gap-1.5"><?= $view->partial('partials/icon', ['name' => 'copy', 'class' => 'size-4']) ?>Dupliquer</button>
                </form>
            </section>
        <?php endif ?>

        <?php if ($canEdit) : ?>
            <section class="card" aria-labelledby="supprimer-titre">
                <h2 id="supprimer-titre" class="text-xl">Supprimer</h2>
                <?php if ($article->statut->canBeDeleted()) : ?>
                    <form method="post" action="/contenu/articles/<?= e($article->id) ?>/supprimer" class="m-0" data-confirm="Supprimer définitivement le brouillon « <?= e($article->titre) ?> » ?" data-loading-submit>
                        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                        <button type="submit" class="btn btn-error">Supprimer le brouillon</button>
                    </form>
                <?php else : ?>
                    <p class="m-0 text-muted">Un article déjà publié ne se supprime pas : archive-le (il disparaît alors du site).</p>
                <?php endif ?>
            </section>
        <?php endif ?>
    </div>
<?php endif ?>

<script type="module" src="<?= e(asset('js/modules/contenu.js')) ?>"></script>
