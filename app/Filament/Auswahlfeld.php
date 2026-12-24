<?php

declare(strict_types=1);

namespace App\Filament;

use App\Datenschutz\GesperrtePersonen;
use App\Dokumente\Sichtbarkeit;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Models\Partner;
use App\Support\Anzeige;
use App\Support\Suche\Suchmuster;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Suchfelder, die einen Datensatz auswählen, überall gleich. Vorher stand das Partner-Suchfeld gut
 * zwanzigmal wörtlich im Code, mit drei verschiedenen Trefferanzeigen und Trefferzahlen (Analyse
 * Entschlackung 27.11.2026). Jetzt zeigt jedes Feld „Name (Nr.), Ort“, damit man Namensgleiche
 * unterscheidet.
 */
final class Auswahlfeld
{
    /** So viele Treffer zeigt ein Suchfeld; wer mehr braucht, tippt weiter */
    public const int TREFFER = 20;

    /** Partner zum heutigen Stand, gesucht über Partner::suche (Name, Nummer, Ort …). Mit ->multiple() auch mehrere. */
    public static function partner(string $name = 'partner_id', string $label = 'Partner'): Select
    {
        // „Ansehen ↗“ am Feld öffnet den gewählten Partner im Seitenpanel über dem Dialog (5.12.2026); der Dialog bleibt offen
        return Select::make($name)->label($label)->searchable()->live()
            ->hint(fn (mixed $state): ?HtmlString => is_numeric($state) ? self::partnerlink((int) $state, 'Ansehen ↗') : null)
            ->getSearchResultsUsing(fn (string $search): array => Partner::suche(Partner::zumStichtag(now()->toDateString()), $search)
                ->limit(self::TREFFER)->get()->mapWithKeys(fn (Partner $p): array => [$p->id => self::partnertreffer($p)])->all())
            ->getOptionLabelUsing(fn (mixed $value): string => (string) (app(GesperrtePersonen::class)->name($value, Partner::zumStichtag(now()->toDateString())->whereKey($value)->first()?->anzeigename) ?? $value))
            ->getOptionLabelsUsing(fn (array $values): array => Partner::zumStichtag(now()->toDateString())->whereIn('partner.id', $values)->get()
                ->mapWithKeys(fn (Partner $p): array => [$p->id => app(GesperrtePersonen::class)->name($p->id, $p->anzeigename) ?? 'Partner '.$p->partnernummer])->all());
    }

    /**
     * Link zur Partneransicht; ein einfacher Klick öffnet sie im Seitenpanel (teile/partnerpanel), auch aus einem Dialog heraus
     */
    public static function partnerlink(int $partnerId, ?string $text = null): HtmlString
    {
        $text ??= (string) (DB::selectOne('select anzeigename from partner_name_am(?, current_date)', [$partnerId])->anzeigename ?? 'Partner');

        return new HtmlString('<a href="'.e(PartnerAnsicht::getUrl(['partner' => $partnerId])).'" class="fu-partnerlink" style="text-decoration: underline;">'.e($text).'</a>');
    }

    /**
     * Ein Dokument der Ablage, gesucht nach Titel oder Nummer („#123“), die neuesten zuerst. Treffer zeigen
     * „Nr. 123 · Titel · Klasse · Eingangsdatum“ und nur Dokumente, die die Person sehen darf (Sichtbarkeit,
     * Fachkonzept 4.3); vorher zeigte dieses Feld die Titel aller Dokumente, auch etwa von SEPA-Mandaten.
     * $nur schränkt weiter ein, z. B. „noch ohne Beleg“ oder „noch nicht an dieser Buchung“.
     *
     * @param  (\Closure(Builder, Get): mixed)|null  $nur
     */
    public static function dokument(string $name = 'dokument_id', string $label = 'Dokument', ?\Closure $nur = null): Select
    {
        return Select::make($name)->label($label)->searchable()
            ->getSearchResultsUsing(fn (string $search, Get $get): array => self::dokumente($search, null, $nur === null ? null : fn (Builder $q) => $nur($q, $get)))
            ->getOptionLabelUsing(fn (mixed $value): ?string => blank($value) ? null : (self::dokumente(null, (int) $value)[(int) $value] ?? null));
    }

    /**
     * Prüfung beim Speichern: Darf die Person dieses Dokument wählen? Die Auswahl im Browser ließe sich
     * manipulieren, darum prüft die Aktion dieselben Regeln wie die Suche noch einmal.
     *
     * @param  (\Closure(Builder): mixed)|null  $nur
     */
    public static function dokumentWaehlbar(int $id, ?\Closure $nur = null): bool
    {
        return self::dokumente(null, $id, $nur) !== [];
    }

    /**
     * @param  (\Closure(Builder): mixed)|null  $nur
     * @return array<int, string>
     */
    private static function dokumente(?string $suche, ?int $id, ?\Closure $nur = null): array
    {
        $abfrage = DB::table('dokument')->leftJoin('dokumentklasse as k', 'k.schluessel', '=', 'dokument.dokumentklasse');
        app(Sichtbarkeit::class)->einschraenken((int) Auth::id(), $abfrage);
        if ($nur !== null) {
            $nur($abfrage);
        }
        if ($id !== null) {
            $abfrage->where('dokument.id', $id);
        } else {
            $nummer = ltrim(trim((string) $suche), '#');
            if ($nummer !== '') {
                // Suchsprache (V14) im Titel; eine Zahl trifft auch die Dokumentnummer
                [$sql, $b] = (new Suchmuster($nummer))->sql('dokument.titel');
                $abfrage->where(fn (Builder $q) => ctype_digit($nummer)
                    ? $q->where('dokument.id', (int) $nummer)->orWhereRaw($sql, $b)
                    : $q->whereRaw($sql, $b));
            }
        }

        return $abfrage->orderByDesc('dokument.eingangsdatum')->orderByDesc('dokument.id')->limit(self::TREFFER)
            ->get(['dokument.id', 'dokument.titel', 'dokument.eingangsdatum', 'k.bezeichnung as klasse'])
            ->mapWithKeys(fn (\stdClass $d): array => [(int) $d->id => 'Nr. '.$d->id.' · '.$d->titel.' · '.($d->klasse ?? 'Eingang')
                .($d->eingangsdatum === null ? '' : ' · '.Anzeige::datum($d->eingangsdatum))])->all();
    }

    public static function partnertreffer(Partner $p): string
    {
        return ($p->anzeigename ?? 'Partner').' ('.$p->partnernummer.')'.($p->ort ? ', '.$p->ort : '');
    }
}
