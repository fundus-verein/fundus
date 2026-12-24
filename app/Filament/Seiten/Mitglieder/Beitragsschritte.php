<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Beitraege\Ausbuchungen;
use App\Beitraege\Beitragskorrekturen;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\Zahlungseingaenge;
use App\Filament\Begruendungsfeld;
use App\Filament\Betragsfeld;
use App\Filament\Dialogbreite;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragsformular;
use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Kassenbuch\Betrag;
use App\Mitglieder\Mitgliederauskunft;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Beitrag direkt in der Partneransicht (5.12.2026):
 *
 *   - Beitrag vereinbaren und „Ändern ab …“ mit demselben Dialog wie die Liste Vereinbarungen & Mandate (Beitragsformular).
 *   - „Beitragsfrei stellen …“ für Härtefälle und Ehrenmitglieder (Fachkonzept 7.2), vorbelegt ab Beginn des Beitragsjahres.
 *   - Ändert das einen schon erhobenen Beitrag (7.6), fragt gleich danach „Beitrag klären“: Erstattung, Nachforderung oder
 *     Verzicht wie in der Liste „Beitrag rückwirkend geändert“, oder später.
 *   - „Ausbuchen …“ je offener Forderung im Mitgliedskonto (7.10), auch vor der letzten Mahnstufe: Die Kasse entscheidet
 *     (5.12.2026), mit Grund und optional Beschluss; ob eine zweite Person freigibt, sagt freigabe.ausbuchung.
 *
 * Die Regeln stehen in den Diensten (Beitragsvereinbarungen, Beitragskorrekturen, Ausbuchungen). Erwartet in der Seite:
 * $partner, tag(), regelnBeachten() und speichern(). Ohne Recht sind die Knöpfe ausgegraut (UI-Leitbild).
 */
trait Beitragsschritte
{
    /** Neue Vereinbarung. Argumente: mitgliedschaft, beitragsart */
    public function beitragVereinbarenAction(): Action
    {
        return Action::make('beitragVereinbaren')->label('Vereinbaren')->icon('heroicon-o-plus')->link()->size('sm')
            ->recht(Recht::MitgliedAendern)
            ->modalHeading('Beitrag vereinbaren')
            ->schema(fn (): array => Beitragsformular::felder((int) $this->partner, null))
            ->vorbelegen(fn (array $arguments): array => Beitragsformular::vorbelegungNeu((int) $arguments['mitgliedschaft'], (int) $arguments['beitragsart'],
                (int) $this->partner, max($this->tag(), app(Mitgliederauskunft::class)->eintritt((int) $arguments['mitgliedschaft']) ?? $this->tag())))
            ->action(function (array $data, array $arguments): void {
                $this->speichern(fn () => app(Beitragsvereinbarungen::class)->vereinbaren((int) $arguments['mitgliedschaft'], (int) $arguments['beitragsart'],
                    (string) $data['ab'], Beitragsformular::zustand($data), $data['kommentar'] ?? null));
            });
    }

    /** Ändern ab einem Tag, auch rückwirkend. Argumente: vereinbarung */
    public function beitragAendernAction(): Action
    {
        return Action::make('beitragAendern')->label('Ändern ab …')->icon('heroicon-o-pencil')->link()->size('sm')
            ->recht(Recht::MitgliedAendern)
            ->modalHeading('Beitrag ändern ab …')
            ->modalDescription('Die Änderung gilt ab dem Datum, meist ab dem nächsten Beitragszeitraum. Der bisherige Stand bleibt im Verlauf. Ist der Beitrag für den Zeitraum schon erhoben, fragt Fundus danach, wie der Unterschied geklärt wird.')
            ->schema(fn (array $arguments): array => Beitragsformular::felder((int) $this->partner, (int) $arguments['vereinbarung']))
            ->vorbelegen(fn (array $arguments): array => Beitragsformular::vorbelegungAendern((int) $arguments['vereinbarung'], $this->tag()))
            ->action(function (array $data, array $arguments): void {
                $id = (int) $arguments['vereinbarung'];
                if ($this->speichern(fn () => app(Beitragsvereinbarungen::class)->aendern($id, (string) $data['ab'], Beitragsformular::zustand($data),
                    Gueltigkeitsfelder::folgeAus($data['folge'] ?? null), $data['kommentar'] ?? null))) {
                    Beitragsformular::nachAenderung($id, $data);
                    $this->beitragsfallAnschliessen($id);
                }
            });
    }

    /** Beitragsfreiheit ab einem Tag, z. B. Härtefall nach einer Rücklastschrift (7.2). Argumente: vereinbarung */
    public function beitragsfreiAction(): Action
    {
        return Action::make('beitragsfrei')->label('Beitragsfrei stellen …')->icon('heroicon-o-hand-raised')->link()->size('sm')
            ->recht(Recht::MitgliedAendern)
            ->modalHeading('Beitragsfrei stellen')
            ->modalDescription('Für Härtefälle und Ehrenmitglieder. Vorbelegt ist der Beginn des laufenden Beitragsjahres, damit auch dessen Beitrag entfällt. Ist er schon erhoben, fragt Fundus danach, ob er gutgeschrieben wird.')
            ->schema(fn (array $arguments): array => [
                Gueltigkeitsfelder::ab('Beitragsfrei ab'),
                Beitragsformular::befreiungsgrund()->required()->placeholder('z. B. Härtefall nach Rücklastschrift, Beschluss vom …'),
                Gueltigkeitsfelder::anlass(platzhalter: 'z. B. Telefonat vom 05.12.'),
                Beitragsformular::folge((int) $arguments['vereinbarung']),
            ])
            // Bei Eintritt im laufenden Jahr ab dem Eintritt, sonst gälte die Befreiung vor der Mitgliedschaft (I4)
            ->vorbelegen(fn (array $arguments): array => ['ab' => max($this->beginnBeitragsjahr(), (string) app(Mitgliederauskunft::class)->eintritt(
                (int) DB::table('beitragsvereinbarung')->where('id', (int) $arguments['vereinbarung'])->value('mitgliedschaft_id')))])
            ->modalSubmitActionLabel('Beitragsfrei stellen')
            ->action(function (array $data, array $arguments): void {
                $id = (int) $arguments['vereinbarung'];
                if ($this->speichern(fn () => app(Beitragsvereinbarungen::class)->befreien($id, (string) $data['ab'], (string) $data['befreiungsgrund'],
                    Gueltigkeitsfelder::folgeAus($data['folge'] ?? null), $data['kommentar'] ?? null))) {
                    $this->beitragsfallAnschliessen($id);
                }
            });
    }

    /**
     * Klärungsfall nach einer rückwirkenden Änderung (7.6) gleich entscheiden, wie in der Liste „Beitrag rückwirkend geändert“.
     * „Später“ lässt den Fall dort stehen. Argumente: mitgliedschaft, beitragsart, jahr
     */
    public function beitragsfallAction(): Action
    {
        $fall = fn (array $arguments): ?array => app(Beitragskorrekturen::class)->fall((int) $arguments['mitgliedschaft'], (int) $arguments['beitragsart'], (int) $arguments['jahr']);

        return Action::make('beitragsfall')->label(fn (array $arguments): string => 'Beitrag '.$arguments['jahr'].' klären …')
            ->icon('heroicon-o-scale')->link()->size('sm')->color('warning')
            ->recht(Recht::KassenbuchBuchen)
            ->modalHeading(fn (array $arguments): string => 'Beitrag '.$arguments['jahr'].' schon erhoben')
            ->modalDescription(fn (array $arguments): string => ($f = $fall($arguments)) === null ? 'Der Fall ist inzwischen geklärt.'
                : 'Erhoben '.Anzeige::euro($f['ist']).', nach der Änderung geschuldet '.Anzeige::euro($f['soll']).'. '
                    .(Betrag::cent($f['differenz']) < 0
                        ? 'Eine Erstattung schreibt den Unterschied auf die offenen Forderungen des Jahres gut; was schon bezahlt ist, steht danach als Guthaben bereit.'
                        : 'Eine Nachforderung legt eine neue Forderung über den Unterschied an, fällig sofort.'))
            ->schema(fn (array $arguments): array => [
                Radio::make('entscheidung')->label('Entscheidung')->required()
                    ->options(fn (): array => ($f = $fall($arguments)) === null ? ['spaeter' => 'Schließen'] : [
                        ...(Betrag::cent($f['differenz']) < 0
                            ? ['erstattung' => 'Erstatten ('.Anzeige::euro(ltrim($f['differenz'], '-')).')']
                            : ['nachforderung' => 'Nachfordern ('.Anzeige::euro($f['differenz']).')']),
                        'verzicht' => 'Verzicht, es bleibt beim erhobenen Betrag',
                        'spaeter' => 'Später klären (bleibt unter „Beitrag rückwirkend geändert“)',
                    ]),
                Begruendungsfeld::korrektur(null, 'grund')->required(fn (Get $get): bool => $get('entscheidung') !== 'spaeter')
                    ->visible(fn (Get $get): bool => $get('entscheidung') !== 'spaeter'),
            ])
            ->vorbelegen(fn (array $arguments): array => [
                'entscheidung' => ($f = $fall($arguments)) === null ? 'spaeter' : (Betrag::cent($f['differenz']) < 0 ? 'erstattung' : 'nachforderung'),
                'grund' => $this->letzterBefreiungsgrund((int) $arguments['mitgliedschaft'], (int) $arguments['beitragsart']),
            ])
            ->modalSubmitActionLabel('Entscheiden')
            ->action(function (array $data, array $arguments) use ($fall): void {
                $f = $fall($arguments);
                if ($f === null || $data['entscheidung'] === 'spaeter') {
                    return;
                }
                if ($this->regelnBeachten(fn () => app(Beitragskorrekturen::class)->entscheiden((int) auth()->id(), (int) $arguments['mitgliedschaft'],
                    (int) $arguments['beitragsart'], (int) $arguments['jahr'], (string) $data['entscheidung'], (string) $data['grund'], $f['differenz']))) {
                    Notification::make()->success()->title(Beitragskorrekturen::ENTSCHEIDUNGEN[(string) $data['entscheidung']].' vermerkt')->send();
                }
            });
    }

    /** Offene Forderung ausbuchen (7.10), auch vor der letzten Mahnstufe (5.12.2026). Argumente: forderung */
    /**
     * Zahlung vom Mitglied aus zuordnen (Verknüpfungen V5, 6.12.2026): an einer offenen Forderung im Mitgliedskonto die
     * passenden offenen Eingänge zur Wahl, sonst derselbe Weg wie Beiträge & Lastschrift › Zahlungseingänge › Zuordnen.
     */
    public function forderungZahlungZuordnenAction(): Action
    {
        return Action::make('forderungZahlungZuordnen')->label('Zahlung zuordnen …')->icon('heroicon-o-link')->link()->size('sm')
            ->recht(Recht::KassenbuchBuchen)
            ->modalHeading('Zahlung zuordnen')
            ->modalDescription(function (array $arguments): string {
                $f = DB::selectOne('select f.bezug, s.offen::text as offen from forderung f join forderung_stand s on s.forderung_id = f.id where f.id = ?', [(int) $arguments['forderung']]);

                return ($f === null ? '' : ($f->bezug ?? 'Forderung').', offen '.Anzeige::euro((string) $f->offen).'. ')
                    .'Zur Wahl stehen gebuchte Eingänge der letzten 18 Monate mit offenem Rest, die passendsten zuerst (Mitgliedsnummer, IBAN, Name, Betrag).';
            })
            ->modalWidth(Dialogbreite::NORMAL)
            ->schema(fn (array $arguments): array => [
                Select::make('umsatz')->label('Eingang')->required()->searchable()->live()
                    ->options(fn (): array => collect(app(Zahlungseingaenge::class)->eingaengeFuer((int) $arguments['forderung']))
                        ->mapWithKeys(fn (array $e): array => [$e['kontoumsatz_id'] => $e['text'].($e['gruende'] === [] ? '' : ' ('.implode(', ', $e['gruende']).')')])->all())
                    ->afterStateUpdated(function ($state, $set) use ($arguments): void {
                        $rest = collect(app(Zahlungseingaenge::class)->eingaengeFuer((int) $arguments['forderung']))->firstWhere('kontoumsatz_id', (int) $state)['rest'] ?? null;
                        $offen = app(Zahlungseingaenge::class)->offenerBetrag((int) $arguments['forderung']);
                        $set('betrag', $rest === null ? null : Betrag::euro(min(Betrag::cent($rest), Betrag::cent($offen))));
                    }),
                Betragsfeld::make('betrag', 'Betrag')->required(),
                Begruendungsfeld::kommentar(),
            ])
            ->modalSubmitActionLabel('Zuordnen')
            ->action(function (array $data, array $arguments): void {
                $kommentar = filled($data['kommentar'] ?? null) ? (string) $data['kommentar'] : null;
                $this->speichern(fn () => app(Zahlungseingaenge::class)->zuordnen((int) auth()->id(), (int) $data['umsatz'], (int) $arguments['forderung'],
                    (string) $data['betrag'], $kommentar), 'Zahlung zugeordnet');
            });
    }

    public function forderungAusbuchenAction(): Action
    {
        return Action::make('forderungAusbuchen')->label('Ausbuchen …')->icon('heroicon-o-archive-box-x-mark')->link()->size('sm')->color('danger')
            ->recht(Recht::KassenbuchBuchen)
            ->modalHeading('Forderung ausbuchen')
            ->modalDescription(function (array $arguments): string {
                $f = DB::selectOne('select f.bezug, s.offen::text as offen from forderung f join forderung_stand s on s.forderung_id = f.id where f.id = ?', [(int) $arguments['forderung']]);
                $freigabe = app(Freigaben::class)->verlangt(Freigabeaktion::Ausbuchung, now()->toDateString());

                return ($f === null ? '' : ($f->bezug ?? 'Forderung').', offen '.Anzeige::euro((string) $f->offen).'. ')
                    .'Der offene Betrag wird nicht mehr eingefordert, gemahnt oder eingezogen. Die Forderung bleibt im Konto sichtbar; geht doch noch Geld ein, wird es ihr zugeordnet. '
                    .($freigabe ? 'Ohne Beschluss gibt eine zweite Person die Ausbuchung frei (Beiträge & Lastschrift › Mahnungen).' : 'Die Ausbuchung gilt sofort.')
                    .' Für einen Härtefall ist meist „Beitragsfrei stellen …“ am Beitrag passender: Dann entfällt auch der Beitrag der Folgejahre.';
            })
            ->schema([
                Begruendungsfeld::grund('Steht im Mitgliedskonto bei der Forderung und im Änderungsprotokoll.'),
                Select::make('beschluss')->label('Beschluss des Vorstands (optional)')->searchable()
                    ->options(fn (): array => app(Ausbuchungen::class)->beschluesse()),
            ])
            ->modalSubmitActionLabel('Ausbuchen')
            ->action(function (array $data, array $arguments): void {
                $beschluss = filled($data['beschluss'] ?? null) ? (int) $data['beschluss'] : null;
                $this->speichern(fn () => app(Ausbuchungen::class)->beantragen((int) auth()->id(), (int) $arguments['forderung'], (string) $data['grund'], $beschluss),
                    'Ausbuchung vermerkt');
            });
    }

    /**
     * Erster ungeklärter Fall dieser Vereinbarung, den die angemeldete Person entscheiden darf, für den Knopf „Beitrag … klären“
     * an der Beitragszeile.
     *
     * @return array{mitgliedschaft: int, beitragsart: int, jahr: int}|null
     */
    public function beitragsfallZu(int $vereinbarungId): ?array
    {
        if (! Gate::allows(Recht::KassenbuchBuchen->value)) {
            return null;
        }
        $v = DB::table('beitragsvereinbarung')->where('id', $vereinbarungId)->first(['mitgliedschaft_id', 'beitragsart_id']);
        if ($v === null) {
            return null;
        }
        $korrekturen = app(Beitragskorrekturen::class);
        foreach (DB::table('beitragslauf')->where('beitragsart_id', $v->beitragsart_id)->whereNull('storniert_am')->orderByDesc('beitragsjahr')->pluck('beitragsjahr') as $jahr) {
            if ($korrekturen->fall((int) $v->mitgliedschaft_id, (int) $v->beitragsart_id, (int) $jahr) !== null) {
                return ['mitgliedschaft' => (int) $v->mitgliedschaft_id, 'beitragsart' => (int) $v->beitragsart_id, 'jahr' => (int) $jahr];
            }
        }

        return null;
    }

    /** Nach dem Speichern gleich den Klärungsfall zeigen, falls die Änderung einen erhobenen Beitrag betrifft (7.6) */
    private function beitragsfallAnschliessen(int $vereinbarungId): void
    {
        if (($fall = $this->beitragsfallZu($vereinbarungId)) !== null) {
            $this->replaceMountedAction('beitragsfall', $fall);
        }
    }

    /** Beginn des Beitragsjahres, in dem heute liegt (Geschäftsjahr, verein.geschaeftsjahr_beginn) */
    private function beginnBeitragsjahr(): string
    {
        $heute = now()->toDateString();
        $lauf = app(Beitragslauf::class);
        [$von] = $lauf->zeitraum((int) now()->format('Y'));

        return $von->toDateString() <= $heute ? $von->toDateString() : $lauf->zeitraum((int) now()->format('Y') - 1)[0]->toDateString();
    }

    /** Vorbelegung des Grunds im Klärungsdialog: der Befreiungsgrund, wenn es um eine Befreiung geht */
    private function letzterBefreiungsgrund(int $mitgliedschaftId, int $beitragsartId): ?string
    {
        $id = DB::table('beitragsvereinbarung')->where(['mitgliedschaft_id' => $mitgliedschaftId, 'beitragsart_id' => $beitragsartId])->value('id');
        $verlauf = $id === null ? [] : app(Beitragsvereinbarungen::class)->verlauf((int) $id);

        return $verlauf === [] ? null : $verlauf[array_key_last($verlauf)]->befreiungsgrund;
    }
}
