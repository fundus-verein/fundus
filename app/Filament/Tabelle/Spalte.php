<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

use App\Datenschutz\GesperrtePersonen;
use App\Filament\Querverweise;
use App\Inventar\Inventarnummer;
use App\Mitglieder\Mitgliedsnummer;
use App\Projekte\Projektnummer;
use App\Support\Anzeige;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use LogicException;
use WeakMap;

/**
 * Tabellen-Baukasten: die Spaltenarten, die in vielen Listen vorkommen, an einer Stelle
 * (20.11.2026). Jede Methode gibt eine normale Filament-Spalte zurück; was eine Liste
 * zusätzlich braucht (sortable, visible, tooltip …), hängt sie wie gewohnt an.
 *
 *     Spalte::partner('name', 'Schuldner'),
 *     Spalte::geld('betrag', 'offen'),
 *     Spalte::datum('ab', 'fällig seit')->sortable(),
 *
 * Die Werte formatiert App\Support\Anzeige, damit Listen, Masken und Texte gleich aussehen.
 * Die Spaltenfilter (Excel-Trichter) lesen den Typ weiter aus den Daten, nicht aus der
 * Formatierung: Ein Datum bleibt dort ein Datum.
 *
 * Zweizeilige Zellen (24.11.2026): Damit breite Listen auf einen 14-Zoll-Bildschirm passen
 * (ausgelegt auf 1280 px Fensterbreite), stehen zwei zusammengehörige Spalten in einer Zelle
 * übereinander, die untere klein und grau:
 *
 *     ...Spalte::zweizeilig(Spalte::datum('tag', 'Tag'), Spalte::kurz('geldkonto', 'Konto')),
 *
 * Welche Art unter welcher stehen darf, legt PAARE fest. Kurze Texte (kurz, partner) haben eine
 * Höchstbreite und enden mit „…“; den ganzen Text zeigt der Tooltip.
 */
final class Spalte
{
    /**
     * Welche Spaltenart (unten) unter welcher (oben) stehen darf. Die obere Zeile trägt, wonach man
     * die Zeile sucht (Datum, Name, Betrag, Stand); unten steht nur eine Nebenangabe dazu. Darum steht
     * ein Betrag nie unten, und ein Ja/Nein-Symbol oder ein langer Text nie oben. Eine Liste, die ein
     * anderes Paar braucht, ergänzt es hier (Doku: docs/technik/architektur.md).
     *
     * @var array<string, list<string>>
     */
    public const PAARE = [
        'datum' => ['nummer', 'kurz', 'status', 'zeitpunkt', 'bis'],
        'zeitpunkt' => ['nummer', 'kurz', 'status'],
        'nummer' => ['datum', 'kurz', 'status'],
        'kurz' => ['kurz', 'text', 'partner', 'status', 'nummer', 'datum', 'bis'],
        'partner' => ['kurz', 'text', 'nummer', 'status'],
        'geld' => ['kurz', 'status', 'datum'],
        'status' => ['status', 'kurz', 'datum', 'zeitpunkt'],
        'bis' => ['datum', 'kurz'],
    ];

    /** Höchstbreite kurzer Texte; bei 1280 px passen so acht bis zehn Spalten nebeneinander */
    public const HOECHSTBREITE = '15rem';

    /** @var WeakMap<Column, string>|null Art je Spalte, gesetzt von den Fabrikmethoden */
    private static ?WeakMap $arten = null;

    /** @var WeakMap<Column, Column>|null obere Spalte => untere Spalte */
    private static ?WeakMap $unten = null;

    /** @var WeakMap<Column, string>|null Partnerspalte => Spalte mit der Partner-ID */
    private static ?WeakMap $partnerIds = null;

    /** @var WeakMap<Column, string>|null eigene Höchstbreite (CSS), gesetzt von begrenzt() */
    private static ?WeakMap $breiten = null;

    /** @var WeakMap<Column, true>|null untere Spalten (werden nur in der oberen Zelle gezeigt) */
    private static ?WeakMap $istUnten = null;

    /** Datum „20.11.2026“, leer „–“ */
    public static function datum(string $name, string $label): TextColumn
    {
        return self::art(TextColumn::make($name)->label($label)->placeholder(Anzeige::LEER)
            ->formatStateUsing(fn (mixed $state): string => Anzeige::datum($state)), 'datum');
    }

    /** Zeitpunkt „20.11.2026 10:34“ (Zeitzone der Anwendung), leer „–“ */
    public static function zeitpunkt(string $name, string $label): TextColumn
    {
        return self::art(TextColumn::make($name)->label($label)->placeholder(Anzeige::LEER)
            ->formatStateUsing(fn (mixed $state): string => Anzeige::zeitpunkt($state)), 'zeitpunkt');
    }

    /**
     * Ende eines halboffenen Zeitraums (E-01): In der Datenbank steht der erste Tag danach, die
     * Spalte zeigt den letzten Tag, an dem noch gilt. Ohne Ende $offen.
     */
    public static function bis(string $name, string $label, string $offen = 'offen'): TextColumn
    {
        return self::art(TextColumn::make($name)->label($label)->placeholder($offen)
            ->formatStateUsing(fn (mixed $state): string => Anzeige::bis($state, $offen)), 'bis');
    }

    /** Geldbetrag „1.234,56 €“, rechtsbündig, leer „–“ */
    public static function geld(string $name, string $label): TextColumn
    {
        return self::art(TextColumn::make($name)->label($label)->alignEnd()->placeholder(Anzeige::LEER)
            ->formatStateUsing(fn (string|int|float|null $state): string => Anzeige::euro($state)), 'geld');
    }

    /**
     * Mitgliedsnummer im Format des Vereinsparameters mitgliedschaft.nummer_format (z. B.
     * „M-00042“), zum Stichtag der Liste; ohne Stichtag heute.
     *
     * @param  string|(Closure(): ?string)|null  $stichtag
     */
    public static function mitgliedsnummer(string $name = 'mitgliedsnummer', string $label = 'Nr.', string|Closure|null $stichtag = null): TextColumn
    {
        return self::nummer($name, $label, Mitgliedsnummer::class, $stichtag);
    }

    /**
     * Fortlaufende Nummer im eingestellten Format (Mitglieds-, Inventar-, Projektnummer).
     *
     * @param  class-string<Mitgliedsnummer|Inventarnummer|Projektnummer>  $format
     * @param  string|(Closure(): ?string)|null  $stichtag
     */
    public static function nummer(string $name, string $label, string $format, string|Closure|null $stichtag = null): TextColumn
    {
        return self::art(TextColumn::make($name)->label($label)->placeholder(Anzeige::LEER)
            ->formatStateUsing(fn (int|string $state): string => app($format)
                ->anzeigen((int) $state, $stichtag instanceof Closure ? $stichtag() : $stichtag)), 'nummer');
    }

    /**
     * Name mit Link zur Partneransicht. Der Link entsteht nur mit dem Recht, Mitglieder zu sehen
     * (Querverweise::partner); ohne Recht bleibt der Name einfacher Text statt einer Fehlerseite.
     * $id ist die Spalte (bzw. das Attribut) mit der Partner-ID.
     *
     * Fehlt $id in der Zeile ganz (nicht nur leer), ist das ein vergessener Schlüssel, etwa wenn eine Liste ihre
     * Zeilen je Filter oder Reiter anders baut (Rücklastschriften klären, 8.12.2026). Tests werden dann rot,
     * im Betrieb steht eine Warnung im Log und der Name bleibt Text.
     */
    public static function partner(string $name, string $label, string $id = 'partner_id'): TextColumn
    {
        $spalte = self::begrenzt(self::art(TextColumn::make($name)->label($label)->placeholder(Anzeige::LEER)
            ->url(function (array|Model $record) use ($id, $name): ?string {
                self::partnerIdVorhanden($record, $id, $name);
                $wert = $record instanceof Model ? $record->getAttribute($id) : ($record[$id] ?? null);

                // Gesperrte Personen (Art. 18) stehen als „gesperrte Person“ ohne Link da
                return is_numeric($wert) && ! app(GesperrtePersonen::class)->verborgen($wert) ? Querverweise::partner((int) $wert) : null;
            }), 'partner'));
        self::$partnerIds ??= new WeakMap;
        self::$partnerIds[$spalte] = $id;

        return $spalte;
    }

    /**
     * Zustand als farbiges Kästchen. $texte: ein Enum mit bezeichnung() (und farbe()), oder
     * Wert => Text. $farben: Wert => Filament-Farbe, eine Closure (Filament übergibt $state,
     * $record …) oder eine feste Farbe; ohne Angabe die farbe() des Enums, sonst grau.
     *
     * @param  class-string<BackedEnum>|array<string, string>|null  $texte
     * @param  array<string, string>|Closure|string|null  $farben
     */
    public static function status(string $name, string $label, string|array|null $texte = null, array|Closure|string|null $farben = null): TextColumn
    {
        $spalte = self::art(TextColumn::make($name)->label($label)->badge()->placeholder(Anzeige::LEER), 'status');
        if (is_string($texte)) {
            $spalte->formatStateUsing(fn (string|int $state): string => self::enumWert($texte, $state, 'bezeichnung') ?? (string) $state);
            $farben ??= fn (string|int|null $state): string => $state === null ? 'gray' : (self::enumWert($texte, $state, 'farbe') ?? 'gray');
        } elseif (is_array($texte)) {
            $spalte->formatStateUsing(fn (string|int $state): string => $texte[(string) $state] ?? (string) $state);
        }
        if (is_array($farben)) {
            return $spalte->color(fn (string|int|null $state): string => $farben[(string) $state] ?? 'gray');
        }

        return $spalte->color($farben ?? 'gray');
    }

    /** Ja/Nein als Haken bzw. Kreuz */
    public static function janein(string $name, string $label): IconColumn
    {
        return IconColumn::make($name)->label($label)->boolean();
    }

    /** Längerer Text, bricht in der Zelle um statt die Tabelle zu verbreitern (1366 px) */
    public static function text(string $name, string $label): TextColumn
    {
        return self::art(TextColumn::make($name)->label($label)->placeholder(Anzeige::LEER)->wrap(), 'text');
    }

    /**
     * Kurzer Text in einer Zeile (Bezeichnung, Konto, Verwendungszweck): höchstens HOECHSTBREITE
     * breit, längerer Text endet mit „…“ und steht ganz im Tooltip. Anders als ->limit() zählt die
     * Grenze Pixel statt Zeichen, darum bleibt die Spalte auch bei breiten Buchstaben schmal.
     */
    public static function kurz(string $name, string $label, string $breite = self::HOECHSTBREITE): TextColumn
    {
        return self::begrenzt(self::art(TextColumn::make($name)->label($label)->placeholder(Anzeige::LEER), 'kurz'), $breite);
    }

    /**
     * Zwei Spalten in einer Zelle: $unten steht als zweite, kleinere Zeile unter $oben. Beide bleiben
     * Spalten der Tabelle, damit Suche, Sortierung und Spaltenfilter für beide wirken; die eigene
     * Zelle der unteren blendet kompakt.blade.php aus (Klasse fu-unten-spalte), und ihr Trichter steht
     * im Kopf der oberen (SpaltenfilterKopf). In columns() mit „...“ einsetzen.
     *
     * @return array{0: TextColumn, 1: Column}
     */
    public static function zweizeilig(TextColumn $oben, Column $unten): array
    {
        $artOben = self::artVon($oben);
        $artUnten = self::artVon($unten);
        if (! in_array($artUnten, self::PAARE[$artOben] ?? [], true)) {
            throw new LogicException("Spalte „{$unten->getName()}“ ({$artUnten}) darf nicht unter „{$oben->getName()}“ ({$artOben}) stehen (Spalte::PAARE).");
        }
        self::$unten ??= new WeakMap;
        self::$istUnten ??= new WeakMap;
        self::$unten[$oben] = $unten;
        self::$istUnten[$unten] = true;

        $oben->description(fn (): ?HtmlString => self::untereZeile($oben, $unten))
            ->extraCellAttributes(['class' => 'fu-zweizeilig'], merge: true)
            // Ein Knopf im Knopf geht in HTML nicht: Ist die untere Zeile selbst klickbar, trägt die Zelle (td) den Klick
            // auf die Zeile und die untere Zeile ihren eigenen
            ->disabledClick(fn (): bool => self::untenKlickbar($oben, $unten))
            ->extraCellAttributes(fn (): array => self::untenKlickbar($oben, $unten) ? self::zeilenklick($oben) : [], merge: true);
        $unten->extraCellAttributes(['class' => 'fu-unten-spalte'], merge: true)
            ->extraHeaderAttributes(['class' => 'fu-unten-spalte'], merge: true)
            ->toggleable(false);

        return [$oben, $unten];
    }

    /** Die untere Spalte zu einer oberen (für den Tabellenkopf), sonst null */
    public static function untenVon(Column $oben): ?Column
    {
        return self::$unten[$oben] ?? null;
    }

    /** Steht die Spalte als zweite Zeile in einer anderen Zelle? */
    public static function istUnten(Column $spalte): bool
    {
        return isset(self::$istUnten[$spalte]);
    }

    /** Art einer Spalte für PAARE; Spalten ohne Fabrikmethode gelten als kurzer Text bzw. Symbol */
    public static function artVon(Column $spalte): string
    {
        return self::$arten[$spalte] ?? ($spalte instanceof TextColumn ? 'kurz' : 'symbol');
    }

    /**
     * Ist die untere Zeile in dieser Tabellenzeile ein eigener Link oder Knopf? Nur, wenn die obere Zelle selbst kein Link
     * ist (kein <a> im <a>).
     */
    private static function untenKlickbar(TextColumn $oben, Column $unten): bool
    {
        $record = $oben->getRecord();
        if ($record === null || $unten->isHidden() || $oben->getUrl() !== null || $oben->getTable()->getRecordUrl($record) !== null) {
            return false;
        }
        $unten->record($record)->rowLoop($oben->getRowLoop())->recordKey($oben->getRecordKey());

        return $unten->getUrl() !== null || self::untereAktion($unten) !== null;
    }

    /** Die Aktion der unteren Spalte (->action(Action::make(…))), wenn sie in dieser Zeile sichtbar und erlaubt ist */
    private static function untereAktion(Column $unten): ?Action
    {
        $aktion = $unten->getAction();
        $record = $unten->getRecord();
        if (! $aktion instanceof Action || $record === null) {
            return null;
        }
        $aktion = $aktion->getClone()->record($record);

        return $aktion->isHidden() || $aktion->isDisabled() ? null : $aktion;
    }

    /** @return array<string, string> Klick auf die Zelle wie auf den Rest der Zeile (recordAction) */
    private static function zeilenklick(TextColumn $oben): array
    {
        $record = $oben->getRecord();
        $aktion = $record === null ? null : $oben->getTable()->getRecordAction($record);

        return $aktion === null ? [] : ['class' => 'fu-klickzelle', 'wire:click' => self::fensterklick($aktion, (string) $oben->getRecordKey())];
    }

    /** Fenster einer Tabellenaktion öffnen, wie Filament es in Column::renderInTableCell schreibt */
    private static function fensterklick(string $aktion, string $zeile): string
    {
        return "mountAction('{$aktion}', {}, ".Js::from(['table' => true, 'recordKey' => $zeile]).')';
    }

    /** Inhalt der unteren Spalte für die Zeile, in der die obere gerade gezeichnet wird */
    private static function untereZeile(TextColumn $oben, Column $unten): ?HtmlString
    {
        $record = $oben->getRecord();
        if ($record === null || $unten->isHidden()) {
            return null;
        }
        $unten->record($record)->rowLoop($oben->getRowLoop())->recordKey($oben->getRecordKey());

        // Filament setzt die Beschreibung in ein <p>; ein <div> darin würde der Browser herausschieben
        $html = (string) preg_replace(['/<(div|p)\b/', '/<\/(div|p)>/'], ['<span', '</span>'], $unten->toEmbeddedHtml());
        // Ganzer Text als Tooltip, weil die zweite Zeile mit „…“ enden kann
        $text = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
        // Hat die untere Spalte einen eigenen Tooltip (z. B. Belege einer Buchung), gilt der
        $tooltip = $unten instanceof TextColumn ? $unten->getTooltip($unten->getState()) : null;
        if (is_string($tooltip) && $tooltip !== '') {
            $text = $tooltip;
        }
        if (self::untenKlickbar($oben, $unten)) {
            $url = $unten->getUrl();
            $html = is_string($url)
                ? '<a href="'.e($url).'" class="fu-untere-zeile-link" x-on:click.stop>'.$html.'</a>'
                : '<button type="button" class="fu-untere-zeile-link" wire:click.stop="'.e(self::fensterklick((string) self::untereAktion($unten)?->getName(), (string) $unten->getRecordKey())).'">'.$html.'</button>';
        }

        // Eine eigene Höchstbreite der unteren Spalte gilt auch in der Zelle der oberen
        $breite = self::$breiten[$unten] ?? self::HOECHSTBREITE;
        $stil = $breite === self::HOECHSTBREITE ? '' : ' style="--fu-hoechstbreite: '.e($breite).'"';

        return new HtmlString('<span class="fu-untere-zeile"'.$stil.' title="'.e($text).'">'.$html.'</span>');
    }

    /**
     * Partnerspalte ohne Partner-ID in der Zeile: in Tests ein Fehler, sonst eine Warnung (siehe partner())
     *
     * @param  array<string, mixed>|Model  $record
     */
    private static function partnerIdVorhanden(array|Model $record, string $id, string $name): void
    {
        $vorhanden = $record instanceof Model
            ? array_key_exists($id, $record->getAttributes()) || $record->hasGetMutator($id) || $record->hasAttributeMutator($id)
            : array_key_exists($id, $record);
        if ($vorhanden) {
            return;
        }
        $meldung = sprintf('Partnerspalte „%s“ ohne „%s“ in der Zeile: Der Name wird nicht verlinkt.', $name, $id);
        if (app()->runningUnitTests()) {
            throw new LogicException($meldung);
        }
        Log::warning($meldung);
    }

    /** Spalte mit der Partner-ID zu einer Partnerspalte aus partner(), sonst null (für Spaltenfiltern: Gesperrte ausblenden) */
    public static function partnerIdSpalte(Column $spalte): ?string
    {
        return self::$partnerIds[$spalte] ?? null;
    }

    /** Merkt die Art einer Spalte aus der Fabrik für PAARE */
    private static function art(TextColumn $spalte, string $art): TextColumn
    {
        self::$arten ??= new WeakMap;
        self::$arten[$spalte] = $art;

        return $spalte;
    }

    /** Höchstbreite mit „…“ (kompakt.blade.php, .fu-hoechstbreite) und ganzer Text im Tooltip */
    private static function begrenzt(TextColumn $spalte, string $breite = self::HOECHSTBREITE): TextColumn
    {
        self::$breiten ??= new WeakMap;
        self::$breiten[$spalte] = $breite;

        return $spalte
            ->extraCellAttributes(['class' => 'fu-hoechstbreite', 'style' => '--fu-hoechstbreite: '.$breite], merge: true)
            ->tooltip(function (TextColumn $column, mixed $state): ?string {
                $text = is_scalar($state) ? (string) $column->formatState($state) : '';

                return mb_strlen($text) > 24 ? $text : null;
            });
    }

    /** @param class-string<BackedEnum> $enum */
    private static function enumWert(string $enum, string|int $wert, string $methode): ?string
    {
        try {
            $fall = $enum::tryFrom($wert);
        } catch (\TypeError) {
            return null; // Zahl an einem Text-Enum oder umgekehrt
        }
        if ($fall === null || ! method_exists($fall, $methode)) {
            return null;
        }
        $text = $fall->{$methode}();

        return is_string($text) ? $text : null;
    }
}
