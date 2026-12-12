import {
  QueryObserver,
  constructTable,
  functionalUpdate,
  keepPreviousData,
  rowPaginationFeature,
  rowSortingFeature,
  storeReactivityBindings,
  tableFeatures,
} from '../vendor/tanstack.js';
import { getJson } from './api.js';
import { queryClient } from './query-client.js';
import { createLoader } from './loader.js';
import { toast } from './toast.js';

/**
 * Tableau de données réutilisable par tous les modules du back-office :
 *   - TanStack Table v9 (cœur) : modèle du tableau, tri et pagination ;
 *   - TanStack Query (cœur) : chargement, cache, rafraîchissement automatique,
 *     anciennes lignes conservées pendant le chargement de la page suivante (pas de clignotement).
 *
 * Le tri, les filtres et la pagination sont faits PAR LE SERVEUR (manualSorting / manualPagination) :
 * le navigateur ne reçoit jamais plus d'une page de lignes.
 *
 * Le serveur affiche d'abord un tableau HTML classique (fonctionne sans JavaScript) ;
 * ce composant le remplace ensuite, en réutilisant les données déjà embarquées dans la page.
 */

const features = tableFeatures({
  coreReactivityFeature: storeReactivityBindings(),
  rowSortingFeature,
  rowPaginationFeature,
});

const ARIA_SORT = { asc: 'ascending', desc: 'descending' };

/**
 * @typedef {object} ColumnDef
 * @property {string} id                identifiant (aussi utilisé comme clé de tri envoyée au serveur)
 * @property {string} header            libellé de l'en-tête
 * @property {string} [accessorKey]     propriété de la ligne à afficher
 * @property {boolean} [enableSorting]  false pour une colonne non triable
 * @property {{cell?: (row: any) => Node|string}} [meta] rendu personnalisé d'une cellule
 */

/**
 * @param {object} options
 * @param {HTMLElement} options.root                 conteneur remplacé par le tableau
 * @param {string} options.url                       route JSON (ex. '/leads')
 * @param {string} options.queryKey                  préfixe du cache (ex. 'leads')
 * @param {ColumnDef[]} options.columns
 * @param {string} options.caption                   titre accessible du tableau
 * @param {string} options.emptyMessage
 * @param {{data: any[], meta: Record<string, any>}} [options.initial] première page déjà fournie par le serveur
 * @param {Record<string, string>} [options.filters]
 * @param {{id: string, desc: boolean}} [options.defaultSorting]
 * @param {number[]} [options.pageSizes]
 * @param {number|false} [options.refetchInterval]  rafraîchissement automatique (ms)
 * @param {(meta: Record<string, any>) => void} [options.onMeta]
 */
export function createServerTable(options) {
  const {
    root,
    url,
    queryKey,
    columns,
    caption,
    emptyMessage,
    initial,
    defaultSorting = { id: 'createdAt', desc: true },
    pageSizes = [10, 25, 50],
    refetchInterval = 30_000,
    onMeta = () => {},
  } = options;

  // L'état de départ vient de l'URL : un lien partagé ou un rechargement retrouve le même tableau.
  const search = new URLSearchParams(window.location.search);
  let filters = { ...(options.filters ?? {}) };
  let sorting = search.get('tri')
    ? [{ id: search.get('tri'), desc: search.get('ordre') !== 'asc' }]
    : [defaultSorting];
  let pagination = {
    pageIndex: Math.max(0, Number(search.get('page') ?? 1) - 1),
    pageSize: pageSizes.includes(Number(search.get('limit'))) ? Number(search.get('limit')) : (initial?.meta?.limit ?? 25),
  };

  const params = () => {
    const current = {
      ...Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== '' && value != null)),
      page: String(pagination.pageIndex + 1),
      limit: String(pagination.pageSize),
    };

    if (sorting[0]) {
      current.tri = sorting[0].id;
      current.ordre = sorting[0].desc ? 'desc' : 'asc';
    }

    return current;
  };

  const queryOptions = () => {
    const current = params();

    return {
      queryKey: [queryKey, current],
      queryFn: ({ signal }) => getJson(`${url}?${new URLSearchParams(current)}`, signal),
      placeholderData: keepPreviousData,
      refetchInterval,
    };
  };

  // Données déjà rendues par le serveur : aucune requête au chargement de la page.
  if (initial) {
    queryClient.setQueryData([queryKey, params()], initial);
  }

  const table = constructTable({
    features,
    columns,
    data: [],
    rowCount: 0,
    manualSorting: true,
    manualPagination: true,
    enableSortingRemoval: false,
    state: { sorting, pagination },
    onSortingChange: (updater) => {
      sorting = functionalUpdate(updater, sorting);
      pagination = { ...pagination, pageIndex: 0 };
      refresh();
    },
    onPaginationChange: (updater) => {
      pagination = functionalUpdate(updater, pagination);
      refresh();
    },
  });

  // Repère de positionnement du chargeur flottant
  root.classList.add('relative');

  const observer = new QueryObserver(queryClient, queryOptions());

  function refresh() {
    table.setOptions((previous) => ({ ...previous, state: { ...previous.state, sorting, pagination } }));
    observer.setOptions(queryOptions());
    syncUrl();
  }

  function syncUrl() {
    const url = new URL(window.location.href);
    url.search = new URLSearchParams(params()).toString();
    window.history.replaceState(null, '', url);
  }

  const unsubscribe = observer.subscribe((result) => render(result));
  let lastErrorAt = 0;
  render(observer.getCurrentResult());

  function render(result) {
    const page = result.data;

    // Un toast par nouvelle erreur (pas de répétition à chaque rafraîchissement automatique raté).
    if (result.isError && result.errorUpdatedAt !== lastErrorAt) {
      lastErrorAt = result.errorUpdatedAt;
      toast.error(page ? `Mise à jour impossible : ${result.error.message}` : result.error.message);
    }

    if (page) {
      table.setOptions((previous) => ({ ...previous, data: page.data, rowCount: page.meta.total ?? page.data.length }));
      onMeta(page.meta);
    }

    root.setAttribute('aria-busy', result.isFetching ? 'true' : 'false');

    const children = [];

    if (result.isError) {
      children.push(element('p', { className: 'alert alert--error', role: 'alert' }, result.error.message));
    }

    if (page && page.data.length === 0) {
      children.push(element('p', { className: 'rounded-card border border-dashed border-slate bg-surface/60 p-8 text-center text-muted' }, emptyMessage));
    } else if (page) {
      children.push(renderTable(), renderPagination(page.meta));
    } else if (!result.isError) {
      // Tout premier affichage sans données : chargeur centré avec le logo.
      children.push(element('div', { className: 'grid place-items-center rounded-card bg-surface/80 py-16 shadow-card' }, createLoader({ size: 'lg', label: 'Chargement des données…' })));
    }

    // Rechargement (tri, filtre, page) : le tableau est atténué (aria-busy) et le chargeur flotte au-dessus.
    // Il n'apparaît qu'après 200 ms (animation « loader-in ») : une réponse rapide ne fait pas clignoter l'écran.
    if (page && result.isFetching) {
      const overlay = element('div', { className: 'pointer-events-none absolute inset-x-0 top-20 z-10 flex justify-center motion-safe:animate-loader-in motion-safe:opacity-0' });
      overlay.append(createLoader({ size: 'md', label: 'Mise à jour du tableau…' }));
      children.push(overlay);
    }

    root.replaceChildren(...children);
  }

  function renderTable() {
    const head = element('thead');

    for (const group of table.getHeaderGroups()) {
      const tr = element('tr');

      for (const header of group.headers) {
        const column = header.column;
        const label = column.columnDef.header;
        const th = element('th', { scope: 'col', className: 'th group' });

        if (column.getCanSort()) {
          const direction = column.getIsSorted();
          th.setAttribute('aria-sort', ARIA_SORT[direction] ?? 'none');

          const button = element('button', { type: 'button', className: 'inline-flex min-h-11 items-center md:min-h-6 gap-1 rounded-sm group-aria-[sort=ascending]:text-ink group-aria-[sort=descending]:text-ink' }, label);
          button.append(element('span', { className: 'text-[0.7rem] opacity-45 group-aria-[sort=ascending]:opacity-100 group-aria-[sort=descending]:opacity-100', ariaHidden: 'true' }, { asc: '▲', desc: '▼' }[direction] ?? '↕'));
          button.addEventListener('click', column.getToggleSortingHandler());
          th.append(button);
        } else {
          th.textContent = label;
        }

        tr.append(th);
      }

      head.append(tr);
    }

    const body = element('tbody');

    for (const row of table.getRowModel().rows) {
      const tr = element('tr', { className: 'hover:bg-row-hover' });

      for (const cell of row.getAllCells()) {
        const render = cell.column.columnDef.meta?.cell;
        const content = render ? render(row.original) : String(cell.getValue() ?? '');
        tr.append(element('td', { className: 'td' }, content));
      }

      body.append(tr);
    }

    const tableElement = element('table', { className: 'w-full border-collapse text-[0.9375rem]' });
    tableElement.append(element('caption', { className: 'sr-only' }, caption), head, body);

    const wrap = element('div', { className: 'overflow-x-auto rounded-card bg-surface/80 shadow-card group-aria-busy:opacity-60 group-aria-busy:transition-opacity' });
    wrap.append(tableElement);

    return wrap;
  }

  function renderPagination(meta) {
    const nav = element('nav', { className: 'mt-6 flex flex-wrap items-center justify-center gap-4', ariaLabel: 'Pagination' });

    const previous = element('button', { type: 'button', className: 'btn btn-outline' }, '← Précédent');
    previous.disabled = !table.getCanPreviousPage();
    previous.addEventListener('click', () => table.previousPage());

    const next = element('button', { type: 'button', className: 'btn btn-outline' }, 'Suivant →');
    next.disabled = !table.getCanNextPage();
    next.addEventListener('click', () => table.nextPage());

    const size = element('select', { className: 'min-h-11 rounded-full border border-field-border bg-surface px-3 md:min-h-9', ariaLabel: 'Lignes par page' });
    for (const value of pageSizes) {
      const option = element('option', { value: String(value) }, `${value} par page`);
      option.selected = value === pagination.pageSize;
      size.append(option);
    }
    size.addEventListener('change', () => table.setPageSize(Number(size.value)));

    const status = element('span', { role: 'status' }, `Page ${pagination.pageIndex + 1} sur ${Math.max(1, meta.totalPages ?? 1)}`);

    nav.append(previous, status, next, size);

    return nav;
  }

  return {
    /** Nouveaux filtres (formulaire) : retour à la première page. */
    setFilters(next) {
      filters = { ...next };
      pagination = { ...pagination, pageIndex: 0 };
      refresh();
    },
    /** Données modifiées ailleurs (envoi, suppression…) : périme tout le cache de ce tableau et recharge. */
    invalidate() {
      return queryClient.invalidateQueries({ queryKey: [queryKey] });
    },
    destroy() {
      unsubscribe();
    },
  };
}

/**
 * Création d'élément sans innerHTML : le texte est toujours inséré comme texte (aucune injection possible).
 *
 * @param {string} tag
 * @param {Record<string, string>} [attributes]
 * @param {Node|string} [content]
 */
function element(tag, attributes = {}, content) {
  const node = document.createElement(tag);

  for (const [name, value] of Object.entries(attributes)) {
    if (name === 'className') {
      node.className = value;
    } else if (name === 'ariaHidden') {
      node.setAttribute('aria-hidden', value);
    } else if (name === 'ariaLabel') {
      node.setAttribute('aria-label', value);
    } else {
      node.setAttribute(name, value);
    }
  }

  if (content !== undefined) {
    node.append(content);
  }

  return node;
}
