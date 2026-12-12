/**
 * Copie la police Outfit (variable, sous-ensemble latin) dans public/assets/fonts (npm run build:fonts).
 * Aucun CDN : la politique de sécurité (CSP) n'autorise que les fichiers du back-office (font-src 'self').
 * Les fichiers copiés sont versionnés : le serveur de production n'a pas besoin de Node.
 * La licence (SIL Open Font License 1.1) est copiée avec la police.
 */
import { copyFileSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const source = join(root, 'node_modules', '@fontsource-variable', 'outfit');
const target = join(root, 'public', 'assets', 'fonts');

mkdirSync(target, { recursive: true });

copyFileSync(join(source, 'files', 'outfit-latin-wght-normal.woff2'), join(target, 'outfit-latin-wght-normal.woff2'));
console.log('copié : outfit-latin-wght-normal.woff2');

copyFileSync(join(source, 'LICENSE'), join(target, 'OUTFIT-LICENSE.txt'));
console.log('copié : OUTFIT-LICENSE.txt');
