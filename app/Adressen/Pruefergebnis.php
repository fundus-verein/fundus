<?php

declare(strict_types=1);

namespace App\Adressen;

/**
 * Ergebnis der Prüfung einer Anschrift gegen das Adressverzeichnis (Fachkonzept 18.7, E-55).
 *
 * Die Vorschläge tragen nur Straße, Postleitzahl und Ort in amtlicher Schreibweise. Die
 * Hausnummer gehört nicht dazu: Sie fehlt im Kartenauszug oft und bleibt, wie sie erfasst ist.
 */
final readonly class Pruefergebnis
{
    /**
     * @param  list<Kartenanschrift>  $vorschlaege  bester zuerst; bei „sicher abweichend“ genau einer
     * @param  int  $aehnlichkeit  0 bis 100, Übereinstimmung mit dem besten Treffer
     * @param  Fundgrund|null  $grund  nur bei „nicht gefunden“: warum
     * @param  list<array{0: Kartenanschrift, 1: int}>  $kandidaten  alle Treffer mit eigener Ähnlichkeit, bester zuerst, auch
     *                                                               die unter der Schwelle „Treffer“ (bis Adressabgleich::UNTERGRENZE).
     *                                                               Der Massenabgleich speichert sie, damit der Regler der Liste
     *                                                               die Vergleichsschärfe wirklich ändern kann (2.12.2026).
     */
    public function __construct(
        public Abgleichergebnis $ergebnis,
        public array $vorschlaege = [],
        public int $aehnlichkeit = 0,
        public ?Fundgrund $grund = null,
        public array $kandidaten = [],
    ) {}

    /**
     * Was der beste Vorschlag ändern würde, Feld für Feld: ['plz' => ['68159', '68161'], …]
     *
     * @param  array<string, mixed>  $anschrift  die geprüfte Anschrift (Spalten von anschrift_zustand)
     * @return array<string, array{0: ?string, 1: string}>
     */
    public function abweichungen(array $anschrift): array
    {
        $vorschlag = $this->vorschlaege[0] ?? null;
        if ($vorschlag === null) {
            return [];
        }

        $ergebnis = [];
        foreach (['strasse' => $vorschlag->strasse, 'plz' => $vorschlag->plz, 'ort' => $vorschlag->ort] as $feld => $neu) {
            $alt = Adressabgleich::bereinigt($anschrift[$feld] ?? null);
            if ($neu !== null && $alt !== $neu) {
                $ergebnis[$feld] = [$alt, $neu];
            }
        }

        return $ergebnis;
    }
}
