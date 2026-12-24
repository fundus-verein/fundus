<?php

declare(strict_types=1);

namespace App\Protokoll;

use App\Partner\Darstellung;
use App\Support\Anzeige;

/**
 * Feldkatalog des Änderungsprotokolls (Fachkonzept 5.3, 8.12.2026):
 * Wie eine Spalte heißt, welche Spalten Lesern nichts sagen, und wie Codes, Beträge und Zeiträume aussehen.
 *
 * Vorher stand dort der Spaltenname mit abgeschnittenem „_id“ und der rohe Wert: „Sepa mandat: 3012“,
 * „Beendigungsgrund: kuendigung“, „Jahresbetrag: 24“. ProtokollfelderTest prüft gegen das Schema, dass jede Spalte
 * einer Tabelle im Verlauf des Partners hier eine Bezeichnung hat und jeder Code aus einer CHECK-Liste übersetzt
 * ist. Verweise auf andere Tabellen löst Protokollbezuege auf.
 */
final class Protokollfelder
{
    /** Spalten ohne Aussage für Leser, in jeder Tabelle: technischer Schlüssel und Anlagezeit (steht schon in „Wann“) */
    public const array TECHNISCH = ['id', 'angelegt_am'];

    /** Spalten, die nie erscheinen: Suchhilfen, Hashes, Inhalte, die nur verschlüsselt vorliegen (TOMs) */
    public const array AUSGEBLENDET = ['iban_suchwert', 'gegenpartei_iban_suchwert', 'code_hash', 'angaben'];

    /** Spalten, deren Inhalt nicht angezeigt wird, auch nicht für Berechtigte; es steht nur, dass sie sich ändern */
    private const string GEHEIM = '/passw|token|secret|recovery|iban|suchwert|verschluesselt|kennwort/i';

    /** @var array<string, string> Spalte => Bezeichnung */
    public const array FELDER = [
        'gueltig' => 'Gilt',
        'abgelehnt_grund' => 'Ablehnungsgrund',
        'ablehnungsgrund' => 'Ablehnungsgrund',
        'adresse' => 'Adresse',
        'adresszusatz' => 'Adresszusatz',
        'amt_id' => 'Amt',
        'amtszeit_bis' => 'Amtszeit bis',
        'angaben' => 'Angaben',
        'angelegt_von' => 'Angelegt von',
        'anrede' => 'Anrede',
        'anschrift_id' => 'Anschrift',
        'art' => 'Art',
        'aufgehoben_am' => 'Aufgehoben am',
        'aufgehoben_von' => 'Aufgehoben von',
        'aufhebungsgrund' => 'Aufhebungsgrund',
        'ausgestellt_am' => 'Ausgestellt am',
        'ausgestellt_von' => 'Ausgestellt von',
        'auslagenantrag_id' => 'Auslagenantrag',
        'bankverbindung_id' => 'Bankverbindung',
        'beantragt_am' => 'Beantragt am',
        'beantragt_von' => 'Beantragt von',
        'beendigungsgrund' => 'Beendigungsgrund',
        'befreiungsgrund' => 'Befreiungsgrund',
        'begruendung' => 'Begründung',
        'beitragsart_id' => 'Beitragsart',
        'beitragsjahr' => 'Beitragsjahr',
        'beitragslauf_id' => 'Beitragslauf',
        'beitragsvereinbarung_id' => 'Beitragsvereinbarung',
        'bemerkung' => 'Bemerkung',
        'berufung_offen' => 'Berufung offen',
        'beschluss_id' => 'Beschluss',
        'beschreibung' => 'Beschreibung',
        'bestaetigt_am' => 'Bestätigt am',
        'betrag' => 'Betrag',
        'betroffenenanfrage_id' => 'Betroffenenanfrage',
        'bezeichnung' => 'Bezeichnung',
        'bezug' => 'Anlass',
        'bic' => 'BIC',
        'bisherige_mandatsreferenz' => 'Bisherige Mandatsreferenz',
        'briefanrede' => 'Briefanrede',
        'buchung_zeile_id' => 'Buchung',
        'c_o' => 'c/o',
        'datum' => 'Datum',
        'dokument_id' => 'Dokument',
        'eingang_am' => 'Eingang am',
        'eingegangen_am' => 'Eingegangen am',
        'einwilligungszweck' => 'Zweck',
        'email_adresse_id' => 'E-Mail-Adresse',
        'ende_grund' => 'Grund des Endes',
        'entscheidung' => 'Entscheidung',
        'entscheidung_bemerkung' => 'Bemerkung zur Entscheidung',
        'entschieden_am' => 'Entschieden am',
        'entschieden_von' => 'Entschieden von',
        'entstehungsgrund' => 'Entstanden durch',
        'erfasst_am' => 'Erfasst am',
        'erfasst_von' => 'Erfasst von',
        'erledigt_am' => 'Erledigt am',
        'erledigt_von' => 'Erledigt von',
        'erstellt_am' => 'Erstellt am',
        'erstellt_von' => 'Erstellt von',
        'erteilt' => 'Erteilt',
        'erteilt_am' => 'Erteilt am',
        'erteilungsweg' => 'Erteilt per',
        'faellig_am' => 'Fällig am',
        'forderung_id' => 'Forderung',
        'form' => 'Form',
        'formulareingang_id' => 'Formulareingang',
        'freistellungsbescheid_id' => 'Freistellungsbescheid',
        'geburtsdatum' => 'Geburtsdatum',
        'geloescht_am' => 'Gelöscht am',
        'geloescht_von' => 'Gelöscht von',
        'gilt_ab' => 'Gilt ab',
        'grund' => 'Grund',
        'gruppe_id' => 'Gruppe',
        'guthaben_id' => 'Guthaben',
        'hausnummer' => 'Hausnummer',
        'iban_verschluesselt' => 'IBAN',
        'ist' => 'Ist',
        'jahr' => 'Jahr',
        'jahresbetrag' => 'Jahresbetrag',
        'kanal' => 'Kanal',
        'kommissarisch' => 'Kommissarisch',
        'kommunikationszweck' => 'Zweck',
        'konto_id' => 'Mitgliedskonto',
        'kontoinhaber' => 'Kontoinhaber',
        'kontoumsatz_id' => 'Kontoumsatz',
        'land' => 'Land',
        'lastschriftlauf_position_id' => 'Lastschrift',
        'leistungsart_id' => 'Leistungsart',
        'leistungsvereinbarung_id' => 'Leistungsvereinbarung',
        'leistungszeitraum' => 'Leistungszeitraum',
        'leitweg_id' => 'Leitweg-ID',
        'lfd' => 'Laufende Nummer',
        'loeschgrund' => 'Löschgrund',
        'mahnstufe_id' => 'Mahnstufe',
        'mandatsart' => 'Mandatsart',
        'mandatsreferenz' => 'Mandatsreferenz',
        'mandatstext_fassung' => 'Fassung des Mandatstexts',
        'merkmalsdefinition_id' => 'Merkmal',
        'merkmalswert_id' => 'Merkmal',
        'mitgliedsart_id' => 'Mitgliedsart',
        'mitgliedschaft_id' => 'Mitgliedschaft',
        'mitgliedsnummer' => 'Mitgliedsnummer',
        'nachname' => 'Nachname',
        'nachricht_id' => 'Nachricht',
        'name' => 'Name',
        'namenszusatz' => 'Namenszusatz',
        'nummer' => 'Nummer',
        'ohne_zweitfreigabe' => 'Ohne Zweitfreigabe',
        'ort' => 'Ort',
        'partner_id' => 'Partner',
        'partnernummer' => 'Partnernummer',
        'plz' => 'PLZ',
        'projekt_id' => 'Projekt',
        'rechtsform' => 'Rechtsform',
        'registernummer' => 'Registernummer',
        'reihenfolge' => 'Stufe',
        'rhythmus' => 'Rhythmus',
        'rolle' => 'Rolle',
        'sache' => 'Sache',
        'schuldner_partner_id' => 'Schuldner',
        'sepa_mandat_id' => 'SEPA-Mandat',
        'sichtbarkeit' => 'Sichtbarkeit',
        'soll' => 'Soll',
        'spendenvereinbarung_id' => 'Dauerspende',
        'status' => 'Status',
        'sterbedatum' => 'Sterbedatum',
        'storniert_am' => 'Storniert am',
        'storniert_von' => 'Storniert von',
        'storno_grund' => 'Stornogrund',
        'strasse' => 'Straße',
        'tag' => 'Tag',
        'telefonnummer_id' => 'Telefonnummer',
        'text' => 'Text',
        'titel' => 'Titel',
        'typ' => 'Typ',
        'uebernahme_genutzt' => 'Übernommenes Mandat genutzt',
        'uebernahme_letzte_nutzung' => 'Letzte Nutzung vor der Übernahme',
        'umfang' => 'Umfang',
        'umstellcode_id' => 'Umstellcode',
        'unzustellbar_seit' => 'Unzustellbar seit',
        'user_id' => 'Benutzerkonto',
        'vermoegen' => 'Herkunft',
        'vorname' => 'Vorname',
        'weg' => 'Weg',
        'wert' => 'Wert',
        'wertnachweis' => 'Wertnachweis',
        'wortlaut' => 'Wortlaut',
        'zahlweg' => 'Zahlweg',
        'zahlweise' => 'Zahlweise',
        'zeitraum' => 'Zeitraum',
        'zugeordnet_am' => 'Zugeordnet am',
        'zugeordnet_von' => 'Zugeordnet von',
        'zweck' => 'Zweck',
        'zweitkonto' => 'Zweitkonto',
    ];

    /**
     * Codes mit fester Liste (CHECK in der Datenbank) und wie sie heißen. Gilt für jede Tabelle; wo derselbe Code in
     * zwei Tabellen anderes meint, steht er unter „tabelle.spalte“.
     *
     * @var array<string, array<string, string>>
     */
    public const array WERTE = [
        'anrede' => ['Frau' => 'Frau', 'Herr' => 'Herr', 'Person' => 'ohne Anrede'],
        'art' => [
            'wohnanschrift' => 'Wohnanschrift', 'postanschrift' => 'Postanschrift', 'rechnungsanschrift' => 'Rechnungsanschrift',
            'mobil' => 'Mobil', 'fest' => 'Festnetz', 'geld' => 'Geldzuwendung', 'sach' => 'Sachzuwendung',
            'aufwand' => 'Aufwandsspende', 'sammel' => 'Sammelbestätigung',
        ],
        'beendigungsgrund' => [
            'kuendigung' => 'Kündigung', 'ausschluss' => 'Ausschluss', 'tod' => 'Tod', 'streichung' => 'Streichung',
            'unbekannt' => 'unbekannt', 'zusammenfuehrung' => 'Zusammenführung',
        ],
        'ende_grund' => [
            'amtszeit' => 'Ende der Amtszeit', 'nachfolge' => 'Nachfolge', 'ruecktritt' => 'Rücktritt',
            'abberufung' => 'Abberufung', 'tod' => 'Tod', 'sonstiges' => 'sonstiges',
        ],
        'entscheidung' => [
            'freigegeben' => 'freigegeben', 'abgelehnt' => 'abgelehnt',
            'nachforderung' => 'Nachforderung', 'erstattung' => 'Erstattung', 'verzicht' => 'Verzicht',
        ],
        'entstehungsgrund' => [
            'beitragslauf' => 'Beitragslauf', 'aufnahme' => 'Aufnahme', 'umlage' => 'Umlage', 'korrektur' => 'Korrektur',
            'ruecklastschriftgebuehr' => 'Rücklastschriftgebühr', 'rechnung' => 'Rechnung',
        ],
        'erteilungsweg' => ['papier' => 'Papier mit Unterschrift', 'online' => 'Online-Formular'],
        'form' => ['papier' => 'Papier', 'elektronisch' => 'elektronisch'],
        'grund' => ['einschraenkung' => 'Einschränkung (Art. 18 DSGVO)', 'widerspruch' => 'Widerspruch (Art. 21 DSGVO)', 'aufbewahrung' => 'Aufbewahrungspflicht'],
        'kanal' => ['email' => 'E-Mail', 'brief' => 'Brief', 'portal' => 'Portal'],
        'mandatsart' => ['wiederkehrend' => 'wiederkehrend', 'einmalig' => 'einmalig'],
        'rhythmus' => ['jaehrlich' => 'jährlich', 'halbjaehrlich' => 'halbjährlich', 'vierteljaehrlich' => 'vierteljährlich', 'monatlich' => 'monatlich'],
        'status' => [
            'aktiv' => 'aktiv', 'gesperrt' => 'gesperrt', 'widerrufen' => 'widerrufen', 'verfallen' => 'verfallen',
            'beantragt' => 'beantragt', 'abgelehnt' => 'abgelehnt', 'ruhend' => 'ruhend', 'beendet' => 'beendet',
            'offen' => 'offen', 'uebernommen' => 'übernommen', 'pausiert' => 'pausiert',
        ],
        'typ' => ['person' => 'Person', 'organisation' => 'Organisation', 'familie' => 'Familie'],
        'umfang' => ['alles' => 'jede Verarbeitung', 'kommunikation' => 'nur Kommunikation'],
        'vermoegen' => ['privat' => 'Privatvermögen', 'betrieb' => 'Betriebsvermögen', 'keine_angabe' => 'keine Angabe'],
        'weg' => [
            'formular' => 'Formular', 'schriftlich' => 'schriftlich', 'portal' => 'Portal', 'email' => 'E-Mail',
            'muendlich' => 'mündlich', 'import' => 'Import',
        ],
        'zahlweg' => ['lastschrift' => 'Lastschrift', 'ueberweisung' => 'Überweisung', 'bar' => 'bar'],
        'zahlweise' => ['lastschrift' => 'Lastschrift', 'ueberweisung' => 'Überweisung', 'bar' => 'bar'],
        'zweck' => ['beitrag' => 'Beitrag', 'dauerspende' => 'Dauerspende', 'sonstige' => 'sonstige'],
    ];

    public static function name(string $spalte): string
    {
        return self::FELDER[$spalte] ?? ucfirst(str_replace('_', ' ', preg_replace('/_id$/', '', $spalte) ?? $spalte));
    }

    public static function istGeheim(string $spalte): bool
    {
        return preg_match(self::GEHEIM, $spalte) === 1;
    }

    /** Erscheint die Spalte überhaupt? Technische Schlüssel, Suchhilfen und Hashes nicht. */
    public static function zeigen(string $spalte): bool
    {
        return ! in_array($spalte, self::TECHNISCH, true) && ! in_array($spalte, self::AUSGEBLENDET, true);
    }

    /**
     * Ein Wert, wie Leser ihn kennen. Verweise auf andere Zeilen löst der Aufrufer über Protokollbezuege auf,
     * Geheimes zeigt nur „(nicht angezeigt)“.
     */
    public static function wert(string $tabelle, string $spalte, mixed $wert): ?string
    {
        if ($wert === null || $wert === '') {
            return null;
        }
        if (self::istGeheim($spalte)) {
            return '(nicht angezeigt)';
        }
        if (is_bool($wert)) {
            return $wert ? 'ja' : 'nein';
        }
        if (is_array($wert)) {
            return (string) json_encode($wert, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $text = (string) $wert;
        $typ = Protokollschema::typ($tabelle, $spalte);
        if ($typ === 'betrag' && is_numeric($text)) {
            return Anzeige::euro($text);
        }
        if ($typ === 'timestamptz' || $typ === 'timestamp') {
            return Anzeige::zeitpunkt($text);
        }
        // Zeitraum: daterange als Text, „[2017-09-01,)“ oder „[2017-09-01,2024-06-15)“
        if (preg_match('/^[\[(](\d{4}-\d{2}-\d{2})?,(\d{4}-\d{2}-\d{2})?[\])]$/', $text, $t) === 1) {
            return ($t[1] ?? '') === '' ? 'bis '.Anzeige::datum(($t[2] ?? '').' -1 day') : Darstellung::zeitraum($t[1], ($t[2] ?? '') === '' ? null : $t[2]);
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $t) === 1) {
            return "{$t[3]}.{$t[2]}.{$t[1]}";
        }

        return self::code($tabelle, $spalte, $text) ?? $text;
    }

    /** Übersetzung eines Codes aus einer festen Liste, sonst null */
    public static function code(string $tabelle, string $spalte, string $wert): ?string
    {
        $tabelle = FruehereTabellennamen::heute($tabelle);

        return self::WERTE[$tabelle.'.'.$spalte][$wert] ?? self::WERTE[$spalte][$wert] ?? null;
    }
}
