/**
 * Copie les fichiers de Swagger UI dans public/assets/vendor/swagger-ui (npm run build:swagger).
 * Aucun CDN : la politique de sécurité (CSP) n'autorise que les fichiers du back-office lui-même.
 * Les fichiers copiés sont versionnés : le serveur de production n'a pas besoin de Node.
 */
import { copyFileSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const source = join(root, 'node_modules', 'swagger-ui-dist');
const target = join(root, 'public', 'assets', 'vendor', 'swagger-ui');

mkdirSync(target, { recursive: true });

for (const file of ['swagger-ui-bundle.js', 'swagger-ui.css', 'LICENSE']) {
  copyFileSync(join(source, file), join(target, file));
  console.log(`copié : ${file}`);
}
