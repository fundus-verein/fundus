<?php

declare(strict_types=1);

namespace App\Vereinsparameter;

use App\Filament\Seiten;

/**
 * Welche Einrichtungswerte auf welcher Fachseite wirken (25.11.2026): Das Zahnrad der Seite (App\Filament\Einstellungsknopf)
 * zeigt unter „Werte für diese Seite“ genau diese Gruppen aus Themen. Es sind dieselben Werte wie unter Verwaltung › Einrichtung.
 *
 * Nicht hier: die Gruppe „automatik“. Sie hat mit „Automatische Nachrichten“ eine eigene Seite im Zahnrad-Menü von
 * Post & Dokumente; ein zweiter Weg dorthin wäre eine Dublette (26.11.2026).
 */
final class Themenseiten
{
    /** @var array<class-string, list<string>> */
    public const array SEITEN = [
        Seiten\Mitglieder\Mitgliederliste::class => ['mitgliedschaft', 'austritt'],
        Seiten\Mitglieder\PartnerAnsicht::class => ['mitgliedschaft', 'austritt'],
        Seiten\Mitglieder\Jubilaeumsliste::class => ['mitgliedschaft'],
        Seiten\Mitglieder\NachAustrittliste::class => ['austritt'],
        Seiten\Mitglieder\Dublettenliste::class => ['mitgliedschaft'],
        Seiten\Mitglieder\Adressabgleichliste::class => ['adresspruefung'],
        Seiten\BeitraegeUndLastschrift\Beitragslaufseite::class => ['beitrag'],
        Seiten\BeitraegeUndLastschrift\Beitragsvereinbarungsliste::class => ['beitrag'],
        Seiten\BeitraegeUndLastschrift\Beitragssatzliste::class => ['beitrag'],
        Seiten\BeitraegeUndLastschrift\Zahlungseingangsliste::class => ['beitrag'],
        Seiten\BeitraegeUndLastschrift\Lastschriftseite::class => ['lastschrift', 'glaeubiger', 'lastschrifttexte'],
        Seiten\BeitraegeUndLastschrift\Kontoaenderungsliste::class => ['portal'],
        Seiten\Rechnungen\Rechnungsliste::class => ['rechnung'],
        Seiten\Spenden\Spendenliste::class => ['spenden'],
        Seiten\Spenden\Bestaetigungsliste::class => ['spenden'],
        Seiten\Spenden\Bescheidliste::class => ['spenden'],
        Seiten\Kassenbuch\Kontoumsatzliste::class => ['kassenbuch'],
        Seiten\Kassenbuch\Buchungsliste::class => ['kassenbuch'],
        Seiten\Kassenbuch\Belegliste::class => ['kassenbuch'],
        Seiten\Kassenbuch\Kontoabgleichliste::class => ['kassenbuch'],
        Seiten\Kassenbuch\Geschaeftsjahrliste::class => ['kassenbuch'],
        Seiten\Kassenbuch\Auslagenliste::class => ['auslagen'],
        Seiten\Berichte\Haushaltsplanseite::class => ['haushalt'],
        Seiten\Berichte\Steuerseite::class => ['steuergrenzen'],
        Seiten\Berichte\Jahresberichtseite::class => ['berichte', 'kitexte'],
        Seiten\Vorstand\Antragsliste::class => ['antrag'],
        Seiten\Vorstand\Antragsakte::class => ['antrag'],
        Seiten\Vorstand\Abstimmungsliste::class => ['abstimmung'],
        Seiten\Vorstand\Beschlussliste::class => ['abstimmung'],
        Seiten\Vorstand\Versammlungsliste::class => ['versammlung'],
        Seiten\Vorstand\Versammlungsakte::class => ['versammlung'],
        Seiten\Vorstand\Besetzungsliste::class => ['vorstand'],
        Seiten\Vorstand\Checkliste::class => ['vorstand'],
        Seiten\PostUndDokumente\Ausgangliste::class => ['ausgang', 'versand'],
        Seiten\PostUndDokumente\Postausgangliste::class => ['versand'],
        Seiten\PostUndDokumente\Aussendungsliste::class => ['anrede', 'versand'],
        Seiten\PostUndDokumente\Briefstapelliste::class => ['codes', 'anrede', 'brieftexte'],
        Seiten\PostUndDokumente\Maileingang::class => ['postfach', 'ki'],
        Seiten\PostUndDokumente\Formulareingangsliste::class => ['formulare_schalter', 'formulare'],
        Seiten\PostUndDokumente\Dokumentliste::class => ['stapel', 'ki', 'ablage'],
        Seiten\PostUndDokumente\Portaldateiliste::class => ['portal'],
        Seiten\Vereinsleben\Veranstaltungsliste::class => ['veranstaltungen'],
        Seiten\Vereinsleben\Anmeldeliste::class => ['veranstaltungen'],
        Seiten\Vereinsleben\Inventarliste::class => ['inventar'],
        Seiten\Vereinsleben\Bestandsliste::class => ['inventar'],
        Seiten\Vereinsleben\Anschaffungsliste::class => ['inventar'],
        Seiten\Verwaltung\Anmeldeprotokoll::class => ['anmeldung'],
        Seiten\Verwaltung\Benutzer::class => ['anmeldung'],
        Seiten\Verwaltung\Aenderungsprotokoll::class => ['protokoll'],
        Seiten\Verwaltung\Sicherung::class => ['betrieb', 'sicherung'],
        Seiten\Verwaltung\Vereinsexportseite::class => ['datenschutz', 'sicherung'],
        Seiten\Verwaltung\Betroffenenanfragenliste::class => ['datenschutz'],
        Seiten\Verwaltung\Datenschutzvorfallliste::class => ['datenschutz'],
        Seiten\Verwaltung\Rollen::class => ['freigaben'],
    ];

    /** @return list<string> Gruppen der Seite; leer: kein Zahnrad */
    public static function gruppen(?string $seite): array
    {
        return self::SEITEN[$seite] ?? [];
    }
}
