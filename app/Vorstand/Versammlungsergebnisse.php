<?php

declare(strict_types=1);

namespace App\Vorstand;

use App\Kommunikation\Briefsatz;
use App\Kommunikation\Erscheinungsbild;
use App\Kommunikation\Typst;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Mitgliederversammlung durchführen (Fachkonzept 14.1): Vollmachten, Abstimmungs- und Wahlergebnisse je
 * Tagesordnungspunkt und das Protokoll. Die Vorbereitung (Einladung, Tagesordnung, Teilnehmerliste) macht
 * {@see Versammlungen}.
 *
 * Fundus bietet keine Online-Abstimmung (Fachkonzept 20). Wer online teilnimmt, stimmt in einem externen
 * Werkzeug ab (Vereinsparameter versammlung.abstimmungswerkzeug); Fundus erfasst dessen Ergebnis und legt das
 * Ergebnisprotokoll als Dokument ab. Präsenz- und Online-Stimmen werden zusammengezählt, und die Summe darf die
 * Zahl der anwesenden Stimmen nie übersteigen.
 *
 * Eine Stimme je stimmberechtigter Person (I71). Eine Vollmacht gibt die Stimme eines Mitglieds, das nicht
 * selbst anwesend ist, an eine anwesende Person; die Höchstzahl fremder Stimmen ist ein Vereinsparameter
 * (Satzung des Beispielvereins: drei). Kommt der Vollmachtgeber doch selbst, stimmt er selbst und die
 * Vollmacht zählt nicht.
 *
 * Ein erfasstes Ergebnis ist ein unveränderliches Ereignis mit den Regeln, nach denen gezählt wurde. Ist es
 * angenommen, entsteht sein Beschluss im Gremium „Mitgliederversammlung“ (Präfix M, Entscheidungsdatenbank 12.4);
 * bei einer Wahl außerdem die Besetzung des Amtes ab dem Tag der Versammlung (Gremienbesetzung aus Wahlen).
 */
final class Versammlungsergebnisse
{
    /** @var array<string, string> */
    public const ARTEN = ['beschluss' => 'Beschluss', 'wahl' => 'Wahl'];

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Versammlungen $versammlungen,
        private readonly Gremien $gremien,
        private readonly Beschluesse $beschluesse,
        private readonly Besetzungen $besetzungen,
        private readonly Aemter $aemter,
    ) {}

    // ---------------------------------------------------------------------------------------------
    // Vollmachten
    // ---------------------------------------------------------------------------------------------

    /** Höchstzahl fremder Stimmen je Person am Tag der Versammlung; 0 = keine Vollmachten zulässig. */
    public function vollmachtHoechstzahl(int $versammlungId): int
    {
        return (int) $this->parameter->wert('versammlung.vollmacht_hoechstzahl', (string) $this->versammlungen->versammlung($versammlungId)->datum);
    }

    /**
     * Vollmacht für diese Versammlung erfassen. Beide stehen als Stimmberechtigte auf der Teilnehmerliste;
     * der Bevollmächtigte hat höchstens so viele fremde Stimmen, wie der Vereinsparameter erlaubt.
     *
     * @param  int|null  $dokumentId  die unterschriebene Vollmacht (Dokumentenablage)
     */
    public function vollmachtErteilen(int $versammlungId, int $vollmachtgeberId, int $bevollmaechtigterId, ?int $dokumentId = null): int
    {
        $v = $this->versammlungen->versammlung($versammlungId);
        $this->mussLaufen($v, 'Vollmachten');
        $max = $this->vollmachtHoechstzahl($versammlungId);
        if ($max === 0) {
            throw new \DomainException('Bei dieser Versammlung sind keine Vollmachten zulässig (Vereinsparameter „Höchstzahl fremder Stimmen“ steht auf 0).');
        }
        if ($vollmachtgeberId === $bevollmaechtigterId) {
            throw new \DomainException('Niemand bevollmächtigt sich selbst.');
        }
        foreach ([$vollmachtgeberId => 'Der Vollmachtgeber', $bevollmaechtigterId => 'Der Bevollmächtigte'] as $partnerId => $rolle) {
            if (! DB::table('versammlung_teilnahme')->where(['versammlung_id' => $versammlungId, 'partner_id' => $partnerId, 'stimmberechtigt' => true])->exists()) {
                throw new \DomainException("{$rolle} steht nicht als stimmberechtigt auf der Teilnehmerliste.");
            }
        }
        if (DB::table('versammlung_vollmacht')->where(['versammlung_id' => $versammlungId, 'vollmachtgeber_id' => $vollmachtgeberId])->exists()) {
            throw new \DomainException('Der Vollmachtgeber hat für diese Versammlung schon eine Vollmacht erteilt.');
        }
        if (DB::table('versammlung_vollmacht')->where('versammlung_id', $versammlungId)->where(
            fn ($q) => $q->where('vollmachtgeber_id', $bevollmaechtigterId)->orWhere('bevollmaechtigter_id', $vollmachtgeberId))->exists()) {
            throw new \DomainException('Eine Vollmacht lässt sich nicht weitergeben: Wer vertreten wird, vertritt niemanden, und wer vertritt, wird nicht selbst vertreten.');
        }
        $bisher = (int) DB::table('versammlung_vollmacht')->where(['versammlung_id' => $versammlungId, 'bevollmaechtigter_id' => $bevollmaechtigterId])->count();
        if ($bisher >= $max) {
            throw new \DomainException("Der Bevollmächtigte vertritt schon {$bisher} fremde Stimme(n); erlaubt sind höchstens {$max}.");
        }
        if ($dokumentId !== null && ! DB::table('dokument')->where('id', $dokumentId)->exists()) {
            throw new \DomainException('Dieses Dokument gibt es nicht.');
        }

        return DB::transaction(function () use ($versammlungId, $vollmachtgeberId, $bevollmaechtigterId, $dokumentId): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Vollmacht erfassen', bezug: "versammlung:{$versammlungId}");

            return (int) DB::table('versammlung_vollmacht')->insertGetId([
                'versammlung_id' => $versammlungId, 'vollmachtgeber_id' => $vollmachtgeberId,
                'bevollmaechtigter_id' => $bevollmaechtigterId, 'dokument_id' => $dokumentId, 'erfasst_von' => Auth::id(),
            ]);
        });
    }

    /**
     * Vollmachten mit Namen und dem Hinweis, ob sie jetzt wirken.
     *
     * @return list<\stdClass> id, vollmachtgeber, bevollmaechtigter, dokument_id, wirksam
     */
    public function vollmachten(int $versammlungId): array
    {
        $v = $this->versammlungen->versammlung($versammlungId);
        $name = fn (string $spalte): string => "coalesce((select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = {$spalte} and n.gueltig @> ?::date),
                             (select o.name from organisationsname o where o.partner_id = {$spalte} and o.gueltig @> ?::date))";

        return array_values(DB::select(
            "select vm.id, vm.dokument_id, {$name('vm.vollmachtgeber_id')} as vollmachtgeber, {$name('vm.bevollmaechtigter_id')} as bevollmaechtigter,
                    (geber.anwesenheit is null and bevoll.anwesenheit is not null) as wirksam
               from versammlung_vollmacht vm
               join versammlung_teilnahme geber on geber.versammlung_id = vm.versammlung_id and geber.partner_id = vm.vollmachtgeber_id
               join versammlung_teilnahme bevoll on bevoll.versammlung_id = vm.versammlung_id and bevoll.partner_id = vm.bevollmaechtigter_id
              where vm.versammlung_id = ? order by 4, 3",
            [$v->datum, $v->datum, $v->datum, $v->datum, $versammlungId],
        ));
    }

    // ---------------------------------------------------------------------------------------------
    // Stimmen und Ergebnisse
    // ---------------------------------------------------------------------------------------------

    /**
     * Stimmen dieser Versammlung jetzt: alle, anwesende, davon vor Ort und online. Eine Vollmacht wirkt, wenn der
     * Bevollmächtigte anwesend ist und der Vollmachtgeber nicht; sie zählt im Kanal des Bevollmächtigten.
     *
     * @return array{gesamt: int, anwesend: int, praesenz: int, online: int, vollmachten: int}
     */
    public function stimmen(int $versammlungId): array
    {
        $z = DB::selectOne(
            "select count(*) as gesamt,
                    count(*) filter (where anwesenheit = 'praesenz') as praesenz,
                    count(*) filter (where anwesenheit = 'online') as online
               from versammlung_teilnahme where versammlung_id = ? and stimmberechtigt",
            [$versammlungId],
        );
        $v = DB::selectOne(
            "select count(*) filter (where bevoll.anwesenheit = 'praesenz') as praesenz,
                    count(*) filter (where bevoll.anwesenheit = 'online') as online
               from versammlung_vollmacht vm
               join versammlung_teilnahme geber on geber.versammlung_id = vm.versammlung_id and geber.partner_id = vm.vollmachtgeber_id
               join versammlung_teilnahme bevoll on bevoll.versammlung_id = vm.versammlung_id and bevoll.partner_id = vm.bevollmaechtigter_id
              where vm.versammlung_id = ? and geber.anwesenheit is null",
            [$versammlungId],
        );
        $praesenz = (int) $z->praesenz + (int) $v->praesenz;
        $online = (int) $z->online + (int) $v->online;

        return ['gesamt' => (int) $z->gesamt, 'anwesend' => $praesenz + $online, 'praesenz' => $praesenz, 'online' => $online,
            'vollmachten' => (int) $v->praesenz + (int) $v->online];
    }

    /**
     * Die Regeln, nach denen bei dieser Versammlung gezählt wird: Regel des Gremiums „Mitgliederversammlung“,
     * sonst der Vereinsparameter am Tag der Versammlung.
     *
     * @return array{mehrheit: string, quorum_prozent: int}
     */
    public function regeln(int $versammlungId): array
    {
        $datum = (string) $this->versammlungen->versammlung($versammlungId)->datum;
        $organ = $this->gremien->organ(Gremienart::Mitgliederversammlung);
        $gremium = $organ === null ? ['mehrheit' => null, 'beschlussfaehigkeit_prozent' => null] : $this->gremien->abstimmungsregeln($organ, $datum);

        return [
            'mehrheit' => $gremium['mehrheit'] ?? (string) array_search($this->parameter->wert('abstimmung.mehrheit', $datum), Abstimmungen::MEHRHEIT, true),
            'quorum_prozent' => $gremium['beschlussfaehigkeit_prozent'] ?? (int) $this->parameter->wert('abstimmung.beschlussfaehigkeit_prozent', $datum),
        ];
    }

    /**
     * Zählt ein Ergebnis aus, ohne etwas zu speichern (für {@see ergebnisErfassen} und {@see ergebnisBerichtigen}).
     *
     * Stichentscheid (Satzung des Beispielvereins): Bei Stimmengleichheit und einfacher Mehrheit entscheidet
     * die Stimme der Versammlungsleitung. Ob der Verein das kennt, prüft der Aufrufer (Vereinsparameter); hier nur, ob
     * die Lage passt: einfache Mehrheit, beschlussfähig, gleich viele Ja und Nein, mindestens ein Ja.
     *
     * @param  array{ja: int, nein: int, enthaltung: int}  $praesenz
     * @param  array{ja: int, nein: int, enthaltung: int}  $online
     * @param  string|null  $stichentscheid  „ja“ oder „nein“: wie die Versammlungsleitung bei Stimmengleichheit entschied
     * @return array{ja: int, nein: int, enthaltung: int, stimmen_gesamt: int, stimmen_anwesend: int, beschlussfaehig: bool, mehrheit_erreicht: bool,
     *               angenommen: bool, stimmengleichheit: bool, text: string}
     */
    public static function auszaehlen(string $mehrheit, int $quorumProzent, int $stimmenGesamt, int $stimmenAnwesend, array $praesenz, array $online, ?string $stichentscheid = null): array
    {
        $ja = $praesenz['ja'] + $online['ja'];
        $nein = $praesenz['nein'] + $online['nein'];
        $enthaltung = $praesenz['enthaltung'] + $online['enthaltung'];

        $beschlussfaehig = $stimmenAnwesend * 100 >= $stimmenGesamt * $quorumProzent;
        $erreicht = match ($mehrheit) {
            'abgegeben' => $ja > $nein,
            // mehr als die Hälfte aller Stimmberechtigten, auch der nicht Anwesenden
            'mitglieder' => $ja * 2 > $stimmenGesamt,
            'zwei_drittel' => $ja > 0 && $ja * 3 >= ($ja + $nein) * 2,
            'einstimmig' => $ja > 0 && $nein === 0,
            // alle Stimmberechtigten: fehlende Stimmen und Enthaltungen zählen wie Nein
            'alle' => $ja === $stimmenGesamt,
            default => throw new \InvalidArgumentException("Unbekannte Mehrheitsregel: {$mehrheit}"),
        };

        // Nur bei der einfachen Mehrheit hilft der Stichentscheid; „alle“ und „Stimmberechtigte“ zählen nicht Ja gegen Nein
        $gleichheit = $mehrheit === 'abgegeben' && $beschlussfaehig && $ja === $nein && $ja > 0;
        if ($stichentscheid !== null) {
            if (! in_array($stichentscheid, ['ja', 'nein'], true)) {
                throw new \InvalidArgumentException("Unbekannter Stichentscheid: {$stichentscheid}");
            }
            if (! $gleichheit) {
                throw new \DomainException('Einen Stichentscheid gibt es nur bei Stimmengleichheit (gleich viele Ja und Nein), einfacher Mehrheit der abgegebenen Stimmen und beschlussfähiger Versammlung.');
            }
            $erreicht = $stichentscheid === 'ja';
        }

        $text = "{$ja} Ja, {$nein} Nein, {$enthaltung} Enthaltung bei {$stimmenAnwesend} von {$stimmenGesamt} Stimmen"
            .($online['ja'] + $online['nein'] + $online['enthaltung'] > 0
                ? " (davon online: {$online['ja']} Ja, {$online['nein']} Nein, {$online['enthaltung']} Enthaltung)" : '')
            .($stichentscheid === null ? '' : '; bei Stimmengleichheit entschied die Versammlungsleitung mit '.($stichentscheid === 'ja' ? 'Ja' : 'Nein'));

        return ['ja' => $ja, 'nein' => $nein, 'enthaltung' => $enthaltung, 'stimmen_gesamt' => $stimmenGesamt, 'stimmen_anwesend' => $stimmenAnwesend,
            'beschlussfaehig' => $beschlussfaehig, 'mehrheit_erreicht' => $erreicht, 'angenommen' => $beschlussfaehig && $erreicht,
            'stimmengleichheit' => $gleichheit, 'text' => $text];
    }

    /**
     * Ergebnis einer Abstimmung oder Wahl festhalten. Es entsteht nur, was angenommen ist: der Beschluss
     * (Präfix M) und bei einer Wahl die Besetzung des Amtes ab dem Tag der Versammlung.
     *
     * @param  array{ja: int, nein: int, enthaltung: int}  $praesenz  Stimmen vor Ort
     * @param  array{ja: int, nein: int, enthaltung: int}  $online  Stimmen aus dem externen Abstimmungswerkzeug
     * @param  string|null  $mehrheit  Code aus {@see Abstimmungen::MEHRHEIT}; ohne Angabe die Regel der Versammlung (z. B. zwei Drittel für eine Satzungsänderung)
     * @param  array{amt_id?: int, kandidat_id?: int, amtszeit_bis?: ?string}|null  $wahl  nur bei art = wahl
     * @param  string|null  $stichentscheid  „ja“/„nein“ bei Stimmengleichheit, nur mit Vereinsparameter versammlung.stichentscheid
     * @return array{id: int, angenommen: bool, beschlussfaehig: bool, beschluss_id: ?int, besetzung_id: ?int, text: string}
     */
    public function ergebnisErfassen(
        int $versammlungId,
        string $art,
        string $titel,
        ?string $wortlaut,
        array $praesenz,
        array $online = ['ja' => 0, 'nein' => 0, 'enthaltung' => 0],
        ?int $topId = null,
        ?string $mehrheit = null,
        bool $geheim = false,
        ?int $werkzeugDokumentId = null,
        ?array $wahl = null,
        ?string $stichentscheid = null,
    ): array {
        if (! array_key_exists($art, self::ARTEN)) {
            throw new \InvalidArgumentException("Unbekannte Art: {$art}");
        }
        $v = $this->versammlungen->versammlung($versammlungId);
        $this->mussLaufen($v, 'Ergebnisse');
        if ($v->datum > now()->toDateString()) {
            throw new \DomainException('Ergebnisse erfasst man am Tag der Versammlung, nicht vorher.');
        }
        if (! DB::table('versammlung_teilnahme')->where('versammlung_id', $versammlungId)->where('stimmberechtigt', true)->exists()) {
            throw new \DomainException('Ohne Teilnehmerliste mit Stimmberechtigten lässt sich kein Ergebnis erfassen.');
        }
        if ($topId !== null && ! DB::table('versammlung_top')->where(['id' => $topId, 'versammlung_id' => $versammlungId])->exists()) {
            throw new \DomainException('Der Tagesordnungspunkt gehört nicht zu dieser Versammlung.');
        }

        $regeln = $this->regeln($versammlungId);
        $mehrheit ??= $regeln['mehrheit'];
        $praesenz = self::stimmenPruefen($praesenz);
        $online = self::stimmenPruefen($online);
        $imWerkzeug = $online['ja'] + $online['nein'] + $online['enthaltung'];
        $vorOrt = $praesenz['ja'] + $praesenz['nein'] + $praesenz['enthaltung'];
        if ($vorOrt + $imWerkzeug === 0) {
            throw new \DomainException('Bitte die Stimmen eintragen.');
        }

        $stimmen = $this->stimmen($versammlungId);
        if ($vorOrt > 0 && $v->form === 'virtuell') {
            throw new \DomainException('Diese Versammlung findet nur online statt; es gibt keine Stimmen vor Ort.');
        }
        if ($vorOrt > $stimmen['praesenz']) {
            throw new \DomainException("Vor Ort wurden {$vorOrt} Stimmen gezählt, es sind aber nur {$stimmen['praesenz']} Stimmen anwesend (mit Vollmachten). Bitte die Anwesenheit der Teilnehmerliste prüfen.");
        }
        if ($imWerkzeug > 0) {
            $this->onlineErlaubt($v, $geheim, $werkzeugDokumentId);
            if ($imWerkzeug > $stimmen['online']) {
                throw new \DomainException("Im Abstimmungswerkzeug wurden {$imWerkzeug} Stimmen gezählt, es nehmen aber nur {$stimmen['online']} Stimmen online teil (mit Vollmachten). Bitte die Anwesenheit der Teilnehmerliste prüfen.");
            }
        } elseif ($werkzeugDokumentId !== null) {
            throw new \DomainException('Ein Ergebnisprotokoll des Werkzeugs gehört nur zu einer Abstimmung mit Online-Stimmen.');
        }

        $this->stichentscheidPruefen($versammlungId, $stichentscheid);
        $ergebnis = self::auszaehlen($mehrheit, $regeln['quorum_prozent'], $stimmen['gesamt'], $stimmen['anwesend'], $praesenz, $online, $stichentscheid);

        if ($art === 'wahl') {
            if ($wahl === null || ! isset($wahl['amt_id'], $wahl['kandidat_id'])) {
                throw new \DomainException('Bei einer Wahl bitte Amt und Kandidat angeben.');
            }
            $amt = $this->aemter->am((int) $wahl['amt_id'], (string) $v->datum)
                ?? throw new \DomainException('Das Amt besteht am Tag der Versammlung nicht.');
            $name = $this->personenname((int) $wahl['kandidat_id'], (string) $v->datum);
            $titel = trim($titel) === '' ? "Wahl: {$amt->bezeichnung}" : $titel;
            $wortlaut = "{$name} wird für das Amt „{$amt->bezeichnung}“ gewählt.";
        } elseif ($wahl !== null) {
            throw new \DomainException('Amt und Kandidat gehören nur zu einer Wahl.');
        }
        if (trim((string) $wortlaut) === '') {
            throw new \DomainException('Bitte den Wortlaut des Antrags angeben.');
        }
        if (trim($titel) === '') {
            throw new \DomainException('Bitte einen Titel angeben.');
        }

        $amtId = isset($wahl['amt_id']) ? (int) $wahl['amt_id'] : null;
        $kandidatId = isset($wahl['kandidat_id']) ? (int) $wahl['kandidat_id'] : null;
        $amtszeitBis = $art === 'wahl' && ! empty($wahl['amtszeit_bis']) ? (string) $wahl['amtszeit_bis'] : null;

        return DB::transaction(function () use ($versammlungId, $v, $art, $titel, $wortlaut, $praesenz, $online, $topId, $mehrheit, $geheim, $werkzeugDokumentId, $amtId, $kandidatId, $amtszeitBis, $regeln, $ergebnis, $stichentscheid): array {
            $beschlussId = null;
            $besetzungId = null;
            if ($ergebnis['angenommen']) {
                [$beschlussId, $besetzungId] = $this->beschlussFassen($v, $art, $titel, (string) $wortlaut, $ergebnis['text'], $amtId, $kandidatId, $amtszeitBis);
            }

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, "Ergebnis erfassen: {$titel}", bezug: "versammlung:{$versammlungId}");
            $id = (int) DB::table('versammlung_abstimmung')->insertGetId([
                'versammlung_id' => $versammlungId, 'top_id' => $topId, 'art' => $art, 'titel' => trim($titel), 'wortlaut' => trim((string) $wortlaut),
                'geheim' => $geheim, 'mehrheit' => $mehrheit, 'quorum_prozent' => $regeln['quorum_prozent'],
                'praesenz_ja' => $praesenz['ja'], 'praesenz_nein' => $praesenz['nein'], 'praesenz_enthaltung' => $praesenz['enthaltung'],
                'online_ja' => $online['ja'], 'online_nein' => $online['nein'], 'online_enthaltung' => $online['enthaltung'],
                'stimmen_gesamt' => $ergebnis['stimmen_gesamt'], 'stimmen_anwesend' => $ergebnis['stimmen_anwesend'],
                'beschlussfaehig' => $ergebnis['beschlussfaehig'], 'angenommen' => $ergebnis['angenommen'],
                'werkzeug_dokument_id' => $werkzeugDokumentId, 'beschluss_id' => $beschlussId,
                'amt_id' => $amtId, 'kandidat_id' => $kandidatId, 'amtszeit_bis' => $amtszeitBis, 'besetzung_id' => $besetzungId,
                'stichentscheid' => $stichentscheid, 'erfasst_von' => Auth::id(),
            ]);

            return ['id' => $id, 'angenommen' => $ergebnis['angenommen'], 'beschlussfaehig' => $ergebnis['beschlussfaehig'],
                'beschluss_id' => $beschlussId, 'besetzung_id' => $besetzungId, 'text' => $ergebnis['text']];
        });
    }

    /**
     * Ein falsch erfasstes Ergebnis berichtigen (z. B. verzählt oder in der falschen Zeile eingetragen). Das alte
     * Ergebnis bleibt unverändert stehen; die Berichtigung ist eine neue Zeile mit Verweis und Begründung (GoBD,
     * Korrektur statt Änderung). Sie betrifft denselben Antrag oder dieselbe Wahl und dieselbe Momentaufnahme der
     * anwesenden Stimmen; neu sind nur die Stimmen, die Mehrheitsregel, der Stichentscheid und der Nachweis aus
     * dem Werkzeug.
     *
     * Folgen für die Entscheidungsdatenbank (12.4):
     *  - bleibt es angenommen: Beschluss und Besetzung bleiben, wie sie sind (die Berichtigung verweist darauf);
     *  - wird es angenommen: Der Beschluss entsteht jetzt (bei einer Wahl mit der Besetzung ab dem Versammlungstag);
     *  - war es angenommen und ist es nicht mehr: Der Beschluss gilt ab dem Versammlungstag als „aufgehoben“ mit dem
     *    Vermerk der Berichtigung. Eine angenommene Wahl lässt sich so nicht zurückdrehen, weil die Person schon im
     *    Amt geführt wird; das bleibt eine Entscheidung von Hand (siehe Fehlermeldung).
     *
     * @param  array{ja: int, nein: int, enthaltung: int}  $praesenz
     * @param  array{ja: int, nein: int, enthaltung: int}  $online
     * @return array{id: int, angenommen: bool, beschlussfaehig: bool, beschluss_id: ?int, besetzung_id: ?int, text: string}
     */
    public function ergebnisBerichtigen(
        int $ergebnisId,
        string $begruendung,
        array $praesenz,
        array $online = ['ja' => 0, 'nein' => 0, 'enthaltung' => 0],
        ?string $mehrheit = null,
        ?bool $geheim = null,
        ?int $werkzeugDokumentId = null,
        ?string $stichentscheid = null,
    ): array {
        $alt = DB::table('versammlung_abstimmung')->where('id', $ergebnisId)->first() ?? throw new \DomainException('Dieses Ergebnis gibt es nicht.');
        $versammlungId = (int) $alt->versammlung_id;
        $v = $this->versammlungen->versammlung($versammlungId);
        $this->mussLaufen($v, 'Berichtigungen');
        if (DB::table('versammlung_abstimmung')->where('berichtigt_id', $ergebnisId)->exists()) {
            throw new \DomainException('Dieses Ergebnis ist schon berichtigt. Bitte die geltende Berichtigung berichtigen.');
        }
        if (trim($begruendung) === '') {
            throw new \DomainException('Eine Berichtigung braucht eine Begründung (zum Beispiel „Stimmen vor Ort verzählt, Nachzählung 14 Ja“).');
        }

        $mehrheit ??= (string) $alt->mehrheit;
        if (! array_key_exists($mehrheit, Abstimmungen::MEHRHEIT)) {
            throw new \InvalidArgumentException("Unbekannte Mehrheitsregel: {$mehrheit}");
        }
        $geheim ??= (bool) $alt->geheim;
        $praesenz = self::stimmenPruefen($praesenz);
        $online = self::stimmenPruefen($online);
        $vorOrt = $praesenz['ja'] + $praesenz['nein'] + $praesenz['enthaltung'];
        $imWerkzeug = $online['ja'] + $online['nein'] + $online['enthaltung'];
        if ($vorOrt + $imWerkzeug === 0) {
            throw new \DomainException('Bitte die Stimmen eintragen.');
        }
        if ($vorOrt > 0 && $v->form === 'virtuell') {
            throw new \DomainException('Diese Versammlung findet nur online statt; es gibt keine Stimmen vor Ort.');
        }
        // Maßstab ist die Momentaufnahme der damaligen Abstimmung, nicht die Anwesenheit jetzt
        if ($vorOrt + $imWerkzeug > (int) $alt->stimmen_anwesend) {
            throw new \DomainException("Es wurden {$vorOrt} Stimmen vor Ort und {$imWerkzeug} online eingetragen, bei der Abstimmung waren aber nur {$alt->stimmen_anwesend} Stimmen anwesend.");
        }
        if ($imWerkzeug > 0) {
            $this->onlineErlaubt($v, $geheim, $werkzeugDokumentId);
        } elseif ($werkzeugDokumentId !== null) {
            throw new \DomainException('Ein Ergebnisprotokoll des Werkzeugs gehört nur zu einer Abstimmung mit Online-Stimmen.');
        }

        $this->stichentscheidPruefen($versammlungId, $stichentscheid);
        $ergebnis = self::auszaehlen($mehrheit, (int) $alt->quorum_prozent, (int) $alt->stimmen_gesamt, (int) $alt->stimmen_anwesend, $praesenz, $online, $stichentscheid);
        $bisherAngenommen = (bool) $alt->angenommen;
        if ($bisherAngenommen && ! $ergebnis['angenommen'] && $alt->art === 'wahl') {
            throw new \DomainException('Diese Wahl war als angenommen erfasst, und die gewählte Person wird seitdem im Amt geführt. Ein „nicht gewählt“ lässt sich darum nicht als Berichtigung erfassen. Bitte im Protokoll festhalten und die Besetzung mit dem Vorstand klären.');
        }

        return DB::transaction(function () use ($alt, $v, $begruendung, $praesenz, $online, $mehrheit, $geheim, $werkzeugDokumentId, $stichentscheid, $ergebnis, $bisherAngenommen, $versammlungId): array {
            $beschlussId = $bisherAngenommen && $ergebnis['angenommen'] ? (int) $alt->beschluss_id : null;
            $besetzungId = $bisherAngenommen && $ergebnis['angenommen'] && $alt->besetzung_id !== null ? (int) $alt->besetzung_id : null;
            $begruendung = trim($begruendung);

            if (! $bisherAngenommen && $ergebnis['angenommen']) {
                [$beschlussId, $besetzungId] = $this->beschlussFassen($v, (string) $alt->art, (string) $alt->titel, (string) $alt->wortlaut, $ergebnis['text'],
                    $alt->amt_id === null ? null : (int) $alt->amt_id, $alt->kandidat_id === null ? null : (int) $alt->kandidat_id,
                    $alt->amtszeit_bis === null ? null : (string) $alt->amtszeit_bis);
            } elseif ($bisherAngenommen && ! $ergebnis['angenommen']) {
                $this->beschluesse->nichtGefasst((int) $alt->beschluss_id, "Ergebnis berichtigt, nicht angenommen: {$begruendung}");
            }

            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, "Ergebnis berichtigen: {$alt->titel}", bezug: "versammlung:{$versammlungId}", kommentar: $begruendung);
            $id = (int) DB::table('versammlung_abstimmung')->insertGetId([
                'versammlung_id' => $versammlungId, 'top_id' => $alt->top_id, 'art' => $alt->art, 'titel' => $alt->titel, 'wortlaut' => $alt->wortlaut,
                'geheim' => $geheim, 'mehrheit' => $mehrheit, 'quorum_prozent' => $alt->quorum_prozent,
                'praesenz_ja' => $praesenz['ja'], 'praesenz_nein' => $praesenz['nein'], 'praesenz_enthaltung' => $praesenz['enthaltung'],
                'online_ja' => $online['ja'], 'online_nein' => $online['nein'], 'online_enthaltung' => $online['enthaltung'],
                'stimmen_gesamt' => $alt->stimmen_gesamt, 'stimmen_anwesend' => $alt->stimmen_anwesend,
                'beschlussfaehig' => $ergebnis['beschlussfaehig'], 'angenommen' => $ergebnis['angenommen'],
                'werkzeug_dokument_id' => $werkzeugDokumentId, 'beschluss_id' => $beschlussId,
                'amt_id' => $alt->amt_id, 'kandidat_id' => $alt->kandidat_id, 'amtszeit_bis' => $alt->amtszeit_bis, 'besetzung_id' => $besetzungId,
                'stichentscheid' => $stichentscheid, 'berichtigt_id' => $alt->id, 'begruendung' => $begruendung, 'erfasst_von' => Auth::id(),
            ]);

            return ['id' => $id, 'angenommen' => $ergebnis['angenommen'], 'beschlussfaehig' => $ergebnis['beschlussfaehig'],
                'beschluss_id' => $beschlussId, 'besetzung_id' => $besetzungId, 'text' => $ergebnis['text']];
        });
    }

    /** Kennt der Verein am Tag der Versammlung den Stichentscheid der Versammlungsleitung (Vereinsparameter)? */
    public function stichentscheidErlaubt(int $versammlungId): bool
    {
        return (bool) $this->parameter->wert('versammlung.stichentscheid', (string) $this->versammlungen->versammlung($versammlungId)->datum);
    }

    /**
     * Erfasste Ergebnisse mit Beschlussnummer und Tagesordnungspunkt, in der Reihenfolge der Erfassung. Ein
     * berichtigtes Ergebnis trägt die ID seiner Berichtigung (berichtigt_durch); ohne $auchBerichtigte kommen nur
     * die geltenden.
     *
     * @return list<\stdClass>
     */
    public function ergebnisse(int $versammlungId, bool $auchBerichtigte = true): array
    {
        return array_values(array_filter(DB::select(
            'select a.*, t.nummer as top_nummer, t.titel as top_titel, b.nummer as beschluss_nummer,
                    (select n.id from versammlung_abstimmung n where n.berichtigt_id = a.id) as berichtigt_durch
               from versammlung_abstimmung a
               left join versammlung_top t on t.id = a.top_id
               left join beschluss b on b.id = a.beschluss_id
              where a.versammlung_id = ? order by a.id',
            [$versammlungId],
        ), fn (\stdClass $e): bool => $auchBerichtigte || $e->berichtigt_durch === null));
    }

    // ---------------------------------------------------------------------------------------------
    // Protokoll
    // ---------------------------------------------------------------------------------------------

    /**
     * Entwurf des Protokolls aus den erfassten Daten: Eckdaten, Anwesenheit, Beschlussfähigkeit und die
     * Tagesordnung mit den Ergebnissen. Die Schriftführung ergänzt Beratung und Wortbeiträge; unterschrieben
     * wird auf Papier (Satzung des Beispielvereins).
     */
    public function protokollEntwurf(int $versammlungId): string
    {
        $v = $this->versammlungen->versammlung($versammlungId);
        $stimmen = $this->stimmen($versammlungId);
        $teilnehmer = $this->versammlungen->teilnehmer($versammlungId);
        $stimmberechtigteDa = count(array_filter($teilnehmer, fn (\stdClass $t): bool => $t->stimmberechtigt && $t->anwesenheit !== null));
        $gaeste = count(array_filter($teilnehmer, fn (\stdClass $t): bool => ! $t->stimmberechtigt));
        $quorum = $this->regeln($versammlungId)['quorum_prozent'];

        $zeilen = [
            '# '.self::protokolltitel($v),
            '',
            '**Ort:** '.$v->ort.' · **Beginn:** '.substr((string) $v->beginn, 0, 5).' Uhr · **Form:** '.(Versammlungen::FORMEN[$v->form] ?? $v->form),
            '',
            "**Anwesend:** {$stimmberechtigteDa} stimmberechtigte Personen von {$stimmen['gesamt']} Stimmberechtigten"
                .($stimmen['vollmachten'] > 0 ? ", dazu {$stimmen['vollmachten']} Stimme(n) durch Vollmacht" : '')
                .", also {$stimmen['anwesend']} von {$stimmen['gesamt']} Stimmen (vor Ort {$stimmen['praesenz']}, online {$stimmen['online']})"
                .($gaeste > 0 ? "; {$gaeste} Gast/Gäste ohne Stimme" : '').'.',
            '',
            '**Beschlussfähigkeit:** '.($quorum === 0 ? 'Die Versammlung ist ohne Mindestanwesenheit beschlussfähig.'
                : ($stimmen['anwesend'] * 100 >= $stimmen['gesamt'] * $quorum
                    ? "Die Versammlung ist beschlussfähig ({$quorum} % der Stimmen erforderlich)."
                    : "Die Versammlung ist nicht beschlussfähig ({$quorum} % der Stimmen erforderlich).")),
            '',
        ];

        $ergebnisse = $this->ergebnisse($versammlungId, auchBerichtigte: false);
        $punkte = $this->versammlungen->tagesordnung($versammlungId);
        foreach ($punkte as $top) {
            $zeilen[] = "## TOP {$top->nummer}: {$top->titel}";
            $zeilen[] = '';
            foreach (array_filter($ergebnisse, fn (\stdClass $e): bool => (int) $e->top_id === (int) $top->id) as $e) {
                array_push($zeilen, ...self::ergebnisZeilen($e));
            }
            $zeilen[] = '_Beratung:_ …';
            $zeilen[] = '';
        }
        $ohneTop = array_filter($ergebnisse, fn (\stdClass $e): bool => $e->top_id === null);
        if ($ohneTop !== []) {
            $zeilen[] = '## Weitere Beschlüsse und Wahlen';
            $zeilen[] = '';
            foreach ($ohneTop as $e) {
                array_push($zeilen, ...self::ergebnisZeilen($e));
            }
        }

        return implode("\n", $zeilen)."\n";
    }

    /** Neue Fassung des Protokolls; die erste braucht keine Begründung, jede weitere sagt, was sie berichtigt. */
    public function protokollSpeichern(int $versammlungId, string $text, ?string $begruendung = null): int
    {
        $v = $this->versammlungen->versammlung($versammlungId);
        if ($v->status === 'geplant') {
            throw new \DomainException('Ein Protokoll gibt es erst, wenn zur Versammlung eingeladen wurde.');
        }
        if ($v->datum > now()->toDateString()) {
            throw new \DomainException('Das Protokoll entsteht am Tag der Versammlung oder danach.');
        }
        if (trim($text) === '') {
            throw new \DomainException('Das Protokoll ist leer.');
        }
        $letzte = $this->protokoll($versammlungId);
        if ($letzte !== null && trim((string) $begruendung) === '') {
            throw new \DomainException('Eine neue Fassung des Protokolls braucht eine Begründung (zum Beispiel „Berichtigung zu TOP 3“).');
        }
        if ($letzte !== null && trim($text) === trim((string) $letzte->text)) {
            throw new \DomainException('Der Text ist unverändert.');
        }

        return DB::transaction(function () use ($versammlungId, $text, $begruendung, $letzte): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, $letzte === null ? 'Protokoll erfassen' : 'Protokoll berichtigen',
                bezug: "versammlung:{$versammlungId}", kommentar: $letzte === null ? null : trim((string) $begruendung));

            return (int) DB::table('versammlung_protokoll')->insertGetId([
                'versammlung_id' => $versammlungId, 'fassung' => $letzte === null ? 1 : (int) $letzte->fassung + 1,
                'text' => trim($text), 'begruendung' => $letzte === null ? null : trim((string) $begruendung), 'erstellt_von' => Auth::id(),
            ]);
        });
    }

    /** Die geltende (letzte) Fassung des Protokolls. */
    public function protokoll(int $versammlungId): ?\stdClass
    {
        return DB::table('versammlung_protokoll')->where('versammlung_id', $versammlungId)->orderByDesc('fassung')->first();
    }

    /**
     * Die geltende Fassung des Protokolls als PDF/A zum Ausdrucken und Unterschreiben (Satzung des Beispielvereins
     * § 13 Abs. 4: Schriftführung und Versammlungsleitung unterschreiben). Unterschrieben wird auf Papier; den Scan
     * legt man in der Dokumentenablage ab. Kopf und Logo kommen aus dem Erscheinungsbild am Tag der Versammlung.
     *
     * @return array{name: string, inhalt: string} Dateiname und PDF
     */
    public function protokollPdf(int $versammlungId): array
    {
        $v = $this->versammlungen->versammlung($versammlungId);
        $protokoll = $this->protokoll($versammlungId) ?? throw new \DomainException('Es gibt noch kein Protokoll. Bitte zuerst „Protokoll schreiben“.');
        $tag = (string) $v->datum;
        $titel = self::protokolltitel($v);

        $pdf = Typst::pdf('protokoll.typ', [
            'titel' => $titel,
            'verein' => (string) $this->parameter->wert('verein.name', $tag),
            'kopf' => Erscheinungsbild::daten($tag),
            'bloecke' => Briefsatz::bloecke((string) $protokoll->text, []),
            'fassung' => "{$titel} · Fassung {$protokoll->fassung} vom ".Anzeige::datum((string) $protokoll->erstellt_am),
            'unterschriften' => ['Versammlungsleitung', 'Protokollführung'],
        ], Erscheinungsbild::dateien($tag));

        return ['name' => 'protokoll-'.$tag.'-fassung-'.$protokoll->fassung.'.pdf', 'inhalt' => $pdf];
    }

    /** @return list<\stdClass> alle Fassungen, die neueste zuerst */
    public function protokollFassungen(int $versammlungId): array
    {
        return array_values(DB::table('versammlung_protokoll')->where('versammlung_id', $versammlungId)->orderByDesc('fassung')->get()->all());
    }

    // ---------------------------------------------------------------------------------------------

    /** Bezeichnung des externen Abstimmungswerkzeugs am Tag der Versammlung; leer = keines eingetragen. */
    public function werkzeug(int $versammlungId): string
    {
        return trim((string) $this->parameter->wert('versammlung.abstimmungswerkzeug', (string) $this->versammlungen->versammlung($versammlungId)->datum));
    }

    private function onlineErlaubt(\stdClass $v, bool $geheim, ?int $dokumentId): void
    {
        $datum = (string) $v->datum;
        if ($v->form === 'praesenz') {
            throw new \DomainException('Diese Versammlung hat keine Online-Teilnahme.');
        }
        if (trim((string) $this->parameter->wert('versammlung.abstimmungswerkzeug', $datum)) === '') {
            throw new \DomainException('Online-Stimmen kommen aus dem externen Abstimmungswerkzeug. Bitte es zuerst in den Vereinsparametern eintragen („Abstimmungswerkzeug bei hybrider Versammlung“).');
        }
        if ($geheim && ! (bool) $this->parameter->wert('versammlung.abstimmungswerkzeug_geheim', $datum)) {
            throw new \DomainException('Eine geheime Abstimmung mit Online-Stimmen setzt voraus, dass das Werkzeug das Wahlgeheimnis zusichert (Vereinsparameter „Werkzeug sichert das Wahlgeheimnis zu“).');
        }
        if ($dokumentId === null) {
            throw new \DomainException('Bitte das Ergebnisprotokoll des Abstimmungswerkzeugs als Dokument anhängen (Nachweis der Online-Stimmen).');
        }
        if (! DB::table('dokument')->where('id', $dokumentId)->exists()) {
            throw new \DomainException('Dieses Dokument gibt es nicht.');
        }
    }

    /**
     * @param  array{ja?: int, nein?: int, enthaltung?: int}  $stimmen
     * @return array{ja: int, nein: int, enthaltung: int}
     */
    private static function stimmenPruefen(array $stimmen): array
    {
        $ergebnis = [];
        foreach (['ja', 'nein', 'enthaltung'] as $feld) {
            $wert = (int) ($stimmen[$feld] ?? 0);
            if ($wert < 0) {
                throw new \DomainException('Stimmen sind nie negativ.');
            }
            $ergebnis[$feld] = $wert;
        }

        return $ergebnis;
    }

    /** @return list<string> */
    private static function ergebnisZeilen(\stdClass $e): array
    {
        $kopf = ($e->art === 'wahl' ? 'Wahl: ' : 'Antrag: ').$e->titel;
        $stimmen = ((int) $e->praesenz_ja + (int) $e->online_ja).' Ja, '.((int) $e->praesenz_nein + (int) $e->online_nein).' Nein, '
            .((int) $e->praesenz_enthaltung + (int) $e->online_enthaltung)." Enthaltung bei {$e->stimmen_anwesend} von {$e->stimmen_gesamt} Stimmen";
        $ausgang = $e->angenommen ? 'angenommen als Beschluss '.$e->beschluss_nummer
            : ($e->beschlussfaehig ? 'abgelehnt' : 'nicht beschlussfähig, nicht angenommen');
        $stich = $e->stichentscheid === null ? '' : ', bei Stimmengleichheit entschied die Versammlungsleitung mit '.($e->stichentscheid === 'ja' ? 'Ja' : 'Nein');
        $zeilen = ["**{$kopf}**", $e->wortlaut, "_Ergebnis:_ {$stimmen}{$stich}. {$ausgang}".($e->geheim ? ' (geheim abgestimmt)' : '').'.'];
        if ($e->berichtigt_id !== null) {
            $zeilen[] = "_Berichtigt:_ {$e->begruendung}";
        }
        $zeilen[] = '';

        return $zeilen;
    }

    /**
     * Beschluss im Gremium „Mitgliederversammlung“ anlegen, bei einer Wahl auch die Besetzung ab dem Versammlungstag.
     *
     * @return array{0: int, 1: ?int} Beschluss-ID, Besetzungs-ID
     */
    private function beschlussFassen(\stdClass $v, string $art, string $titel, string $wortlaut, string $text, ?int $amtId, ?int $kandidatId, ?string $amtszeitBis): array
    {
        $organ = $this->gremien->organ(Gremienart::Mitgliederversammlung)
            ?? throw new \DomainException('Es gibt noch kein Gremium „Mitgliederversammlung“ (Vorstand & Anträge › Gremien & Ämter). Ohne dieses lässt sich kein Beschluss festhalten.');
        $beschlussId = $this->beschluesse->erfassen((int) $organ, (string) $v->datum, 'sitzung', $titel, $wortlaut, ergebnis: $text, erledigt: $art === 'wahl');
        $besetzungId = $art === 'wahl'
            ? $this->besetzungen->besetzen((int) $amtId, (int) $kandidatId, (string) $v->datum, $amtszeitBis, beschlussId: $beschlussId, bezug: "versammlung:{$v->id}")
            : null;

        return [$beschlussId, $besetzungId];
    }

    /** „Protokoll der ordentlichen Mitgliederversammlung am 30.06.2026“ (Genitiv, darum nicht Versammlungen::ARTEN) */
    private static function protokolltitel(\stdClass $v): string
    {
        $art = ['ordentlich' => 'ordentlichen Mitgliederversammlung', 'ausserordentlich' => 'außerordentlichen Mitgliederversammlung'][$v->art] ?? 'Mitgliederversammlung';

        return "Protokoll der {$art} am ".Anzeige::datum((string) $v->datum);
    }

    private function stichentscheidPruefen(int $versammlungId, ?string $stichentscheid): void
    {
        if ($stichentscheid !== null && ! $this->stichentscheidErlaubt($versammlungId)) {
            throw new \DomainException('Einen Stichentscheid der Versammlungsleitung kennt der Verein nicht (Vereinsparameter „Stichentscheid der Versammlungsleitung“). Bei Stimmengleichheit ist der Antrag abgelehnt.');
        }
    }

    private function personenname(int $partnerId, string $stichtag): string
    {
        $name = DB::selectOne(
            "select coalesce((select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = ? and n.gueltig @> ?::date),
                             (select o.name from organisationsname o where o.partner_id = ? and o.gueltig @> ?::date)) as name",
            [$partnerId, $stichtag, $partnerId, $stichtag],
        )->name;

        return $name === null ? throw new \DomainException('Diesen Kandidaten gibt es nicht.') : (string) $name;
    }

    private function mussLaufen(\stdClass $v, string $was): void
    {
        if ($v->status !== 'eingeladen') {
            throw new \DomainException("{$was} gibt es nur bei einer Versammlung, zu der eingeladen wurde und die noch nicht abgeschlossen ist.");
        }
    }
}
