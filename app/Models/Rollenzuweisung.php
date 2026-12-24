<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nur zum Anzeigen (Tabellen der Oberfläche). Geschrieben wird ausschließlich über
 * App\Zugang\Rollenvergabe, damit Vier-Augen-Regel und Protokoll-Kontext nie fehlen.
 *
 * Die Abfrage liefert zusätzlich ab, bis (Zeitraum [ab, bis)) und die Bezeichnung der Rolle.
 *
 * @property int $id
 * @property int $user_id
 * @property string $rolle
 * @property string $status
 * @property string $ab
 * @property string|null $bis
 * @property string|null $bezug_von
 * @property string|null $bezug_bis
 * @property string $rollenname
 * @property bool $nur_lesend
 * @property int|null $beantragt_von
 * @property bool $ohne_zweitfreigabe
 * @property bool $ersteinrichtung
 */
final class Rollenzuweisung extends Model
{
    protected $table = 'rolle_zuweisung';

    public $timestamps = false;

    protected $casts = [
        'beantragt_am' => 'datetime',
        'entschieden_am' => 'datetime',
        'ohne_zweitfreigabe' => 'boolean',
        'ersteinrichtung' => 'boolean',
        'nur_lesend' => 'boolean',
    ];

    /** @return Builder<self> */
    public static function mitZeitraum(): Builder
    {
        return self::query()
            ->join('rolle', 'rolle.schluessel', '=', 'rolle_zuweisung.rolle')
            ->select('rolle_zuweisung.*')
            ->selectRaw('lower(rolle_zuweisung.gueltig)::text as ab, upper(rolle_zuweisung.gueltig)::text as bis')
            ->selectRaw('lower(bezugszeitraum)::text as bezug_von, upper(bezugszeitraum)::text as bezug_bis')
            ->selectRaw('rolle.bezeichnung as rollenname, rolle.nur_lesend');
    }

    /** @return BelongsTo<User, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function antragsteller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'beantragt_von');
    }

    /** @return BelongsTo<User, $this> */
    public function entscheider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entschieden_von');
    }
}
