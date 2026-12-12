import { toast } from '../core/toast.js';

/**
 * Formulaires du contenu (article, page) :
 *
 *  1. Confirmation avant une action destructrice : <form data-confirm="Supprimer … ?">.
 *     Sans JavaScript, le formulaire s'envoie directement (le serveur refuse de toute façon de supprimer un contenu publié).
 *
 *  2. Aperçu du rendu : à l'ouverture de <details data-apercu> (et sur « Actualiser »), le texte saisi est envoyé à
 *     POST /contenu/apercu, qui renvoie le HTML produit par le MÊME convertisseur que l'API des sites (Markdown::toHtml(),
 *     tout le texte y est échappé). Sans JavaScript, l'aperçu montre la dernière version enregistrée.
 */

document.querySelectorAll('form[data-confirm]').forEach((form) => {
  form.addEventListener('submit', (event) => {
    if (!window.confirm(form.getAttribute('data-confirm') ?? 'Confirmer ?')) {
      // loading-submit.js voit l'envoi annulé et ne bloque pas le bouton.
      event.preventDefault();
    }
  });
});

const source = document.querySelector('[data-apercu-source]');
const panel = document.querySelector('details[data-apercu]');
const target = document.querySelector('[data-apercu-cible]');
const refresh = document.querySelector('[data-apercu-actualiser]');

if (source instanceof HTMLTextAreaElement && panel instanceof HTMLDetailsElement && target instanceof HTMLElement) {
  let lastRendered = source.value;

  const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

  const render = async () => {
    if (source.value === lastRendered && target.childElementCount > 0) {
      return;
    }

    target.setAttribute('aria-busy', 'true');

    try {
      const response = await fetch('/contenu/apercu', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': csrfToken(),
        },
        body: JSON.stringify({ corps: source.value }),
      });
      const payload = await response.json().catch(() => ({}));

      if (!response.ok) {
        throw new Error(payload.message ?? 'Aperçu impossible.');
      }

      // HTML sûr par construction (produit et échappé par le serveur, jamais par ce script).
      target.innerHTML = payload.data?.html || '<p class="text-muted">Rien à afficher pour l\'instant.</p>';
      lastRendered = source.value;
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'Aperçu impossible.');
    } finally {
      target.removeAttribute('aria-busy');
    }
  };

  if (refresh instanceof HTMLButtonElement) {
    refresh.hidden = false;
    refresh.addEventListener('click', render);
  }

  panel.addEventListener('toggle', () => {
    if (panel.open) {
      render();
    }
  });
}
