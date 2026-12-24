<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;

/**
 * Gespeicherte Filter (Fachkonzept 6.4): „Alle ermäßigten Mitglieder in Mannheim“. Einziger Weg, auf
 * dem sie geschrieben werden.
 *
 *   vereinsweit  sehen alle mit der Liste; anlegen und ändern mit „Freie Merkmale und Gruppen definieren“;
 *                nur diese taugen als Regel einer Gruppe
 *   persönlich   (besitzer_id) sieht und ändert nur die Person, die ihn gespeichert hat; kein eigenes Recht
 * Eine Änderung gilt ab einem Datum, damit eine
 * regelbasierte Gruppe für frühere Stichtage mit der damaligen Regel rechnet.
 */
final class GespeicherteFilter extends AnkerMitZustand
{
    /** Listen, für die es gespeicherte Filter gibt (CHECK in der Migration) */
    public const string MITGLIEDER = 'mitglieder';

    protected function anker(): string
    {
        return 'gespeicherter_filter';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'beschreibung', 'definition'];
    }

    protected function bezeichnung(): string
    {
        return 'Gespeicherter Filter';
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return int die ID des Filters
     */
    public function anlegen(string $bezeichnung, array $definition, string $ab, ?string $beschreibung = null, ?int $besitzerId = null): int
    {
        $this->bezeichnungFrei($bezeichnung, $ab, null, $besitzerId);
        $this->merkmalFuerAlle($definition, $ab, $besitzerId);

        return $this->neu(['liste' => self::MITGLIEDER, 'besitzer_id' => $besitzerId], $ab, [
            'bezeichnung' => self::pflicht($bezeichnung),
            'beschreibung' => self::text($beschreibung),
            'definition' => self::json($definition),
        ]);
    }

    /** @param  array<string, mixed>  $definition */
    public function aendern(int $id, string $ab, string $bezeichnung, array $definition, ?string $beschreibung, ?string $kommentar = null): void
    {
        $this->bezeichnungFrei($bezeichnung, $ab, $id, $this->besitzer($id));
        $this->merkmalFuerAlle($definition, $ab, $this->besitzer($id));
        $this->fortschreiben($id, $ab, [
            'bezeichnung' => self::pflicht($bezeichnung),
            'beschreibung' => self::text($beschreibung),
            'definition' => self::json($definition),
        ], Folgezustaende::Erhalten, $kommentar); // spätere Fassungen bleiben; der Dialog fragt nicht nach
    }

    /** Ab einem Datum nicht mehr anbieten. Nicht, solange eine regelbasierte Gruppe ihn nutzt. */
    public function loeschen(int $id, string $ab, ?string $kommentar = null): void
    {
        $gruppe = DB::selectOne(
            "select bezeichnung from gruppe_zustand where filter_id = ? and art = 'regelbasiert'
                and (upper_inf(gueltig) or upper(gueltig) > ?::date) order by lower(gueltig) desc limit 1",
            [$id, $ab],
        );
        if ($gruppe !== null) {
            throw new \DomainException("Die Gruppe „{$gruppe->bezeichnung}“ rechnet mit diesem Filter. Erst die Gruppe auflösen oder ihr eine andere Regel geben.");
        }
        $this->beenden($id, $ab, $kommentar);
    }

    /**
     * Definition, die am Stichtag gilt (null = Filter gilt an dem Tag nicht).
     *
     * @return array<string, mixed>|null
     */
    public function definitionAm(int $id, string $stichtag): ?array
    {
        $z = $this->am($id, $stichtag);
        if ($z === null) {
            return null;
        }
        $definition = json_decode((string) $z->definition, true);

        // jsonb ordnet Schlüssel um; pruefen() bringt sie wieder in die feste Reihenfolge
        return is_array($definition) ? Mitgliederfilter::pruefen($definition) : [];
    }

    /**
     * Gespeicherte Filter, die am Stichtag gelten, für Auswahllisten: die vereinsweiten und, wenn
     * eine Person genannt ist, ihre persönlichen (gekennzeichnet).
     *
     * @param  bool  $vereinsweit  false = nur die persönlichen der Person
     * @return array<int, string>
     */
    public function auswahl(string $stichtag, ?int $persoenlichFuer = null, bool $vereinsweit = true): array
    {
        return collect($this->gueltigAm($stichtag))
            ->filter(fn (\stdClass $f): bool => ($vereinsweit && $f->besitzer_id === null)
                || ($persoenlichFuer !== null && (int) $f->besitzer_id === $persoenlichFuer))
            ->sortBy(fn (\stdClass $f): string => ($f->besitzer_id === null ? '1' : '0').$f->bezeichnung)
            ->mapWithKeys(fn (\stdClass $f): array => [(int) $f->id => $f->bezeichnung.($f->besitzer_id === null ? '' : ' (persönlich)')])->all();
    }

    /** Besitzer eines persönlichen Filters, null = vereinsweit */
    public function besitzer(int $id): ?int
    {
        $b = DB::table('gespeicherter_filter')->where('id', $id)->value('besitzer_id');

        return $b === null ? null : (int) $b;
    }

    /** Darf die Person den Filter anwenden (vereinsweit oder ihr eigener)? */
    public function darfAnwenden(int $id, int $userId): bool
    {
        $b = $this->besitzer($id);

        return $b === null || $b === $userId;
    }

    /** @param  array<string, mixed>  $definition */
    private static function json(array $definition): string
    {
        $sauber = Mitgliederfilter::pruefen($definition);

        // Ein leerer Filter (alle Mitglieder) ist ein leeres Objekt, kein leeres Array (CHECK jsonb_typeof)
        return $sauber === [] ? '{}' : json_encode($sauber, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * Vereinsweite Filter nur mit Merkmalen, die alle mit der Mitgliederliste sehen (sonst verriete
     * eine regelbasierte Gruppe ein geschütztes Merkmal). Auch als Trigger filter_merkmal_fuer_alle.
     *
     * @param  array<string, mixed>  $definition
     */
    private function merkmalFuerAlle(array $definition, string $ab, ?int $besitzerId): void
    {
        $merkmal = Mitgliederfilter::merkmalId($definition);
        if ($besitzerId !== null || $merkmal === null) {
            return;
        }
        $verboten = DB::table('merkmalsdefinition_zustand')->where('merkmalsdefinition_id', $merkmal)
            ->whereRaw('gueltig && daterange(?::date, null)', [$ab])->where('recht_sehen', '<>', Recht::MitgliederSehen->value)->exists();
        if ($verboten) {
            throw new \DomainException('Ein vereinsweiter Filter nutzt nur Merkmale, die alle mit der Mitgliederliste sehen. Als persönlichen Filter speichern geht.');
        }
    }

    /** Bezeichnung je Besitzer eindeutig (vereinsweit zählt als ein Besitzer) */
    private function bezeichnungFrei(string $bezeichnung, string $ab, ?int $eigene, ?int $besitzerId): void
    {
        $andere = DB::table('gespeicherter_filter as f')->join('gespeicherter_filter_zustand as z', 'z.gespeicherter_filter_id', '=', 'f.id')
            ->where('z.bezeichnung', trim($bezeichnung))->whereRaw('z.gueltig @> ?::date', [$ab])
            ->when($besitzerId === null, fn ($q) => $q->whereNull('f.besitzer_id'), fn ($q) => $q->where('f.besitzer_id', $besitzerId))
            ->when($eigene !== null, fn ($q) => $q->where('f.id', '<>', $eigene))
            ->exists();
        if ($andere) {
            throw new \DomainException('Einen '.($besitzerId === null ? '' : 'persönlichen ').'Filter „'.trim($bezeichnung).'“ gibt es schon.');
        }
    }

    private static function pflicht(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            throw new \DomainException('Der Filter braucht eine Bezeichnung.');
        }

        return $text;
    }

    private static function text(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
