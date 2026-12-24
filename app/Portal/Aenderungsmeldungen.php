<?php

declare(strict_types=1);

namespace App\Portal;

use App\Kommunikation\Systemnachricht;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bestätigung nach einer Änderung im Mitgliederportal (Fachkonzept 15.2, 11.2): Das Mitglied bekommt eine
 * E-Mail an seine (bisherige) Adresse, damit es merkt, wenn jemand anderes in seinem Konto etwas ändert. Die
 * Verwaltung bekommt dieselbe Meldung, wenn der Verein eine Adresse eingetragen hat (Vereinsparameter
 * `portal.aenderungen_melden_an`). Das Änderungsprotokoll (Quelle „Portal“) bleibt davon unberührt.
 *
 * Eine fehlgeschlagene Mail macht die Änderung nicht rückgängig: Sie ist gültig und steht im Protokoll.
 * Der Fehler wird gemeldet (report), das Portal antwortet trotzdem.
 */
final class Aenderungsmeldungen
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * @param  list<string>  $einzelheiten  eine Zeile je Angabe, z. B. „Neue Anschrift: Hauptstraße 5, 68159 Mannheim“
     * @param  list<string>  $zusaetzlichAn  weitere Empfänger für das Mitglied, z. B. die alte E-Mail-Adresse
     * @param  bool  $verwaltung  auch der Verwaltung melden; beim Kennwort nicht, das geht nur das Mitglied an
     */
    public function melden(int $partnerId, string $was, array $einzelheiten, array $zusaetzlichAn = [], bool $verwaltung = true): void
    {
        $heute = now()->toDateString();
        $name = $this->name($partnerId);

        $mitglied = array_values(array_unique(array_map(Str::lower(...), array_filter([$this->aktuelleAdresse($partnerId), ...$zusaetzlichAn]))));
        foreach ($mitglied as $adresse) {
            $this->senden($adresse, "{$was} im Mitgliederportal", [
                'name' => $name, 'was' => $was, 'einzelheiten' => $einzelheiten, 'fuerVerwaltung' => false,
            ], $partnerId);
        }

        $adresse = $verwaltung ? trim((string) $this->parameter->wert('portal.aenderungen_melden_an', $heute)) : '';
        if ($adresse !== '') {
            $this->senden($adresse, "Portal: {$was} von {$name}", [
                'name' => $name, 'was' => $was, 'einzelheiten' => $einzelheiten, 'fuerVerwaltung' => true,
            ]);
        }
    }

    /**
     * Alle Adressen, unter denen das Mitglied heute erreichbar ist: jede zustellbare an der Person und die des Portalkontos.
     * Vor einer Änderung der Adresse abfragen und an melden() geben, damit jede bisherige Adresse davon erfährt (N-02).
     *
     * @return list<string>
     */
    public function bisherigeAdressen(int $partnerId): array
    {
        $adressen = [
            ...array_column(DB::select('select e.adresse from partner_email(?, ?::date) e where e.zustellbar order by e.rang', [$partnerId, now()->toDateString()]), 'adresse'),
            ...DB::table('users as u')->join('benutzer_partner as b', 'b.user_id', '=', 'u.id')->where('b.partner_id', $partnerId)
                ->whereRaw('b.gueltig @> current_date')->where('b.zweitkonto', false)->pluck('u.email')->all(),
        ];

        return array_values(array_unique(array_map(fn (mixed $a): string => Str::lower((string) $a), $adressen)));
    }

    /** @param  array<string, mixed>  $daten */
    private function senden(string $an, string $betreff, array $daten, ?int $partnerId = null): void
    {
        // Nur die Mail an das Mitglied steht in seinem Verlauf, nicht die Meldung an die Verwaltung
        app(Systemnachricht::class)->senden($an, $betreff, 'portal.mail.aenderung', $daten, $partnerId);
    }

    private function aktuelleAdresse(int $partnerId): ?string
    {
        $adresse = DB::scalar('select e.adresse from partner_email(?, ?::date) e where e.rang = 1 and e.zustellbar', [$partnerId, now()->toDateString()]);

        return $adresse === null ? null : (string) $adresse;
    }

    private function name(int $partnerId): string
    {
        // Auch Familien und Organisationen haben einen Namen (E-39), nicht nur Personen
        $name = DB::scalar('select anzeigename from partner_name_am(?, current_date)', [$partnerId]);

        return is_string($name) ? $name : 'Mitglied';
    }
}
