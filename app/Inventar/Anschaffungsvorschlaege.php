<?php

declare(strict_types=1);

namespace App\Inventar;

use App\Kassenbuch\Betrag;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Vorschlag „Inventar aufnehmen“ (Fachkonzept 10.15): Buchungen der Anschaffungskategorien ab der
 * Aufnahme-Wertgrenze, die noch keinem Inventargegenstand zugeordnet sind.
 *
 * Bewusst nur lesend auf das Kassenbuch: Das Buchungsformular bleibt unverändert, der Vorschlag
 * erscheint als Arbeitsliste. Beide Vereinsparameter gelten zum Buchungsdatum, damit eine spätere
 * Änderung der Wertgrenze alte Anschaffungen nicht nachträglich auf die Liste bringt.
 */
final class Anschaffungsvorschlaege
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * @return list<\stdClass> buchung_id, buchungsdatum, buchungstext, betrag (positiv, Text), kategorie
     */
    public function offen(): array
    {
        // Ausgaben je Buchung und Kategorie (Name zum Buchungsdatum); stornierte Buchungen und
        // Stornobuchungen zählen nicht, ebenso schon aufgenommene oder bewusst abgelehnte.
        $kandidaten = DB::select(
            'select b.id as buchung_id, b.buchungsdatum::text as buchungsdatum, b.buchungstext,
                    k.bezeichnung as kategorie, -sum(z.betrag) as betrag
               from buchung b
               join buchung_zeile z on z.buchung_id = b.id and z.betrag < 0
               join buchungskategorie_zustand k on k.buchungskategorie_id = z.buchungskategorie_id and k.gueltig @> b.buchungsdatum
              where b.storno_von is null
                and not exists (select 1 from buchung s where s.storno_von = b.id)
                and not exists (select 1 from inventargegenstand i where i.buchung_id = b.id)
                and not exists (select 1 from bestandsbestaetigung_leer n where n.buchung_id = b.id)
              group by b.id, k.bezeichnung
              order by b.buchungsdatum, b.id',
        );

        $treffer = [];
        foreach ($kandidaten as $k) {
            [$kategorien, $grenze] = $this->regeln($k->buchungsdatum);
            if (in_array($k->kategorie, $kategorien, true) && Betrag::cent((string) $k->betrag) >= $grenze && ! isset($treffer[$k->buchung_id])) {
                $k->betrag = Betrag::pruefen((string) $k->betrag);
                $treffer[$k->buchung_id] = $k;
            }
        }

        return array_values($treffer);
    }

    /** Die Buchung bewusst nicht ins Inventar übernehmen, z. B. weil der Gegenstand der Schule geschenkt wurde. */
    public function keinInventar(int $buchungId, string $begruendung): void
    {
        if (trim($begruendung) === '') {
            throw new \DomainException('Bitte kurz begründen, warum die Anschaffung kein Inventar ist.');
        }
        DB::transaction(function () use ($buchungId, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Anschaffung ist kein Inventar', kommentar: trim($begruendung));
            DB::table('bestandsbestaetigung_leer')->insert(['buchung_id' => $buchungId, 'begruendung' => trim($begruendung)]);
        });
    }

    /** @var array<string, array{0: list<string>, 1: int}> Regeln je Buchungsdatum, für die Dauer einer Anfrage */
    private array $regeln = [];

    /** @return array{0: list<string>, 1: int} Kategorienamen und Wertgrenze in Cent */
    private function regeln(string $tag): array
    {
        return $this->regeln[$tag] ??= [
            array_values(array_filter(array_map('trim', explode(';', (string) $this->parameter->wert('inventar.anschaffungskategorien', $tag))), fn (string $k): bool => $k !== '')),
            Betrag::cent((string) $this->parameter->wert('inventar.aufnahme_ab', $tag)),
        ];
    }
}
