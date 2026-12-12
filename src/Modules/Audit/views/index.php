<?php
/**
 * @var App\Core\View\View                          $view
 * @var list<App\Modules\Audit\AuditEntry>         $entries
 * @var App\Shared\Pagination                       $pagination
 * @var array<string, string>                       $query
 * @var list<App\Modules\Audit\AuditAction>        $actions
 * @var list<App\Modules\Audit\AuditResultat>      $resultats
 * @var list<App\Modules\Users\UserSummary>        $users
 * @var string|null                                 $filterError
 */
$selected = static fn (string $key, string $value): string => ($query[$key] ?? '') === $value ? ' selected' : '';
$tone = static fn (App\Modules\Audit\AuditResultat $r): string => match ($r) {
    App\Modules\Audit\AuditResultat::Succes => 'badge--gagne',
    App\Modules\Audit\AuditResultat::Echec => 'badge--perdu',
    App\Modules\Audit\AuditResultat::Refus => 'badge--nouveau',
};
?>
<div class="mb-4 flex flex-wrap items-baseline justify-between gap-3">
    <h1 class="m-0">Journal d'audit</h1>
    <p class="m-0 text-muted"><?= e($pagination->total) ?> événement<?= $pagination->total > 1 ? 's' : '' ?></p>
</div>
<p class="mt-0 mb-5 max-w-3xl text-muted">Actions sensibles : connexions, rôles, accès, publications, suppressions, configuration. Le journal est en ajout seul : rien n'y est modifié ni effacé. Il ne contient ni mot de passe, ni jeton, ni coordonnée de client.</p>

<?php if ($filterError !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($filterError) ?></p>
<?php endif ?>

<form method="get" action="/audit" class="mb-5 flex flex-wrap items-end gap-3 rounded-card bg-surface/60 p-4 shadow-card" role="search" aria-label="Filtrer le journal" data-loading-submit>
    <label class="field min-w-48 flex-1">
        <span>Action</span>
        <select name="action">
            <option value="">Toutes</option>
            <?php foreach ($actions as $action) : ?>
                <option value="<?= e($action->value) ?>"<?= $selected('action', $action->value) ?>><?= e($action->label()) ?></option>
            <?php endforeach ?>
        </select>
    </label>
    <label class="field min-w-36 flex-1">
        <span>Résultat</span>
        <select name="resultat">
            <option value="">Tous</option>
            <?php foreach ($resultats as $resultat) : ?>
                <option value="<?= e($resultat->value) ?>"<?= $selected('resultat', $resultat->value) ?>><?= e($resultat->label()) ?></option>
            <?php endforeach ?>
        </select>
    </label>
    <label class="field min-w-44 flex-1">
        <span>Auteur</span>
        <select name="user">
            <option value="">Tous</option>
            <?php foreach ($users as $u) : ?>
                <option value="<?= e($u->id) ?>"<?= $selected('user', $u->id) ?>><?= e($u->nom) ?></option>
            <?php endforeach ?>
        </select>
    </label>
    <label class="field min-w-36">
        <span>Du</span>
        <input type="date" name="du" value="<?= e($query['du'] ?? '') ?>">
    </label>
    <label class="field min-w-36">
        <span>Au</span>
        <input type="date" name="au" value="<?= e($query['au'] ?? '') ?>">
    </label>
    <button type="submit" class="btn btn-primary">Filtrer</button>
    <?php if ($query !== []) : ?>
        <a class="btn btn-outline" href="/audit">Effacer</a>
    <?php endif ?>
</form>

<?php if ($entries === []) : ?>
    <p class="rounded-card border border-dashed border-slate bg-surface/60 p-8 text-center text-muted">Aucun événement pour ces critères.</p>
<?php else : ?>
    <div class="overflow-x-auto rounded-card bg-surface/80 shadow-card">
        <table class="w-full border-collapse text-[0.9375rem]">
            <thead>
            <tr>
                <th scope="col" class="th">Date</th>
                <th scope="col" class="th">Auteur</th>
                <th scope="col" class="th">Action</th>
                <th scope="col" class="th">Ressource</th>
                <th scope="col" class="th">Résultat</th>
                <th scope="col" class="th">Détails</th>
                <th scope="col" class="th">IP</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($entries as $entry) : ?>
                <tr class="align-top hover:bg-row-hover">
                    <td class="td whitespace-nowrap tabular-nums"><?= e(format_datetime($entry->createdAt)) ?></td>
                    <td class="td"><?= e($entry->userNom ?? (($entry->contexte['via'] ?? null) === 'console' ? 'Console' : '—')) ?></td>
                    <td class="td"><?= e($entry->action?->label() ?? $entry->actionValue) ?></td>
                    <td class="td text-[0.8125rem]"><?= e($entry->ressourceType ?? '—') ?><?php if ($entry->ressourceId !== null) : ?><br><code class="text-muted"><?= e(substr($entry->ressourceId, 0, 13)) ?>…</code><?php endif ?></td>
                    <td class="td"><span class="badge <?= e($tone($entry->resultat)) ?>"><?= e($entry->resultat->label()) ?></span></td>
                    <td class="td text-[0.8125rem]">
                        <?php foreach ($entry->contexte as $key => $value) : ?>
                            <span class="block"><span class="text-muted"><?= e((string) $key) ?> :</span> <?= e(is_array($value) ? implode(', ', array_map(static fn ($v): string => is_scalar($v) ? (string) $v : '…', $value)) : (is_bool($value) ? ($value ? 'oui' : 'non') : (string) $value)) ?></span>
                        <?php endforeach ?>
                    </td>
                    <td class="td text-[0.8125rem] tabular-nums text-muted"><?= e($entry->ip ?? '—') ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
    <?= $view->partial('partials/pagination', ['pagination' => $pagination, 'query' => $query, 'basePath' => '/audit']) ?>
<?php endif ?>
