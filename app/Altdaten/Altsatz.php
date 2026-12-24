<?php

declare(strict_types=1);

namespace App\Altdaten;

/**
 * Eine Zeile des Altsystem-Exports, bereinigt und in Fundus-Begriffen (Fachkonzept 6.5).
 *
 * Entsteht in Zeilenpruefung, ohne Datenbank. Die Übernahme legt daraus Partner, Mitgliedschaft,
 * Bankverbindung, Mandat und Beitragsvereinbarung an. Fehlt etwas, steht es als null da und die
 * Meldungen sagen, warum.
 */
final class Altsatz
{
    /** @var list<Meldung> */
    public array $meldungen = [];

    public ?int $nummer = null;

    /**
     * 'person', 'organisation' oder 'familie'. Familien- und Paareinträge werden eine Person mit dem Vornamen
     * 1:1 aus dem Altsystem („Renate & Wolf“, 21.1 Nr. 54); nur ohne Vorname bleibt es eine Familie (19.11.2026)
     */
    public string $typ = 'person';

    public ?string $anrede = null;

    public ?string $titel = null;

    public ?string $vorname = null;

    /** Nachname bei Personen, Name bei Organisationen */
    public string $name = '';

    public ?string $briefanrede = null;

    /** @var array{strasse: ?string, hausnummer: ?string, plz: ?string, ort: string, land: string}|null */
    public ?array $anschrift = null;

    /** @var list<string> */
    public array $emails = [];

    public ?string $lieferantenNr = null;

    public ?string $kontoinhaber = null;

    /** Wie im Export, für den Prüfbericht */
    public ?string $zahlmerkmal = null;

    /** lastschrift, ueberweisung, bar oder befreit; null = unbekannt */
    public ?string $zahlweise = null;

    public ?string $iban = null;

    public ?string $bic = null;

    public ?string $mandatsreferenz = null;

    public ?string $mandatsdatum = null;

    /** Mandatsreferenz aus dem Altsystem, die schon eine frühere Zeile hat: Das Mandat bekommt eine neue Referenz */
    public ?string $doppelteReferenz = null;

    /** Zeile, in der die doppelte Referenz zuerst steht (für die Meldung referenz_neu) */
    public ?int $doppelteReferenzZeile = null;

    /** Jahresbetrag als Text mit Punkt („60.00“); null = keiner oder nicht eindeutig */
    public ?string $betrag = null;

    public ?string $eintritt = null;

    /** Eingang der Kündigung (nur wenn das Datum vor dem Austritt liegt) */
    public ?string $kuendigung = null;

    /**
     * Kündigungsdatum aus dem Altsystem, das nicht als Eingang taugt (liegt nicht vor dem Austritt oder ist
     * unlesbar). Es ist mal der Eingang, mal der Tag der Erfassung (20.11.2026) und kommt als Notiz an
     * den Partner, damit es nachvollziehbar bleibt. Als Text, wie er in der Notiz stehen soll.
     */
    public ?string $kuendigungAlsNotiz = null;

    /** Freitext „Hinweis“ aus dem Altsystem, wird Notiz am Partner (Fachkonzept 6.5) */
    public ?string $hinweis = null;

    /** „Austritt“ wie im Export (für die Gegenprobe der Annahme zum letzten Tag) */
    public ?string $austritt = null;

    /** erster Tag ohne Mitgliedschaft (aus „Austritt“ je nach Einstellung) */
    public ?string $beendetAb = null;

    /** Dieselbe Person wie diese Zeile, in deren Mitgliedschaft diese aufgeht (Dubletten); sie wird nicht angelegt */
    public ?int $aufgegangenIn = null;

    /** Zeile, deren Partner diese Mitgliedschaft bekommt (dieselbe Person, aber ein getrennter Zeitraum; Dubletten) */
    public ?int $partnerVon = null;

    /**
     * Die zusammengefassten Zeilen dieser Mitgliedschaft (mit dieser), für Notiz und Mitteilung; leer = keine Dublette
     *
     * @var list<array{nummer: int, eintritt: string, austritt: ?string, betrag: ?string, mandatsreferenz: ?string}>
     */
    public array $zusammengefasst = [];

    /** @var list<int> alle PersNr derselben Person (nur an der Zeile, die den Partner anlegt) */
    public array $nummernDerPerson = [];

    /** Lastschrift mit IBAN, aber ohne Mandatsreferenz: Fundus hat das Mandat mit neuer Referenz ergänzt (21.11.2026) */
    public bool $mandatErgaenzt = false;

    public function __construct(public readonly int $zeile) {}

    public function melden(Meldung $meldung): void
    {
        $this->meldungen[] = $meldung;
    }

    public function hatFehler(): bool
    {
        return array_any($this->meldungen, fn (Meldung $m): bool => $m->stufe === Meldung::FEHLER);
    }

    /** „Vorname Nachname“ bzw. Organisationsname, für Meldungen und als Kontoinhaber */
    public function anzeigename(): string
    {
        return trim(($this->vorname !== null ? $this->vorname.' ' : '').$this->name);
    }
}
