<?php

declare(strict_types=1);

namespace App\Adressen;

use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use Illuminate\Support\Facades\DB;

/**
 * „Str.“ in Anschriften ausschreiben, für alle betroffenen Anschriften mit einem Knopf (20.11.2026).
 *
 * Im Altbestand stehen „Hauptstr. 5“ und „Mannheimer Str.“ neben „Hauptstraße“. Für Briefe und für den Abgleich
 * mit dem Adressverzeichnis (18.7) ist die ausgeschriebene Form besser. Das braucht kein Verzeichnis:
 *   - „str.“ direkt nach einem Buchstaben wird „straße“ (Hauptstr. → Hauptstraße)
 *   - „Str.“ oder „str.“ als eigenes Wort oder nach Bindestrich wird „Straße“ (Mannheimer Str. → Mannheimer Straße,
 *     Konrad-Adenauer-Str. → Konrad-Adenauer-Straße)
 * Jede Anschrift wird als Korrektur berichtigt (Gültigkeit bleibt, alter Wert steht im Änderungsprotokoll, G10),
 * genau wie eine Übernahme aus dem Adressabgleich. Ein Umzug entsteht dabei nie.
 */
final class Strassenschreibweise
{
    public const string BEGRUENDUNG = 'Abkürzung „Str.“ ausgeschrieben';

    public function __construct(private readonly Partnerverwaltung $verwaltung) {}

    public static function ausschreiben(string $strasse): string
    {
        // Ende der Abkürzung: Leerzeichen, Ziffer (Hausnummer im Feld), Komma oder Feldende
        $ende = '(?=[\s\d,]|$)';
        $strasse = (string) preg_replace('/(?<=\p{L})str\.'.$ende.'/u', 'straße', $strasse);

        return (string) preg_replace('/(?<!\p{L})[Ss]tr\.'.$ende.'/u', 'Straße', $strasse);
    }

    /**
     * Alle Anschriften mit „Str.“, gleich ob heute, früher oder künftig gültig.
     *
     * @return list<array{id: int, alt: string, neu: string}>
     */
    public function kandidaten(): array
    {
        $liste = [];
        foreach (DB::select("select id, strasse from anschrift_zustand where strasse ~* 'str\\.' order by id") as $z) {
            $neu = self::ausschreiben((string) $z->strasse);
            if ($neu !== $z->strasse) {
                $liste[] = ['id' => (int) $z->id, 'alt' => (string) $z->strasse, 'neu' => $neu];
            }
        }

        return $liste;
    }

    /** Schreibt alle aus, in einer Transaktion: entweder alle oder keine. @return int Anzahl */
    public function alleAusschreiben(): int
    {
        return DB::transaction(function (): int {
            $kandidaten = $this->kandidaten();
            foreach ($kandidaten as $k) {
                $this->verwaltung->korrigieren(Merkmalsgruppe::Anschrift, $k['id'], ['strasse' => $k['neu']], self::BEGRUENDUNG);
            }

            return count($kandidaten);
        });
    }
}
