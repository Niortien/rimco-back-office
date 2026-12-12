<?php
/**
 * @var App\Core\View\View                 $view
 * @var list<array<string, mixed>>         $rows        images au format Media::toListArray()
 * @var App\Shared\Pagination              $pagination
 * @var array{data: list<array<string, mixed>>, meta: array<string, int>} $initialPage
 * @var array<string, string>              $query
 * @var list<App\Modules\Sites\Site>      $sites
 * @var string                             $sharedFilter
 * @var bool                               $canUpload
 * @var bool                               $canShare
 * @var string                             $csrfToken
 *
 * Sans JavaScript : tableau HTML + pagination classique.
 * Avec JavaScript : media-table.js remplace [data-media-table] par le tableau TanStack
 * (tri, filtres instantanés), et media-upload.js le rafraîchit après chaque envoi.
 */
$selected = static fn (string $key, string $value): string => ($query[$key] ?? '') === $value ? ' selected' : '';
?>
<div class="mb-4 flex flex-wrap items-baseline justify-between gap-3">
    <h1 class="m-0">Médiathèque</h1>
    <p class="m-0 text-muted" data-media-count><?= e($pagination->total) ?> image<?= $pagination->total > 1 ? 's' : '' ?></p>
</div>

<?php if ($canUpload) : ?>
    <form class="card mb-5 grid gap-4 min-[900px]:grid-cols-3 min-[900px]:items-end" method="post" action="/medias" enctype="multipart/form-data" data-media-upload>
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">

        <label class="field">
            <span>Image (JPEG, PNG ou WebP)</span>
            <input type="file" name="fichier" accept="image/jpeg,image/png,image/webp" required>
        </label>

        <label class="field">
            <span>Site</span>
            <select name="site">
                <?php if ($canShare) : ?>
                    <option value="">Tous les sites (image partagée)</option>
                <?php endif ?>
                <?php foreach ($sites as $site) : ?>
                    <option value="<?= e($site->id) ?>"><?= e($site->nom) ?></option>
                <?php endforeach ?>
            </select>
        </label>

        <label class="field">
            <span>Description de l'image (texte alternatif)</span>
            <input type="text" name="alt" maxlength="200" placeholder="Ex. Kia Sportage 2026 gris, vue de face">
        </label>

        <div class="flex items-center gap-3">
            <button type="submit" class="btn btn-primary">Envoyer</button>
            <progress class="flex-1" max="100" value="0" hidden data-progress></progress>
        </div>
        <p class="col-span-full m-0 min-h-[1.5em] text-muted" role="status" aria-live="polite" data-status></p>
    </form>
<?php endif ?>

<form method="get" action="/medias" class="mb-5 flex flex-wrap items-end gap-3 rounded-card bg-surface/60 p-4 shadow-card" role="search" aria-label="Filtrer les images" data-media-filters data-loading-submit>
    <label class="field min-w-40 flex-1">
        <span>Recherche</span>
        <input type="search" name="q" value="<?= e($query['q'] ?? '') ?>" placeholder="Description ou nom du fichier">
    </label>

    <label class="field min-w-40 flex-1">
        <span>Site</span>
        <select name="site">
            <option value="">Tous</option>
            <option value="<?= e($sharedFilter) ?>"<?= $selected('site', $sharedFilter) ?>>Images partagées</option>
            <?php foreach ($sites as $site) : ?>
                <option value="<?= e($site->id) ?>"<?= $selected('site', $site->id) ?>><?= e($site->nom) ?></option>
            <?php endforeach ?>
        </select>
    </label>

    <button type="submit" class="btn btn-outline">Filtrer</button>
    <?php if ($query !== []) : ?>
        <a class="btn btn-text" href="/medias">Effacer</a>
    <?php endif ?>
</form>

<div class="group" data-media-table aria-live="polite">
<?php if ($rows === []) : ?>
    <p class="rounded-card border border-dashed border-slate bg-surface/60 p-8 text-center text-muted">Aucune image pour ces critères.</p>
<?php else : ?>
    <div class="overflow-x-auto rounded-card bg-surface/80 shadow-card group-aria-busy:opacity-60 group-aria-busy:transition-opacity">
        <table class="w-full border-collapse text-[0.9375rem]">
            <thead>
            <tr>
                <th scope="col" class="th">Aperçu</th>
                <th scope="col" class="th">Description</th>
                <th scope="col" class="th">Fichier</th>
                <th scope="col" class="th">Dimensions</th>
                <th scope="col" class="th">Site</th>
                <th scope="col" class="th">Ajoutée le</th>
                <th scope="col" class="th">Identifiant</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row) : ?>
                <tr class="hover:bg-row-hover">
                    <td class="td">
                        <span class="relative block aspect-4/3 w-24 overflow-hidden rounded-md bg-thumb">
                            <img class="absolute inset-0 size-full scale-110 object-cover blur-md" src="<?= e((string) $row['lqip']) ?>" alt="" aria-hidden="true">
                            <img class="absolute inset-0 size-full object-cover" src="<?= e((string) $row['src']) ?>" srcset="<?= e((string) $row['srcset']) ?>"
                                 sizes="96px" width="<?= e((int) $row['width']) ?>" height="<?= e((int) $row['height']) ?>"
                                 alt="<?= e((string) $row['alt']) ?>" loading="lazy" decoding="async">
                        </span>
                    </td>
                    <td class="td"><?= e((string) $row['alt'] !== '' ? (string) $row['alt'] : '—') ?></td>
                    <td class="td"><?= e((string) $row['nom']) ?></td>
                    <td class="td"><?= e((string) $row['dimensions']) ?></td>
                    <td class="td"><?= e((string) $row['site']) ?></td>
                    <td class="td"><?= e(format_datetime((string) $row['createdAt'])) ?></td>
                    <td class="td"><code class="inline-block max-w-[14ch] truncate align-middle text-xs text-muted select-all"><?= e((string) $row['id']) ?></code></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>

    <?= $view->partial('partials/pagination', ['pagination' => $pagination, 'query' => $query, 'basePath' => '/medias']) ?>
<?php endif ?>
</div>

<?php /* JSON non exécutable (autorisé par la CSP) ; les drapeaux JSON_HEX_* empêchent toute sortie de la balise. */ ?>
<script type="application/json" id="media-initial"><?= json_encode(
    $initialPage,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
) ?></script>
<?= $view->partial('partials/table-modules') ?>
<script type="module" src="<?= e(asset('js/modules/media-table.js')) ?>"></script>
<script type="module" src="<?= e(asset('js/modules/media-upload.js')) ?>"></script>
