<?php
/**
 * @var App\Shared\Pagination $pagination
 * @var array<string, string> $query      filtres actuels à conserver
 * @var string                $basePath
 */
?>
<?php if ($pagination->totalPages() > 1) : ?>
<nav class="mt-6 flex flex-wrap items-center justify-center gap-4 text-muted" aria-label="Pagination">
    <?php if ($pagination->hasPrevious()) : ?>
        <a class="btn btn-outline" href="<?= e($basePath . query_with($query, ['page' => $pagination->page - 1])) ?>" rel="prev">← Précédent</a>
    <?php endif ?>
    <span class="text-ink">Page <?= e($pagination->page) ?> sur <?= e($pagination->totalPages()) ?></span>
    <?php if ($pagination->hasNext()) : ?>
        <a class="btn btn-outline" href="<?= e($basePath . query_with($query, ['page' => $pagination->page + 1])) ?>" rel="next">Suivant →</a>
    <?php endif ?>
</nav>
<?php endif ?>
