<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Beitraege\Beitragsvereinbarungen;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Lastschrift\Vorabankuendigungen;
use App\Models\Partner;
use App\Postfach\Antworten;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Nachrichten zu fachlichen Anlässen, die aus einer Vorlage entstehen und im Ausgang auf die Freigabe warten
 * (Fachkonzept 11.3; 23.11.2026, Backlog 17). Ob ein Anlass überhaupt eine Nachricht auslöst, entscheidet der
 * Aufrufer mit App\Kommunikation\Anlaesse; hier entsteht sie nur.
 *
 *   begruessung()             Begrüßung ohne laufenden Einzug (Zweck „begruessung“): bei der Aufnahme ohne Mandat
 *                             und beim Annehmen eines Aufnahmeantrags. Gibt es ein aktives Beitragsmandat, liefert
 *                             Fundus seine Werte; läuft schon ein Jahresbeitrag darüber, auch Betrag und Termin, und
 *                             die Begrüßung zählt nach der Freigabe als Dauer-Vorabankündigung (wie die Mandats-
 *                             bestätigung, 8.3).
 *   ablehnung()               Mitteilung über einen abgelehnten Aufnahmeantrag (Zweck „aufnahme_abgelehnt“)
 *   kuendigungsbestaetigung() Kündigungsbestätigung aus der Vorlage, ohne Dialog (Anlass „kuendigung“ auf automatisch)
 *
 * Teil B (23.11.2026), Vorgabe „anbieten“:
 *
 *   widerruf()                Bestätigung des Mandatswiderrufs an den Zahler (Zweck „mandat_widerruf“)
 *   kontowechsel()            Mitteilung zum neuen Konto am Mandat (Zweck „mandat_kontowechsel“); läuft ein
 *                             Jahresbeitrag darüber, mit Betrag und Termin als neue Dauer-Vorabankündigung
 *   beitragsaenderung()       Mitteilung über den geänderten Beitrag (Zweck „beitragsaenderung“); mit aktivem
 *                             Beitragsmandat ebenso als neue Dauer-Vorabankündigung
 *   streichung()              Mitteilung über die Streichung (Zweck „streichung“)
 *   ausschluss()              Mitteilung über den Ausschluss (Zweck „ausschluss“, 6.2)
 *
 * Jede Methode legt die Nachricht mit Nachrichten::erzeugen an und in den Ausgang, in einer Transaktion mit eigenem
 * Kontext. Geht sie nicht (keine Vorlage, kein Weg), entsteht nichts und der Hinweis sagt, warum. Ein fehlender Weg
 * verhindert nie den fachlichen Vorgang selbst; der Aufrufer zeigt den Hinweis an.
 */
final class Anlassnachrichten
{
    public const string BEGRUESSUNG = 'begruessung';

    public const string ABLEHNUNG = 'aufnahme_abgelehnt';

    public const string KUENDIGUNG = 'kuendigungsbestaetigung';

    public const string WIDERRUF = 'mandat_widerruf';

    public const string KONTOWECHSEL = 'mandat_kontowechsel';

    public const string BEITRAGSAENDERUNG = 'beitragsaenderung';

    public const string STREICHUNG = 'streichung';

    public const string AUSSCHLUSS = 'ausschluss';

    public const string ZUSAMMENFUEHRUNG = 'zusammenfuehrung_mitteilung';

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * Vorlagen des Zwecks je Kanal, die neueste je Kanal (wie die persönliche Nachricht sie wählt).
     *
     * @return array{email?: int, brief?: int}
     */
    public function vorlagen(string $zweck): array
    {
        return app(Vorlagen::class)->jeKanal($zweck);
    }

    /** Warum die Nachricht des Zwecks nicht entstehen kann (keine Vorlage), oder null */
    public function nichtMoeglich(string $zweck): ?string
    {
        if ($this->vorlagen($zweck) !== []) {
            return null;
        }
        $bezeichnung = (string) (DB::table('kommunikationszweck')->where('schluessel', $zweck)->value('bezeichnung') ?? $zweck);

        return 'erst die Vorlage „'.$bezeichnung.'“ anlegen: Post & Dokumente › Texte › Mustertexte';
    }

    /**
     * Begrüßung ohne laufenden Einzug in den Ausgang legen.
     *
     * @return array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    public function begruessung(int $userId, int $partnerId, ?string $heute = null): array
    {
        $heute ??= now()->toDateString();

        return $this->inTransaktion('Begrüßung erzeugen', $partnerId, function () use ($userId, $partnerId, $heute): array {
            [$werte, $ankuendigung] = $this->mandatswerte($partnerId, $heute);
            $ergebnis = $this->erzeugen($userId, $partnerId, self::BEGRUESSUNG, $werte, $heute, 'Begrüßung');
            if ($ergebnis['nachricht_id'] !== null && $ankuendigung !== null) {
                // Wie die Mandatsbestätigung: zählt erst nach der Freigabe (Vorabankuendigungen liest nur freigegebene)
                app(Vorabankuendigungen::class)->ohneLaufVermerken($userId, $ankuendigung['mandat_id'], $ankuendigung['bankverbindung_id'],
                    $ankuendigung['betrag'], $ankuendigung['termin'], app(Kanalwahl::class)->fuer($partnerId, self::BEGRUESSUNG, $heute), $ergebnis['nachricht_id'], $heute);
                $ergebnis['angekuendigt'] = true;
            }

            return $ergebnis;
        });
    }

    /**
     * Mitteilung über einen abgelehnten Aufnahmeantrag in den Ausgang legen.
     *
     * @return array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    public function ablehnung(int $userId, int $partnerId, ?string $heute = null): array
    {
        $heute ??= now()->toDateString();

        return $this->inTransaktion('Ablehnung des Aufnahmeantrags mitteilen', $partnerId,
            fn (): array => $this->erzeugen($userId, $partnerId, self::ABLEHNUNG, [], $heute, 'Ablehnung'));
    }

    /**
     * Kündigungsbestätigung aus der Vorlage in den Ausgang legen; {{mitglied_bis}} nennt den gerade erfassten letzten Tag.
     * Kam die Kündigung per Mail ($eingangsmailId), geht die Bestätigung als Antwort darauf hinaus, im selben Faden und an
     * die Adresse, die Fundus vom Partner kennt (5.12.2026), sofern es eine E-Mail-Vorlage und einen Mailweg gibt.
     *
     * @return array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    public function kuendigungsbestaetigung(int $userId, int $partnerId, ?string $heute = null, ?int $eingangsmailId = null): array
    {
        $heute ??= now()->toDateString();

        return $this->inTransaktion('Kündigungsbestätigung erzeugen', $partnerId, function () use ($userId, $partnerId, $heute, $eingangsmailId): array {
            $mail = $eingangsmailId === null ? null : DB::table('eingangsmail')->where('id', $eingangsmailId)
                ->where(['partner_id' => $partnerId, 'art' => 'normal'])->whereNotNull('partner_geprueft_am')->first();
            $vorlage = $this->vorlagen(self::KUENDIGUNG)['email'] ?? null;
            $weg = app(Kanalwahl::class)->fuerKanal($partnerId, self::KUENDIGUNG, $heute, 'email');
            if ($mail instanceof \stdClass && $vorlage !== null && $weg->wirdVersendet()) {
                $id = app(Nachrichten::class)->erzeugen($partnerId, self::KUENDIGUNG, ['email' => $vorlage], $heute, [], $weg,
                    antwortAuf: app(Antworten::class)->faden($mail));
                if ($id !== null) {
                    app(Ausgang::class)->ablegen($id, $userId);

                    return ['nachricht_id' => $id, 'angekuendigt' => false, 'hinweis' => null];
                }
            }

            return $this->erzeugen($userId, $partnerId, self::KUENDIGUNG, [], $heute, 'Kündigungsbestätigung');
        });
    }

    /**
     * Bestätigung des Mandatswiderrufs an den Zahler in den Ausgang legen.
     *
     * @return array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    public function widerruf(int $userId, int $mandatId, string $ab, ?string $heute = null): array
    {
        $heute ??= now()->toDateString();
        $mandat = DB::table('sepa_mandat')->where('id', $mandatId)->first(['partner_id', 'mandatsreferenz']) ?? throw new \DomainException("SEPA-Mandat {$mandatId} gibt es nicht.");

        return $this->inTransaktion('Mandatswiderruf bestätigen', (int) $mandat->partner_id, fn (): array => $this->erzeugen($userId, (int) $mandat->partner_id,
            self::WIDERRUF, ['mandatsreferenz' => (string) $mandat->mandatsreferenz, 'widerruf_ab' => Anzeige::datum($ab)], $heute, 'Bestätigung des Widerrufs'));
    }

    /**
     * Mitteilung zum Kontowechsel am Mandat in den Ausgang legen; mit laufendem Jahresbeitrag zugleich Dauerankündigung.
     *
     * @return array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    public function kontowechsel(int $userId, int $mandatId, string $ab, ?string $heute = null): array
    {
        $heute ??= now()->toDateString();
        $mandat = DB::table('sepa_mandat')->where('id', $mandatId)->first(['partner_id', 'mandatsreferenz']) ?? throw new \DomainException("SEPA-Mandat {$mandatId} gibt es nicht.");
        $partnerId = (int) $mandat->partner_id;

        return $this->inTransaktion('Kontowechsel mitteilen', $partnerId, function () use ($userId, $mandatId, $mandat, $partnerId, $ab, $heute): array {
            $zustand = app(Mandate::class)->am($mandatId, max($ab, $heute));
            $konto = $zustand === null ? null : app(Bankverbindungen::class)->am((int) $zustand->bankverbindung_id, max($ab, $heute));
            [$einzug, $ankuendigung] = $this->einzug($mandatId, $ab, $heute);
            $werte = [
                'mandatsreferenz' => (string) $mandat->mandatsreferenz, 'wechsel_ab' => Anzeige::datum($ab),
                'iban_gekuerzt' => Vorabankuendigungen::ibanGekuerzt((string) ($konto->iban ?? '')),
                'kontoinhaber' => filled($konto?->kontoinhaber) ? (string) $konto->kontoinhaber : (string) Partner::zumStichtag($heute)->find($partnerId)?->anzeigename,
            ] + $einzug;

            return $this->ankuendigen($userId, $partnerId, $this->erzeugen($userId, $partnerId, self::KONTOWECHSEL, $werte, $heute, 'Mitteilung zum Kontowechsel'), $ankuendigung, self::KONTOWECHSEL, $heute);
        });
    }

    /**
     * Mitteilung über den geänderten Beitrag in den Ausgang legen; mit aktivem Beitragsmandat zugleich Dauerankündigung.
     *
     * @return array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    public function beitragsaenderung(int $userId, int $vereinbarungId, string $ab, ?string $heute = null): array
    {
        $heute ??= now()->toDateString();
        $vereinbarungen = app(Beitragsvereinbarungen::class);
        $v = $vereinbarungen->am($vereinbarungId, $ab) ?? throw new \DomainException("Beitragsvereinbarung {$vereinbarungId} gilt am {$ab} nicht.");
        $partnerId = (int) DB::table('mitgliedschaft')->where('id', $v->mitgliedschaft_id)->value('partner_id');

        return $this->inTransaktion('Beitragsänderung mitteilen', $partnerId, function () use ($userId, $vereinbarungId, $vereinbarungen, $v, $partnerId, $ab, $heute): array {
            $betrag = $vereinbarungen->jahresbetragAm($vereinbarungId, $ab);
            $lastschrift = $v->sepa_mandat_id !== null && $v->zahlweise === 'lastschrift';
            [$einzug, $ankuendigung] = $lastschrift ? $this->einzug((int) $v->sepa_mandat_id, $ab, $heute) : [Vorabankuendigungen::keinEinzug(), null];
            $werte = [
                'jahresbeitrag' => $betrag === null ? '' : Vorabankuendigungen::euroText($betrag),
                'rhythmus' => $betrag === null ? '' : (Beitragsvereinbarungen::RHYTHMEN[(string) $v->rhythmus] ?? 'jährlich'),
                'beitragsfrei' => $betrag === null ? 'ja' : '',
                'aenderung_ab' => Anzeige::datum($ab),
                'lastschrift' => $lastschrift ? 'ja' : '',
            ] + $einzug;

            return $this->ankuendigen($userId, $partnerId, $this->erzeugen($userId, $partnerId, self::BEITRAGSAENDERUNG, $werte, $heute, 'Mitteilung zur Beitragsänderung'), $ankuendigung, self::BEITRAGSAENDERUNG, $heute);
        });
    }

    /**
     * Mitteilung über die Streichung in den Ausgang legen; {{mitglied_bis}} nennt den gerade erfassten letzten Tag.
     *
     * @return array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    public function streichung(int $userId, int $partnerId, ?string $heute = null): array
    {
        $heute ??= now()->toDateString();

        return $this->inTransaktion('Streichung mitteilen', $partnerId,
            fn (): array => $this->erzeugen($userId, $partnerId, self::STREICHUNG, [], $heute, 'Mitteilung über die Streichung'));
    }

    /**
     * Mitteilung über den Ausschluss mit der Begründung des Verfahrens in den Ausgang legen.
     *
     * @return array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    public function ausschluss(int $userId, int $partnerId, ?string $heute = null): array
    {
        $heute ??= now()->toDateString();
        $begruendung = (string) DB::table('mitgliedschaft_ausschluss as a')->join('mitgliedschaft as m', 'm.id', '=', 'a.mitgliedschaft_id')
            ->where('m.partner_id', $partnerId)->whereNotNull('a.beschluss_id')->orderByDesc('a.id')->value('a.begruendung');

        return $this->inTransaktion('Ausschluss mitteilen', $partnerId,
            fn (): array => $this->erzeugen($userId, $partnerId, self::AUSSCHLUSS, ['ausschluss_begruendung' => $begruendung], $heute, 'Mitteilung über den Ausschluss'));
    }

    /**
     * Mitteilung nach dem Zusammenführen in den Ausgang legen (Fachkonzept 6.4, 26.11.2026). Sie geht an den
     * führenden Partner und nennt, was jetzt gespeichert ist, damit die Person es prüfen kann. Vom anderen Eintrag nur
     * Nummern: War es doch eine andere Person, stünden sonst deren Name und Anschrift im Brief.
     *
     * @param  array{bisherige_nummer: string, beendete_mitgliedschaft: string, ergaenzt: string}  $angaben
     * @return array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    public function zusammenfuehrung(int $userId, int $partnerId, array $angaben, ?string $heute = null): array
    {
        $heute ??= now()->toDateString();

        return $this->inTransaktion('Zusammenführung mitteilen', $partnerId,
            fn (): array => $this->erzeugen($userId, $partnerId, self::ZUSAMMENFUEHRUNG, $angaben + $this->gespeichert($partnerId, $heute), $heute, 'Mitteilung zur Zusammenführung'));
    }

    /**
     * Was über die Person gespeichert ist, als fertige Liste (wie {{forderungen}}), und der Eintritt
     *
     * @return array{mitglied_seit: string, gespeicherte_angaben: string}
     */
    private function gespeichert(int $partnerId, string $heute): array
    {
        $seit = DB::scalar(
            'select min(mitgliedschaft_eintritt(m.mitgliedschaft_id))::text from mitgliedschaft_am(?::date) m
              where m.partner_id = ? and m.mitglied',
            [$heute, $partnerId],
        );
        $anschrift = DB::selectOne(
            'select a.c_o, a.strasse, a.hausnummer, a.adresszusatz, a.plz, a.ort from partner_anschrift(?, ?::date) a where a.rang = 1',
            [$partnerId, $heute],
        );
        $wert = fn (string $anker, string $zustand, string $spalte): ?string => DB::table($anker.' as a')->join($zustand.' as z', 'z.'.$anker.'_id', '=', 'a.id')
            ->where('a.partner_id', $partnerId)->whereRaw('z.gueltig @> ?::date', [$heute])->orderBy('a.id')->value('z.'.$spalte);
        [$mandat] = $this->mandatswerte($partnerId, $heute);

        $zeilen = array_filter([
            'Mitglied seit' => $seit === null ? null : Anzeige::datum((string) $seit),
            'Anschrift' => $anschrift === null ? null : implode(', ', array_filter([
                $anschrift->c_o === null ? null : 'c/o '.$anschrift->c_o, trim($anschrift->strasse.' '.$anschrift->hausnummer), $anschrift->adresszusatz, trim($anschrift->plz.' '.$anschrift->ort),
            ], fn (?string $teil): bool => filled($teil))),
            'E-Mail' => DB::scalar('select e.adresse from partner_email(?, ?::date) e where e.rang = 1', [$partnerId, $heute]),
            'Telefon' => $wert('telefonnummer', 'telefonnummer_zustand', 'nummer'),
            'Lastschrift' => $mandat['mandatsreferenz'] === '' ? null : 'vom Konto '.$mandat['iban_gekuerzt'].', Mandatsreferenz '.$mandat['mandatsreferenz'],
        ], fn (?string $w): bool => filled($w));

        return [
            'mitglied_seit' => $seit === null ? '' : Anzeige::datum((string) $seit),
            'gespeicherte_angaben' => implode("\n", array_map(fn (string $was, string $w): string => "- {$was}: {$w}", array_keys($zeilen), $zeilen)),
        ];
    }

    /**
     * Einzugswerte für ein Beitragsmandat: Betrag und Termin des ersten Einzugs ab $ab, den eine Ankündigung von heute
     * mit dem Vorlauf noch schafft, und die Daten für die Dauerankündigung. Ohne Dauerankündigung oder ohne Beitrag
     * bleiben die Werte leer; den Satz dazu wählt die Vorlage mit {{#wenn dauerankuendigung}} (23.11.2026).
     *
     * @return array{0: array<string, string>, 1: array{mandat_id: int, bankverbindung_id: int, betrag: string, termin: string}|null}
     */
    private function einzug(int $mandatId, string $ab, string $heute): array
    {
        $zweck = DB::table('sepa_mandat')->where('id', $mandatId)->value('zweck');
        $ankuendigung = app(Vorabankuendigungen::class);
        $vorlauf = (int) $this->parameter->wert('lastschrift.vorabankuendigung_vorlauf_tage', $heute);
        $termin = $ankuendigung->naechsterBeitragstermin(max($ab, CarbonImmutable::parse($heute)->addDays($vorlauf)->toDateString()));
        $einzug = $zweck === 'beitrag' && (bool) $this->parameter->wert('lastschrift.dauerankuendigung', $termin) ? $ankuendigung->beitragseinzug($mandatId, $termin) : null;
        if ($einzug === null) {
            return [Vorabankuendigungen::keinEinzug(), null];
        }

        return [
            Vorabankuendigungen::einzugswerte($einzug['betrag'], $termin, true),
            ['mandat_id' => $mandatId, 'bankverbindung_id' => $einzug['bankverbindung_id'], 'betrag' => $einzug['betrag'], 'termin' => $termin],
        ];
    }

    /**
     * Die erzeugte Nachricht als Dauerankündigung ohne Lauf vermerken; zählt erst nach der Freigabe (wie die Begrüßung).
     *
     * @param  array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}  $ergebnis
     * @param  array{mandat_id: int, bankverbindung_id: int, betrag: string, termin: string}|null  $ankuendigung
     * @return array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    private function ankuendigen(int $userId, int $partnerId, array $ergebnis, ?array $ankuendigung, string $zweck, string $heute): array
    {
        if ($ergebnis['nachricht_id'] === null || $ankuendigung === null) {
            return $ergebnis;
        }
        app(Vorabankuendigungen::class)->ohneLaufVermerken($userId, $ankuendigung['mandat_id'], $ankuendigung['bankverbindung_id'],
            $ankuendigung['betrag'], $ankuendigung['termin'], app(Kanalwahl::class)->fuer($partnerId, $zweck, $heute), $ergebnis['nachricht_id'], $heute);
        $ergebnis['angekuendigt'] = true;

        return $ergebnis;
    }

    /**
     * Werte zum SEPA-Mandat für die Begrüßung und, wenn schon ein Jahresbeitrag darüber läuft, die Daten der
     * Dauerankündigung. Ohne aktives Beitragsmandat (oder ohne Gläubiger-ID) sind alle Werte leer; die Vorlage fragt
     * das mit {{#wenn mandatsreferenz}} ab (23.11.2026: Platzhalter liefern nur Werte).
     *
     * @return array{0: array<string, string>, 1: array{mandat_id: int, bankverbindung_id: int, betrag: string, termin: string}|null}
     */
    private function mandatswerte(int $partnerId, string $heute): array
    {
        $leer = ['mandatsreferenz' => '', 'erteilt_am' => '', 'iban_gekuerzt' => '', 'kontoinhaber' => '', 'glaeubiger_id' => ''];
        $mandat = DB::selectOne(
            "select m.sepa_mandat_id as id, m.mandatsreferenz, m.erteilt_am, m.bankverbindung_id from sepa_mandat_am(?::date) m
              where m.partner_id = ? and m.zweck = 'beitrag' and m.nutzbar
              order by m.erteilt_am desc, m.sepa_mandat_id desc limit 1",
            [$heute, $partnerId],
        );
        if ($mandat === null || blank($this->parameter->wert('lastschrift.glaeubiger_id', $heute))) {
            return [$leer + Vorabankuendigungen::keinEinzug(), null];
        }

        $konto = app(Bankverbindungen::class)->am((int) $mandat->bankverbindung_id, max($heute, (string) $mandat->erteilt_am));
        $werte = [
            'mandatsreferenz' => (string) $mandat->mandatsreferenz,
            'erteilt_am' => Anzeige::datum((string) $mandat->erteilt_am),
            'iban_gekuerzt' => Vorabankuendigungen::ibanGekuerzt((string) ($konto->iban ?? '')),
            'kontoinhaber' => filled($konto?->kontoinhaber) ? (string) $konto->kontoinhaber : (string) Partner::zumStichtag($heute)->find($partnerId)?->anzeigename,
            'glaeubiger_id' => (string) $this->parameter->wert('lastschrift.glaeubiger_id', $heute),
        ];

        // Erster Termin, den eine Ankündigung von heute mit dem Vorlauf noch schafft (wie die Mandatsbestätigung)
        $ankuendigung = app(Vorabankuendigungen::class);
        $vorlauf = (int) $this->parameter->wert('lastschrift.vorabankuendigung_vorlauf_tage', $heute);
        $termin = $ankuendigung->naechsterBeitragstermin(max((string) $mandat->erteilt_am, CarbonImmutable::parse($heute)->addDays($vorlauf)->toDateString()));
        $einzug = (bool) $this->parameter->wert('lastschrift.dauerankuendigung', $termin) ? $ankuendigung->beitragseinzug((int) $mandat->id, $termin) : null;
        if ($einzug === null) {
            return [$werte + Vorabankuendigungen::keinEinzug(), null];
        }

        return [
            $werte + Vorabankuendigungen::einzugswerte($einzug['betrag'], $termin, true),
            ['mandat_id' => (int) $mandat->id, 'bankverbindung_id' => $einzug['bankverbindung_id'], 'betrag' => $einzug['betrag'], 'termin' => $termin],
        ];
    }

    /**
     * @param  array<string, string>  $werte
     * @return array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    private function erzeugen(int $userId, int $partnerId, string $zweck, array $werte, string $heute, string $was): array
    {
        $grund = $this->nichtMoeglich($zweck);
        if ($grund !== null) {
            return ['nachricht_id' => null, 'angekuendigt' => false, 'hinweis' => "Keine {$was}: {$grund}."];
        }
        $weg = app(Kanalwahl::class)->fuer($partnerId, $zweck, $heute);
        if (! $weg->wirdVersendet()) {
            return ['nachricht_id' => null, 'angekuendigt' => false, 'hinweis' => "Keine {$was}: {$weg->ausgeschlossen}."];
        }
        $id = app(Nachrichten::class)->erzeugen($partnerId, $zweck, $this->vorlagen($zweck), $heute, $werte, $weg);
        if ($id === null) {
            return ['nachricht_id' => null, 'angekuendigt' => false,
                'hinweis' => "Keine {$was}: Für ".($weg->kanal === 'email' ? 'E-Mail' : 'Brief').' gibt es keine passende Vorlage (Post & Dokumente › Texte).'];
        }
        app(Ausgang::class)->ablegen($id, $userId);

        return ['nachricht_id' => $id, 'angekuendigt' => false, 'hinweis' => null];
    }

    /**
     * @param  callable(): array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}  $schritt
     * @return array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    private function inTransaktion(string $vorgang, int $partnerId, callable $schritt): array
    {
        return DB::transaction(function () use ($vorgang, $partnerId, $schritt): array {
            // Läuft schon der Vorgang des Aufrufers (z. B. die Aufnahme), bleibt dessen Kontext für das Protokoll.
            // Gefragt wird nach dem Vorgang selbst, nicht nach einer offenen Transaktion: Eine Transaktion ohne Vorgang
            // gäbe sonst Protokolleinträge ohne Änderungsart (Kontextpflicht, E-07).
            if (Kontext::aktuell()['aenderungsart'] === null) {
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, $vorgang, bezug: 'partner:'.$partnerId);
            }

            return $schritt();
        });
    }
}
