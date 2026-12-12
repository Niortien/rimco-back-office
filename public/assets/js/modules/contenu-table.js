import { createServerTable } from '../core/data-table.js';
import { TYPE_ARTICLE_TONES, createSiteTag, toneBadge } from '../core/tones.js';

/**
 * Tableaux du contenu : articles (GET /contenu) et pages (GET /contenu/pages), selon [data-contenu-table].
 * Tri, filtres et pagination faits par le serveur (listes blanches ArticleRepository / PageRepository::ORDER_COLUMNS).
 */

const root = document.querySelector('[data-contenu-table]');
const initialScript = document.getElementById('contenu-initial');

if (root instanceof HTMLElement && initialScript) {
  const kind = root.dataset.contenuTable === 'pages' ? 'pages' : 'articles';
  const filtersForm = document.querySelector('[data-contenu-filters]');
  const counter = document.querySelector('[data-contenu-count]');
  const siteTag = createSiteTag(filtersForm?.querySelector('select[name="site"]') ?? null);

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
    PLANIFIE: 'badge badge--planifie',
    EN_LIGNE: 'badge badge--en_ligne',
    PUBLIE: 'badge badge--publie',
    EXPIRE: 'badge badge--expire',
    ARCHIVE: 'badge badge--archive',
  };

  const badge = (value, label) => {
    const span = document.createElement('span');
    span.className = BADGE_CLASSES[value] ?? 'badge';
    span.textContent = label;
    return span;
  };

  const code = (text) => {
    const element = document.createElement('code');
    element.textContent = text;
    return element;
  };

  const config = {
    articles: {
      url: '/contenu',
      unit: ['article', 'articles'],
      caption: 'Articles',
      emptyMessage: 'Aucun article pour ces critères.',
      filterKeys: ['q', 'site', 'type', 'statut'],
      defaultSorting: { id: 'updatedAt', desc: true },
      columns: [
        { id: 'titre', accessorKey: 'titre', header: 'Titre', meta: { cell: (row) => link(`/contenu/articles/${encodeURIComponent(row.id)}`, row.titre) } },
        { id: 'site', accessorKey: 'site', header: 'Site', meta: { cell: (row) => siteTag(row.site) } },
        { id: 'type', accessorKey: 'typeLabel', header: 'Type', meta: { cell: (row) => toneBadge(TYPE_ARTICLE_TONES, row.type, row.typeLabel) } },
        // Tri par statut enregistré ; la pastille montre l'état réel (planifié, en ligne, expiré)
        { id: 'statut', accessorKey: 'etatLabel', header: 'État', meta: { cell: (row) => badge(row.etat, row.etatLabel) } },
        { id: 'publieLe', accessorKey: 'publieLe', header: 'Publication', meta: { cell: (row) => formatDate(row.publieLe) } },
        { id: 'updatedAt', accessorKey: 'updatedAt', header: 'Modifié le', meta: { cell: (row) => formatDate(row.updatedAt) } },
      ],
    },
    pages: {
      url: '/contenu/pages',
      unit: ['page', 'pages'],
      caption: 'Pages',
      emptyMessage: 'Aucune page pour ces critères.',
      filterKeys: ['q', 'site', 'statut'],
      defaultSorting: { id: 'site', desc: false },
      columns: [
        { id: 'titre', accessorKey: 'titre', header: 'Titre', meta: { cell: (row) => link(`/contenu/pages/${encodeURIComponent(row.id)}`, row.titre) } },
        { id: 'site', accessorKey: 'site', header: 'Site', meta: { cell: (row) => siteTag(row.site) } },
        { id: 'slug', accessorKey: 'slug', header: 'Adresse', meta: { cell: (row) => code(`/${row.slug}`) } },
        { id: 'statut', accessorKey: 'statutLabel', header: 'Statut', meta: { cell: (row) => badge(row.statut, row.statutLabel) } },
        { id: 'ordre', accessorKey: 'ordre', header: 'Ordre' },
        { id: 'updatedAt', accessorKey: 'updatedAt', header: 'Modifiée le', meta: { cell: (row) => formatDate(row.updatedAt) } },
      ],
    },
  }[kind];

  const readFilters = () => {
    if (!(filtersForm instanceof HTMLFormElement)) {
      return {};
    }

    const data = new FormData(filtersForm);
    return Object.fromEntries(config.filterKeys.map((key) => [key, String(data.get(key) ?? '')]));
  };

  const table = createServerTable({
    root,
    url: config.url,
    queryKey: `contenu-${kind}`,
    columns: config.columns,
    caption: config.caption,
    emptyMessage: config.emptyMessage,
    initial: JSON.parse(initialScript.textContent ?? 'null') ?? undefined,
    filters: readFilters(),
    defaultSorting: config.defaultSorting,
    // Le contenu change peu et l'état « planifié → en ligne » se met à jour au rechargement : pas de rafraîchissement automatique
    refetchInterval: false,
    onMeta: (meta) => {
      if (counter) {
        counter.textContent = `${meta.total} ${meta.total > 1 ? config.unit[1] : config.unit[0]}`;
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
