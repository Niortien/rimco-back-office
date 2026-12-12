import { toast } from './toast.js';

/**
 * Transforme les messages « flash » rendus par le serveur (après une action suivie d'une redirection :
 * changement de statut, connexion ratée…) en toasts.
 *
 * Sans JavaScript, ces messages restent affichés dans la page : rien n'est perdu.
 * Avec JavaScript, ils sont retirés de la page et affichés en toast.
 */
for (const element of document.querySelectorAll('[data-flash]')) {
  const type = element.getAttribute('data-flash');
  const message = element.textContent?.trim() ?? '';

  element.remove();

  if (type === 'success' || type === 'error' || type === 'info') {
    toast[type](message);
  }
}
