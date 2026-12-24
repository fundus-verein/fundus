<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Filament\Auswahlfeld;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Models\User;
use App\Partner\Darstellung;
use App\Partner\Partnerverwaltung;
use App\Zugang\Benutzerkonten;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use App\Zugang\Rollenvergabe;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

/**
 * Reiter „Benutzer“ im Bereich Verwaltung: Konten, ihre Rollen heute, Zwei-Faktor-Stand, Sperre.
 * Von hier aus wird eine Rolle beantragt; freigegeben wird sie im Reiter „Rollen“.
 */
final class Benutzer extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Benutzer';

    protected static ?string $title = 'Benutzer';

    protected static ?int $navigationSort = 1;

    /** Reiter im Menü „Zugang“ (App\Filament\Reitergruppe, 26.11.2026). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Zugang;

    protected static ?string $slug = 'benutzer';

    protected static array $rechte = [Recht::BenutzerVerwalten];

    public function table(Table $table): Table
    {
        $heute = now()->toDateString();
        $berechtigungen = app(Berechtigungen::class);

        return $this->mitSpaltenfiltern($table
            ->query(self::abfrage($heute))
            ->defaultSort('name')
            ->columns([
                // E-Mail unter dem Namen: sonst rollte die Liste bei 1280 px seitwärts (Breitenprüfung 2.12.2026)
                ...Spalte::zweizeilig(
                    Spalte::kurz('name', 'Name')->searchable()->sortable(),
                    Spalte::kurz('email', 'E-Mail')->searchable(),
                ),
                Spalte::status('rollen_heute', 'Rollen heute')
                    ->state(fn (User $u): array => array_map(
                        fn (string $r): string => $this->rollenname($r),
                        $berechtigungen->rollenAm($u->id, $heute),
                    )),
                Spalte::janein('zweiter_faktor', 'Zweiter Faktor')
                    ->state(fn (User $u): bool => filled($u->getAppAuthenticationSecret())),
                // Nachweis der Verpflichtung auf Vertraulichkeit (17.7): wann zuletzt bestätigt, welche Fassung
                Spalte::text('vertraulichkeit', 'Vertraulichkeit')->placeholder('nicht bestätigt')
                    ->state(fn (User $u): ?string => ($am = $u->getAttribute('vertraulich_am')) === null ? null : Darstellung::datum(substr((string) $am, 0, 10)))
                    ->tooltip(fn (User $u): ?string => ($ab = $u->getAttribute('vertraulich_fassung')) === null ? null : 'Fassung vom '.Darstellung::datum((string) $ab))
                    ->toggleable(),
                // Die Person hinter dem Konto in der Seitenleiste (Linkregel V11); den Link baut Spalte::partner nur mit Recht
                Spalte::partner('person', 'Person')
                    ->description(fn (User $u): ?string => $u->getAttribute('zweitkonto') === true ? 'Zweitkonto, nur Administration' : null),
                Spalte::zeitpunkt('gesperrt_ab', 'Gesperrt seit'),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Benutzer anlegen')->recht(Recht::BenutzerVerwalten)
                    ->schema([
                        TextInput::make('name')->label('Name')->required()->maxLength(200),
                        TextInput::make('email')->label('E-Mail')->email()->required()->maxLength(320)
                            ->unique(table: 'users', column: 'email'),
                        Auswahlfeld::partner('partner_id', 'Person')->columnSpanFull()
                            ->erlaeuterung('Jedes Konto gehört zu einer Person. Leer: Fundus legt eine neue Person mit diesem Namen und dieser E-Mail an.'),
                        Toggle::make('zweitkonto')->label('Zweitkonto nur für die Administration')->columnSpanFull()
                            ->erlaeuterung('Für eine Person, die schon ein Konto für ihre Fachrollen hat (z. B. Kasse) und Fundus zusätzlich '
                                .'administriert. Administration und Fachrollen liegen immer auf getrennten Konten. Braucht eine eigene E-Mail-Adresse.'),
                    ])
                    ->modalDescription('Die Person bekommt einen Link, um ihr Kennwort selbst zu setzen. Ohne Rolle kommt sie noch nirgends hinein.')
                    ->action(function (array $data): void {
                        $this->regelnBeachten(function () use ($data): void {
                            // Neue Person und Konto zusammen oder gar nicht
                            [, $status] = DB::transaction(function () use ($data): array {
                                $partnerId = filled($data['partner_id'] ?? null) ? (int) $data['partner_id']
                                    : app(Partnerverwaltung::class)->personAnlegen(now()->toDateString(), Benutzerkonten::namensteile((string) $data['name']),
                                        email: (string) $data['email'], kommentar: 'Benutzerkonto anlegen');

                                return app(Benutzerkonten::class)->anlegen($this->ich(), $data['name'], $data['email'], $partnerId, (bool) ($data['zweitkonto'] ?? false));
                            });
                            Notification::make()->success()->title('Konto angelegt')
                                ->body($status === Password::RESET_LINK_SENT ? 'Der Link zum Kennwort ist verschickt.' : 'Der Link konnte nicht verschickt werden: '.__($status))
                                ->send();
                        });
                    }),
            ])
            ->recordActions([
                Action::make('rolleBeantragen')->label('Rolle beantragen')->icon('heroicon-o-key')->recht(Recht::BenutzerVerwalten)
                    ->schema(fn (): array => $this->rollenFormular())
                    ->action(function (User $record, array $data): void {
                        $this->regelnBeachten(function () use ($record, $data): void {
                            $id = app(Rollenvergabe::class)->beantragen(
                                $this->ich(), $record->id, (string) $data['rolle'], $data['ab'], $data['bis'] ?? null,
                                isset($data['pruefung_von'], $data['pruefung_bis']) ? [$data['pruefung_von'], $data['pruefung_bis']] : null,
                                $data['begruendung'] ?? null,
                            );
                            // Sagen, was wirklich passiert ist: In der Einrichtung oder ohne Freigabe gilt die Rolle sofort
                            DB::table('rolle_zuweisung')->where('id', $id)->value('status') === 'aktiv'
                                ? Notification::make()->success()->title('Rolle gilt ab sofort')
                                    ->body('Ohne zweite Person vergeben; sie steht zur Nachkontrolle im Reiter „Rollen“.')->send()
                                : Notification::make()->warning()->title('Rolle wartet auf Freigabe')
                                    ->body('Eine zweite Person gibt sie im Reiter „Rollen“ frei. Bis dahin gilt sie nicht.')->send();
                        });
                    }),
                // Wer selbst abstimmt, braucht ein Konto, das seiner Person zugeordnet ist (12.3)
                Action::make('personZuordnen')->label('Person zuordnen')->icon('heroicon-o-user')->recht(Recht::BenutzerVerwalten)
                    ->modalDescription('Die Person (Partner) hinter dem Konto. Damit stimmt sie in Abstimmungen ihrer Gremien selbst ab. Leer lassen beendet die Zuordnung ab dem Tag.')
                    ->schema([
                        Auswahlfeld::partner('partner_id', 'Person'),
                        Gueltigkeitsfelder::ab('Ab'),
                        Toggle::make('zweitkonto')->label('Zweitkonto nur für die Administration')
                            ->erlaeuterung('Die Person hat schon ein Konto für ihre Fachrollen; dieses hier dient nur der Administration.'),
                    ])
                    ->vorbelegen(fn (User $record): array => ['ab' => now()->toDateString(),
                        'partner_id' => app(Benutzerkonten::class)->partnerVon($record->id, now()->toDateString()),
                        'zweitkonto' => app(Benutzerkonten::class)->istZweitkonto($record->id, now()->toDateString())])
                    ->action(fn (User $record, array $data) => $this->regelnBeachten(
                        fn () => app(Benutzerkonten::class)->partnerZuordnen($this->ich(), $record->id,
                            filled($data['partner_id'] ?? null) ? (int) $data['partner_id'] : null, $data['ab'], (bool) ($data['zweitkonto'] ?? false)),
                    )),
                Action::make('sperren')->label('Sperren')->icon('heroicon-o-lock-closed')->color('danger')
                    ->visible(fn (User $record): bool => $record->gesperrt_ab === null && $record->id !== $this->ich())
                    ->schema([Begruendungsfeld::grund()])
                    ->action(fn (User $record, array $data) => $this->regelnBeachten(
                        fn () => app(Benutzerkonten::class)->sperren($this->ich(), $record->id, $data['grund']),
                    )),
                Action::make('entsperren')->label('Entsperren')->icon('heroicon-o-lock-open')
                    ->visible(fn (User $record): bool => $record->gesperrt_ab !== null && $record->id !== $this->ich())
                    ->schema([Begruendungsfeld::grund()])
                    ->action(fn (User $record, array $data) => $this->regelnBeachten(
                        fn () => app(Benutzerkonten::class)->entsperren($this->ich(), $record->id, $data['grund']),
                    )),
            ])
            // Etwa beim Vorstandswechsel mehrere Konten auf einmal (8.12.2026)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleSperren', 'Sperren …', ['Konto', 'Konten'], 'gesperrt', fn (User $u, array $data) => match (true) {
                    $u->id === $this->ich() => Sammelaktion::ueberspringen('das eigene Konto'),
                    $u->gesperrt_ab !== null => Sammelaktion::ueberspringen('schon gesperrt'),
                    default => app(Benutzerkonten::class)->sperren($this->ich(), $u->id, $data['grund']),
                }, fn (User $u): string => (string) $u->name)->icon('heroicon-o-lock-closed')->color('danger')
                    ->schema([Begruendungsfeld::grund()]),
            ]));
    }

    /**
     * Konten mit Person, Zweitkonto und letzter Verpflichtung auf Vertraulichkeit, alles in einer Abfrage
     *
     * @return Builder<User>
     */
    private static function abfrage(string $heute): Builder
    {
        $person = 'from benutzer_partner b where b.user_id = users.id and b.gueltig @> ?::date';
        $verpflichtung = 'from vertraulichkeitsverpflichtung v where v.user_id = users.id order by v.fassung_ab desc limit 1';

        return User::query()->select('users.*')
            ->selectRaw("(select b.partner_id {$person}) as partner_id", [$heute])
            ->selectRaw('(select n.anzeigename from benutzer_partner b cross join lateral partner_name_am(b.partner_id, ?::date) n
                           where b.user_id = users.id and b.gueltig @> ?::date) as person', [$heute, $heute])
            ->selectRaw("(select b.zweitkonto {$person}) as zweitkonto", [$heute])
            ->selectRaw("(select v.bestaetigt_am {$verpflichtung}) as vertraulich_am")
            ->selectRaw("(select v.fassung_ab::text {$verpflichtung}) as vertraulich_fassung");
    }

    /** @return list<Component|Field> */
    private function rollenFormular(): array
    {
        /** @var array<string, string> $rollen */
        $rollen = collect(DB::select('select schluessel, bezeichnung from rolle order by reihenfolge'))
            ->mapWithKeys(fn (\stdClass $r): array => [$r->schluessel => $r->bezeichnung])->all();
        /** @var list<string> $mitBezug */
        $mitBezug = array_column(DB::select('select schluessel from rolle where mit_bezugszeitraum'), 'schluessel');

        $braucht = fn (Get $get): bool => in_array($get('rolle'), $mitBezug, true);

        return [
            Select::make('rolle')->label('Rolle')->options($rollen)->required()->live(),
            Gueltigkeitsfelder::ab('Ab')->default(now()->toDateString()),
            Gueltigkeitsfelder::letzterTag('Bis einschließlich (optional)', 'bis')->required(false)->afterOrEqual('ab')
                ->erlaeuterung('Letzter Tag mit der Rolle. Leer lassen, wenn die Amtszeit offen ist.'),
            DatePicker::make('pruefung_von')->label('Prüfungszeitraum von')->visible($braucht)->required($braucht),
            Gueltigkeitsfelder::letzterTag('Prüfungszeitraum bis einschließlich', 'pruefung_bis')->visible($braucht)
                ->required($braucht)->afterOrEqual('pruefung_von')->erlaeuterung('Letzter Tag des geprüften Zeitraums.'),
            Begruendungsfeld::kommentar('z. B. Wahl in der Mitgliederversammlung vom …', 'begruendung', 'Begründung (optional)'),
        ];
    }

    private function rollenname(string $rolle): string
    {
        static $namen = null;
        $namen ??= collect(DB::select('select schluessel, bezeichnung from rolle'))->pluck('bezeichnung', 'schluessel')->all();

        return (string) ($namen[$rolle] ?? $rolle);
    }

    private function ich(): int
    {
        return (int) Auth::id();
    }
}
