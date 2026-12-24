<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

/**
 * Die Regeln, nach denen ein Stapel in Teildokumente zerfällt. Reine Rechnung ohne Datenbank und
 * ohne Dateien, damit sich jede Regel mit ein paar Zeilen prüfen lässt.
 *
 * Vorschlag (aus den Befunden der Seiten):
 *  - Eine Seite, auf der die Texterkennung den Titel eines bekannten Vordrucks findet (Erkennungsregel),
 *    beginnt ein Dokument.
 *  - Eine praktisch weiße Seite (leere Rückseite) trennt nichts und wird auf Wunsch weggelassen.
 *  - Jede andere Seite beginnt ein neues Dokument, wenn die KI das sagt (11.9), sonst wenn die lernende Erkennung es
 *    sicher genug weiß (26.11.2026), sonst nach dem Vereinsparameter „Seite ohne Kennung“ (anhängen oder neu
 *    beginnen).
 *
 * QR-Codes und Trennblätter trennen nicht mehr (24.11.2026, Backlog „PDF visuell auftrennen“): Fundus
 * druckt keine solchen Codes, also griff die Regel nie. Wer teilt, sieht die Seiten als Kacheln und setzt die
 * Schere selbst oder trennt in Einzelseiten.
 *
 * Teile (aus dem, was nach der Korrektur gilt): Ein ausgeschlossenes Blatt kann trotzdem trennen,
 * nur zählt es selbst nicht mit.
 */
final class Stapelplan
{
    /**
     * @param  list<Seitenbefund>  $befunde  in Seitenreihenfolge
     * @return list<Seitenvorschlag>
     */
    public static function vorschlag(array $befunde, bool $leerseitenEntfernen, bool $ohneKennungBeginntNeu): array
    {
        $vorschlaege = [];

        foreach ($befunde as $befund) {
            if ($befund->textStichwort !== null) {
                // Am Titel erkannter Vordruck: beginnt ein Dokument. Folgeseiten ohne Titel hängen nach der üblichen Regel daran.
                $vorschlaege[] = new Seitenvorschlag($befund->seite, 'Anfang', true, false);
            } elseif ($befund->leer) {
                $vorschlaege[] = new Seitenvorschlag($befund->seite, 'Leer', false, $leerseitenEntfernen);
            } else {
                // Ohne erkannten Titel entscheidet der Hinweis des Sprachmodells, wenn es gefragt wurde (11.9), dann die
                // lernende Erkennung, sonst die Regel
                $beginnt = $befund->kiBeginnt ?? $befund->gelerntBeginnt ?? $ohneKennungBeginntNeu;
                $vorschlaege[] = new Seitenvorschlag($befund->seite, 'Ohne Kennung', $beginnt, false);
            }
        }

        return $vorschlaege;
    }

    /**
     * Die Teildokumente, die aus dem jetzt geltenden Stand der Seiten entstehen würden.
     *
     * Die Art eines Teils: die vom Menschen an der ersten Seite gewählte, sonst die erste aus einer
     * Erkennungsregel (oder E-Rechnung), sonst der Vorschlag des Sprachmodells an der ersten Seite, sonst der der
     * lernenden Erkennung an der ersten Seite. Das Sprachmodell geht vor, weil es nur gefragt wird, wo die lernende
     * Erkennung nichts weiß, oder (Mistral) die Bilder selbst sieht.
     *
     * @param  iterable<object{seite: int, dokumentklasse: ?string, beginnt_dokument: bool, ausgeschlossen: bool, erkannt_stichwort?: ?string, ki_dokumentklasse?: ?string, gelernt_dokumentklasse?: ?string, art_gewaehlt?: ?string}>  $seiten
     * @param  bool  $ohneWahl  die Wahl von Hand außer Acht lassen: der reine Vorschlag der Erkennung (für Haken und Kreuz an der Kachel)
     * @return list<Stapelteil>
     */
    public static function teile(iterable $seiten, bool $ohneWahl = false): array
    {
        /** @var list<list<int>> $seitenJe */
        $seitenJe = [];
        /** @var list<string|null> $artJe */
        $artJe = [];
        /** @var list<string|null> $gewaehltJe */
        $gewaehltJe = [];
        /** @var list<string|null> $kiJe */
        $kiJe = [];
        /** @var list<string|null> $gelerntJe */
        $gelerntJe = [];
        $beginnNoetig = true;

        foreach ($seiten as $seite) {
            if ($seite->beginnt_dokument) {
                $beginnNoetig = true;
            }
            if ($seite->ausgeschlossen) {
                continue;
            }
            if ($beginnNoetig) {
                $seitenJe[] = [];
                $artJe[] = null;
                $gewaehltJe[] = $ohneWahl ? null : ($seite->art_gewaehlt ?? null);
                $kiJe[] = $seite->ki_dokumentklasse ?? null;
                $gelerntJe[] = $seite->gelernt_dokumentklasse ?? null;
                $beginnNoetig = false;
            }
            $i = count($seitenJe) - 1;
            $seitenJe[$i][] = $seite->seite;
            // Die Art bestimmt die erste Seite mit erkannter Art (meist die erste Seite des Teils)
            if ($artJe[$i] === null && $seite->dokumentklasse !== null) {
                $artJe[$i] = $seite->dokumentklasse;
            }
        }

        $ergebnis = [];
        foreach ($seitenJe as $i => $liste) {
            [$art, $quelle] = match (true) {
                $gewaehltJe[$i] !== null => [$gewaehltJe[$i], 'gewaehlt'],
                $artJe[$i] !== null => [$artJe[$i], 'regel'],
                $kiJe[$i] !== null => [$kiJe[$i], 'ki'],
                $gelerntJe[$i] !== null => [$gelerntJe[$i], 'gelernt'],
                default => [null, null],
            };
            $ergebnis[] = new Stapelteil($i + 1, $liste, $art, $quelle);
        }

        return $ergebnis;
    }
}
