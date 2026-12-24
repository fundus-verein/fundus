<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Kommunikationsvorgaben je Partner (Fachkonzept 11.4): allgemein (Zweck „alle“, z. B. „immer Brief“)
 * oder je Zweck („Rechnungen per Brief an die Rechnungsanschrift“), jeweils ab einem Datum.
 * Ob Kanal und Adresse passen, prüft zusätzlich die Datenbank (Trigger kommunikationsvorgabe_pruefen).
 */
final class Kommunikationsvorgaben
{
    public const array KANAELE = ['email' => 'E-Mail', 'brief' => 'Brief', 'portal' => 'Portal'];

    /** @param  'email'|'brief'|'portal'  $kanal */
    public function setzen(int $partnerId, string $zweck, string $ab, string $kanal, ?int $anschriftId = null, ?int $emailAdresseId = null, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($partnerId, $zweck, $ab, $kanal, $anschriftId, $emailAdresseId, $folge, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Kommunikationsvorgabe setzen', kommentar: $kommentar);
            /** @var list<string> $zulaessig */
            $zulaessig = $this->zweck($zweck)->kanaele;
            if (! in_array($kanal, $zulaessig, true)) {
                throw new \DomainException('Für diesen Zweck ist nur '.implode(' oder ', array_map(fn (string $k): string => self::KANAELE[$k], $zulaessig)).' zulässig.');
            }
            $this->reihe($partnerId, $zweck)->fortschreiben($ab, [
                'kanal' => $kanal,
                'anschrift_id' => $kanal === 'brief' ? $anschriftId : null,
                'email_adresse_id' => $kanal === 'email' ? $emailAdresseId : null,
            ], $folge);
        });
    }

    /** Vorgabe ab einem Datum aufheben; danach gilt wieder der Standardkanal des Zwecks. */
    public function beenden(int $partnerId, string $zweck, string $ab, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($partnerId, $zweck, $ab, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Kommunikationsvorgabe aufheben', kommentar: $kommentar);
            if ($this->reihe($partnerId, $zweck)->am($ab) === null) {
                throw new \DomainException('An diesem Tag gilt keine Vorgabe.');
            }
            $this->reihe($partnerId, $zweck)->beenden($ab);
        });
    }

    /** Die Vorgabe für genau diesen Zweck am Stichtag, oder null. */
    public function am(int $partnerId, string $zweck, string $stichtag): ?\stdClass
    {
        return $this->reihe($partnerId, $zweck)->am($stichtag);
    }

    /**
     * Alle Vorgaben des Partners, die am Stichtag gelten oder später beginnen.
     *
     * @return list<\stdClass> kommunikationszweck, zweck (Bezeichnung), kanal, anschrift_id, email_adresse_id, ab, bis
     */
    public function fuerPartner(int $partnerId, string $stichtag): array
    {
        return array_values(DB::select(
            "select v.id, v.kommunikationszweck, z.bezeichnung as zweck, v.kanal, v.anschrift_id, v.email_adresse_id,
                    lower(v.gueltig)::text as ab, upper(v.gueltig)::text as bis
               from kommunikationsvorgabe v
               join kommunikationszweck z on z.schluessel = v.kommunikationszweck
              where v.partner_id = ? and (upper_inf(v.gueltig) or upper(v.gueltig) > ?::date)
              order by v.kommunikationszweck = 'alle' desc, z.bezeichnung, lower(v.gueltig)",
            [$partnerId, $stichtag],
        ));
    }

    /** Ein Zweck aus dem Katalog: schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele (Liste), standardkanal */
    public function zweck(string $schluessel): \stdClass
    {
        $z = DB::selectOne('select *, array_to_json(kanaele)::text as kanaele_json from kommunikationszweck where schluessel = ?', [$schluessel])
            ?? throw new \DomainException('Unbekannter Kommunikationszweck: '.$schluessel);
        $z->kanaele = json_decode($z->kanaele_json, true);
        unset($z->kanaele_json);

        return $z;
    }

    /**
     * Der ganze Katalog der Zwecke zum Nachlesen (Fachkonzept 11.2): Pflicht, Einwilligung, Standardkanal und zulässige
     * Kanäle. Bisher nur in der Datenbank (Abgleich „Daten ohne Anzeige“); ändern geht nur per Migration, weil die Regeln
     * Recht abbilden (Pflichtschreiben, Werbung nur mit Einwilligung).
     *
     * @return list<\stdClass> schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligung (Bezeichnung oder null), standardkanal, kanaele (Liste)
     */
    public function katalog(): array
    {
        return array_values(array_map(function (\stdClass $z): \stdClass {
            $z->kanaele = json_decode((string) $z->kanaele_json, true);
            unset($z->kanaele_json);

            return $z;
        }, DB::select("select z.schluessel, z.bezeichnung, z.pflicht, z.einwilligung_noetig, e.bezeichnung as einwilligung, z.standardkanal,
                              array_to_json(z.kanaele)::text as kanaele_json
                         from kommunikationszweck z left join einwilligungszweck e on e.schluessel = z.einwilligungszweck
                        where z.schluessel <> 'alle' and z.schluessel <> all(?::text[]) order by z.gruppe, z.reihenfolge, z.bezeichnung",
            // Weiterleitung und Kontaktantwort laufen ohne Kanalwahl: dafür gibt es keine Vorgabe
            ['{'.implode(',', Nachrichten::OHNE_VORLAGE).'}'])));
    }

    /** @return array<string, string> Schlüssel => Bezeichnung, „alle“ zuerst */
    public function zwecke(): array
    {
        /** @var array<string, string> */
        return DB::table('kommunikationszweck')->whereNotIn('schluessel', Nachrichten::OHNE_VORLAGE)->orderByRaw("schluessel = 'alle' desc")->orderBy('bezeichnung')
            ->pluck('bezeichnung', 'schluessel')->all();
    }

    private function reihe(int $partnerId, string $zweck): Zeitreihe
    {
        return new Zeitreihe('kommunikationsvorgabe', ['partner_id' => $partnerId, 'kommunikationszweck' => $zweck]);
    }
}
