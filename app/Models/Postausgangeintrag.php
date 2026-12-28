<?php

declare(strict_types=1);

namespace App\Models;

use App\Kommunikation\Postausgang;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Eine Zeile des Postausgangs, nur zum Anzeigen (Fachkonzept 11.3). Keine Tabelle: Die Zeilen kommen aus der
 * Abfrage App\Kommunikation\Postausgang::abfrage() über Nachrichten (auch Weiterleitungen und Kontaktantworten) und
 * Systemmails. Ein Modell braucht es trotzdem, weil Filament nur mit einer Eloquent-Abfrage in der Datenbank
 * filtert, sortiert und blättert (Spaltenfilter, Export, Blättern im Fenster).
 *
 * @property string $schluessel n… oder s…
 * @property string $quelle nachricht oder systemmail
 * @property ?int $nachricht_id
 * @property ?int $systemmail_id
 * @property ?int $eingangsmail_id die weitergeleitete Mail (Zweck weiterleitung)
 * @property Carbon $zeitpunkt
 * @property ?int $partner_id
 * @property ?string $empfaenger
 * @property string $kanal
 * @property string $ziel
 * @property string $betreff
 * @property ?string $zweck
 * @property string $art
 * @property ?int $aussendung_id
 * @property ?string $aussendung
 * @property ?string $erstellt_von_name
 * @property string $stand
 * @property ?Carbon $stand_am
 */
final class Postausgangeintrag extends Model
{
    protected $table = 'postausgang';

    protected $primaryKey = 'schluessel';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    /** @return Builder<self> */
    public static function liste(): Builder
    {
        [$sql, $bindungen] = app(Postausgang::class)->abfrage();

        return self::query()->fromRaw($sql, $bindungen);
    }

    /**
     * „postausgang“ ist nur der Name der Unterabfrage, keine Tabelle: Filament frischt die Zeile auf, wenn ein Dialog
     * anhält (Vorschau, Prüffehler), und liefe sonst auf einen Datenbankfehler.
     */
    public function refresh(): static
    {
        $neu = self::liste()->whereKey($this->getKey())->first();
        if ($neu !== null) {
            $this->setRawAttributes($neu->getAttributes(), true);
        }

        return $this;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['zeitpunkt' => 'datetime', 'stand_am' => 'datetime'];
    }
}
