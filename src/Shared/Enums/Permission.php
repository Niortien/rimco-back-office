<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Permissions métier vérifiées côté serveur (routes via CanMiddleware, et services).
 * La correspondance rôle → permissions est dans App\Shared\Auth\Policy, à un seul endroit.
 */
enum Permission: string
{
    /** Demandes : toutes celles des sites du périmètre, coordonnées comprises. */
    case LeadsReadAll = 'leads.read_all';
    /** Demandes : celles à traiter par le commercial (seulement celles qui lui sont attribuées). */
    case LeadsReadAssigned = 'leads.read_assigned';
    /** Demandes : changer le statut, noter le résultat. */
    case LeadsUpdate = 'leads.update';
    /** Demandes : chiffres agrégés seulement, sans coordonnées (tableau de bord marketing). */
    case LeadsReadAggregate = 'leads.read_aggregate';
    /** Demandes : attribuer à un commercial, gérer les règles d'attribution. */
    case LeadsAssign = 'leads.assign';
    /** Demandes : exporter en CSV (coordonnées comprises, limité et journalisé). */
    case LeadsExport = 'leads.export';

    case CatalogueEdit = 'catalogue.edit';
    case BrandsManage = 'brands.manage';
    case ContentEdit = 'content.edit';
    case MediaManage = 'media.manage';
    /** Médias partagés entre tous les sites. */
    case MediaShareGlobal = 'media.share_global';

    /** Atelier : rendez-vous d'entretien (contiennent des coordonnées de clients). */
    case EntretienManage = 'entretien.manage';
    case EntretienDelete = 'entretien.delete';

    case UsersManage = 'users.manage';
    case AuditRead = 'audit.read';
    case ApiDocsRead = 'api_docs.read';

    public function label(): string
    {
        return match ($this) {
            self::LeadsReadAll => 'Voir toutes les demandes (avec coordonnées)',
            self::LeadsReadAssigned => 'Voir les demandes à traiter',
            self::LeadsUpdate => 'Mettre à jour une demande',
            self::LeadsReadAggregate => 'Voir les chiffres agrégés des demandes',
            self::LeadsAssign => 'Attribuer les demandes et régler l\'attribution automatique',
            self::LeadsExport => 'Exporter les demandes (CSV)',
            self::CatalogueEdit => 'Modifier le catalogue',
            self::BrandsManage => 'Gérer les marques',
            self::ContentEdit => 'Modifier les contenus',
            self::MediaManage => 'Gérer la médiathèque',
            self::MediaShareGlobal => 'Partager un média entre tous les sites',
            self::EntretienManage => 'Gérer les rendez-vous d\'atelier',
            self::EntretienDelete => 'Supprimer un rendez-vous annulé',
            self::UsersManage => 'Gérer les utilisateurs',
            self::AuditRead => 'Consulter le journal d\'audit',
            self::ApiDocsRead => 'Consulter la documentation de l\'API',
        };
    }
}
