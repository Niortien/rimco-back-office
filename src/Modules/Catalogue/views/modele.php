<?php
/**
 * Fiche modèle : informations et image principale, publication, galerie, versions.
 * Le commercial voit la même page en lecture seule (prix, équipements) pour répondre aux clients.
 *
 * @var App\Core\View\View                         $view
 * @var App\Modules\Catalogue\Modele               $modele
 * @var App\Modules\Catalogue\Marque               $marque
 * @var bool                                       $canEdit
 * @var array<string, mixed>|null                  $image       image principale (format MediaService::present())
 * @var list<array<string, mixed>>                 $gallery     galerie, dans l'ordre
 * @var list<array<string, mixed>>                 $selectable  images proposées pour l'image principale
 * @var list<array<string, mixed>>                 $addable     images proposées pour la galerie (pas encore dedans)
 * @var list<App\Modules\Catalogue\Version>        $versions
 * @var list<App\Shared\Enums\CategorieVehicule>  $categories
 * @var list<App\Shared\Enums\Carburant>          $carburants
 * @var list<App\Shared\Enums\Boite>              $boites
 * @var string|null                                $formName    formulaire refusé à réafficher (« modele » ou « version »)
 * @var array<string, mixed>|null                  $old
 * @var array<string, string>                      $errors
 * @var string                                     $csrfToken
 */
$modeleOld = $formName === 'modele' ? $old : null;
$modeleErrors = $formName === 'modele' ? $errors : [];
$value = static function (string $key, mixed $default) use ($modeleOld): string {
    $raw = $modeleOld !== null ? ($modeleOld[$key] ?? '') : $default;

    return is_scalar($raw) ? (string) $raw : '';
};
$invalid = static fn (string $key): string => isset($modeleErrors[$key]) ? ' aria-invalid="true" aria-describedby="modele-' . e($key) . '-error"' : '';
$error = static fn (string $key): string => isset($modeleErrors[$key])
    ? '<span class="text-error-ink" id="modele-' . e($key) . '-error">' . e($modeleErrors[$key]) . '</span>'
    : '';
$img = static fn (array $media, string $class, string $sizes): string => sprintf(
    '<img class="%s" src="%s" srcset="%s" sizes="%s" width="%d" height="%d" alt="%s" loading="lazy" decoding="async">',
    e($class),
    e((string) $media['src']),
    e((string) $media['srcset']),
    e($sizes),
    (int) $media['width'],
    (int) $media['height'],
    e((string) ($media['alt'] ?? '')),
);
$lastIndex = count($gallery) - 1;
?>
<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
        <a class="inline-flex min-h-11 items-center gap-1 rounded-full bg-surface/70 pr-5 pl-3 text-ink shadow-card hover:text-primary-deep" href="/catalogue?marque=<?= e($marque->id) ?>"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-4']) ?>Modèles <?= e($marque->nom) ?></a>
        <div>
            <p class="m-0 text-muted"><?= e($marque->nom) ?> · <?= e($modele->categorie->label()) ?></p>
            <h1 class="m-0"><?= e($modele->nom) ?></h1>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-3">
        <span class="badge badge--<?= e(strtolower($modele->statut->value)) ?>"><?= e($modele->statut->label()) ?></span>
        <span class="rounded-full bg-graphite px-4 py-1.5 text-white whitespace-nowrap">À partir de <strong class="font-medium"><?= e(format_prix($modele->prixAPartirDe)) ?></strong></span>
    </div>
</div>

<div class="grid gap-4 lg:grid-cols-[2fr_1fr]">
    <section class="card" id="infos" aria-labelledby="infos-titre">
        <h2 id="infos-titre">Informations</h2>

        <?php if ($canEdit) : ?>
            <!-- Toute la largeur, deux colonnes : champs courts à gauche, description à droite,
                 image principale en bandeau horizontal : le formulaire tient sans défilement de page. -->
            <form method="post" action="/catalogue/modeles/<?= e($modele->id) ?>" class="form" id="form-infos" data-loading-submit>
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">

                <div class="grid gap-x-6 gap-y-4 xl:grid-cols-2">
                <div class="grid content-start gap-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="field">
                        <span>Nom *</span>
                        <input type="text" name="nom" maxlength="80" required value="<?= e($value('nom', $modele->nom)) ?>"<?= $invalid('nom') ?>>
                        <?= $error('nom') ?>
                    </label>
                    <label class="field">
                        <span>Catégorie *</span>
                        <select name="categorie" required<?= $invalid('categorie') ?>>
                            <?php foreach ($categories as $categorie) : ?>
                                <option value="<?= e($categorie->value) ?>"<?= $value('categorie', $modele->categorie->value) === $categorie->value ? ' selected' : '' ?>><?= e($categorie->label()) ?></option>
                            <?php endforeach ?>
                        </select>
                        <?= $error('categorie') ?>
                    </label>
                </div>

                <div class="grid gap-4 sm:grid-cols-[2fr_1fr]">
                    <label class="field">
                        <span>Adresse sur les sites</span>
                        <input type="text" name="slug" maxlength="80" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="<?= e($value('slug', $modele->slug)) ?>"<?= $invalid('slug') ?>>
                        <?= $error('slug') ?>
                    </label>
                    <label class="field">
                        <span>Ordre d'affichage</span>
                        <input type="number" name="ordre" min="0" max="9999" value="<?= e($value('ordre', $modele->ordre)) ?>"<?= $invalid('ordre') ?>>
                        <?= $error('ordre') ?>
                    </label>
                </div>

                <label class="field">
                    <span>Accroche</span>
                    <input type="text" name="accroche" maxlength="160" value="<?= e($value('accroche', $modele->accroche ?? '')) ?>"<?= $invalid('accroche') ?>>
                    <?= $error('accroche') ?>
                </label>
                </div>

                <label class="field grid-rows-[auto_1fr_auto]">
                    <span>Description</span>
                    <textarea name="description" rows="6" maxlength="5000" class="h-full min-h-36 resize-y"<?= $invalid('description') ?>><?= e($value('description', $modele->description ?? '')) ?></textarea>
                    <?= $error('description') ?>
                </label>
                </div>

                <div class="flex flex-wrap items-end gap-4">
                    <div class="min-w-0 flex-1 basis-80">
                        <?= $view->partial('Catalogue::_image-picker', [
                            'name' => 'image',
                            'legend' => 'Image principale',
                            'hint' => 'Images partagées et images des sites qui affichent ' . $marque->nom . ' (faire défiler horizontalement).',
                            'images' => $selectable,
                            'selected' => $value('image', $modele->imageMediaId ?? ''),
                            'error' => $modeleErrors['image'] ?? null,
                            'compact' => true,
                        ]) ?>
                    </div>
                    <button type="submit" class="btn btn-primary ml-auto">Enregistrer les informations</button>
                </div>
            </form>
        <?php else : ?>
            <?php if ($image !== null) : ?>
                <?= $img($image, 'mb-4 aspect-16/9 w-full rounded-2xl bg-thumb object-cover', '(max-width: 900px) 100vw, 60vw') ?>
            <?php endif ?>
            <dl class="m-0 grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-2">
                <dt class="text-[0.8125rem] text-muted">Catégorie</dt>
                <dd class="m-0"><?= e($modele->categorie->label()) ?></dd>
                <?php if ($modele->accroche !== null) : ?>
                    <dt class="text-[0.8125rem] text-muted">Accroche</dt>
                    <dd class="m-0 break-words"><?= e($modele->accroche) ?></dd>
                <?php endif ?>
                <dt class="text-[0.8125rem] text-muted">Adresse</dt>
                <dd class="m-0"><code>/<?= e($marque->slug) ?>/<?= e($modele->slug) ?></code></dd>
            </dl>
            <?php if ($modele->description !== null) : ?>
                <h3>Description</h3>
                <p class="m-0 break-words"><?= nl2br(e($modele->description)) ?></p>
            <?php endif ?>
        <?php endif ?>
    </section>

    <div class="grid content-start gap-4">
    <section class="card flex flex-col gap-4" aria-labelledby="publication-titre">
        <h2 id="publication-titre" class="m-0">Publication</h2>
        <p class="m-0">
            Statut : <span class="badge badge--<?= e(strtolower($modele->statut->value)) ?>"><?= e($modele->statut->label()) ?></span>
        </p>
        <p class="m-0 text-muted">
            <?php if ($modele->statut === App\Shared\Enums\StatutPublication::Publie) : ?>
                Visible sur les sites qui affichent <?= e($marque->nom) ?><?= $marque->actif ? '' : ' (mais la marque est désactivée)' ?>.
            <?php else : ?>
                Invisible sur les sites.
            <?php endif ?>
            Modifié le <?= e(format_datetime($modele->updatedAt)) ?>.
        </p>

        <?php if ($canEdit) : ?>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($modele->statut->nextAllowed() as $statut) : ?>
                    <form method="post" action="/catalogue/modeles/<?= e($modele->id) ?>/statut" class="m-0" data-loading-submit>
                        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="statut" value="<?= e($statut->value) ?>">
                        <button type="submit" class="btn <?= $statut === App\Shared\Enums\StatutPublication::Publie ? 'btn-primary' : 'btn-outline' ?>"><?= e($statut->actionLabel()) ?></button>
                    </form>
                <?php endforeach ?>
            </div>

            <?php if ($modele->statut->canBeDeleted()) : ?>
                <form method="post" action="/catalogue/modeles/<?= e($modele->id) ?>/supprimer" class="m-0 border-t border-dashed border-slate pt-4" data-confirm="Supprimer définitivement le brouillon <?= e($modele->nom) ?>, ses versions et sa galerie ?" data-loading-submit>
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                    <button type="submit" class="btn btn-error">Supprimer le brouillon</button>
                </form>
            <?php else : ?>
                <p class="m-0 border-t border-dashed border-slate pt-4 text-[0.875rem] text-muted">Un modèle déjà publié ne se supprime pas : archive-le.</p>
            <?php endif ?>
        <?php endif ?>
    </section>
    </div>
</div>

<section class="card mt-4" id="galerie" aria-labelledby="galerie-titre">
    <h2 id="galerie-titre">Galerie photos</h2>

    <?php if ($gallery === []) : ?>
        <p class="text-muted">Aucune photo dans la galerie.</p>
    <?php else : ?>
        <ol class="m-0 mb-4 grid list-none grid-cols-2 gap-3 p-0 sm:grid-cols-3 lg:grid-cols-5">
            <?php foreach ($gallery as $index => $media) : ?>
                <li class="grid gap-2 rounded-2xl bg-surface/70 p-2">
                    <?= $img($media, 'aspect-4/3 w-full rounded-xl bg-thumb object-cover', '200px') ?>
                    <span class="line-clamp-2 text-[0.75rem] text-muted"><?= e($index + 1) ?>. <?= e(($media['alt'] ?? '') !== '' ? (string) $media['alt'] : 'Image sans description') ?></span>
                    <?php if ($canEdit) : ?>
                        <div class="flex flex-wrap gap-1">
                            <?php foreach (['haut' => ['chevron-left', 'Avancer'], 'bas' => ['chevron-right', 'Reculer']] as $sens => [$icon, $label]) : ?>
                                <?php if (($sens === 'haut' && $index > 0) || ($sens === 'bas' && $index < $lastIndex)) : ?>
                                    <form method="post" action="/catalogue/modeles/<?= e($modele->id) ?>/galerie/<?= e((string) $media['id']) ?>/deplacer" class="m-0">
                                        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="sens" value="<?= e($sens) ?>">
                                        <button type="submit" class="icon-btn size-11 md:size-9" aria-label="<?= e($label) ?> la photo <?= e($index + 1) ?>" title="<?= e($label) ?>"><?= $view->partial('partials/icon', ['name' => $icon, 'class' => 'size-4']) ?></button>
                                    </form>
                                <?php endif ?>
                            <?php endforeach ?>
                            <form method="post" action="/catalogue/modeles/<?= e($modele->id) ?>/galerie/<?= e((string) $media['id']) ?>/retirer" class="m-0 ml-auto">
                                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                                <button type="submit" class="btn btn-text btn-sm" aria-label="Retirer la photo <?= e($index + 1) ?> de la galerie">Retirer</button>
                            </form>
                        </div>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ol>
    <?php endif ?>

    <?php if ($canEdit) : ?>
        <details class="rounded-2xl border border-dashed border-slate p-4"<?= $gallery === [] ? ' open' : '' ?>>
            <summary class="min-h-11 content-center font-medium">Ajouter des photos à la galerie</summary>
            <form method="post" action="/catalogue/modeles/<?= e($modele->id) ?>/galerie" class="form mt-3" data-loading-submit>
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                <?= $view->partial('Catalogue::_image-picker', [
                    'name' => 'medias[]',
                    'legend' => 'Photos à ajouter (cocher une ou plusieurs)',
                    'images' => $addable,
                    'multiple' => true,
                ]) ?>
                <?php if ($addable !== []) : ?>
                    <div><button type="submit" class="btn btn-primary">Ajouter à la galerie</button></div>
                <?php endif ?>
            </form>
        </details>
    <?php endif ?>
</section>

<section class="card mt-4" id="versions" aria-labelledby="versions-titre">
    <h2 id="versions-titre">Versions et prix</h2>

    <?php if ($versions === []) : ?>
        <p class="text-muted">Aucune version : le modèle s'affiche en « Prix sur demande ».</p>
    <?php else : ?>
        <div class="mb-4 overflow-x-auto">
            <table class="w-full border-collapse text-[0.9375rem]">
                <caption class="sr-only">Versions de <?= e($modele->nom) ?></caption>
                <thead>
                <tr>
                    <th scope="col" class="th">Version</th>
                    <th scope="col" class="th">Prix</th>
                    <th scope="col" class="th">Énergie</th>
                    <th scope="col" class="th">Boîte</th>
                    <th scope="col" class="th">Puissance</th>
                    <th scope="col" class="th">Places</th>
                    <th scope="col" class="th">Sur les sites</th>
                    <?php if ($canEdit) : ?>
                        <th scope="col" class="th"><span class="sr-only">Actions</span></th>
                    <?php endif ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($versions as $version) : ?>
                    <tr class="align-top hover:bg-row-hover">
                        <td class="td whitespace-normal">
                            <span class="font-medium"><?= e($version->nom) ?></span>
                            <?php if ($version->motorisation !== null) : ?>
                                <span class="block text-[0.8125rem] text-muted"><?= e($version->motorisation) ?></span>
                            <?php endif ?>
                            <?php if ($version->equipementsListe() !== []) : ?>
                                <details class="mt-1 text-[0.8125rem]">
                                    <summary class="text-primary-deep">Équipements (<?= e(count($version->equipementsListe())) ?>)</summary>
                                    <ul class="m-0 mt-1 pl-5">
                                        <?php foreach ($version->equipementsListe() as $equipement) : ?>
                                            <li><?= e($equipement) ?></li>
                                        <?php endforeach ?>
                                    </ul>
                                </details>
                            <?php endif ?>
                        </td>
                        <td class="td"><?= e(format_prix($version->prix)) ?></td>
                        <td class="td"><?= e($version->carburant->label()) ?></td>
                        <td class="td"><?= e($version->boite->label()) ?></td>
                        <td class="td"><?= $version->puissanceCh !== null ? e($version->puissanceCh) . ' ch' : '—' ?></td>
                        <td class="td"><?= e($version->places ?? '—') ?></td>
                        <td class="td"><?= $version->actif ? 'Oui' : '<span class="badge">Masquée</span>' ?></td>
                        <?php if ($canEdit) : ?>
                            <td class="td">
                                <div class="flex gap-2">
                                    <a class="btn btn-outline btn-sm" href="/catalogue/versions/<?= e($version->id) ?>" aria-label="Modifier la version <?= e($version->nom) ?>">Modifier</a>
                                    <form method="post" action="/catalogue/versions/<?= e($version->id) ?>/supprimer" class="m-0" data-confirm="Supprimer la version <?= e($version->nom) ?> ?" data-loading-submit>
                                        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                                        <button type="submit" class="btn btn-text btn-sm" aria-label="Supprimer la version <?= e($version->nom) ?>">Supprimer</button>
                                    </form>
                                </div>
                            </td>
                        <?php endif ?>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>

    <?php if ($canEdit) : ?>
        <details class="rounded-2xl border border-dashed border-slate p-4" id="nouvelle-version"<?= $formName === 'version' || $versions === [] ? ' open' : '' ?>>
            <summary class="min-h-11 content-center font-medium">Ajouter une version</summary>
            <form method="post" action="/catalogue/modeles/<?= e($modele->id) ?>/versions" class="form mt-3" data-loading-submit>
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                <?= $view->partial('Catalogue::_version-fields', [
                    'version' => null,
                    'old' => $formName === 'version' ? $old : null,
                    'errors' => $formName === 'version' ? $errors : [],
                    'carburants' => $carburants,
                    'boites' => $boites,
                    'prefix' => 'nouvelle-version',
                ]) ?>
                <div><button type="submit" class="btn btn-primary">Ajouter la version</button></div>
            </form>
        </details>
    <?php endif ?>
</section>

<script type="module" src="<?= e(asset('js/modules/catalogue.js')) ?>"></script>
