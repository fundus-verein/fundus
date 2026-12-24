<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Lastschrift\Pain008;
use App\Models\Partner;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Datei mit Sammelüberweisungen (SEPA pain.001.001.09) für freigegebene Auslagen (Fachkonzept 10.13), Rückzahlungen von
 * Guthaben (7.10) und Förder-Auszahlungen mit Bankverbindung (13.7). Die Freigabe ist vorher geschehen; die Datei lädt die Kasse im Online-Banking hoch, dort gibt die Bank frei.
 * Keine Auszahlung steht in zwei geltenden Dateien. Wird eine Datei nicht eingereicht, wird sie mit Grund verworfen.
 */
final class Sammelueberweisungen
{
    private const string NS = 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09';

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** @return array<string, array{text: string, name: string, iban: string, betrag: string, zweck: string, auslage: ?int, rueckzahlung: ?int, foerderung: ?int}> */
    public function offene(): array
    {
        $liste = [];
        $offen = 'not exists (select 1 from ueberweisungsdatei_position p join ueberweisungsdatei d on d.id = p.ueberweisungsdatei_id and d.verworfen_am is null where p.%s = %s.id)';
        // Auslagen (10.13): das Konto aus der Bankverbindung (heute geltender, sonst letzter Stand), ältere Anträge aus der Momentaufnahme
        foreach (DB::select("select 'a' as art, a.id, coalesce(z.kontoinhaber, a.kontoinhaber) as kontoinhaber, coalesce(z.iban_verschluesselt, a.iban_verschluesselt) as iban_verschluesselt,
                    (select sum(p.betrag::numeric) from auslagenantrag_position p where p.auslagenantrag_id = a.id)::numeric(12,2)::text as betrag,
                    null::text as nummer, a.partner_id
                from auslagenantrag a
                left join lateral (select zz.iban_verschluesselt, zz.kontoinhaber from bankverbindung_zustand zz where zz.bankverbindung_id = a.bankverbindung_id
                                    order by (zz.gueltig @> current_date) desc, upper(zz.gueltig) desc nulls first limit 1) z on true
               where a.art = 'erstattung' and a.ergebnis = 'freigegeben' and a.ausgezahlt_am is null and a.buchung_id is null
                 and ".sprintf($offen, 'auslagenantrag_id', 'a')."
              union all
              select 'r', r.id, r.kontoinhaber, r.iban_verschluesselt, r.betrag::text, null, null from guthaben_rueckzahlung r where r.ergebnis = 'freigegeben' and r.ausgezahlt_am is null
                 and ".sprintf($offen, 'guthaben_rueckzahlung_id', 'r')."
              union all
              -- Förder-Auszahlung (13.7, A9): nur mit Bankverbindung; das Konto gilt, wie es heute ist
              select 'f', f.id, z.kontoinhaber, z.iban_verschluesselt, f.betrag::text, n.nummer, b.partner_id
                from antrag_auszahlung f join antrag n on n.id = f.antrag_id
                join bankverbindung b on b.id = f.bankverbindung_id
                join bankverbindung_zustand z on z.bankverbindung_id = b.id and z.gueltig @> current_date
               where f.freigabe_ergebnis = 'freigegeben' and f.buchung_id is null
                 and ".sprintf($offen, 'antrag_auszahlung_id', 'f').'
              order by 1, 2') as $z) {
            $name = (string) ($z->kontoinhaber ?: ($z->partner_id === null ? '' : (Partner::zumStichtag(now()->toDateString())->find($z->partner_id)->anzeigename ?? '')));
            [$zweck, $art] = match ($z->art) {
                'a' => ['Auslagenerstattung '.$z->id, 'Auslagen '.$z->id],
                'r' => ['Rueckzahlung Guthaben '.$z->id, 'Guthaben '.$z->id],
                default => ['Foerderung Antrag '.$z->nummer, 'Förderung '.$z->nummer],
            };
            $liste[$z->art.$z->id] = ['text' => $name.', '.Anzeige::euro((string) $z->betrag).' ('.$art.')', 'name' => $name, 'iban' => (string) Iban::entschluesseln($z->iban_verschluesselt),
                'betrag' => Betrag::euro(Betrag::cent((string) $z->betrag)), 'zweck' => $zweck,
                'auslage' => $z->art === 'a' ? (int) $z->id : null, 'rueckzahlung' => $z->art === 'r' ? (int) $z->id : null, 'foerderung' => $z->art === 'f' ? (int) $z->id : null];
        }

        return $liste;
    }

    /**
     * @param  list<string>  $schluessel  aus offene()
     * @return array{name: string, xml: string}
     */
    public function erzeugen(array $schluessel): array
    {
        if (! Gate::allows(Recht::KassenbuchBuchen->value)) {
            throw new \DomainException('Überweisungsdateien erzeugt die Kasse.');
        }

        return DB::transaction(function () use ($schluessel): array {
            DB::select("select pg_advisory_xact_lock(hashtext('ueberweisungsdatei'))");
            $zeilen = array_values(array_intersect_key($this->offene(), array_flip($schluessel)));
            if ($zeilen === [] || count($zeilen) !== count(array_unique($schluessel))) {
                throw new \DomainException('Bitte offene Auszahlungen wählen; mindestens eine ist inzwischen erledigt.');
            }
            $heute = now()->toDateString();
            $konto = DB::selectOne('select k.id, z.iban from geldkonto k join geldkonto_zustand z on z.geldkonto_id = k.id where k.kontoart = ? and z.iban is not null and z.gueltig @> ?::date order by k.id limit 1', [Kontoart::Girokonto->value, $heute])
                ?? throw new \DomainException('Es gibt kein Girokonto mit IBAN.');
            $verein = Pain008::text((string) ($this->parameter->wert('lastschrift.name_bei_bank', $heute) ?: $this->parameter->wert('verein.name', $heute)), 70) ?? throw new \DomainException('Der Name des Vereins bei der Bank fehlt oder ist zu lang.');
            foreach ($zeilen as $z) {
                if (Pain008::text($z['name'], 70) === null) {
                    throw new \DomainException('Der Kontoinhaber „'.$z['name'].'“ ist für die Datei zu lang (70 Zeichen).');
                }
            }
            $kennung = 'UEB'.now()->format('YmdHis').random_int(100, 999);
            $xml = $this->xml($kennung, $verein, str_replace(' ', '', (string) $konto->iban), $zeilen);
            $summe = Betrag::euro(array_sum(array_map(fn (array $z): int => Betrag::cent($z['betrag']), $zeilen)));
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Überweisungsdatei erzeugen');
            $id = (int) DB::table('ueberweisungsdatei')->insertGetId(['nachricht_id' => $kennung, 'geldkonto_id' => $konto->id, 'summe' => $summe, 'anzahl' => count($zeilen), 'sha256' => hash('sha256', $xml), 'erzeugt_von' => Auth::id()]);
            foreach ($zeilen as $z) {
                DB::table('ueberweisungsdatei_position')->insert(['ueberweisungsdatei_id' => $id, 'auslagenantrag_id' => $z['auslage'], 'guthaben_rueckzahlung_id' => $z['rueckzahlung'],
                    'antrag_auszahlung_id' => $z['foerderung'], 'betrag' => $z['betrag']]);
            }

            return ['name' => $kennung.'.xml', 'xml' => $xml];
        });
    }

    public function verwerfen(int $id, string $grund): void
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        DB::transaction(function () use ($id, $grund): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Überweisungsdatei verwerfen', kommentar: trim($grund));
            if (DB::table('ueberweisungsdatei')->where('id', $id)->whereNull('verworfen_am')->update(['verworfen_am' => now(), 'verworfen_von' => Auth::id(), 'verwerfungsgrund' => trim($grund)]) === 0) {
                throw new \DomainException('Diese Datei ist schon verworfen.');
            }
        });
    }

    /** @return array<int, string> geltende Dateien der letzten 60 Tage */
    public function dateien(): array
    {
        return DB::table('ueberweisungsdatei')->whereNull('verworfen_am')->where('erzeugt_am', '>', now()->subDays(60))->orderByDesc('id')->get()
            ->mapWithKeys(fn (\stdClass $d): array => [(int) $d->id => $d->nachricht_id.': '.$d->anzahl.' Überweisungen, '.Anzeige::euro((string) $d->summe)])->all();
    }

    /**
     * Die zuletzt erzeugten Dateien, auch verworfene, mit wer und wann (Abgleich „Daten ohne Anzeige“).
     *
     * @return list<\stdClass> id, nachricht_id, anzahl, summe, erzeugt_am, erzeugt_von, verworfen_am, verworfen_von, verwerfungsgrund
     */
    public function verlauf(int $hoechstens = 30): array
    {
        return array_values(DB::table('ueberweisungsdatei')->orderByDesc('id')->limit($hoechstens)
            ->get(['id', 'nachricht_id', 'anzahl', 'summe', 'erzeugt_am', 'erzeugt_von', 'verworfen_am', 'verworfen_von', 'verwerfungsgrund'])->all());
    }

    /** @param  list<array{name: string, iban: string, betrag: string, zweck: string, text: string, auslage: ?int, rueckzahlung: ?int, foerderung: ?int}>  $zeilen */
    private function xml(string $kennung, string $verein, string $iban, array $zeilen): string
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $wurzel = $doc->createElementNS(self::NS, 'Document');
        $doc->appendChild($wurzel);
        $kind = function (\DOMElement $eltern, string $name, ?string $text = null) use ($doc): \DOMElement {
            $e = $doc->createElementNS(self::NS, $name);
            if ($text !== null) {
                $e->appendChild($doc->createTextNode($text));
            }
            $eltern->appendChild($e);

            return $e;
        };
        $bank = fn (\DOMElement $agent): \DOMElement => $kind($kind($kind($agent, 'FinInstnId'), 'Othr'), 'Id', 'NOTPROVIDED');
        $summe = Betrag::euro(array_sum(array_map(fn (array $z): int => Betrag::cent($z['betrag']), $zeilen)));
        $n = $kind($wurzel, 'CstmrCdtTrfInitn');
        $kopf = $kind($n, 'GrpHdr');
        $kind($kopf, 'MsgId', $kennung);
        $kind($kopf, 'CreDtTm', CarbonImmutable::now()->format('Y-m-d\TH:i:s'));
        $kind($kopf, 'NbOfTxs', (string) count($zeilen));
        $kind($kopf, 'CtrlSum', $summe);
        $kind($kind($kopf, 'InitgPty'), 'Nm', $verein);
        $auftrag = $kind($n, 'PmtInf');
        $kind($auftrag, 'PmtInfId', $kennung.'-1');
        $kind($auftrag, 'PmtMtd', 'TRF');
        // Einzelbuchung, damit jede Auszahlung ihren eigenen Kontoumsatz hat
        $kind($auftrag, 'BtchBookg', 'false');
        $kind($auftrag, 'NbOfTxs', (string) count($zeilen));
        $kind($auftrag, 'CtrlSum', $summe);
        $kind($kind($kind($auftrag, 'PmtTpInf'), 'SvcLvl'), 'Cd', 'SEPA');
        $kind($kind($auftrag, 'ReqdExctnDt'), 'Dt', CarbonImmutable::now()->toDateString());
        $kind($kind($auftrag, 'Dbtr'), 'Nm', $verein);
        $kind($kind($kind($auftrag, 'DbtrAcct'), 'Id'), 'IBAN', $iban);
        $bank($kind($auftrag, 'DbtrAgt'));
        $kind($auftrag, 'ChrgBr', 'SLEV');
        foreach ($zeilen as $i => $z) {
            $tx = $kind($auftrag, 'CdtTrfTxInf');
            $kind($kind($tx, 'PmtId'), 'EndToEndId', $kennung.'-'.($i + 1));
            $kind($kind($tx, 'Amt'), 'InstdAmt', $z['betrag'])->setAttribute('Ccy', 'EUR');
            $kind($kind($tx, 'Cdtr'), 'Nm', (string) Pain008::text($z['name'], 70));
            $kind($kind($kind($tx, 'CdtrAcct'), 'Id'), 'IBAN', $z['iban']);
            $kind($kind($tx, 'RmtInf'), 'Ustrd', $z['zweck'].' '.$verein);
        }

        return (string) $doc->saveXML();
    }
}
