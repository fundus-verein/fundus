<?php

declare(strict_types=1);

namespace App\Einrichtung;

use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;

/**
 * Der nächste Schritt bis zur Abnahme (E-38, E-40), in Worten und mit Namen: Wer muss jetzt was tun?
 *
 * Drei Schritte: ① einrichten, ② vorlegen (Administration), ③ abnehmen (Vorsitz oder Stellvertretung, mit einem
 * anderen Konto als dem, das vorgelegt hat). Die Abnahme-Seite, das Band „in Einrichtung“ und die Startseite
 * zeigen denselben Text, damit niemand raten muss (19.11.2026).
 */
final class Abnahmeschritt
{
    public const int EINRICHTEN = 1;

    public const int VORLEGEN = 2;

    public const int ABNEHMEN = 3;

    public function __construct(private readonly Betriebsphase $phase) {}

    /**
     * Der aktuelle Schritt; null außerhalb der Einrichtung.
     *
     * @param  bool|null  $aktuell  Entspricht der heutige Stand der Vorlage? null: nicht geprüft (das Band auf
     *                              jeder Seite erhebt den Stand nicht, das wäre zu teuer)
     * @return array{schritt: int, text: string, veraltet: bool, abgelehnt: ?string, wer: list<string>}|null
     */
    public function naechster(?bool $aktuell = null): ?array
    {
        if (! $this->phase->inEinrichtung()) {
            return null;
        }
        $vorlage = $this->phase->offeneVorlage();
        $abgelehnt = $vorlage === null ? $this->letzteAblehnung() : null;

        if ($vorlage !== null && $aktuell !== false) {
            $wer = $this->kontenMit([Recht::EinrichtungAbnehmen], ohne: (int) $vorlage->durch);

            return [
                'schritt' => self::ABNEHMEN,
                'text' => $wer === []
                    ? 'Vorgelegt. Es fehlt noch ein Konto mit Vorsitz oder Stellvertretung, das abnehmen kann. Bitte unter Benutzer anlegen und die Rolle geben.'
                    : 'Vorgelegt. Jetzt nimmt '.$this->aufzaehlen($wer).' mit dem eigenen Konto ab: anmelden, Verwaltung › Abnahme, „Abnehmen“.',
                'veraltet' => false,
                'abgelehnt' => null,
                'wer' => $wer,
            ];
        }

        // Vorlegen ist Sache der Administration (Rolle ohne Fachdaten); nur wenn es die nicht gibt, alle mit dem Recht
        $rechte = [Recht::VereinsparameterAendern, Recht::BenutzerVerwalten];
        $wer = $this->kontenMit($rechte, nurAdministration: true) ?: $this->kontenMit($rechte);
        $wen = $wer === [] ? 'die Administration' : $this->aufzaehlen($wer);
        $text = match (true) {
            $vorlage !== null => "Der Stand hat sich seit der Vorlage geändert. Jetzt legt {$wen} neu vor.",
            $abgelehnt !== null => "Die Abnahme wurde abgelehnt. Jetzt bessert {$wen} nach und legt neu vor.",
            default => "Jetzt richtet {$wen} alles ein (Einstellungen, Import, Konten mit Vorsitz oder Stellvertretung) und legt den Stand dann zur Abnahme vor.",
        };

        return [
            'schritt' => $vorlage !== null ? self::VORLEGEN : self::EINRICHTEN,
            'text' => $text,
            'veraltet' => $vorlage !== null,
            'abgelehnt' => $abgelehnt,
            'wer' => $wer,
        ];
    }

    /** Darf dieses Konto jetzt abnehmen? Für die Startseite: Es liegt eine Vorlage vor, die jemand anderes gemacht hat. */
    public function wartetAuf(int $userId): bool
    {
        if (! $this->phase->inEinrichtung()) {
            return false;
        }
        $vorlage = $this->phase->offeneVorlage();

        return $vorlage !== null && (int) $vorlage->durch !== $userId;
    }

    /** Grund der letzten Ablehnung, wenn danach noch nicht neu vorgelegt wurde. */
    private function letzteAblehnung(): ?string
    {
        $letzte = DB::selectOne(
            "select art, grundlage from betriebsphase where art in ('zur_abnahme_vorgelegt', 'abnahme_abgelehnt', 'zurueckgesetzt')
              order by id desc limit 1",
        );

        return $letzte !== null && $letzte->art === 'abnahme_abgelehnt' ? (string) $letzte->grundlage : null;
    }

    /**
     * Namen der nicht gesperrten Konten, die heute eines der Rechte haben.
     *
     * @param  list<Recht>  $rechte
     * @return list<string>
     */
    private function kontenMit(array $rechte, ?int $ohne = null, bool $nurAdministration = false): array
    {
        $heute = now()->toDateString();
        $administration = $nurAdministration ? 'and not (select r.fachdaten from rolle r where r.schluessel = z.rolle)' : '';

        return array_values(array_map(fn (\stdClass $z): string => (string) $z->name, DB::select(
            "select distinct u.name
               from users u
               join rolle_zuweisung z on z.user_id = u.id and z.status = ? and z.gueltig @> ?::date
               join rolle_recht rr on rr.rolle = z.rolle and rr.gueltig @> ?::date
              where rr.recht = any(?::text[]) {$administration}
                and (u.gesperrt_ab is null or u.gesperrt_ab > ?)
                and u.id <> ?
              order by u.name",
            ['aktiv', $heute, $heute, '{'.implode(',', array_map(fn (Recht $r): string => $r->value, $rechte)).'}', now(), $ohne ?? 0],
        )));
    }

    /** @param  non-empty-list<string>  $namen */
    private function aufzaehlen(array $namen): string
    {
        if (count($namen) === 1) {
            return $namen[0];
        }
        $letzter = array_pop($namen);

        return implode(', ', $namen).' oder '.$letzter;
    }
}
