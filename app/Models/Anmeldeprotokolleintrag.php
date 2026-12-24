<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Eine Zeile des Anmeldeprotokolls, nur zum Anzeigen (geschrieben von App\Zugang\Anmeldeprotokoll).
 *
 * @property int $id
 * @property Carbon $zeitpunkt
 * @property string $ereignis
 */
final class Anmeldeprotokolleintrag extends Model
{
    protected $table = 'anmeldeprotokoll';

    public $timestamps = false;

    protected $casts = ['zeitpunkt' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function benutzer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
