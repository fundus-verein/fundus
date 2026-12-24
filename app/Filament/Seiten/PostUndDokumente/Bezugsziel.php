<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Filament\Auswahlfeld;
use App\Models\Mitgliedschaft;
use App\Models\Partner;
use App\Support\Anzeige;
use App\Support\Suche\Suchmuster;
use App\Zugang\Recht;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Woran ein Dokument hängt (Fachkonzept 11.7, Dokumentbezug): Partner, Mitgliedschaft, Antrag oder Buchung.
 * Felder und Speichern für den Dialog „Bezug“ der Dokumentliste. Zur Auswahl steht nur, was die Person sehen darf:
 * Mitgliedschaft mit „Mitglieder sehen“, Antrag mit „Anträge sehen“, Buchung mit „Kassenbuch einzeln sehen“
 * (23.11.2026: Dokumente auch ohne Beleg an Buchungen). Inventar hängt Leihverträge selbst an (10.15).
 */
final class Bezugsziel
{
    public const string PARTNER = 'partner';

    public const string MITGLIEDSCHAFT = 'mitgliedschaft';

    public const string ANTRAG = 'antrag';

    public const string BUCHUNG = 'buchung';

    /** @return array<string, string> Ziel => Bezeichnung, nur was die Person sehen darf */
    public static function ziele(): array
    {
        return array_filter([
            self::PARTNER => 'Partner',
            self::MITGLIEDSCHAFT => Gate::allows(Recht::MitgliederSehen->value) ? 'Mitgliedschaft' : null,
            self::ANTRAG => Gate::allows(Recht::AntraegeSehen->value) ? 'Antrag' : null,
            self::BUCHUNG => Gate::allows(Recht::KassenbuchEinzelnSehen->value) ? 'Buchung' : null,
        ]);
    }

    /** @return list<Select> */
    public static function felder(): array
    {
        $heute = now()->toDateString();

        return [
            Select::make('ziel')->label('Woran')->required()->live()->options(self::ziele())
                ->erlaeuterung('Eine Buchung bekommt das Dokument als Anlage, nicht als Beleg: ohne Belegnummer, es zählt nicht fürs Festschreiben.'),
            Auswahlfeld::partner('partner_id', 'Partner')->required()
                ->visible(fn (Get $get): bool => $get('ziel') === self::PARTNER),
            Select::make('mitgliedschaft_id')->label('Mitgliedschaft')->required()->searchable()
                ->visible(fn (Get $get): bool => $get('ziel') === self::MITGLIEDSCHAFT)
                ->getSearchResultsUsing(fn (string $search): array => Mitgliedschaft::suche(Mitgliedschaft::zumStichtag($heute), $search)
                    ->limit(20)->get()->mapWithKeys(fn (Mitgliedschaft $m): array => [$m->id => self::mitgliedschaftText($m)])->all())
                ->getOptionLabelUsing(fn (mixed $value): string => ($m = Mitgliedschaft::zumStichtag($heute)->find($value)) instanceof Mitgliedschaft
                    ? self::mitgliedschaftText($m) : (string) $value),
            Select::make('antrag_id')->label('Antrag')->required()->searchable()
                ->visible(fn (Get $get): bool => $get('ziel') === self::ANTRAG)
                ->getSearchResultsUsing(fn (string $search): array => self::antraege($search))
                ->getOptionLabelUsing(fn (mixed $value): ?string => self::antraege(null, (int) $value)[(int) $value] ?? null),
            Select::make('buchung_id')->label('Buchung')->required()->searchable()
                ->visible(fn (Get $get): bool => $get('ziel') === self::BUCHUNG)
                ->getSearchResultsUsing(fn (string $search): array => self::buchungen($search))
                ->getOptionLabelUsing(fn (mixed $value): ?string => self::buchungen(null, (int) $value)[(int) $value] ?? null)
                ->erlaeuterung('Laufende Nummer oder Buchungstext eingeben.'),
            Select::make('rolle')->label('Wie')->required()
                ->options(array_column(array_map(fn (Bezugsrolle $r): array => [$r->value, $r->value], Bezugsrolle::cases()), 1, 0)),
        ];
    }

    /** Vorbelegung: Partner, „betrifft“ */
    public const array VORBELEGUNG = ['ziel' => self::PARTNER, 'rolle' => 'betrifft'];

    /**
     * Den Bezug anlegen, wie im Dialog gewählt.
     *
     * @param  array<string, mixed>  $data
     */
    public static function anlegen(int $dokumentId, array $data): int
    {
        $ziel = (string) ($data['ziel'] ?? '');
        if (! array_key_exists($ziel, self::ziele())) {
            throw new \DomainException('Dieses Ziel darfst du nicht wählen.');
        }
        $rolle = Bezugsrolle::from((string) $data['rolle']);
        $id = (int) $data[$ziel.'_id'];
        $dokumente = app(Dokumente::class);

        return match ($ziel) {
            self::PARTNER => $dokumente->partnerBezug($dokumentId, $id, $rolle),
            self::MITGLIEDSCHAFT => $dokumente->mitgliedschaftBezug($dokumentId, $id, $rolle),
            self::ANTRAG => $dokumente->antragBezug($dokumentId, $id, $rolle),
            default => $dokumente->buchungBezug($dokumentId, $id, $rolle),
        };
    }

    private static function mitgliedschaftText(Mitgliedschaft $m): string
    {
        return 'Nr. '.$m->mitgliedsnummer.' · '.($m->anzeigename ?? 'Partner '.$m->partner_id);
    }

    /** @return array<int, string> ID => „A-2027-3 · Name“ */
    private static function antraege(?string $suche, ?int $id = null): array
    {
        $partner = Partner::zumStichtag(now()->toDateString());
        $text = trim((string) $suche);

        return DB::table('antrag as a')->joinSub($partner, 'p', 'p.id', '=', 'a.antragsteller_id')
            ->when($id !== null, fn ($query) => $query->where('a.id', $id))
            // Suchsprache (V14) über Nummer und Antragsteller
            ->when($id === null && $text !== '', fn ($query) => $query->whereRaw(...(new Suchmuster($text))->sql(['a.nummer', 'p.anzeigename'])))
            ->orderByDesc('a.id')->limit(20)
            ->selectRaw("a.id, a.nummer || ' · ' || coalesce(p.anzeigename, '') as text")
            ->pluck('text', 'id')
            ->mapWithKeys(fn (mixed $text, mixed $id): array => [(int) $id => (string) $text])->all();
    }

    /** @return array<int, string> ID => „Nr. 17 · 03.02.2027 · Text“ */
    private static function buchungen(?string $suche, ?int $id = null): array
    {
        $suche = trim((string) $suche);
        $nummer = ltrim($suche, '#');

        return DB::table('buchung')
            ->when($id !== null, fn ($query) => $query->where('id', $id))
            ->when($id === null && $suche !== '', fn ($query) => $query->where(fn ($q) => ctype_digit($nummer)
                ? $q->where('id', (int) $nummer)->orWhereRaw(...(new Suchmuster($suche))->sql('buchungstext'))
                : $q->whereRaw(...(new Suchmuster($suche))->sql('buchungstext'))))
            ->orderByDesc('id')->limit(20)
            ->get(['id', 'buchungsdatum', 'buchungstext'])
            ->mapWithKeys(fn (\stdClass $b): array => [(int) $b->id => 'Nr. '.$b->id.' · '.Anzeige::datum((string) $b->buchungsdatum).' · '.$b->buchungstext])->all();
    }
}
