<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Modules\Leads\ResultatContact;
use App\Modules\Leads\StatutEssai;
use App\Shared\Enums\PhaseLead;
use App\Shared\Enums\StatutLead;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Cycle de vie des demandes (lot 2 : 11 statuts) et des essais routiers.
 */
final class StatutLeadTest extends TestCase
{
    #[Test]
    public function lesTransitionsSuiventLeParcoursCommercial(): void
    {
        self::assertTrue(StatutLead::Nouveau->canMoveTo(StatutLead::Contacte));
        self::assertTrue(StatutLead::Contacte->canMoveTo(StatutLead::EssaiPlanifie));
        self::assertTrue(StatutLead::EssaiPlanifie->canMoveTo(StatutLead::EssaiRealise));
        self::assertTrue(StatutLead::EssaiRealise->canMoveTo(StatutLead::Converti));
        self::assertTrue(StatutLead::Negociation->canMoveTo(StatutLead::Converti));

        // On ne saute pas d'étapes : une demande jamais jointe ne peut pas être convertie ni qualifiée.
        self::assertFalse(StatutLead::Nouveau->canMoveTo(StatutLead::Converti));
        self::assertFalse(StatutLead::Nouveau->canMoveTo(StatutLead::Qualifie));
        self::assertFalse(StatutLead::ARappeler->canMoveTo(StatutLead::DevisEnvoye));
    }

    #[Test]
    public function attribueNEstJamaisChoisiALaMain(): void
    {
        foreach (StatutLead::cases() as $statut) {
            self::assertNotContains(StatutLead::Attribue, $statut->nextAllowed(), $statut->value);
        }
    }

    #[Test]
    public function chaqueStatutOuvertPeutEtrePerduEtUnPerduSeRouvre(): void
    {
        foreach (StatutLead::cases() as $statut) {
            if (!$statut->isClosed()) {
                self::assertTrue($statut->canMoveTo(StatutLead::Perdu), $statut->value);
            }
        }

        self::assertSame([], StatutLead::Converti->nextAllowed());
        self::assertSame([StatutLead::Contacte], StatutLead::Perdu->nextAllowed());
    }

    #[Test]
    public function chaqueStatutAppartientAUneEtapeDuTableauDeBord(): void
    {
        $count = 0;

        foreach (PhaseLead::cases() as $phase) {
            $count += count($phase->statuts());
        }

        self::assertSame(count(StatutLead::cases()), $count);
        self::assertSame(PhaseLead::Converti, StatutLead::Converti->phase());
        self::assertSame(PhaseLead::Avance, StatutLead::DevisEnvoye->phase());
    }

    #[Test]
    public function lesAnciensStatutsDeLHistoriqueSontLus(): void
    {
        self::assertSame(StatutLead::Converti, StatutLead::fromAny('GAGNE'));
        self::assertSame(StatutLead::Qualifie, StatutLead::fromAny('RDV_FIXE'));
        self::assertSame(StatutLead::Nouveau, StatutLead::fromAny('NOUVEAU'));
        self::assertNull(StatutLead::fromAny('INCONNU'));
    }

    #[Test]
    public function uneTentativeDeContactFaitAvancerSansJamaisReculer(): void
    {
        self::assertSame(StatutLead::Contacte, ResultatContact::Joint->statutApres(StatutLead::Attribue));
        self::assertSame(StatutLead::ARappeler, ResultatContact::Injoignable->statutApres(StatutLead::Nouveau));
        self::assertNull(ResultatContact::Injoignable->statutApres(StatutLead::ARappeler));
        self::assertNull(ResultatContact::Injoignable->statutApres(StatutLead::Negociation));
        self::assertNull(ResultatContact::Joint->statutApres(StatutLead::DevisEnvoye));
    }

    #[Test]
    public function unEssaiAConfirmerNePeutQueEtreConfirmeOuAnnule(): void
    {
        self::assertSame([StatutEssai::Confirme, StatutEssai::Annule], StatutEssai::AConfirmer->nextAllowed());
        self::assertNotContains(StatutEssai::Realise, StatutEssai::AConfirmer->nextAllowed());
        self::assertSame([], StatutEssai::Realise->nextAllowed());
    }
}
