/**
 * Indicateur de chargement du back-office : logo RIMCO + balle FlyonUI (`loading loading-ball`).
 * Équivalent JavaScript de views/partials/loader.php (même rendu, mêmes classes).
 *
 *   import { createLoader, showButtonLoading } from './loader.js';
 *   zone.append(createLoader({ size: 'lg', label: 'Chargement des demandes…' }));
 *   const stop = showButtonLoading(bouton, 'Envoi en cours…');  // …puis stop() pour restaurer le bouton
 *
 * Accessibilité : role="status" + texte « sr-only » ; logo et balle sont décoratifs (aria-hidden / alt vide).
 * « Réduire les animations » : la balle reste affichée, sans rebondir (règle dans resources/css/app.css).
 */

// Classes écrites en entier : Tailwind ne détecte pas les noms construits par concaténation.
const SIZES = {
  xs: { ball: 'loading-xs', logo: 'size-5' },
  sm: { ball: 'loading-sm', logo: 'size-7' },
  md: { ball: '', logo: 'size-10' },
  lg: { ball: 'loading-lg', logo: 'size-14' },
  xl: { ball: 'loading-xl', logo: 'size-18' },
};

// Servi avec un cache d'un an (.htaccess) : si le logo change, donner un nouveau nom au fichier.
const LOGO_URL = '/assets/img/rimco-logo.webp';

/**
 * @param {{size?: 'xs'|'sm'|'md'|'lg'|'xl', label?: string}} [options]
 * @returns {HTMLElement}
 */
export function createLoader({ size = 'md', label = 'Chargement…' } = {}) {
  const choice = SIZES[size] ?? SIZES.md;

  const wrapper = document.createElement('span');
  wrapper.className = 'inline-flex flex-col items-center gap-1.5 text-primary';
  wrapper.setAttribute('role', 'status');

  const logo = document.createElement('img');
  logo.className = choice.logo;
  logo.src = LOGO_URL;
  logo.alt = '';
  logo.width = 144;
  logo.height = 144;

  const ball = document.createElement('span');
  ball.className = `loading loading-ball ${choice.ball}`.trim();
  ball.setAttribute('aria-hidden', 'true');

  const text = document.createElement('span');
  text.className = 'sr-only';
  text.textContent = label;

  wrapper.append(logo, ball, text);

  return wrapper;
}

/**
 * Petite balle dans un bouton (envoi en cours) : le bouton est désactivé, son texte reste visible.
 *
 * @param {HTMLButtonElement} button
 * @param {string} [label] annonce pour les lecteurs d'écran
 * @returns {() => void} restaure le bouton
 */
export function showButtonLoading(button, label = 'Envoi en cours…') {
  const indicator = document.createElement('span');
  indicator.className = 'inline-flex';
  indicator.setAttribute('role', 'status');

  const ball = document.createElement('span');
  ball.className = 'loading loading-ball loading-xs';
  ball.setAttribute('aria-hidden', 'true');

  const text = document.createElement('span');
  text.className = 'sr-only';
  text.textContent = label;

  indicator.append(ball, text);
  button.prepend(indicator);
  button.disabled = true;
  button.setAttribute('aria-busy', 'true');

  return () => {
    indicator.remove();
    button.disabled = false;
    button.removeAttribute('aria-busy');
  };
}
