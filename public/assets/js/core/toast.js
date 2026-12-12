/**
 * Notifications « toast » du back-office.
 *
 *   import { toast } from '../core/toast.js';
 *   toast.success('Image ajoutée.');
 *   toast.error('Connexion impossible.');
 *
 * Accessibilité :
 *   - les succès sont annoncés poliment (role="status"), les erreurs immédiatement (role="alert") ;
 *   - la disparition automatique se met en pause au survol et au focus clavier ;
 *   - chaque toast a un bouton de fermeture avec un libellé explicite ;
 *   - le texte est inséré comme texte (jamais innerHTML) : aucune injection possible.
 */

const DURATIONS = { success: 4000, info: 5000, error: 8000 };
const MAX_VISIBLE = 4;

let region = null;

function getRegion() {
  if (region?.isConnected) {
    return region;
  }

  region = document.createElement('section');
  region.className = 'pointer-events-none fixed inset-x-4 top-4 z-100 grid justify-items-center gap-2 sm:inset-x-auto sm:left-1/2 sm:w-105 sm:-translate-x-1/2';
  region.setAttribute('aria-label', 'Notifications');
  document.body.append(region);

  return region;
}

/**
 * @param {'success'|'error'|'info'} type
 * @param {string} message
 */
function show(type, message) {
  if (!message) {
    return;
  }

  const container = getRegion();

  // Un message identique déjà affiché n'est pas répété (ex. erreur réseau qui se reproduit).
  const duplicate = [...container.children].find((node) => node.dataset.message === message);
  if (duplicate) {
    return;
  }

  while (container.children.length >= MAX_VISIBLE) {
    container.firstElementChild?.remove();
  }

  const item = document.createElement('div');
  item.className = `toast toast--${type}`;
  item.dataset.message = message;
  item.setAttribute('role', type === 'error' ? 'alert' : 'status');

  const icon = document.createElement('span');
  icon.className = 'toast__icon';
  icon.setAttribute('aria-hidden', 'true');
  icon.textContent = { success: '✓', error: '!', info: 'i' }[type];

  const text = document.createElement('p');
  text.className = 'm-0 leading-snug break-words';
  text.textContent = message;

  const close = document.createElement('button');
  close.type = 'button';
  close.className = 'btn btn-text btn-square btn-sm -mt-1 -mr-1 text-xl leading-none';
  close.setAttribute('aria-label', 'Fermer la notification');
  close.textContent = '×';

  item.append(icon, text, close);
  container.append(item);

  let remaining = DURATIONS[type];
  let startedAt = Date.now();
  let timer = window.setTimeout(dismiss, remaining);

  function dismiss() {
    window.clearTimeout(timer);
    item.classList.add('toast--leaving');
    item.addEventListener('animationend', () => item.remove(), { once: true });
    // Sans animation (préférence « réduire les animations »), animationend ne se déclenche pas.
    window.setTimeout(() => item.remove(), 300);
  }

  const pause = () => {
    window.clearTimeout(timer);
    remaining -= Date.now() - startedAt;
  };

  const resume = () => {
    startedAt = Date.now();
    timer = window.setTimeout(dismiss, Math.max(remaining, 1500));
  };

  close.addEventListener('click', dismiss);
  item.addEventListener('mouseenter', pause);
  item.addEventListener('mouseleave', resume);
  item.addEventListener('focusin', pause);
  item.addEventListener('focusout', resume);
}

export const toast = {
  success: (message) => show('success', message),
  error: (message) => show('error', message),
  info: (message) => show('info', message),
};
