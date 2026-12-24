<?php

declare(strict_types=1);

namespace App\Partner;

use App\Support\Gueltigkeit\Folgezustaende;
use Illuminate\Support\Facades\DB;

/**
 * Bearbeiten direkt in der Mitgliederliste (Wunsch 17.11.2026).
 *
 * Eine Zelle der Liste zeigt einen Wert, der an einem Stichtag galt, z. B. die E-Mail-Adresse.
 * Diese Klasse findet den Eintrag dahinter (welcher Anker, welche Zeile der Zeitreihe) und ändert
 * ihn auf eine der beiden Arten aus Fachkonzept 3.8:
 *
 *  - Ändern ab Datum (Grundoperation 1, z. B. Umzug): Der bisherige Wert bleibt bis zum Vortag
 *    gültig, ab dem Datum gilt der neue.
 *  - Korrigieren (Grundoperation 2, z. B. Tippfehler): Der Wert war von Anfang an falsch. Die
 *    Gültigkeit bleibt, der Inhalt wird berichtigt, eine Begründung ist Pflicht (G10).
 *
 * Gibt es noch keinen Eintrag (z. B. keine E-Mail-Adresse), wird einer ab dem Datum angelegt.
 * Welcher Eintrag „der“ Eintrag einer Zelle ist, folgt derselben Reihenfolge wie die Liste
 * (App\Models\Partner::zumStichtag): bei Anschriften die Wohnanschrift vor der Post- und
 * Rechnungsanschrift, bei E-Mail und Telefon der zuerst angelegte.
 *
 * Geschrieben wird nur über Partnerverwaltung; Zeitreihe und Protokoll bleiben dort.
 */
final class Listenbearbeitung
{
    public const string AENDERN = 'aendern';

    public const string KORRIGIEREN = 'korrigieren';

    public function __construct(private readonly Partnerverwaltung $verwaltung) {}

    /**
     * Der Eintrag hinter der Zelle am Stichtag.
     *
     * @return array{schluessel: int, zustand: int, werte: array<string, mixed>}|null
     */
    public function eintragAm(Merkmalsgruppe $gruppe, int $partnerId, string $stichtag): ?array
    {
        $tabelle = $gruppe->tabelle();
        $zeile = match ($gruppe) {
            Merkmalsgruppe::Personenname, Merkmalsgruppe::Personendaten, Merkmalsgruppe::Organisationsname => DB::selectOne(
                "select z.*, z.partner_id as schluessel from {$tabelle} z where z.partner_id = ? and z.gueltig @> ?::date",
                [$partnerId, $stichtag],
            ),
            Merkmalsgruppe::Anschrift => DB::selectOne(
                'select a.*, a.anschrift_zustand_id as id, a.anschrift_id as schluessel from partner_anschrift(?, ?::date) a where a.rang = 1',
                [$partnerId, $stichtag],
            ),
            Merkmalsgruppe::Email => DB::selectOne(
                'select e.*, e.email_adresse_zustand_id as id, e.email_adresse_id as schluessel from partner_email(?, ?::date) e where e.rang = 1',
                [$partnerId, $stichtag],
            ),
            Merkmalsgruppe::Telefon => DB::selectOne(
                'select z.*, t.id as schluessel from telefonnummer t join telefonnummer_zustand z on z.telefonnummer_id = t.id
                  where t.partner_id = ? and z.gueltig @> ?::date order by t.id limit 1',
                [$partnerId, $stichtag],
            ),
        };
        if ($zeile === null) {
            return null;
        }

        $werte = [];
        foreach ($gruppe->spalten() as $spalte) {
            $werte[$spalte] = $zeile->{$spalte};
        }

        return ['schluessel' => (int) $zeile->schluessel, 'zustand' => (int) $zeile->id, 'werte' => $werte];
    }

    /**
     * Speichert die Änderung aus einer Zelle.
     *
     * @param  string  $art  self::AENDERN oder self::KORRIGIEREN
     * @param  array<string, mixed>  $werte  nur die Spalten der Gruppe
     */
    public function speichern(
        Merkmalsgruppe $gruppe,
        int $partnerId,
        string $stichtag,
        string $art,
        string $ab,
        array $werte,
        ?Folgezustaende $folge = null,
        ?string $kommentar = null,
    ): void {
        $eintrag = $this->eintragAm($gruppe, $partnerId, $stichtag);

        if ($art === self::KORRIGIEREN) {
            if ($eintrag === null) {
                throw new PartnerNichtMoeglich("{$gruppe->bezeichnung()}: Am Stichtag gibt es keinen Eintrag, den man korrigieren könnte.");
            }
            if ($kommentar === null || trim($kommentar) === '') {
                throw new PartnerNichtMoeglich('Eine Korrektur braucht eine Begründung, z. B. „Tippfehler laut Aufnahmeantrag“.');
            }
            $this->verwaltung->korrigieren($gruppe, $eintrag['zustand'], $werte, $kommentar);

            return;
        }

        if ($eintrag !== null) {
            $this->verwaltung->fortschreiben($gruppe, $eintrag['schluessel'], $ab, $werte, $folge, $kommentar);

            return;
        }

        // Noch kein Eintrag: neu anlegen, gültig ab dem Datum
        match ($gruppe) {
            Merkmalsgruppe::Anschrift => $this->verwaltung->anschriftHinzufuegen($partnerId, Anschriftenart::Wohnanschrift, $ab, $werte, $kommentar),
            Merkmalsgruppe::Email => $this->verwaltung->emailHinzufuegen($partnerId, $ab, (string) ($werte['adresse'] ?? ''), $kommentar),
            Merkmalsgruppe::Telefon => $this->verwaltung->telefonHinzufuegen($partnerId, $ab, (string) ($werte['nummer'] ?? ''), $werte['art'] ?? null, $kommentar),
            // Personendaten haben eine eigene Reihe je Partner; fortschreiben beginnt sie am Datum
            Merkmalsgruppe::Personendaten => $this->verwaltung->fortschreiben($gruppe, $partnerId, $ab, $werte, $folge, $kommentar),
            Merkmalsgruppe::Personenname, Merkmalsgruppe::Organisationsname => throw new PartnerNichtMoeglich(
                "{$gruppe->bezeichnung()}: Am {$ab} gibt es diesen Partner noch nicht.",
            ),
        };
    }
}
