<?php

declare(strict_types=1);

namespace App\Datenschutz;

use Illuminate\Support\Facades\DB;

/**
 * Welche Personen darf die angemeldete Person heute nicht sehen (Verarbeitungssperre, Fachkonzept 17.3)?
 *
 * Eine Stelle für alle Listen, Exporte, Suchen und Akten (22.12.2026): Listen über Personen lassen die Zeile weg;
 * Listen über Geld oder Sachen behalten sie, damit Summen und Bestände stimmen, und zeigen „gesperrte Person“.
 * Kasse und Datenschutz sehen alles, für sie sind die Listen hier leer. Je Anfrage einmal gelesen (scoped).
 */
final class GesperrtePersonen
{
    public const string PLATZHALTER = 'gesperrte Person';

    /** Felder einer Zeile, die eine Person auch ohne Namen erkennbar machen */
    private const string PERSOENLICH = '/iban|bic|e_?mail|anschrift|strasse|hausnummer|plz|telefon|geburt|kontoinhaber/i';

    /** @var array<int, list<string>>|null Partner-ID => Schreibweisen des Namens, längste zuerst */
    private ?array $namen = null;

    /** @var list<string>|null */
    private ?array $eindeutig = null;

    private ?int $gelesenFuer = null;

    /** @return list<int> Partner-IDs, die verborgen bleiben; leer, wenn die Person alles sehen darf */
    public function ids(): array
    {
        return array_keys($this->namen());
    }

    public function verborgen(mixed $partnerId): bool
    {
        return is_numeric($partnerId) && isset($this->namen()[(int) $partnerId]);
    }

    /** Name für die Anzeige: bei gesperrten Personen der Platzhalter */
    public function name(mixed $partnerId, ?string $name): ?string
    {
        return $this->verborgen($partnerId) ? self::PLATZHALTER : $name;
    }

    /**
     * Namen und E-Mail-Adressen, die nur gesperrte Personen tragen, für Texte ohne Verweis auf eine Person. Heißt auch eine
     * sichtbare Person so, bleibt der Name stehen: Er verrät dann nicht, wer gemeint ist, und ihre Einträge bleiben lesbar.
     *
     * @return list<string>
     */
    public function eindeutigeNamen(): array
    {
        $namen = array_values(array_unique(array_merge(...array_values($this->namen()))));
        if ($namen === [] || $this->eindeutig !== null) {
            return $this->eindeutig ?? [];
        }
        $ids = '{'.implode(',', $this->ids()).'}';
        $sichtbar = array_column(DB::select(
            "select x.name from (
                select unnest(array[concat_ws(' ', n.titel, n.vorname, n.namenszusatz, n.nachname), concat_ws(' ', n.titel, n.vorname, n.nachname, n.namenszusatz),
                                    concat_ws(' ', n.vorname, n.nachname), n.nachname || ', ' || n.vorname]) as name from personenname n where n.partner_id <> all(?::bigint[])
                union select o.name from organisationsname o where o.partner_id <> all(?::bigint[])
                union select z.adresse from email_adresse e join email_adresse_zustand z on z.email_adresse_id = e.id where e.partner_id <> all(?::bigint[])
             ) x where x.name in (select jsonb_array_elements_text(?::jsonb))", [$ids, $ids, $ids, json_encode($namen)]), 'name');
        $namen = array_values(array_diff($namen, $sichtbar));
        usort($namen, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return $this->eindeutig = $namen;
    }

    /**
     * Namen gesperrter Personen in einem Text ersetzen, etwa in Buchungstext, Dokumenttitel oder Protokoll. Mit $partnerId
     * jede Schreibweise dieser Person, ohne ihn die eindeutigen Namen aller.
     */
    public function maskieren(string $text, ?int $partnerId = null): string
    {
        $namen = $partnerId === null ? $this->eindeutigeNamen() : ($this->namen()[$partnerId] ?? []);

        return $namen === [] || $text === '' ? $text : str_ireplace($namen, self::PLATZHALTER, $text);
    }

    /**
     * Eine Zeile unkenntlich machen: Name überall ersetzt, Bankdaten und Kontaktdaten leer. Schlüssel und Beträge bleiben.
     *
     * @param  array<string, mixed>  $zeile
     * @return array<string, mixed>
     */
    public function zeileMaskieren(array $zeile, int $partnerId): array
    {
        foreach ($zeile as $feld => $wert) {
            // Wert für Wert, damit Schlüssel, Beträge und Datumsangaben bleiben, wie sie sind
            $zeile[$feld] = match (true) {
                is_string($wert) && preg_match(self::PERSOENLICH, (string) $feld) === 1 => null,
                is_string($wert) => $this->maskieren($wert, $partnerId),
                default => $wert,
            };
        }

        return $zeile;
    }

    /**
     * Namen gesperrter Personen in allen Texten einer Zeile ersetzen, auch wenn sie nicht über eine Partner-ID verbunden sind.
     *
     * @param  array<string, mixed>  $zeile
     * @return array<string, mixed>
     */
    public function texteMaskieren(array $zeile): array
    {
        return array_map(fn (mixed $wert): mixed => is_string($wert) ? $this->maskieren($wert) : $wert, $zeile);
    }

    /** Nach dem Sperren oder Aufheben neu lesen */
    public function vergessen(): void
    {
        $this->namen = null;
        $this->eindeutig = null;
    }

    /** @return array<int, list<string>> */
    private function namen(): array
    {
        $konto = auth()->id();
        if ($this->namen !== null && $this->gelesenFuer === $konto) {
            return $this->namen;
        }
        $this->eindeutig = null;
        $this->gelesenFuer = $konto === null ? null : (int) $konto;
        if (Verarbeitungssperren::sichtbar()) {
            return $this->namen = [];
        }
        $namen = [];
        // Alle Namen, auch frühere: Listen zu einem früheren Stichtag und alte Schreiben nennen den damaligen
        foreach (DB::select(
            "select vs.partner_id, x.name from partner_verarbeitungssperre vs
               left join lateral (
                    select unnest(array[concat_ws(' ', n.titel, n.vorname, n.namenszusatz, n.nachname), concat_ws(' ', n.titel, n.vorname, n.nachname, n.namenszusatz),
                                        concat_ws(' ', n.vorname, n.nachname), n.nachname || ', ' || n.vorname]) as name
                      from personenname n where n.partner_id = vs.partner_id
                    union all select unnest(array[concat_ws(' ', o.name, o.namenszusatz), o.name]) from organisationsname o where o.partner_id = vs.partner_id
                    union all select z.adresse from email_adresse e join email_adresse_zustand z on z.email_adresse_id = e.id where e.partner_id = vs.partner_id
               ) x on true
              where vs.umfang = 'alles' and vs.gueltig @> ?::date", [now()->toDateString()]) as $z) {
            $namen[(int) $z->partner_id] ??= [];
            if (is_string($z->name) && $z->name !== '') {
                $namen[(int) $z->partner_id][] = $z->name;
            }
        }
        foreach ($namen as $id => $liste) {
            $liste = array_values(array_unique($liste));
            usort($liste, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
            $namen[$id] = $liste;
        }

        return $this->namen = $namen;
    }
}
