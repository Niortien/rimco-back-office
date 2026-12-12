<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ValidationException;
use App\Core\Session\Session;
use App\Core\View\View;
use App\Modules\Audit\AuditAction;
use App\Modules\Audit\AuditLog;
use App\Modules\Media\Media;
use App\Modules\Sites\Site;
use App\Modules\Sites\SiteRepository;
use App\Modules\Users\User;
use App\Shared\Enums\Boite;
use App\Shared\Enums\Carburant;
use App\Shared\Enums\CategorieVehicule;
use App\Shared\Enums\StatutPublication;

/**
 * Écrans du catalogue : marques (cartes), tableau des modèles, fiche modèle (infos, statut, images, versions).
 *
 * Formulaires : en cas d'erreur de validation, les valeurs saisies et les messages sont gardés en session
 * (« état du formulaire ») et réaffichés après la redirection (pattern PRG : un rechargement ne renvoie rien).
 */
final class CatalogueController
{
    private const string FORM_STATE = 'catalogue_form';

    public function __construct(
        private readonly CatalogueService $catalogue,
        private readonly SiteRepository $sites,
        private readonly Session $session,
        private readonly View $view,
        private readonly AuditLog $audit,
    ) {}

    // ---- Liste -----------------------------------------------------------------------------------------------------

    /**
     * GET /catalogue : cartes des marques + tableau des modèles (HTML), ou JSON { data, meta } pour le tableau TanStack.
     */
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $query = [];

        foreach (['marque', 'statut', 'categorie', 'q', 'page', 'limit', 'tri', 'ordre'] as $key) {
            $query[$key] = $request->query($key);
        }

        if ($request->expectsJson()) {
            $result = $this->catalogue->listModeles($user, $query);

            // Même URL pour le HTML et le JSON : « Vary » évite que le navigateur ou un proxy les confonde en cache.
            return Response::json(
                array_map(static fn(Modele $modele): array => $modele->toListArray(), $result['items']),
                $result['pagination']->meta(),
            )->withHeader('Vary', 'Accept, X-Requested-With');
        }

        try {
            $result = $this->catalogue->listModeles($user, $query);
        } catch (ValidationException) {
            return Response::redirect('/catalogue');
        }

        $marques = $this->catalogue->marquesForUser($user);
        $rows = array_map(static fn(Modele $modele): array => $modele->toListArray(), $result['items']);

        return Response::html($this->view->render('Catalogue::index', [
            'title' => 'Catalogue',
            'marques' => $marques,
            'logos' => array_map(
                $this->catalogue->presentImage(...),
                $this->catalogue->imagesById(array_map(static fn(Marque $marque): ?string => $marque->logoMediaId, $marques)),
            ),
            'siteNoms' => $this->siteNoms(),
            'modeles' => $result['items'],
            'pagination' => $result['pagination'],
            'initialPage' => ['data' => $rows, 'meta' => $result['pagination']->meta()],
            'query' => array_filter($query, static fn(mixed $v): bool => is_string($v) && $v !== ''),
            'statuts' => StatutPublication::cases(),
            'categories' => CategorieVehicule::cases(),
            'canManageMarques' => CatalogueAccess::canManageMarques($user),
            'canEdit' => $user->role->canEditCatalogue() && $marques !== [],
        ]));
    }

    // ---- Marques (administrateur) ----------------------------------------------------------------------------------

    public function newMarque(Request $request): Response
    {
        $user = $this->user($request);
        $this->catalogue->assertCanManageMarques($user);

        return $this->marqueForm($user, null);
    }

    public function storeMarque(Request $request): Response
    {
        $user = $this->user($request);

        try {
            $id = $this->catalogue->createMarque($user, $request->all());
        } catch (ValidationException $exception) {
            return $this->backWithErrors('/catalogue/marques/nouvelle', 'marque', $request, $exception);
        }

        $this->audit->record($user->id, AuditAction::ConfigurationModifiee, 'marque', $id, contexte: ['operation' => 'creation']);

        $this->session->flash('success', 'Marque créée.');

        return Response::redirect('/catalogue?marque=' . $id);
    }

    public function editMarque(Request $request): Response
    {
        $user = $this->user($request);
        $this->catalogue->assertCanManageMarques($user);

        return $this->marqueForm($user, $this->catalogue->findMarqueForUser($user, $request->uuidParam('id')));
    }

    public function updateMarque(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $this->catalogue->updateMarque($this->user($request), $id, $request->all());
        } catch (ValidationException $exception) {
            return $this->backWithErrors('/catalogue/marques/' . $id, 'marque', $request, $exception);
        }

        $this->audit->record($this->user($request)->id, AuditAction::ConfigurationModifiee, 'marque', $id, contexte: ['operation' => 'modification']);

        $this->session->flash('success', 'Marque enregistrée.');

        return Response::redirect('/catalogue');
    }

    public function deleteMarque(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $marque = $this->catalogue->deleteMarque($this->user($request), $id);
        } catch (HttpException $exception) {
            return $this->backWithMessage('/catalogue/marques/' . $id, $exception);
        }

        $this->audit->record($this->user($request)->id, AuditAction::Suppression, 'marque', $id, contexte: ['nom' => $marque->nom]);

        $this->session->flash('success', sprintf('Marque « %s » supprimée.', $marque->nom));

        return Response::redirect('/catalogue');
    }

    // ---- Modèles ---------------------------------------------------------------------------------------------------

    public function newModele(Request $request): Response
    {
        $user = $this->user($request);
        $this->catalogue->assertCanEditSomething($user);

        $marques = array_values(array_filter(
            $this->catalogue->marquesForUser($user),
            static fn(Marque $marque): bool => CatalogueAccess::canEditModeles($user, $marque),
        ));
        $state = $this->formState('modele');
        $marqueId = $state['old']['marque'] ?? $request->query('marque');

        return Response::html($this->view->render('Catalogue::modele-new', [
            'title' => 'Nouveau modèle',
            'marques' => $marques,
            'categories' => CategorieVehicule::cases(),
            'old' => $state['old'],
            'errors' => $state['errors'],
            'marqueId' => is_string($marqueId) ? $marqueId : '',
        ]));
    }

    public function storeModele(Request $request): Response
    {
        try {
            $id = $this->catalogue->createModele($this->user($request), $request->all());
        } catch (ValidationException $exception) {
            return $this->backWithErrors('/catalogue/modeles/nouveau', 'modele', $request, $exception);
        }

        $this->session->flash('success', 'Modèle créé en brouillon : ajoute ses versions et ses images, puis publie-le.');

        return Response::redirect('/catalogue/modeles/' . $id);
    }

    /**
     * Fiche modèle : informations, statut, image principale, galerie, versions.
     */
    public function showModele(Request $request): Response
    {
        $user = $this->user($request);
        ['modele' => $modele, 'marque' => $marque] = $this->catalogue->findModeleForUser($user, $request->uuidParam('id'));
        $canEdit = CatalogueAccess::canEditModeles($user, $marque);
        $gallery = $this->catalogue->gallery($modele);
        $selectable = $canEdit ? $this->catalogue->selectableImages($user, $marque) : [];
        $galleryIds = array_map(static fn(Media $media): string => $media->id, $gallery);
        $image = $this->catalogue->imagesById([$modele->imageMediaId])[$modele->imageMediaId ?? ''] ?? null;
        $state = $this->formState(null);

        return Response::html($this->view->render('Catalogue::modele', [
            'title' => $modele->marqueNom . ' ' . $modele->nom,
            'modele' => $modele,
            'marque' => $marque,
            'canEdit' => $canEdit,
            'image' => $image === null ? null : $this->catalogue->presentImage($image),
            'gallery' => array_map($this->catalogue->presentImage(...), $gallery),
            'selectable' => array_map($this->catalogue->presentImage(...), $selectable),
            'addable' => array_map($this->catalogue->presentImage(...), array_values(array_filter(
                $selectable,
                static fn(Media $media): bool => !in_array($media->id, $galleryIds, true),
            ))),
            'versions' => $this->catalogue->versionsOf($modele),
            'categories' => CategorieVehicule::cases(),
            'carburants' => Carburant::cases(),
            'boites' => Boite::cases(),
            'formName' => $state['form'],
            'old' => $state['old'],
            'errors' => $state['errors'],
        ]));
    }

    public function updateModele(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $this->catalogue->updateModele($this->user($request), $id, $request->all());
        } catch (ValidationException $exception) {
            return $this->backWithErrors('/catalogue/modeles/' . $id . '#infos', 'modele', $request, $exception);
        }

        $this->session->flash('success', 'Modèle enregistré.');

        return Response::redirect('/catalogue/modeles/' . $id);
    }

    public function changeStatut(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $statut = $this->catalogue->changeStatut($this->user($request), $id, $request->all());
            $this->audit->record($this->user($request)->id, AuditAction::PublicationModifiee, 'modele', $id, contexte: ['statut' => $statut->value]);
            $this->session->flash('success', match ($statut) {
                StatutPublication::Publie => 'Modèle publié : il est visible sur les sites de la marque.',
                StatutPublication::Brouillon => 'Modèle repassé en brouillon : il n\'est plus visible sur les sites.',
                StatutPublication::Archive => 'Modèle archivé : il n\'est plus visible sur les sites.',
            });
        } catch (HttpException $exception) {
            return $this->backWithMessage('/catalogue/modeles/' . $id, $exception);
        }

        return Response::redirect('/catalogue/modeles/' . $id);
    }

    public function deleteModele(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $modele = $this->catalogue->deleteModele($this->user($request), $id);
        } catch (HttpException $exception) {
            return $this->backWithMessage('/catalogue/modeles/' . $id, $exception);
        }

        $this->audit->record($this->user($request)->id, AuditAction::Suppression, 'modele', $id, contexte: ['nom' => $modele->nom]);

        $this->session->flash('success', sprintf('Brouillon « %s » supprimé.', $modele->nom));

        return Response::redirect('/catalogue?marque=' . $modele->marqueId);
    }

    // ---- Galerie ---------------------------------------------------------------------------------------------------

    public function addToGallery(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $count = $this->catalogue->addToGallery($this->user($request), $id, $request->all());
            $this->session->flash('success', sprintf('%d image%s ajoutée%s à la galerie.', $count, $count > 1 ? 's' : '', $count > 1 ? 's' : ''));
        } catch (HttpException $exception) {
            return $this->backWithMessage('/catalogue/modeles/' . $id . '#galerie', $exception);
        }

        return Response::redirect('/catalogue/modeles/' . $id . '#galerie');
    }

    public function removeFromGallery(Request $request): Response
    {
        $id = $request->uuidParam('id');
        $this->catalogue->removeFromGallery($this->user($request), $id, $request->uuidParam('media'));
        $this->session->flash('success', 'Image retirée de la galerie (elle reste dans la médiathèque).');

        return Response::redirect('/catalogue/modeles/' . $id . '#galerie');
    }

    public function moveInGallery(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $this->catalogue->moveInGallery($this->user($request), $id, $request->uuidParam('media'), $request->all());
        } catch (ValidationException $exception) {
            return $this->backWithMessage('/catalogue/modeles/' . $id . '#galerie', $exception);
        }

        return Response::redirect('/catalogue/modeles/' . $id . '#galerie');
    }

    // ---- Versions --------------------------------------------------------------------------------------------------

    public function storeVersion(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $this->catalogue->createVersion($this->user($request), $id, $request->all());
        } catch (ValidationException $exception) {
            return $this->backWithErrors('/catalogue/modeles/' . $id . '#nouvelle-version', 'version', $request, $exception);
        }

        $this->session->flash('success', 'Version ajoutée.');

        return Response::redirect('/catalogue/modeles/' . $id . '#versions');
    }

    public function editVersion(Request $request): Response
    {
        $user = $this->user($request);
        ['version' => $version, 'modele' => $modele, 'marque' => $marque] = $this->catalogue->findVersionForUser($user, $request->uuidParam('id'));
        $state = $this->formState('version');

        return Response::html($this->view->render('Catalogue::version', [
            'title' => 'Version ' . $version->nom,
            'version' => $version,
            'modele' => $modele,
            'canEdit' => CatalogueAccess::canEditModeles($user, $marque),
            'carburants' => Carburant::cases(),
            'boites' => Boite::cases(),
            'old' => $state['old'],
            'errors' => $state['errors'],
        ]));
    }

    public function updateVersion(Request $request): Response
    {
        $id = $request->uuidParam('id');

        try {
            $version = $this->catalogue->updateVersion($this->user($request), $id, $request->all());
        } catch (ValidationException $exception) {
            return $this->backWithErrors('/catalogue/versions/' . $id, 'version', $request, $exception);
        }

        $this->session->flash('success', 'Version enregistrée.');

        return Response::redirect('/catalogue/modeles/' . $version->modeleId . '#versions');
    }

    public function deleteVersion(Request $request): Response
    {
        $version = $this->catalogue->deleteVersion($this->user($request), $request->uuidParam('id'));
        $this->audit->record($this->user($request)->id, AuditAction::Suppression, 'version', $request->uuidParam('id'), contexte: ['nom' => $version->nom]);
        $this->session->flash('success', sprintf('Version « %s » supprimée.', $version->nom));

        return Response::redirect('/catalogue/modeles/' . $version->modeleId . '#versions');
    }

    // ---- Outils ----------------------------------------------------------------------------------------------------

    private function marqueForm(User $user, ?Marque $marque): Response
    {
        $state = $this->formState('marque');
        $images = $this->catalogue->selectableImages($user);

        return Response::html($this->view->render('Catalogue::marque-form', [
            'title' => $marque === null ? 'Nouvelle marque' : 'Marque ' . $marque->nom,
            'marque' => $marque,
            'sites' => $this->sites->all(),
            'images' => array_map($this->catalogue->presentImage(...), $images),
            'old' => $state['old'],
            'errors' => $state['errors'],
        ]));
    }

    /**
     * Valeurs saisies et erreurs d'un formulaire refusé (une seule lecture : message flash).
     *
     * @return array{form: ?string, old: array<string, mixed>|null, errors: array<string, string>}
     */
    private function formState(?string $form): array
    {
        $state = $this->session->getFlash(self::FORM_STATE);

        if (!is_array($state) || ($form !== null && ($state['form'] ?? null) !== $form)) {
            return ['form' => null, 'old' => null, 'errors' => []];
        }

        /** @var array<string, mixed> $old */
        $old = is_array($state['old'] ?? null) ? $state['old'] : [];
        /** @var array<string, string> $errors */
        $errors = is_array($state['errors'] ?? null) ? $state['errors'] : [];

        return ['form' => is_string($state['form'] ?? null) ? $state['form'] : null, 'old' => $old, 'errors' => $errors];
    }

    private function backWithErrors(string $url, string $form, Request $request, ValidationException $exception): Response
    {
        $old = $request->all();
        unset($old['_csrf']);

        $this->session->flash(self::FORM_STATE, ['form' => $form, 'old' => $old, 'errors' => $exception->errors]);
        $this->session->flash('error', 'Certaines informations sont invalides : corrige les champs signalés.');

        return Response::redirect($url);
    }

    /**
     * Refus métier (conflit, valeur invalide) affiché en message sur la page. Introuvable et interdit restent
     * de vraies erreurs 404 / 403.
     */
    private function backWithMessage(string $url, HttpException $exception): Response
    {
        if (in_array($exception->status, [403, 404], true)) {
            throw $exception;
        }

        $message = $exception instanceof ValidationException
            ? implode(' ', $exception->errors)
            : $exception->getMessage();
        $this->session->flash('error', $message);

        return Response::redirect($url);
    }

    /**
     * @return array<string, string> identifiant → nom de site
     */
    private function siteNoms(): array
    {
        $noms = [];

        foreach ($this->sites->all() as $site) {
            /** @var Site $site */
            $noms[$site->id] = $site->nom;
        }

        return $noms;
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->attribute('user');
    }
}
