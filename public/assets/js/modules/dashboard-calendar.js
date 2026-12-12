/**
 * Calendrier du tableau de bord : changer de semaine remplace uniquement la carte « calendrier »
 * (au lieu de recharger toute la page). Sans JavaScript, les liens fonctionnent comme avant.
 */

const SELECTOR = '#calendrier';
let controller = null;

function section() {
  return document.querySelector(SELECTOR);
}

async function loadWeek(url, { push }) {
  const current = section();
  if (!current) {
    window.location.assign(url);
    return;
  }

  controller?.abort();
  controller = new AbortController();
  current.setAttribute('aria-busy', 'true');
  current.style.opacity = '0.6';

  try {
    const response = await fetch(url, {
      signal: controller.signal,
      credentials: 'same-origin',
      headers: { Accept: 'text/html' },
    });
    if (!response.ok || response.redirected) {
      throw new Error('Réponse inattendue');
    }

    const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
    const next = doc.querySelector(SELECTOR);
    if (!next) {
      throw new Error('Calendrier absent');
    }

    // La carte est déjà à l'écran : pas d'animation d'entrée à rejouer.
    next.classList.remove('motion-safe:animate-rise');
    current.replaceWith(next);
    if (push) {
      history.pushState({ calendar: true }, '', url);
    }

    // Annonce discrète du changement pour les lecteurs d'écran, focus sur le titre de la semaine.
    const heading = next.querySelector('#calendrier-titre');
    if (heading) {
      heading.setAttribute('tabindex', '-1');
      heading.focus({ preventScroll: true });
    }
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') {
      return;
    }
    // Repli : navigation classique.
    window.location.assign(url);
  }
}

document.addEventListener('click', (event) => {
  if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
    return;
  }
  const link = event.target instanceof Element ? event.target.closest(`${SELECTOR} a[href]`) : null;
  if (!link) {
    return;
  }
  const url = new URL(link.href, window.location.href);
  if (url.origin !== window.location.origin || url.pathname !== '/') {
    return;
  }
  event.preventDefault();
  loadWeek(url.pathname + url.search, { push: true });
});

window.addEventListener('popstate', () => {
  if (section()) {
    loadWeek(window.location.pathname + window.location.search, { push: false });
  }
});
