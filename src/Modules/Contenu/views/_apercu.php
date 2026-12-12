<?php
/**
 * Aide de mise en forme + aperçu du rendu (panneau de droite des formulaires du contenu), repliés par défaut.
 *
 * Aperçu : rendu par le serveur (Markdown::toHtml(), le même HTML que l'API envoie aux sites). Sans JavaScript, il montre
 * la dernière version enregistrée ; avec JavaScript (contenu.js), il est recalculé depuis le texte saisi à chaque ouverture
 * et sur « Actualiser ». Ce HTML est sûr par construction (tout le texte saisi y est échappé côté serveur).
 *
 * @var string $apercu    HTML sûr de la dernière version enregistrée
 * @var bool   $readonly  lecture seule (commercial) : aperçu ouvert
 */
?>
<div class="grid gap-2">
    <details class="rounded-2xl bg-sand/60 px-4 py-1 text-[0.8125rem]" id="corps-aide">
        <summary class="min-h-11 content-center font-medium md:min-h-9">Aide : mise en forme du texte</summary>
        <ul class="m-0 mb-2 grid list-none gap-1 p-0 text-muted">
            <li><code>## Titre</code> · <code>### Sous-titre</code></li>
            <li><code>**gras**</code> · <code>*italique*</code></li>
            <li><code>- élément</code> · <code>1. élément</code></li>
            <li><code>[texte](https://…)</code>, <code>(/location)</code>, <code>(tel:+225…)</code></li>
            <li>Ligne vide = nouveau paragraphe. Le HTML saisi s'affiche tel quel, jamais exécuté.</li>
        </ul>
    </details>

    <details class="rounded-2xl border border-dashed border-slate px-4 py-1" data-apercu<?= $readonly ? ' open' : '' ?>>
        <summary class="min-h-11 content-center text-[0.8125rem] font-medium md:min-h-9">Aperçu du rendu</summary>
        <div class="flex justify-end">
            <button type="button" class="btn btn-text btn-sm" data-apercu-actualiser hidden>Actualiser</button>
        </div>
        <div class="prose-contenu mb-3 max-h-80 overflow-y-auto" data-apercu-cible aria-live="polite">
            <?php if ($apercu === '') : ?>
                <p class="text-muted">Rien à afficher pour l'instant.</p>
            <?php else : ?>
                <?= $apercu /* HTML sûr produit par Markdown::toHtml() : tout le texte saisi y est échappé */ ?>
            <?php endif ?>
        </div>
    </details>
</div>
