/**
 * Point d'entrée de l'empaquetage des librairies TanStack (npm run build:vendor).
 * Seules les fonctions exportées ici sont incluses dans public/assets/js/vendor/tanstack.js.
 * Le fichier généré est versionné : le serveur de production n'a pas besoin de Node.
 */

// TanStack Query (cœur, sans framework) : cache, rafraîchissement, données conservées pendant le chargement
export { QueryClient, QueryObserver, keepPreviousData } from '@tanstack/query-core';

// TanStack Table v9 (cœur, sans framework) : modèle de tableau, tri et pagination côté serveur
export {
  constructTable,
  tableFeatures,
  rowSortingFeature,
  rowPaginationFeature,
  functionalUpdate,
} from '@tanstack/table-core';
export { storeReactivityBindings } from '@tanstack/table-core/store-reactivity-bindings';
