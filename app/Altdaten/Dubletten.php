<?php

declare(strict_types=1);

namespace App\Altdaten;

use App\Kassenbuch\Betrag;
use Carbon\CarbonImmutable;

/**
 * Personen, die im Altsystem mehrfach Mitglied sind (21.11.2026: Eltern traten oft je Kind einmal bei).
 *
 * Erkannt wird dieselbe Person an gleichem Vor- und Nachnamen und zusätzlich mindestens einem gemeinsamen Merkmal:
 * gleiche Anschrift (Straße, Hausnummer, PLZ), gleiche IBAN oder eine gleiche E-Mail-Adresse (Karte 21.11.2026).
 * Nur Personen ohne Fehler; Organisationen, Familieneinträge und Ehemalige, die nur noch anonym übernommen
 * würden, bleiben außen vor.
 *
 * Eine Person wird ein Partner. Ihre Zeilen, deren Zeiträume sich überschneiden oder lückenlos aneinander
 * anschließen, werden eine Mitgliedschaft (ein Partner hat nie zwei laufende, Trigger
 * pruefe_eine_mitgliedschaft_je_partner); getrennte Zeiträume bleiben eigene Mitgliedschaften desselben Partners.
 * Je Mitgliedschaft führt die Zeile mit der niedrigsten PersNr („Hauptzeile“). Sie bekommt:
 *  - den frühesten Eintritt und das Ende der Zeile, die am längsten läuft,
 *  - als Jahresbeitrag die Summe der Beiträge aller Zeilen, die am Beitragsstart laufen,
 *  - Konto und Mandat der Zeile, die per Lastschrift mit Mandat zahlt (niedrigste PersNr zuerst); die übrigen
 *    Mandate entfallen, weil es nur noch einen Beitrag gibt,
 *  - alle E-Mail-Adressen und Hinweise.
 * Die übrigen Zeilen werden nicht angelegt („zusammengefasst“), ihre Nummern stehen als Notiz am Partner.
 *
 * Gleicher Name ohne gemeinsames Merkmal wird nicht zusammengefasst, aber als Klärung gemeldet.
 */
final class Dubletten
{
    /**
     * @param  list<Altsatz>  $saetze
     * @param  \Closure(Altsatz): bool  $nurAnonym  true, wenn die Zeile nur noch anonym übernommen würde
     */
    public static function zusammenfassen(array $saetze, string $beitragAb, \Closure $nurAnonym): void
    {
        $gruppen = [];
        foreach ($saetze as $satz) {
            if ($satz->hatFehler() || $satz->typ !== 'person' || $satz->vorname === null || $satz->eintritt === null || $nurAnonym($satz)) {
                continue;
            }
            $gruppen[Bereinigung::vergleichsform($satz->vorname).'|'.Bereinigung::vergleichsform($satz->name)][] = $satz;
        }

        foreach ($gruppen as $gleicherName) {
            if (count($gleicherName) < 2) {
                continue;
            }
            foreach (self::personen($gleicherName) as $person) {
                if (count($person) < 2) {
                    $andere = array_values(array_filter($gleicherName, fn (Altsatz $s): bool => $s !== $person[0]));
                    $person[0]->melden(Meldung::klaerung('dublette_verdacht', 'Gleicher Name wie in Zeile '.implode(', ', array_map(fn (Altsatz $s): int => $s->zeile, $andere))
                        .', aber andere Anschrift, IBAN und E-Mail: nicht zusammengefasst. Ist es dieselbe Person, im Altsystem Anschrift, IBAN oder E-Mail angleichen und den Probelauf wiederholen'));

                    continue;
                }
                self::person($person, $beitragAb);
            }
        }
    }

    /**
     * Teilt Zeilen mit gleichem Namen in Personen: verbunden, wenn sie Anschrift, IBAN oder E-Mail teilen (auch über
     * eine dritte Zeile).
     *
     * @param  list<Altsatz>  $saetze
     * @return list<list<Altsatz>>
     */
    private static function personen(array $saetze): array
    {
        $eltern = array_keys($saetze);
        $wurzel = function (int $i) use (&$eltern, &$wurzel): int {
            return $eltern[$i] === $i ? $i : ($eltern[$i] = $wurzel($eltern[$i]));
        };
        $erster = [];
        foreach ($saetze as $i => $satz) {
            foreach (self::merkmale($satz) as $merkmal) {
                if (isset($erster[$merkmal])) {
                    $eltern[$wurzel($i)] = $wurzel($erster[$merkmal]);
                } else {
                    $erster[$merkmal] = $i;
                }
            }
        }
        $personen = [];
        foreach ($saetze as $i => $satz) {
            $personen[$wurzel($i)][] = $satz;
        }

        return array_values($personen);
    }

    /** @return list<string> Anschrift, IBAN und E-Mail-Adressen in Vergleichsform */
    private static function merkmale(Altsatz $satz): array
    {
        $merkmale = [];
        $a = $satz->anschrift;
        if ($a !== null && $a['strasse'] !== null && $a['plz'] !== null) {
            $merkmale[] = 'anschrift:'.Bereinigung::vergleichsform($a['strasse'].($a['hausnummer'] ?? '')).'|'.$a['plz'];
        }
        if ($satz->iban !== null) {
            $merkmale[] = 'iban:'.$satz->iban;
        }
        foreach ($satz->emails as $email) {
            $merkmale[] = 'email:'.mb_strtolower($email);
        }

        return $merkmale;
    }

    /**
     * Eine Person mit mehreren Zeilen: in Mitgliedschaften (zusammenhängende Zeiträume) teilen und je eine Hauptzeile bilden.
     *
     * @param  list<Altsatz>  $zeilen
     */
    private static function person(array $zeilen, string $beitragAb): void
    {
        usort($zeilen, fn (Altsatz $a, Altsatz $b): int => [$a->eintritt, $a->nummer] <=> [$b->eintritt, $b->nummer]);
        $ketten = [];
        $ende = null;
        foreach ($zeilen as $satz) {
            // halboffen [Eintritt, beendetAb); null = läuft noch. Schließt die Zeile an (Eintritt <= bisheriges Ende), gehört sie dazu
            if ($ketten !== [] && ($ende === null || (string) $satz->eintritt <= $ende)) {
                $ketten[count($ketten) - 1][] = $satz;
                $ende = $ende === null || $satz->beendetAb === null ? null : max($ende, $satz->beendetAb);
            } else {
                $ketten[] = [$satz];
                $ende = $satz->beendetAb;
            }
        }

        $alleNummern = array_map(fn (Altsatz $s): int => (int) $s->nummer, $zeilen);
        sort($alleNummern);
        $partnerZeile = null;
        foreach ($ketten as $kette) {
            $haupt = self::kette($kette, $beitragAb);
            if ($partnerZeile === null) {
                $partnerZeile = $haupt->zeile;
                $haupt->nummernDerPerson = $alleNummern;
                // E-Mail-Adressen aller Zeilen der Person an den Partner
                $haupt->emails = array_values(array_unique(array_merge(...array_map(fn (Altsatz $s): array => $s->emails, $zeilen))));
            } else {
                $haupt->partnerVon = $partnerZeile;
            }
        }
    }

    /**
     * Zeilen einer Mitgliedschaft: die Hauptzeile übernimmt Zeitraum, Beitrag, Konto und Mandat, die übrigen gehen in ihr auf.
     *
     * @param  non-empty-list<Altsatz>  $kette
     */
    private static function kette(array $kette, string $beitragAb): Altsatz
    {
        $nachNummer = $kette;
        usort($nachNummer, fn (Altsatz $a, Altsatz $b): int => (int) $a->nummer <=> (int) $b->nummer);
        $haupt = $nachNummer[0];
        if (count($kette) === 1) {
            return $haupt;
        }
        $andere = array_slice($nachNummer, 1);

        // Zusammenfassung für Notiz und Mitteilung, bevor die Hauptzeile geändert wird
        foreach ($nachNummer as $s) {
            $haupt->zusammengefasst[] = ['nummer' => (int) $s->nummer, 'eintritt' => (string) $s->eintritt, 'austritt' => $s->austritt,
                'betrag' => $s->zahlweise === 'befreit' ? null : $s->betrag, 'mandatsreferenz' => $s->mandatsreferenz];
        }

        // Zeitraum: frühester Eintritt; Ende der Zeile, die am längsten läuft (ohne Ende zuerst, dann ohne Kündigung)
        $haupt->eintritt = min(array_map(fn (Altsatz $s): string => (string) $s->eintritt, $kette));
        $letzte = $kette;
        usort($letzte, fn (Altsatz $a, Altsatz $b): int => [$b->beendetAb === null, $b->beendetAb, $b->kuendigung === null] <=> [$a->beendetAb === null, $a->beendetAb, $a->kuendigung === null]);
        $bis = $letzte[0];
        if ($bis !== $haupt) {
            [$haupt->beendetAb, $haupt->austritt, $haupt->kuendigung, $haupt->kuendigungAlsNotiz] = [$bis->beendetAb, $bis->austritt, $bis->kuendigung, $bis->kuendigungAlsNotiz];
        }

        // Beitrag: Summe der Zeilen, die am Beitragsstart laufen
        $laufend = array_values(array_filter($nachNummer, fn (Altsatz $s): bool => $s->beendetAb === null || $s->beendetAb > $beitragAb));
        if ($laufend !== []) {
            $zahlend = array_values(array_filter($laufend, fn (Altsatz $s): bool => $s->zahlweise !== 'befreit'));
            if ($zahlend === []) {
                $haupt->zahlweise = 'befreit';
                $haupt->zahlmerkmal = $laufend[0]->zahlmerkmal;
            } else {
                $unbekannt = array_filter($zahlend, fn (Altsatz $s): bool => $s->betrag === null);
                $haupt->betrag = $unbekannt === [] ? Betrag::euro(array_sum(array_map(fn (Altsatz $s): int => Betrag::cent((string) $s->betrag), $zahlend))) : null;
                // Konto und Mandat: wer per Lastschrift mit Mandat zahlt, sonst per Lastschrift mit IBAN, sonst die erste zahlende Zeile
                $zahler = self::erste($zahlend, fn (Altsatz $s): bool => $s->zahlweise === 'lastschrift' && $s->iban !== null && $s->mandatsreferenz !== null)
                    ?? self::erste($zahlend, fn (Altsatz $s): bool => $s->zahlweise === 'lastschrift' && $s->iban !== null)
                    ?? $zahlend[0];
                foreach (['zahlweise', 'zahlmerkmal', 'iban', 'bic', 'kontoinhaber', 'mandatsreferenz', 'mandatsdatum'] as $feld) {
                    $haupt->{$feld} = $zahler->{$feld};
                }
            }
        }

        // Fehlendes aus den übrigen Zeilen ergänzen
        foreach (['anrede', 'titel', 'briefanrede', 'anschrift', 'lieferantenNr'] as $feld) {
            foreach ($andere as $s) {
                $haupt->{$feld} ??= $s->{$feld};
            }
        }
        $hinweise = array_values(array_filter(array_map(fn (Altsatz $s): ?string => $s->hinweis === null ? null : "PersNr {$s->nummer}: {$s->hinweis}", $nachNummer)));
        $haupt->hinweis = $hinweise === [] ? null : implode("\n", $hinweise);

        $datum = fn (?string $d): string => $d === null ? '' : CarbonImmutable::parse($d)->format('d.m.Y');
        $nummern = implode(', ', array_map(fn (Altsatz $s): string => (string) $s->nummer, $nachNummer));
        $haupt->melden(Meldung::klaerung('zusammengefasst', "Gleiche Person mehrfach Mitglied (PersNr {$nummern}): eine Mitgliedschaft mit Nr. {$haupt->nummer}, Eintritt {$datum($haupt->eintritt)}"
            .($haupt->betrag !== null && $laufend !== [] ? ', Jahresbeitrag zusammen '.str_replace('.', ',', $haupt->betrag).' €' : '')
            .($haupt->mandatsreferenz !== null ? ", Mandat {$haupt->mandatsreferenz}" : '').'. Erkannt an Name und gleicher Anschrift, IBAN oder E-Mail'));
        foreach ($andere as $s) {
            $s->aufgegangenIn = $haupt->zeile;
            $entfaellt = $s->mandatsreferenz !== null && $s->mandatsreferenz !== $haupt->mandatsreferenz ? "; Mandat {$s->mandatsreferenz} entfällt" : '';
            $s->melden(Meldung::hinweis('aufgegangen', "Dieselbe Person wie Zeile {$haupt->zeile} (PersNr {$haupt->nummer}): in deren Mitgliedschaft aufgegangen{$entfaellt}"));
        }

        return $haupt;
    }

    /**
     * @param  list<Altsatz>  $saetze
     * @param  \Closure(Altsatz): bool  $bedingung
     */
    private static function erste(array $saetze, \Closure $bedingung): ?Altsatz
    {
        return array_find($saetze, fn (mixed $s): bool => $bedingung($s));
    }
}
