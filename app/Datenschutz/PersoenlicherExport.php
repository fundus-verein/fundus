<?php

declare(strict_types=1);

namespace App\Datenschutz;

use App\Kommunikation\Erscheinungsbild;
use App\Kommunikation\Typst;
use App\Partner\Zusammenfuehrung;
use App\Protokoll\Zugriffe;
use App\Support\Anzeige;
use App\Support\Csv;
use App\Support\Iban;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Persönlicher Export (Fachkonzept 18.4 b, Art. 15 und 20 DSGVO): ZIP mit PDF (Auskunft mit Pflichtangaben), JSON und
 * CSV je Bereich. Interne Notizen und Diskussionen sind nicht enthalten (18.4 b „Grenzen“), Daten anderer Personen auch nicht.
 */
final class PersoenlicherExport
{
    /** Bereich => Abfrage mit einem Platzhalter je „?“ (immer die Partner-ID) */
    private const array BEREICHE = [
        'Name' => 'select vorname, nachname, anrede, titel, namenszusatz, lower(gueltig)::text as ab, upper(gueltig)::text as bis from personenname where partner_id = ? order by lower(gueltig)',
        'Organisation' => 'select name, rechtsform, lower(gueltig)::text as ab, upper(gueltig)::text as bis from organisationsname where partner_id = ? order by lower(gueltig)',
        'Personendaten' => 'select geburtsdatum::text, lower(gueltig)::text as ab, upper(gueltig)::text as bis from personendaten where partner_id = ? order by lower(gueltig)',
        'Anschriften' => 'select a.art, z.strasse, z.hausnummer, z.plz, z.ort, z.land, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis from anschrift a join anschrift_zustand z on z.anschrift_id = a.id where a.partner_id = ? order by a.id, lower(z.gueltig)',
        'E-Mail' => 'select z.adresse, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis from email_adresse a join email_adresse_zustand z on z.email_adresse_id = a.id where a.partner_id = ? order by a.id, lower(z.gueltig)',
        'Telefon' => 'select z.nummer, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis from telefonnummer a join telefonnummer_zustand z on z.telefonnummer_id = a.id where a.partner_id = ? order by a.id, lower(z.gueltig)',
        'Mitgliedschaften' => 'select m.mitgliedsnummer, s.status, s.beendigungsgrund, lower(s.gueltig)::text as ab, upper(s.gueltig)::text as bis from mitgliedschaft m join mitgliedschaft_status s on s.mitgliedschaft_id = m.id where m.partner_id = ? order by m.id, lower(s.gueltig)',
        'Beitragsvereinbarungen' => 'select z.jahresbetrag::text as jahresbetrag, z.rhythmus, z.zahlweise, z.befreiungsgrund, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis from beitragsvereinbarung v join mitgliedschaft m on m.id = v.mitgliedschaft_id join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = v.id where m.partner_id = ? order by v.id, lower(z.gueltig)',
        'Bankverbindungen' => 'select z.iban_verschluesselt, z.kontoinhaber, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis from bankverbindung b join bankverbindung_zustand z on z.bankverbindung_id = b.id where b.partner_id = ? order by b.id, lower(z.gueltig)',
        'SEPA-Mandate' => 'select mandatsreferenz, erteilt_am::text from sepa_mandat where partner_id = ? order by id',
        'Einwilligungen' => 'select z.bezeichnung, e.erteilt, e.weg, e.wortlaut, e.bestaetigt_am::text, lower(e.gueltig)::text as ab, upper(e.gueltig)::text as bis from einwilligung e join einwilligungszweck z on z.schluessel = e.einwilligungszweck where e.partner_id = ? order by lower(e.gueltig)',
        'Auslagen' => 'select a.id as antrag, a.art, a.eingereicht_am::text, a.ergebnis, p.datum::text, p.zweck, p.betrag::text from auslagenantrag a join auslagenantrag_position p on p.auslagenantrag_id = a.id where a.partner_id = ? order by a.id, p.id',
        'Anträge zur Versammlung' => 'select a.titel, a.wortlaut, a.eingang_am::text, a.status, a.begruendung, v.datum::text as versammlung from versammlung_antrag a join versammlung v on v.id = a.versammlung_id where a.partner_id = ? order by a.id',
        // auch Antworten auf seine Mails aus der Zeit, als die Mail noch keinen Partner hatte (18.12.2026)
        'Nachrichten' => "select n.zweck, n.kanal, n.betreff, n.ziel, n.inhalt_text from (select ?::bigint as p) x join nachricht n
            on n.partner_id = x.p or (n.partner_id is null and n.zweck = 'antwort' and n.eingangsmail_id in (select e.id from eingangsmail e where e.partner_id = x.p))
            order by n.id",
    ];

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** @return array<string, list<array<string, mixed>>> */
    public function daten(int $partnerId): array
    {
        $daten = [];
        foreach (self::BEREICHE as $bereich => $sql) {
            $daten[$bereich] = array_map(function (\stdClass $z): array {
                $zeile = (array) $z;
                if (array_key_exists('iban_verschluesselt', $zeile)) {
                    $zeile = ['iban' => Iban::entschluesseln($zeile['iban_verschluesselt'])] + $zeile;
                    unset($zeile['iban_verschluesselt']);
                }

                return $zeile;
            }, array_merge(...array_map(fn (int $id): array => array_values(DB::select($sql, [$id])), app(Zusammenfuehrung::class)->alle($partnerId))));
        }

        return $daten;
    }

    /** @return string Pfad der ZIP-Datei; der Aufrufer löscht sie nach dem Senden */
    public function zip(int $partnerId, ?int $userId): string
    {
        $daten = $this->daten($partnerId);
        $pfad = (string) tempnam(sys_get_temp_dir(), 'auskunft');
        $zip = new \ZipArchive;
        if ($zip->open($pfad, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Das Archiv lässt sich nicht anlegen.');
        }
        $zip->addFromString('daten.json', json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        foreach ($daten as $bereich => $zeilen) {
            if ($zeilen !== []) {
                $zip->addFromString('csv/'.mb_strtolower($bereich).'.csv', $this->csv($zeilen));
            }
        }
        $zip->addFromString('auskunft.pdf', $this->pdf($daten));
        $zip->close();
        Zugriffe::export($userId, 'Persönlicher Export (Art. 15 und 20 DSGVO)', $partnerId, 1, 'Auskunft');

        return $pfad;
    }

    /** @param  non-empty-list<array<string, mixed>>  $zeilen */
    private function csv(array $zeilen): string
    {
        $h = fopen('php://temp', 'r+') ?: throw new \RuntimeException('Kein Zwischenspeicher.');
        fputcsv($h, array_keys($zeilen[0]), ';', '"', '');
        foreach ($zeilen as $z) {
            fputcsv($h, array_map(fn (mixed $w): string => is_bool($w) ? ($w ? 'ja' : 'nein') : Csv::feld((string) $w), $z), ';', '"', '');
        }
        rewind($h);

        return "\xEF\xBB\xBF".stream_get_contents($h);
    }

    /** @param  array<string, list<array<string, mixed>>>  $daten */
    private function pdf(array $daten): string
    {
        $heute = now()->toDateString();
        $abschnitte = [['titel' => 'Angaben nach Art. 15 DSGVO', 'texte' => [
            'Zwecke: Verwaltung der Mitgliedschaft, Beiträge und Zahlungen, Kommunikation des Vereins, gesetzliche Aufbewahrung.',
            'Empfänger: die Bank des Vereins für Lastschriften und Überweisungen; sonst nur Personen mit einer Aufgabe im Verein.',
            'Speicherdauer: bis zum Ablauf der Aufbewahrungsfristen; steuerlich relevante Unterlagen nach § 147 AO.',
            'Herkunft: von Ihnen selbst, aus Ihrem Mitgliedsantrag oder aus der Übernahme der bisherigen Mitgliederverwaltung.',
            'Sie haben das Recht auf Berichtigung, Löschung, Einschränkung, Widerspruch und Datenübertragbarkeit sowie auf Beschwerde bei der Aufsichtsbehörde.',
        ], 'zeilen' => []]];
        foreach ($daten as $bereich => $zeilen) {
            foreach ($zeilen as $i => $z) {
                $felder = [];
                foreach ($z as $name => $wert) {
                    if ($wert !== null && $wert !== '') {
                        $felder[] = [ucfirst(strtr((string) $name, ['_' => ' ', 'strasse' => 'straße'])), match (true) {
                            is_bool($wert) => $wert ? 'ja' : 'nein',
                            preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $wert) === 1 => Anzeige::datum((string) $wert),
                            default => (string) $wert,
                        }];
                    }
                }
                $abschnitte[] = ['titel' => $i === 0 ? $bereich : '', 'texte' => [], 'zeilen' => $felder];
            }
        }

        return Typst::pdf('angaben.typ', ['titel' => 'Auskunft über Ihre gespeicherten Daten', 'verein' => (string) $this->parameter->wert('verein.name', $heute),
            'kopf' => Erscheinungsbild::daten($heute), 'abschnitte' => $abschnitte, 'fusszeile' => 'Erstellt von Fundus am '.Anzeige::datum($heute)], Erscheinungsbild::dateien($heute));
    }
}
