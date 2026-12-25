<?php

declare(strict_types=1);

namespace App\Schnittstellen;

use App\Protokoll\Zugriffe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Zugänge fremder Anwendungen mit Sicherheitstoken (Fachkonzept 13.3; 2.12.2026).
 *
 * Das Token ist 256 Bit Zufall mit dem Präfix `fundus_`, damit man es in Logs und Konfigurationsdateien erkennt.
 * Gespeichert ist es zweimal: verschlüsselt mit dem APP_KEY, damit die Verwaltung es jederzeit wieder anzeigen kann
 * (2.12.2026), und als SHA-256 zum Nachschlagen beim Aufruf. Ein SHA-256 ohne
 * Salz genügt, weil das Token reiner Zufall ist und sich nicht erraten lässt.
 *
 * Jedes Anzeigen steht im Zugriffsprotokoll; Anlegen, Ersetzen und Sperren im Änderungsprotokoll (ohne das Token).
 */
final class Schnittstellen
{
    public const string PRAEFIX = 'fundus_';

    /** @var array<string, string> */
    public const array ZWECK = ['foerderantraege' => 'Bewilligte Förderanträge einreichen'];

    /** Wie lange das vorige Token nach dem Ersetzen noch gilt, wenn nichts anderes gewählt ist */
    public const int UEBERGANG_TAGE = 7;

    /**
     * @param  list<string>  $erlaubteAdressen  IP-Adressen oder Netze (CIDR); leer = jede Adresse
     * @return int die ID
     */
    public function anlegen(string $bezeichnung, string $zweck = 'foerderantraege', array $erlaubteAdressen = []): int
    {
        if (trim($bezeichnung) === '') {
            throw new \DomainException('Bitte einen Namen angeben, z. B. „Förderideen-Plattform“.');
        }
        if (! array_key_exists($zweck, self::ZWECK)) {
            throw new \InvalidArgumentException("Unbekannter Zweck: {$zweck}");
        }
        $token = self::neuesToken();
        $adressen = self::adressen($erlaubteAdressen);

        return DB::transaction(function () use ($bezeichnung, $zweck, $adressen, $token): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Schnittstelle anlegen: '.trim($bezeichnung));

            return (int) DB::selectOne(
                'insert into schnittstelle (bezeichnung, zweck, token, token_hash, erlaubte_adressen) values (?, ?, ?, ?, ?::cidr[]) returning id',
                [trim($bezeichnung), $zweck, Crypt::encryptString($token), hash('sha256', $token), $adressen],
            )->id;
        });
    }

    /** Das Token im Klartext, zum Kopieren in die fremde Anwendung. Jedes Anzeigen steht im Zugriffsprotokoll. */
    public function token(int $id): string
    {
        $s = $this->lesen($id);
        Zugriffe::ansicht(Auth::id() === null ? null : (int) Auth::id(), 'Sicherheitstoken der Schnittstelle „'.$s->bezeichnung.'“');

        return Crypt::decryptString((string) $s->token);
    }

    /**
     * Ein neues Token erzeugen. Das bisherige gilt noch $uebergangTage Tage (0 = sofort ungültig, z. B. wenn es
     * in falsche Hände geraten ist).
     */
    public function ersetzen(int $id, int $uebergangTage = self::UEBERGANG_TAGE): void
    {
        if ($uebergangTage < 0 || $uebergangTage > 90) {
            throw new \DomainException('Die Übergangszeit liegt zwischen 0 und 90 Tagen.');
        }
        $token = self::neuesToken();
        DB::transaction(function () use ($id, $uebergangTage, $token): void {
            $s = $this->lesen($id, sperren: true);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Sicherheitstoken ersetzen: '.$s->bezeichnung,
                kommentar: $uebergangTage === 0 ? 'Das bisherige Token gilt ab sofort nicht mehr.' : "Das bisherige Token gilt noch {$uebergangTage} Tage.");
            DB::table('schnittstelle')->where('id', $id)->update([
                'token' => Crypt::encryptString($token),
                'token_hash' => hash('sha256', $token),
                'vorheriges_hash' => $uebergangTage === 0 ? null : $s->token_hash,
                'vorheriges_bis' => $uebergangTage === 0 ? null : now()->addDays($uebergangTage),
            ]);
        });
    }

    /** @param  list<string>  $erlaubteAdressen */
    public function adressenAendern(int $id, array $erlaubteAdressen): void
    {
        $wert = self::adressen($erlaubteAdressen);
        DB::transaction(function () use ($id, $wert): void {
            $s = $this->lesen($id, sperren: true);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Erlaubte Adressen ändern: '.$s->bezeichnung);
            DB::update('update schnittstelle set erlaubte_adressen = ?::cidr[] where id = ?', [$wert, $id]);
        });
    }

    public function sperren(int $id, string $grund): void
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        DB::transaction(function () use ($id, $grund): void {
            $s = $this->lesen($id, sperren: true);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Schnittstelle sperren: '.$s->bezeichnung, kommentar: trim($grund));
            DB::table('schnittstelle')->where('id', $id)->update(['gesperrt_am' => now(), 'vorheriges_hash' => null, 'vorheriges_bis' => null]);
        });
    }

    public function entsperren(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $s = $this->lesen($id, sperren: true);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Schnittstelle entsperren: '.$s->bezeichnung);
            DB::table('schnittstelle')->where('id', $id)->update(['gesperrt_am' => null]);
        });
    }

    /**
     * Zum Token eines Aufrufs die Schnittstelle finden: aktuelles Token oder das vorige in seiner Übergangszeit.
     * Gesperrte Schnittstellen und Aufrufe von nicht erlaubten Adressen ergeben einen Fehler.
     *
     * @throws Zugriffsfehler
     */
    public function pruefen(?string $token, string $ip): \stdClass
    {
        if ($token === null || ! str_starts_with($token, self::PRAEFIX) || strlen($token) > 200) {
            throw new Zugriffsfehler(401, 'Es fehlt ein gültiges Sicherheitstoken (Kopfzeile „Authorization: Bearer fundus_…“).');
        }
        $hash = hash('sha256', $token);
        $s = DB::selectOne(
            'select id, bezeichnung, zweck, gesperrt_am, erlaubte_adressen is null or cardinality(erlaubte_adressen) = 0 or ?::inet <<= any (erlaubte_adressen) as adresse_erlaubt
               from schnittstelle where token_hash = ? or (vorheriges_hash = ? and vorheriges_bis > ?)',
            [self::gueltigeIp($ip), $hash, $hash, now()],
        );
        if (! $s instanceof \stdClass) {
            throw new Zugriffsfehler(401, 'Das Sicherheitstoken ist unbekannt oder abgelaufen.');
        }
        if ($s->gesperrt_am !== null) {
            throw new Zugriffsfehler(403, 'Diese Schnittstelle ist gesperrt.');
        }
        if (! $s->adresse_erlaubt) {
            throw new Zugriffsfehler(403, 'Aufrufe von dieser Adresse sind nicht erlaubt.');
        }

        return $s;
    }

    /** „Zuletzt benutzt“ fortschreiben; steht bewusst nicht im Änderungsprotokoll (Rauschen, siehe Migration). */
    public function benutzt(int $id, string $ip): void
    {
        DB::update('update schnittstelle set zuletzt_am = now(), zuletzt_ip = ?::inet where id = ?', [self::gueltigeIp($ip), $id]);
    }

    /** @return list<\stdClass> für die Liste in der Verwaltung, ohne Token */
    public function liste(): array
    {
        return array_values(DB::select(
            "select id, bezeichnung, zweck, gesperrt_am, zuletzt_am, host(zuletzt_ip) as zuletzt_ip, vorheriges_bis,
                    coalesce(array_to_string(erlaubte_adressen, ', '), '') as erlaubte_adressen,
                    (select count(*) from formulareingang e where e.schnittstelle_id = s.id) as eingaenge
               from schnittstelle s order by bezeichnung",
        ));
    }

    private function lesen(int $id, bool $sperren = false): \stdClass
    {
        $s = DB::table('schnittstelle')->where('id', $id)->when($sperren, fn ($query) => $query->lockForUpdate())->first();

        return $s instanceof \stdClass ? $s : throw new \DomainException('Diese Schnittstelle gibt es nicht.');
    }

    private static function neuesToken(): string
    {
        return self::PRAEFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /**
     * Adressen als Postgres-Array-Literal, jede vorher geprüft.
     *
     * @param  list<string>  $adressen
     */
    private static function adressen(array $adressen): ?string
    {
        $adressen = array_values(array_filter(array_map(trim(...), $adressen), fn (string $a): bool => $a !== ''));
        foreach ($adressen as $a) {
            [$ip, $maske] = array_pad(explode('/', $a, 2), 2, null);
            $v6 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
            if (filter_var($ip, FILTER_VALIDATE_IP) === false
                || ($maske !== null && (! ctype_digit($maske) || (int) $maske > ($v6 ? 128 : 32)))) {
                throw new \DomainException("„{$a}“ ist keine IP-Adresse und kein Netz (z. B. 203.0.113.5 oder 203.0.113.0/24).");
            }
        }
        if ($adressen === []) {
            return null;
        }
        try {
            // Postgres prüft „Host-Bits gesetzt“ (203.0.113.5/24) selbst; die Meldung soll verständlich sein
            DB::select('select ?::cidr[]', ['{'.implode(',', $adressen).'}']);
        } catch (QueryException) {
            throw new \DomainException('Ein Netz ist falsch angegeben: Bei „/24“ muss die letzte Zahl 0 sein (z. B. 203.0.113.0/24).');
        }

        return '{'.implode(',', $adressen).'}';
    }

    private static function gueltigeIp(string $ip): string
    {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
    }
}
