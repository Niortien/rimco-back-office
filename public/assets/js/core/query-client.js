import { QueryClient } from '../vendor/tanstack.js';
import { ApiError } from './api.js';

/**
 * Client TanStack Query partagé par tous les écrans du back-office.
 *
 * - staleTime 30 s : une liste déjà chargée s'affiche instantanément (retour arrière, changement de page déjà vue).
 * - retry : on réessaie une fois les erreurs réseau, jamais les erreurs « normales » (401, 403, 404, 422).
 * - refetchOnWindowFocus : en revenant sur l'onglet, les données se mettent à jour toutes seules.
 */
export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 30_000,
      gcTime: 5 * 60_000,
      refetchOnWindowFocus: true,
      retry: (failureCount, error) => {
        const status = error instanceof ApiError ? error.status : 0;
        return failureCount < 1 && (status === 0 || status >= 500);
      },
    },
  },
});

queryClient.mount();
