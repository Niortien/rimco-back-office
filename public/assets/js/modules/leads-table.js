import { createServerTable } from '../core/data-table.js';
import { TYPE_LEAD_TONES, createSiteTag, toneBadge } from '../core/tones.js';

/**
 * Tableau des demandes : colonnes, filtres et compteur.
 * Les données arrivent de GET /leads (JSON) ; le tri et les filtres sont appliqués par le serveur.
 */

const root = document.querySelector('[data-leads-table]');
const initialScript = document.getElementById('leads-initial');

if (root && initialScript) {
  const filtersForm = document.querySelector('[data-leads-filters]');
  const counter = document.querySelector('[data-leads-count]');
  const siteTag = createSiteTag(filtersForm?.querySelector('select[name="site"]') ?? null);

  /** « 2026-11-08 14:35:12 » → « 08/11/2026 à 14:35 » (sans dépendre du fuseau du navigateur). */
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
    NOUVEAU: 'badge badge--nouveau',
    CONTACTE: 'badge badge--contacte',
    RDV_FIXE: 'badge badge--rdv_fixe',
    GAGNE: 'badge badge--gagne',
    PERDU: 'badge badge--perdu',
  };

  const badge = (statut, label) => {
    const span = document.createElement('span');
    span.className = BADGE_CLASSES[statut] ?? 'badge';
    span.textContent = label;
    return span;
  };

  const columns = [
    { id: 'createdAt', accessorKey: 'createdAt', header: 'Reçue le', meta: { cell: (row) => formatDate(row.createdAt) } },
    { id: 'client', accessorKey: 'client', header: 'Client', meta: { cell: (row) => link(`/leads/${encodeURIComponent(row.id)}`, row.client) } },
    { id: 'telephone', accessorKey: 'telephone', header: 'Téléphone', enableSorting: false, meta: { cell: (row) => link(`tel:${row.telephone}`, row.telephone) } },
    { id: 'type', accessorKey: 'typeLabel', header: 'Type', meta: { cell: (row) => toneBadge(TYPE_LEAD_TONES, row.type, row.typeLabel) } },
    { id: 'site', accessorKey: 'site', header: 'Site', meta: { cell: (row) => siteTag(row.site) } },
    { id: 'statut', accessorKey: 'statutLabel', header: 'Statut', meta: { cell: (row) => badge(row.statut, row.statutLabel) } },
    {
      id: 'detail',
      accessorKey: 'id',
      header: 'Détail',
      enableSorting: false,
      meta: {
        cell: (row) => {
          const a = link(`/leads/${encodeURIComponent(row.id)}`, 'Voir le détail');
          a.className = 'btn btn-outline btn-sm whitespace-nowrap';
          a.setAttribute('aria-label', `Voir le détail de la demande de ${row.client}`);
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
    return Object.fromEntries(['q', 'site', 'type', 'statut'].map((key) => [key, String(data.get(key) ?? '')]));
  };

  const table = createServerTable({
    root,
    url: '/leads',
    queryKey: 'leads',
    columns,
    caption: 'Liste des demandes reçues des sites',
    emptyMessage: 'Aucune demande pour ces critères.',
    initial: JSON.parse(initialScript.textContent ?? 'null') ?? undefined,
    filters: readFilters(),
    defaultSorting: { id: 'createdAt', desc: true },
    // Les nouvelles demandes apparaissent toutes seules, sans recharger la page
    refetchInterval: 30_000,
    onMeta: (meta) => {
      if (counter) {
        counter.textContent = `${meta.total} demande${meta.total > 1 ? 's' : ''}`;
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

    let timer;
    filtersForm.querySelector('input[name="q"]')?.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(() => table.setFilters(readFilters()), 300);
    });
  }
}
