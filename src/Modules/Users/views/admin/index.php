<?php
/**
 * @var list<App\Modules\Users\UserSummary> $users
 */
$tone = static fn (App\Modules\Users\UserSummary $u): string => match (true) {
    !$u->actif => 'badge--perdu',
    $u->invitationEnAttente => 'badge--nouveau',
    default => 'badge--gagne',
};
?>
<div class="mb-4 flex flex-wrap items-baseline justify-between gap-3">
    <h1 class="m-0">Utilisateurs</h1>
    <a class="btn btn-primary" href="/utilisateurs/inviter">Inviter un utilisateur</a>
</div>
<p class="mt-0 mb-5 max-w-3xl text-muted">Un compte par personne (pas de compte partagé). Les droits de chaque rôle sont fixés dans le code et vérifiés par le serveur à chaque action.</p>

<div class="overflow-x-auto rounded-card bg-surface/80 shadow-card">
    <table class="w-full border-collapse text-[0.9375rem]">
        <thead>
        <tr>
            <th scope="col" class="th">Nom</th>
            <th scope="col" class="th">Rôle</th>
            <th scope="col" class="th">Sites</th>
            <th scope="col" class="th">Statut</th>
            <th scope="col" class="th">Double auth.</th>
            <th scope="col" class="th">Dernière connexion</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u) : ?>
            <tr class="hover:bg-row-hover<?= $u->actif ? '' : ' text-muted' ?>">
                <td class="td"><a href="/utilisateurs/<?= e($u->id) ?>"><?= e($u->nom) ?></a><br><span class="text-[0.8125rem] text-muted"><?= e($u->email) ?></span></td>
                <td class="td"><?= e($u->role->label()) ?></td>
                <td class="td text-[0.875rem]"><?= $u->role->seesAllSites() ? 'Tous' : ($u->siteNoms === [] ? '<span class="text-error-ink">Aucun</span>' : e(implode(', ', $u->siteNoms))) ?></td>
                <td class="td"><span class="badge <?= e($tone($u)) ?>"><?= e($u->statutLabel()) ?></span></td>
                <td class="td"><?= $u->mfaEnabled ? 'Oui' : ($u->role->requiresMfa() ? '<span class="text-error-ink">Non (obligatoire)</span>' : 'Non') ?></td>
                <td class="td tabular-nums"><?= e($u->lastLoginAt !== null ? format_datetime($u->lastLoginAt) : '—') ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
</div>
