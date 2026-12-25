<?php

declare(strict_types=1);

namespace App\Schnittstellen;

use App\Antraege\Antraege;
use App\Antraege\Antragsstatus;
use App\Antraege\Foerderrichtlinie;
use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Lastschrift\Bankverbindungen;
use App\Partner\Partnerverwaltung;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Abstimmungen;
use App\Vorstand\Besetzungen;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Recht;
use App\Zugang\Rechtspruefung;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Einen bewilligten Förderantrag aus der Schnittstelle übernehmen (Fachkonzept 13.3, 13.6, 13.7; 2.12.2026). Ein Mensch prüft im Eingangskorb und übernimmt mit einem Klick; dabei entstehen in einer Transaktion:
 *
 *   - der Antragsteller (Organisation, neu oder vorhanden) und der Antrag mit Version 1,
 *   - die Statusfolge eingereicht → in Vorprüfung → in Beratung → bewilligt/teilbewilligt (der Status-Trigger erlaubt
 *     keinen Sprung; der Verlauf zeigt so, woher der Beschluss kam),
 *   - der Beschluss des Vorstands in der Entscheidungsdatenbank, so wie er auf der Plattform gefasst wurde (2.12.2026), mit dem Abstimmungsergebnis als Text,
 *   - auf Wunsch die Bankverbindung des Zahlungsempfängers. Eine neue IBAN wird nie still übernommen: Der Dialog zeigt
 *     sie, und erst die übernehmende Person legt sie an (Schutz vor untergeschobenen Konten). Ausgezahlt wird danach wie
 *     immer mit Freigabe durch eine zweite Person (I63).
 *
 * Fundus bildet die Abstimmung nicht nach. Es prüft nur, ob die übermittelten Stimmen nach den Regeln des Vereins für
 * einen Beschluss reichen (12.3: Umlauf, Mehrheit, Beschlussfähigkeit), und verlangt sonst eine ausdrückliche Bestätigung.
 */
final class Beschlussuebernahme
{
    public function __construct(
        private readonly Antraege $antraege,
        private readonly Vereinsparameter $parameter,
        private readonly Foerderrichtlinie $richtlinie,
    ) {}

    /**
     * Ist das ein Eingang aus der Schnittstelle, der noch übernommen werden kann? Dann seine Angaben (IBAN im Klartext).
     *
     * @return array<string, string>
     */
    public function angaben(int $eingangId, bool $sperren = false): array
    {
        $e = DB::table('formulareingang')->where('id', $eingangId)->when($sperren, fn ($query) => $query->lockForUpdate())->first();
        if (! $e instanceof \stdClass || $e->schnittstelle_id === null) {
            throw new \DomainException('Dieser Eingang kam nicht über die Schnittstelle.');
        }
        if ($e->status !== 'bestaetigt') {
            throw new \DomainException('Dieser Eingang ist schon erledigt.');
        }

        /** @var array<string, string> */
        return Iban::inAngabenEntschluesseln(json_decode((string) $e->angaben, true, 512, JSON_THROW_ON_ERROR));
    }

    /**
     * Reichen die Stimmen nach den Regeln des Vereins am Tag des Beschlusses? Null = ja, sonst der Grund.
     *
     * @param  array<string, string>  $a
     */
    public function regelVerletzt(array $a): ?string
    {
        $am = $a['beschluss_am'];
        [$ja, $nein, $enth, $berechtigt] = [(int) $a['stimmen_ja'], (int) $a['stimmen_nein'], (int) $a['stimmen_enthaltung'], (int) $a['stimmberechtigt']];
        if ($a['beschluss_verfahren'] === 'umlauf' && (bool) $this->parameter->wert('abstimmung.umlauf_alle_zustimmen', $am)) {
            return $ja === $berechtigt ? null
                : "Im Umlauf müssen nach den Regeln des Vereins alle Stimmberechtigten zustimmen (§ 32 Abs. 3 BGB, Vereinsparameter „Umlauf: alle müssen zustimmen“). Übermittelt sind {$ja} Ja von {$berechtigt}.";
        }
        $mehrheit = (string) array_search($this->parameter->wert('abstimmung.mehrheit', $am), Abstimmungen::MEHRHEIT, true);
        $angenommen = match ($mehrheit) {
            'mitglieder' => $berechtigt < $ja * 2,
            'zwei_drittel' => $ja * 3 >= ($ja + $nein) * 2,
            'einstimmig' => $nein === 0,
            'alle' => $ja === $berechtigt,
            default => $ja > $nein,
        };
        $quorum = (int) $this->parameter->wert('abstimmung.beschlussfaehigkeit_prozent', $am);
        if (($ja + $nein + $enth) * 100 < $berechtigt * $quorum) {
            return "Beschlussfähig ist der Vorstand erst, wenn {$quorum} % der Stimmberechtigten mitstimmen. Übermittelt sind ".($ja + $nein + $enth)." von {$berechtigt}.";
        }

        return $angenommen ? null : 'Die Stimmen ('.$ja.' Ja, '.$nein.' Nein) erfüllen die Mehrheitsregel des Vereins nicht („'.Abstimmungen::MEHRHEIT[$mehrheit === '' ? 'abgegeben' : $mehrheit].'“).';
    }

    /**
     * Hinweise für den Übernahmedialog: Regeln, Fördervolumen, Zahl der Stimmberechtigten.
     *
     * @param  array<string, string>  $a
     * @return list<string>
     */
    public function hinweise(array $a): array
    {
        $hinweise = [];
        if (($regel = $this->regelVerletzt($a)) !== null) {
            $hinweise[] = $regel;
        }
        $vorstand = app(Gremien::class)->organ(Gremienart::Vorstand);
        if ($vorstand !== null) {
            $berechtigt = collect(app(Besetzungen::class)->am($a['beschluss_am'], gremiumId: $vorstand))
                ->filter(fn (\stdClass $b): bool => (bool) $b->stimmberechtigt)->pluck('partner_id')->unique()->count();
            if ($berechtigt !== (int) $a['stimmberechtigt']) {
                $hinweise[] = 'Laut Fundus hatte der Vorstand am '.Anzeige::datum($a['beschluss_am'])." {$berechtigt} Stimmberechtigte, die Plattform meldet {$a['stimmberechtigt']}.";
            }
        } else {
            $hinweise[] = 'In Fundus ist kein Vorstand eingerichtet; ohne ihn lässt sich der Beschluss nicht anlegen.';
        }
        $verfuegbar = $this->richtlinie->verfuegbar($a['beschluss_am']);
        if ($verfuegbar !== null && Foerderrichtlinie::cent($verfuegbar) < Foerderrichtlinie::cent($a['beschluss_betrag'])) {
            $hinweise[] = 'Das Fördervolumen '.substr($a['beschluss_am'], 0, 4).' reicht nicht: verfügbar '.Anzeige::euro($verfuegbar)
                .', bewilligt '.Anzeige::euro($a['beschluss_betrag']).'. Bitte zuerst das Fördervolumen anpassen.';
        }

        return $hinweise;
    }

    /** Hat der Partner diese IBAN heute schon als Bankverbindung? */
    public function bankverbindungVorhanden(int $partnerId, string $iban): bool
    {
        return DB::table('bankverbindung_zustand as z')->join('bankverbindung as b', 'b.id', '=', 'z.bankverbindung_id')
            ->where('b.partner_id', $partnerId)->where('z.iban_suchwert', Iban::suchwert($iban))
            ->whereRaw('(upper_inf(z.gueltig) or upper(z.gueltig) > current_date)')->exists();
    }

    /**
     * Übernehmen.
     *
     * @param  int|null  $antragstellerId  vorhandener Partner; null = Organisation aus den Angaben neu anlegen
     * @param  int|null  $zahlungsempfaengerId  wer das Geld bekommt, wenn nicht der Antragsteller (z. B. der Schulträger)
     * @param  bool  $bankverbindungAnlegen  die übermittelte IBAN als Bankverbindung des Zahlungsempfängers anlegen
     * @param  bool  $regelBestaetigt  die übernehmende Person hat einen Regelverstoß gesehen und übernimmt trotzdem
     * @return int die ID des Antrags
     */
    public function uebernehmen(int $eingangId, ?int $antragstellerId, string $empfaengerart, ?int $zahlungsempfaengerId = null,
        bool $bankverbindungAnlegen = false, bool $regelBestaetigt = false): int
    {
        if ($bankverbindungAnlegen) {
            Rechtspruefung::verlangen(Recht::BankverbindungMitgliedAendern, 'Eine Bankverbindung anlegen darf nur, wer das Recht „Bankverbindung eines Mitglieds ändern“ hat.');
        }

        return DB::transaction(function () use ($eingangId, $antragstellerId, $empfaengerart, $zahlungsempfaengerId, $bankverbindungAnlegen, $regelBestaetigt): int {
            $a = $this->angaben($eingangId, sperren: true);
            $eingang = DB::table('formulareingang as e')->join('schnittstelle as s', 's.id', '=', 'e.schnittstelle_id')
                ->where('e.id', $eingangId)->select('e.*', 's.bezeichnung as quelle')->first()
                ?? throw new \DomainException('Diesen Eingang gibt es nicht.');
            $regel = $this->regelVerletzt($a);
            if ($regel !== null && ! $regelBestaetigt) {
                throw new \DomainException($regel.' Bitte bestätigen, dass der Beschluss trotzdem gilt (z. B. weil die Satzung es erlaubt).');
            }
            $gremiumId = app(Gremien::class)->organ(Gremienart::Vorstand) ?? throw new \DomainException('In Fundus ist kein Vorstand eingerichtet.');
            foreach (array_filter([$antragstellerId, $zahlungsempfaengerId]) as $partnerId) {
                if (! DB::table('partner')->where('id', $partnerId)->exists()) {
                    throw new \DomainException('Diesen Partner gibt es nicht.');
                }
            }
            $eingangAm = $a['eingegangen_am'];

            $antragstellerId ??= app(Partnerverwaltung::class)->organisationAnlegen(
                $eingangAm, ['name' => $a['organisation']],
                isset($a['ort']) ? array_filter(['strasse' => $a['strasse'] ?? null, 'hausnummer' => $a['hausnummer'] ?? null, 'plz' => $a['plz'] ?? null, 'ort' => $a['ort']],
                    fn (?string $w): bool => $w !== null) : null,
                $a['email'], $a['telefon'] ?? null, Quelle::Verwaltung, "Antragsteller laut Schnittstelle „{$eingang->quelle}“",
            );

            $antragId = $this->antraege->erfassen(
                $antragstellerId, (int) $a['antragsart_id'], $eingangAm, $empfaengerart, $a['titel'], $a['beschreibung'],
                betrag: $a['betrag'], zielgruppe: $a['zielgruppe'] ?? null, zeitraumAb: $a['zeitraum_ab'] ?? null, zeitraumBis: $a['zeitraum_bis'] ?? null,
                finanzierungsplan: $a['finanzierungsplan'] ?? null,
            );
            $empfaenger = $zahlungsempfaengerId ?? $antragstellerId;
            $this->antraege->notiz($antragId, self::notiz($a, (string) $eingang->quelle, $empfaenger !== $antragstellerId));

            $dokumente = app(Dokumente::class);
            $dokumente->partnerBezug((int) $eingang->dokument_id, $antragstellerId, Bezugsrolle::Betrifft);
            $dokumente->antragBezug((int) $eingang->dokument_id, $antragId, Bezugsrolle::Betrifft);
            foreach (DB::table('formulareingang_anlage')->where('eingang_id', $eingangId)->orderBy('id')->pluck('dokument_id') as $anlage) {
                $dokumente->antragBezug((int) $anlage, $antragId, Bezugsrolle::AnlageZu);
            }

            $woher = "Beschluss auf „{$eingang->quelle}“ (Nummer {$a['externe_id']})";
            $this->antraege->statusWechseln($antragId, Antragsstatus::InVorpruefung, $woher);
            $this->antraege->statusWechseln($antragId, Antragsstatus::InBeratung, $woher);
            $stimmen = "{$a['stimmen_ja']} Ja, {$a['stimmen_nein']} Nein, {$a['stimmen_enthaltung']} Enthaltung von {$a['stimmberechtigt']} Stimmberechtigten"
                ." ({$woher})".($regel === null ? '' : '; übernommen trotz Hinweis: '.$regel);
            $this->antraege->entscheiden(
                $antragId, $a['beschluss_ergebnis'], $gremiumId, $a['beschluss_am'], $a['beschluss_verfahren'],
                betrag: $a['beschluss_betrag'], auflagen: $a['auflagen'] ?? null, fristVerwendungsnachweis: $a['frist_verwendungsnachweis'] ?? null,
                abstimmungsergebnis: $stimmen,
            );

            if ($bankverbindungAnlegen && ($a['auszahlung_weg'] ?? '') === 'ueberweisung' && ! $this->bankverbindungVorhanden($empfaenger, $a['iban'])) {
                app(Bankverbindungen::class)->anlegen($empfaenger, now()->toDateString(), $a['kontoinhaber'] ?? null, $a['iban'], $a['bic'] ?? null,
                    "Förderantrag {$a['externe_id']} über „{$eingang->quelle}“");
            }

            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Bewilligten Förderantrag aus der Schnittstelle übernommen', bezug: 'formulareingang:'.$eingangId);
            DB::table('formulareingang')->where('id', $eingangId)->update([
                'status' => 'uebernommen', 'antrag_id' => $antragId, 'erledigt_am' => now(), 'erledigt_von' => Auth::id(), 'angaben' => null,
            ]);

            return $antragId;
        });
    }

    /**
     * Was nicht in den Antrag gehört, aber für Rückfragen und Auszahlung nötig ist: interne Notiz (nie für den Antragsteller).
     *
     * @param  array<string, string>  $a
     */
    private static function notiz(array $a, string $quelle, bool $andererEmpfaenger): string
    {
        $zeilen = ["Bewilligt auf „{$quelle}“, Nummer dort: {$a['externe_id']}".(isset($a['link']) ? " ({$a['link']})" : '').'.',
            'Ansprechperson: '.$a['vorname'].' '.$a['nachname'].' ('.(Foerderantragsformat::ROLLE[$a['rolle']] ?? $a['rolle']).'), E-Mail '.$a['email']
            .(isset($a['telefon']) ? ', Telefon '.$a['telefon'] : '').'.'];
        if (isset($a['kosten_gesamt'])) {
            $zeilen[] = 'Gesamtkosten laut Antrag: '.Anzeige::euro($a['kosten_gesamt']).'.';
        }
        $zeilen[] = 'Auszahlung: '.(Foerderantragsformat::AUSZAHLUNG[$a['auszahlung_weg']] ?? $a['auszahlung_weg'])
            .(isset($a['iban']) ? ', Konto '.Iban::gekuerzt($a['iban']).(isset($a['kontoinhaber']) ? ' ('.$a['kontoinhaber'].')' : '') : '')
            .($andererEmpfaenger ? ', an einen anderen Empfänger als den Antragsteller' : '').'.';
        if (isset($a['verwendungszweck'])) {
            $zeilen[] = 'Verwendungszweck für die Überweisung: '.$a['verwendungszweck'];
        }

        return implode("\n", $zeilen);
    }
}
