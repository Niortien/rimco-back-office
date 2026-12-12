/**
 * Couleurs des valeurs dans les tableaux : une couleur unique par type, catégorie ou site.
 * Les tons (fond clair + encre foncée) sont définis dans resources/css/app.css (« Tons de catégorie »).
 * Classes écrites en entier (jamais concaténées) : Tailwind et la CSP n'ont rien à deviner.
 */

/** Tons dans l'ordre d'attribution aux sites (le premier site de la liste reçoit le premier ton…). */
const SITE_TONES = [
  'site-tag tone-teal',
  'site-tag tone-prune',
  'site-tag tone-ocre',
  'site-tag tone-indigo',
  'site-tag tone-terracotta',
  'site-tag tone-sauge',
  'site-tag tone-ciel',
  'site-tag tone-cacao',
];

/** Catégories de véhicule (CategorieVehicule). */
export const CATEGORIE_TONES = {
  CITADINE: 'badge badge-tone tone-ciel',
  BERLINE: 'badge badge-tone tone-indigo',
  SUV: 'badge badge-tone tone-sauge',
  MONOSPACE: 'badge badge-tone tone-prune',
  PICKUP: 'badge badge-tone tone-ocre',
  UTILITAIRE: 'badge badge-tone tone-terracotta',
};

/** Types de demande (TypeLead). */
export const TYPE_LEAD_TONES = {
  DEVIS: 'badge badge-tone tone-ocre',
  ESSAI: 'badge badge-tone tone-teal',
  SAV: 'badge badge-tone tone-terracotta',
  LOCATION: 'badge badge-tone tone-indigo',
  CONTACT: 'badge badge-tone tone-prune',
};

/** Types d'article (TypeArticle). */
export const TYPE_ARTICLE_TONES = {
  ACTUALITE: 'badge badge-tone tone-ciel',
  PROMOTION: 'badge badge-tone tone-terracotta',
  EVENEMENT: 'badge badge-tone tone-prune',
  CONSEIL: 'badge badge-tone tone-sauge',
};

/** Pastille colorée ; une valeur inconnue garde la pastille neutre. */
export const toneBadge = (tones, value, label) => {
  const span = document.createElement('span');
  span.className = tones[value] ?? 'badge';
  span.textContent = label;
  return span;
};

/**
 * Étiquettes de site : chaque site reçoit un ton selon sa place dans la liste déroulante du filtre
 * (sites triés par nom, côté serveur) : deux sites visibles n'ont jamais la même couleur (jusqu'à 8 sites).
 *
 * @param {HTMLSelectElement|null} select liste « Site » du formulaire de filtres
 */
export const createSiteTag = (select) => {
  const tones = new Map();
  const names = select ? [...select.options].filter((option) => option.value !== '').map((option) => option.text.trim()) : [];
  names.forEach((name, index) => tones.set(name, SITE_TONES[index % SITE_TONES.length]));

  return (name) => {
    const span = document.createElement('span');
    span.className = tones.get(name) ?? 'site-tag';
    span.textContent = name;
    return span;
  };
};
