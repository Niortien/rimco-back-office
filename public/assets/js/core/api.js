/**
 * Client HTTP du back-office. Lit le contrat de réponse commun :
 *   succès : { data, meta, timestamp }
 *   erreur : { statusCode, message, error: { code, details } }
 * Ajoute automatiquement le jeton CSRF de la page.
 */

export class ApiError extends Error {
  /**
   * @param {number} status
   * @param {string} message
   * @param {Record<string, unknown>} details
   */
  constructor(status, message, details = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.details = details;
  }
}

function csrfToken() {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

/**
 * Lecture JSON (utilisée par les requêtes TanStack Query).
 *
 * @param {string} url
 * @param {AbortSignal} [signal] fourni par TanStack Query : annule la requête devenue inutile
 * @returns {Promise<{data: any, meta: Record<string, any>}>}
 */
export async function getJson(url, signal) {
  let response;

  try {
    response = await fetch(url, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      signal,
    });
  } catch (error) {
    if (error.name === 'AbortError') {
      throw error;
    }
    throw new ApiError(0, 'Connexion impossible. Vérifie ta connexion internet.');
  }

  const payload = await response.json().catch(() => ({}));

  if (!response.ok) {
    throw new ApiError(response.status, payload.message ?? 'Erreur inconnue.', payload.error?.details ?? {});
  }

  return { data: payload.data, meta: payload.meta ?? {} };
}

/**
 * Envoi de fichier avec suivi de progression (fetch ne sait pas encore suivre l'envoi).
 *
 * @param {string} url
 * @param {FormData} body
 * @param {(percent: number) => void} onProgress
 * @returns {Promise<{data: any, meta: Record<string, unknown>}>}
 */
export function upload(url, body, onProgress) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', url);
    xhr.responseType = 'json';
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.setRequestHeader('X-CSRF-Token', csrfToken());

    xhr.upload.addEventListener('progress', (event) => {
      if (event.lengthComputable) {
        onProgress(Math.round((event.loaded / event.total) * 100));
      }
    });

    xhr.addEventListener('load', () => {
      const payload = xhr.response ?? {};

      if (xhr.status >= 200 && xhr.status < 300) {
        resolve({ data: payload.data, meta: payload.meta ?? {} });
        return;
      }

      reject(new ApiError(xhr.status, payload.message ?? 'Erreur inconnue.', payload.error?.details ?? {}));
    });

    xhr.addEventListener('error', () => {
      reject(new ApiError(0, 'Connexion impossible. Vérifie ta connexion internet.'));
    });

    xhr.send(body);
  });
}
