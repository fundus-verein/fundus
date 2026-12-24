<?php

declare(strict_types=1);

namespace App\Lastschrift;

use App\Kommunikation\Ausgang;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\Vorlagen;
use App\Models\Partner;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Bestätigung eines SEPA-Mandats, das in der Partneransicht erfasst wurde (Fachkonzept 8.2, 8.3 Schritt 4;
 * 21.11.2026). Zweck „mandat_bestaetigung“, nicht die Begrüßung der Aufnahmemaske.
 *
 * Die Nachricht nennt Referenz, Gläubiger-ID und Konto. Zahlt am nächsten erreichbaren Fälligkeitstag schon eine
 * Beitragsvereinbarung jährlich über das Mandat, nennt sie auch Betrag und Termin und zählt als Dauerankündigung
 * (Vorabankuendigungen::ohneLaufVermerken), wie die Begrüßung bei der Aufnahme. Sonst kündigt der Lastschriftlauf
 * wie bisher an. Die Nachricht liegt im Ausgang, bis sie freigegeben ist; bis dahin zählt sie auch nicht als
 * Ankündigung (Vorabankuendigungen liest nur freigegebene).
 */
final class Mandatsbestaetigungen
{
    public const string ZWECK = 'mandat_bestaetigung';

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * Vorlagen des Zwecks je Kanal (die erste je Kanal).
     *
     * @return array{email?: int, brief?: int}
     */
    public function vorlagen(): array
    {
        return app(Vorlagen::class)->jeKanal(self::ZWECK);
    }

    /** Warum keine Bestätigung gehen kann, oder null. */
    public function nichtMoeglich(string $tag): ?string
    {
        return match (true) {
            $this->vorlagen() === [] => 'erst die Vorlage „Bestätigung eines SEPA-Mandats“ anlegen: Post & Dokumente › Texte › Mustertexte',
            blank($this->parameter->wert('lastschrift.glaeubiger_id', $tag)) => 'erst die Gläubiger-ID des Vereins eintragen: Verwaltung › Einrichtung',
            default => null,
        };
    }

    /**
     * Die letzte Nachricht, die dieses Mandat schon bestätigt (Doppelschutz, 23.11.2026): Begrüßung mit
     * Mandatsbestätigung, Mandatsbestätigung, Begrüßung mit Mandatshinweis oder Mitteilung aus dem Altdatenimport an
     * den Zahlungspflichtigen, die die Mandatsreferenz nennt und nicht verworfen ist. Die Nachricht hat keinen
     * Fremdschlüssel auf das Mandat; die Referenz im Text ist eindeutig (I14).
     *
     * @return object{id: int, erzeugt_am: string, im_ausgang: bool}|null
     */
    public function vorhandene(int $mandatId): ?object
    {
        $mandat = DB::table('sepa_mandat')->where('id', $mandatId)->first(['partner_id', 'mandatsreferenz']);
        if ($mandat === null) {
            return null;
        }
        $n = DB::selectOne(
            "select n.id, n.erzeugt_am::date::text as erzeugt_am,
                    (a.nachricht_id is not null and a.entscheidung is null) as im_ausgang
               from nachricht n
               left join nachricht_ausgang a on a.nachricht_id = n.id
              where n.partner_id = ? and n.zweck in ('mandatsbestaetigung', 'mandat_bestaetigung', 'begruessung', 'uebernahme_mitteilung')
                and strpos(n.inhalt_text, ?) > 0 and a.entscheidung is distinct from 'verworfen'
              order by n.id desc limit 1",
            [(int) $mandat->partner_id, (string) $mandat->mandatsreferenz],
        );

        return $n === null ? null : (object) ['id' => (int) $n->id, 'erzeugt_am' => (string) $n->erzeugt_am, 'im_ausgang' => (bool) $n->im_ausgang];
    }

    /**
     * Erzeugt die Bestätigung und legt sie in den Ausgang.
     *
     * @return array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    public function erzeugen(int $userId, int $mandatId, ?string $heute = null): array
    {
        $heute ??= now()->toDateString();
        $grund = $this->nichtMoeglich($heute);
        if ($grund !== null) {
            return ['nachricht_id' => null, 'angekuendigt' => false, 'hinweis' => 'Keine Mandatsbestätigung: '.$grund.'.'];
        }

        return DB::transaction(function () use ($userId, $mandatId, $heute): array {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Mandatsbestätigung erzeugen');
            $mandat = DB::table('sepa_mandat')->where('id', $mandatId)->first(['partner_id', 'mandatsreferenz', 'erteilt_am', 'zweck'])
                ?? throw new \DomainException("SEPA-Mandat {$mandatId} gibt es nicht.");
            $erteiltAm = (string) $mandat->erteilt_am;
            $mandate = app(Mandate::class);
            $jetzt = $mandate->am($mandatId, max($heute, $erteiltAm));
            if ($jetzt === null || $jetzt->status !== 'aktiv') {
                throw new \DomainException('Bestätigen lässt sich nur ein aktives Mandat.');
            }
            if ($this->vorhandene($mandatId)?->im_ausgang === true) {
                throw new \DomainException('Für dieses Mandat liegt schon eine Bestätigung im Ausgang. Bitte dort freigeben oder verwerfen.');
            }

            // Betrag und Termin, wenn schon ein Jahresbeitrag darüber läuft: erster Termin, den die Ankündigung von heute
            // mit dem Vorlauf noch schafft (wie bei der Aufnahme)
            $ankuendigung = app(Vorabankuendigungen::class);
            $vorlauf = (int) $this->parameter->wert('lastschrift.vorabankuendigung_vorlauf_tage', $heute);
            $termin = $ankuendigung->naechsterBeitragstermin(max($erteiltAm, CarbonImmutable::parse($heute)->addDays($vorlauf)->toDateString()));
            $einzug = $mandat->zweck === 'beitrag' && (bool) $this->parameter->wert('lastschrift.dauerankuendigung', $termin)
                ? $ankuendigung->beitragseinzug($mandatId, $termin) : null;

            $konto = app(Bankverbindungen::class)->am((int) $jetzt->bankverbindung_id, max($heute, $erteiltAm));
            $partnerId = (int) $mandat->partner_id;
            $werte = [
                'glaeubiger_id' => (string) $this->parameter->wert('lastschrift.glaeubiger_id', $heute),
                'mandatsreferenz' => (string) $mandat->mandatsreferenz,
                'erteilt_am' => Anzeige::datum($erteiltAm),
                'iban_gekuerzt' => Vorabankuendigungen::ibanGekuerzt((string) ($konto->iban ?? '')),
                'kontoinhaber' => filled($konto?->kontoinhaber) ? (string) $konto->kontoinhaber
                    : (string) Partner::zumStichtag($heute)->find($partnerId)?->anzeigename,
                // Nur Werte; ob die Nachricht zugleich Dauer-Vorabankündigung ist, entscheidet die Vorlage mit {{#wenn dauerankuendigung}}
            ] + ($einzug === null ? Vorabankuendigungen::keinEinzug() : Vorabankuendigungen::einzugswerte($einzug['betrag'], $termin, true));

            $weg = app(Kanalwahl::class)->fuer($partnerId, self::ZWECK, $heute);
            $nachricht = $weg->wirdVersendet() ? app(Nachrichten::class)->erzeugen($partnerId, self::ZWECK, $this->vorlagen(), $heute, $werte, $weg) : null;
            if ($nachricht === null) {
                return ['nachricht_id' => null, 'angekuendigt' => false, 'hinweis' => match (true) {
                    ! $weg->wirdVersendet() => 'Keine Mandatsbestätigung: '.$weg->ausgeschlossen.'.',
                    default => 'Keine Mandatsbestätigung: Für '.($weg->kanal === 'email' ? 'E-Mail' : 'Brief').' gibt es keine Vorlage „Bestätigung eines SEPA-Mandats“ (Post & Dokumente › Texte).',
                }];
            }
            app(Ausgang::class)->ablegen($nachricht, $userId);

            if ($einzug !== null) {
                $ankuendigung->ohneLaufVermerken($userId, $mandatId, $einzug['bankverbindung_id'], $einzug['betrag'], $termin, $weg, $nachricht, $heute);
            }

            return ['nachricht_id' => $nachricht, 'angekuendigt' => $einzug !== null, 'hinweis' => null];
        });
    }
}
