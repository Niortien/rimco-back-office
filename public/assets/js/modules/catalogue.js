/**
 * Écrans du catalogue (fiche modèle, formulaire de marque) : confirmation avant une action destructrice.
 *
 *   <form method="post" action="…/supprimer" data-confirm="Supprimer la version X ?">
 *
 * Sans JavaScript, le formulaire s'envoie directement (le serveur refuse de toute façon ce qui n'est pas permis :
 * modèle publié, marque qui a des modèles).
 */

document.querySelectorAll('form[data-confirm]').forEach((form) => {
  form.addEventListener('submit', (event) => {
    const message = form.getAttribute('data-confirm') ?? 'Confirmer ?';

    if (!window.confirm(message)) {
      // loading-submit.js voit l'envoi annulé et ne bloque pas le bouton.
      event.preventDefault();
    }
  });
});
