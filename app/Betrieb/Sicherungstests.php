<?php

declare(strict_types=1);

namespace App\Betrieb;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Wiederherstellungstest (18.2) und Ausfalltest ohne den Betreiber (18.6) als Nachweis. */
final class Sicherungstests
{
    /** @var array<string, string> */
    public const array ARTEN = ['wiederherstellung' => 'Wiederherstellungstest', 'ausfall' => 'Ausfalltest (ohne den Betreiber)'];

    /** @var array<string, string> */
    public const array ERGEBNISSE = ['bestanden' => 'bestanden', 'mit Mängeln' => 'mit Mängeln', 'gescheitert' => 'gescheitert'];

    public function __construct(private readonly Vereinsparameter $parameter) {}

    public function erfassen(string $art, string $am, string $ergebnis, string $beteiligt, ?string $bemerkung): void
    {
        if ($am > now()->toDateString()) {
            throw new \DomainException('Ein Test lässt sich nicht vorab erfassen.');
        }
        if ($ergebnis !== 'bestanden' && blank($bemerkung)) {
            throw new \DomainException('Bitte beschreiben, was nicht geklappt hat.');
        }
        DB::transaction(function () use ($art, $am, $ergebnis, $beteiligt, $bemerkung): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, self::ARTEN[$art].' erfassen');
            DB::table('sicherung_test')->insert(['art' => $art, 'am' => $am, 'ergebnis' => $ergebnis, 'beteiligt' => trim($beteiligt), 'bemerkung' => blank($bemerkung) ? null : trim((string) $bemerkung), 'erfasst_von' => Auth::id()]);
        });
    }

    /** @return list<\stdClass> */
    public function liste(): array
    {
        return array_values(DB::table('sicherung_test as t')->join('users as u', 'u.id', '=', 't.erfasst_von')->orderByDesc('t.am')->orderByDesc('t.id')->limit(20)->get(['t.*', 'u.name'])->all());
    }

    /** Letzter Test, der nicht gescheitert ist */
    public function letzter(string $art): ?string
    {
        $am = DB::table('sicherung_test')->where('art', $art)->where('ergebnis', '<>', 'gescheitert')->max('am');

        return $am === null ? null : (string) $am;
    }

    public function ueberfaellig(string $art): bool
    {
        $monate = (int) $this->parameter->wert($art === 'ausfall' ? 'betrieb.ausfalltest_monate' : 'betrieb.wiederherstellungstest_monate', now()->toDateString());
        $letzter = $this->letzter($art);

        return $monate > 0 && ($letzter === null || CarbonImmutable::parse($letzter)->addMonths($monate)->toDateString() < now()->toDateString());
    }
}
