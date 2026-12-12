<?php
/**
 * @var list<string> $codes codes de secours en clair : affichés ici une seule fois
 */
?>
<h1 class="mb-3">Double authentification activée</h1>
<p class="alert alert--success" role="status">À partir de maintenant, un code te sera demandé à chaque connexion.</p>

<section class="card max-w-xl" aria-labelledby="secours">
    <h2 id="secours" class="mt-0">Tes codes de secours</h2>
    <p class="text-muted">Chaque code permet de te connecter <strong>une seule fois</strong> si tu n'as plus ton téléphone. Note-les maintenant dans un endroit sûr (gestionnaire de mots de passe) : ils ne seront plus jamais affichés.</p>
    <ul class="m-0 grid list-none grid-cols-2 gap-2 p-0 font-mono text-lg">
        <?php foreach ($codes as $code) : ?>
            <li class="rounded-card bg-surface px-3 py-2 text-center select-all"><?= e($code) ?></li>
        <?php endforeach ?>
    </ul>
    <p class="mb-0 mt-5"><a class="btn btn-primary" href="/">J'ai noté mes codes</a></p>
</section>
