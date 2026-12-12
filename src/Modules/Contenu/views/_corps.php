<?php
/**
 * Zone de texte du corps (Markdown restreint). Elle remplit la hauteur restante de sa colonne
 * (field grid-rows-[auto_1fr_auto] + textarea h-full) : le formulaire tient dans un écran sans défilement.
 * L'aide de mise en forme et l'aperçu sont dans le panneau de droite (_apercu.php).
 *
 * @var string      $value     texte Markdown
 * @var string|null $error     message d'erreur du champ
 * @var int         $maxLength
 */
$error ??= null;
?>
<label class="field min-h-0 grid-rows-[auto_1fr_auto]">
    <span>Texte (mise en forme : voir l'aide)</span>
    <textarea name="corps" rows="6" maxlength="<?= e($maxLength) ?>" class="h-full min-h-36 resize-y leading-relaxed" data-apercu-source
        aria-describedby="<?= $error ? 'corps-error ' : '' ?>corps-aide"<?= $error ? ' aria-invalid="true"' : '' ?>><?= e($value) ?></textarea>
    <?php if ($error) : ?>
        <span class="text-error-ink" id="corps-error"><?= e($error) ?></span>
    <?php endif ?>
</label>
