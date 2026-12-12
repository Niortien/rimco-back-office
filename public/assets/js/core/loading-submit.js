import { showButtonLoading } from './loader.js';

/**
 * Évite le double envoi des formulaires qui rechargent la page.
 *
 *   <form method="post" action="…" data-loading-submit>
 *
 * À l'envoi : petite balle dans le bouton « submit » + bouton désactivé. Rien ne se passe si un autre script
 * a intercepté l'envoi (preventDefault : filtres TanStack, envoi d'image) : le bouton ne reste donc jamais bloqué.
 */

/** @param {HTMLFormElement} form */
function bind(form) {
  /** @type {null | (() => void)} */
  let restore = null;

  form.addEventListener('submit', (event) => {
    // Deuxième envoi pendant que la page se recharge : ignoré
    if (restore) {
      event.preventDefault();
      return;
    }

    const submitter = event.submitter instanceof HTMLButtonElement ? event.submitter : form.querySelector('button[type="submit"]');

    // Attendre la fin de la distribution de l'événement : les autres écouteurs (même enregistrés après celui-ci) ont pu l'annuler.
    window.setTimeout(() => {
      if (event.defaultPrevented || !(submitter instanceof HTMLButtonElement)) {
        return;
      }

      restore = showButtonLoading(submitter, 'Envoi en cours…');
    }, 0);
  });

  // Retour arrière : le navigateur restaure la page figée (bfcache), le bouton doit redevenir utilisable.
  window.addEventListener('pageshow', (event) => {
    if (event.persisted && restore) {
      restore();
      restore = null;
    }
  });
}

document.querySelectorAll('form[data-loading-submit]').forEach((form) => {
  if (form instanceof HTMLFormElement) {
    bind(form);
  }
});
