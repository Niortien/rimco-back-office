/**
 * Fiche d'un rendez-vous d'atelier : confirmation avant la suppression (<form data-confirm="…">).
 * Sans JavaScript, le formulaire s'envoie directement (le serveur ne supprime de toute façon qu'un rendez-vous annulé,
 * et seulement pour un administrateur).
 */

document.querySelectorAll('form[data-confirm]').forEach((form) => {
  form.addEventListener('submit', (event) => {
    if (!window.confirm(form.getAttribute('data-confirm') ?? 'Confirmer ?')) {
      // loading-submit.js voit l'envoi annulé et ne bloque pas le bouton.
      event.preventDefault();
    }
  });
});
