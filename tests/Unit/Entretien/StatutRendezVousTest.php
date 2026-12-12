<?php

declare(strict_types=1);

namespace Tests\Unit\Entretien;

use App\Shared\Enums\StatutRendezVous;
use App\Shared\Enums\TypeIntervention;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StatutRendezVousTest extends TestCase
{
    #[Test]
    public function leParcoursNormalVaDeLaDemandeALaRestitution(): void
    {
        self::assertTrue(StatutRendezVous::Demande->canMoveTo(StatutRendezVous::Confirme));
        self::assertTrue(StatutRendezVous::Confirme->canMoveTo(StatutRendezVous::EnAtelier));
        self::assertTrue(StatutRendezVous::EnAtelier->canMoveTo(StatutRendezVous::Termine));
        self::assertTrue(StatutRendezVous::Termine->canMoveTo(StatutRendezVous::Restitue));
        self::assertSame([], StatutRendezVous::Restitue->nextAllowed());
    }

    #[Test]
    public function onNeSauteAucuneEtape(): void
    {
        self::assertFalse(StatutRendezVous::Demande->canMoveTo(StatutRendezVous::EnAtelier));
        self::assertFalse(StatutRendezVous::Confirme->canMoveTo(StatutRendezVous::Termine));
        self::assertFalse(StatutRendezVous::EnAtelier->canMoveTo(StatutRendezVous::Restitue));
        self::assertFalse(StatutRendezVous::Demande->canMoveTo(StatutRendezVous::Demande));
    }

    #[Test]
    public function annulationEtAbsenceSeulementAvantLAtelier(): void
    {
        foreach (StatutRendezVous::cases() as $statut) {
            self::assertSame($statut->isAvantAtelier(), $statut->canMoveTo(StatutRendezVous::Annule), $statut->value . ' → ANNULE');
        }

        // Absent : il faut un créneau confirmé pour ne pas s'y présenter.
        self::assertTrue(StatutRendezVous::Confirme->canMoveTo(StatutRendezVous::Absent));
        self::assertFalse(StatutRendezVous::Demande->canMoveTo(StatutRendezVous::Absent));
        self::assertFalse(StatutRendezVous::EnAtelier->canMoveTo(StatutRendezVous::Absent));
    }

    #[Test]
    public function unRendezVousAnnuleOuManqueSeRouvreEtUnTermineSeReprend(): void
    {
        self::assertSame([StatutRendezVous::Demande], StatutRendezVous::Annule->nextAllowed());
        self::assertSame([StatutRendezVous::Demande], StatutRendezVous::Absent->nextAllowed());
        self::assertTrue(StatutRendezVous::Termine->canMoveTo(StatutRendezVous::EnAtelier));
        self::assertTrue(StatutRendezVous::Annule->isClosed());
        self::assertFalse(StatutRendezVous::Termine->isClosed());
    }

    #[Test]
    public function chaqueStatutEtChaqueTypeOntUnLibelle(): void
    {
        foreach (StatutRendezVous::cases() as $statut) {
            self::assertNotSame('', $statut->label());
            self::assertNotSame('', $statut->actionLabel());
        }

        foreach (TypeIntervention::cases() as $type) {
            self::assertNotSame('', $type->label());
            self::assertGreaterThan(0, $type->dureeEstimee());
        }

        self::assertSame('Rappel constructeur', TypeIntervention::Rappel->label());
    }
}
