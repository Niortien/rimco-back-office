<?php

declare(strict_types=1);

namespace App\Modules\Leads;

/**
 * Fichier CSV des demandes, lisible par Excel en français (UTF-8 avec BOM, séparateur « ; »).
 */
final class LeadCsv
{
    private const array HEADER = [
        'Reçue le', 'Site', 'Type', 'Statut', 'Motif de perte', 'Prénom', 'Nom', 'Téléphone', 'E-mail',
        'Modèle', 'Agence', 'Commercial', 'Prochaine action', 'Échéance', 'Source', 'Support', 'Campagne', 'Doublon',
    ];

    /**
     * @param list<Lead> $leads
     */
    public static function build(array $leads): string
    {
        $handle = fopen('php://temp', 'r+');
        assert($handle !== false);
        fwrite($handle, "\u{FEFF}");
        fputcsv($handle, self::HEADER, ';', '"', '');

        foreach ($leads as $lead) {
            fputcsv($handle, array_map(self::cell(...), [
                $lead->createdAt,
                $lead->siteNom,
                $lead->type->label(),
                $lead->statut->label(),
                $lead->motifPerte?->label(),
                $lead->prenom,
                $lead->nom,
                $lead->telephone,
                $lead->email,
                $lead->modele,
                $lead->agence,
                $lead->assigneNom,
                $lead->prochaineAction,
                $lead->prochaineActionLe,
                $lead->utmSource,
                $lead->utmMedium,
                $lead->utmCampaign,
                $lead->doublonDe !== null ? 'oui' : '',
            ]), ';', '"', '');
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv === false ? '' : $csv;
    }

    /**
     * Neutralise les formules : une cellule commençant par = + - @ (ou tabulation) serait exécutée par le tableur.
     */
    public static function cell(?string $value): string
    {
        $value ??= '';

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }
}
