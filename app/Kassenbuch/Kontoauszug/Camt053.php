<?php

declare(strict_types=1);

namespace App\Kassenbuch\Kontoauszug;

use App\Kassenbuch\Betrag;

/**
 * Liest Kontoauszüge im Format camt.053 (ISO 20022, „Bank to Customer Statement“), wie das
 * Online-Banking sie als Datei liefert (Fachkonzept 10.7, Vorgabe CAMT.053 laut 5.12).
 *
 * Seit 20.11.2026 auch camt.052 („Bank to Customer Account Report“, Umsatzabfrage): Manche Banken bieten im
 * Online-Banking nur diese Datei an. Aufbau wie camt.053, nur heißt der Block <Rpt> unter
 * <BkToCstmrAcctRpt> statt <Stmt> unter <BkToCstmrStmt>. Übernommen werden auch hier nur gebuchte Posten (BOOK);
 * vorgemerkte zählen nur. Ein späterer camt.053 über denselben Zeitraum legt nichts doppelt an (Bankreferenz
 * bzw. Fingerabdruck des Postens), und ein Tagesbericht ohne Schlusssaldo (nur ITBD) wird nicht auf
 * Vollständigkeit geprüft.
 *
 * Die Versionen 001.02 bis 001.13 unterscheiden sich für unsere Zwecke kaum; darum liest der
 * Leser über den Elementnamen ohne Namensraum und kennt die paar Stellen, an denen neuere
 * Versionen eine Ebene einziehen (Status als <Sts><Cd>, Namen unter <Pty>).
 *
 * Übernommen wird ein Posten (Ntry) als ein Kontoumsatz, so wie er auf dem Auszug steht. Eine
 * Sammelgutschrift mit vielen Einzelzahlungen bleibt ein Umsatz; aufgeteilt wird beim Buchen.
 *
 * Sicherheit: Die Datei kommt von außen. DOCTYPE-Angaben werden abgelehnt (keine Entitäten,
 * nichts wird nachgeladen), Beträge werden als Text gelesen und geprüft, nie als float.
 */
final class Camt053
{
    /** Platzhalter, den Banken statt einer fehlenden Referenz eintragen. */
    private const array KEINE_ANGABE = ['', 'NOTPROVIDED', 'NONREF'];

    /** Größter Betrag, den der Datentyp betrag (numeric(14,2)) fasst, in Cent */
    private const int HOECHSTER_CENT = 99_999_999_999_999;

    /**
     * @return list<Auszug>
     *
     * @throws AuszugUngueltig wenn die Datei kein lesbarer camt.053-Auszug ist
     */
    public function lesen(string $xml): array
    {
        if (preg_match('/<!DOCTYPE/i', $xml) === 1) {
            throw new AuszugUngueltig('Die Datei enthält eine DOCTYPE-Angabe; das kommt in Kontoauszügen nicht vor.');
        }
        $dom = new \DOMDocument;
        $vorher = libxml_use_internal_errors(true);
        try {
            $gelesen = $xml !== '' && $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($vorher);
        }
        if (! $gelesen || $dom->documentElement === null) {
            throw new AuszugUngueltig('Die Datei ist kein gültiges XML.');
        }
        // Die Textsuche oben sieht eine DOCTYPE-Angabe in UTF-16 nicht; libxml liest sie trotzdem (Fuzzing 30.11.2026, F6)
        if ($dom->doctype !== null) {
            throw new AuszugUngueltig('Die Datei enthält eine DOCTYPE-Angabe; das kommt in Kontoauszügen nicht vor.');
        }
        $namensraum = (string) $dom->documentElement->namespaceURI;
        $bloecke = match (true) {
            str_contains($namensraum, 'camt.053') => 'BkToCstmrStmt/Stmt',
            str_contains($namensraum, 'camt.052') => 'BkToCstmrAcctRpt/Rpt',
            default => throw new AuszugUngueltig('Die Datei ist kein Kontoauszug im Format camt.053 oder camt.052'
                .($namensraum === '' ? '.' : ' (gefunden: '.$namensraum.').')),
        };

        $xpath = new \DOMXPath($dom);
        $auszuege = [];
        foreach ($this->knoten($xpath, $dom->documentElement, $bloecke) as $stmt) {
            $auszuege[] = $this->auszug($xpath, $stmt);
        }
        if ($auszuege === []) {
            throw new AuszugUngueltig('Die Datei enthält keinen Kontoauszug.');
        }

        return $auszuege;
    }

    private function auszug(\DOMXPath $xpath, \DOMNode $stmt): Auszug
    {
        $iban = $this->iban($this->text($xpath, $stmt, 'Acct/Id/IBAN'));
        if ($iban === null) {
            throw new AuszugUngueltig('Im Auszug fehlt die IBAN des Kontos.');
        }
        $waehrung = $this->text($xpath, $stmt, 'Acct/Ccy');
        if ($waehrung !== null && $waehrung !== 'EUR') {
            throw new AuszugUngueltig("Das Konto {$iban} wird in {$waehrung} geführt; Fundus kennt nur Euro.");
        }

        $posten = [];
        $vorgemerkt = 0;
        $ohneBetrag = 0;
        $vorkommen = [];
        foreach ($this->knoten($xpath, $stmt, 'Ntry') as $ntry) {
            $status = $this->text($xpath, $ntry, 'Sts/Cd') ?? $this->text($xpath, $ntry, 'Sts');
            if ($status !== 'BOOK') {
                $vorgemerkt++;

                continue;
            }
            $einer = $this->posten($xpath, $ntry, $iban, $vorkommen);
            // Manche Banken buchen Hinweise über 0,00 € (Rechnungsabschluss ohne Entgelt). Ein Kontoumsatz ist nie 0
            // (CHECK in der Datenbank); früher scheiterte daran die ganze Datei mit einem Datenbankfehler (Fuzzing 30.11.2026, F4)
            if (Betrag::cent($einer->betrag) === 0) {
                $ohneBetrag++;

                continue;
            }
            $posten[] = $einer;
        }

        // Ohne Zeitraum und ohne Posten bleibt der Tag der Salden: So liefert die Sparkasse den Umsatzbericht (camt.052) für
        // ein Konto, auf dem im abgefragten Zeitraum nichts gebucht wurde (Bankabruf, Machbarkeitstest 8.12.2026). Das ist ein
        // leerer Auszug, kein Fehler; eingelesen wird daraus nichts.
        $tage = array_map(fn (Posten $p): string => $p->buchungstag, $posten);
        if ($tage === []) {
            $tage = array_values(array_filter(array_map(
                fn (\DOMNode $dt): ?string => $this->datum(trim((string) $dt->textContent)),
                [...$this->knoten($xpath, $stmt, 'Bal/Dt/Dt'), ...$this->knoten($xpath, $stmt, 'Bal/Dt/DtTm')],
            )));
        }
        $von = $this->datum($this->text($xpath, $stmt, 'FrToDt/FrDtTm')) ?? ($tage === [] ? null : min($tage));
        $bis = $this->datum($this->text($xpath, $stmt, 'FrToDt/ToDtTm')) ?? ($tage === [] ? null : max($tage));
        if ($von === null || $bis === null) {
            throw new AuszugUngueltig("Der Auszug für {$iban} nennt keinen Zeitraum und enthält keine Umsätze.");
        }

        return new Auszug(
            iban: $iban,
            kennung: $this->text($xpath, $stmt, 'Id'),
            auszugsnummer: $this->text($xpath, $stmt, 'ElctrncSeqNb') ?? $this->text($xpath, $stmt, 'LglSeqNb'),
            von: min($von, $bis),
            bis: max($von, $bis),
            anfangssaldo: $this->saldo($xpath, $stmt, ['OPBD', 'PRCD']),
            endsaldo: $this->saldo($xpath, $stmt, ['CLBD']),
            posten: $posten,
            vorgemerkt: $vorgemerkt,
            ohneBetrag: $ohneBetrag,
        );
    }

    /** @param  array<string, int>  $vorkommen  zählt gleiche Fingerabdrücke innerhalb des Auszugs */
    private function posten(\DOMXPath $xpath, \DOMNode $ntry, string $eigeneIban, array &$vorkommen): Posten
    {
        $betrag = $this->betrag($xpath, $ntry);
        $buchungstag = $this->datum($this->text($xpath, $ntry, 'BookgDt/Dt') ?? $this->text($xpath, $ntry, 'BookgDt/DtTm'));
        if ($buchungstag === null) {
            throw new AuszugUngueltig('Ein Umsatz über '.$betrag.' € hat keinen Buchungstag.');
        }
        $wertstellung = $this->datum($this->text($xpath, $ntry, 'ValDt/Dt') ?? $this->text($xpath, $ntry, 'ValDt/DtTm'));

        // Gegenpartei und Verwendungszweck nur, wenn der Posten genau eine Zahlung ist; bei einer
        // Sammelbuchung beschreibt der Zusatztext der Bank den Posten besser.
        $einzeln = $this->knoten($xpath, $ntry, 'NtryDtls/TxDtls');
        $tx = count($einzeln) === 1 ? $einzeln[0] : null;
        [$name, $iban] = $tx === null ? [null, null] : $this->gegenpartei($xpath, $tx, $eigeneIban, str_starts_with($betrag, '-'));
        $zweck = $tx === null ? null : $this->zweck($xpath, $tx);
        $zweck ??= $this->text($xpath, $ntry, 'AddtlNtryInf');

        $referenz = $this->referenz($this->text($xpath, $ntry, 'AcctSvcrRef'))
            ?? ($tx === null ? null : $this->referenz($this->text($xpath, $tx, 'Refs/AcctSvcrRef')));
        $endeZuEnde = $tx === null ? null : $this->referenz($this->text($xpath, $tx, 'Refs/EndToEndId'));

        // Bankreferenz ist je Konto eindeutig. Fehlt sie, erkennt Fundus den Posten an seinem
        // Inhalt; gleiche Posten im selben Auszug werden mitgezählt, damit beide ankommen.
        if ($referenz !== null) {
            $schluessel = 'ref:'.$referenz;
        } else {
            $abdruck = hash('sha256', implode("\x1F", [$buchungstag, $betrag, $iban ?? '', $zweck ?? '', $endeZuEnde ?? '']));
            $vorkommen[$abdruck] = ($vorkommen[$abdruck] ?? 0) + 1;
            $schluessel = 'inhalt:'.$abdruck.'#'.$vorkommen[$abdruck];
        }

        // Rücklastschrift (8.4): Grund der Bank; die Ende-zu-Ende-Referenz ist die der ursprünglichen Lastschrift
        $grund = $tx === null ? null : $this->text($xpath, $tx, 'RtrInf/Rsn/Cd');
        $grund = $grund !== null && preg_match('/^[A-Z0-9]{4}$/', $grund) === 1 ? $grund : null;

        return new Posten($buchungstag, $wertstellung, $betrag, $name, $iban, $zweck, $referenz ?? $endeZuEnde, $schluessel, $endeZuEnde, $grund,
            $this->gebuehr($xpath, $tx) ?? $this->gebuehr($xpath, $ntry) ?? ($tx === null ? null : $this->gebuehrAusDifferenz($xpath, $tx, $betrag)));
    }

    /**
     * Entgelt der Bank am Posten: die Summe, sonst die Einzelentgelte, in alten Versionen direkt unter Chrgs.
     * Nur ein Vorschlag (8.4), darum wird Unlesbares übergangen statt den Auszug abzulehnen.
     */
    private function gebuehr(\DOMXPath $xpath, ?\DOMNode $knoten): ?string
    {
        if ($knoten === null) {
            return null;
        }
        foreach (['Chrgs/TtlChrgsAndTaxAmt', 'Chrgs/Rcrd/Amt', 'Chrgs/Amt'] as $pfad) {
            $cent = 0;
            foreach ($this->knoten($xpath, $knoten, $pfad) as $amt) {
                $text = trim((string) $amt->textContent);
                $eltern = $amt->parentNode;
                if (preg_match('/^\d{1,12}(\.\d{1,2})?$/', $text) === 1 && in_array($amt->getAttribute('Ccy'), ['', 'EUR'], true)
                    && ($eltern === null || $this->text($xpath, $eltern, 'CdtDbtInd') !== 'CRDT')) {
                    $cent += Betrag::cent(Betrag::pruefen($text));
                }
            }
            // Mehr als die Spalte fasst (numeric(14,2)) ist kein Entgelt, sondern eine kaputte Datei (Fuzzing 30.11.2026, F7)
            if ($cent > 0 && $cent <= self::HOECHSTER_CENT) {
                return Betrag::euro($cent);
            }
        }

        return null;
    }

    /**
     * Rückfall ohne Chrgs (10.12.2026): Manche Banken nennen nur den ursprünglichen Betrag der Zahlung
     * (AmtDtls/InstdAmt). Bucht die Bank mehr ab, ist der Unterschied ihr Entgelt, etwa 25,00 € Beitrag und
     * 27,13 € Rückbuchung. Nur bei Abbuchungen in Euro; bei Gutschriften ist ein Unterschied kein sicheres Entgelt.
     */
    private function gebuehrAusDifferenz(\DOMXPath $xpath, \DOMNode $tx, string $betrag): ?string
    {
        $amt = $this->knoten($xpath, $tx, 'AmtDtls/InstdAmt/Amt')[0] ?? null;
        if (! str_starts_with($betrag, '-') || $amt === null || ! in_array($amt->getAttribute('Ccy'), ['', 'EUR'], true)) {
            return null;
        }
        $text = trim((string) $amt->textContent);
        if (preg_match('/^\d{1,12}(\.\d{1,2})?$/', $text) !== 1) {
            return null;
        }
        $differenz = abs(Betrag::cent($betrag)) - Betrag::cent(Betrag::pruefen($text));

        return $differenz > 0 ? Betrag::euro($differenz) : null;
    }

    private function betrag(\DOMXPath $xpath, \DOMNode $knoten): string
    {
        $amt = $this->knoten($xpath, $knoten, 'Amt')[0] ?? null;
        if ($amt === null) {
            throw new AuszugUngueltig('Im Auszug fehlt ein Betrag.');
        }
        $text = trim((string) $amt->textContent);
        if (preg_match('/^\d{1,12}(\.\d{1,2})?$/', $text) !== 1) {
            throw new AuszugUngueltig("Unlesbarer Betrag „{$text}“ im Auszug.");
        }
        $waehrung = $amt->getAttribute('Ccy');
        if ($waehrung !== '' && $waehrung !== 'EUR') {
            throw new AuszugUngueltig("Ein Betrag ist in {$waehrung} angegeben; Fundus kennt nur Euro.");
        }
        $richtung = $this->text($xpath, $knoten, 'CdtDbtInd');

        return match ($richtung) {
            'CRDT' => Betrag::pruefen($text),
            'DBIT' => Betrag::pruefen('-'.$text),
            default => throw new AuszugUngueltig("Unbekannte Richtung „{$richtung}“ bei einem Betrag."),
        };
    }

    /**
     * Die andere Seite der Zahlung. Bei einer Rücklastschrift behält die Bank die Rollen der
     * ursprünglichen Lastschrift bei (Zahler = Mitglied, obwohl Geld abgeht); darum gilt zuerst
     * „die Partei, deren IBAN nicht unsere ist“, erst dann die Richtung.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function gegenpartei(\DOMXPath $xpath, \DOMNode $tx, string $eigeneIban, bool $abgang): array
    {
        $parteien = [];
        foreach (['Dbtr', 'Cdtr'] as $rolle) {
            $name = $this->text($xpath, $tx, "RltdPties/{$rolle}/Nm") ?? $this->text($xpath, $tx, "RltdPties/{$rolle}/Pty/Nm");
            $iban = $this->iban($this->text($xpath, $tx, "RltdPties/{$rolle}Acct/Id/IBAN"));
            $parteien[$rolle] = [$name, $iban];
        }
        $fremd = array_filter($parteien, fn (array $p): bool => $p[1] !== null && $p[1] !== $eigeneIban);
        if (count($fremd) === 1) {
            return array_values($fremd)[0];
        }

        return $parteien[$abgang ? 'Cdtr' : 'Dbtr'];
    }

    private function zweck(\DOMXPath $xpath, \DOMNode $tx): ?string
    {
        $teile = array_map(fn (\DOMNode $k): string => trim((string) $k->textContent), $this->knoten($xpath, $tx, 'RmtInf/Ustrd'));
        $teile = array_filter($teile, fn (string $t): bool => $t !== '');
        if ($teile === []) {
            $teile = array_filter([$this->text($xpath, $tx, 'RmtInf/Strd/CdtrRefInf/Ref')]);
        }

        return $teile === [] ? null : implode(' ', $teile);
    }

    /** @param  list<string>  $arten */
    private function saldo(\DOMXPath $xpath, \DOMNode $stmt, array $arten): ?string
    {
        foreach ($this->knoten($xpath, $stmt, 'Bal') as $bal) {
            $art = $this->text($xpath, $bal, 'Tp/CdOrPrtry/Cd');
            if (in_array($art, $arten, true)) {
                return $this->betrag($xpath, $bal);
            }
        }

        return null;
    }

    private function referenz(?string $wert): ?string
    {
        return $wert === null || in_array(strtoupper($wert), self::KEINE_ANGABE, true) ? null : $wert;
    }

    private function iban(?string $wert): ?string
    {
        $iban = $wert === null ? '' : strtoupper(str_replace(' ', '', $wert));

        return preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban) === 1 ? $iban : null;
    }

    /** Erste zehn Zeichen eines Datums oder Zeitstempels („2027-02-14T00:00:00+01:00“). */
    private function datum(?string $wert): ?string
    {
        $tag = $wert === null ? '' : substr($wert, 0, 10);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $tag) === 1 && checkdate((int) substr($tag, 5, 2), (int) substr($tag, 8, 2), (int) substr($tag, 0, 4))
            ? $tag : null;
    }

    private function text(\DOMXPath $xpath, \DOMNode $kontext, string $pfad): ?string
    {
        $knoten = $this->knoten($xpath, $kontext, $pfad)[0] ?? null;
        $text = $knoten === null ? '' : trim(preg_replace('/\s+/u', ' ', (string) $knoten->textContent) ?? '');

        return $text === '' ? null : $text;
    }

    /**
     * Kindpfad ohne Namensraum: "Acct/Id/IBAN" findet die Elemente unabhängig von der camt-Version.
     *
     * @return list<\DOMElement>
     */
    private function knoten(\DOMXPath $xpath, \DOMNode $kontext, string $pfad): array
    {
        $ausdruck = '.'.implode('', array_map(fn (string $name): string => "/*[local-name()='{$name}']", explode('/', $pfad)));
        $treffer = $xpath->query($ausdruck, $kontext);

        $elemente = [];
        foreach ($treffer === false ? [] : $treffer as $knoten) {
            if ($knoten instanceof \DOMElement) {
                $elemente[] = $knoten;
            }
        }

        return $elemente;
    }
}
