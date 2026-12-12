/**
 * Initialise Swagger UI (chargé juste avant par swagger-ui-bundle.js, qui définit window.SwaggerUIBundle).
 */

const container = document.getElementById('swagger-ui');

/**
 * Swagger UI écrit son propre titre en <h1> : la page en a déjà un. On le déclare comme titre de niveau 2
 * (un seul h1 par page), à chaque rendu de Swagger.
 */
function demoteSwaggerTitles() {
  container?.querySelectorAll('h1').forEach((heading) => {
    heading.setAttribute('role', 'heading');
    heading.setAttribute('aria-level', '2');
  });
}

if (container && typeof window.SwaggerUIBundle === 'function') {
  new MutationObserver(demoteSwaggerTitles).observe(container, { childList: true, subtree: true });

  window.SwaggerUIBundle({
    url: '/api-docs/openapi.json',
    domNode: container,
    deepLinking: true,
    docExpansion: 'list',
    defaultModelsExpandDepth: 0,
    displayRequestDuration: true,
    tryItOutEnabled: false,
    // La clé saisie dans « Authorize » reste en mémoire de l'onglet uniquement (jamais dans localStorage).
    persistAuthorization: false,
    // Les endpoints du back-office reconnaissent une requête « JSON » à ce header (voir Request::expectsJson()).
    requestInterceptor: (request) => {
      request.headers['X-Requested-With'] = 'XMLHttpRequest';
      return request;
    },
  });
}
