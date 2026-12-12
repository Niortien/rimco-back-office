<?php
/**
 * @var int    $status
 * @var string $message
 */
?>
<h1 class="text-center">Erreur <?= e($status) ?></h1>
<p class="text-center text-muted"><?= e($message) ?></p>
<p class="mt-6 flex justify-center"><a class="btn btn-primary" href="/">Retour au back-office</a></p>
