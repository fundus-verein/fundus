<?php

declare(strict_types=1);

namespace App\Vorstand;

use App\Antraege\Antraege;
use App\Antraege\Antragsstatus;
use App\Filament\Seiten\Vorstand\Abstimmungsliste;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Benutzerkonten;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Abstimmungen in Gremien (Fachkonzept 12.3), in der Sitzung oder im Umlauf.
 *
 * Bei der Eröffnung hält Fundus fest, wer stimmberechtigt ist (Gremienbesetzung an dem Tag, Ämter mit
 * Stimmrecht, jede Person einmal), und übernimmt die Regeln aus den Vereinsparametern: Mehrheit,
 * Beschlussfähigkeit, Umlauf, Befangene. Spätere Änderungen der Parameter oder der Besetzung ändern
 * eine laufende Abstimmung nicht.
 *
 * Jede Person stimmt selbst mit ihrem Konto ab (Entscheidung 18.11.2026); bis zum Schluss kann
 * sie ihre Stimme ändern, es zählt die letzte. Wer befangen ist oder nach § 34 BGB ausgeschlossen,
 * stimmt nicht mit; eine vorher abgegebene Stimme zählt dann nicht. Den Schluss bestätigt, wer
 * Gremien pflegt (Vorsitz, Schriftführung); ist der Antrag angenommen, legt Fundus den Beschluss an.
 */
final class Abstimmungen
{
    /** @var array<string, string> Code => Bezeichnung (wie im Vereinsparameter abstimmung.mehrheit) */
    public const MEHRHEIT = [
        'abgegeben' => 'abgegebene Stimmen',
        'mitglieder' => 'Stimmberechtigte',
        'zwei_drittel' => 'zwei Drittel',
        'einstimmig' => 'einstimmig',
        'alle' => 'alle Mitglieder',
    ];

    /** @var array<string, string> */
    public const VERFAHREN = ['sitzung' => 'Sitzung', 'umlauf' => 'Umlauf'];

    /** @var array<string, string> */
    public const STIMMEN = ['ja' => 'Ja', 'nein' => 'Nein', 'enthaltung' => 'Enthaltung'];

    /** @var array<string, string> */
    public const BEFANGENHEIT = ['freiwillig' => 'befangen (erklärt)', 'ausschluss' => 'ausgeschlossen (§ 34 BGB)'];

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Besetzungen $besetzungen,
        private readonly Beschluesse $beschluesse,
        private readonly Benutzerkonten $konten,
        private readonly Berechtigungen $berechtigungen,
    ) {}

    /**
     * @param  string|null  $frist  letzter Tag der Stimmabgabe; ohne Angabe: Sitzung am selben Tag,
     *                              Umlauf nach Vereinsparameter abstimmung.umlauf_frist_tage
     * @param  string|null  $mehrheit  Code aus MEHRHEIT; ohne Angabe die Regel des Gremiums, sonst der Vereinsparameter
     */
    public function eroeffnen(int $gremiumId, string $verfahren, string $titel, string $wortlaut, string $eroeffnetAm,
        ?string $frist = null, ?string $mehrheit = null, ?int $antragId = null, ?string $antragBetrag = null): int
    {
        $this->mussLeitenDuerfen();
        if (! array_key_exists($verfahren, self::VERFAHREN)) {
            throw new \InvalidArgumentException("Unbekanntes Verfahren: {$verfahren}");
        }
        if (app(Gremien::class)->art($gremiumId) === Gremienart::Mitgliederversammlung) {
            throw new \DomainException('Die Mitgliederversammlung stimmt mit einem eigenen Werkzeug ab, nicht in Fundus.');
        }
        // Regeln des Gremiums vor den Vereinsparametern (12.3: „je Gremium“)
        $regeln = app(Gremien::class)->abstimmungsregeln($gremiumId, $eroeffnetAm);
        $mehrheit ??= $regeln['mehrheit'] ?? (string) array_search($this->parameter->wert('abstimmung.mehrheit', $eroeffnetAm), self::MEHRHEIT, true);
        $quorum = $regeln['beschlussfaehigkeit_prozent'] ?? (int) $this->parameter->wert('abstimmung.beschlussfaehigkeit_prozent', $eroeffnetAm);
        if (! array_key_exists($mehrheit, self::MEHRHEIT)) {
            throw new \InvalidArgumentException("Unbekannte Mehrheitsregel: {$mehrheit}");
        }
        $frist ??= $verfahren === 'sitzung' ? $eroeffnetAm
            : Carbon::parse($eroeffnetAm)->addDays((int) $this->parameter->wert('abstimmung.umlauf_frist_tage', $eroeffnetAm))->toDateString();

        $berechtigte = collect($this->besetzungen->am($eroeffnetAm, gremiumId: $gremiumId))
            ->filter(fn (\stdClass $b): bool => (bool) $b->stimmberechtigt)->pluck('partner_id')->map(fn (mixed $id): int => (int) $id)
            ->unique()->values()->all();
        if ($berechtigte === []) {
            throw new \DomainException('Das Gremium hat am '.Anzeige::datum($eroeffnetAm).' niemanden mit Stimmrecht.');
        }

        return DB::transaction(function () use ($gremiumId, $verfahren, $titel, $wortlaut, $eroeffnetAm, $frist, $mehrheit, $quorum, $antragId, $antragBetrag, $berechtigte): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, "Abstimmung eröffnen: {$titel}");
            $id = (int) DB::selectOne(
                'insert into abstimmung (gremium_id, verfahren, titel, wortlaut, eroeffnet_am, frist, mehrheit, quorum_prozent,
                                         umlauf_alle, befangene_anwesend, antrag_id, antrag_betrag, eroeffnet_von)
                 values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) returning id',
                [$gremiumId, $verfahren, trim($titel), trim($wortlaut), $eroeffnetAm, $frist, $mehrheit,
                    $quorum,
                    (bool) $this->parameter->wert('abstimmung.umlauf_alle_zustimmen', $eroeffnetAm),
                    (bool) $this->parameter->wert('abstimmung.befangene_zaehlen_anwesend', $eroeffnetAm),
                    $antragId, $antragBetrag, Auth::id()],
            )->id;
            foreach ($berechtigte as $partnerId) {
                DB::insert('insert into abstimmung_stimmberechtigt (abstimmung_id, partner_id) values (?, ?)', [$id, $partnerId]);
            }
            // Hinweis per E-Mail, nur mit Link (12.2); erst wenn die Abstimmung wirklich steht
            $konten = array_values(DB::table('benutzer_partner')->whereIn('partner_id', $berechtigte)->whereRaw('gueltig @> ?::date', [now()->toDateString()])->pluck('user_id')->map(intval(...))->all());
            DB::afterCommit(fn () => app(Vorstandsmail::class)->hinweis($konten, 'Vorstand: Neue Abstimmung', 'Eine Abstimmung wartet bis zum '.Anzeige::datum($frist).' auf deine Stimme.', Abstimmungsliste::getUrl(panel: 'verwaltung')));

            return $id;
        });
    }

    /** Läuft über den Antrag gerade eine Abstimmung? */
    public function laeuftUeberAntrag(int $antragId): bool
    {
        return DB::table('abstimmung')->where('antrag_id', $antragId)->whereNull('geschlossen_um')->exists();
    }

    /**
     * Abstimmung des Vorstands über einen Antrag (13.6): Gegenstand ist die Bewilligung eines Betrags
     * (Vorgabe: der beantragte). Der Antrag geht auf „in Abstimmung“. Ist der Antragsteller selbst
     * stimmberechtigt, ist er nach § 34 BGB ausgeschlossen; das trägt Fundus gleich ein.
     */
    public function ueberAntragEroeffnen(int $antragId, string $verfahren, string $eroeffnetAm, ?string $betrag = null, ?string $frist = null): int
    {
        $antraege = app(Antraege::class);
        $antrag = $antraege->antrag($antragId);
        $version = $antraege->aktuelleVersion($antragId);
        if (! in_array($antraege->status($antragId), [Antragsstatus::InBeratung, Antragsstatus::InAbstimmung], true)) {
            throw new \DomainException('Abstimmen kann der Vorstand über einen Antrag in Beratung (offene Rückfragen zuerst beantworten).');
        }
        if ($this->laeuftUeberAntrag($antragId)) {
            throw new \DomainException('Über diesen Antrag läuft schon eine Abstimmung.');
        }
        $betrag = filled($betrag) ? (string) $betrag : ($version->betrag ?? throw new \DomainException('Ohne beantragten Betrag bitte den Betrag angeben, über den abgestimmt wird.'));
        if ($version->betrag !== null && (float) $betrag > (float) $version->betrag) {
            throw new \DomainException('Bewilligt wird höchstens der beantragte Betrag ('.Anzeige::euro((string) $version->betrag).').');
        }
        $gremiumId = app(Gremien::class)->organ(Gremienart::Vorstand) ?? throw new \DomainException('Es gibt keinen Vorstand.');
        $titel = "Antrag {$antrag->nummer}: {$version->titel}";
        $wortlaut = "Der Vorstand bewilligt Antrag {$antrag->nummer} „{$version->titel}“ (Version {$version->version}) mit ".Anzeige::euro($betrag).'.';

        return DB::transaction(function () use ($antraege, $antragId, $antrag, $gremiumId, $verfahren, $titel, $wortlaut, $eroeffnetAm, $frist, $betrag): int {
            $id = $this->eroeffnen($gremiumId, $verfahren, $titel, $wortlaut, $eroeffnetAm, $frist, antragId: $antragId, antragBetrag: $betrag);
            $antraege->abstimmungEroeffnet($antragId);
            if (DB::table('abstimmung_stimmberechtigt')->where('abstimmung_id', $id)->where('partner_id', $antrag->antragsteller_id)->exists()) {
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Ausschluss nach § 34 BGB');
                DB::insert("insert into abstimmung_befangenheit (abstimmung_id, partner_id, art, begruendung, erfasst_von) values (?, ?, 'ausschluss', ?, ?)",
                    [$id, $antrag->antragsteller_id, 'Antragsteller (§ 34 BGB), von Fundus eingetragen', Auth::id()]);
            }

            return $id;
        });
    }

    /** Die eigene Stimme abgeben oder ändern (bis zur Frist und solange nicht geschlossen) */
    public function stimmeAbgeben(int $id, string $stimme): void
    {
        if (! array_key_exists($stimme, self::STIMMEN)) {
            throw new \InvalidArgumentException("Unbekannte Stimme: {$stimme}");
        }
        $abstimmung = $this->abstimmung($id);
        if (now()->toDateString() > $abstimmung->frist) {
            throw new \DomainException('Die Frist für diese Abstimmung ist abgelaufen.');
        }
        $partnerId = $this->eigenerPartner($abstimmung);

        DB::transaction(function () use ($id, $partnerId, $stimme): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Stimme abgeben');
            DB::insert('insert into abstimmung_stimme (abstimmung_id, partner_id, stimme, abgegeben_von) values (?, ?, ?, ?)',
                [$id, $partnerId, $stimme, Auth::id()]);
        });
    }

    /**
     * Befangenheit erklären (freiwillig) oder Ausschluss nach § 34 BGB vermerken. Für sich selbst
     * kann das jede stimmberechtigte Person, für andere nur, wer die Abstimmung leitet.
     */
    public function befangenheit(int $id, int $partnerId, string $art, string $begruendung): void
    {
        if (! array_key_exists($art, self::BEFANGENHEIT)) {
            throw new \InvalidArgumentException("Unbekannte Art: {$art}");
        }
        $abstimmung = $this->abstimmung($id);
        $selbst = $this->konten->partnerVon((int) Auth::id(), $abstimmung->eroeffnet_am) === $partnerId;
        if (! $selbst) {
            $this->mussLeitenDuerfen();
        }
        if (trim($begruendung) === '') {
            throw new \DomainException('Bitte kurz begründen, warum die Person befangen ist.');
        }

        DB::transaction(function () use ($id, $partnerId, $art, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Befangenheit erklären');
            DB::insert('insert into abstimmung_befangenheit (abstimmung_id, partner_id, art, begruendung, erfasst_von) values (?, ?, ?, ?, ?)',
                [$id, $partnerId, $art, trim($begruendung), Auth::id()]);
        });
    }

    /**
     * Zwischenstand oder Ergebnis: Stimmen je Option (letzte Stimme je Person, ohne Befangene),
     * Beschlussfähigkeit und ob der Antrag angenommen ist.
     *
     * @return array{stimmberechtigt: int, ja: int, nein: int, enthaltung: int, befangen: int, ausgeschlossen: int,
     *               offen: list<string>, beschlussfaehig: bool, angenommen: bool, text: string}
     */
    public function stand(int $id): array
    {
        $a = $this->abstimmung($id);
        $zeilen = DB::select(
            "select s.partner_id, b.art as befangen,
                    coalesce((select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = s.partner_id and n.gueltig @> ?::date),
                             (select o.name from organisationsname o where o.partner_id = s.partner_id and o.gueltig @> ?::date)) as name,
                    (select st.stimme from abstimmung_stimme st where st.abstimmung_id = s.abstimmung_id and st.partner_id = s.partner_id
                      order by st.id desc limit 1) as stimme
               from abstimmung_stimmberechtigt s
               left join abstimmung_befangenheit b on b.abstimmung_id = s.abstimmung_id and b.partner_id = s.partner_id
              where s.abstimmung_id = ?",
            [$a->eroeffnet_am, $a->eroeffnet_am, $id],
        );

        $zahl = ['ja' => 0, 'nein' => 0, 'enthaltung' => 0];
        $befangen = 0;
        $ausgeschlossen = 0;
        $offen = [];
        foreach ($zeilen as $z) {
            if ($z->befangen !== null) {
                $z->befangen === 'ausschluss' ? $ausgeschlossen++ : $befangen++;
            } elseif ($z->stimme !== null) {
                $zahl[$z->stimme]++;
            } else {
                $offen[] = (string) $z->name;
            }
        }
        sort($offen);

        // Wer ausgeschlossen ist oder befangen, stimmt nicht; ob er für die Beschlussfähigkeit zählt, regelt der Parameter
        $nichtStimmend = $befangen + $ausgeschlossen;
        $basis = count($zeilen) - ($a->befangene_anwesend ? 0 : $nichtStimmend);
        $teilnehmend = $zahl['ja'] + $zahl['nein'] + $zahl['enthaltung'] + ($a->befangene_anwesend ? $nichtStimmend : 0);
        $beschlussfaehig = $teilnehmend * 100 >= $basis * (int) $a->quorum_prozent;
        $stimmend = count($zeilen) - $nichtStimmend;

        $angenommen = match (true) {
            // § 32 Abs. 3 BGB: im Umlauf müssen alle zustimmen, die mitstimmen dürfen
            $a->verfahren === 'umlauf' && $a->umlauf_alle => $stimmend > 0 && $zahl['ja'] === $stimmend,
            $a->mehrheit === 'abgegeben' => $zahl['ja'] > $zahl['nein'],
            $a->mehrheit === 'mitglieder' => $stimmend < $zahl['ja'] * 2,
            $a->mehrheit === 'zwei_drittel' => $zahl['ja'] > 0 && $zahl['ja'] * 3 >= ($zahl['ja'] + $zahl['nein']) * 2,
            // Zustimmung aller Mitglieder (Satzung des Beispielvereins, 12.3): fehlende Stimme und Enthaltung zählen wie Nein
            $a->mehrheit === 'alle' => $stimmend > 0 && $zahl['ja'] === $stimmend,
            default => $zahl['ja'] > 0 && $zahl['nein'] === 0,
        } && ($beschlussfaehig || ($a->verfahren === 'umlauf' && $a->umlauf_alle));

        $text = "{$zahl['ja']} Ja, {$zahl['nein']} Nein, {$zahl['enthaltung']} Enthaltung"
            .($befangen > 0 ? ", {$befangen} befangen" : '').($ausgeschlossen > 0 ? ", {$ausgeschlossen} ausgeschlossen" : '');

        return ['stimmberechtigt' => count($zeilen), 'ja' => $zahl['ja'], 'nein' => $zahl['nein'], 'enthaltung' => $zahl['enthaltung'], 'befangen' => $befangen, 'ausgeschlossen' => $ausgeschlossen,
            'offen' => $offen, 'beschlussfaehig' => $beschlussfaehig || ($a->verfahren === 'umlauf' && $a->umlauf_alle),
            'angenommen' => $angenommen, 'text' => $text];
    }

    /**
     * Abstimmung schließen und das Ergebnis bestätigen. Angenommen: Fundus legt den Beschluss an
     * (Abstimmungsergebnis als Text). Abgelehnt: nur das Ergebnis bleibt in der Abstimmung. Bei einem
     * Antrag trägt Fundus immer die Entscheidung ein (die dann ihren Beschluss anlegt).
     *
     * Ein Umlauf, dessen Frist noch läuft, schließt nur mit Begründung (Audit 22.12.2026, N7): Bis zur Frist darf jede
     * Person noch abstimmen oder ihre Stimme ändern. Die Begründung steht im Änderungsprotokoll.
     *
     * @return int|null die ID des Beschlusses
     */
    public function schliessen(int $id, string $am, ?string $begruendung = null): ?int
    {
        $this->mussLeitenDuerfen();
        $a = $this->abstimmung($id);
        if ($am < $a->eroeffnet_am) {
            throw new \DomainException('Eine Abstimmung schließt nicht vor ihrer Eröffnung.');
        }
        $vorzeitig = self::fristLaeuft($a);
        if ($vorzeitig && blank($begruendung)) {
            throw new \DomainException('Die Frist läuft noch bis '.Anzeige::datum($a->frist).'. Bitte begründen, warum die Abstimmung vorher schließt.');
        }

        return DB::transaction(function () use ($id, $am, $a, $vorzeitig, $begruendung): ?int {
            $stand = $this->stand($id);
            $beschlussId = null;
            if ($a->antrag_id !== null) {
                $beschlussId = $this->antragEntscheiden($a, $stand, $am);
            } elseif ($stand['angenommen']) {
                $beschlussId = $this->beschluesse->erfassen((int) $a->gremium_id, $am, $a->verfahren, $a->titel, $a->wortlaut, $stand['text']);
            }
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, ($vorzeitig ? 'Abstimmung vor Fristende schließen: ' : 'Abstimmung schließen: ').$a->titel,
                kommentar: $vorzeitig ? trim((string) $begruendung) : null);
            DB::update(
                'update abstimmung set geschlossen_um = now(), geschlossen_von = ?, ja = ?, nein = ?, enthaltung = ?, befangen = ?,
                        beschlussfaehig = ?, angenommen = ?, beschluss_id = ?
                  where id = ?',
                [Auth::id(), $stand['ja'], $stand['nein'], $stand['enthaltung'], $stand['befangen'] + $stand['ausgeschlossen'],
                    $stand['beschlussfaehig'], $stand['angenommen'], $beschlussId, $id],
            );

            return $beschlussId;
        });
    }

    /** Darf im Umlauf noch abgestimmt werden? In der Sitzung endet die Abstimmung mit dem Schließen. */
    public static function fristLaeuft(\stdClass $abstimmung): bool
    {
        return $abstimmung->verfahren === 'umlauf' && now()->toDateString() <= $abstimmung->frist;
    }

    /**
     * Ergebnis einer Abstimmung über einen Antrag als Entscheidung (13.6): angenommen = bewilligt
     * (unter dem beantragten Betrag teilbewilligt), nicht beschlussfähig = vertagt, sonst abgelehnt.
     *
     * @param  array{beschlussfaehig: bool, angenommen: bool, text: string}  $stand
     */
    private function antragEntscheiden(\stdClass $a, array $stand, string $am): int
    {
        $antraege = app(Antraege::class);
        $beantragt = $antraege->aktuelleVersion((int) $a->antrag_id)->betrag;
        $ergebnis = match (true) {
            $stand['angenommen'] => $beantragt !== null && (float) $a->antrag_betrag < (float) $beantragt ? 'teilbewilligt' : 'bewilligt',
            ! $stand['beschlussfaehig'] => 'vertagt',
            default => 'abgelehnt',
        };

        return $antraege->entscheiden((int) $a->antrag_id, $ergebnis, (int) $a->gremium_id, $am, $a->verfahren,
            betrag: $stand['angenommen'] ? (string) $a->antrag_betrag : null,
            begruendung: match ($ergebnis) {
                'abgelehnt' => 'In der Abstimmung nicht angenommen.',
                'vertagt' => 'In der Abstimmung nicht beschlussfähig.',
                default => null,
            },
            abstimmungsergebnis: $stand['text'],
        );
    }

    public function abstimmung(int $id): \stdClass
    {
        $a = DB::selectOne(
            'select a.*, a.eroeffnet_am::text as eroeffnet_am, a.frist::text as frist, a.geschlossen_um is not null as geschlossen
               from abstimmung a where a.id = ?',
            [$id],
        );
        if ($a === null) {
            throw new \DomainException('Die Abstimmung gibt es nicht.');
        }

        return $a;
    }

    /** Die eigene letzte Stimme, oder null */
    public function eigeneStimme(int $id): ?string
    {
        $partnerId = $this->konten->partnerVon((int) Auth::id(), $this->abstimmung($id)->eroeffnet_am);
        if ($partnerId === null) {
            return null;
        }
        $stimme = DB::table('abstimmung_stimme')->where('abstimmung_id', $id)->where('partner_id', $partnerId)->orderByDesc('id')->value('stimme');

        return $stimme === null ? null : (string) $stimme;
    }

    /** Darf die angemeldete Person in dieser Abstimmung (noch) abstimmen? */
    public function darfAbstimmen(int $id): bool
    {
        $a = $this->abstimmung($id);
        if ($a->geschlossen || now()->toDateString() > $a->frist) {
            return false;
        }
        $partnerId = $this->konten->partnerVon((int) Auth::id(), $a->eroeffnet_am);

        return $partnerId !== null
            && DB::table('abstimmung_stimmberechtigt')->where('abstimmung_id', $id)->where('partner_id', $partnerId)->exists()
            && ! DB::table('abstimmung_befangenheit')->where('abstimmung_id', $id)->where('partner_id', $partnerId)->exists();
    }

    /** Offene Abstimmungen, in denen die Person noch nicht abgestimmt hat (Startseite) */
    public function offenFuer(int $userId): int
    {
        return (int) DB::selectOne(
            'select count(*) as n
               from abstimmung a
               join abstimmung_stimmberechtigt s on s.abstimmung_id = a.id
               join benutzer_partner k on k.partner_id = s.partner_id and k.user_id = ? and k.gueltig @> a.eroeffnet_am
              where a.frist >= ?::date
                and a.geschlossen_um is null
                and not exists (select 1 from abstimmung_befangenheit b where b.abstimmung_id = a.id and b.partner_id = s.partner_id)
                and not exists (select 1 from abstimmung_stimme st where st.abstimmung_id = a.id and st.partner_id = s.partner_id)',
            [$userId, now()->toDateString()],
        )->n;
    }

    private function eigenerPartner(\stdClass $abstimmung): int
    {
        $partnerId = $this->konten->partnerVon((int) Auth::id(), $abstimmung->eroeffnet_am);
        if ($partnerId === null) {
            throw new \DomainException('Dein Konto ist keiner Person zugeordnet. Das macht die Benutzerverwaltung.');
        }
        if (! DB::table('abstimmung_stimmberechtigt')->where('abstimmung_id', $abstimmung->id)->where('partner_id', $partnerId)->exists()) {
            throw new \DomainException('Du bist in dieser Abstimmung nicht stimmberechtigt.');
        }

        return $partnerId;
    }

    private function mussLeitenDuerfen(): void
    {
        $userId = Auth::id();
        if ($userId === null || ! $this->berechtigungen->darf((int) $userId, Recht::GremienPflegen, now()->toDateString())) {
            throw new \DomainException('Abstimmungen eröffnen und schließen darf nur, wer das Recht „Gremien und Ämter pflegen“ hat.');
        }
    }
}
