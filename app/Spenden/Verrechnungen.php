<?php

declare(strict_types=1);

namespace App\Spenden;

use App\Auslagen\Auslagenantraege;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geschaeftsjahre;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Verrechnungsbuchung zur Sach- und Aufwandsspende (Fachkonzept 9.1, 10.3): kein Geld fließt, der Wert steht als Spende
 * auf der Einnahmeseite und als Aufwand auf der Ausgabeseite, zusammen 0 (I15). Gebucht wird mit Beleg, festgeschrieben
 * wird sie wie jede andere Buchung von der Kasse. Beim Auslagenverzicht kommt der Aufwand aus den geprüften Positionen.
 */
final class Verrechnungen
{
    public function __construct(
        private readonly Buchungen $buchungen,
        private readonly Belege $belege,
        private readonly Geschaeftsjahre $jahre,
        private readonly Auslagenantraege $auslagen,
    ) {}

    /**
     * @param  int|null  $ausgabe  Kategorie des Aufwands; nur bei Sachspenden, sonst aus dem Auslagenantrag
     * @return int die ID der Buchung
     */
    public function buchen(int $spendeId, int $einnahme, ?int $ausgabe): int
    {
        $s = DB::selectOne("select s.id, s.partner_id, s.art, s.betrag::text as betrag, s.datum::text as datum, s.projekt_id, s.sache, s.wertnachweis, s.auslagenantrag_id
                              from spende s where s.id = ? and s.storniert_am is null and s.art in ('sach', 'aufwand')", [$spendeId])
            ?? throw new \DomainException('Verrechnet werden nur gültige Sach- und Aufwandsspenden.');
        if ($this->buchungZu($spendeId) !== null) {
            throw new \DomainException('Zu dieser Spende gibt es schon eine Verrechnungsbuchung.');
        }
        $jahr = $this->jahre->zumDatum((string) $s->datum) ?? throw new \DomainException('Für den '.Anzeige::datum((string) $s->datum).' gibt es kein Geschäftsjahr.');
        $partner = (int) $s->partner_id;

        return DB::transaction(function () use ($s, $jahr, $partner, $einnahme, $ausgabe): int {
            $tag = (string) $s->datum;
            $zeilen = $this->zeilen($einnahme, (string) $s->betrag, $tag, $s->art === 'sach' ? 'Sachspende: '.$s->sache : 'Aufwandsspende', $partner, $s->projekt_id);
            if ($s->art === 'sach') {
                $zeilen = [...$zeilen, ...$this->zeilen($ausgabe ?? throw new \DomainException('Bitte die Kategorie für den Aufwand wählen.'), '-'.$s->betrag, $tag, (string) $s->sache, $partner, $s->projekt_id)];
            } else {
                foreach ($this->auslagen->positionen((int) $s->auslagenantrag_id) as $p) {
                    $zeilen = [...$zeilen, ...$this->zeilen((int) $p->buchungskategorie_id, '-'.$p->betrag, $tag, (string) $p->zweck, $partner, $p->projekt_id)];
                }
            }
            $buchung = $this->buchungen->erfassen(Buchungsart::Verrechnung, $tag, $s->art === 'sach' ? 'Sachspende: '.$s->sache : 'Aufwandsspende, Antrag '.$s->auslagenantrag_id, [], $zeilen);
            $this->belege->verknuepfenAlle($s->art === 'sach'
                ? [$this->belege->eigenbelegAnlegen((int) $jahr->id, $tag, 'Sachspende: '.$s->sache, (string) $s->betrag, 'Wertnachweis: '.$s->wertnachweis)]
                : $this->auslagen->belegeAnlegen((int) $s->auslagenantrag_id, (int) $jahr->id), [$buchung]);
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Verrechnung zur Spende buchen');
            DB::table('spende_verrechnung')->insert(['buchung_id' => $buchung, 'spende_id' => $s->id]);

            return $buchung;
        });
    }

    /** Zum Storno der Spende: die Buchung verwerfen oder, wenn sie schon festgeschrieben ist, stornieren */
    public function aufheben(int $spendeId, string $grund): void
    {
        $id = $this->buchungZu($spendeId);
        if ($id === null) {
            return;
        }
        if (DB::table('buchung')->where('id', $id)->value('status') === 'festgeschrieben') {
            $this->buchungen->stornieren($id, now()->toDateString(), 'Spende storniert: '.$grund);
        } else {
            $this->buchungen->verwerfen($id, 'Spende storniert: '.$grund);
        }
    }

    /** Die geltende Verrechnungsbuchung einer Spende */
    public function buchungZu(int $spendeId): ?int
    {
        $id = DB::scalar('select v.buchung_id from spende_verrechnung v where v.spende_id = ? and not exists (select from buchung b where b.storno_von = v.buchung_id)', [$spendeId]);

        return $id === null ? null : (int) $id;
    }

    /**
     * Kategorien der letzten Verrechnung dieser Art, als Vorschlag.
     *
     * @return array{einnahme: int|null, ausgabe: int|null}
     */
    public function zuletzt(string $art): array
    {
        $kategorie = function (string $richtung) use ($art): ?int {
            $id = DB::scalar("select z.buchungskategorie_id from spende_verrechnung v join spende s on s.id = v.spende_id join buchung_zeile z on z.buchung_id = v.buchung_id
                               where s.art = ? and z.betrag {$richtung} 0 order by v.buchung_id desc, z.id limit 1", [$art]);

            return $id === null ? null : (int) $id;
        };

        return ['einnahme' => $kategorie('>'), 'ausgabe' => $kategorie('<')];
    }

    /** Sach- und Aufwandsspenden in offenen Geschäftsjahren ohne Verrechnungsbuchung (Arbeitsliste) */
    public function offen(): int
    {
        return (int) DB::scalar("select count(*) from spende s join geschaeftsjahr g on g.zeitraum @> s.datum and g.status <> 'abgeschlossen'
             where s.storniert_am is null and s.art in ('sach', 'aufwand')
               and not exists (select from spende_verrechnung v where v.spende_id = s.id and not exists (select from buchung b where b.storno_von = v.buchung_id))");
    }

    /** @return list<Buchungszeile> */
    private function zeilen(int $kategorie, string $betrag, string $tag, string $text, int $partner, mixed $projekt): array
    {
        return array_map(fn (Buchungszeile $z): Buchungszeile => new Buchungszeile($z->betrag, $z->kategorie, $z->sphaere, $z->aufteilungsschluessel, $partner, $z->text, $projekt === null ? null : (int) $projekt),
            $this->buchungen->vorschlag($kategorie, Betrag::pruefen($betrag), $tag, mb_substr($text, 0, 200)));
    }
}
