<?php

declare(strict_types=1);

namespace App\Modules\Contenu;

use App\Shared\Enums\StatutPublication;
use App\Shared\Enums\TypeArticle;
use App\Shared\Slug;

final class ContenuSchema
{
    /** Longueur maximale d'un slug d'article ou de page (titres d'actualité plus longs qu'un nom de modèle). */
    public const int SLUG_MAX = 120;

    /** Expression utilisable dans une route : '/articles/{slug:' . ContenuSchema::SLUG_ROUTE . '}' */
    public const string SLUG_ROUTE = '[a-z0-9-]{1,120}';

    /** Articles par page dans l'API (défaut et maximum). */
    public const int API_LIMIT = 12;
    public const int API_LIMIT_MAX = 50;

    /**
     * Article. Le site n'est lu qu'à la création (il ne change plus ensuite : dupliquer pour un autre site).
     *
     * @return array<string, list<string>>
     */
    public static function article(): array
    {
        return [
            'site' => ['required', 'uuid'],
            'type' => ['required', 'enum:' . TypeArticle::class],
            'titre' => ['required', 'string', 'max:160'],
            // Vide = calculé depuis le titre
            'slug' => ['nullable', 'string', 'max:' . self::SLUG_MAX, 'regex:' . Slug::PATTERN],
            'chapo' => ['nullable', 'string', 'max:400'],
            'corps' => ['nullable', 'string', 'max:' . Markdown::MAX_LENGTH],
            'image' => ['nullable', 'uuid'],
            // <input type="datetime-local"> ; vide = maintenant, au moment de la publication
            'publieLe' => ['nullable', 'datetime'],
            // Promotion, événement : l'article disparaît des sites à cette date
            'finLe' => ['nullable', 'datetime'],
            // Promotion d'un véhicule du catalogue
            'modele' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function page(): array
    {
        return [
            'site' => ['required', 'uuid'],
            'titre' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:' . self::SLUG_MAX, 'regex:' . Slug::PATTERN],
            'corps' => ['nullable', 'string', 'max:' . Markdown::MAX_LENGTH],
            // Balise <title> (vide = titre de la page) et description pour les moteurs de recherche
            'seoTitre' => ['nullable', 'string', 'max:70'],
            'metaDescription' => ['nullable', 'string', 'max:160'],
            'image' => ['nullable', 'uuid'],
            'ordre' => ['nullable', 'int', 'min:0', 'max:9999'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function changeStatut(): array
    {
        return [
            'statut' => ['required', 'enum:' . StatutPublication::class],
        ];
    }

    /**
     * Duplication d'un article vers un site (copie en brouillon).
     *
     * @return array<string, list<string>>
     */
    public static function dupliquer(): array
    {
        return [
            'site' => ['required', 'uuid'],
        ];
    }

    /**
     * Aperçu du Markdown (POST /contenu/apercu).
     *
     * @return array<string, list<string>>
     */
    public static function apercu(): array
    {
        return [
            'corps' => ['nullable', 'string', 'max:' . Markdown::MAX_LENGTH],
        ];
    }

    /**
     * Filtres et tri du tableau des articles (back-office).
     *
     * @return array<string, list<string>>
     */
    public static function articleFilters(): array
    {
        return [
            'site' => ['nullable', 'uuid'],
            'type' => ['nullable', 'enum:' . TypeArticle::class],
            'statut' => ['nullable', 'enum:' . StatutPublication::class],
            'q' => ['nullable', 'string', 'max:100'],
            'tri' => ['nullable', 'in:' . implode(',', array_keys(ArticleRepository::ORDER_COLUMNS))],
            'ordre' => ['nullable', 'in:asc,desc'],
        ];
    }

    /**
     * Filtres et tri du tableau des pages (back-office).
     *
     * @return array<string, list<string>>
     */
    public static function pageFilters(): array
    {
        return [
            'site' => ['nullable', 'uuid'],
            'statut' => ['nullable', 'enum:' . StatutPublication::class],
            'q' => ['nullable', 'string', 'max:100'],
            'tri' => ['nullable', 'in:' . implode(',', array_keys(PageRepository::ORDER_COLUMNS))],
            'ordre' => ['nullable', 'in:asc,desc'],
        ];
    }

    /**
     * GET /api/v1/articles?type=&page=&limit=
     *
     * @return array<string, list<string>>
     */
    public static function apiArticles(): array
    {
        return [
            'type' => ['nullable', 'enum:' . TypeArticle::class],
            'page' => ['nullable', 'int', 'min:1', 'max:100000'],
            'limit' => ['nullable', 'int', 'min:1', 'max:' . self::API_LIMIT_MAX],
        ];
    }
}
