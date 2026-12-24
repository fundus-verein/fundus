<?php

declare(strict_types=1);

namespace App\Antraege;

use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungszeile;
use App\Lastschrift\Bankverbindungen;
use App\Models\Partner;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vorstand\Beschluesse;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Auszahlung bewilligter Fördermittel (Fachkonzept 13.7), auch in Raten.
 *
 * Fundus überweist nicht selbst: Entweder überweist die Kasse von Hand im Online-Banking, oder die Auszahlung
 * nennt eine Bankverbindung des Empfängers und kommt nach der Freigabe in die Überweisungsdatei (pain.001, wie
 * Auslagen und Guthaben, 10.13; Abkürzung A9). Den Kontoumsatz bucht „Buchen …“ an der Auszahlung oder der
 * Buchen-Dialog der Kontoumsätze; beide belegen Partner, Projekt und Text aus dem Antrag vor und vermerken die
 * Buchung an der Auszahlung. Eine Auszahlung zählt erst, wenn eine zweite Person sie freigibt (I63); für eine
 * Kleinförderung gilt die eigene Freigabe-Einstellung (13.9, I45). Ist die Freigabe abgeschaltet,
 * gibt die erfassende Person selbst frei, gekennzeichnet für die Nachkontrolle (I64).
 *
 * Mit der ersten Freigabe steht der Antrag auf „ausgezahlt“, mit der letzten Rate auf
 * „Verwendungsnachweis offen“, und der Beschluss ist erledigt.
 */
final class Auszahlungen
{
    public function __construct(
        private readonly Antraege $antraege,
        private readonly Freigaben $freigaben,
        private readonly Berechtigungen $berechtigungen,
        private readonly Beschluesse $beschluesse,
        private readonly Buchungen $buchungen,
        private readonly Bankverbindungen $bankverbindungen,
    ) {}

    /**
     * @return int die ID der Auszahlung
     */
    public function erfassen(int $antragId, string $betrag, string $ausgezahltAm, ?string $kommentar = null, ?int $bankverbindungId = null): int
    {
        $userId = $this->angemeldet();
        $heute = now()->toDateString();
        if (! $this->berechtigungen->darf($userId, Recht::AntraegeBearbeiten, $heute)
            && ! $this->berechtigungen->darf($userId, Recht::KassenbuchBuchen, $heute)) {
            throw new \DomainException('Eine Auszahlung erfasst, wer Anträge bearbeitet oder das Kassenbuch führt.');
        }
        if (Foerderrichtlinie::cent($betrag) <= 0) {
            throw new \DomainException('Der Betrag muss größer als 0 sein.');
        }
        if (Foerderrichtlinie::cent($betrag) > Foerderrichtlinie::cent($this->offen($antragId))) {
            throw new \DomainException('Bewilligt und noch nicht ausgezahlt sind nur '.Anzeige::euro($this->offen($antragId)).'.');
        }
        $status = $this->antraege->status($antragId);
        if (! in_array($status, [Antragsstatus::ZusageVersandt, Antragsstatus::Ausgezahlt], true)) {
            throw new \DomainException("Auszahlen geht erst nach der Zusage (Stand „{$status->bezeichnung()}“).");
        }
        if ($bankverbindungId !== null && $this->bankverbindungen->am($bankverbindungId, $heute) === null) {
            throw new \DomainException('Die gewählte Bankverbindung gilt heute nicht.');
        }
        $sofort = ! $this->freigaben->verlangt($this->aktion($antragId), $heute);
        $nummer = $this->antraege->antrag($antragId)->nummer;

        return DB::transaction(function () use ($antragId, $betrag, $ausgezahltAm, $kommentar, $userId, $sofort, $nummer, $bankverbindungId): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, "Auszahlung zu Antrag {$nummer}", kommentar: self::leerAlsNull($kommentar));
            $id = (int) DB::table('antrag_auszahlung')->insertGetId([
                'antrag_id' => $antragId, 'betrag' => $betrag, 'ausgezahlt_am' => $ausgezahltAm,
                'kommentar' => self::leerAlsNull($kommentar), 'erfasst_von' => $userId, 'ohne_zweitfreigabe' => $sofort,
                'bankverbindung_id' => $bankverbindungId,
            ]);
            if ($sofort) {
                $this->freigabeEintragen($id, $antragId, $userId);
            }

            return $id;
        });
    }

    /** Eine zweite Person gibt frei (I63); erst dann zählt die Auszahlung. */
    public function freigeben(int $auszahlungId): void
    {
        $userId = $this->freigabeberechtigt();
        DB::transaction(function () use ($auszahlungId, $userId): void {
            $auszahlung = $this->offeneAuszahlung($auszahlungId);
            if (! $this->freigaben->darfFreigeben((int) $auszahlung->erfasst_von, $userId)) {
                throw new \DomainException('Freigeben muss eine andere Person als die, die die Auszahlung erfasst hat (Vier-Augen-Prinzip).');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Auszahlung freigeben');
            $this->freigabeEintragen($auszahlungId, (int) $auszahlung->antrag_id, $userId);
        });
    }

    public function ablehnen(int $auszahlungId, string $grund): void
    {
        $userId = $this->freigabeberechtigt();
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund für die Ablehnung angeben.');
        }
        DB::transaction(function () use ($auszahlungId, $userId, $grund): void {
            $auszahlung = $this->offeneAuszahlung($auszahlungId);
            if (! $this->freigaben->darfFreigeben((int) $auszahlung->erfasst_von, $userId)) {
                throw new \DomainException('Ablehnen muss eine andere Person als die, die die Auszahlung erfasst hat (Vier-Augen-Prinzip).');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Auszahlung ablehnen', kommentar: trim($grund));
            DB::table('antrag_auszahlung')->where('id', $auszahlungId)->update([
                'freigabe_am' => DB::raw('now()'), 'freigabe_von' => $userId, 'freigabe_ergebnis' => 'abgelehnt', 'freigabe_grund' => trim($grund),
            ]);
        });
    }

    /** Bewilligter Betrag (letzte Entscheidung mit Betrag) */
    public function bewilligt(int $antragId): string
    {
        $betrag = DB::table('antrag_entscheidung')->where('antrag_id', $antragId)->whereNotNull('betrag')->orderByDesc('id')->value('betrag');

        return Foerderrichtlinie::betrag(Foerderrichtlinie::cent((string) ($betrag ?? '0')));
    }

    /** Freigegeben ausgezahlt */
    public function ausgezahlt(int $antragId): string
    {
        return $this->summe($antragId, fn ($query) => $query->where('a.freigabe_ergebnis', 'freigegeben'));
    }

    /** Bewilligt minus alle nicht abgelehnten Auszahlungen (auch die noch nicht freigegebenen) */
    public function offen(int $antragId): string
    {
        $vorgemerkt = $this->summe($antragId, fn ($query) => $query->where(fn ($q) => $q->whereNull('a.freigabe_ergebnis')->orWhere('a.freigabe_ergebnis', 'freigegeben')));

        return Foerderrichtlinie::betrag(Foerderrichtlinie::cent($this->bewilligt($antragId)) - Foerderrichtlinie::cent($vorgemerkt));
    }

    /**
     * Auszahlungen eines Antrags mit Stand: freizugeben, freigegeben, abgelehnt.
     *
     * @return list<\stdClass>
     */
    public function liste(int $antragId): array
    {
        return array_values(DB::select(
            "select a.id, a.betrag::text as betrag, a.ausgezahlt_am::text as ausgezahlt_am, a.kommentar, a.erfasst_von, a.bankverbindung_id, a.buchung_id,
                    a.ohne_zweitfreigabe, coalesce(a.freigabe_ergebnis, 'freizugeben') as stand,
                    a.freigabe_von as durch, a.freigabe_am, a.freigabe_grund as grund
               from antrag_auszahlung a
              where a.antrag_id = ? order by a.ausgezahlt_am, a.id",
            [$antragId],
        ));
    }

    /** Anträge mit einer Auszahlung, über deren Freigabe noch niemand entschieden hat */
    public function freizugeben(?int $userId = null): int
    {
        return DB::table('antrag_auszahlung as a')
            ->whereNull('a.freigabe_am')
            // Vier Augen (I63): die eigenen Auszahlungen gibt eine andere Person frei
            ->when($userId !== null, fn ($query) => $query->where('a.erfasst_von', '<>', $userId))
            ->distinct()->count('a.antrag_id');
    }

    /**
     * Konten, auf die eine Auszahlung gehen kann: die heute geltenden Bankverbindungen eines Partners
     * (Kontoinhaber und gekürzte IBAN; ganz sieht sie nur, wer Bankdaten sehen darf).
     *
     * @return array<int, string>
     */
    public function konten(int $partnerId): array
    {
        $heute = now()->toDateString();
        $name = $this->name($partnerId);
        $konten = [];
        foreach ($this->bankverbindungen->fuerPartner($partnerId) as $b) {
            $z = $this->bankverbindungen->am($b['id'], $heute);
            if ($z !== null) {
                $konten[$b['id']] = ($z->kontoinhaber ?: $name).', '.Iban::gekuerzt((string) $z->iban);
            }
        }

        return $konten;
    }

    /** Der Antragsteller, an den eine Auszahlung in der Regel geht */
    public function antragsteller(int $antragId): int
    {
        return (int) $this->antraege->antrag($antragId)->antragsteller_id;
    }

    /**
     * Projekt zum Antrag: das Projekt, dessen Beschluss die Bewilligung ist (5.4.11). Nur ein Vorschlag fürs Buchen.
     */
    public function projekt(int $antragId): ?int
    {
        $projekt = DB::table('antrag_entscheidung as e')->join('projekt_zustand as pz', 'pz.beschluss_id', '=', 'e.beschluss_id')
            ->where('e.antrag_id', $antragId)->whereNotNull('e.betrag')
            ->orderByDesc('e.id')->orderByRaw('lower(pz.gueltig) desc')->value('pz.projekt_id');

        return $projekt === null ? null : (int) $projekt;
    }

    public function projektZurAuszahlung(int $auszahlungId): ?int
    {
        return $this->projekt((int) $this->auszahlung($auszahlungId)->antrag_id);
    }

    /** Kategorie der zuletzt gebuchten Förder-Auszahlung, als Vorschlag fürs nächste Buchen */
    public function letzteKategorie(): ?int
    {
        $kategorie = DB::table('antrag_auszahlung as a')->join('buchung_zeile as z', 'z.buchung_id', '=', 'a.buchung_id')
            ->orderByDesc('a.id')->value('z.buchungskategorie_id');

        return $kategorie === null ? null : (int) $kategorie;
    }

    /** Buchungstext für den Umsatz einer Auszahlung */
    public function buchungstext(int $auszahlungId): string
    {
        $a = $this->auszahlung($auszahlungId);
        $antrag = $this->antraege->antrag((int) $a->antrag_id);

        return 'Förderung Antrag '.$antrag->nummer.' ('.$this->antraege->aktuelleVersion((int) $a->antrag_id)->titel.')';
    }

    /**
     * Offene Kontoumsätze (ohne Buchung), deren Betrag zur Auszahlung passt; die mit der Antragsnummer im
     * Verwendungszweck oder der IBAN des Empfängers zuerst.
     *
     * @return array<int, string>
     */
    public function passendeUmsaetze(int $auszahlungId): array
    {
        $a = $this->auszahlung($auszahlungId);

        return DB::table('kontoumsatz as u')->where('u.betrag', '-'.$a->betrag)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('buchung_kontoumsatz_gueltig as bk')->whereColumn('bk.kontoumsatz_id', 'u.id'))
            ->orderByRaw('(u.verwendungszweck ilike ? or u.gegenpartei_iban_suchwert is not distinct from ?) desc', ['%'.$a->nummer.'%', $a->iban_suchwert])
            ->orderByDesc('u.buchungstag')->limit(50)->get(['u.id', 'u.buchungstag', 'u.gegenpartei_name', 'u.verwendungszweck'])
            ->mapWithKeys(fn (\stdClass $u): array => [(int) $u->id => Anzeige::datum($u->buchungstag).' '.trim($u->gegenpartei_name.' '.$u->verwendungszweck)])->all();
    }

    /**
     * Die freigegebene, noch nicht gebuchte Auszahlung zu einem Kontoumsatz: gleicher Betrag (als Ausgabe) und die
     * Antragsnummer im Verwendungszweck (so steht sie in der Überweisungsdatei) oder die IBAN des Empfängers.
     * Für die Vorbelegung im Buchen-Dialog der Kontoumsätze; null, wenn keine oder mehrere passen.
     */
    public function zumUmsatz(int $kontoumsatzId): ?int
    {
        $u = DB::table('kontoumsatz')->where('id', $kontoumsatzId)->first(['betrag', 'verwendungszweck', 'gegenpartei_iban_suchwert']);
        if ($u === null || ! str_starts_with((string) $u->betrag, '-')) {
            return null;
        }
        $treffer = DB::table('antrag_auszahlung as a')->join('antrag as n', 'n.id', '=', 'a.antrag_id')
            ->leftJoin('bankverbindung_zustand as z', fn ($join) => $join->on('z.bankverbindung_id', '=', 'a.bankverbindung_id')->whereRaw('z.gueltig @> current_date'))
            ->where('a.freigabe_ergebnis', 'freigegeben')->whereNull('a.buchung_id')
            ->where('a.betrag', ltrim((string) $u->betrag, '-'))
            ->where(fn ($query) => $query->whereRaw('? ilike \'%\' || n.nummer || \'%\'', [(string) $u->verwendungszweck])
                ->when($u->gegenpartei_iban_suchwert !== null, fn ($query) => $query->orWhere('z.iban_suchwert', $u->gegenpartei_iban_suchwert)))
            ->limit(2)->pluck('a.id');

        return $treffer->count() === 1 ? (int) $treffer->first() : null;
    }

    /**
     * Den Kontoumsatz einer freigegebenen Auszahlung buchen (Muster: Auslagen „Buchen“). Partner ist der Inhaber der
     * Bankverbindung, sonst der Antragsteller; Projekt und Text kommen aus dem Antrag.
     *
     * @return int die ID der Buchung
     */
    public function buchen(int $auszahlungId, int $kontoumsatzId, int $kategorieId, ?int $projektId): int
    {
        if (! $this->berechtigungen->darf($this->angemeldet(), Recht::KassenbuchBuchen, now()->toDateString())) {
            throw new \DomainException('Buchen darf, wer das Kassenbuch führt.');
        }
        $this->buchbar($auszahlungId);
        if (! array_key_exists($kontoumsatzId, $this->passendeUmsaetze($auszahlungId))) {
            throw new \DomainException('Der Kontoumsatz passt nicht zum Betrag oder ist schon gebucht.');
        }
        $a = $this->auszahlung($auszahlungId);
        $tag = (string) DB::table('kontoumsatz')->where('id', $kontoumsatzId)->value('buchungstag');
        $text = $this->buchungstext($auszahlungId);

        return DB::transaction(function () use ($a, $auszahlungId, $kontoumsatzId, $kategorieId, $projektId, $tag, $text): int {
            $zeilen = array_map(fn (Buchungszeile $z): Buchungszeile => new Buchungszeile($z->betrag, $z->kategorie, $z->sphaere, $z->aufteilungsschluessel, (int) $a->partner_id, $z->text, $projektId),
                $this->buchungen->vorschlag($kategorieId, '-'.$a->betrag, $tag, $text));
            $buchung = $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, $tag, $text, [$kontoumsatzId], $zeilen);
            $this->buchungVermerken($auszahlungId, $buchung);

            return $buchung;
        });
    }

    /** Partner der Buchung zu einer Auszahlung: Inhaber der Bankverbindung, sonst der Antragsteller */
    public function partner(int $auszahlungId): int
    {
        return (int) $this->auszahlung($auszahlungId)->partner_id;
    }

    /**
     * Eine schon erfasste Buchung an der Auszahlung vermerken (Buchen-Dialog der Kontoumsätze). Einmal gesetzt, bleibt
     * sie fest (Abschlussgruppe, E-37); ein Storno der Buchung ändert daran nichts.
     */
    public function buchungVermerken(int $auszahlungId, int $buchungId): void
    {
        DB::transaction(function () use ($auszahlungId, $buchungId): void {
            $this->buchbar($auszahlungId);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Auszahlung gebucht');
            DB::table('antrag_auszahlung')->where('id', $auszahlungId)->update(['buchung_id' => $buchungId]);
        });
    }

    private function buchbar(int $auszahlungId): void
    {
        $a = DB::selectOne('select freigabe_ergebnis, buchung_id from antrag_auszahlung where id = ? for update', [$auszahlungId])
            ?? throw new \DomainException('Die Auszahlung gibt es nicht.');
        if ($a->freigabe_ergebnis !== 'freigegeben') {
            throw new \DomainException('Gebucht wird eine Auszahlung erst nach der Freigabe.');
        }
        if ($a->buchung_id !== null) {
            throw new \DomainException('Diese Auszahlung ist schon gebucht.');
        }
    }

    /** Auszahlung mit Antragsnummer, Partner der Buchung und Suchwert der IBAN */
    private function auszahlung(int $auszahlungId): \stdClass
    {
        return DB::selectOne(
            'select a.id, a.antrag_id, a.betrag::text as betrag, n.nummer, coalesce(b.partner_id, n.antragsteller_id) as partner_id, z.iban_suchwert
               from antrag_auszahlung a join antrag n on n.id = a.antrag_id
               left join bankverbindung b on b.id = a.bankverbindung_id
               left join bankverbindung_zustand z on z.bankverbindung_id = b.id and z.gueltig @> current_date
              where a.id = ?',
            [$auszahlungId],
        ) ?? throw new \DomainException('Die Auszahlung gibt es nicht.');
    }

    private function name(int $partnerId): string
    {
        return (string) (Partner::zumStichtag(now()->toDateString())->find($partnerId)->anzeigename ?? 'Partner');
    }

    /**
     * Freigabe eintragen und den Status nachziehen: erste Rate → ausgezahlt, alles ausgezahlt →
     * Verwendungsnachweis offen und Beschluss erledigt.
     */
    private function freigabeEintragen(int $auszahlungId, int $antragId, int $userId): void
    {
        DB::table('antrag_auszahlung')->where('id', $auszahlungId)
            ->update(['freigabe_am' => DB::raw('now()'), 'freigabe_von' => $userId, 'freigabe_ergebnis' => 'freigegeben']);

        $vollstaendig = Foerderrichtlinie::cent($this->ausgezahlt($antragId)) >= Foerderrichtlinie::cent($this->bewilligt($antragId));
        $status = $this->antraege->status($antragId);
        $betrag = Anzeige::euro((string) DB::table('antrag_auszahlung')->where('id', $auszahlungId)->value('betrag'));
        if ($vollstaendig) {
            $this->antraege->statusFolgt($antragId, Antragsstatus::NachweisOffen, "Auszahlung {$betrag}, vollständig ausgezahlt");
            $beschluss = DB::table('antrag_entscheidung')->where('antrag_id', $antragId)->whereNotNull('betrag')->orderByDesc('id')->value('beschluss_id');
            if ($beschluss !== null && $this->beschluesse->statusAm((int) $beschluss, now()->toDateString()) === 'gueltig') {
                $this->beschluesse->erledigen((int) $beschluss, now()->toDateString(), 'Fördermittel vollständig ausgezahlt');
            }
        } elseif ($status === Antragsstatus::ZusageVersandt) {
            $this->antraege->statusFolgt($antragId, Antragsstatus::Ausgezahlt, "Auszahlung {$betrag}");
        }
    }

    /** Kleinförderung (Einzelentscheidung nach Förderrichtlinie) hat eine eigene Freigabe-Einstellung (13.9) */
    private function aktion(int $antragId): Freigabeaktion
    {
        $verfahren = DB::table('antrag_entscheidung as e')->join('beschluss as b', 'b.id', '=', 'e.beschluss_id')
            ->where('e.antrag_id', $antragId)->whereNotNull('e.betrag')->orderByDesc('e.id')->value('b.verfahren');

        return $verfahren === 'einzelentscheidung' ? Freigabeaktion::Kleinfoerderung : Freigabeaktion::Auszahlung;
    }

    private function offeneAuszahlung(int $auszahlungId): \stdClass
    {
        // Zwei gleichzeitige Entscheidungen: die zweite wartet auf die Sperre und sieht dann die erste
        // (zur Not lehnt der Trigger einmal_setzen sie ab, E-37)
        $auszahlung = DB::selectOne('select id, antrag_id, erfasst_von, freigabe_am from antrag_auszahlung where id = ? for update', [$auszahlungId])
            ?? throw new \DomainException('Die Auszahlung gibt es nicht.');
        if ($auszahlung->freigabe_am !== null) {
            throw new \DomainException('Über diese Auszahlung ist schon entschieden.');
        }

        return $auszahlung;
    }

    private function freigabeberechtigt(): int
    {
        $userId = $this->angemeldet();
        if (! $this->berechtigungen->darf($userId, Recht::AuslagenFreigeben, now()->toDateString())) {
            throw new \DomainException('Auszahlungen gibt frei, wer das Recht „Auslagen freigeben“ hat.');
        }

        return $userId;
    }

    /** @param callable(Builder): mixed $bedingung */
    private function summe(int $antragId, callable $bedingung): string
    {
        $query = DB::table('antrag_auszahlung as a')->where('a.antrag_id', $antragId);
        $bedingung($query);

        return Foerderrichtlinie::betrag(Foerderrichtlinie::cent((string) $query->sum('a.betrag')));
    }

    private function angemeldet(): int
    {
        return (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
    }

    private static function leerAlsNull(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : trim($text);
    }
}
