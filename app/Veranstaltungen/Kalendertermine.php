<?php

declare(strict_types=1);

namespace App\Veranstaltungen;

use App\Filament\Seiten\Vereinsleben\Anmeldeliste;
use App\Filament\Seiten\Vereinsleben\Veranstaltungsliste;
use App\Filament\Seiten\Vorstand\Sitzungsakte;
use App\Filament\Seiten\Vorstand\Versammlungsakte;
use App\Vorstand\Versammlungen;
use App\Vorstand\Vorstandsmail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Veranstaltungen, Versammlungen und Sitzungen, die das angemeldete Konto sehen darf (Fachkonzept 14.2) */
final class Kalendertermine
{
    public function __construct(private readonly Veranstaltungen $veranstaltungen) {}

    /** @return list<Termin> */
    public function verwaltung(CarbonImmutable $ab, CarbonImmutable $bis): array
    {
        $termine = [];
        if ($this->veranstaltungen->eingeschaltet()) {
            $darf = Veranstaltungsliste::canAccess();
            foreach (DB::table('veranstaltung')->where('beginn', '<=', $bis->endOfDay())->where('ende', '>=', $ab)->orderBy('beginn')->get() as $v) {
                $termine[] = new Termin('veranstaltung-'.$v->id, 'veranstaltung', (string) $v->bezeichnung, (string) $v->beginn, (string) $v->ende, $v->ort, (bool) $v->abgesagt,
                    $darf ? Anmeldeliste::getUrl(['veranstaltung' => $v->id]) : '');
            }
        }
        if (Versammlungsakte::canAccess()) {
            foreach (self::versammlungen($ab, $bis) as $v) {
                $termine[] = new Termin('versammlung-'.$v->id, 'versammlung', ucfirst(Versammlungen::ARTEN[$v->art] ?? (string) $v->art), $v->datum.' '.$v->beginn, null, $v->ort, false,
                    Versammlungsakte::getUrl(['versammlung' => $v->id]));
            }
        }
        if (Vorstandsmail::darf()) {
            foreach (DB::table('sitzung')->where('beginn', '<=', $bis->endOfDay())->where('beginn', '>=', $ab)->orderBy('beginn')->get() as $s) {
                $termine[] = new Termin('sitzung-'.$s->id, 'versammlung', 'Sitzung', substr((string) $s->beginn, 0, 19), null, $s->ort, $s->abgesagt_grund !== null,
                    Sitzungsakte::getUrl(['sitzung' => $s->id]));
            }
        }

        return $termine;
    }

    /** @return list<\stdClass> Versammlungen im Zeitraum */
    public static function versammlungen(CarbonImmutable $ab, CarbonImmutable $bis): array
    {
        return array_values(DB::table('versammlung')->whereBetween('datum', [$ab->toDateString(), $bis->toDateString()])->orderBy('datum')->orderBy('beginn')->get()->all());
    }
}
