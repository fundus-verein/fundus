<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Weiterbelastung der Rücklastschriftgebühr (Fachkonzept 8.4): die Forderung hängt an der Rücklastschrift. */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE ruecklastschrift_gebuehr (
                ruecklastschrift_id bigint      PRIMARY KEY REFERENCES ruecklastschrift (id),
                forderung_id        bigint      NOT NULL UNIQUE REFERENCES forderung (id),
                erfasst_am          timestamptz NOT NULL DEFAULT now()
            );
            COMMENT ON TABLE ruecklastschrift_gebuehr IS 'Lastschrift: Forderung über die weiterbelastete Rücklastschriftgebühr';
        SQL);
        Protokoll::fuehren('ruecklastschrift_gebuehr', 'ruecklastschrift_id');
        Rechte::anfuegen('ruecklastschrift_gebuehr');
    }
};
