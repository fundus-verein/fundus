<?php

declare(strict_types=1);

namespace App\Ablage;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Ablageplan (Fachkonzept 18.5): Ordner und Dateiname einer Dokumentversion in der externen Ablage. Die Vorlage je
 * Bereich der Dokumentklasse ist ein Vereinsparameter (ablage.vorlage_…), z. B.
 *
 *     Mitglieder/{jahr}/{datum} {dokumentart} - {partnernummer} {name}
 *         → Mitglieder/2027/2027-03-01 Kündigung - 1001 Mustermann, Erika.pdf
 *
 * Höchstens Bereich und Jahr als Ordner, alles andere im Namen, das Datum vorne (21.11.2026). Im Namen
 * steht die Partnernummer, nicht die Mitgliedsnummer: Sie bleibt bei Aus- und Wiedereintritt gleich. Der Name ist
 * der am Eingangstag; geändert wird eine geschriebene Datei nie, auch wenn sich der Name später ändert.
 *
 * Platzhalter: {jahr} {datum} {dokumentart} {titel} {partnernummer} {name} {belegnummer} {antragsnummer} {dokument}.
 * {dokumentart} ist die Dokumentklasse; der Platzhalter behält seinen Namen, weil eingetragene Vorlagen ihn nutzen (Migration dokumentklasse).
 * Ein leerer Platzhalter fällt samt überzähligen Leer- und Trennzeichen weg.
 */
final class Ablageplan
{
    /** Bereich der Dokumentklasse → Vereinsparameter mit der Vorlage */
    public const array VORLAGEN = [
        'Mitglieder' => 'ablage.vorlage_mitglieder',
        'Finanzen' => 'ablage.vorlage_finanzen',
        'Anträge' => 'ablage.vorlage_antraege',
        'Vorstand' => 'ablage.vorlage_vorstand',
        'Allgemein' => 'ablage.vorlage_allgemein',
    ];

    public const array PLATZHALTER = ['jahr', 'datum', 'dokumentart', 'titel', 'partnernummer', 'name', 'belegnummer', 'antragsnummer', 'dokument'];

    private const array ENDUNGEN = [
        'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/tiff' => 'tif',
        'application/xml' => 'xml', 'text/xml' => 'xml', 'message/rfc822' => 'eml',
    ];

    /** Längster Ordner- oder Dateiname (ohne Endung); Nextcloud und Windows vertragen 255 Zeichen */
    private const int HOECHSTLAENGE = 150;

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * Pfad ohne Zusatz für Doppelte, mit Endung.
     *
     * @param  \stdClass  $version  Zeile aus Dokumentspiegel::ausstehend(): dokument_id, nummer, mime, titel, eingangsdatum, art, bereich
     */
    public function pfad(\stdClass $version): string
    {
        $stichtag = (string) $version->eingangsdatum;
        $schluessel = self::VORLAGEN[$version->bereich] ?? self::VORLAGEN['Allgemein'];
        $vorlage = (string) $this->parameter->wert($schluessel, $stichtag);

        $werte = ['jahr' => substr($stichtag, 0, 4), 'datum' => $stichtag, 'dokumentart' => (string) $version->art,
            'titel' => (string) $version->titel, 'dokument' => (string) $version->dokument_id,
            ...$this->bezuege((int) $version->dokument_id, $stichtag)];

        $name = self::einsetzen($vorlage, $werte);
        if ((int) $version->nummer > 1) {
            $name .= ' (Version '.(int) $version->nummer.')';
        }

        return $name.'.'.(self::ENDUNGEN[$version->mime] ?? 'bin');
    }

    /**
     * Den Pfad mit „ (2)“, „ (3)“ … versehen, bis er frei ist. Eine vorhandene Datei wird nie überschrieben.
     *
     * @param  callable(string): bool  $belegt
     */
    public static function frei(string $pfad, callable $belegt): string
    {
        $punkt = strrpos($pfad, '.');
        [$stamm, $endung] = $punkt === false ? [$pfad, ''] : [substr($pfad, 0, $punkt), substr($pfad, $punkt)];
        $kandidat = $pfad;
        for ($n = 2; $belegt($kandidat); $n++) {
            if ($n > 999) {
                throw new \RuntimeException('Für diese Datei findet sich kein freier Name.');
            }
            $kandidat = "{$stamm} ({$n}){$endung}";
        }

        return $kandidat;
    }

    /**
     * Vorlage mit Werten füllen und jeden Ordner- und Dateinamen bereinigen.
     *
     * @param  array<string, string>  $werte
     */
    public static function einsetzen(string $vorlage, array $werte): string
    {
        $teile = [];
        foreach (explode('/', $vorlage) as $teil) {
            $text = (string) preg_replace_callback('/\{([a-z]+)\}/', fn (array $t): string => self::bereinigen($werte[$t[1]] ?? ''), $teil);
            // Was ein leerer Platzhalter übrig lässt: doppelte Leerzeichen, Trennstrich am Rand oder doppelt
            $text = (string) preg_replace('/\s+/u', ' ', $text);
            $text = (string) preg_replace('/(\s-)+\s*$|^\s*(-\s)+|(\s-)(\s-)+/u', '$3', $text);
            $text = trim($text, " .-\t");
            if ($text !== '') {
                $teile[] = mb_substr($text, 0, self::HOECHSTLAENGE);
            }
        }
        if ($teile === []) {
            throw new \DomainException('Die Ablagevorlage ergibt keinen Dateinamen.');
        }

        return implode('/', $teile);
    }

    /** Zeichen, die Windows, Nextcloud oder ein NAS im Namen nicht mögen, werden zu „_“ (Schrägstrich auch) */
    public static function bereinigen(string $wert): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', '_', $wert));
    }

    /** Ein Pfad bleibt im Ziel: relativ, ohne „..“, ohne leere Teile */
    public static function pfadPruefen(string $pfad): void
    {
        if ($pfad === '' || str_starts_with($pfad, '/') || preg_match('#(^|/)\.\.?(/|$)|//#', $pfad) === 1) {
            throw new \InvalidArgumentException('Ungültiger Pfad in der Ablage.');
        }
    }

    /**
     * Partner, Beleg und Antrag zum Dokument. Bei mehreren Partnern zählt der zuerst zugeordnete.
     *
     * @return array<string, string>
     */
    private function bezuege(int $dokumentId, string $stichtag): array
    {
        $b = DB::selectOne(
            "select p.partnernummer,
                    coalesce(
                        (select n.nachname || ', ' || n.vorname from personenname n where n.partner_id = p.id and n.gueltig @> ?::date),
                        (select n.nachname || ', ' || n.vorname from personenname n where n.partner_id = p.id order by lower(n.gueltig) limit 1),
                        (select o.name from organisationsname o where o.partner_id = p.id and o.gueltig @> ?::date),
                        (select o.name from organisationsname o where o.partner_id = p.id order by lower(o.gueltig) limit 1)
                    ) as name,
                    (select g.belegnummer from beleg g where g.dokument_id = ? and g.storniert_am is null order by g.id limit 1) as belegnummer,
                    (select a.nummer from dokument_bezug x join antrag a on a.id = x.antrag_id where x.dokument_id = ? order by x.id limit 1) as antragsnummer
               from (select 1) eins
               left join lateral (
                    select coalesce(x.partner_id, m.partner_id) as partner_id
                      from dokument_bezug x left join mitgliedschaft m on m.id = x.mitgliedschaft_id
                     where x.dokument_id = ? and coalesce(x.partner_id, m.partner_id) is not null
                     order by x.id limit 1) erster on true
               left join partner p on p.id = erster.partner_id",
            [$stichtag, $stichtag, $dokumentId, $dokumentId, $dokumentId],
        );

        return [
            'partnernummer' => (string) ($b->partnernummer ?? ''),
            'name' => (string) ($b->name ?? ''),
            'belegnummer' => (string) ($b->belegnummer ?? ''),
            'antragsnummer' => (string) ($b->antragsnummer ?? ''),
        ];
    }
}
