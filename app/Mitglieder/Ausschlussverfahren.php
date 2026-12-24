<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Protokoll\Erfassung;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Ausschluss eines Mitglieds (Fachkonzept 6.2, I54):
 *
 *   einleiten → anhoeren → beschliessen → ggf. berufungEinlegen → berufungEntscheiden
 *        └────────┴─▶ einstellen
 *
 * Zuständiges Organ, Anhörungsfrist und Berufungsfrist sind Vereinsparameter nach der Satzung (5.12).
 * Die Mitgliedschaft endet mit dem Beschluss; eine Berufung setzt nur den Vermerk „Berufung offen“,
 * wird sie erfolgreich entschieden, läuft die Mitgliedschaft weiter wie zuvor.
 */
final class Ausschlussverfahren
{
    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Mitgliederverwaltung $mitglieder,
        private readonly Mitgliederauskunft $auskunft,
        private readonly Gremien $gremien,
    ) {}

    /** Letzter Tag der Anhörung, wenn das Verfahren an diesem Tag beginnt */
    public function anhoerungsfrist(string $eingeleitetAm): string
    {
        return CarbonImmutable::parse($eingeleitetAm)
            ->addDays((int) $this->parameter->wert('mitgliedschaft.ausschluss_anhoerung_tage', $eingeleitetAm))->toDateString();
    }

    /** Organ, das über den Ausschluss entscheidet */
    public function organ(string $tag): Gremienart
    {
        return Gremienart::from((string) $this->parameter->wert('mitgliedschaft.ausschluss_organ', $tag));
    }

    /** Das laufende oder zuletzt beschlossene Verfahren der Mitgliedschaft; eingestellte zählen nicht */
    public function aktuell(int $mitgliedschaftId): ?\stdClass
    {
        return DB::table('mitgliedschaft_ausschluss')->where('mitgliedschaft_id', $mitgliedschaftId)->whereNull('eingestellt_am')
            ->orderByDesc('id')->first();
    }

    /**
     * Alle Verfahren der Mitgliedschaft als Klartext, auch eingestellte, mit Begründung, Anhörung, Beschluss, Einstellung
     * und Berufung (Fachkonzept 6.2). Bisher stand das nur in der Datenbank (Abgleich „Daten ohne Anzeige“).
     *
     * @return list<array{text: string, vermerk: string|null}>
     */
    public function verlauf(int $mitgliedschaftId): array
    {
        $zeilen = DB::select(
            'select v.*, b.nummer as beschluss, bb.nummer as berufung_beschluss
               from mitgliedschaft_ausschluss v
               left join beschluss b on b.id = v.beschluss_id
               left join beschluss bb on bb.id = v.berufung_beschluss_id
              where v.mitgliedschaft_id = ? order by v.id',
            [$mitgliedschaftId],
        );
        $eingestellt = Erfassung::gesetzt('mitgliedschaft_ausschluss', array_values(array_map(fn (\stdClass $v): int => (int) $v->id, $zeilen)), 'eingestellt_am');

        $liste = [];
        foreach ($zeilen as $v) {
            $teile = ['Ausschlussverfahren eingeleitet am '.Anzeige::datum($v->eingeleitet_am)];
            if ($v->anhoerung_am !== null) {
                $teile[] = 'angehört am '.Anzeige::datum($v->anhoerung_am);
            } elseif ($v->anhoerung_bis !== null) {
                $teile[] = 'Anhörung bis '.Anzeige::datum($v->anhoerung_bis);
            }
            if ($v->beschluss !== null) {
                $teile[] = 'Beschluss '.$v->beschluss.($v->wirksam_ab === null ? '' : ', wirksam ab '.Anzeige::datum($v->wirksam_ab));
            }
            if ($v->eingestellt_am !== null) {
                $teile[] = 'eingestellt am '.Anzeige::datum($v->eingestellt_am);
            }
            if ($v->berufung_am !== null) {
                $teile[] = 'Berufung am '.Anzeige::datum($v->berufung_am).match ($v->berufung_ergebnis) {
                    'aufgehoben' => ': Ausschluss aufgehoben', 'bestaetigt' => ': Ausschluss bestätigt', default => '',
                }.($v->berufung_beschluss === null ? '' : ' ('.$v->berufung_beschluss.')');
            }
            $vermerk = array_filter([
                Erfassung::vermerk('Eingeleitet', $v->angelegt_von, $v->angelegt_am, $v->begruendung),
                $v->stellungnahme === null ? null : 'Stellungnahme: '.$v->stellungnahme,
                $v->eingestellt_am === null ? null
                    : Erfassung::vermerk('Eingestellt', $eingestellt[(string) $v->id]['von'] ?? null, $v->eingestellt_am, $v->einstellungsgrund),
            ]);
            $liste[] = ['text' => implode(' · ', $teile), 'vermerk' => $vermerk === [] ? null : implode("\n", $vermerk)];
        }

        return $liste;
    }

    /** @return array<int, string> Beschlüsse des Organs seit dem Tag, die noch gelten */
    public function beschlussauswahl(Gremienart $art, string $seit): array
    {
        return DB::table('beschluss as b')->join('gremium as g', 'g.id', '=', 'b.gremium_id')
            ->where('g.art', $art->value)->where('b.gefasst_am', '>=', $seit)
            ->orderByDesc('b.gefasst_am')->orderByDesc('b.id')->get(['b.id', 'b.nummer', 'b.titel'])
            ->mapWithKeys(fn (\stdClass $b): array => [(int) $b->id => "{$b->nummer} {$b->titel}"])->all();
    }

    public function einleiten(int $mitgliedschaftId, string $am, string $begruendung, ?string $anhoerungBis = null): int
    {
        if (trim($begruendung) === '') {
            throw new MitgliedschaftNichtMoeglich('Ein Ausschlussverfahren braucht eine Begründung.');
        }
        $bis = $anhoerungBis ?? $this->anhoerungsfrist($am);
        if ($bis < $this->anhoerungsfrist($am)) {
            throw new MitgliedschaftNichtMoeglich('Die Anhörungsfrist endet frühestens am '.Anzeige::datum($this->anhoerungsfrist($am)).' (Vereinsparameter „Ausschluss: Anhörungsfrist“).');
        }
        if (! in_array($this->auskunft->statusAm($mitgliedschaftId, $am), [Status::Aktiv, Status::Ruhend], true)) {
            throw new MitgliedschaftNichtMoeglich('Ein Ausschluss lässt sich nur für ein aktives oder ruhendes Mitglied einleiten.');
        }

        return $this->vorgang(Aenderungsart::Ersterfassung, 'Ausschluss einleiten', null, function () use ($mitgliedschaftId, $am, $begruendung, $bis): int {
            if (DB::table('mitgliedschaft_ausschluss')->where('mitgliedschaft_id', $mitgliedschaftId)->whereNull('beschluss_id')->whereNull('eingestellt_am')->exists()) {
                throw new MitgliedschaftNichtMoeglich('Für diese Mitgliedschaft läuft schon ein Ausschlussverfahren.');
            }

            return (int) DB::table('mitgliedschaft_ausschluss')->insertGetId([
                'mitgliedschaft_id' => $mitgliedschaftId, 'eingeleitet_am' => $am, 'begruendung' => trim($begruendung),
                'anhoerung_bis' => $bis, 'angelegt_von' => Auth::id(),
            ]);
        });
    }

    /**
     * Anhörung dokumentieren. Ohne Stellungnahme des Mitglieds erst nach Ablauf der Frist.
     *
     * @param  string|null  $stellungnahme  null: das Mitglied hat sich nicht geäußert
     */
    public function anhoeren(int $mitgliedschaftId, string $am, ?string $stellungnahme): void
    {
        $v = $this->offen($mitgliedschaftId);
        $text = trim((string) $stellungnahme);
        if ($v->anhoerung_am !== null) {
            throw new MitgliedschaftNichtMoeglich('Die Anhörung ist schon dokumentiert.');
        }
        if ($am < $v->eingeleitet_am) {
            throw new MitgliedschaftNichtMoeglich('Die Anhörung kann nicht vor der Einleitung liegen.');
        }
        if ($text === '' && $am <= $v->anhoerung_bis) {
            throw new MitgliedschaftNichtMoeglich('Ohne Stellungnahme endet die Anhörung erst nach der Frist ('.Anzeige::datum((string) $v->anhoerung_bis).').');
        }
        $this->aendern($v, 'Anhörung zum Ausschluss', ['anhoerung_am' => $am, 'stellungnahme' => $text === '' ? 'Keine Stellungnahme bis zum Fristende.' : $text]);
    }

    public function einstellen(int $mitgliedschaftId, string $am, string $grund): void
    {
        $v = $this->offen($mitgliedschaftId);
        if (trim($grund) === '') {
            throw new MitgliedschaftNichtMoeglich('Bitte angeben, warum das Verfahren endet.');
        }
        if ($am < $v->eingeleitet_am) {
            throw new MitgliedschaftNichtMoeglich('Das Verfahren kann nicht vor der Einleitung enden.');
        }
        $this->aendern($v, 'Ausschlussverfahren einstellen', ['eingestellt_am' => $am, 'einstellungsgrund' => trim($grund)]);
    }

    /** @param  string  $wirksamAb  erster Tag ohne Mitgliedschaft */
    public function beschliessen(int $mitgliedschaftId, int $beschlussId, string $wirksamAb, ?string $kommentar = null, bool $folgenErledigen = false): void
    {
        $v = $this->offen($mitgliedschaftId);
        if ($v->anhoerung_am === null) {
            throw new MitgliedschaftNichtMoeglich('Ohne dokumentierte Anhörung kein Ausschluss.');
        }
        $beschluss = $this->beschluss($beschlussId, $this->organ((string) $v->eingeleitet_am), (string) $v->anhoerung_am);
        if ($wirksamAb < (string) $beschluss->gefasst_am) {
            throw new MitgliedschaftNichtMoeglich('Der Ausschluss kann nicht vor dem Beschluss vom '.Anzeige::datum((string) $beschluss->gefasst_am).' wirken.');
        }
        DB::transaction(function () use ($v, $mitgliedschaftId, $beschlussId, $beschluss, $wirksamAb, $kommentar, $folgenErledigen): void {
            $this->aendern($v, 'Ausschluss beschließen', ['beschluss_id' => $beschlussId, 'wirksam_ab' => $wirksamAb]);
            $this->mitglieder->ausschliessen($mitgliedschaftId, $wirksamAb, 'Beschluss '.$beschluss->nummer, $kommentar, $folgenErledigen);
            $this->regelnJetztPruefen();
        });
    }

    /** Letzter Tag für eine Berufung, oder null, wenn die Satzung keine vorsieht */
    public function berufungsfrist(\stdClass $verfahren): ?string
    {
        $tag = (string) DB::table('beschluss')->where('id', $verfahren->beschluss_id)->value('gefasst_am');
        $monate = (int) $this->parameter->wert('mitgliedschaft.ausschluss_berufung_monate', $tag);

        return $monate === 0 ? null : CarbonImmutable::parse($tag)->addMonthsNoOverflow($monate)->toDateString();
    }

    /**
     * Berufung vermerken. Die Frist beginnt laut Satzung mit der Mitteilung an das Mitglied; Fundus kennt deren Zugang
     * nicht und rechnet ab dem Beschluss. Eine spätere Berufung braucht deshalb eine Begründung statt abgelehnt zu werden.
     */
    public function berufungEinlegen(int $mitgliedschaftId, string $am, ?string $kommentar = null): void
    {
        $v = $this->beschlossen($mitgliedschaftId);
        $frist = $this->berufungsfrist($v);
        if ($v->berufung_am !== null) {
            throw new MitgliedschaftNichtMoeglich('Eine Berufung ist schon vermerkt.');
        }
        if ($frist === null) {
            throw new MitgliedschaftNichtMoeglich('Die Satzung sieht keine Berufung vor (Vereinsparameter „Ausschluss: Berufungsfrist“).');
        }
        if ($am < (string) DB::table('beschluss')->where('id', $v->beschluss_id)->value('gefasst_am')) {
            throw new MitgliedschaftNichtMoeglich('Eine Berufung kann nicht vor dem Beschluss eingehen.');
        }
        if ($am > $frist && blank($kommentar)) {
            throw new MitgliedschaftNichtMoeglich('Nach Fristende ('.Anzeige::datum($frist).') bitte begründen, warum die Berufung noch zählt, z. B. späterer Zugang der Mitteilung.');
        }
        DB::transaction(function () use ($v, $mitgliedschaftId, $am, $kommentar): void {
            $this->aendern($v, 'Berufung gegen den Ausschluss', ['berufung_am' => $am], $kommentar);
            $this->vermerk($mitgliedschaftId, true, $v);
        });
    }

    /** @param  bool  $aufgehoben  true: Die Berufung hat Erfolg, die Mitgliedschaft läuft weiter */
    public function berufungEntscheiden(int $mitgliedschaftId, bool $aufgehoben, int $beschlussId, string $kommentar): void
    {
        $v = $this->beschlossen($mitgliedschaftId);
        if ($v->berufung_am === null || $v->berufung_ergebnis !== null) {
            throw new MitgliedschaftNichtMoeglich('Es ist keine Berufung offen.');
        }
        if (trim($kommentar) === '') {
            throw new MitgliedschaftNichtMoeglich('Bitte die Entscheidung kurz begründen.');
        }
        $this->beschluss($beschlussId, Gremienart::Mitgliederversammlung, (string) $v->berufung_am);
        DB::transaction(function () use ($v, $mitgliedschaftId, $aufgehoben, $beschlussId, $kommentar): void {
            $this->aendern($v, 'Berufung entscheiden', [
                'berufung_ergebnis' => $aufgehoben ? 'aufgehoben' : 'bestaetigt', 'berufung_beschluss_id' => $beschlussId,
            ], $kommentar);
            if ($aufgehoben) {
                $this->mitglieder->ausschlussZuruecknehmen($mitgliedschaftId, (string) $v->wirksam_ab, $kommentar);
            } else {
                $this->vermerk($mitgliedschaftId, false, $v);
            }
            $this->regelnJetztPruefen();
        });
    }

    private function vermerk(int $mitgliedschaftId, bool $offen, \stdClass $v): void
    {
        $zeile = new Zeitreihe('mitgliedschaft_status', ['mitgliedschaft_id' => $mitgliedschaftId])->am((string) $v->wirksam_ab)
            ?? throw new MitgliedschaftNichtMoeglich('Der Ausschluss steht nicht mehr im Verlauf der Mitgliedschaft.');
        DB::update("update mitgliedschaft_status set berufung_offen = ? where id = ? and beendigungsgrund = 'ausschluss'", [$offen, $zeile->id]);
    }

    private function offen(int $mitgliedschaftId): \stdClass
    {
        $v = $this->aktuell($mitgliedschaftId);

        return $v !== null && $v->beschluss_id === null ? $v
            : throw new MitgliedschaftNichtMoeglich('Für diese Mitgliedschaft läuft kein Ausschlussverfahren.');
    }

    private function beschlossen(int $mitgliedschaftId): \stdClass
    {
        $v = $this->aktuell($mitgliedschaftId);

        return $v !== null && $v->beschluss_id !== null ? $v
            : throw new MitgliedschaftNichtMoeglich('Für diese Mitgliedschaft gibt es keinen beschlossenen Ausschluss.');
    }

    private function beschluss(int $id, Gremienart $organ, string $fruehestens): \stdClass
    {
        $b = DB::table('beschluss')->where('id', $id)->first();
        if ($b === null || $this->gremien->art((int) $b->gremium_id) !== $organ) {
            throw new MitgliedschaftNichtMoeglich('Dafür braucht es einen Beschluss: '.$organ->bezeichnung().'.');
        }
        if ((string) $b->gefasst_am < $fruehestens) {
            throw new MitgliedschaftNichtMoeglich('Der Beschluss '.$b->nummer.' ist älter als der Schritt davor ('.Anzeige::datum($fruehestens).').');
        }
        if (DB::table('beschluss_zustand')->where('beschluss_id', $id)->where('status', 'aufgehoben')->exists()) {
            throw new MitgliedschaftNichtMoeglich('Der Beschluss '.$b->nummer.' ist aufgehoben.');
        }

        return $b;
    }

    /** @param  array<string, mixed>  $werte */
    private function aendern(\stdClass $verfahren, string $vorgang, array $werte, ?string $kommentar = null): void
    {
        $this->vorgang(Aenderungsart::Fortschreibung, $vorgang, $kommentar,
            fn (): int => DB::table('mitgliedschaft_ausschluss')->where('id', $verfahren->id)->update($werte));
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $tun
     * @return T
     */
    private function vorgang(Aenderungsart $art, string $vorgang, ?string $kommentar, \Closure $tun): mixed
    {
        return DB::transaction(function () use ($art, $vorgang, $kommentar, $tun): mixed {
            Kontext::vorgang($art, Quelle::Verwaltung, $vorgang, kommentar: $kommentar);

            return $tun();
        });
    }

    private function regelnJetztPruefen(): void
    {
        DB::statement('SET CONSTRAINTS ausschlussregeln IMMEDIATE');
        DB::statement('SET CONSTRAINTS ausschlussregeln DEFERRED');
    }
}
