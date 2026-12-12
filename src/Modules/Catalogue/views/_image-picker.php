<?php
/**
 * Sélecteur d'images de la médiathèque : grille de vignettes avec boutons radio (une image) ou cases à cocher (plusieurs).
 * Aucun envoi d'image ici : on choisit parmi les images déjà présentes (lien vers /medias pour en ajouter).
 *
 * @var App\Core\View\View          $view
 * @var string                      $name       nom du champ (ex. « logo », « medias[] »)
 * @var string                      $legend     titre du groupe (légende du fieldset)
 * @var list<array<string, mixed>>  $images     images au format MediaService::present()
 * @var string|null                 $selected   identifiant sélectionné (mode radio)
 * @var bool|null                   $multiple   true = cases à cocher
 * @var string|null                 $error      message d'erreur du champ
 * @var string|null                 $hint       aide affichée sous la légende
 * @var string|null                 $form       id du formulaire auquel rattacher les champs (sélecteur placé hors du <form>)
 * @var bool|null                   $compact    une seule rangée défilant horizontalement (formulaire sans défilement de page)
 */
$multiple ??= false;
$selected ??= null;
$error ??= null;
$form ??= null;
$compact ??= false;
$formAttr = $form !== null ? ' form="' . e($form) . '"' : '';
$itemSize = $compact ? ' w-32 shrink-0' : '';
$fieldId = 'picker-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($name));
?>
<fieldset class="m-0 grid min-w-0 gap-2 border-0 p-0"<?= $error ? ' aria-describedby="' . e($fieldId) . '-error"' : '' ?>>
    <legend class="mb-1 p-0 text-[0.8125rem] font-medium text-muted"><?= e($legend) ?></legend>
    <?php if (!empty($hint)) : ?>
        <p class="m-0 text-[0.8125rem] text-muted"><?= e($hint) ?></p>
    <?php endif ?>
    <?php if ($error) : ?>
        <p class="m-0 text-[0.8125rem] font-medium text-error-ink" id="<?= e($fieldId) ?>-error"><?= e($error) ?></p>
    <?php endif ?>

    <?php if ($images === []) : ?>
        <p class="m-0 rounded-2xl border border-dashed border-slate p-4 text-muted">
            Aucune image disponible. <a href="/medias">Ajouter des images dans la médiathèque</a>.
        </p>
    <?php else : ?>
        <div class="<?= $compact ? 'flex gap-2 overflow-x-auto rounded-2xl p-1' :'grid max-h-[26rem] grid-cols-2 gap-2 overflow-y-auto rounded-2xl p-1 sm:grid-cols-3 lg:grid-cols-4' ?>">
            <?php if (!$multiple) : ?>
                <label class="grid min-h-24 cursor-pointer place-items-center gap-1 rounded-2xl border border-dashed border-slate bg-surface/70 p-2 text-center text-[0.8125rem] text-muted has-checked:ring-3 has-checked:ring-primary-deep<?= $itemSize ?>">
                    <input type="radio" name="<?= e($name) ?>" value=""<?= $formAttr ?><?= $selected === null || $selected === '' ? ' checked' : '' ?>>
                    Aucune image
                </label>
            <?php endif ?>
            <?php foreach ($images as $image) : ?>
                <?php $checked = !$multiple && $selected === $image['id']; ?>
                <label class="relative grid cursor-pointer gap-1 rounded-2xl bg-surface/70 p-1.5 text-[0.75rem] text-muted has-checked:ring-3 has-checked:ring-primary-deep<?= $itemSize ?>">
                    <img class="aspect-4/3 w-full rounded-xl bg-thumb object-cover" src="<?= e((string) $image['src']) ?>" srcset="<?= e((string) $image['srcset']) ?>" sizes="160px"
                         width="<?= e((int) $image['width']) ?>" height="<?= e((int) $image['height']) ?>" alt="" loading="lazy" decoding="async">
                    <span class="flex items-start gap-1.5">
                        <input class="mt-0.5 size-4 shrink-0 accent-primary-deep" type="<?= $multiple ? 'checkbox' : 'radio' ?>" name="<?= e($name) ?>" value="<?= e((string) $image['id']) ?>"<?= $formAttr ?><?= $checked ? ' checked' : '' ?>>
                        <span class="line-clamp-2 break-words"><?= e(($image['alt'] ?? '') !== '' ? (string) $image['alt'] : 'Image sans description') ?></span>
                    </span>
                </label>
            <?php endforeach ?>
        </div>
        <p class="m-0 text-[0.8125rem] text-muted">Image absente ? <a href="/medias">L'ajouter dans la médiathèque</a>, puis recharger cette page.</p>
    <?php endif ?>
</fieldset>
