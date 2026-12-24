<?php

declare(strict_types=1);

namespace App\Partner;

use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\FolgezustaendeVorhanden;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Partner anlegen und ihre Merkmale pflegen (Fachkonzept 5.3, 5.4.1).
 *
 * Alle Änderungen laufen über die drei Grundoperationen aus 5.3:
 *
 *   fortschreiben()  ab Datum D gilt ein neuer Wert (Umzug, Namensänderung); vorher bleibt alles
 *   korrigieren()    ein Wert war falsch (Tippfehler); Kommentar ist Pflicht, der alte Wert steht im Protokoll
 *   beenden()        ab Datum D gilt nichts mehr (Telefonnummer entfällt); nicht für Pflichtgruppen (I1)
 *
 * Jede öffentliche Methode ist ein Vorgang: eine Transaktion mit Protokoll-Kontext, damit im
 * Änderungsprotokoll steht, wer was warum geändert hat. Rechte prüft die Oberfläche
 * (Recht „Mitglieder ändern“), so wie bei den Kassenbuch-Stammdaten.
 */
final class Partnerverwaltung
{
    /**
     * Eine natürliche Person anlegen, mit allem, was beim Erfassen schon bekannt ist.
     *
     * @param  array<string, mixed>  $name  Spalten von Merkmalsgruppe::Personenname; vorname und nachname sind Pflicht (prüft die Datenbank)
     * @param  array{art?: Anschriftenart, c_o?: ?string, strasse?: ?string, hausnummer?: ?string, adresszusatz?: ?string, plz?: ?string, ort: string, land?: string}|null  $anschrift
     * @return int die ID des neuen Partners
     */
    public function personAnlegen(
        string $ab,
        array $name,
        ?string $geburtsdatum = null,
        ?array $anschrift = null,
        ?string $email = null,
        ?string $telefon = null,
        Quelle $quelle = Quelle::Verwaltung,
        ?string $kommentar = null,
    ): int {
        return $this->anlegen(Partnertyp::Person, $ab, $name, $geburtsdatum, $anschrift, $email, $telefon, $quelle, $kommentar);
    }

    /**
     * Eine Organisation anlegen (Schule, Firma, Verein).
     *
     * @param  array<string, mixed>  $name  Spalten von Merkmalsgruppe::Organisationsname; name ist Pflicht (prüft die Datenbank)
     * @param  array{art?: Anschriftenart, c_o?: ?string, strasse?: ?string, hausnummer?: ?string, adresszusatz?: ?string, plz?: ?string, ort: string, land?: string}|null  $anschrift
     */
    public function organisationAnlegen(
        string $ab,
        array $name,
        ?array $anschrift = null,
        ?string $email = null,
        ?string $telefon = null,
        Quelle $quelle = Quelle::Verwaltung,
        ?string $kommentar = null,
    ): int {
        return $this->anlegen(Partnertyp::Organisation, $ab, $name, null, $anschrift, $email, $telefon, $quelle, $kommentar);
    }

    /**
     * Eine Familie anlegen (Ehepaar, Familie): ein Partner mit frei geführtem Namen, z. B. „Anna u. Ben Muster“,
     * ohne Geschlecht, Geburtsdatum und Rechtsform. Briefanrede „Sehr geehrte Familie …“ (18.11.2026).
     *
     * @param  array<string, mixed>  $name  Spalten von Merkmalsgruppe::Organisationsname; name ist Pflicht (prüft die Datenbank)
     * @param  array{art?: Anschriftenart, c_o?: ?string, strasse?: ?string, hausnummer?: ?string, adresszusatz?: ?string, plz?: ?string, ort: string, land?: string}|null  $anschrift
     */
    public function familieAnlegen(
        string $ab,
        array $name,
        ?array $anschrift = null,
        ?string $email = null,
        ?string $telefon = null,
        Quelle $quelle = Quelle::Verwaltung,
        ?string $kommentar = null,
    ): int {
        return $this->anlegen(Partnertyp::Familie, $ab, $name, null, $anschrift, $email, $telefon, $quelle, $kommentar);
    }

    /**
     * Weitere Anschrift hinzufügen. Je Art gilt an einem Tag höchstens eine Anschrift.
     *
     * @param  array<string, mixed>  $werte  Spalten von Merkmalsgruppe::Anschrift
     * @return int die ID des neuen Anschrift-Ankers
     */
    public function anschriftHinzufuegen(int $partnerId, Anschriftenart $art, string $ab, array $werte, ?string $kommentar = null): int
    {
        return $this->vorgang(Aenderungsart::Fortschreibung, 'Anschrift hinzufügen', $kommentar,
            fn (): int => $this->neueAnschrift($partnerId, $art, $ab, $werte));
    }

    /** @return int die ID des neuen E-Mail-Ankers */
    public function emailHinzufuegen(int $partnerId, string $ab, string $adresse, ?string $kommentar = null): int
    {
        return $this->vorgang(Aenderungsart::Fortschreibung, 'E-Mail-Adresse hinzufügen', $kommentar,
            fn (): int => $this->neueEmail($partnerId, $ab, $adresse));
    }

    /** @return int die ID des neuen Telefon-Ankers */
    public function telefonHinzufuegen(int $partnerId, string $ab, string $nummer, ?string $art = null, ?string $kommentar = null): int
    {
        return $this->vorgang(Aenderungsart::Fortschreibung, 'Telefonnummer hinzufügen', $kommentar,
            fn (): int => $this->neuesTelefon($partnerId, $ab, $nummer, $art));
    }

    /**
     * Grundoperation 1: ab einem Datum gilt ein neuer Wert. Nicht genannte Spalten behalten den
     * Wert, der an dem Tag galt. Gab es bisher keinen Zustand (z. B. Geburtsdatum nie erfasst),
     * beginnt die Reihe an diesem Tag. Liegt der Tag vor dem Beginn der Reihe, gelten die Werte
     * ihres ersten Zustands (rückwirkend vorverlegen).
     *
     * @param  int  $schluessel  Partner-ID (Name, Personendaten) bzw. ID des Ankers (Anschrift, E-Mail, Telefon)
     * @param  array<string, mixed>  $aenderungen
     *
     * @throws FolgezustaendeVorhanden wenn es spätere Zustände gibt und $folge null ist
     */
    public function fortschreiben(
        Merkmalsgruppe $gruppe,
        int $schluessel,
        string $ab,
        array $aenderungen,
        ?Folgezustaende $folge = null,
        ?string $kommentar = null,
    ): void {
        $this->nurBekannteSpalten($gruppe, $aenderungen);

        $this->vorgang(Aenderungsart::Fortschreibung, $gruppe->bezeichnung().' ändern', $kommentar, function () use ($gruppe, $schluessel, $ab, $aenderungen, $folge): void {
            $reihe = $this->reihe($gruppe, $schluessel);
            // Rückwirkend vor dem bisherigen Beginn (z. B. Name schon früher bekannt): Grundlage
            // ist der erste spätere Zustand; bleiben die Werte gleich, beginnt er einfach früher.
            $bisher = $reihe->amOderDanach($ab);
            if ($bisher === null && $gruppe->pflicht()) {
                throw new PartnerNichtMoeglich("{$gruppe->bezeichnung()}: Ab {$ab} gibt es diesen Partner nicht.");
            }

            $werte = [];
            foreach ($gruppe->spalten() as $spalte) {
                $werte[$spalte] = array_key_exists($spalte, $aenderungen) ? $aenderungen[$spalte] : $bisher?->{$spalte};
            }
            $reihe->fortschreiben($ab, $this->bereinigt($werte), $folge);
        });
    }

    /**
     * Grundoperation 2: Ein gespeicherter Wert war falsch. Die Gültigkeit bleibt, nur der Inhalt
     * wird berichtigt. Der alte Wert steht im Änderungsprotokoll; ein Kommentar ist Pflicht (G10).
     *
     * @param  int  $zustandId  ID der Zeile in der Zustandstabelle
     * @param  array<string, mixed>  $aenderungen
     */
    public function korrigieren(Merkmalsgruppe $gruppe, int $zustandId, array $aenderungen, string $kommentar): void
    {
        $this->nurBekannteSpalten($gruppe, $aenderungen);
        if ($aenderungen === []) {
            return;
        }

        $this->vorgang(Aenderungsart::Korrektur, $gruppe->bezeichnung().' korrigieren', $kommentar, function () use ($gruppe, $zustandId, $aenderungen): void {
            $werte = $this->bereinigt($aenderungen);
            $setzen = implode(', ', array_map(fn (string $s): string => "{$s} = ?", array_keys($werte)));
            $anzahl = DB::update("update {$gruppe->tabelle()} set {$setzen} where id = ?", [...array_values($werte), $zustandId]);
            if ($anzahl !== 1) {
                throw new PartnerNichtMoeglich("{$gruppe->bezeichnung()}: Diesen Eintrag gibt es nicht.");
            }
        });
    }

    /**
     * Grundoperation 3: Ab dem Datum gilt nichts mehr (Telefonnummer abgemeldet, Rechnungsanschrift
     * entfällt). Der Verlauf bleibt. Name kann nicht enden, solange es den Partner gibt (I1).
     */
    public function beenden(Merkmalsgruppe $gruppe, int $schluessel, string $ab, ?string $kommentar = null): void
    {
        if ($gruppe->pflicht()) {
            throw new PartnerNichtMoeglich("{$gruppe->bezeichnung()} ist Pflicht und kann nicht enden; ändern geht jederzeit.");
        }

        $this->vorgang(Aenderungsart::Beendigung, $gruppe->bezeichnung().' beenden', $kommentar,
            fn () => $this->reihe($gruppe, $schluessel)->beenden($ab));
    }

    /**
     * @param  array<string, mixed>  $name
     * @param  array<string, mixed>|null  $anschrift
     */
    private function anlegen(
        Partnertyp $typ,
        string $ab,
        array $name,
        ?string $geburtsdatum,
        ?array $anschrift,
        ?string $email,
        ?string $telefon,
        Quelle $quelle,
        ?string $kommentar,
    ): int {
        $namensgruppe = $typ->namensgruppe();
        $this->nurBekannteSpalten($namensgruppe, $name);
        $art = $quelle === Quelle::Import ? Aenderungsart::Import : Aenderungsart::Ersterfassung;

        return $this->vorgang($art, $typ->bezeichnung().' anlegen', $kommentar, function () use ($typ, $namensgruppe, $ab, $name, $geburtsdatum, $anschrift, $email, $telefon): int {
            $id = (int) DB::selectOne('insert into partner (typ) values (?) returning id', [$typ->value])->id;

            $this->reihe($namensgruppe, $id)->fortschreiben($ab, $this->bereinigt($name));
            if ($geburtsdatum !== null) {
                $this->reihe(Merkmalsgruppe::Personendaten, $id)->fortschreiben($ab, ['geburtsdatum' => $geburtsdatum, 'sterbedatum' => null]);
            }
            if ($anschrift !== null) {
                $art = $anschrift['art'] ?? ($typ === Partnertyp::Organisation ? Anschriftenart::Postanschrift : Anschriftenart::Wohnanschrift);
                unset($anschrift['art']);
                $this->neueAnschrift($id, $art, $ab, $anschrift);
            }
            if ($email !== null && trim($email) !== '') {
                $this->neueEmail($id, $ab, $email);
            }
            if ($telefon !== null && trim($telefon) !== '') {
                $this->neuesTelefon($id, $ab, $telefon, null);
            }

            return $id;
        }, $quelle);
    }

    /** @param  array<string, mixed>  $werte */
    private function neueAnschrift(int $partnerId, Anschriftenart $art, string $ab, array $werte): int
    {
        $this->nurBekannteSpalten(Merkmalsgruppe::Anschrift, $werte);

        // Je Art höchstens eine Anschrift zur selben Zeit: Wer umzieht, schreibt die bestehende fort.
        $belegt = DB::scalar(
            'select exists (select 1 from anschrift a join anschrift_zustand z on z.anschrift_id = a.id
                             where a.partner_id = ? and a.art = ? and z.gueltig && daterange(?::date, null))',
            [$partnerId, $art->value, $ab],
        );
        if ($belegt) {
            throw new PartnerNichtMoeglich("Es gibt ab {$ab} schon eine {$art->bezeichnung()}. Für einen Umzug die bestehende ändern.");
        }

        $id = (int) DB::selectOne('insert into anschrift (partner_id, art) values (?, ?) returning id', [$partnerId, $art->value])->id;
        $werte['land'] = strtoupper(trim((string) ($werte['land'] ?? 'DE'))) ?: 'DE';
        $this->reihe(Merkmalsgruppe::Anschrift, $id)->fortschreiben($ab, $this->bereinigt($werte));

        return $id;
    }

    private function neueEmail(int $partnerId, string $ab, string $adresse): int
    {
        $id = (int) DB::selectOne('insert into email_adresse (partner_id) values (?) returning id', [$partnerId])->id;
        $this->reihe(Merkmalsgruppe::Email, $id)->fortschreiben($ab, ['adresse' => trim($adresse)]);

        return $id;
    }

    private function neuesTelefon(int $partnerId, string $ab, string $nummer, ?string $art): int
    {
        $id = (int) DB::selectOne('insert into telefonnummer (partner_id) values (?) returning id', [$partnerId])->id;
        $this->reihe(Merkmalsgruppe::Telefon, $id)->fortschreiben($ab, ['nummer' => trim($nummer), 'art' => $art]);

        return $id;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $arbeit
     * @return T
     */
    private function vorgang(Aenderungsart $art, string $vorgang, ?string $kommentar, callable $arbeit, Quelle $quelle = Quelle::Verwaltung): mixed
    {
        return DB::transaction(function () use ($art, $vorgang, $kommentar, $arbeit, $quelle): mixed {
            Kontext::vorgang($art, $quelle, $vorgang, kommentar: $kommentar);

            return $arbeit();
        });
    }

    private function reihe(Merkmalsgruppe $gruppe, int $schluessel): Zeitreihe
    {
        return new Zeitreihe($gruppe->tabelle(), [$gruppe->schluesselspalte() => $schluessel]);
    }

    /**
     * Leere Texte werden zu NULL, Texte ohne Rand-Leerzeichen gespeichert.
     *
     * @param  array<string, mixed>  $werte
     * @return array<string, mixed>
     */
    private function bereinigt(array $werte): array
    {
        return array_map(function (mixed $wert): mixed {
            if (! is_string($wert)) {
                return $wert;
            }
            $wert = trim($wert);

            return $wert === '' ? null : $wert;
        }, $werte);
    }

    /** @param  array<string, mixed>  $werte */
    private function nurBekannteSpalten(Merkmalsgruppe $gruppe, array $werte): void
    {
        $unbekannt = array_diff(array_keys($werte), $gruppe->spalten());
        if ($unbekannt !== []) {
            throw new \InvalidArgumentException("{$gruppe->bezeichnung()}: unbekannte Felder ".implode(', ', $unbekannt));
        }
    }
}
