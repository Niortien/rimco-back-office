<?php

declare(strict_types=1);

namespace App\Modules\Audit;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Users\UserRepository;
use App\Shared\Pagination;

/**
 * Écran « Journal d'audit » (Super Admin seulement : permission audit.read, vérifiée sur la route).
 */
final class AuditController
{
    public function __construct(
        private readonly AuditRepository $audit,
        private readonly UserRepository $users,
        private readonly Validator $validator,
        private readonly View $view,
    ) {}

    public function index(Request $request): Response
    {
        $query = array_filter(
            array_map(static fn(mixed $v): string => is_string($v) ? trim($v) : '', $request->all()),
            static fn(string $v): bool => $v !== '',
        );
        unset($query['_csrf']);

        try {
            $filters = $this->validator->validate($query, [
                'action' => ['nullable', 'enum:' . AuditAction::class],
                'resultat' => ['nullable', 'enum:' . AuditResultat::class],
                'user' => ['nullable', 'uuid'],
                'du' => ['nullable', 'date'],
                'au' => ['nullable', 'date'],
            ]);
            $error = null;
        } catch (ValidationException $exception) {
            $filters = [];
            $error = 'Filtres invalides : ' . implode(' ', $exception->errors);
        }

        $result = $this->audit->paginate($filters, Pagination::fromQuery($query['page'] ?? 1, 50, 50));

        return Response::html($this->view->render('Audit::index', [
            'title' => 'Journal d\'audit',
            'entries' => $result['items'],
            'pagination' => $result['pagination'],
            'query' => array_intersect_key($query, array_flip(['action', 'resultat', 'user', 'du', 'au'])),
            'actions' => AuditAction::cases(),
            'resultats' => AuditResultat::cases(),
            'users' => $this->users->listForAdmin(),
            'filterError' => $error,
        ]));
    }
}
