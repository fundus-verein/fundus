<?php

declare(strict_types=1);

namespace App\Datenschutz;

use App\Ablage\AblageLoeschliste;
use App\Dokumente\Dokumente;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Recht;
use App\Zugang\Rechtspruefung;
use Illuminate\Support\Facades\DB;

/**
 * Dokumente nach Ablauf ihrer Aufbewahrungsfrist löschen (Fachkonzept 17.4, 11.7; E-35).
 *
 * Die Frist folgt aus der Aufbewahrungsklasse der Dokumentklasse (ohne Art: „posteingang“); die Datenbank
 * prüft sie beim Löschen selbst (dokument_loeschen). Gesperrt ist ein Dokument, solange
 *   - etwas darauf verweist (Beleg einer Buchung, Kontoauszug, SEPA-Mandat, Leihvertrag, Bestandsbestätigung,
 *     Anhang einer Vorlage, Aussendung oder versandten Nachricht);
 *   - es eine Mitgliedsunterlage ist und eine betroffene Person noch nicht löschbar ist: Für sie läuft die
 *     Frist erst ab dem Ende des Austrittsjahres (Klasse „mitgliedsunterlage“, Löschliste).
 * Gelöscht werden Bezüge, Versionen und Dokument, die Protokolleinträge dazu werden geschwärzt, die
 * Dateien entfernt, soweit keine andere Version denselben Inhalt hat. Kopien in der externen Ablage (18.5) kommen
 * auf deren Löschliste (App\Ablage\AblageLoeschliste).
 */
final class Dokumentloeschung
{
    /** Tabellen mit Verweis auf ein Dokument, und wie der Grund heißt */
    private const array VERWEISE = [
        ['beleg', 'dokument_id', 'ist Beleg einer Buchung'],
        ['kontoauszug', 'dokument_id', 'ist ein eingelesener Kontoauszug'],
        ['sepa_mandat', 'dokument_id', 'ist ein SEPA-Mandat'],
        ['inventargegenstand_zustand', 'leihvertrag_id', 'ist Leihvertrag eines Inventargegenstands'],
        ['bestandsbestaetigung', 'dokument_id', 'ist eine Bestandsbestätigung'],
        ['vorlage_fassung_anlage', 'dokument_id', 'ist fester Anhang einer Vorlage'],
        ['regelwerk_fassung', 'dokument_id', 'ist Wortlaut eines Regelwerks'],
        ['portal_datei', 'dokument_id', 'steht oder stand im Mitgliederportal'],
    ];

    /** Tabellen mit Verweis auf eine Version des Dokuments: Anhänge, die an Nachrichten gingen (11.3, Momentaufnahme) */
    private const array VERSIONSVERWEISE = [
        ['nachricht_anlage', 'ging als Anhang mit einer Nachricht hinaus'],
        ['aussendung_anlage', 'ist Anhang einer Aussendung'],
    ];

    public function __construct(private readonly Loeschliste $personen) {}

    /**
     * Dokumente, deren Frist am Stichtag abgelaufen ist, mit Hinderungsgründen (leer = jetzt löschbar).
     *
     * @return list<\stdClass> id, titel, dokumentklasse, art (Bezeichnung), eingangsdatum, loeschbar_ab, gruende
     */
    public function am(string $heute): array
    {
        $dokumente = DB::select(
            "select d.id, d.titel, d.dokumentklasse, coalesce(a.bezeichnung, 'noch nicht klassifiziert') as art,
                    d.eingangsdatum::text as eingangsdatum, dokument_loeschbar_ab(d.id)::text as loeschbar_ab,
                    coalesce(a.aufbewahrungsklasse, 'posteingang') as klasse,
                    exists (select 1 from dokument_klasse x join dokumentklasse y on y.schluessel = x.dokumentklasse
                             where x.dokument_id = d.id and y.aufbewahrungsklasse = 'mitgliedsunterlage') as weitere_mitgliedsunterlage
               from dokument d
               left join dokumentklasse a on a.schluessel = d.dokumentklasse
              where dokument_loeschbar_ab(d.id) <= ?::date
              order by dokument_loeschbar_ab(d.id), d.id",
            [$heute],
        );
        if ($dokumente === []) {
            return [];
        }

        $loeschbarePersonen = array_column($this->personen->am($heute), 'partner_id');
        $liste = [];
        foreach ($dokumente as $d) {
            $d->id = (int) $d->id;
            $d->gruende = $this->gruende($d, $loeschbarePersonen);
            $liste[] = $d;
        }

        return $liste;
    }

    /**
     * @param  list<int>  $loeschbarePersonen  Partner, deren eigene Frist abgelaufen ist
     * @return list<string>
     */
    private function gruende(\stdClass $d, array $loeschbarePersonen): array
    {
        $gruende = [];
        foreach (self::VERWEISE as [$tabelle, $spalte, $text]) {
            if (DB::table($tabelle)->where($spalte, $d->id)->exists()) {
                $gruende[] = $text;
            }
        }
        foreach (self::VERSIONSVERWEISE as [$tabelle, $text]) {
            if (DB::table($tabelle)->join('dokument_version', 'dokument_version.id', '=', $tabelle.'.dokument_version_id')->where('dokument_version.dokument_id', $d->id)->exists()) {
                $gruende[] = $text;
            }
        }
        if ($d->klasse === 'mitgliedsunterlage' || $d->weitere_mitgliedsunterlage) {
            $personen = DB::select(
                "select distinct coalesce(b.partner_id, m.partner_id) as partner_id
                   from dokument_bezug b left join mitgliedschaft m on m.id = b.mitgliedschaft_id
                  where b.dokument_id = ? and coalesce(b.partner_id, m.partner_id) is not null
                    and not exists (select 1 from protokoll_schwaerzung s where s.anlass = 'anonymisierung' and s.partner_id = coalesce(b.partner_id, m.partner_id))",
                [$d->id],
            );
            foreach ($personen as $p) {
                if (! in_array((int) $p->partner_id, $loeschbarePersonen, true)) {
                    $gruende[] = 'betrifft eine Person, deren Frist noch läuft';
                    break;
                }
            }
        }

        return $gruende;
    }

    /** @return int Zahl der gelöschten Versionen */
    /**
     * Nachweise gelöschter Dokumente, neueste zuerst: Klasse, Eingang, Zahl der Versionen, Grund, Anlass und
     * Zeitpunkt (Fachkonzept 17.4, E-35). Den Titel gibt es nicht mehr; bisher nur in der Datenbank (Abgleich
     * „Daten ohne Anzeige“).
     *
     * @return list<\stdClass> dokument_id, dokumentklasse, art, eingangsdatum, versionen, grund, anlass, geloescht_am
     */
    public function geloescht(int $hoechstens = 500): array
    {
        return array_values(DB::select(
            "select l.dokument_id, l.dokumentklasse, coalesce(k.bezeichnung, 'nicht klassifiziert') as art, l.eingangsdatum::text as eingangsdatum,
                    l.versionen, l.grund, l.anlass, l.geloescht_am
               from dokument_loeschung l left join dokumentklasse k on k.schluessel = l.dokumentklasse
              order by l.geloescht_am desc, l.dokument_id desc limit ?",
            [$hoechstens],
        ));
    }

    public function loeschen(int $dokumentId, string $grund, string $heute): int
    {
        Rechtspruefung::verlangen(Recht::LoeschlisteFreigeben, 'Dafür fehlt das Recht „Löschliste freigeben“.');
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        $eintrag = collect($this->am($heute))->firstWhere('id', $dokumentId);
        if ($eintrag === null) {
            throw new \DomainException('Für dieses Dokument ist die Aufbewahrungsfrist nicht abgelaufen.');
        }
        if ($eintrag->gruende !== []) {
            throw new \DomainException('Gesperrt, weil es '.implode('; ', $eintrag->gruende).'.');
        }

        $dateien = DB::table('dokument_version')->where('dokument_id', $dokumentId)->distinct()->pluck('sha256')->all();
        $versionen = DB::transaction(function () use ($dokumentId, $grund): int {
            Kontext::vorgang(Aenderungsart::Anonymisierung, Quelle::Verwaltung, 'Dokument löschen', kommentar: trim($grund));
            // Kopien in der externen Ablage löscht ein Mensch von Hand (18.5, 21.11.2026): auf die Löschliste
            app(AblageLoeschliste::class)->dokumentGeloescht($dokumentId, 'Dokument in Fundus gelöscht: '.trim($grund));

            return (int) DB::scalar('select dokument_loeschen(?, ?)', [$dokumentId, trim($grund)]);
        });

        // Erst nach dem Commit: Dateien ohne andere Version mit demselben Inhalt entfernen
        foreach ($dateien as $sha) {
            if (! DB::table('dokument_version')->where('sha256', $sha)->exists()) {
                Dokumente::ablage()->delete(Dokumente::ablagepfad((string) $sha));
            }
        }

        return $versionen;
    }
}
