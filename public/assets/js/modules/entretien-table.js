import { createServerTable } from '../core/data-table.js';

/**
 * Tableau des rendez-vous d'atelier (GET /entretien en JSON). Tri, filtres et pagination faits par le serveur
 * (liste blanche RendezVousRepository::ORDER_COLUMNS).
 */

const root = document.querySelector('[data-entretien-table]');
const initialScript = document.getElementById('entretien-initial');

if (root instanceof HTMLElement && initialScript) {
  const filtersForm = document.querySelector('[data-entretien-filters]');
  const counter = document.querySelector('[data-entretien-count]');

  /** « 2026-11-16 » + « 08:30 » → « 16/11/2026 à 08:30 » ; « (souhait) » tant que le créneau n'est pas confirmé. */
  const formatCreneau = (row) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(row.creneau ?? '');
    if (!match) {
      return '—';
    }
    const date = `${match[3]}/${match[2]}/${match[1]}`;
    return `${date}${row.heure ? ` à ${row.heure}` : ''}${row.confirme === '1' ? '' : ' (souhait)'}`;
  };

  const link = (href, text) => {
    const a = document.createElement('a');
    a.href = href;
    a.textContent = text;
    return a;
  };

  // Classes écrites en entier : la variante de couleur ne dépend jamais d'une concaténation.
  const BADGE_CLASSES = {
    DEMANDE: 'badge badge--demande',
    CONFIRME: 'badge badge--confirme',
    EN_ATELIER: 'badge badge--en_atelier',
    TERMINE: 'badge badge--termine',
    RESTITUE: 'badge badge--restitue',
    ANNULE: 'badge badge--annule',
    ABSENT: 'badge badge--absent',
  };

  const badge = (statut, label) => {
    const span = document.createElement('span');
    span.className = BADGE_CLASSES[statut] ?? 'badge';
    span.textContent = label;
    return span;
  };

  const columns = [
    { id: 'creneau', accessorKey: 'creneau', header: 'Créneau', meta: { cell: (row) => formatCreneau(row) } },
    { id: 'client', accessorKey: 'client', header: 'Client', meta: { cell: (row) => link(`/entretien/${encodeURIComponent(row.id)}`, row.client) } },
    { id: 'telephone', accessorKey: 'telephone', header: 'Téléphone', enableSorting: false, meta: { cell: (row) => link(`tel:${row.telephone}`, row.telephone) } },
    { id: 'vehicule', accessorKey: 'vehicule', header: 'Véhicule', enableSorting: false, meta: { cell: (row) => row.vehicule ?? '—' } },
    { id: 'immatriculation', accessorKey: 'immatriculation', header: 'Immatriculation', meta: { cell: (row) => row.immatriculation ?? '—' } },
    { id: 'type', accessorKey: 'typeLabel', header: 'Intervention' },
    { id: 'site', accessorKey: 'site', header: 'Site' },
    { id: 'statut', accessorKey: 'statutLabel', header: 'Statut', meta: { cell: (row) => badge(row.statut, row.statutLabel) } },
    { id: 'assigne', accessorKey: 'assigne', header: 'Assigné à', enableSorting: false, meta: { cell: (row) => row.assigne ?? '—' } },
  ];

  const readFilters = () => {
    if (!(filtersForm instanceof HTMLFormElement)) {
      return {};
    }

    const data = new FormData(filtersForm);
    return Object.fromEntries(['q', 'site', 'statut', 'type'].map((key) => [key, String(data.get(key) ?? '')]));
  };

  const table = createServerTable({
    root,
    url: '/entretien',
    queryKey: 'entretien',
    columns,
    caption: 'Rendez-vous d\'atelier',
    emptyMessage: 'Aucun rendez-vous pour ces critères.',
    initial: JSON.parse(initialScript.textContent ?? 'null') ?? undefined,
    filters: readFilters(),
    defaultSorting: { id: 'creneau', desc: true },
    // Les rendez-vous pris sur les sites apparaissent sans recharger la page
    refetchInterval: 60_000,
    onMeta: (meta) => {
      if (counter) {
        counter.textContent = `${meta.total} rendez-vous`;
      }
    },
  });

  if (filtersForm instanceof HTMLFormElement) {
    filtersForm.addEventListener('submit', (event) => {
      event.preventDefault();
      table.setFilters(readFilters());
    });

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
