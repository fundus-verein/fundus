<?php

declare(strict_types=1);

namespace App\Altdaten;

/**
 * Angaben für einen Importlauf, die nicht in der Exportdatei stehen (Fachkonzept 6.5).
 */
final readonly class Einstellungen
{
    /**
     * @param  string  $stichtag  Tag des Imports (Importtag im Änderungsprotokoll, Datum der Notizen/Merkmalswerte)
     * @param  string  $beitragAb  „gilt ab“ der Beitragsvereinbarungen: Vorgabe Start des neuen Kassenbuchs; früher, wenn Fundus den laufenden Jahresbeitrag schon einzieht (6.5)
     * @param  string|null  $letzterLauf  Datum des letzten Lastschriftlaufs im Altsystem; null = unbekannt
     * @param  bool  $austrittIstLetzterTag  true: „Austritt“ ist der letzte Tag der Mitgliedschaft
     * @param  array<string, string>  $zahlmerkmale  alter Wert von „Zahlmerkmal“ → lastschrift|ueberweisung|bar|befreit
     * @param  int|null  $ersteller  Benutzerkonto, das die Mitteilungen an die Mitglieder im Ausgang erstellt und freigibt; null = keine Mitteilungen
     */
    public function __construct(
        public string $dateiname,
        public string $stichtag,
        public string $beitragAb = '2027-01-01',
        public ?string $letzterLauf = null,
        public bool $austrittIstLetzterTag = true,
        public string $artPerson = 'Mitglied',
        public string $artOrganisation = 'Mitglied',
        public string $beitragsart = 'Mitgliedsbeitrag',
        public array $zahlmerkmale = [],
        public ?int $ersteller = null,
    ) {}
}
