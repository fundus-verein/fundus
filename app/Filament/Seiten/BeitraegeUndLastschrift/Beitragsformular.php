<?php

declare(strict_types=1);

namespace App\Filament\Seiten\BeitraegeUndLastschrift;

use App\Beitraege\Beitragsvereinbarungen;
use App\Filament\Anlassfelder;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Seiten\Kassenbuch\Kassenbuchformular;
use App\Filament\Seiten\Mitglieder\Partnerformular;
use App\Formulare\Formulareingaenge;
use App\Kommunikation\Anlassnachrichten;
use App\Lastschrift\Mandate;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Gate;

/**
 * Dialog „Beitrag vereinbaren / ändern ab …“ (Fachkonzept 7.1 bis 7.3), gemeinsam für die Liste Beiträge & Lastschrift ›
 * Vereinbarungen & Mandate und die Partneransicht (5.12.2026: Beitrag direkt am Partner ändern). Vorher stand der
 * Dialog nur in der Liste, und die Partneransicht sprang per Link dorthin.
 *
 * Die Regeln stehen in App\Beitraege\Beitragsvereinbarungen; hier nur Felder, Vorbelegung und das Umsetzen der Eingaben.
 */
final class Beitragsformular
{
    /**
     * Felder des Dialogs. Ohne $vereinbarungId: neue Vereinbarung (ohne Folgefrage und Mitteilung).
     *
     * @return list<Component|Field>
     */
    public static function felder(int $partnerId, ?int $vereinbarungId): array
    {
        $frei = fn (Get $get): bool => app(Vereinsparameter::class)->wert('beitrag.modell', self::datum($get('ab'))) === 'frei';
        $befreit = fn (Get $get): bool => filled($get('befreiungsgrund'));

        return [
            Grid::make(3)->schema([
                Partnerformular::ab(),
                Kassenbuchformular::betragFeld('jahresbetrag', 'Betrag je Jahr')
                    ->visible($frei)->required(fn (Get $get): bool => $frei($get) && ! $befreit($get))->disabled($befreit)
                    ->erlaeuterung('Vom Mitglied gewählt, mindestens der Mindestbeitrag seiner Mitgliedsart (Beiträge & Lastschrift › Beitragssätze).'),
                Select::make('rhythmus')->label('Rhythmus')->required(fn (Get $get): bool => ! $befreit($get))->disabled($befreit)
                    ->options(fn (Get $get): array => array_intersect_key(Beitragsvereinbarungen::RHYTHMEN,
                        array_flip(app(Vereinsparameter::class)->wert('beitrag.rhythmen', self::datum($get('ab'))) ?? [])))
                    ->erlaeuterung('Welche Rhythmen erlaubt sind, ist ein Vereinsparameter (Verwaltung › Einrichtung).'),
                Select::make('zahlweise')->label('Zahlweise')->required(fn (Get $get): bool => ! $befreit($get))->disabled($befreit)
                    ->options(Beitragsvereinbarungen::ZAHLWEISEN)->live(),
                Select::make('sepa_mandat_id')->label('SEPA-Mandat')->columnSpan(3)
                    ->visible(fn (Get $get): bool => $get('zahlweise') === 'lastschrift' && ! $befreit($get))
                    ->placeholder('noch kein Mandat')
                    ->options(fn (Get $get): array => app(Mandate::class)->zurAuswahl(
                        $partnerId,
                        self::datum($get('ab')), 'beitrag', filled($get('sepa_mandat_id')) ? (int) $get('sepa_mandat_id') : null,
                        Gate::allows(Recht::BankdatenSehen->value)))
                    ->erlaeuterung('Mandate des Mitglieds für Mitgliedsbeiträge (Partneransicht › SEPA-Mandate). Zahlt jemand anderes, steht er an der Bankverbindung als Kontoinhaber. Ohne Mandat meldet der Beitragslauf einen Klärungsfall.'),
            ]),
            self::befreiungsgrund()->live(onBlur: true)
                ->placeholder('leer = zahlt Beitrag; sonst z. B. Ehrenmitglied laut MV-Beschluss vom …'),
            Gueltigkeitsfelder::anlass(platzhalter: 'z. B. Schreiben vom 12.10. mit neuem Betrag', neu: $vereinbarungId === null),
            ...($vereinbarungId === null ? [] : [self::folge($vereinbarungId)]),
            ...($vereinbarungId === null ? [] : self::mitteilung()),
        ];
    }

    /** Grund der Beitragsfreiheit; im Dialog „Beitragsfrei stellen …“ Pflicht */
    public static function befreiungsgrund(): TextInput
    {
        return TextInput::make('befreiungsgrund')->label('Beitragsfrei, Grund')->maxLength(300)
            ->erlaeuterung('Ehrenmitglieder und Härtefälle. Mit Grund und Bezug, z. B. Beschluss.');
    }

    /** Frage nach schon erfassten späteren Ständen (Fachkonzept 5.3) */
    public static function folge(int $vereinbarungId): Component
    {
        return Gueltigkeitsfelder::folge(fn (string $ab): array => array_values(array_map(fn (\stdClass $z): array => [
            'ab' => (string) $z->ab,
            'text' => Beitragsvereinbarungsliste::zustandText($z),
        ], array_filter(app(Beitragsvereinbarungen::class)->verlauf($vereinbarungId), fn (\stdClass $z): bool => $z->ab > $ab))));
    }

    /** @return list<Component|Field> Häkchen „Mitteilung an das Mitglied erzeugen“ laut Anlass (Backlog 17) */
    public static function mitteilung(): array
    {
        return Anlassfelder::fuerZweck('beitragsaenderung', Anlassnachrichten::BEITRAGSAENDERUNG, 'Mitteilung an das Mitglied erzeugen',
            'Mitteilung nach der Vorlage „Mitteilung zur Beitragsänderung“; mit aktivem Beitragsmandat zugleich neue Vorabankündigung.');
    }

    /**
     * Vorbelegung einer neuen Vereinbarung: Vorschlagsbetrag und Rhythmus laut Beitragssatz oder Online-Antrag, Lastschrift, das einzige aktive Mandat.
     *
     * @return array<string, mixed>
     */
    public static function vorbelegungNeu(int $mitgliedschaftId, int $beitragsartId, int $partnerId, string $ab): array
    {
        $vorschlag = app(Beitragsvereinbarungen::class)->vorschlag($mitgliedschaftId, $beitragsartId, $ab);
        // Kam die Mitgliedschaft aus dem Online-Antrag, gilt, was die Person dort gewählt hat (Audit 22.12.2026, N2)
        $wunsch = app(Formulareingaenge::class)->beitragswunsch($mitgliedschaftId);
        $betrag = $wunsch['jahresbeitrag'] ?? $vorschlag['jahresbetrag'];

        return [
            'ab' => $ab,
            'jahresbetrag' => $betrag === null ? null : str_replace('.', ',', $betrag),
            'rhythmus' => $vorschlag['rhythmus'],
            'zahlweise' => $wunsch !== null && ! $wunsch['mandat'] ? 'ueberweisung' : 'lastschrift',
            // Hat das Mitglied genau ein aktives Beitragsmandat, ist es der naheliegende Vorschlag
            'sepa_mandat_id' => self::einziges(app(Mandate::class)->zurAuswahl($partnerId, $ab)),
        ];
    }

    /**
     * Vorbelegung zum Ändern: der Stand am Tag (sonst der letzte), ab diesem Tag.
     *
     * @return array<string, mixed>
     */
    public static function vorbelegungAendern(int $vereinbarungId, string $ab): array
    {
        $dienst = app(Beitragsvereinbarungen::class);
        $z = $dienst->am($vereinbarungId, $ab) ?? (($verlauf = $dienst->verlauf($vereinbarungId)) === [] ? null : $verlauf[array_key_last($verlauf)]);

        return [
            'ab' => $ab,
            'jahresbetrag' => $z?->jahresbetrag === null ? null : str_replace('.', ',', (string) $z->jahresbetrag),
            'rhythmus' => $z?->rhythmus,
            'zahlweise' => $z?->zahlweise,
            'sepa_mandat_id' => $z?->sepa_mandat_id,
            'befreiungsgrund' => $z?->befreiungsgrund,
        ] + Anlassfelder::vorbelegt('beitragsaenderung');
    }

    /**
     * Formulardaten als Zustand für Beitragsvereinbarungen::vereinbaren() und aendern()
     *
     * @param  array<string, mixed>  $data
     * @return array{jahresbetrag: string|null, rhythmus: string|null, zahlweise: string|null, sepa_mandat_id: int|null, befreiungsgrund: string|null}
     */
    public static function zustand(array $data): array
    {
        return [
            'jahresbetrag' => filled($data['jahresbetrag'] ?? null) ? Kassenbuchformular::betragLesen($data['jahresbetrag']) : null,
            'rhythmus' => isset($data['rhythmus']) ? (string) $data['rhythmus'] : null,
            'zahlweise' => isset($data['zahlweise']) ? (string) $data['zahlweise'] : null,
            'sepa_mandat_id' => filled($data['sepa_mandat_id'] ?? null) ? (int) $data['sepa_mandat_id'] : null,
            'befreiungsgrund' => filled($data['befreiungsgrund'] ?? null) ? (string) $data['befreiungsgrund'] : null,
        ];
    }

    /**
     * Nach dem Ändern: Mitteilung zur Beitragsänderung in den Ausgang, wenn gewünscht (Anlass, Backlog 17).
     *
     * @param  array<string, mixed>  $data
     */
    public static function nachAenderung(int $vereinbarungId, array $data): void
    {
        Anlassfelder::nachSpeichern('beitragsaenderung', $data, fn (): array => app(Anlassnachrichten::class)->beitragsaenderung((int) auth()->id(), $vereinbarungId, (string) $data['ab']),
            'Die Mitteilung zur Beitragsänderung liegt im Ausgang.');
    }

    /** @param  array<int, string>  $auswahl */
    private static function einziges(array $auswahl): ?int
    {
        $aktiv = array_keys(array_filter($auswahl, fn (string $text): bool => str_contains($text, '(aktiv')));

        return count($aktiv) === 1 ? $aktiv[0] : null;
    }

    private static function datum(mixed $wert): string
    {
        return is_string($wert) && $wert !== '' ? $wert : now()->toDateString();
    }
}
