<?php
/**
 * @var App\Core\View\View                                  $view
 * @var list<App\Modules\Notifications\Notification>        $notifications
 * @var string                                              $csrfToken
 */
$nonLues = count(array_filter($notifications, static fn ($n): bool => !$n->lue));
?>
<div class="mb-4 flex flex-wrap items-baseline justify-between gap-3">
    <h1 class="m-0">Notifications</h1>
    <?php if ($nonLues > 0) : ?>
        <form method="post" action="/notifications/lues" class="m-0" data-loading-submit>
            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
            <button type="submit" class="btn btn-outline">Tout marquer comme lu</button>
        </form>
    <?php endif ?>
</div>

<?php if ($notifications === []) : ?>
    <p class="rounded-card border border-dashed border-slate bg-surface/60 p-8 text-center text-muted">Aucune notification.</p>
<?php else : ?>
    <ul class="m-0 grid list-none gap-2 p-0">
        <?php foreach ($notifications as $notification) : ?>
            <li class="flex flex-wrap items-baseline justify-between gap-2 rounded-card bg-surface/80 p-4 shadow-card<?= $notification->lue ? ' opacity-70' : '' ?>">
                <span>
                    <?php if (!$notification->lue) : ?><span class="badge badge--nouveau mr-2">Nouveau</span><?php endif ?>
                    <?php if ($notification->lien !== null) : ?>
                        <a href="<?= e($notification->lien) ?>"><?= e($notification->titre) ?></a>
                    <?php else : ?>
                        <?= e($notification->titre) ?>
                    <?php endif ?>
                </span>
                <time class="text-[0.8125rem] text-muted"><?= e(format_datetime($notification->createdAt)) ?></time>
            </li>
        <?php endforeach ?>
    </ul>
<?php endif ?>
