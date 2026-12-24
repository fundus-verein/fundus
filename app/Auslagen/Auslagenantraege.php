<?php

declare(strict_types=1);

namespace App\Auslagen;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Lastschrift\Bankverbindungen;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Auslagenerstattung (Fachkonzept 10.13):
 *
 *   einreichen (Portal) → pruefen (Kasse) → freigeben oder ablehnen (zweite Person, I21) → ausgezahlt → buchen
 *
 * Fundus überweist nicht selbst. Beim Verzicht entfällt die Auszahlung; er setzt einen Beschluss mit Dauerwirkung
 * (Erstattungsregel) voraus, weil ohne vorher bestehenden Anspruch keine Aufwandsspende entsteht.
 */
final class Auslagenantraege
{
    /** @var array<string, string> */
    public const array ARTEN = ['erstattung' => 'Erstattung', 'verzicht' => 'Verzicht (Aufwandsspende)'];

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Freigaben $freigaben,
        private readonly Berechtigungen $berechtigungen,
        private readonly Dokumente $dokumente,
        private readonly Belege $belege,
        private readonly Buchungen $buchungen,
        private readonly Geschaeftsjahre $jahre,
    ) {}

    public function aktiv(): bool
    {
        return (bool) $this->parameter->wert('auslagen.aktiv', now()->toDateString());
    }

    /** Erstattung einer Fahrt, gerechnet in Cent */
    public function fahrtbetrag(int $kilometer, string $tag): string
    {
        return Betrag::euro((int) round($kilometer * Betrag::cent(number_format((float) $this->parameter->wert('auslagen.kilometersatz', $tag), 2, '.', ''))));
    }

    /**
     * @param  list<array{datum: string, zweck: string, betrag?: ?string, kilometer?: ?int, pfad?: ?string, dateiname?: ?string}>  $positionen
     */
    public function einreichen(int $userId, int $partnerId, string $art, array $positionen, ?string $iban, ?string $kontoinhaber, Quelle $quelle = Quelle::Portal, ?int $bankverbindungId = null): int
    {
        if (! $this->aktiv()) {
            throw new \DomainException('Der Verein nimmt zurzeit keine Auslagenanträge an.');
        }
        if ($positionen === []) {
            throw new \DomainException('Bitte mindestens eine Auslage angeben.');
        }
        if ($art === 'erstattung' && blank($iban) && $bankverbindungId === null) {
            throw new \DomainException('Für die Erstattung brauchen wir eine IBAN.');
        }
        $heute = now()->toDateString();
        $frist = (int) $this->parameter->wert('auslagen.frist_monate', $heute);

        return DB::transaction(function () use ($userId, $partnerId, $art, $positionen, $iban, $kontoinhaber, $heute, $frist, $quelle, $bankverbindungId): int {
            // Das Konto ist eine Bankverbindung des Partners, keine IBAN-Kopie am Antrag (wie die Förder-Auszahlung, A9)
            $konto = $art === 'erstattung' ? $this->konto($partnerId, $bankverbindungId, $iban, $kontoinhaber, $quelle) : null;
            Kontext::vorgang(Aenderungsart::Ersterfassung, $quelle, 'Auslagen einreichen');
            $id = (int) DB::table('auslagenantrag')->insertGetId([
                'partner_id' => $partnerId, 'art' => $art, 'eingereicht_von' => $userId, 'bankverbindung_id' => $konto,
            ]);
            foreach ($positionen as $p) {
                if ($p['datum'] > $heute) {
                    throw new \DomainException('Eine Auslage kann nicht in der Zukunft liegen.');
                }
                if ($frist > 0 && CarbonImmutable::parse($p['datum'])->addMonthsNoOverflow($frist)->toDateString() < $heute) {
                    throw new \DomainException('Die Auslage vom '.Anzeige::datum($p['datum']).' liegt außerhalb der Einreichungsfrist von '.$frist.' Monaten.');
                }
                $km = $p['kilometer'] ?? null;
                if ($km === null && blank($p['pfad'] ?? null)) {
                    throw new \DomainException('Zu jeder Auslage außer einer Fahrt gehört ein Beleg.');
                }
                $dokument = blank($p['pfad'] ?? null) ? null : $this->dokumente->ablegen((string) $p['pfad'], (string) ($p['dateiname'] ?? 'beleg'),
                    'Auslagenbeleg: '.mb_substr($p['zweck'], 0, 120), $quelle === Quelle::Portal ? Eingangsweg::Portal : Eingangsweg::Upload, $heute, quelle: $quelle);
                // Das Ablegen setzt einen eigenen Kontext; danach gilt wieder dieser Vorgang
                Kontext::vorgang(Aenderungsart::Ersterfassung, $quelle, 'Auslagen einreichen');
                DB::table('auslagenantrag_position')->insert([
                    'auslagenantrag_id' => $id, 'datum' => $p['datum'], 'zweck' => trim($p['zweck']), 'kilometer' => $km,
                    'betrag' => $km !== null ? $this->fahrtbetrag($km, $p['datum']) : Betrag::pruefen((string) ($p['betrag'] ?? '')), 'dokument_id' => $dokument,
                ]);
            }

            return $id;
        });
    }

    /**
     * Bankverbindung für die Erstattung (10.13): die gewählte des Partners, sonst eine geltende mit derselben IBAN, sonst eine neue
     * über den Bankverbindungs-Dienst. Eine eigene Freigabe braucht sie nicht: Die Kasse prüft den Antrag samt Konto, eine
     * zweite Person gibt frei (I21), und ohne Mandat wird von einer Bankverbindung nie eingezogen.
     */
    private function konto(int $partnerId, ?int $bankverbindungId, ?string $iban, ?string $kontoinhaber, Quelle $quelle): int
    {
        $heute = now()->toDateString();
        if ($bankverbindungId !== null) {
            if (! array_key_exists($bankverbindungId, $this->konten($partnerId))) {
                throw new \DomainException('Diese Bankverbindung gehört nicht zu dieser Person oder gilt nicht mehr.');
            }

            return $bankverbindungId;
        }
        $iban = Geldkonten::ibanOhneLeerzeichen((string) $iban);
        $vorhanden = DB::table('bankverbindung as b')->join('bankverbindung_zustand as z', 'z.bankverbindung_id', '=', 'b.id')
            ->where('b.partner_id', $partnerId)->where('z.iban_suchwert', Iban::suchwert($iban))->whereRaw('z.gueltig @> ?::date', [$heute])
            ->orderByDesc('b.id')->value('b.id');
        if ($vorhanden !== null) {
            return (int) $vorhanden;
        }

        return Kontext::vorrang(Aenderungsart::Ersterfassung, $quelle, 'Bankverbindung aus Auslagenantrag', null,
            fn (): int => app(Bankverbindungen::class)->anlegen($partnerId, $heute, filled($kontoinhaber) ? trim((string) $kontoinhaber) : null, $iban,
                kommentar: 'Für die Erstattung von Auslagen angegeben'));
    }

    /**
     * Heute geltende Bankverbindungen eines Partners zur Auswahl: „DE12 … 3456, Inhaber …“.
     *
     * @return array<int, string>
     */
    public function konten(int $partnerId): array
    {
        $liste = [];
        foreach (DB::table('bankverbindung as b')->join('bankverbindung_zustand as z', 'z.bankverbindung_id', '=', 'b.id')
            ->where('b.partner_id', $partnerId)->whereNull('b.geloescht_am')->whereRaw('z.gueltig @> current_date')->orderByDesc('b.id')
            ->get(['b.id', 'z.iban_verschluesselt', 'z.kontoinhaber']) as $z) {
            $liste[(int) $z->id] = Iban::gekuerzt(Iban::entschluesseln($z->iban_verschluesselt)).($z->kontoinhaber === null ? '' : ', Inhaber '.$z->kontoinhaber);
        }

        return $liste;
    }

    /**
     * Wohin erstattet wird: aus der Bankverbindung (heute geltender, sonst letzter Stand), bei älteren Anträgen aus der
     * Momentaufnahme. Kontoinhaber leer = die Person selbst.
     *
     * @return array{iban: ?string, kontoinhaber: ?string}
     */
    public function auszahlungskonto(int $id): array
    {
        $a = DB::selectOne(
            'select coalesce(z.iban_verschluesselt, a.iban_verschluesselt) as iban, coalesce(z.kontoinhaber, a.kontoinhaber) as kontoinhaber
               from auslagenantrag a
               left join lateral (select zz.iban_verschluesselt, zz.kontoinhaber from bankverbindung_zustand zz where zz.bankverbindung_id = a.bankverbindung_id
                                   order by (zz.gueltig @> current_date) desc, upper(zz.gueltig) desc nulls first limit 1) z on true
              where a.id = ?', [$id]);

        return ['iban' => Iban::entschluesseln($a?->iban), 'kontoinhaber' => $a?->kontoinhaber];
    }

    /**
     * Die Kasse hat Belege und Zuordnung geprüft.
     *
     * @param  array<int, array{kategorie: int, projekt: ?int}>  $zuordnung  Position => Kategorie und Projekt
     */
    public function pruefen(int $id, array $zuordnung, ?int $beschlussId = null): void
    {
        $user = $this->mitRecht(Recht::KassenbuchBuchen, 'Auslagen prüft, wer das Kassenbuch führt.');
        $a = $this->offen($id);
        DB::transaction(function () use ($a, $user, $zuordnung, $beschlussId): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Auslagen prüfen');
            foreach ($this->positionen((int) $a->id) as $p) {
                $z = $zuordnung[(int) $p->id] ?? throw new \DomainException('Bitte jeder Position eine Kategorie zuordnen.');
                DB::table('auslagenantrag_position')->where('id', $p->id)->update(['buchungskategorie_id' => $z['kategorie'], 'projekt_id' => $z['projekt']]);
            }
            $this->beschlussPruefen($a, $beschlussId);
            DB::table('auslagenantrag')->where('id', $a->id)->update(['geprueft_am' => now(), 'geprueft_von' => $user, 'beschluss_id' => $beschlussId]);
        });
    }

    public function freigeben(int $id): void
    {
        $user = $this->mitRecht(Recht::AuslagenFreigeben, 'Auslagen gibt frei, wer das Recht „Auslagen freigeben“ hat.');
        $a = $this->offen($id);
        if ($a->geprueft_am === null) {
            throw new \DomainException('Erst prüft die Kasse den Antrag.');
        }
        if ($this->eigener($a, $user)) {
            throw new \DomainException('Den eigenen Auslagenantrag gibt eine andere Person frei.');
        }
        $selbst = (int) $a->geprueft_von === $user;
        if ($selbst && $this->freigaben->verlangt(Freigabeaktion::Auszahlung, now()->toDateString())) {
            throw new \DomainException('Freigeben muss eine andere Person als die, die geprüft hat (Vier-Augen-Prinzip).');
        }
        $this->aendern($id, 'Auslagen freigeben', ['entschieden_am' => now(), 'entschieden_von' => $user, 'ergebnis' => 'freigegeben', 'ohne_zweitfreigabe' => $selbst]);
    }

    public function ablehnen(int $id, string $grund): void
    {
        $user = $this->mitRecht(Recht::AuslagenFreigeben, 'Auslagen lehnt ab, wer das Recht „Auslagen freigeben“ hat.');
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        $this->offen($id);
        $this->aendern($id, 'Auslagen ablehnen', ['entschieden_am' => now(), 'entschieden_von' => $user, 'ergebnis' => 'abgelehnt', 'ablehnungsgrund' => trim($grund)]);
    }

    public function ausgezahlt(int $id, string $am): void
    {
        $user = $this->mitRecht(Recht::KassenbuchBuchen, 'Die Auszahlung vermerkt, wer das Kassenbuch führt.');
        $a = $this->freigegeben($id);
        if ($a->art !== 'erstattung' || $a->ausgezahlt_am !== null) {
            throw new \DomainException('Hier gibt es nichts auszuzahlen.');
        }
        $this->aendern($id, 'Auslagen ausgezahlt', ['ausgezahlt_am' => $am, 'ausgezahlt_von' => $user]);
    }

    /**
     * Offene Kontoumsätze, die zum Betrag passen.
     *
     * @return array<int, string>
     */
    public function passendeUmsaetze(int $id): array
    {
        $summe = $this->summe($id);

        return DB::table('kontoumsatz as u')->where('u.betrag', '-'.$summe)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('buchung_kontoumsatz_gueltig as bk')->whereColumn('bk.kontoumsatz_id', 'u.id'))
            ->orderByDesc('u.buchungstag')->limit(50)->get(['u.id', 'u.buchungstag', 'u.gegenpartei_name', 'u.verwendungszweck'])
            ->mapWithKeys(fn (\stdClass $u): array => [(int) $u->id => Anzeige::datum($u->buchungstag).' '.trim($u->gegenpartei_name.' '.$u->verwendungszweck)])->all();
    }

    /** Kontoumsatz buchen; die Belege des Antrags werden Belege der Buchung. */
    public function buchen(int $id, int $kontoumsatzId): int
    {
        $this->mitRecht(Recht::KassenbuchBuchen, 'Buchen darf, wer das Kassenbuch führt.');
        $a = $this->freigegeben($id);
        if ($a->art !== 'erstattung' || $a->buchung_id !== null) {
            throw new \DomainException('Dieser Antrag ist schon gebucht oder ein Verzicht.');
        }
        if (! array_key_exists($kontoumsatzId, $this->passendeUmsaetze($id))) {
            throw new \DomainException('Der Kontoumsatz passt nicht zum Betrag oder ist schon gebucht.');
        }
        $tag = (string) DB::table('kontoumsatz')->where('id', $kontoumsatzId)->value('buchungstag');
        $jahr = $this->jahre->zumDatum($tag) ?? throw new \DomainException('Für den '.Anzeige::datum($tag).' gibt es kein Geschäftsjahr.');

        return DB::transaction(function () use ($a, $kontoumsatzId, $tag, $jahr): int {
            $zeilen = [];
            $positionen = $this->positionen((int) $a->id);
            foreach ($positionen as $p) {
                foreach ($this->buchungen->vorschlag((int) $p->buchungskategorie_id, '-'.$p->betrag, $tag, (string) $p->zweck) as $z) {
                    $zeilen[] = new Buchungszeile($z->betrag, $z->kategorie, $z->sphaere, $z->aufteilungsschluessel, (int) $a->partner_id, $z->text, $p->projekt_id === null ? null : (int) $p->projekt_id);
                }
            }
            $buchung = $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, $tag, 'Auslagenerstattung, Antrag '.$a->id, [$kontoumsatzId], $zeilen);
            $this->belege->verknuepfenAlle($this->belegeAnlegen((int) $a->id, (int) $jahr->id), [$buchung]);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Auslagen buchen');
            DB::table('auslagenantrag')->where('id', $a->id)->update(['buchung_id' => $buchung]
                + ($a->ausgezahlt_am === null ? ['ausgezahlt_am' => $tag, 'ausgezahlt_von' => Auth::id()] : []));

            return $buchung;
        });
    }

    /**
     * Belege der Positionen: die eingereichte Quittung, bei Fahrten ein Eigenbeleg.
     *
     * @return list<int>
     */
    public function belegeAnlegen(int $id, int $geschaeftsjahrId): array
    {
        return array_map(fn (\stdClass $p): int => $p->dokument_id !== null
            ? $this->belege->ausDokumentAnlegen($geschaeftsjahrId, 'quittung', (string) $p->datum, (int) $p->dokument_id, betrag: '-'.$p->betrag)
            : $this->belege->eigenbelegAnlegen($geschaeftsjahrId, (string) $p->datum, 'Fahrt laut Auslagenantrag '.$id, '-'.$p->betrag, $p->zweck.' ('.$p->kilometer.' km)'), $this->positionen($id));
    }

    /** @return list<\stdClass> Anträge mit summe, name und stand, neueste zuerst; nur die eines Partners, wenn angegeben */
    public function liste(?int $partnerId = null): array
    {
        return array_values(DB::table('auslagenantrag as a')
            ->when($partnerId !== null, fn ($query) => $query->where('a.partner_id', $partnerId))
            ->orderByDesc('a.id')->select('a.*')
            ->selectRaw('(select pn.anzeigename from partner_name_am(a.partner_id, current_date) pn) as name')
            ->selectRaw('(select sum(p.betrag::numeric)::text from auslagenantrag_position p where p.auslagenantrag_id = a.id) as summe')
            ->get()->each(function (\stdClass $a): void {
                $a->stand = match (true) {
                    $a->ergebnis === 'abgelehnt' => 'abgelehnt',
                    $a->buchung_id !== null => 'gebucht',
                    $a->ausgezahlt_am !== null => 'ausgezahlt',
                    $a->ergebnis === 'freigegeben' => $a->art === 'verzicht' ? 'Verzicht angenommen' : 'freigegeben',
                    $a->geprueft_am !== null => 'geprüft',
                    default => 'eingereicht',
                };
            })->all());
    }

    /** @return list<\stdClass> */
    public function positionen(int $id): array
    {
        return array_values(DB::table('auslagenantrag_position')->where('auslagenantrag_id', $id)->orderBy('id')->get()->all());
    }

    public function summe(int $id): string
    {
        return (string) DB::scalar('select sum(betrag::numeric)::text from auslagenantrag_position where auslagenantrag_id = ?', [$id]);
    }

    /** Hinweis für die Kasse: über dem Betrag, der ohne Absprache geht */
    public function ueberGrenze(int $id): bool
    {
        $grenze = (string) $this->parameter->wert('auslagen.betrag_ohne_absprache', now()->toDateString());

        return Betrag::cent($this->summe($id)) > Betrag::cent(number_format((float) $grenze, 2, '.', ''));
    }

    public function zuPruefen(): int
    {
        return DB::table('auslagenantrag')->whereNull('geprueft_am')->whereNull('ergebnis')->count();
    }

    /** Zur Freigabe, ohne eigene Anträge und, solange Vier Augen gelten, ohne selbst geprüfte */
    public function freizugeben(int $userId): int
    {
        $vierAugen = $this->freigaben->verlangt(Freigabeaktion::Auszahlung, now()->toDateString());

        return DB::table('auslagenantrag')->whereNotNull('geprueft_am')->whereNull('ergebnis')
            ->when($vierAugen, fn ($query) => $query->where('geprueft_von', '<>', $userId))->get()
            ->reject(fn (\stdClass $a): bool => $this->eigener($a, $userId))->count();
    }

    private function eigener(\stdClass $a, int $userId): bool
    {
        return (int) $a->eingereicht_von === $userId
            || DB::table('benutzer_partner')->where('user_id', $userId)->where('partner_id', $a->partner_id)->exists();
    }

    private function beschlussPruefen(\stdClass $a, ?int $beschlussId): void
    {
        if ($beschlussId === null) {
            if ($a->art === 'verzicht') {
                throw new \DomainException('Ein Verzicht braucht den Beschluss mit der Erstattungsregel.');
            }

            return;
        }
        $b = DB::table('beschluss')->where('id', $beschlussId)->first();
        if ($b === null || ! $b->dauerwirkung) {
            throw new \DomainException('Die Erstattungsregel ist ein Beschluss mit Dauerwirkung.');
        }
        // Der Anspruch muss vor der Auslage bestanden haben (9.1)
        $erste = (string) DB::table('auslagenantrag_position')->where('auslagenantrag_id', $a->id)->min('datum');
        if ((string) $b->regelung_ab > $erste) {
            throw new \DomainException('Die Regel gilt erst ab '.Anzeige::datum($b->regelung_ab).', die Auslage ist vom '.Anzeige::datum($erste).'.');
        }
    }

    private function offen(int $id): \stdClass
    {
        return DB::table('auslagenantrag')->where('id', $id)->whereNull('ergebnis')->first() ?? throw new \DomainException('Über diesen Antrag ist schon entschieden.');
    }

    private function freigegeben(int $id): \stdClass
    {
        return DB::table('auslagenantrag')->where('id', $id)->where('ergebnis', 'freigegeben')->first() ?? throw new \DomainException('Dieser Antrag ist nicht freigegeben.');
    }

    private function mitRecht(Recht $recht, string $meldung): int
    {
        $user = (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
        if (! $this->berechtigungen->darf($user, $recht, now()->toDateString())) {
            throw new \DomainException($meldung);
        }

        return $user;
    }

    /** @param  array<string, mixed>  $werte */
    private function aendern(int $id, string $vorgang, array $werte): void
    {
        DB::transaction(function () use ($id, $vorgang, $werte): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $vorgang);
            DB::table('auslagenantrag')->where('id', $id)->update($werte);
        });
    }
}
