<?php
/**
 * Modification d'une version (page dédiée) ; lecture seule pour un commercial.
 *
 * @var App\Core\View\View                     $view
 * @var App\Modules\Catalogue\Version          $version
 * @var App\Modules\Catalogue\Modele           $modele
 * @var bool                                   $canEdit
 * @var list<App\Shared\Enums\Carburant>      $carburants
 * @var list<App\Shared\Enums\Boite>          $boites
 * @var array<string, mixed>|null              $old
 * @var array<string, string>                  $errors
 * @var string                                 $csrfToken
 */
?>
<?php $retour = '/catalogue/modeles/' . $modele->id . '#versions'; ?>
<!-- En-tête compact : retour, titre et boutons sur une ligne, pour que le formulaire tienne sans défilement -->
<div class="mb-4 flex flex-wrap items-center gap-x-5 gap-y-3">
    <a class="inline-flex min-h-11 items-center gap-1 rounded-full bg-surface/70 pr-5 pl-3 text-ink shadow-card hover:text-primary-deep" href="<?= e($retour) ?>"><?= $view->partial('partials/icon', ['name' => 'chevron-left', 'class' => 'size-4']) ?><?= e($modele->marqueNom . ' ' . $modele->nom) ?></a>
    <div class="min-w-0 flex-1">
        <p class="m-0 text-muted"><?= e($modele->marqueNom . ' ' . $modele->nom) ?> · version</p>
        <h1 class="m-0 truncate"><?= e($version->nom) ?></h1>
    </div>
    <?php if ($canEdit) : ?>
        <div class="flex flex-wrap gap-2">
            <a class="btn btn-outline" href="<?= e($retour) ?>">Annuler</a>
            <button type="submit" form="form-version" class="btn btn-primary">Enregistrer</button>
        </div>
    <?php endif ?>
</div>

<?php if ($canEdit) : ?>
    <form method="post" action="/catalogue/versions/<?= e($version->id) ?>" class="card form" id="form-version" data-loading-submit>
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <?= $view->partial('Catalogue::_version-fields', [
            'version' => $version,
            'old' => $old,
            'errors' => $errors,
            'carburants' => $carburants,
            'boites' => $boites,
            'prefix' => 'version',
        ]) ?>
        <div class="flex justify-end gap-3 lg:hidden">
            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </div>
    </form>
<?php else : ?>
    <section class="card max-w-3xl" aria-labelledby="fiche-version">
        <h2 id="fiche-version">Fiche</h2>
        <dl class="m-0 grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-2">
            <dt class="text-[0.8125rem] text-muted">Prix</dt>
            <dd class="m-0"><?= e(format_prix($version->prix)) ?></dd>
            <dt class="text-[0.8125rem] text-muted">Énergie</dt>
            <dd class="m-0"><?= e($version->carburant->label()) ?></dd>
            <dt class="text-[0.8125rem] text-muted">Boîte</dt>
            <dd class="m-0"><?= e($version->boite->label()) ?></dd>
            <dt class="text-[0.8125rem] text-muted">Motorisation</dt>
            <dd class="m-0"><?= e($version->motorisation ?? '—') ?></dd>
            <dt class="text-[0.8125rem] text-muted">Puissance</dt>
            <dd class="m-0"><?= $version->puissanceCh !== null ? e($version->puissanceCh) . ' ch' : '—' ?></dd>
            <dt class="text-[0.8125rem] text-muted">Places</dt>
            <dd class="m-0"><?= e($version->places ?? '—') ?></dd>
        </dl>
        <?php if ($version->equipementsListe() !== []) : ?>
            <h3>Équipements</h3>
            <ul class="m-0 pl-5">
                <?php foreach ($version->equipementsListe() as $equipement) : ?>
                    <li><?= e($equipement) ?></li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>
<?php endif ?>
