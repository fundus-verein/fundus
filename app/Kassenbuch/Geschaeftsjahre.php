<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Berichte\Pruefzeitraum;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use App\Zugang\Rechtspruefung;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Geschäftsjahre, Eröffnungssalden und Belegnummern (Fachkonzept 10.6, 10.8).
 *
 * Wann ein Geschäftsjahr beginnt, steht im Vereinsparameter verein.geschaeftsjahr_beginn
 * (Vorgabe 01-01, also Kalenderjahr). Ein Jahr dauert immer zwölf Monate.
 */
final class Geschaeftsjahre
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * Geschäftsjahr anlegen, das im angegebenen Kalenderjahr beginnt, samt Belegnummernkreis.
     * Das Belegnummernformat wird aus dem Vereinsparameter übernommen, der zu Jahresbeginn gilt.
     *
     * @return int die ID des Geschäftsjahres
     */
    public function anlegen(int $jahr): int
    {
        // Die Erstausstattung der Einrichtung legt das erste Jahr samt Eröffnungssaldo an (Recht der Einrichtung)
        Rechtspruefung::verlangen([Recht::KassenbuchBuchen, Recht::VereinsparameterAendern], 'Dafür fehlt das Recht „Kassenbuch buchen“.');
        // Monatstag des Jahresbeginns, z. B. "01-01" oder "07-01". Maßgeblich ist der Wert,
        // der am 1.1. des Jahres gilt (Stichtagsregel des Parameters).
        /** @var string $monatstag */
        $monatstag = $this->parameter->wert('verein.geschaeftsjahr_beginn', sprintf('%04d-01-01', $jahr));
        $beginn = CarbonImmutable::createFromFormat('!Y-m-d', sprintf('%04d-%s', $jahr, $monatstag));
        if ($beginn === null) {
            throw new \DomainException("Ungültiger Beginn des Geschäftsjahres: {$monatstag}");
        }
        $ende = $beginn->addYear();   // exklusiv: [beginn, ende)

        $bezeichnung = $monatstag === '01-01'
            ? (string) $jahr
            : sprintf('%d/%02d', $jahr, ($jahr + 1) % 100);

        /** @var string $format */
        $format = $this->parameter->wert('kassenbuch.belegnummer_format', $beginn->toDateString());

        return DB::transaction(function () use ($bezeichnung, $beginn, $ende, $format): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, "Geschäftsjahr {$bezeichnung} anlegen");

            $id = (int) DB::selectOne(
                'insert into geschaeftsjahr (bezeichnung, zeitraum) values (?, daterange(?::date, ?::date)) returning id',
                [$bezeichnung, $beginn->toDateString(), $ende->toDateString()],
            )->id;

            DB::insert('insert into belegnummernkreis (geschaeftsjahr_id, format) values (?, ?)', [$id, $format]);
            app(Pruefzeitraum::class)->vergessen();

            return $id;
        });
    }

    /** Das Geschäftsjahr, in das ein Datum fällt, oder null. */
    public function zumDatum(string $datum): ?\stdClass
    {
        return DB::selectOne(
            'select *, lower(zeitraum)::text as beginn, (upper(zeitraum) - 1)::text as ende
               from geschaeftsjahr where zeitraum @> ?::date',
            [$datum],
        );
    }

    /**
     * Eröffnungssaldo eines Geldkontos erfassen (nur im ersten Geschäftsjahr in Fundus, 10.8).
     *
     * @param  string  $betrag  Betrag als Dezimaltext mit Punkt, z. B. "12345.67" (nie float, wegen Rundung)
     * @param  string  $nachweis  Woher der Wert stammt, z. B. "Kontoauszug 12/2026, Blatt 4"
     */
    public function eroeffnungssaldo(int $geschaeftsjahrId, int $geldkontoId, string $betrag, string $nachweis): void
    {
        // Die Erstausstattung der Einrichtung legt das erste Jahr samt Eröffnungssaldo an (Recht der Einrichtung)
        Rechtspruefung::verlangen([Recht::KassenbuchBuchen, Recht::VereinsparameterAendern], 'Dafür fehlt das Recht „Kassenbuch buchen“.');
        if (preg_match('/^-?\d{1,12}(\.\d{1,2})?$/', $betrag) !== 1) {
            throw new \InvalidArgumentException("Betrag „{$betrag}“: bitte als Dezimalzahl mit Punkt angeben, z. B. 1234.50.");
        }

        DB::transaction(function () use ($geschaeftsjahrId, $geldkontoId, $betrag, $nachweis): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Eröffnungssaldo erfassen', kommentar: $nachweis);

            $jahr = DB::selectOne(
                'select bezeichnung, status, lower(zeitraum)::text as beginn from geschaeftsjahr where id = ? for update',
                [$geschaeftsjahrId],
            );
            if ($jahr === null) {
                throw new \DomainException("Geschäftsjahr {$geschaeftsjahrId} gibt es nicht.");
            }
            if ($jahr->status !== 'offen') {
                throw new \DomainException("Geschäftsjahr {$jahr->bezeichnung} ist nicht mehr offen.");
            }
            // Nur das erste Jahr hat erfasste Salden; spätere Anfangsbestände sind abgeleitet.
            $frueher = DB::selectOne('select 1 as x from geschaeftsjahr where upper(zeitraum) <= ?::date', [$jahr->beginn]);
            if ($frueher !== null) {
                throw new \DomainException('Eröffnungssalden gibt es nur im ersten Geschäftsjahr; danach ergibt sich der Anfangsbestand aus dem Vorjahr.');
            }

            $konto = DB::selectOne('select kontoart from geldkonto where id = ?', [$geldkontoId]);
            if ($konto === null) {
                throw new \DomainException("Geldkonto {$geldkontoId} gibt es nicht.");
            }
            if (str_starts_with($betrag, '-') && ! Kontoart::from($konto->kontoart)->darfNegativSein()) {
                throw new \DomainException('Eine Barkasse kann keinen negativen Bestand haben.');
            }

            DB::insert(
                'insert into eroeffnungssaldo (geschaeftsjahr_id, geldkonto_id, betrag, nachweis) values (?, ?, ?, ?)',
                [$geschaeftsjahrId, $geldkontoId, $betrag, $nachweis],
            );
        });
    }

    /**
     * Die nächste Belegnummer des Geschäftsjahres, lückenlos (I20).
     *
     * Muss in der Transaktion laufen, die den Beleg anlegt: Scheitert sie, wird auch die Nummer
     * nicht verbraucht. Die Zeilensperre durch UPDATE sorgt dafür, dass zwei gleichzeitige
     * Vorgänge nie dieselbe Nummer bekommen.
     */
    public function naechsteBelegnummer(int $geschaeftsjahrId): string
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Belegnummern nur innerhalb der Transaktion vergeben, die den Beleg anlegt.');
        }

        $kreis = DB::selectOne(
            'update belegnummernkreis k
                set letzte_nummer = letzte_nummer + 1
               from geschaeftsjahr j
              where k.geschaeftsjahr_id = ? and j.id = k.geschaeftsjahr_id
          returning k.letzte_nummer, k.format, lower(j.zeitraum)::text as beginn',
            [$geschaeftsjahrId],
        );
        if ($kreis === null) {
            throw new \DomainException("Für Geschäftsjahr {$geschaeftsjahrId} gibt es keinen Belegnummernkreis.");
        }

        return self::formatieren($kreis->format, (int) substr($kreis->beginn, 0, 4), (int) $kreis->letzte_nummer);
    }

    /**
     * Setzt das Muster um: {jahr} = Jahr des Jahresbeginns, {nummer} bzw. {nummer:4} = laufende
     * Nummer, mit führenden Nullen auf die angegebene Stellenzahl.
     */
    public static function formatieren(string $format, int $jahr, int $nummer): string
    {
        $text = str_replace('{jahr}', (string) $jahr, $format);

        return (string) preg_replace_callback(
            '/\{nummer(?::(\d))?\}/',
            fn (array $treffer): string => str_pad((string) $nummer, (int) ($treffer[1] ?? 0), '0', STR_PAD_LEFT),
            $text,
        );
    }
}
