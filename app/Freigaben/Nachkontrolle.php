<?php

declare(strict_types=1);

namespace App\Freigaben;

use App\Kommunikation\Systemnachricht;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use App\Zugang\Rolleninhaber;
use Illuminate\Support\Facades\DB;

/**
 * Nachkontrolle statt Zweitfreigabe (Fachkonzept 4.2, I64).
 *
 * Ist eine Vier-Augen-Freigabe abgeschaltet, kennzeichnen die Dienste den Vorgang als „ohne Zweitfreigabe“.
 * Diese Klasse sorgt dafür, dass trotzdem eine zweite Person davon erfährt:
 *
 *  - {@see offen()} und {@see alle()} lesen die Sicht `nachkontrolle` (alle so gekennzeichneten Vorgänge).
 *  - {@see melden()} schickt neue Vorgänge an den Empfänger aus dem Vereinsparameter
 *    `freigabe.nachkontrolle_empfaenger` (Vorsitz, Kassenprüfung oder Vorstand) und vermerkt die Meldung in
 *    `nachkontrolle_ereignis`. Ist die ausführende Person selbst Empfänger, geht die Meldung an die
 *    Stellvertretung; sie bekommt nie ihre eigene Meldung. Der Zeitplan ruft das alle zehn Minuten auf.
 *
 * Eine Meldung, die an keinen Empfänger zugestellt werden konnte, bleibt offen und wird beim nächsten Lauf
 * wieder versucht. Die Liste im Kassenbuch zeigt alle Vorgänge, gemeldet oder nicht.
 */
final class Nachkontrolle
{
    /** Bezeichnungen der Vorgangsarten in Liste und Mail */
    public const ARTEN = [
        'rollenvergabe' => 'Rollenvergabe',
        'eigenbeleg' => 'Eigenbeleg',
        'finanzielle_parameter' => 'Finanzieller Vereinsparameter',
        'beitragssaetze' => 'Beitragssätze',
        'bankverbindung_verein' => 'Bankverbindung des Vereins',
        'lastschriftlauf' => 'Lastschriftlauf',
        'ausbuchung' => 'Ausbuchung',
        'auszahlung' => 'Auszahlung von Fördermitteln',
        'auslagen' => 'Auslagenerstattung',
        'portal_bankverbindung' => 'Bankverbindung aus dem Portal',
        'rechtematrix' => 'Rechte einer Rolle',
        'jahresabschluss' => 'Abschluss des Geschäftsjahres',
        'massenloeschung' => 'Massenlöschung',
    ];

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Rolleninhaber $inhaber,
    ) {}

    /**
     * Alle Vorgänge ohne Zweitfreigabe, neueste zuerst, mit Name der ausführenden Person und Meldestand.
     *
     * @return list<\stdClass>
     */
    public function alle(?string $von = null, ?string $bis = null): array
    {
        return array_values(DB::select(
            'select n.art, n.vorgang_id, n.ausgeloest_von, n.ausgeloest_am, n.eckdaten,
                    u.name as ausgeloest_von_name, m.gemeldet_am, m.empfaenger
               from nachkontrolle n
               left join users u on u.id = n.ausgeloest_von
               left join nachkontrolle_ereignis m on m.art = n.art and m.vorgang_id = n.vorgang_id
              where (?::date is null or n.ausgeloest_am >= ?::date)
                and (?::date is null or n.ausgeloest_am < ?::date + 1)
              order by n.ausgeloest_am desc, n.art, n.vorgang_id desc',
            [$von, $von, $bis, $bis],
        ));
    }

    /**
     * Vorgänge, die noch niemandem gemeldet wurden, älteste zuerst.
     *
     * @return list<\stdClass>
     */
    public function offen(): array
    {
        return array_values(DB::select(
            'select n.art, n.vorgang_id, n.ausgeloest_von, n.ausgeloest_am, n.eckdaten, u.name as ausgeloest_von_name
               from nachkontrolle n
               left join users u on u.id = n.ausgeloest_von
              where not exists (select 1 from nachkontrolle_ereignis m where m.art = n.art and m.vorgang_id = n.vorgang_id)
              order by n.ausgeloest_am, n.art, n.vorgang_id',
        ));
    }

    /** @return int Anzahl der gemeldeten Vorgänge */
    public function melden(): int
    {
        $gemeldet = 0;
        foreach ($this->offen() as $vorgang) {
            $stichtag = date('Y-m-d', (int) strtotime((string) $vorgang->ausgeloest_am));
            $konten = $this->empfaenger($vorgang->ausgeloest_von === null ? null : (int) $vorgang->ausgeloest_von, $stichtag);
            if ($konten === []) {
                continue;
            }

            $zugestellt = [];
            foreach ($konten as $konto) {
                if ($this->senden($konto, $vorgang)) {
                    $zugestellt[] = $konto->name.' <'.$konto->email.'>';
                }
            }
            if ($zugestellt === []) {
                continue;
            }

            DB::transaction(function () use ($vorgang, $zugestellt): void {
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Nachkontrolle gemeldet: '.(self::ARTEN[$vorgang->art] ?? $vorgang->art),
                    bezug: "nachkontrolle:{$vorgang->art}:{$vorgang->vorgang_id}");
                DB::table('nachkontrolle_ereignis')->insert([
                    'art' => $vorgang->art, 'vorgang_id' => $vorgang->vorgang_id, 'empfaenger' => implode(', ', $zugestellt),
                ]);
            });
            $gemeldet++;
        }

        return $gemeldet;
    }

    /**
     * Empfänger nach dem Vereinsparameter zum Zeitpunkt des Vorgangs. Die ausführende Person bekommt nie ihre
     * eigene Meldung; bleibt dann niemand übrig, geht sie an die Stellvertretung (I64).
     *
     * @return list<object{id: int, name: string, email: string}>
     */
    public function empfaenger(?int $ausloeser, string $stichtag): array
    {
        $name = (string) $this->parameter->wert('freigabe.nachkontrolle_empfaenger', $stichtag);
        $konten = self::ohne($this->inhaber->konten(Rolleninhaber::rollen([$name]), $stichtag), $ausloeser);
        if ($konten === []) {
            $konten = self::ohne($this->inhaber->konten([Rolle::StellvVorsitz], $stichtag), $ausloeser);
        }

        return $konten;
    }

    /**
     * @param  list<object{id: int, name: string, email: string}>  $konten
     * @return list<object{id: int, name: string, email: string}>
     */
    private static function ohne(array $konten, ?int $ausloeser): array
    {
        return array_values(array_filter($konten, fn (object $k): bool => $k->id !== $ausloeser));
    }

    /** @param object{id: int, name: string, email: string} $konto */
    private function senden(object $konto, \stdClass $vorgang): bool
    {
        $heute = now()->toDateString();
        $art = self::ARTEN[$vorgang->art] ?? $vorgang->art;

        // Sofort statt Warteschlange: Festgehalten wird nur, wer die Meldung wirklich bekommen hat
        return app(Systemnachricht::class)->sofort($konto->email, "Nachkontrolle: {$art} ohne Zweitfreigabe", 'mail.nachkontrolle', [
            'name' => $konto->name, 'art' => $art, 'eckdaten' => (string) $vorgang->eckdaten,
            'wer' => $vorgang->ausgeloest_von_name ?? 'das Mitglied selbst im Portal',
            'wann' => date('d.m.Y H:i', (int) strtotime((string) $vorgang->ausgeloest_am)),
        ]);
    }
}
