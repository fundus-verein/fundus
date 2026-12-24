<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Begruendungsfeld;
use App\Filament\Dialogbreite;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Seiten\Mitglieder\Partnerformular;
use App\Filament\Seiten\Verwaltung\Einrichtung;
use App\Vereinsparameter\Parameteraenderungen;
use App\Vereinsparameter\ParameterUngueltig;
use App\Vereinsparameter\Themen;
use App\Vereinsparameter\Werteliste;
use App\Vereinsparameter\Werttyp;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\DB;

/**
 * Vereinsparameter in einem Dialog ändern, an jeder Stelle gleich (Fachkonzept 5.12; 25.11.2026): auf der Seite
 * Einrichtung, unter „Texte“ und am Zahnrad der Fachseiten.
 *
 *  - werte:  mehrere Werte zusammen (Gruppen oder einzelne Schlüssel) mit einem „gilt ab“, einer Grundlage und einem
 *            Kommentar; gespeichert wird nur, was sich geändert hat, alles oder nichts.
 *  - wert:   ein Wert, auch das Logo und Werte mit schon geplanter Änderung („Spätere Einträge“).
 *  - wertVerlauf, umsetzen, ablehnen, zurueckziehen: wie in der Tabelle „Alle Werte“.
 *
 * Geprüft wird im Dienst (Parameteraenderungen) und in der Datenbank.
 */
trait BearbeitetWerte
{
    use MeldetRegelverstoesse;

    public function werteAction(): Action
    {
        return $this->mehrfachaktion(Action::make('werte')->label('Bearbeiten')->icon('heroicon-o-pencil-square')->color('gray')->size('sm'));
    }

    /** Die Werte kommen aus den Argumenten (gruppen oder schluessel) oder aus der Tabellenzeile („parameter“). */
    protected function mehrfachaktion(Action $aktion): Action
    {
        return $aktion
            ->recht(Recht::VereinsparameterAendern)
            ->modalHeading(fn (array $arguments, ?array $record): string => (string) ($arguments['titel'] ?? $record['bezeichnung'] ?? 'Werte ändern'))
            ->modalWidth(Dialogbreite::BREIT)
            ->modalSubmitActionLabel('Speichern')
            ->schema(fn (array $arguments, ?array $record): array => $this->werteformular($this->wertezeilen($arguments, $record)))
            ->vorbelegen(fn (array $arguments, ?array $record): array => ['ab' => now()->toDateString(), ...$this->wertevorgabe($this->wertezeilen($arguments, $record))])
            ->action(fn (array $data, array $arguments, ?array $record) => $this->werteSpeichern($this->wertezeilen($arguments, $record), $data));
    }

    public function wertAction(): Action
    {
        return $this->einzelaktion(Action::make('wert')->label('Ändern')->icon('heroicon-o-pencil-square'));
    }

    public function wertVerlaufAction(): Action
    {
        return $this->verlaufsaktion(Action::make('wertVerlauf')->label('Verlauf')->icon('heroicon-o-clock'));
    }

    public function umsetzenAction(): Action
    {
        return $this->umsetzaktion();
    }

    public function ablehnenAction(): Action
    {
        return $this->ablehnaktion();
    }

    public function zurueckziehenAction(): Action
    {
        return $this->zurueckziehaktion();
    }

    /** Die Zeile kommt aus der Tabelle ($record) oder, auf der Seite, aus den Argumenten der Aktion. */
    protected function einzelaktion(Action $aktion): Action
    {
        $z = fn (?array $record, array $arguments): array => $this->wertezeile($record, $arguments);

        return $aktion
            ->recht(Recht::VereinsparameterAendern)
            ->modalHeading(fn (?array $record, array $arguments): string => $z($record, $arguments)['bezeichnung'])
            ->modalDescription(fn (?array $record, array $arguments): string => $z($record, $arguments)['erklaerung'].($z($record, $arguments)['finanziell']
                ? ' Finanzieller Parameter: Ist die Freigabe eingeschaltet, gilt der neue Wert erst, wenn eine zweite Person ihn umsetzt.'
                : ''))
            ->modalWidth(fn (?array $record, array $arguments): Width => ($z($record, $arguments)['leitplanken']['format'] ?? '') === 'markdown' ? Dialogbreite::NORMAL : Dialogbreite::SCHMAL)
            ->schema(fn (?array $record, array $arguments): array => self::einzelformular($z($record, $arguments)))
            ->vorbelegen(fn (?array $record, array $arguments): array => [
                'ab' => now()->toDateString(),
                'wert' => Einrichtung::formularwert(Werttyp::from($z($record, $arguments)['werttyp']), $z($record, $arguments)['wert_roh']),
            ])
            ->action(fn (array $data, ?array $record, array $arguments) => $this->wertSpeichern($z($record, $arguments), $data))
            ->modalSubmitActionLabel(fn (?array $record, array $arguments): string => $z($record, $arguments)['finanziell'] ? 'Ändern bzw. beantragen' : 'Ändern');
    }

    protected function verlaufsaktion(Action $aktion): Action
    {
        return $aktion
            ->modalHeading(fn (?array $record, array $arguments): string => 'Verlauf: '.$this->wertezeile($record, $arguments)['bezeichnung'])
            ->modalContent(fn (?array $record, array $arguments) => view('filament.seiten.parameter-verlauf', [
                'verlauf' => self::wertverlauf($this->wertezeile($record, $arguments)['schluessel']),
                'heute' => now()->toDateString(),
            ]))
            ->modalSubmitAction(false)->modalCancelActionLabel('Schließen');
    }

    /** Offener Antrag: nur für andere Personen umsetzbar (Vier-Augen-Prinzip, I63) */
    protected function umsetzaktion(): Action
    {
        $z = fn (?array $record, array $arguments): array => $this->wertezeile($record, $arguments);

        return Action::make('umsetzen')->label('Umsetzen')->icon('heroicon-o-check')->color('success')->button()->size('sm')
            ->visible(fn (?array $record, array $arguments): bool => $z($record, $arguments)['antrag_id'] !== null && $z($record, $arguments)['antrag_von'] !== auth()->id())
            ->recht(Recht::VereinsparameterAendern)
            ->requiresConfirmation()
            ->modalDescription(fn (?array $record, array $arguments): string => "Neuer Wert: {$z($record, $arguments)['antrag']}. Grundlage: ".($z($record, $arguments)['antrag_grundlage'] ?? '–').'.')
            ->action(fn (?array $record, array $arguments) => $this->werteschritt(
                fn () => app(Parameteraenderungen::class)->umsetzen((int) auth()->id(), (int) $z($record, $arguments)['antrag_id']), 'Umgesetzt',
            ));
    }

    protected function ablehnaktion(): Action
    {
        $z = fn (?array $record, array $arguments): array => $this->wertezeile($record, $arguments);

        return Action::make('ablehnen')->label('Ablehnen')->icon('heroicon-o-x-mark')->color('danger')->link()
            ->visible(fn (?array $record, array $arguments): bool => $z($record, $arguments)['antrag_id'] !== null && $z($record, $arguments)['antrag_von'] !== auth()->id())
            ->recht(Recht::VereinsparameterAendern)
            ->schema([Begruendungsfeld::grund()])
            ->action(fn (array $data, ?array $record, array $arguments) => $this->werteschritt(
                fn () => app(Parameteraenderungen::class)->ablehnen((int) auth()->id(), (int) $z($record, $arguments)['antrag_id'], $data['grund']), 'Abgelehnt',
            ));
    }

    protected function zurueckziehaktion(): Action
    {
        $z = fn (?array $record, array $arguments): array => $this->wertezeile($record, $arguments);

        return Action::make('zurueckziehen')->label('Zurückziehen')->icon('heroicon-o-arrow-uturn-left')->color('gray')->link()
            ->visible(fn (?array $record, array $arguments): bool => $z($record, $arguments)['antrag_id'] !== null && $z($record, $arguments)['antrag_von'] === auth()->id())
            ->requiresConfirmation()->modalDescription('Es bleibt beim bisherigen Wert. Die Änderung lässt sich neu beantragen.')
            ->action(fn (?array $record, array $arguments) => $this->werteschritt(
                fn () => app(Parameteraenderungen::class)->zurueckziehen((int) auth()->id(), (int) $z($record, $arguments)['antrag_id']), 'Zurückgezogen',
            ));
    }

    /**
     * @param  array<string, mixed>|null  $record
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function wertezeile(?array $record, array $arguments): array
    {
        return isset($record['werttyp']) ? $record
            : app(Werteliste::class)->zeile((string) ($arguments['schluessel'] ?? $record['schluessel'] ?? '')) ?? throw new ParameterUngueltig('Diesen Vereinsparameter gibt es nicht.');
    }

    /**
     * @param  array<string, mixed>  $arguments  gruppen oder schluessel (Listen)
     * @param  array<string, mixed>|null  $record
     * @return array<string, array<string, mixed>>
     */
    private function wertezeilen(array $arguments, ?array $record = null): array
    {
        $arguments['schluessel'] ??= $record['parameter'] ?? null;

        return isset($arguments['schluessel'])
            ? app(Werteliste::class)->zeilen(schluessel: array_values((array) $arguments['schluessel']))
            : app(Werteliste::class)->zeilen(gruppen: array_values((array) ($arguments['gruppen'] ?? [])));
    }

    /**
     * Im gemeinsamen Formular stehen nur Werte ohne offenen Antrag und ohne schon geplante Änderung; das Logo wird einzeln geändert.
     *
     * @param  array<string, mixed>  $z
     */
    private static function gemeinsamAenderbar(array $z): bool
    {
        return $z['antrag_id'] === null && $z['geplant'] === null && $z['werttyp'] !== Werttyp::VerweisDokument->value;
    }

    private static function feldname(string $schluessel): string
    {
        return 'w_'.str_replace('.', '__', $schluessel);
    }

    /**
     * @param  array<string, array<string, mixed>>  $zeilen
     * @return array<string, mixed>
     */
    private function wertevorgabe(array $zeilen): array
    {
        $daten = [];
        foreach ($zeilen as $z) {
            if (self::gemeinsamAenderbar($z)) {
                $daten[self::feldname($z['schluessel'])] = Einrichtung::formularwert(Werttyp::from($z['werttyp']), $z['wert_roh']);
            }
        }

        return $daten;
    }

    /**
     * @param  array<string, array<string, mixed>>  $zeilen
     * @return list<Component|Field>
     */
    private function werteformular(array $zeilen): array
    {
        $gruppen = [];
        $nachweise = [];
        foreach ($zeilen as $z) {
            if (! self::gemeinsamAenderbar($z)) {
                $grund = $z['antrag_id'] !== null ? "offener Antrag: {$z['antrag']}" : ($z['geplant'] !== null ? "schon geplant, {$z['geplant']}" : 'wird einzeln geändert');
                $gruppen[$z['gruppe']][] = Text::make("{$z['bezeichnung']}: {$z['wert']} ({$grund}). Bitte unter Verwaltung › Einrichtung einzeln ändern.")->columnSpanFull();

                continue;
            }
            if ($z['grundlage_erforderlich'] !== 'keine') {
                $nachweise[] = $z['bezeichnung'];
            }
            $feld = Einrichtung::wertfeld($z, self::feldname($z['schluessel']), $z['bezeichnung'])
                ->erlaeuterung($z['erklaerung'].($z['finanziell'] ? ' Finanzieller Parameter: braucht je nach Freigabe eine zweite Person.' : ''));
            if ($z['wert_roh'] === null) {
                $feld->required(false);
            }
            if (($z['leitplanken']['max_laenge'] ?? 0) > 300 && $z['werttyp'] === Werttyp::Text->value) {
                $feld->columnSpanFull();
            }
            $gruppen[$z['gruppe']][] = $feld;
        }

        $bloecke = [];
        foreach ($gruppen as $gruppe => $felder) {
            $thema = Themen::themaVon((string) $gruppe);
            $bloecke[] = count($gruppen) === 1
                ? Grid::make(['lg' => 2, '2xl' => 3])->columnSpanFull()->schema($felder)
                : Section::make($thema === null ? 'Weitere' : Themen::THEMEN[$thema]['gruppen'][$gruppe]['titel'])->compact()->columnSpanFull()->columns(['lg' => 2, '2xl' => 3])->schema($felder);
        }

        return [
            ...$bloecke,
            Grid::make(2)->schema([
                Partnerformular::ab()->erlaeuterung('Erster Tag, an dem die geänderten Werte gelten. Unverändertes bleibt, wie es ist.'),
                TextInput::make('grundlage')->label('Grundlage')->maxLength(300)->placeholder('z. B. Satzung Fassung 3, § 5 Abs. 2')
                    ->erlaeuterung($nachweise === [] ? 'Freiwillig, z. B. der Vorstandsbeschluss, auf den die Änderung zurückgeht.'
                        : 'Pflicht, wenn sich einer dieser Werte ändert: '.implode(', ', $nachweise).'.'),
                Gueltigkeitsfelder::anlass(platzhalter: 'z. B. Beschluss vom …')->columnSpanFull(),
            ]),
        ];
    }

    /**
     * Nur Geändertes speichern, alles oder nichts.
     *
     * @param  array<string, array<string, mixed>>  $zeilen
     * @param  array<string, mixed>  $data
     */
    private function werteSpeichern(array $zeilen, array $data): void
    {
        $gespeichert = $beantragt = 0;
        $ok = $this->regelnBeachten(function () use ($zeilen, $data, &$gespeichert, &$beantragt): void {
            DB::transaction(function () use ($zeilen, $data, &$gespeichert, &$beantragt): void {
                foreach ($zeilen as $z) {
                    $feld = self::feldname($z['schluessel']);
                    if (! self::gemeinsamAenderbar($z) || ! array_key_exists($feld, $data)) {
                        continue;
                    }
                    $eingabe = $data[$feld];
                    $typ = Werttyp::from($z['werttyp']);
                    // Leer gelassen oder nie festgelegt: nichts zu speichern
                    if ($eingabe === null || $eingabe === '' || ($z['wert_roh'] === null && in_array($eingabe, [false, []], true))) {
                        continue;
                    }
                    $neu = Einrichtung::eingabewert($typ, $eingabe, $z['leitplanken']);
                    if (json_encode($neu) === json_encode($z['wert_roh'])) {
                        continue;
                    }
                    $ergebnis = app(Parameteraenderungen::class)->aendern(
                        (int) auth()->id(), $z['schluessel'], (string) $data['ab'], $neu, $data['grundlage'] ?? null, $data['kommentar'] ?? null,
                    );
                    $ergebnis === Parameteraenderungen::BEANTRAGT ? $beantragt++ : $gespeichert++;
                }
            });
        });
        if (! $ok) {
            return;
        }
        $this->werteGeaendert();

        $meldung = Notification::make()->success()->title('Gespeichert');
        match (true) {
            $gespeichert + $beantragt === 0 => Notification::make()->info()->title('Nichts geändert')->send(),
            $beantragt > 0 => Notification::make()->info()->title('Beantragt')
                ->body(($gespeichert > 0 ? "{$gespeichert} ".($gespeichert === 1 ? 'Wert' : 'Werte').' gespeichert. ' : '')
                    ."{$beantragt} ".($beantragt === 1 ? 'finanzieller Wert gilt' : 'finanzielle Werte gelten').', sobald eine zweite Person mit dem Recht „Vereinsparameter ändern“ umsetzt.')->send(),
            default => $meldung->body($gespeichert === 1 ? '1 Wert geändert' : "{$gespeichert} Werte geändert")->send(),
        };
    }

    /**
     * Formular passend zum Werttyp. Die Leitplanken prüft der Dienst; hier gibt es nur die
     * Eingabehilfe (Auswahlliste, Zahl, Datum).
     *
     * @param  array<string, mixed>  $z
     * @return list<Field>
     */
    private static function einzelformular(array $z): array
    {
        $grundlagePflicht = $z['grundlage_erforderlich'] !== 'keine';

        return [
            Einrichtung::wertfeld($z),
            Partnerformular::ab()->erlaeuterung('Erster Tag, an dem der neue Wert gilt. Meist in der Zukunft, z. B. der Beginn des nächsten Geschäftsjahres.'),
            TextInput::make('grundlage')->label('Grundlage')->required($grundlagePflicht)->maxLength(300)
                ->placeholder('z. B. Satzung Fassung 3, § 5 Abs. 2')
                ->erlaeuterung($grundlagePflicht
                    ? "Pflicht: Verweis auf {$z['grundlage_erforderlich']} mit Fundstelle."
                    : 'Freiwillig, z. B. der Vorstandsbeschluss, auf den die Änderung zurückgeht.'),
            Gueltigkeitsfelder::anlass(platzhalter: 'z. B. Beschluss vom …'),
            Gueltigkeitsfelder::folge(fn (string $ab): array => array_values(array_map(fn (\stdClass $s): array => [
                'ab' => (string) $s->ab,
                'text' => Werttyp::from($z['werttyp'])->anzeigen(json_decode((string) $s->wert, true, flags: JSON_THROW_ON_ERROR)),
            ], DB::select(
                'select wert::text as wert, lower(gueltig)::text as ab from parameter_wert where schluessel = ? and lower(gueltig) > ?::date order by lower(gueltig)',
                [$z['schluessel'], $ab],
            )))),
        ];
    }

    /**
     * @param  array<string, mixed>  $z
     * @param  array<string, mixed>  $data
     */
    private function wertSpeichern(array $z, array $data): void
    {
        $ergebnis = null;
        $ok = $this->regelnBeachten(function () use ($z, $data, &$ergebnis): void {
            $typ = Werttyp::from($z['werttyp']);
            $ergebnis = app(Parameteraenderungen::class)->aendern(
                (int) auth()->id(),
                $z['schluessel'],
                (string) $data['ab'],
                $typ === Werttyp::VerweisDokument
                    ? Einrichtung::bildAblegen($z, $data)
                    : Einrichtung::eingabewert($typ, $data['wert'] ?? null, $z['leitplanken']),
                $data['grundlage'] ?? null,
                $data['kommentar'] ?? null,
                Gueltigkeitsfelder::folgeAus($data['folge'] ?? null),
            );
        });
        if (! $ok) {
            return;
        }
        $this->werteGeaendert();

        $ergebnis === Parameteraenderungen::BEANTRAGT
            ? Notification::make()->info()->title('Beantragt')
                ->body('Finanzieller Parameter: Der neue Wert gilt, sobald eine zweite Person mit dem Recht „Vereinsparameter ändern“ ihn umsetzt.')->send()
            : Notification::make()->success()->title('Gespeichert')->send();
    }

    private function werteschritt(callable $schritt, string $erfolg): void
    {
        if ($this->regelnBeachten($schritt)) {
            $this->werteGeaendert();
            Notification::make()->success()->title($erfolg)->send();
        }
    }

    /** Nach einer Änderung: Seiten mit einer Tabelle aus Zeilen lesen hier neu */
    protected function werteGeaendert(): void {}

    /**
     * Alle Stände und Anträge eines Parameters, neueste zuerst.
     *
     * @return array{werte: list<\stdClass>, antraege: list<\stdClass>, typ: Werttyp}
     */
    private static function wertverlauf(string $schluessel): array
    {
        $typ = Werttyp::from((string) DB::table('parameter_definition')->where('schluessel', $schluessel)->value('werttyp'));
        $mitAnzeige = function (\stdClass $z) use ($typ): \stdClass {
            $z->anzeige = $typ->anzeigen(json_decode($z->wert, true, flags: JSON_THROW_ON_ERROR));

            return $z;
        };

        return [
            'werte' => array_values(array_map($mitAnzeige, DB::select(
                'select wert::text as wert, lower(gueltig)::text as ab, upper(gueltig)::text as bis, herkunft, grundlage, kommentar
                   from parameter_wert where schluessel = ? order by lower(gueltig) desc',
                [$schluessel],
            ))),
            'antraege' => array_values(array_map($mitAnzeige, DB::select(
                'select a.wert::text as wert, a.ab::text as ab, a.status, a.ohne_zweitfreigabe, a.ablehnungsgrund,
                        a.beantragt_am, b.name as von, e.name as entschieden
                   from parameter_aenderung a
                   join users b on b.id = a.beantragt_von
                   left join users e on e.id = a.entschieden_von
                  where a.schluessel = ? order by a.beantragt_am desc',
                [$schluessel],
            ))),
            'typ' => $typ,
        ];
    }
}
