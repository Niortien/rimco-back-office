import { createServerTable } from '../core/data-table.js';
import { CATEGORIE_TONES, toneBadge } from '../core/tones.js';

/**
 * Tableau des modèles du catalogue : colonnes, filtres et compteur.
 * Les données arrivent de GET /catalogue (JSON) ; le tri et les filtres sont appliqués par le serveur
 * (liste blanche ModeleRepository::ORDER_COLUMNS).
 */

const root = document.querySelector('[data-catalogue-table]');
const initialScript = document.getElementById('catalogue-initial');

if (root && initialScript) {
  const filtersForm = document.querySelector('[data-catalogue-filters]');
  const counter = document.querySelector('[data-catalogue-count]');

  /** « 2026-11-16 14:35:12 » → « 16/11/2026 à 14:35 » (sans dépendre du fuseau du navigateur). */
  const formatDate = (value) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(value ?? '');
    return match ? `${match[3]}/${match[2]}/${match[1]} à ${match[4]}:${match[5]}` : '—';
  };

  const link = (href, text) => {
    const a = document.createElement('a');
    a.href = href;
    a.textContent = text;
    return a;
  };

  // Classes écrites en entier : la variante de couleur ne dépend jamais d'une concaténation.
  const BADGE_CLASSES = {
    BROUILLON: 'badge badge--brouillon',
    PUBLIE: 'badge badge--publie',
    ARCHIVE: 'badge badge--archive',
  };

  const badge = (statut, label) => {
    const span = document.createElement('span');
    span.className = BADGE_CLASSES[statut] ?? 'badge';
    span.textContent = label;
    return span;
  };

  const columns = [
    { id: 'marque', accessorKey: 'marque', header: 'Marque' },
    { id: 'nom', accessorKey: 'nom', header: 'Modèle', meta: { cell: (row) => link(`/catalogue/modeles/${encodeURIComponent(row.id)}`, row.nom) } },
    { id: 'categorie', accessorKey: 'categorieLabel', header: 'Catégorie', meta: { cell: (row) => toneBadge(CATEGORIE_TONES, row.categorie, row.categorieLabel) } },
    { id: 'statut', accessorKey: 'statutLabel', header: 'Statut', meta: { cell: (row) => badge(row.statut, row.statutLabel) } },
    { id: 'versions', accessorKey: 'versions', header: 'Versions' },
    { id: 'prix', accessorKey: 'prixLabel', header: 'À partir de' },
    { id: 'updatedAt', accessorKey: 'updatedAt', header: 'Modifié le', meta: { cell: (row) => formatDate(row.updatedAt) } },
    {
      id: 'fiche',
      accessorKey: 'id',
      header: 'Fiche',
      enableSorting: false,
      meta: {
        cell: (row) => {
          const a = link(`/catalogue/modeles/${encodeURIComponent(row.id)}`, 'Ouvrir la fiche');
          a.className = 'btn btn-outline btn-sm whitespace-nowrap';
          a.setAttribute('aria-label', `Ouvrir la fiche ${row.marque} ${row.nom}`);
          return a;
        },
      },
    },
  ];

  const readFilters = () => {
    if (!(filtersForm instanceof HTMLFormElement)) {
      return {};
    }

    const data = new FormData(filtersForm);
    return Object.fromEntries(['q', 'marque', 'categorie', 'statut'].map((key) => [key, String(data.get(key) ?? '')]));
  };

  const table = createServerTable({
    root,
    url: '/catalogue',
    queryKey: 'catalogue',
    columns,
    caption: 'Modèles du catalogue',
    emptyMessage: 'Aucun modèle pour ces critères.',
    initial: JSON.parse(initialScript.textContent ?? 'null') ?? undefined,
    filters: readFilters(),
    defaultSorting: { id: 'marque', desc: false },
    // Le catalogue change rarement : pas de rafraîchissement automatique
    refetchInterval: false,
    onMeta: (meta) => {
      if (counter) {
        counter.textContent = `${meta.total} modèle${meta.total > 1 ? 's' : ''}`;
      }
    },
  });

  if (filtersForm instanceof HTMLFormElement) {
    filtersForm.addEventListener('submit', (event) => {
      event.preventDefault();
      table.setFilters(readFilters());
    });

    // Listes déroulantes : filtrage immédiat. Recherche : après une courte pause de frappe.
    filtersForm.querySelectorAll('select').forEach((select) => {
      select.addEventListener('change', () => table.setFilters(readFilters()));
    });

    // Carte de la marque filtrée mise en évidence (même règle que le rendu serveur : aria-current)
    filtersForm.querySelector('select[name="marque"]')?.addEventListener('change', (event) => {
      const marque = event.target instanceof HTMLSelectElement ? event.target.value : '';
      document.querySelectorAll('[data-marque-card]').forEach((card) => {
        if (card instanceof HTMLElement && card.dataset.marqueCard === marque) {
          card.setAttribute('aria-current', 'true');
        } else {
          card.removeAttribute('aria-current');
        }
      });
    });

    let timer;
    filtersForm.querySelector('input[name="q"]')?.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(() => table.setFilters(readFilters()), 300);
    });
  }
}
