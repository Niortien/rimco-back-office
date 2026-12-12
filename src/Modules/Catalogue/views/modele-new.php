<?php
/**
 * Création d'un modèle (brouillon). Image, galerie et versions s'ajoutent ensuite sur la fiche.
 * Mise en page étalée sur toute la largeur (deux colonnes sur ordinateur) : le formulaire tient
 * dans un écran sans défilement ; une seule colonne sur mobile.
 *
 * @var App\Core\View\View                         $view
 * @var list<App\Modules\Catalogue\Marque>        $marques     marques que l'utilisateur peut enrichir
 * @var list<App\Shared\Enums\CategorieVehicule>  $categories
 * @var array<string, mixed>|null                  $old
 * @var array<string, string>                      $errors
 * @var string                                     $marqueId    marque présélectionnée
 * @var string                                     $csrfToken
 */
$value = static function (string $key, mixed $default) use ($old): string {
    $raw = $old !== null ? ($old[$key] ?? '') : $default;

    return is_scalar($raw) ? (string) $raw : '';
};
$invalid = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="modele-' . e($key) . '-error"' : '';
$error = static fn (string $key): string => isset($errors[$key])
    ? '<span class="text-error-ink" id="modele-' . e($key) . '-error">' . e($errors[$key]) . '</span>'
    : '';
?>
<div class="mb-5 flex flex-wrap items-center gap-x-5 gap-y-3">
    <a class="inline-flex min-h-11 items-center gap-1 rounded-full bg-surface/70 pr-5 pl-3 text-ink shadow-card hover:text-primary-deep" href="/catalogue"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-4']) ?>Catalogue</a>
    <h1 class="m-0">Nouveau modèle</h1>
</div>

<form method="post" action="/catalogue/modeles" class="card form" data-loading-submit>
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <p class="m-0 text-muted">Le modèle est créé en <strong>brouillon</strong> : invisible sur les sites tant qu'il n'est pas publié. Image, galerie et versions s'ajoutent ensuite sur sa fiche.</p>

    <div class="grid gap-x-6 gap-y-4 lg:grid-cols-2">
        <!-- Colonne gauche : champs courts -->
        <div class="grid content-start gap-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="field">
                    <span>Marque *</span>
                    <select name="marque" required<?= $invalid('marque') ?>>
                        <?php foreach ($marques as $marque) : ?>
                            <option value="<?= e($marque->id) ?>"<?= $marqueId === $marque->id ? ' selected' : '' ?>><?= e($marque->nom) ?></option>
                        <?php endforeach ?>
                    </select>
                    <?= $error('marque') ?>
                </label>

                <label class="field">
                    <span>Catégorie *</span>
                    <select name="categorie" required<?= $invalid('categorie') ?>>
                        <?php foreach ($categories as $categorie) : ?>
                            <option value="<?= e($categorie->value) ?>"<?= $value('categorie', 'SUV') === $categorie->value ? ' selected' : '' ?>><?= e($categorie->label()) ?></option>
                        <?php endforeach ?>
                    </select>
                    <?= $error('categorie') ?>
                </label>
            </div>

            <label class="field">
                <span>Nom *</span>
                <input type="text" name="nom" maxlength="80" required autofocus value="<?= e($value('nom', '')) ?>" placeholder="Ex. Sportage"<?= $invalid('nom') ?>>
                <?= $error('nom') ?>
            </label>

            <div class="grid gap-4 sm:grid-cols-[1fr_10rem]">
                <label class="field">
                    <span>Adresse sur les sites (vide = déduite du nom)</span>
                    <input type="text" name="slug" maxlength="80" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="<?= e($value('slug', '')) ?>" placeholder="Ex. sportage"<?= $invalid('slug') ?>>
                    <?= $error('slug') ?>
                </label>

                <label class="field">
                    <span>Ordre d'affichage</span>
                    <input type="number" name="ordre" min="0" max="9999" value="<?= e($value('ordre', '0')) ?>"<?= $invalid('ordre') ?>>
                    <?= $error('ordre') ?>
                </label>
            </div>

            <label class="field">
                <span>Accroche</span>
                <input type="text" name="accroche" maxlength="160" value="<?= e($value('accroche', '')) ?>" placeholder="Ex. Le SUV familial au design audacieux"<?= $invalid('accroche') ?>>
                <?= $error('accroche') ?>
            </label>
        </div>

        <!-- Colonne droite : texte long, à la hauteur de la colonne gauche -->
        <label class="field grid-rows-[auto_1fr_auto]">
            <span>Description</span>
            <textarea name="description" rows="6" maxlength="5000" class="h-full min-h-36 resize-y"<?= $invalid('description') ?>><?= e($value('description', '')) ?></textarea>
            <?= $error('description') ?>
        </label>
    </div>

    <div class="flex flex-wrap justify-end gap-3">
        <a class="btn btn-outline" href="/catalogue">Annuler</a>
        <button type="submit" class="btn btn-primary">Créer le brouillon</button>
    </div>
</form>
