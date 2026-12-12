<?php
/**
 * Champs d'une version (ajout sur la fiche modèle et page de modification).
 * Disposition sur toute la largeur : caractéristiques sur trois rangées de quatre colonnes, puis les équipements
 * en cases à cocher, une colonne par rubrique (Equipements::BASE) et une colonne « Autres » en saisie libre.
 * Une seule colonne sur mobile.
 *
 * @var App\Modules\Catalogue\Version|null    $version   null = nouvelle version
 * @var array<string, mixed>|null             $old       valeurs saisies d'un envoi refusé
 * @var array<string, string>                 $errors
 * @var list<App\Shared\Enums\Carburant>      $carburants
 * @var list<App\Shared\Enums\Boite>          $boites
 * @var string                                $prefix    préfixe des identifiants HTML (deux formulaires sur une page)
 */

use App\Modules\Catalogue\Equipements;

$value = static function (string $key, mixed $default) use ($old): string {
    $raw = $old !== null ? ($old[$key] ?? '') : $default;

    return is_scalar($raw) ? (string) $raw : '';
};
$invalid = static fn (string $key): string => isset($errors[$key])
    ? ' aria-invalid="true" aria-describedby="' . e($prefix . '-' . $key . '-error') . '"'
    : '';
$error = static fn (string $key): string => isset($errors[$key])
    ? '<span class="text-error-ink" id="' . e($prefix . '-' . $key . '-error') . '">' . e($errors[$key]) . '</span>'
    : '';
$actif = $old !== null ? ($old['actif'] ?? '1') === '1' : ($version?->actif ?? true);

// Équipements : après un envoi refusé, on réaffiche exactement ce qui a été coché / saisi.
if ($old !== null) {
    $coches = array_values(array_filter((array) ($old['equipements'] ?? []), 'is_string'));
    $autres = is_string($old['equipementsAutres'] ?? null) ? $old['equipementsAutres'] : '';
} else {
    $separes = Equipements::separer($version?->equipementsListe() ?? []);
    $coches = $separes['coches'];
    $autres = implode("\n", $separes['autres']);
}
?>
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
    <label class="field sm:col-span-2">
        <span>Nom de la version *</span>
        <input type="text" name="nom" maxlength="120" required value="<?= e($value('nom', $version?->nom ?? '')) ?>" placeholder="Ex. 1.6 T-GDI BVA GT-Line"<?= $invalid('nom') ?>>
        <?= $error('nom') ?>
    </label>

    <label class="field">
        <span>Prix (FCFA)</span>
        <input type="text" name="prix" inputmode="numeric" maxlength="20" value="<?= e($value('prix', $version?->prix !== null ? number_format($version->prix, 0, ',', ' ') : '')) ?>" placeholder="Vide = sur demande"<?= $invalid('prix') ?>>
        <?= $error('prix') ?>
    </label>

    <label class="field">
        <span>Motorisation</span>
        <input type="text" name="motorisation" maxlength="120" value="<?= e($value('motorisation', $version?->motorisation ?? '')) ?>" placeholder="Ex. 1.6 T-GDI 4 cylindres"<?= $invalid('motorisation') ?>>
        <?= $error('motorisation') ?>
    </label>

    <label class="field">
        <span>Carburant *</span>
        <select name="carburant" required<?= $invalid('carburant') ?>>
            <?php foreach ($carburants as $carburant) : ?>
                <option value="<?= e($carburant->value) ?>"<?= $value('carburant', $version?->carburant->value ?? '') === $carburant->value ? ' selected' : '' ?>><?= e($carburant->label()) ?></option>
            <?php endforeach ?>
        </select>
        <?= $error('carburant') ?>
    </label>

    <label class="field">
        <span>Boîte de vitesses *</span>
        <select name="boite" required<?= $invalid('boite') ?>>
            <?php foreach ($boites as $boite) : ?>
                <option value="<?= e($boite->value) ?>"<?= $value('boite', $version?->boite->value ?? 'AUTOMATIQUE') === $boite->value ? ' selected' : '' ?>><?= e($boite->label()) ?></option>
            <?php endforeach ?>
        </select>
        <?= $error('boite') ?>
    </label>

    <label class="field">
        <span>Puissance (ch)</span>
        <input type="number" name="puissanceCh" min="1" max="2000" value="<?= e($value('puissanceCh', $version?->puissanceCh ?? '')) ?>"<?= $invalid('puissanceCh') ?>>
        <?= $error('puissanceCh') ?>
    </label>

    <label class="field">
        <span>Places</span>
        <input type="number" name="places" min="1" max="60" value="<?= e($value('places', $version?->places ?? '')) ?>"<?= $invalid('places') ?>>
        <?= $error('places') ?>
    </label>

    <label class="field">
        <span>Ordre d'affichage</span>
        <input type="number" name="ordre" min="0" max="9999" value="<?= e($value('ordre', $version?->ordre ?? 0)) ?>"<?= $invalid('ordre') ?>>
        <?= $error('ordre') ?>
    </label>

    <div class="flex items-end sm:col-span-2 lg:col-span-3">
        <input type="hidden" name="actif" value="0">
        <label class="inline-flex min-h-11 items-center gap-2 text-ink md:min-h-10">
            <input class="size-5 accent-primary-deep" type="checkbox" name="actif" value="1"<?= $actif ? ' checked' : '' ?>>
            Version active (visible sur les sites, comptée dans le prix « à partir de »)
        </label>
    </div>
</div>

<fieldset class="m-0 grid min-w-0 gap-2 border-0 border-t border-dashed border-slate p-0 pt-3"<?= isset($errors['equipements']) ? ' aria-describedby="' . e($prefix . '-equipements-error') . '"' : '' ?>>
    <legend class="mb-1 p-0 text-[0.8125rem] font-medium text-muted">Équipements : cocher ceux de la version</legend>
    <?= $error('equipements') ?>

    <div class="grid gap-x-5 gap-y-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        <?php foreach (Equipements::BASE as $rubrique => $liste) : ?>
            <fieldset class="m-0 min-w-0 border-0 p-0">
                <legend class="mb-1 p-0 text-[0.8125rem] font-semibold text-ink"><?= e($rubrique) ?></legend>
                <ul class="m-0 grid list-none gap-0.5 p-0">
                    <?php foreach ($liste as $equipement) : ?>
                        <li>
                            <label class="flex min-h-11 cursor-pointer items-center gap-2 text-[0.8125rem] leading-tight text-ink md:min-h-[1.375rem]">
                                <input class="size-4 shrink-0 accent-primary-deep" type="checkbox" name="equipements[]" value="<?= e($equipement) ?>"<?= in_array($equipement, $coches, true) ? ' checked' : '' ?>>
                                <?= e($equipement) ?>
                            </label>
                        </li>
                    <?php endforeach ?>
                </ul>
            </fieldset>
        <?php endforeach ?>

        <label class="field grid-rows-[auto_1fr_auto] content-stretch">
            <span class="font-semibold text-ink">Autres (un par ligne)</span>
            <textarea name="equipementsAutres" rows="6" maxlength="5000" class="h-full min-h-32 resize-y text-[0.8125rem]" placeholder="Ex. Écran tactile 12,3 pouces&#10;Mode tout-terrain"><?= e($autres) ?></textarea>
        </label>
    </div>
</fieldset>
