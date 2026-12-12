import { createServerTable } from '../core/data-table.js';

/**
 * Tableau de la médiathèque : vignette (aperçu flou puis image nette), tri et filtres côté serveur.
 * Après chaque envoi, media-upload.js émet l'événement « medias:changed » et le tableau se recharge.
 */

const root = document.querySelector('[data-media-table]');
const initialScript = document.getElementById('media-initial');

if (root && initialScript) {
  const filtersForm = document.querySelector('[data-media-filters]');
  const counter = document.querySelector('[data-media-count]');

  /** « 2026-11-08 14:35:12 » → « 08/11/2026 à 14:35 » (sans dépendre du fuseau du navigateur). */
  const formatDate = (value) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(value ?? '');
    return match ? `${match[3]}/${match[2]}/${match[1]} à ${match[4]}:${match[5]}` : '—';
  };

  /** Vignette : l'aperçu flou (quelques centaines d'octets) s'affiche tout de suite, l'image nette le recouvre. */
  const thumbnail = (row) => {
    const wrap = document.createElement('span');
    wrap.className = 'relative block aspect-4/3 w-24 overflow-hidden rounded-md bg-thumb';

    const lqip = document.createElement('img');
    lqip.className = 'absolute inset-0 size-full scale-110 object-cover blur-md';
    lqip.src = row.lqip;
    lqip.alt = '';
    lqip.setAttribute('aria-hidden', 'true');

    const img = document.createElement('img');
    img.className = 'absolute inset-0 size-full object-cover';
    img.src = row.src;
    img.srcset = row.srcset;
    img.sizes = '96px';
    img.width = row.width;
    img.height = row.height;
    img.alt = row.alt;
    img.loading = 'lazy';
    img.decoding = 'async';

    wrap.append(lqip, img);
    return wrap;
  };

  const code = (text) => {
    const node = document.createElement('code');
    node.className = 'inline-block max-w-[14ch] truncate align-middle text-xs text-muted select-all';
    node.textContent = text;
    return node;
  };

  const columns = [
    { id: 'apercu', header: 'Aperçu', enableSorting: false, meta: { cell: thumbnail } },
    { id: 'alt', accessorKey: 'alt', header: 'Description', meta: { cell: (row) => row.alt || '—' } },
    { id: 'nom', accessorKey: 'nom', header: 'Fichier' },
    { id: 'dimensions', accessorKey: 'dimensions', header: 'Dimensions' },
    { id: 'site', accessorKey: 'site', header: 'Site' },
    { id: 'createdAt', accessorKey: 'createdAt', header: 'Ajoutée le', meta: { cell: (row) => formatDate(row.createdAt) } },
    { id: 'id', accessorKey: 'id', header: 'Identifiant', enableSorting: false, meta: { cell: (row) => code(row.id) } },
  ];

  const readFilters = () => {
    if (!(filtersForm instanceof HTMLFormElement)) {
      return {};
    }

    const data = new FormData(filtersForm);
    return { q: String(data.get('q') ?? ''), site: String(data.get('site') ?? '') };
  };

  const table = createServerTable({
    root,
    url: '/medias',
    queryKey: 'medias',
    columns,
    caption: 'Images de la médiathèque',
    emptyMessage: 'Aucune image pour ces critères.',
    initial: JSON.parse(initialScript.textContent ?? 'null') ?? undefined,
    filters: readFilters(),
    defaultSorting: { id: 'createdAt', desc: true },
    pageSizes: [12, 24, 48],
    // Les images changent rarement : pas de rafraîchissement périodique, seulement après un envoi.
    refetchInterval: false,
    onMeta: (meta) => {
      if (counter) {
        counter.textContent = `${meta.total} image${meta.total > 1 ? 's' : ''}`;
      }
    },
  });

  // Une image vient d'être envoyée : toutes les pages en cache sont périmées, la page affichée se recharge.
  document.addEventListener('medias:changed', () => table.invalidate());

  if (filtersForm instanceof HTMLFormElement) {
    filtersForm.addEventListener('submit', (event) => {
      event.preventDefault();
      table.setFilters(readFilters());
    });

    filtersForm.querySelector('select[name="site"]')?.addEventListener('change', () => table.setFilters(readFilters()));

    let timer;
    filtersForm.querySelector('input[name="q"]')?.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(() => table.setFilters(readFilters()), 300);
    });
  }
}
