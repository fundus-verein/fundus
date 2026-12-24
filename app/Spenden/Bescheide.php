<?php

declare(strict_types=1);

namespace App\Spenden;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Freistellungsbescheide und Feststellungen nach § 60a AO (Fachkonzept 9.2, I39). */
final class Bescheide
{
    /** @var array<string, string> */
    public const array ARTEN = ['freistellung' => 'Freistellungsbescheid', 'feststellung_60a' => 'Feststellung nach § 60a AO'];

    public const string VERANLAGUNG_FALSCH = 'Bitte ein Jahr oder mehrere angeben, z. B. „2025“ oder „2023 bis 2025“, nicht nach dem Jahr des Bescheids.';

    /**
     * Der Zeitraum steht wörtlich auf jeder Zuwendungsbestätigung, und der Bescheid lässt sich danach nicht mehr ändern.
     * Darum nimmt das Feld nur Jahreszahlen an (Audit 22.12.2026, N9: es ging auch eine Steuernummer).
     */
    public static function istVeranlagung(string $text, ?string $bescheidVom = null): bool
    {
        if (preg_match('/^((?:19|20)\d{2})(?:\s*(?:bis|-|–)\s*((?:19|20)\d{2}))?$/u', trim($text), $t) !== 1) {
            return false;
        }
        $letztes = (int) ($t[2] ?? $t[1]);

        return $letztes >= (int) $t[1] && (blank($bescheidVom) || $letztes <= (int) substr((string) $bescheidVom, 0, 4));
    }

    public function __construct(private readonly Vereinsparameter $parameter) {}

    public function erfassen(string $art, string $finanzamt, string $steuernummer, string $vom, ?string $veranlagung, string $zwecke, ?string $anzeigeAm): int
    {
        if ($art === 'freistellung' && blank($veranlagung)) {
            throw new \DomainException('Beim Freistellungsbescheid bitte den letzten Veranlagungszeitraum angeben.');
        }
        if ($art === 'freistellung' && ! self::istVeranlagung((string) $veranlagung, $vom)) {
            throw new \DomainException(self::VERANLAGUNG_FALSCH);
        }

        return DB::transaction(function () use ($art, $finanzamt, $steuernummer, $vom, $veranlagung, $zwecke, $anzeigeAm): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Bescheid des Finanzamts erfassen');

            return (int) DB::table('freistellungsbescheid')->insertGetId(['art' => $art, 'finanzamt' => trim($finanzamt), 'steuernummer' => trim($steuernummer), 'bescheid_vom' => $vom,
                'veranlagung' => $art === 'freistellung' ? trim((string) $veranlagung) : null, 'zwecke' => trim($zwecke), 'anzeige_am' => $anzeigeAm, 'angelegt_von' => Auth::id()]);
        });
    }

    /** Der jüngste am Tag gültige Bescheid, mit gueltig_bis */
    public function am(string $tag): ?\stdClass
    {
        return DB::selectOne('select b.*, bescheid_gueltig_bis(b.art, b.bescheid_vom)::text as gueltig_bis from freistellungsbescheid b
                               where b.bescheid_vom <= ?::date and bescheid_gueltig_bis(b.art, b.bescheid_vom) >= ?::date order by b.bescheid_vom desc, b.id desc limit 1', [$tag, $tag]);
    }

    /** Wiedervorlage vor Ablauf: 1, wenn der letzte Bescheid bald abläuft oder abgelaufen ist (und es überhaupt einen gibt) */
    public function laeuftAb(string $heute): int
    {
        $letzter = DB::scalar('select max(bescheid_gueltig_bis(art, bescheid_vom))::text from freistellungsbescheid');
        $grenze = date('Y-m-d', (int) strtotime($heute.' +'.(int) $this->parameter->wert('spenden.bescheid_vorlauf_monate', $heute).' months'));

        return is_string($letzter) && $letzter <= $grenze ? 1 : 0;
    }

    /** @return list<\stdClass> */
    public function liste(): array
    {
        return array_values(DB::select('select b.*, bescheid_gueltig_bis(b.art, b.bescheid_vom)::text as gueltig_bis from freistellungsbescheid b order by b.bescheid_vom desc, b.id desc'));
    }
}
