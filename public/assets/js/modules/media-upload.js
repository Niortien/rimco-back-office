import { ApiError, upload } from '../core/api.js';
import { showButtonLoading } from '../core/loader.js';
import { toast } from '../core/toast.js';

/**
 * Envoi d'images rapide, même en 4G :
 *   1. l'image est réduite dans le navigateur (2560 px max, WebP) avant l'envoi :
 *      une photo de téléphone de 6 Mo passe souvent sous 1 Mo ;
 *   2. une barre de progression montre l'avancement ;
 *   3. le tableau de la médiathèque se recharge tout seul (événement « medias:changed »).
 * Le serveur revérifie et réencode tout : cette étape n'est qu'un gain de temps.
 */

const MAX_SIDE = 2560;
const SHRINKABLE = ['image/jpeg', 'image/png', 'image/webp'];

/**
 * @param {File} file
 * @returns {Promise<File>}
 */
async function shrink(file) {
  if (!SHRINKABLE.includes(file.type) || typeof createImageBitmap !== 'function') {
    return file;
  }

  try {
    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));

    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d')?.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/webp', 0.9));

    // Garder l'original s'il est déjà plus léger (ou si le navigateur ne sait pas produire du WebP)
    if (!blob || blob.type !== 'image/webp' || blob.size >= file.size) {
      return file;
    }

    return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.webp', { type: 'image/webp' });
  } catch {
    return file;
  }
}

const form = document.querySelector('[data-media-upload]');

if (form instanceof HTMLFormElement) {
  const input = form.querySelector('input[type="file"]');
  const progress = form.querySelector('[data-progress]');
  const status = form.querySelector('[data-status]');
  const submit = form.querySelector('button[type="submit"]');

  form.addEventListener('submit', async (event) => {
    event.preventDefault();

    const original = input?.files?.[0];

    if (!original) {
      toast.error('Choisis une image à envoyer.');
      input?.focus();
      return;
    }

    // Petite balle dans le bouton + bouton désactivé (en plus de la barre de progression)
    const stopLoading = showButtonLoading(submit, "Envoi de l'image en cours…");
    progress.hidden = false;
    progress.value = 0;
    status.textContent = 'Préparation de l\'image…';

    try {
      const file = await shrink(original);
      const body = new FormData(form);
      body.set('fichier', file, file.name);

      status.textContent = 'Envoi en cours…';
      await upload(form.action, body, (percent) => {
        progress.value = percent;
      });

      // Le tableau (media-table.js) se recharge : l'image apparaît à sa place selon le tri et les filtres.
      document.dispatchEvent(new CustomEvent('medias:changed'));
      form.reset();
      toast.success(`Image « ${original.name} » ajoutée.`);
    } catch (error) {
      const fields = error instanceof ApiError ? error.details?.fields : undefined;
      toast.error(fields ? Object.values(fields).join(' ') : error.message);
    } finally {
      status.textContent = '';
      stopLoading();
      progress.hidden = true;
    }
  });
}
