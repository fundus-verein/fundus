<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Eine Zeile des Änderungsprotokolls (Fachkonzept 5.3, E-05), nur zum Anzeigen.
 *
 * Geschrieben wird sie ausschließlich vom Datenbank-Trigger; die Anwendung darf das Protokoll nur lesen
 * (E-23), und der Trigger verbietet jede Änderung. Darum gibt es hier weder Zeitstempel noch Schreibzugriff.
 *
 * @property int $lfd_nr
 * @property string $tabelle
 * @property ?string $datensatz
 * @property string $aktion INSERT, UPDATE oder DELETE
 * @property ?array<string, mixed> $alt ganze Zeile vorher
 * @property ?array<string, mixed> $neu ganze Zeile nachher
 * @property ?int $benutzer_id
 * @property ?string $aenderungsart
 * @property ?string $quelle
 * @property ?string $vorgang
 * @property ?string $bezug
 * @property ?string $kommentar
 * @property Carbon $zeitpunkt
 * @property int $transaktion Datenbank-Transaktion (gleiche Nummer = derselbe Vorgang)
 */
final class Protokolleintrag extends Model
{
    protected $table = 'aenderungsprotokoll';

    protected $primaryKey = 'lfd_nr';

    public $incrementing = false;

    public $timestamps = false;

    /** Hash-Spalten sind binär und gehören nicht in die Oberfläche */
    protected $hidden = ['hash', 'vorher_hash'];

    protected $casts = ['alt' => 'array', 'neu' => 'array', 'zeitpunkt' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function benutzer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'benutzer_id');
    }
}
