<?php

declare(strict_types=1);

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Platzhalter liefern nur noch Werte, keine Sätze (23.11.2026, Fachkonzept 11.3). Bisher setzte Fundus für
 * {{einzug}}, {{mandatshinweis}}, {{zusammenfassung}}, {{mandatsaenderung}}, {{termin}} und {{jahresbeitrag}} fertige
 * Absätze oder Satzteile ein. Jetzt gibt es Einzelwerte (betrag, faelligkeit, mandatsreferenz …) und Ja/Nein-Werte,
 * und die Sätze stehen in der Vorlage, mit Bedingungen {{#wenn name}} … {{#sonst}} … {{/wenn}}.
 *
 * Bestand (Entscheidung 23.11.2026: automatisch umstellen): Jede Vorlage, deren neueste Fassung einen der alten
 * Platzhalter enthält, bekommt eine neue Fassung. Darin steht an Stelle des Platzhalters der Text, den Fundus bisher
 * selbst eingesetzt hat, als Bedingung mit den neuen Werten; die Nachricht sieht also aus wie vorher. Die neue Fassung
 * gilt ab heute, oder ab dem Tag nach der neuesten Fassung, wenn diese erst heute oder später beginnt (Beginn je
 * Vorlage eindeutig). Feste Anhänge gehen mit. Alte Fassungen bleiben unverändert (Ereignis, 5.4.8), ebenso
 * verschickte Nachrichten (Momentaufnahme).
 *
 * Die Ersatztexte stehen hier fest und nicht in App\Kommunikation\Mustertexte, damit diese Migration auch später
 * dasselbe tut, wenn sich die Mustertexte ändern.
 */
return new class extends Migration
{
    private const string FAELLIG = '{{#wenn dauerankuendigung}}jährlich am {{faelligkeit_jaehrlich}}, erstmals am {{/wenn}}{{faelligkeit}}';

    private const string DAUER = 'Diese Nachricht ist zugleich die Vorabankündigung für alle künftigen Einzüge. Ändern sich Betrag, Termin oder Konto, kündigen wir neu an.';

    private const string EINZUG_ERSTER = "{{#wenn dauerankuendigung}}\nWir ziehen Ihren Mitgliedsbeitrag wie vereinbart ein:\n\n- Betrag: **{{betrag}}**\n- Fälligkeit: ".self::FAELLIG."\n\n".self::DAUER
        ."\n{{#sonst}}\nVor dem ersten Einzug erhalten Sie von uns eine Vorabankündigung mit Betrag und Termin.\n{{/wenn}}";

    private const string EINZUG_NAECHSTER = "{{#wenn dauerankuendigung}}\nWir ziehen Ihren Mitgliedsbeitrag so ein:\n\n- Betrag: **{{betrag}}**\n- Fälligkeit: ".self::FAELLIG."\n\n".self::DAUER
        ."\n{{#sonst}}\nVor dem nächsten Einzug erhalten Sie von uns eine Vorabankündigung mit Betrag und Termin.\n{{/wenn}}";

    /** Zweck => [alter Platzhalter => Ersatz] */
    private const array ERSATZ = [
        'vorabankuendigung' => [
            'termin' => self::FAELLIG,
            'mandatsaenderung' => '{{#wenn bisherige_mandatsreferenz}}Ihre Mandatsreferenz hat sich geändert: neu {{mandatsreferenz}}, bisher {{bisherige_mandatsreferenz}}. Das Mandat selbst gilt unverändert weiter.{{/wenn}}',
            // war immer leer; der Pflichttext kommt mit den Freistellungsdaten (Fachkonzept 9.2)
            'zuwendungshinweis' => '',
        ],
        'mandatsbestaetigung' => [
            'termin' => self::FAELLIG,
        ],
        'mandat_bestaetigung' => [
            'einzug' => self::EINZUG_ERSTER,
        ],
        'mandat_kontowechsel' => [
            'einzug' => self::EINZUG_NAECHSTER,
        ],
        'beitragsaenderung' => [
            'jahresbeitrag' => '{{#wenn beitragsfrei}}beitragsfrei{{#sonst}}{{jahresbeitrag}} {{rhythmus}}{{/wenn}}',
            'einzug' => "{{#wenn lastschrift}}\n".self::EINZUG_NAECHSTER."\n{{/wenn}}",
        ],
        'begruessung' => [
            'mandatshinweis' => "{{#wenn mandatsreferenz}}\nVielen Dank für Ihr SEPA-Lastschriftmandat vom {{erteilt_am}}:\n\n- Konto: {{iban_gekuerzt}} ({{kontoinhaber}})\n"
                ."- Mandatsreferenz: {{mandatsreferenz}}\n- Gläubiger-ID des Vereins: {{glaeubiger_id}}\n\n".self::EINZUG_ERSTER."\n{{/wenn}}",
        ],
        'uebernahme_mitteilung' => [
            'zusammenfassung' => '{{#wenn bisherige_mitgliedsnummern}}Sie waren bei uns bisher mehrfach als Mitglied geführt (Mitgliedsnummern {{bisherige_mitgliedsnummern}}). '
                .'Wir haben das zu einer Mitgliedschaft zusammengefasst.{{#wenn jahresbeitrag}} Ihr Jahresbeitrag beträgt zusammen {{jahresbeitrag}}.{{/wenn}}{{/wenn}}',
            'mandatshinweis' => '{{#wenn mandatsreferenz}}Ihren Beitrag ziehen wir per SEPA-Lastschrift von Ihrem Konto {{iban_gekuerzt}} ein. '
                .'Mandatsreferenz: {{mandatsreferenz}}, Gläubiger-ID des Vereins: {{glaeubiger_id}}.'
                .'{{#wenn mandatsreferenz_neu}} Die Mandatsreferenz ist neu, Ihr Mandat selbst gilt unverändert weiter.{{/wenn}}'
                .'{{#wenn entfallene_mandatsreferenzen}} Die bisherigen Mandatsreferenzen {{entfallene_mandatsreferenzen}} entfallen.{{/wenn}}'
                .'{{#wenn bisherige_mandatsreferenz}} Ihre bisherige Mandatsreferenz {{bisherige_mandatsreferenz}} gilt nicht mehr.{{/wenn}}'
                ."{{#wenn dauerankuendigung}}\n\nWir ziehen {{betrag}} jährlich am {{faelligkeit_jaehrlich}}, erstmals am {{faelligkeit}} ein. ".self::DAUER
                .'{{#sonst}} Betrag und Termin kündigen wir vor dem Einzug rechtzeitig an.{{/wenn}}{{/wenn}}',
        ],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Vorlagen: Platzhalter liefern nur noch Werte');
            $heute = (string) DB::scalar('select current_date::text');

            $neueste = DB::select(
                'select distinct on (f.vorlage_id) f.*, v.zweck from vorlage_fassung f join vorlage v on v.id = f.vorlage_id
                  where v.zweck = any(?::text[]) order by f.vorlage_id, f.version desc',
                ['{'.implode(',', array_keys(self::ERSATZ)).'}'],
            );
            foreach ($neueste as $f) {
                $ersatz = self::ERSATZ[$f->zweck];
                $betreff = self::umstellen((string) $f->betreff, $ersatz);
                $text = self::umstellen((string) $f->text, $ersatz);
                if ($betreff === $f->betreff && $text === $f->text) {
                    continue;
                }
                // Ab heute; beginnt die neueste Fassung erst heute oder später, ab dem Tag danach (Beginn je Vorlage eindeutig)
                $giltAb = $f->gilt_ab < $heute ? $heute : (string) DB::scalar('select (?::date + 1)::text', [$f->gilt_ab]);
                $id = (int) DB::table('vorlage_fassung')->insertGetId([
                    'vorlage_id' => $f->vorlage_id, 'version' => $f->version + 1, 'gilt_ab' => $giltAb,
                    'bezeichnung' => $f->bezeichnung, 'betreff' => trim($betreff), 'text' => rtrim($text),
                    'aenderungsgrund' => 'Softwareupdate: Platzhalter liefern nur noch Werte, die Sätze stehen jetzt als Bedingungen in der Vorlage.',
                    'erstellt_von' => null,
                ]);
                DB::statement('insert into vorlage_fassung_anlage (vorlage_fassung_id, dokument_id, reihenfolge)
                               select ?, dokument_id, reihenfolge from vorlage_fassung_anlage where vorlage_fassung_id = ?', [$id, $f->id]);
            }
        });
    }

    public function down(): void
    {
        // Fassungen sind Ereignisse und werden nicht gelöscht; die alten Platzhalter kennt der Code nicht mehr.
    }

    /** @param  array<string, string>  $ersatz */
    private static function umstellen(string $text, array $ersatz): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/',
            fn (array $t): string => array_key_exists($t[1], $ersatz) ? $ersatz[$t[1]] : $t[0], $text);
    }
};
