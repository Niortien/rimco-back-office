<?php
/**
 * Lien à usage unique, affiché UNE fois (réponse non mise en cache, jeton jamais enregistré en clair).
 *
 * @var App\Core\View\View              $view
 * @var App\Modules\Users\UserSummary   $target
 * @var App\Modules\Users\TokenType     $type
 * @var string                          $link
 * @var int                             $hours
 */
$isInvite = $type === App\Modules\Users\TokenType::Invitation;
?>
<p class="mb-5"><a class="inline-flex min-h-11 items-center gap-1 rounded-full bg-surface/70 pr-5 pl-3 text-ink shadow-card hover:text-primary-deep" href="/utilisateurs/<?= e($target->id) ?>"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-4']) ?><?= e($target->nom) ?></a></p>
<h1 class="mb-3"><?= $isInvite ? 'Lien d\'invitation' : 'Lien de réinitialisation' ?></h1>

<section class="card max-w-3xl" aria-labelledby="lien">
    <h2 id="lien" class="mt-0">À transmettre à <?= e($target->nom) ?></h2>
    <p class="alert alert--error" role="status">Ce lien n'est affiché qu'une fois. Copie-le maintenant. Valable <?= e($hours) ?> h, utilisable une seule fois.</p>
    <label class="field">
        <span>Lien</span>
        <input type="text" value="<?= e($link) ?>" readonly class="font-mono" aria-label="Lien à usage unique">
    </label>
    <p class="mb-0 text-[0.875rem] text-muted">Envoie-le par un canal sûr et direct (messagerie professionnelle). Ne le publie pas dans un groupe. Si tu le perds, crée un nouveau lien : l'ancien ne marchera plus.</p>
</section>
