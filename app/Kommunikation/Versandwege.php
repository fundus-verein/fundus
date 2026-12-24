<?php

declare(strict_types=1);

namespace App\Kommunikation;

/**
 * Versandwege eines Partners verdichtet: ein Grundweg und die Abweichungen davon (Verknüpfungen V13, 6.12.2026).
 *
 * Die Kanalwahl (Fachkonzept 5.6, 11.2) liefert je Kommunikationszweck einen Zustellweg; bei einer gewöhnlichen
 * Person ergeben 28 von 31 Zwecken dasselbe. Grundweg ist darum das Ergebnis, das die meisten Zwecke haben. Alle
 * übrigen Zwecke werden nach gleichem Ergebnis und gleichem Grund zusammengefasst, mit dem Grund im Klartext. Was
 * zu klären ist (Rückfall von E-Mail auf Brief, nicht zustellbar), steht zuerst.
 */
final class Versandwege
{
    /**
     * @param  list<array{zweck: string, weg: Zustellweg}>  $kanaele  je Zweck das Ergebnis der Kanalwahl
     * @return array{grundweg: ?string, abweichungen: list<array{weg: string, grund: string, zwecke: list<string>, klaerung: bool}>}
     */
    public static function zusammenfassen(array $kanaele): array
    {
        if ($kanaele === []) {
            return ['grundweg' => null, 'abweichungen' => []];
        }
        $zaehler = [];
        foreach ($kanaele as $k) {
            $zaehler[self::weg($k['weg'])] = ($zaehler[self::weg($k['weg'])] ?? 0) + 1;
        }
        arsort($zaehler);
        $grundweg = (string) array_key_first($zaehler);

        $gruppen = [];
        foreach ($kanaele as $k) {
            $weg = self::weg($k['weg']);
            if ($weg === $grundweg) {
                continue;
            }
            $grund = self::grund($k['weg']);
            $schluessel = $weg."\n".$grund;
            $gruppen[$schluessel] ??= ['weg' => $weg, 'grund' => $grund, 'zwecke' => [], 'klaerung' => false];
            $gruppen[$schluessel]['zwecke'][] = $k['zweck'];
            $gruppen[$schluessel]['klaerung'] = $gruppen[$schluessel]['klaerung'] || self::zuKlaeren($k['weg']);
        }
        $abweichungen = array_values($gruppen);
        // Zu Klärendes zuerst, sonst die größte Gruppe
        usort($abweichungen, fn (array $a, array $b): int => [$b['klaerung'], count($b['zwecke'])] <=> [$a['klaerung'], count($a['zwecke'])]);

        return ['grundweg' => $grundweg, 'abweichungen' => $abweichungen];
    }

    /** Ergebnis in Klartext: „E-Mail an …“, „Brief an …“, „Portal“ oder „kein Versand“ */
    public static function weg(Zustellweg $weg): string
    {
        if ($weg->kanal === null) {
            return 'kein Versand';
        }
        $ziel = $weg->email ?? $weg->anschrift;

        return Kommunikationsvorgaben::KANAELE[$weg->kanal].($ziel === null ? '' : ' an '.$ziel);
    }

    /** Warum dieser Zweck anders läuft: Ausschluss, Vorgabe oder Standardkanal des Zwecks, dazu ein Rückfall */
    private static function grund(Zustellweg $weg): string
    {
        if ($weg->kanal === null) {
            return (string) $weg->ausgeschlossen;
        }
        // „Standardkanal: Brief“ allein heißt: Dieser Zweck geht von sich aus per Brief. Neben einem Rückfall ist er nur Rauschen.
        $teile = count($weg->begruendung) > 1
            ? array_filter($weg->begruendung, fn (string $b): bool => ! str_starts_with($b, 'Standardkanal'))
            : array_map(fn (string $b): string => str_starts_with($b, 'Standardkanal: ') ? 'Zweck geht von sich aus per '.substr($b, strlen('Standardkanal: ')) : $b, $weg->begruendung);

        return implode(', ', $teile);
    }

    private static function zuKlaeren(Zustellweg $weg): bool
    {
        return $weg->klaerung || $weg->ausgeschlossen === 'nicht zustellbar';
    }
}
