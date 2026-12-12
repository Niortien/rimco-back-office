<?php

declare(strict_types=1);

namespace App\Modules\Audit;

/**
 * Actions sensibles enregistrées dans le journal d'audit.
 */
enum AuditAction: string
{
    case ConnexionReussie = 'CONNEXION_REUSSIE';
    case ConnexionEchouee = 'CONNEXION_ECHOUEE';
    case ConnexionBloquee = 'CONNEXION_BLOQUEE';
    case Deconnexion = 'DECONNEXION';
    case MfaActivee = 'MFA_ACTIVEE';
    case MfaEchec = 'MFA_ECHEC';
    case MfaReinitialisee = 'MFA_REINITIALISEE';
    case CodeSecoursUtilise = 'CODE_SECOURS_UTILISE';
    case UtilisateurInvite = 'UTILISATEUR_INVITE';
    case UtilisateurCree = 'UTILISATEUR_CREE';
    case InvitationAcceptee = 'INVITATION_ACCEPTEE';
    case RoleModifie = 'ROLE_MODIFIE';
    case SitesModifies = 'SITES_MODIFIES';
    case UtilisateurActive = 'UTILISATEUR_ACTIVE';
    case UtilisateurDesactive = 'UTILISATEUR_DESACTIVE';
    case LienReinitialisationCree = 'LIEN_REINITIALISATION_CREE';
    case MotDePasseModifie = 'MOT_DE_PASSE_MODIFIE';
    case AccesRefuse = 'ACCES_REFUSE';
    case PublicationModifiee = 'PUBLICATION_MODIFIEE';
    case Suppression = 'SUPPRESSION';
    case ConfigurationModifiee = 'CONFIGURATION_MODIFIEE';
    case CleApiRegeneree = 'CLE_API_REGENEREE';
    case StatutDemandeModifie = 'STATUT_DEMANDE_MODIFIE';
    case DemandeAttribuee = 'DEMANDE_ATTRIBUEE';
    case EssaiModifie = 'ESSAI_MODIFIE';
    case ExportDemandes = 'EXPORT_DEMANDES';
    case RegleAttributionModifiee = 'REGLE_ATTRIBUTION_MODIFIEE';

    public function label(): string
    {
        return match ($this) {
            self::ConnexionReussie => 'Connexion réussie',
            self::ConnexionEchouee => 'Connexion échouée',
            self::ConnexionBloquee => 'Connexion bloquée (trop d\'échecs)',
            self::Deconnexion => 'Déconnexion',
            self::MfaActivee => 'Double authentification activée',
            self::MfaEchec => 'Code de double authentification refusé',
            self::MfaReinitialisee => 'Double authentification réinitialisée',
            self::CodeSecoursUtilise => 'Code de secours utilisé',
            self::UtilisateurInvite => 'Utilisateur invité',
            self::UtilisateurCree => 'Utilisateur créé (console)',
            self::InvitationAcceptee => 'Invitation acceptée',
            self::RoleModifie => 'Rôle modifié',
            self::SitesModifies => 'Sites attribués modifiés',
            self::UtilisateurActive => 'Compte activé',
            self::UtilisateurDesactive => 'Compte désactivé',
            self::LienReinitialisationCree => 'Lien de réinitialisation créé',
            self::MotDePasseModifie => 'Mot de passe modifié',
            self::AccesRefuse => 'Accès refusé',
            self::PublicationModifiee => 'Publication modifiée',
            self::Suppression => 'Suppression',
            self::ConfigurationModifiee => 'Configuration modifiée',
            self::CleApiRegeneree => 'Clé API régénérée',
            self::StatutDemandeModifie => 'Statut d\'une demande modifié',
            self::DemandeAttribuee => 'Demande attribuée',
            self::EssaiModifie => 'Essai routier mis à jour',
            self::ExportDemandes => 'Export des demandes',
            self::RegleAttributionModifiee => 'Règle d\'attribution modifiée',
        };
    }
}
