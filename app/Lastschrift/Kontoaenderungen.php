<?php

declare(strict_types=1);

namespace App\Lastschrift;

use App\Altdaten\Bereinigung;
use App\Beitraege\Beitragsvereinbarungen;
use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Kassenbuch\Geldkonten;
use App\Models\User;
use App\Portal\Aenderungsmeldungen;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Neue Bankverbindung aus dem Mitgliederportal (Fachkonzept 15.2, 8.1, 8.2): Ein Mitglied meldet eine neue IBAN und
 * erteilt dafür ein neues Online-Mandat. Eine neue IBAN erbt kein altes Mandat (Entscheidung 18.11.2026):
 * Das Mitglied bestätigt den Wortlaut des Vereins noch einmal, Fundus speichert ihn als Dokument.
 *
 *   beantragen()   legt den Antrag an (Tabelle bankverbindung_aenderung, Mandat-Dokument). Verlangt der Verein die
 *                  Freigabe (Vereinsparameter freigabe.portal_bankverbindung, Vorgabe an), bleibt er offen und
 *                  die bisherige Bankverbindung gilt weiter. Sonst folgt sofort die Übernahme.
 *   ausOnlineantrag()  legt ihn aus einem Online-Mitgliedsantrag an, dessen Mandat bei der Übernahme nicht entstand.
 *   uebernehmen()  legt Bankverbindung und Mandat an, stellt die Beitragsvereinbarungen um, die das alte Mandat
 *                  nutzten, widerruft das alte Mandat und beendet die alte Bankverbindung, jeweils zum Stichtag.
 *   ablehnen()     lehnt mit Grund ab; das Mitglied erfährt es.
 *
 * Die Übernahme ist ein Vorgang im Änderungsprotokoll („Neue Bankverbindung aus dem Portal übernommen“, Bezug
 * `bankverbindung_aenderung:<id>`), mit der Quelle „Portal“ bei Übernahme ohne Freigabe, sonst „Verwaltung“.
 */
final class Kontoaenderungen
{
    public function __construct(
        private readonly Bankverbindungen $bankverbindungen,
        private readonly Mandate $mandate,
        private readonly Mandatstext $mandatstext,
        private readonly Beitragsvereinbarungen $vereinbarungen,
        private readonly Freigaben $freigaben,
        private readonly Dokumente $dokumente,
        private readonly Aenderungsmeldungen $meldungen,
    ) {}

    /** Gibt es ein Online-Mandat im Portal? Dafür muss der Verein Gläubiger-ID, Namen bei der Bank und Wortlaut haben. */
    public function moeglich(string $stichtag): bool
    {
        return $this->mandatstext->verfuegbar($stichtag);
    }

    public function istOffen(int $id): bool
    {
        return DB::table('bankverbindung_aenderung')->where('id', $id)->value('status') === 'offen';
    }

    /** Der Wortlaut, den das Mitglied sieht und bestätigt. */
    public function wortlaut(string $stichtag): string
    {
        return $this->mandatstext->text($stichtag);
    }

    /**
     * Die Bankverbindung, die heute für Lastschriften gilt (Kontoinhaber, IBAN), und der offene Antrag, falls es einen gibt.
     *
     * @return array{iban: ?string, kontoinhaber: ?string, offen: ?\stdClass}
     */
    public function stand(int $partnerId): array
    {
        $bv = DB::table('bankverbindung as b')->join('bankverbindung_zustand as z', 'z.bankverbindung_id', '=', 'b.id')
            ->where('b.partner_id', $partnerId)->whereRaw('z.gueltig @> current_date')->orderByDesc('b.id')->first(['z.iban_verschluesselt', 'z.kontoinhaber']);
        $offen = DB::table('bankverbindung_aenderung')->where('partner_id', $partnerId)->where('status', 'offen')->first(['id', 'gilt_ab', 'eingegangen_am']);

        return ['iban' => Iban::entschluesseln($bv?->iban_verschluesselt), 'kontoinhaber' => $bv?->kontoinhaber, 'offen' => $offen];
    }

    /**
     * @param  array{kontoinhaber?: ?string, iban: string, bic?: ?string}  $eingabe  Kontoinhaber nur, wenn er vom Mitglied abweicht
     * @return int die ID des Antrags
     *
     * @throws \DomainException bei ungültigen Angaben oder wenn es schon einen offenen Antrag gibt
     */
    public function beantragen(User $konto, int $partnerId, array $eingabe, string $ab): int
    {
        return $this->antrag($konto, null, $partnerId, $eingabe, $ab);
    }

    /**
     * Mandat über den Einmalcode eines Briefs (11.4): für Beiträge, die die Person bisher selbst zahlt. Der Code beweist nur,
     * dass jemand den Brief hat; darum prüft die Verwaltung jeden solchen Antrag, auch wenn sie im Portal darauf verzichtet.
     *
     * @param  array{kontoinhaber?: ?string, iban: string, bic?: ?string}  $eingabe
     * @return int die ID des Antrags
     */
    public function mitCodeBeantragen(int $umstellcodeId, int $partnerId, array $eingabe): int
    {
        if (! $this->fehltMandat($partnerId, now()->toDateString())) {
            throw new \DomainException('Für Sie ist hier kein Lastschriftmandat nötig. Bitte wenden Sie sich an den Verein, wenn Sie Ihre Bankverbindung ändern möchten.');
        }

        return $this->antrag(null, $umstellcodeId, $partnerId, $eingabe, now()->toDateString());
    }

    /**
     * Mandat aus einem Online-Mitgliedsantrag (8.2, 15.1; Audit 22.12.2026, N2): Wer den Antrag übernimmt, darf oft keine
     * Bankdaten ändern. Dann wartet das Mandat hier auf die Kasse. Dokument und Wortlaut stammen aus dem Antrag. Das
     * Mitglied bekommt keine Meldung wie beim Portal, weil es noch gar keine Bankverbindung hatte, die sich ändert.
     *
     * @param  \stdClass  $eingang  Zeile aus formulareingang, schon mit der Person verknüpft
     * @param  array<string, string>  $a  entschlüsselte Angaben
     * @return int die ID des Antrags
     */
    public function ausOnlineantrag(\stdClass $eingang, int $partnerId, array $a, string $ab): int
    {
        if ($this->stand($partnerId)['offen'] !== null) {
            throw new \DomainException('Für diese Person liegt schon ein Antrag auf eine neue Bankverbindung vor (Beiträge & Lastschrift › Kontoänderungen). Bitte zuerst dort entscheiden.');
        }
        // Kontoinhaber nur als Text, wenn er vom Mitglied abweicht (Eltern zahlen); sonst bleibt das Feld leer (8.2)
        $angaben = [
            'kontoinhaber' => Bereinigung::kontoinhaberIstMitglied($a['kontoinhaber'], $a['vorname'], $a['nachname']) ? '' : $a['kontoinhaber'],
            'iban' => $a['iban'], 'bic' => $a['bic'] ?? '', 'mandatstext' => $a['mandatstext'],
            'mandatstext_fassung' => $a['mandatstext_fassung'], 'glaeubiger_id' => $a['glaeubiger_id'],
        ];

        return DB::transaction(function () use ($eingang, $partnerId, $angaben, $ab): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Mandat aus dem Online-Antrag an die Kasse gegeben', bezug: 'formulareingang:'.$eingang->id);

            return (int) DB::table('bankverbindung_aenderung')->insertGetId([
                'partner_id' => $partnerId, 'formulareingang_id' => $eingang->id, 'gilt_ab' => $ab, 'dokument_id' => $eingang->mandat_dokument_id,
                'angaben' => json_encode(Iban::inAngabenVerschluesseln($angaben), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
        });
    }

    /** Der Aufnahmeantrag ist abgelehnt: Das wartende Mandat daraus braucht niemand mehr, die Bankdaten verschwinden aus der Liste. */
    public function aufnahmeAbgelehnt(int $mitgliedschaftId): void
    {
        DB::transaction(function () use ($mitgliedschaftId): void {
            $id = DB::table('bankverbindung_aenderung as k')->join('formulareingang as f', 'f.id', '=', 'k.formulareingang_id')
                ->where('f.mitgliedschaft_id', $mitgliedschaftId)->where('k.status', 'offen')->value('k.id');
            if ($id !== null && Auth::id() !== null) {
                $this->alsAbgelehnt((int) $id, 'Der Aufnahmeantrag wurde abgelehnt.', (int) Auth::id());
            }
        });
    }

    /** Wie viele Anträge warten: Mandate aus Online-Anträgen oder neue Bankverbindungen (Portal, Code im Brief) */
    public function anzahlOffen(bool $ausOnlineantrag): int
    {
        return DB::table('bankverbindung_aenderung')->where('status', 'offen')
            ->when($ausOnlineantrag, fn ($q) => $q->whereNotNull('formulareingang_id'), fn ($q) => $q->whereNull('formulareingang_id'))->count();
    }

    /** Zahlt die Person einen laufenden Beitrag selbst, obwohl der Verein einziehen könnte, und läuft kein Antrag? */
    public function fehltMandat(int $partnerId, string $tag): bool
    {
        return $this->moeglich($tag) && $this->stand($partnerId)['offen'] === null && $this->selbstgezahlt($partnerId, $tag) !== [];
    }

    /**
     * @param  bool  $auchOhneMandat  auch Vereinbarungen, die auf Lastschrift stehen, denen aber das Mandat fehlt
     * @return list<\stdClass> laufende Beitragsvereinbarungen, die die Person überweist oder bar zahlt: id, ab
     */
    private function selbstgezahlt(int $partnerId, string $tag, bool $auchOhneMandat = false): array
    {
        $ohneMandat = $auchOhneMandat ? "or (z.zahlweise = 'lastschrift' and z.sepa_mandat_id is null)" : '';

        return array_values(DB::select(
            "select v.id, greatest(lower(z.gueltig), ?::date)::text as ab from beitragsvereinbarung v join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = v.id
               join mitgliedschaft m on m.id = v.mitgliedschaft_id
              where m.partner_id = ? and (z.zahlweise in ('ueberweisung', 'bar') {$ohneMandat})
                and z.gueltig && daterange(?::date, null) order by v.id, lower(z.gueltig)", [$tag, $partnerId, $tag]));
    }

    /** @param  array{kontoinhaber?: ?string, iban: string, bic?: ?string}  $eingabe */
    private function antrag(?User $konto, ?int $umstellcodeId, int $partnerId, array $eingabe, string $ab): int
    {
        $quelle = $konto === null ? Quelle::Formular : Quelle::Portal;
        $heute = now()->toDateString();
        if ($ab < $heute) {
            throw new \DomainException('Im Portal gilt eine Änderung frühestens ab heute.');
        }
        if (! $this->moeglich($heute)) {
            throw new \DomainException('Ein Lastschriftmandat ist hier zurzeit nicht möglich. Bitte melden Sie sich beim Verein.');
        }
        $iban = Geldkonten::ibanOhneLeerzeichen($eingabe['iban']);
        if (! Geldkonten::ibanGueltig($iban)) {
            throw new \DomainException('Die IBAN stimmt nicht: Länge oder Prüfziffer passen nicht.');
        }
        $inhaber = trim((string) ($eingabe['kontoinhaber'] ?? ''));
        if (mb_strlen($inhaber) > 70) {
            throw new \DomainException('Der Kontoinhaber hat höchstens 70 Zeichen (SEPA-Format).');
        }
        $bic = strtoupper((string) preg_replace('/\s+/', '', (string) ($eingabe['bic'] ?? '')));
        if ($bic !== '' && preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic) !== 1) {
            throw new \DomainException('Die BIC hat nicht das richtige Format (8 oder 11 Zeichen).');
        }
        $stand = $this->stand($partnerId);
        if ($stand['offen'] !== null) {
            throw new \DomainException('Ihr Antrag vom '.Anzeige::datum((string) $stand['offen']->eingegangen_am).' wird noch geprüft. Danach können Sie wieder ändern.');
        }
        if ($stand['iban'] === $iban) {
            throw new \DomainException('Diese IBAN ist schon bei uns hinterlegt.');
        }

        $text = $this->mandatstext->text($heute);
        $angaben = [
            'kontoinhaber' => $inhaber, 'iban' => $iban, 'bic' => $bic, 'mandatstext' => $text,
            'mandatstext_fassung' => Mandatstext::fassung($text, $heute, $konto === null ? 'Code im Brief' : 'Mitgliederportal'),
            'glaeubiger_id' => $this->mandatstext->glaeubigerId($heute),
        ];

        $id = DB::transaction(function () use ($konto, $umstellcodeId, $quelle, $partnerId, $ab, $angaben): int {
            $dokumentId = $this->ablegen($partnerId, $angaben, $quelle);
            Kontext::vorgang(Aenderungsart::Ersterfassung, $quelle, $konto === null ? 'Lastschriftmandat über den Code im Brief beantragt' : 'Neue Bankverbindung im Portal beantragt');
            $id = (int) DB::table('bankverbindung_aenderung')->insertGetId([
                'partner_id' => $partnerId, 'konto_id' => $konto?->id, 'umstellcode_id' => $umstellcodeId, 'gilt_ab' => $ab, 'dokument_id' => $dokumentId,
                'angaben' => json_encode(Iban::inAngabenVerschluesseln($angaben), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
            $this->dokumente->partnerBezug($dokumentId, $partnerId, Bezugsrolle::Betrifft);

            return $id;
        });

        if ($konto !== null && ! $this->freigaben->verlangt(Freigabeaktion::PortalBankverbindung, $heute)) {
            $this->uebernehmen($id, null);

            return $id;
        }
        $this->meldungen->melden($partnerId, 'Ihr Antrag auf eine neue Bankverbindung', [
            'Neue IBAN: '.self::maskiert($iban),
            'Gilt ab: '.Anzeige::datum($ab),
            'Der Verein prüft den Antrag. Bis dahin gilt Ihre bisherige Bankverbindung. Sie hören von uns.',
        ]);

        return $id;
    }

    /**
     * Den Antrag übernehmen. Gilt der Wunschtag schon nicht mehr (die Prüfung dauerte), gilt die Änderung ab heute.
     *
     * @param  int|null  $userId  die prüfende Person; null = automatisch, weil der Verein keine Freigabe verlangt
     *
     * @throws \DomainException wenn der Antrag nicht offen ist oder eine Regel verletzt wird (dann bleibt alles, wie es war)
     */
    public function uebernehmen(int $id, ?int $userId): void
    {
        /** @var array{partner: int, iban: string, ab: string, online: bool} $ergebnis */
        $ergebnis = DB::transaction(function () use ($id, $userId): array {
            $antrag = DB::table('bankverbindung_aenderung')->where('id', $id)->lockForUpdate()->first();
            if (! $antrag instanceof \stdClass || $antrag->status !== 'offen') {
                throw new \DomainException('Dieser Antrag ist schon erledigt.');
            }
            /** @var array<string, string> $a */
            $a = Iban::inAngabenEntschluesseln(json_decode((string) $antrag->angaben, true, 512, JSON_THROW_ON_ERROR));
            $heute = now()->toDateString();
            $ab = max((string) $antrag->gilt_ab, $heute);
            $partnerId = (int) $antrag->partner_id;
            $online = $antrag->formulareingang_id !== null;
            // Das Mandat aus dem Online-Antrag gilt, seit die Person ihre Adresse bestätigt hat, nicht erst seit der Übernahme
            $erteiltAm = $online ? (string) $antrag->gilt_ab : $heute;
            $kommentar = $online ? 'Online-Mitgliedsantrag' : 'Neue Bankverbindung aus dem Portal';

            $neu = Kontext::vorrang(Aenderungsart::Fortschreibung, $userId === null ? Quelle::Portal : Quelle::Verwaltung,
                $online ? 'Mandat aus dem Online-Antrag übernommen' : 'Neue Bankverbindung aus dem Portal übernommen', "bankverbindung_aenderung:{$id}",
                function () use ($id, $userId, $antrag, $a, $ab, $partnerId, $online, $erteiltAm, $kommentar): array {
                    $alteMandate = $this->laufendeMandate($partnerId, $ab);
                    $inhaber = $a['kontoinhaber'] === '' ? null : $a['kontoinhaber'];
                    $bv = $this->bankverbindungen->anlegen($partnerId, $erteiltAm, $inhaber, $a['iban'], $a['bic'] === '' ? null : $a['bic'], $kommentar);
                    $mandat = $this->mandate->erteilen($partnerId, $bv, $erteiltAm, $a['mandatstext_fassung'], erteilungsweg: 'online',
                        dokumentId: (int) $antrag->dokument_id, kommentar: match (true) {
                            $online => $kommentar,
                            $antrag->umstellcode_id !== null => 'Über den Code im Brief erteilt',
                            default => 'Im Mitgliederportal erteilt',
                        });

                    $this->vereinbarungenUmstellen($alteMandate, $mandat, $ab);
                    $this->altesBeenden($alteMandate, $bv, $ab);
                    if ($online || $antrag->umstellcode_id !== null) {
                        foreach ($this->selbstgezahlt($partnerId, $ab, $online) as $z) {
                            $this->vereinbarungen->aendern((int) $z->id, (string) $z->ab, ['zahlweise' => 'lastschrift', 'sepa_mandat_id' => $mandat], Folgezustaende::Erhalten,
                                $online ? 'Mandat aus dem Online-Antrag' : 'Mandat über den Code im Brief erteilt');
                        }
                    }

                    DB::table('bankverbindung_aenderung')->where('id', $id)->update([
                        'status' => 'uebernommen', 'erledigt_am' => now(), 'erledigt_von' => $userId,
                        'bankverbindung_id' => $bv, 'sepa_mandat_id' => $mandat, 'angaben' => null,
                    ]);

                    return ['iban' => $a['iban'], 'ab' => $ab, 'online' => $online];
                },
            );

            return ['partner' => $partnerId] + $neu;
        });

        if ($ergebnis['online']) {
            return;
        }
        $this->meldungen->melden($ergebnis['partner'], 'Ihre Bankverbindung', [
            'Neue IBAN: '.self::maskiert((string) $ergebnis['iban']),
            'Gilt ab: '.Anzeige::datum((string) $ergebnis['ab']),
            'Das Lastschriftmandat dazu haben Sie online erteilt; Ihre Mandatsreferenz erhalten Sie mit der nächsten Vorabankündigung.',
        ]);
    }

    /** @throws \DomainException wenn der Antrag nicht offen ist */
    public function ablehnen(int $id, string $grund, int $userId): void
    {
        $grund = trim($grund);
        if ($grund === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        $antrag = DB::transaction(fn (): \stdClass => $this->alsAbgelehnt($id, $grund, $userId));
        // Beim Online-Antrag gab es noch keine Bankverbindung, die sich ändert; hier spricht die Kasse selbst mit der Person
        if ($antrag->formulareingang_id !== null) {
            return;
        }

        $this->meldungen->melden((int) $antrag->partner_id, 'Ihr Antrag auf eine neue Bankverbindung', [
            'Wir konnten den Antrag leider nicht übernehmen.',
            "Grund: {$grund}",
            'Ihre bisherige Bankverbindung gilt weiter. Bei Fragen melden Sie sich bitte beim Verein.',
        ]);
    }

    private function alsAbgelehnt(int $id, string $grund, int $userId): \stdClass
    {
        $antrag = DB::table('bankverbindung_aenderung')->where('id', $id)->lockForUpdate()->first();
        if (! $antrag instanceof \stdClass || $antrag->status !== 'offen') {
            throw new \DomainException('Dieser Antrag ist schon erledigt.');
        }
        Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung,
            $antrag->formulareingang_id === null ? 'Antrag auf neue Bankverbindung abgelehnt' : 'Mandat aus dem Online-Antrag abgelehnt', bezug: "bankverbindung_aenderung:{$id}");
        DB::table('bankverbindung_aenderung')->where('id', $id)->update([
            'status' => 'abgelehnt', 'erledigt_am' => now(), 'erledigt_von' => $userId, 'abgelehnt_grund' => $grund, 'angaben' => null,
        ]);

        return $antrag;
    }

    /**
     * Offene Anträge mit Name und Wunschtag, die ältesten zuerst; ohne IBAN (die steht nur im Dokument).
     *
     * @return list<array<string, mixed>>
     */
    public function offene(): array
    {
        return $this->liste(false);
    }

    /**
     * Offene Anträge (älteste zuerst) oder erledigte (neueste zuerst, mit Ergebnis, wer und Ablehnungsgrund).
     *
     * @return list<array<string, mixed>>
     */
    public function liste(bool $erledigte): array
    {
        return array_values(array_map(fn (\stdClass $z): array => (array) $z, DB::select(
            "select k.id, k.partner_id, k.gilt_ab::text as gilt_ab, k.eingegangen_am::text as eingegangen_am, k.dokument_id,
                    (select max(v.id) from dokument_version v where v.dokument_id = k.dokument_id) as version_id,
                    case when k.formulareingang_id is not null then 'Online-Antrag' when k.umstellcode_id is null then 'Portal' else 'Code im Brief' end as weg,
                    coalesce((select pn.anzeigename from partner_name_am(k.partner_id, current_date) pn), '') as name,
                    k.status, k.erledigt_am, k.erledigt_von, k.abgelehnt_grund
               from bankverbindung_aenderung k
              where (k.status = 'offen') <> ?
              order by case when ? then k.erledigt_am end desc nulls last, k.eingegangen_am",
            [$erledigte, $erledigte],
        )));
    }

    /**
     * Die Angaben eines offenen Antrags, für die Prüfung durch die Verwaltung (nur mit „Bankdaten sehen“ anzeigen).
     *
     * @return array<string, string>|null
     */
    public function angaben(int $id): ?array
    {
        $roh = DB::table('bankverbindung_aenderung')->where('id', $id)->where('status', 'offen')->value('angaben');

        /** @var array<string, string>|null */
        return $roh === null ? null : Iban::inAngabenEntschluesseln(json_decode((string) $roh, true, 512, JSON_THROW_ON_ERROR));
    }

    /** "DE12500105170648489890" → "DE12 … 9890": reicht zum Wiedererkennen, ohne die ganze IBAN in eine Mail zu schreiben */
    public static function maskiert(string $iban): string
    {
        return strlen($iban) <= 8 ? $iban : substr($iban, 0, 4).' … '.substr($iban, -4);
    }

    /**
     * Mandate des Mitglieds für Beiträge, die am Tag gelten (aktiv oder gesperrt): Sie werden ersetzt.
     *
     * @return list<array{id: int, bankverbindung_id: int}>
     */
    private function laufendeMandate(int $partnerId, string $ab): array
    {
        return array_values(array_map(fn (\stdClass $z): array => ['id' => (int) $z->id, 'bankverbindung_id' => (int) $z->bankverbindung_id], DB::select(
            "select m.id, z.bankverbindung_id from sepa_mandat m join sepa_mandat_zustand z on z.sepa_mandat_id = m.id
              where m.partner_id = ? and m.zweck = 'beitrag' and z.status in ('aktiv', 'gesperrt') and z.gueltig @> ?::date
              order by m.id",
            [$partnerId, $ab],
        )));
    }

    /**
     * Wer das alte Mandat nutzte, nutzt ab dem Stichtag das neue; spätere Zustände der Vereinbarung ebenso.
     *
     * @param  list<array{id: int, bankverbindung_id: int}>  $alteMandate
     */
    private function vereinbarungenUmstellen(array $alteMandate, int $neuesMandat, string $ab): void
    {
        foreach ($alteMandate as $alt) {
            $zeilen = DB::select(
                'select beitragsvereinbarung_id as id, lower(gueltig)::text as ab from beitragsvereinbarung_zustand
                  where sepa_mandat_id = ? and gueltig && daterange(?::date, null) order by beitragsvereinbarung_id, lower(gueltig)',
                [$alt['id'], $ab],
            );
            foreach ($zeilen as $z) {
                $this->vereinbarungen->aendern((int) $z->id, max((string) $z->ab, $ab), ['sepa_mandat_id' => $neuesMandat], Folgezustaende::Erhalten, 'Neues Mandat aus dem Portal');
            }
        }
    }

    /**
     * Die alten Mandate enden zum Stichtag, ihre Bankverbindungen auch, es sei denn, ein anderes Mandat nutzt sie noch.
     *
     * @param  list<array{id: int, bankverbindung_id: int}>  $alteMandate
     */
    private function altesBeenden(array $alteMandate, int $neueBankverbindung, string $ab): void
    {
        foreach ($alteMandate as $alt) {
            $this->mandate->widerrufen($alt['id'], $ab, 'Ersetzt durch ein neues Online-Mandat im Mitgliederportal', 'Neue Bankverbindung aus dem Portal');
        }
        foreach (array_unique(array_column($alteMandate, 'bankverbindung_id')) as $bv) {
            $genutzt = DB::scalar(
                "select exists (select 1 from sepa_mandat_zustand where bankverbindung_id = ? and status in ('aktiv', 'gesperrt') and gueltig && daterange(?::date, null))",
                [$bv, $ab],
            );
            if ($bv !== $neueBankverbindung && ! $genutzt) {
                $this->bankverbindungen->beenden($bv, $ab, 'Ersetzt durch eine neue Bankverbindung aus dem Portal');
            }
        }
    }

    /**
     * Wortlaut und Bankdaten als XML-Dokument ablegen: unveränderliches Systemdokument (Dokumentklasse „SEPA-Mandat“).
     *
     * @param  array<string, string>  $angaben
     */
    private function ablegen(int $partnerId, array $angaben, Quelle $quelle): int
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        $wurzel = $dom->createElement('bankverbindung_aenderung');
        $dom->appendChild($wurzel);
        foreach (['quelle' => $quelle === Quelle::Portal ? 'Mitgliederportal' : 'Code im Brief', 'partner_id' => (string) $partnerId, 'erteilt_am' => now()->toIso8601String()] as $name => $wert) {
            $wurzel->appendChild($dom->createElement($name))->appendChild($dom->createTextNode($wert));
        }
        $knoten = $dom->createElement('angaben');
        $wurzel->appendChild($knoten);
        foreach ($angaben as $feld => $wert) {
            $knoten->appendChild($dom->createElement($feld))->appendChild($dom->createTextNode($wert));
        }

        $datei = tempnam(sys_get_temp_dir(), 'bankverbindung_aenderung');
        if ($datei === false) {
            throw new \RuntimeException('Keine Zwischendatei möglich.');
        }
        try {
            file_put_contents($datei, (string) $dom->saveXML());

            return $this->dokumente->ablegen($datei, 'SEPA-Mandat Portal '.now()->format('Y-m-d His').'.xml', 'SEPA-Mandat '.($quelle === Quelle::Portal ? 'im Portal' : 'über den Code im Brief').' erteilt (Partner '.$partnerId.')',
                Eingangsweg::Portal, now()->toDateString(), 'sepa_mandat', quelle: $quelle);
        } finally {
            @unlink($datei);
        }
    }
}
