<?php

declare(strict_types=1);

namespace App\Filament;

use App\Ablage\Ablagelaeufe;
use App\Ablage\AblageLoeschliste;
use App\Ablage\Ablageziele;
use App\Ablage\Dokumentspiegel;
use App\Ablage\Exportablage;
use App\Ablage\Freigabepruefung;
use App\Adressen\Massenabgleich;
use App\Antraege\Auszahlungen;
use App\Antraege\Verwendungsnachweise;
use App\Auslagen\Auslagenantraege;
use App\Beitraege\Ausbuchungen;
use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragsinformationen;
use App\Beitraege\Beitragskorrekturen;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Guthaben;
use App\Beitraege\Guthabenrueckzahlungen;
use App\Beitraege\Mahnungen;
use App\Beitraege\NachAustritt;
use App\Betrieb\Sicherungstests;
use App\Datenschutz\Betroffenenanfragen;
use App\Datenschutz\Datenschutzinformation;
use App\Datenschutz\Datenschutzvorfaelle;
use App\Datenschutz\Massenloeschungen;
use App\Dokumente\Dokumentstatus;
use App\Einrichtung\Abnahmeschritt;
use App\Filament\Ablauf\Lastschriftablauf;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Bereiche\Mitglieder;
use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Bereiche\Vereinsleben;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragsklaerungsliste;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragslaufseite;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragssatzliste;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragsvereinbarungsliste;
use App\Filament\Seiten\BeitraegeUndLastschrift\Guthabenrueckzahlungsliste;
use App\Filament\Seiten\BeitraegeUndLastschrift\Kontoaenderungsliste;
use App\Filament\Seiten\BeitraegeUndLastschrift\Lastschriftseite;
use App\Filament\Seiten\BeitraegeUndLastschrift\Mahnungsliste;
use App\Filament\Seiten\BeitraegeUndLastschrift\Zahlungseingangsliste;
use App\Filament\Seiten\Kassenbuch\Auslagenliste;
use App\Filament\Seiten\Kassenbuch\Belegliste;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Filament\Seiten\Kassenbuch\Geldkontenliste;
use App\Filament\Seiten\Kassenbuch\Geschaeftsjahrliste;
use App\Filament\Seiten\Kassenbuch\Kontoabgleichliste;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Filament\Seiten\Kassenbuch\Ruecklagenliste;
use App\Filament\Seiten\Mitglieder\Adressabgleichliste;
use App\Filament\Seiten\Mitglieder\GleicheEmailliste;
use App\Filament\Seiten\Mitglieder\GleicheIbanliste;
use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Mitglieder\NachAustrittliste;
use App\Filament\Seiten\Mitglieder\Namensantragsliste;
use App\Filament\Seiten\PostUndDokumente\Ausgangliste;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Filament\Seiten\Spenden\Bescheidliste;
use App\Filament\Seiten\Spenden\Bestaetigungsliste;
use App\Filament\Seiten\Spenden\Dauerspendenliste;
use App\Filament\Seiten\Spenden\Spendenliste;
use App\Filament\Seiten\Start;
use App\Filament\Seiten\Start\Wiedervorlagenliste;
use App\Filament\Seiten\Vereinsleben\Anschaffungsliste;
use App\Filament\Seiten\Vereinsleben\Bestandsbestaetigungsliste;
use App\Filament\Seiten\Vereinsleben\Inventarliste;
use App\Filament\Seiten\Vereinsleben\Veranstaltungsliste;
use App\Filament\Seiten\Verwaltung\Abnahme;
use App\Filament\Seiten\Verwaltung\Benutzer;
use App\Filament\Seiten\Verwaltung\Betroffenenanfragenliste;
use App\Filament\Seiten\Verwaltung\Datenschutzinformationliste;
use App\Filament\Seiten\Verwaltung\Datenschutzvorfallliste;
use App\Filament\Seiten\Verwaltung\Einrichtung;
use App\Filament\Seiten\Verwaltung\Loeschliste;
use App\Filament\Seiten\Verwaltung\LoeschlisteAblage;
use App\Filament\Seiten\Verwaltung\Rechte;
use App\Filament\Seiten\Verwaltung\Rollen;
use App\Filament\Seiten\Verwaltung\Sicherung;
use App\Filament\Seiten\Vorstand\Abstimmungsliste;
use App\Filament\Seiten\Vorstand\Antragsliste;
use App\Filament\Seiten\Vorstand\Besetzungsliste;
use App\Filament\Seiten\Vorstand\Checkliste;
use App\Filament\Seiten\Vorstand\Formularfassungsliste;
use App\Filament\Seiten\Vorstand\Regelwerkparameterliste;
use App\Filament\Seiten\Vorstand\Versammlungsliste;
use App\Inventar\Anschaffungsvorschlaege;
use App\Inventar\Bestandsbestaetigungen;
use App\Kassenbuch\Bankverbindungen;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Festschreibungsfrist;
use App\Kassenbuch\Jahresabschluss;
use App\Kassenbuch\Kontoabgleiche;
use App\Kommunikation\Ausgang;
use App\Lastschrift\Kontoaenderungen;
use App\Lastschrift\Ruecklastschriften;
use App\Mitglieder\Mitgliederfilter;
use App\Models\Adressabgleichergebnis;
use App\Models\Beleg;
use App\Models\Buchung;
use App\Models\Dokument;
use App\Models\Inventargegenstand;
use App\Models\Mitgliedschaft;
use App\Models\Veranstaltung;
use App\Partner\Gemeinsamkeiten;
use App\Regelwerke\Formularfassungen;
use App\Regelwerke\Regelwerke;
use App\Ruecklagen\Ruecklagen;
use App\Spenden\Bescheide;
use App\Spenden\Dauerspenden;
use App\Spenden\Spenden;
use App\Spenden\Verrechnungen;
use App\Spenden\Zuwendungsbestaetigungen;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Abstimmungen;
use App\Vorstand\Besetzungen;
use App\Vorstand\Einladungsnachlauf;
use App\Vorstand\Vorstandsmail;
use App\Wiedervorlagen\Wiedervorlagen;
use App\Zugang\Benutzerkonten;
use App\Zugang\Recht;
use App\Zugang\Rechtematrix;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Die Arbeitslisten der Startseite (Fachkonzept 6.1, 10.6): was liegt gerade an, wie viel, und
 * wohin führt der Klick. Jede Liste erscheint nur mit dem Recht, das auch die Zielseite verlangt.
 * Der Link setzt den Filter der Zielliste über die Adresse (`tableFilters`), damit dort genau
 * dieselben Einträge stehen, die hier gezählt sind.
 *
 * Vier Augen (I8, I63): Listen zum Freigeben heißen einheitlich „… freigeben“ und zählen nur, was
 * diese Person freigeben darf, also nicht das, was sie selbst ausgelöst hat (Baukasten „Ablauf“,
 * 24.11.2026).
 */
final class Arbeitslisten
{
    /**
     * @return list<array{titel: string, anzahl: int, url: string}>
     */
    public static function fuer(int $userId): array
    {
        $heute = now()->toDateString();
        $listen = [];

        // Ausgang (11.3, 21.11.2026): Einzelnachrichten, die auf die Freigabe warten
        if (Ausgangliste::canAccess()) {
            $listen[] = [
                'titel' => 'Nachrichten im Ausgang',
                'anzahl' => app(Ausgang::class)->anzahlOffen(),
                'url' => Ausgangliste::getUrl(),
            ];
        }

        // Kündigung ohne Bestätigung (23.11.2026, Backlog 17): gekündigt, Austritt noch nicht erreicht, keine Bestätigung
        if (Gate::allows(Recht::MitgliederSehen->value)) {
            $listen[] = [
                'titel' => 'Kündigung ohne Bestätigung',
                'anzahl' => Mitgliedschaft::zumStichtag($heute)->whereRaw(Mitgliederfilter::OHNE_KUENDIGUNGSBESTAETIGUNG)->count(),
                'url' => Mitgliederliste::getUrl(['tableFilters' => ['ohne' => ['values' => ['kuendigungsbestaetigung']], 'status' => ['values' => ['aktiv_gekuendigt', 'ruhend_gekuendigt']]]]),
            ];
        }

        // Beitragsinformation offen (Fachkonzept 7.4 Schritt 5, 27.11.2026): offener Beitrag zur Überweisung, noch
        // ohne Schreiben; der Link öffnet die Aussendung schon ausgefüllt
        if (($url = Beitragslaufseite::beitragsinformationUrl()) !== null) {
            $listen[] = ['titel' => 'Beitragsinformation offen', 'anzahl' => app(Beitragsinformationen::class)->anzahl(), 'url' => $url];
        }

        // Einladung zur MV zurückgekommen und Frist für die Person gefährdet (14.1)
        if (Gate::allows(Recht::GremienPflegen->value)) {
            $listen[] = ['titel' => 'MV-Einladung: Frist gefährdet', 'anzahl' => app(Einladungsnachlauf::class)->fristgefaehrdet(), 'url' => Versammlungsliste::getUrl()];
        }

        // Neue Regelwerksfassung: Parameter und Formulare dagegen prüfen (12.5, I31, I61)
        if (Gate::allows(Recht::GremienPflegen->value)) {
            $listen[] = ['titel' => 'Parameter gegen neue Regelwerksfassung prüfen', 'anzahl' => count(app(Regelwerke::class)->parameterZuPruefen(now()->toDateString())), 'url' => Regelwerkparameterliste::getUrl()];
            $listen[] = ['titel' => 'Formular gegen neue Regelwerksfassung prüfen', 'anzahl' => app(Formularfassungen::class)->zuPruefen(now()->toDateString()), 'url' => Formularfassungsliste::getUrl()];
        }

        // Wiedervorlagen (6.4) samt Aufgaben des Vorstands (12.2, seit 1.12.2026 dasselbe), Rückzahlungen (7.10),
        // Tests der Sicherung (18.2, 18.6). Die Startseite zeigt die eigenen in einer eigenen Karte; die Zeile bleibt für
        // die Zusammenfassung per E-Mail und den Zähler am Unterreiter.
        if (Wiedervorlagen::darfSchreiben()) {
            $listen[] = ['titel' => 'Meine fälligen Wiedervorlagen', 'anzahl' => app(Wiedervorlagen::class)->faellige((int) Auth::id()), 'url' => Wiedervorlagenliste::getUrl()];
        }
        if (Gate::allows(Recht::KassenbuchBuchen->value) || Gate::allows(Recht::AuslagenFreigeben->value)) {
            $listen[] = ['titel' => 'Guthaben zurückzahlen', 'anzahl' => app(Guthabenrueckzahlungen::class)->zuErledigen(), 'url' => Guthabenrueckzahlungsliste::getUrl()];
        }
        if (Vorstandsmail::darf() || Gate::allows(Recht::BenutzerVerwalten->value)) {
            foreach (Sicherungstests::ARTEN as $art => $name) {
                $listen[] = ['titel' => $name.' fällig', 'anzahl' => app(Sicherungstests::class)->ueberfaellig($art) ? 1 : 0, 'url' => Sicherung::canAccess() ? Sicherung::getUrl() : Start::getUrl()];
            }
        }

        // Spenden (Kapitel 9): I29 Bestätigung berichtigen, I39 Bescheid läuft ab, Dauerspende ausgeblieben
        if (Bestaetigungsliste::canAccess()) {
            $listen[] = ['titel' => 'Zuwendungsbestätigung berichtigen', 'anzahl' => app(Zuwendungsbestaetigungen::class)->zuBerichtigen(), 'url' => Bestaetigungsliste::getUrl()];
            $listen[] = ['titel' => 'Bescheid des Finanzamts läuft ab', 'anzahl' => app(Bescheide::class)->laeuftAb($heute), 'url' => Bescheidliste::getUrl()];
            $listen[] = ['titel' => 'Sach- und Aufwandsspende verrechnen', 'anzahl' => app(Verrechnungen::class)->offen(), 'url' => Spendenliste::getUrl()];
            $listen[] = ['titel' => 'Spende ohne Dank', 'anzahl' => app(Spenden::class)->ohneDank(), 'url' => Spendenliste::getUrl()];
            $listen[] = ['titel' => 'Dauerspende ausgeblieben', 'anzahl' => app(Dauerspenden::class)->ausgeblieben($heute), 'url' => Dauerspendenliste::getUrl()];
        }

        // Namensänderungen aus dem Portal (15.2)
        if (Namensantragsliste::canAccess()) {
            $listen[] = ['titel' => 'Namensänderungen prüfen', 'anzahl' => DB::table('partner_name_aenderung')->where('status', 'offen')->count(), 'url' => Namensantragsliste::getUrl()];
        }

        // Bankverbindungen mit Mandat, über die die Kasse entscheidet (8.2, 15.2): aus Online-Mitgliedsanträgen (Audit
        // 22.12.2026, N2) und aus dem Portal oder über den Code im Brief
        if (Kontoaenderungsliste::canAccess()) {
            $listen[] = ['titel' => 'Mandat aus Online-Antrag anlegen', 'anzahl' => app(Kontoaenderungen::class)->anzahlOffen(true), 'url' => Kontoaenderungsliste::getUrl()];
            $listen[] = ['titel' => 'Neue Bankverbindung prüfen', 'anzahl' => app(Kontoaenderungen::class)->anzahlOffen(false), 'url' => Kontoaenderungsliste::getUrl()];
        }

        // Auslagen (10.13): prüfen und, ohne die eigenen (I21), freigeben
        if (Gate::allows(Recht::KassenbuchBuchen->value)) {
            $listen[] = ['titel' => 'Auslagen prüfen', 'anzahl' => app(Auslagenantraege::class)->zuPruefen(), 'url' => Auslagenliste::getUrl()];
        }
        if (Gate::allows(Recht::AuslagenFreigeben->value)) {
            $listen[] = ['titel' => 'Auslagen freigeben', 'anzahl' => app(Auslagenantraege::class)->freizugeben($userId), 'url' => Auslagenliste::getUrl()];
        }

        // Datenschutz (17.3, 17.8): Fristen, die ablaufen (I43), und Vorfälle ohne Bewertung oder Meldung (I38)
        if (Gate::allows(Recht::DatenschutzanfrageBearbeiten->value)) {
            $listen[] = [
                'titel' => 'Betroffenenanfragen mit Frist',
                'anzahl' => app(Betroffenenanfragen::class)->dringend($heute),
                'url' => Betroffenenanfragenliste::getUrl(),
            ];
            $listen[] = [
                'titel' => 'Datenschutzvorfälle zu bearbeiten',
                'anzahl' => app(Datenschutzvorfaelle::class)->dringend(),
                'url' => Datenschutzvorfallliste::getUrl(),
            ];
        }

        // Datenschutzinformation (17.3): Betroffene ohne Nachweis für die geltende Fassung der Datenschutzhinweise
        if (Datenschutzinformationliste::canAccess()) {
            $listen[] = [
                'titel' => 'Datenschutzinformation fehlt',
                'anzahl' => app(Datenschutzinformation::class)->anzahlOffen($heute),
                'url' => Datenschutzinformationliste::getUrl(),
            ];
        }

        if (Gate::allows(Recht::AufnahmeFreigeben->value) && Gate::allows(Recht::MitgliederSehen->value)) {
            $listen[] = [
                'titel' => 'Aufnahmeanträge',
                'anzahl' => Mitgliedschaft::zumStichtag($heute)->where('status', 'beantragt')->count(),
                'url' => Mitgliederliste::getUrl(['tableFilters' => ['status' => ['values' => ['beantragt']]]]),
            ];
        }

        if (Gate::allows(Recht::KassenbuchEinzelnSehen->value)) {
            $listen[] = [
                'titel' => 'Kontoumsätze ohne Buchung',
                'anzahl' => DB::table('kontoumsatz as u')
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('buchung_kontoumsatz_gueltig as bk')->whereColumn('bk.kontoumsatz_id', 'u.id'))
                    ->count(),
                'url' => Kontoumsatzliste::getUrl(self::filter('stand', 'offen')),
            ];
            $listen[] = [
                'titel' => 'Kassenberichte fehlen',
                'anzahl' => count(app(Kontoabgleiche::class)->fehlendeKassenberichte()),
                'url' => Kontoabgleichliste::getUrl(),
            ];
            $listen[] = [
                'titel' => 'Kassenzählung fällig',
                'anzahl' => count(app(Kontoabgleiche::class)->faelligeZaehlungen()),
                'url' => Kontoabgleichliste::getUrl(),
            ];
            $listen[] = [
                'titel' => 'Buchungen ohne Beleg',
                'anzahl' => Buchung::query()->whereRaw(Buchung::BELEG_FEHLT)->count(),
                'url' => Buchungsliste::getUrl(self::filter('beleg', 'fehlt')),
            ];
            // I50: Frist zum Festschreiben abgelaufen (Vereinsparameter, Vorgabe Ende des Folgemonats)
            $listen[] = [
                'titel' => 'Festschreibung überfällig',
                'anzahl' => count(app(Festschreibungsfrist::class)->ueberfaellig($heute)),
                'url' => Buchungsliste::getUrl(self::filter('beleg', 'ueberfaellig')),
            ];
            $listen[] = [
                'titel' => 'Buchungen nicht festgeschrieben',
                'anzahl' => Buchung::query()->where('status', 'erfasst')->count(),
                'url' => Buchungsliste::getUrl(self::filter('beleg', 'offen')),
            ];
        }

        if (Gate::allows(Recht::EigenbelegBestaetigen->value)) {
            $listen[] = [
                'titel' => 'Eigenbelege zu bestätigen',
                'anzahl' => DB::table('beleg')->whereNull('storniert_am')->where('belegart', Belege::EIGENBELEG)
                    ->where('ohne_zweitfreigabe', false)->whereNull('bestaetigt_von')->count(),
                'url' => Belegliste::getUrl(self::filter('zustand', Beleg::UNBESTAETIGT)),
            ];
        }

        if (Gate::allows(Recht::DokumenteBearbeiten->value)) {
            $listen[] = [
                'titel' => 'Neue Dokumente',
                'anzahl' => DB::table('dokument')->where('status', Dokumentstatus::Neu->value)->count(),
                'url' => Dokumentliste::getUrl(['reiter' => 'eingang']),
            ];
            $listen[] = [
                'titel' => 'Scans ohne Sichtkontrolle',
                'anzahl' => DB::table('dokument')->whereRaw(Dokument::SICHTKONTROLLE_OFFEN)->count(),
                'url' => Dokumentliste::getUrl(['reiter' => 'alle', ...self::filter('sichtkontrolle', 'offen')]),
            ];
            // Geschützte PDFs, deren Kennwort Fundus nicht kannte (11.7)
            $listen[] = [
                'titel' => 'PDF mit Kennwort',
                'anzahl' => DB::table('dokument')->whereRaw(Dokument::KENNWORT_NOETIG)->count(),
                'url' => Dokumentliste::getUrl(['reiter' => 'alle', ...self::filter('kennwort', 'noetig')]),
            ];
        }

        // Einrichtung abnehmen (E-38): sobald ein anderes Konto vorgelegt hat, steht es hier beim Vorstand
        if (Gate::allows(Recht::EinrichtungAbnehmen->value)) {
            $listen[] = [
                'titel' => 'Einrichtung abnehmen',
                'anzahl' => app(Abnahmeschritt::class)->wartetAuf($userId) ? 1 : 0,
                'url' => Abnahme::getUrl(),
            ];
        }

        // Externe Ablage (18.5): von Hand zu löschen, ob ein Teil seit 24 Stunden gestört ist, ob eine Freigabe falsch ist
        if (Gate::allows(Recht::LoeschlisteFreigeben->value)) {
            $listen[] = [
                'titel' => 'Löschliste Ablage',
                'anzahl' => app(AblageLoeschliste::class)->anzahlOffen(),
                'url' => LoeschlisteAblage::getUrl(),
            ];
        }
        if (Sicherung::canAccess()) {
            $gestoert = array_filter([app(Dokumentspiegel::class)->stand(), app(Exportablage::class)->stand(), app(Ablagelaeufe::class)->stand(Ablageziele::IMPORT)],
                fn (array $stand): bool => $stand['status'] === 'gestoert');
            $listen[] = ['titel' => 'Ablage gestört', 'anzahl' => count($gestoert), 'url' => Sicherung::getUrl()];
            // Zu viele oder zu wenige Rechte an einem Ablageziel (tägliche Freigabeprüfung, nur lesend)
            $listen[] = ['titel' => 'Ablage-Freigabe falsch', 'anzahl' => app(Freigabepruefung::class)->anzahlFalsch(), 'url' => Sicherung::getUrl()];
        }

        // Anträge, die andere gestellt haben: über die eigenen entscheidet jemand anderes (Vier Augen)
        if (Gate::allows(Recht::BenutzerVerwalten->value)) {
            $listen[] = [
                'titel' => 'Rollenanträge freigeben',
                'anzahl' => DB::table('rolle_zuweisung')->where('status', 'beantragt')
                    ->where('user_id', '<>', $userId)->where('beantragt_von', '<>', $userId)->count(),
                'url' => Rollen::getUrl(self::filter('status', 'beantragt')),
            ];
            $listen[] = [
                'titel' => 'Rechteänderungen freigeben',
                'anzahl' => app(Rechtematrix::class)->zuEntscheiden($userId),
                'url' => Rechte::getUrl(),
            ];
        }

        if (Gate::allows(Recht::VereinsparameterAendern->value)) {
            $listen[] = [
                'titel' => 'Parameteranträge freigeben',
                'anzahl' => DB::table('parameter_aenderung')->where('status', 'beantragt')->where('beantragt_von', '<>', $userId)->count(),
                'url' => Einrichtung::getUrl(),
            ];
            $listen[] = [
                'titel' => 'Beitragssätze freigeben',
                'anzahl' => app(Beitragssaetze::class)->zuEntscheiden($userId),
                'url' => Beitragssatzliste::getUrl(),
            ];
        }

        if (Gate::allows(Recht::BankverbindungVereinAendern->value)) {
            $listen[] = [
                'titel' => 'Bankverbindungen freigeben',
                'anzahl' => app(Bankverbindungen::class)->zuEntscheiden($userId),
                'url' => Geldkontenliste::getUrl(),
            ];
        }

        // Jahresabschluss und Sammellöschungen, wenn der Verein dafür eine Zweitfreigabe verlangt (10.8, 17.4, I63)
        if (Gate::allows(Recht::GeschaeftsjahrAbschliessen->value)) {
            $listen[] = [
                'titel' => 'Jahresabschluss freigeben',
                'anzahl' => app(Jahresabschluss::class)->zuEntscheiden($userId),
                'url' => Geschaeftsjahrliste::getUrl(),
            ];
        }
        if (Gate::allows(Recht::LoeschlisteFreigeben->value)) {
            $listen[] = [
                'titel' => 'Massenlöschung freigeben',
                'anzahl' => app(Massenloeschungen::class)->zuEntscheiden($userId),
                'url' => Loeschliste::getUrl(),
            ];
        }

        // Checkliste nach der Wahl (Fachkonzept 12.1)
        if (Gate::allows(Recht::GremienPflegen->value)) {
            $listen[] = [
                'titel' => 'Offene Punkte nach der Wahl',
                'anzahl' => app(Besetzungen::class)->offeneAufgaben(),
                'url' => Checkliste::getUrl(self::filter('status', 'offen')),
            ];
        }

        // Inventar (10.15): Vorschlag aus Anschaffungen, Wiedervorlage bei vereinbarter Rückgabe,
        // fehlende jährliche Bestandsbestätigung (nur, wenn der Verein sie eingeschaltet hat)
        if (Gate::allows(Recht::InventarPflegen->value) && Anschaffungsliste::canAccess()) {
            $listen[] = [
                'titel' => 'Inventar aufnehmen?',
                'anzahl' => count(app(Anschaffungsvorschlaege::class)->offen()),
                'url' => Anschaffungsliste::getUrl(),
            ];
        }
        if (Inventarliste::canAccess()) {
            $listen[] = [
                'titel' => 'Leihgaben: Rückgabe fällig',
                'anzahl' => Inventargegenstand::zumStichtag($heute)->whereRaw(Inventargegenstand::RUECKGABE_FAELLIG, [$heute])->count(),
                'url' => Inventarliste::getUrl(self::filter('verbleib', 'rueckgabe')),
            ];
            if (app(Bestandsbestaetigungen::class)->eingeschaltet($heute)) {
                $listen[] = [
                    'titel' => 'Bestandsbestätigungen offen',
                    'anzahl' => count(app(Bestandsbestaetigungen::class)->offen($heute)),
                    'url' => Bestandsbestaetigungsliste::getUrl(),
                ];
            }
        }

        // Rücklagen (10.9): Zweckrücklagen, deren geplante Verwendung vorbei ist, die aber noch Mittel binden
        if (Gate::allows(Recht::RuecklagenPflegen->value) && Ruecklagenliste::canAccess()) {
            $listen[] = [
                'titel' => 'Zweckrücklagen überfällig',
                'anzahl' => count(app(Ruecklagen::class)->ueberfaellig($heute)),
                'url' => Ruecklagenliste::getUrl(),
            ];
        }

        // Prüfliste „Beitrag nicht erhebbar“ (7.4): Problemfälle des nächsten Beitragslaufs, damit sie
        // nicht erst beim Lauf auffallen. Je regelmäßiger Beitragsart, die einen Satz hat.
        if (Beitragslaufseite::canAccess()) {
            $lauf = app(Beitragslauf::class);
            foreach (app(Beitragsarten::class)->gueltigAm($heute) as $art) {
                if ($art->kategorie !== 'regelmaessig' || ! DB::table('beitragssatz')->where('beitragsart_id', $art->id)->exists()) {
                    continue;
                }
                $jahr = $lauf->naechstesJahr((int) $art->id);
                $listen[] = [
                    'titel' => "Beitrag nicht erhebbar ({$art->bezeichnung} {$jahr})",
                    'anzahl' => $lauf->problemfaelle((int) $art->id, $jahr),
                    'url' => Beitragslaufseite::getUrl(['beitragsart' => (int) $art->id, 'jahr' => $jahr, 'schritt' => 'pruefen']),
                ];
            }
        }

        // Mandat verfällt bald (8.2; 30.11.2026): Lastschriftzahler, deren Mandat in den nächsten Monaten 36 Monate ohne
        // Lastschrift erreicht. Dieselbe Bedingung wie der Filter „Mandat verfällt bald“ der Vereinbarungen.
        if (Beitragsvereinbarungsliste::canAccess()
            && (int) app(Vereinsparameter::class)->wert('lastschrift.verfall_vorwarnung_monate', $heute) > 0) {
            $verfallend = DB::table('beitragsvereinbarung_zustand as z')
                ->join('sepa_mandat as sm', 'sm.id', '=', 'z.sepa_mandat_id')
                ->join('sepa_mandat_zustand as smz', fn (JoinClause $j) => $j->on('smz.sepa_mandat_id', '=', 'sm.id')->whereRaw('smz.gueltig @> ?::date', [$heute]))
                ->whereRaw('z.gueltig @> ?::date', [$heute]);
            Beitragsvereinbarungsliste::verfaelltBald($verfallend);
            $listen[] = [
                'titel' => 'Mandat verfällt bald',
                'anzahl' => $verfallend->distinct()->count('sm.id'),
                'url' => Beitragsvereinbarungsliste::getUrl(self::filter('vereinbarung', 'verfaellt_bald')),
            ];
        }

        // Rücklastschriften klären (8.4): zurückgekommen und noch offen
        if (Lastschriftseite::canAccess()) {
            $listen[] = [
                'titel' => 'Rücklastschriften klären',
                'anzahl' => count(app(Ruecklastschriften::class)->offen()),
                'url' => Lastschriftseite::getUrl(['ruecklaeufer' => 1]),
            ];
        }

        // Rückläufer, die der Kontoauszug schon nennt (8.4): zum Übernehmen
        if (Lastschriftseite::canAccess()) {
            $listen[] = [
                'titel' => 'Rückläufer im Kontoauszug',
                'anzahl' => count(app(Ruecklastschriften::class)->ausKontoauszug()),
                'url' => Lastschriftseite::getUrl(['ruecklaeufer' => 1]),
            ];
        }

        // Prüfliste umgekehrt (7.4): nach dem Austritt läuft Vereinbarung oder Mandat weiter
        if (NachAustrittliste::canAccess()) {
            $listen[] = [
                'titel' => 'Nach Austritt noch aktiv',
                'anzahl' => count(app(NachAustritt::class)->faelle()),
                'url' => NachAustrittliste::getUrl(),
            ];
        }

        // Guthaben verrechnen (7.10): Überzahlung und offene Forderung desselben Zahlers
        if (Zahlungseingangsliste::canAccess()) {
            $listen[] = [
                'titel' => 'Guthaben verrechnen',
                'anzahl' => count(app(Guthaben::class)->vorschlaege()),
                'url' => Zahlungseingangsliste::getUrl(),
            ];
        }

        // Lastschriftläufe (8.3): je Schritt, an dem Läufe warten, eine Zeile (Baukasten „Ablauf“, 24.11.2026)
        array_push($listen, ...app(Lastschriftablauf::class)->arbeitslisten($userId));

        // Zahlungseingänge zuordnen (7.5): gebuchte Eingänge mit passender offener Forderung
        if (Zahlungseingangsliste::canAccess()) {
            $listen[] = [
                'titel' => 'Zahlungseingänge zuordnen',
                'anzahl' => Zahlungseingangsliste::anzahlMitVorschlag(),
                'url' => Zahlungseingangsliste::getUrl(),
            ];
        }

        // Klärungsliste des Adressabgleichs (18.7): nur, wenn es überhaupt einen Lauf gab
        if (Gate::allows(Recht::MitgliedAendern->value) && Gate::allows(Recht::MitgliederSehen->value)
            && ($lauf = app(Massenabgleich::class)->aktuellerLauf()) !== null) {
            $listen[] = [
                'titel' => 'Anschriften zu klären',
                // Dieselbe Bedingung wie der Filter „zu klären“ (auch „nicht gefunden, bitte prüfen“, 30.11.2026)
                'anzahl' => Adressabgleichliste::zuKlaeren(Adressabgleichergebnis::query()->where('adressabgleich_lauf_id', $lauf->id)
                    ->whereNull('entscheidung'))->count(),
                'url' => Adressabgleichliste::getUrl(self::filter('stand', 'offen')),
            ];
        }

        // Stammdatenpflege (6.4, 30.11.2026): Gruppen mit gleicher E-Mail-Adresse bzw. IBAN, die noch niemand geprüft hat
        if (Gate::allows(Recht::MitgliedAendern->value) && GleicheEmailliste::canAccess()) {
            $listen[] = ['titel' => 'Gleiche E-Mail-Adresse zu prüfen', 'anzahl' => app(Gemeinsamkeiten::class)->anzahlOffen('email', $heute), 'url' => GleicheEmailliste::getUrl()];
        }
        if (Gate::allows(Recht::MitgliedAendern->value) && GleicheIbanliste::canAccess()) {
            $listen[] = ['titel' => 'Gleiche IBAN zu prüfen', 'anzahl' => app(Gemeinsamkeiten::class)->anzahlOffen('iban', $heute), 'url' => GleicheIbanliste::getUrl()];
        }

        // Anträge (13.4, 13.5): offene Anträge und Rückfragen, deren Antwortfrist abgelaufen ist (Wiedervorlage)
        if (Gate::allows(Recht::AntraegeSehen->value)) {
            $listen[] = [
                'titel' => 'Anträge offen',
                'anzahl' => DB::table('antrag as a')->whereIn(DB::raw(Antragsliste::LETZTER_STATUS), Antragsliste::offeneStatus())->count(),
                'url' => Antragsliste::getUrl(self::filter('ansicht', 'offen')),
            ];
            $listen[] = [
                'titel' => 'Rückfragen überfällig',
                'anzahl' => DB::table('antrag as a')->whereRaw(Antragsliste::RUECKFRAGE_UEBERFAELLIG, [$heute])->count(),
                'url' => Antragsliste::getUrl(self::filter('ansicht', 'ueberfaellig')),
            ];
            $listen[] = [
                'titel' => 'Verwendungsnachweise überfällig',
                'anzahl' => DB::table('antrag as a')->whereRaw(Verwendungsnachweise::UEBERFAELLIG, [$heute])->count(),
                'url' => Antragsliste::getUrl(self::filter('ansicht', 'nachweis')),
            ];
        }

        // Veranstaltungen (14.2): unbesetzte Helferdienste kommender Veranstaltungen und Wartelisten
        // mit freiem Platz
        if (Veranstaltungsliste::canAccess()) {
            $ab = now()->startOfDay()->toDateTimeString();
            $listen[] = [
                'titel' => 'Helferdienste unbesetzt',
                'anzahl' => Veranstaltung::zumStichtag($heute)->whereRaw(Veranstaltung::DIENSTE_OFFEN, [$ab])->count(),
                'url' => Veranstaltungsliste::getUrl(self::filter('zeit', 'helfer')),
            ];
            $listen[] = [
                'titel' => 'Warteliste: Platz frei',
                'anzahl' => Veranstaltung::zumStichtag($heute)->whereRaw(Veranstaltung::WARTELISTE_PLATZ, [$ab])->count(),
                'url' => Veranstaltungsliste::getUrl(self::filter('zeit', 'warteliste')),
            ];
        }

        // Abstimmungen (12.3): offen und noch ohne eigene Stimme. Nur für Personen mit Stimmrecht,
        // darum ohne Rechteprüfung; die Zuordnung Konto ↔ Person entscheidet.
        $abstimmungen = app(Abstimmungen::class)->offenFuer($userId);
        if ($abstimmungen > 0) {
            $listen[] = [
                'titel' => 'Abstimmungen offen',
                'anzahl' => $abstimmungen,
                'url' => Abstimmungsliste::getUrl(),
            ];
        }

        // Ämter nur für Mitglieder, Konten nur mit Person (18.11.2026): was davon abweicht, gehört geklärt
        if (Gate::allows(Recht::GremienPflegen->value)) {
            $listen[] = [
                'titel' => 'Amtsträger ohne Mitgliedschaft',
                'anzahl' => count(app(Besetzungen::class)->ohneMitgliedschaft($heute)),
                'url' => Besetzungsliste::getUrl(),
            ];
        }
        if (Gate::allows(Recht::BenutzerVerwalten->value)) {
            $listen[] = [
                'titel' => 'Konten ohne Person',
                'anzahl' => count(app(Benutzerkonten::class)->ohnePerson($heute)),
                'url' => Benutzer::getUrl(),
            ];
            // E-40: ältere Konten mit Administration und Fachrolle zugleich; Abhilfe ist ein Zweitkonto
            $listen[] = [
                'titel' => 'Konten mit Administration und Fachrolle',
                'anzahl' => count(app(Benutzerkonten::class)->mitAdministrationUndFachrolle($heute)),
                'url' => Benutzer::getUrl(),
            ];
        }

        // Auszahlungen von Fördermitteln (13.7): freigeben darf jede andere Person als die erfassende (I63)
        if (Gate::allows(Recht::AuslagenFreigeben->value) && Antragsliste::canAccess()) {
            $listen[] = [
                'titel' => 'Auszahlungen freigeben',
                'anzahl' => app(Auszahlungen::class)->freizugeben($userId),
                'url' => Antragsliste::getUrl(self::filter('ansicht', 'auszahlung')),
            ];
        }

        // Rückwirkende Änderungen am Beitrag (7.6): Nachforderung, Erstattung oder Verzicht entscheiden
        if (Beitragsklaerungsliste::canAccess()) {
            $listen[] = [
                'titel' => 'Beitrag rückwirkend geändert',
                'anzahl' => app(Beitragskorrekturen::class)->anzahl(),
                'url' => Beitragsklaerungsliste::getUrl(),
            ];
        }

        // Mahnwesen (7.7): fällige Mahnungen und Fälle für den Vorstand nach der letzten Stufe
        if (Mahnungsliste::canAccess()) {
            $faelle = app(Mahnungen::class)->faellig();
            $listen[] = [
                'titel' => 'Mahnungen fällig',
                'anzahl' => count(array_filter($faelle, fn (array $f): bool => $f['art'] === 'stufe')),
                'url' => Mahnungsliste::getUrl(),
            ];
            $listen[] = [
                'titel' => 'Beitragsrückstand: Vorlage an den Vorstand',
                'anzahl' => count(array_filter($faelle, fn (array $f): bool => $f['art'] === 'vorstand')),
                'url' => Mahnungsliste::getUrl(),
            ];
            // Ausbuchungen (7.10), die eine zweite Person freigibt (I63)
            if (Gate::allows(Recht::AusbuchungFreigeben->value)) {
                $listen[] = [
                    'titel' => 'Ausbuchungen freigeben',
                    'anzahl' => count(array_filter(app(Ausbuchungen::class)->wartend(), fn (\stdClass $a): bool => (int) $a->beantragt_von_id !== $userId)),
                    'url' => Mahnungsliste::getUrl(),
                ];
            }
        }

        return $listen;
    }

    /**
     * Die Listen nach Bereich gruppiert, in der Reihenfolge der Seitenleiste (Navigationskonzept, 18.11.2026). Den
     * Bereich liefert die Adresse: /verwaltung/<Bereich>/<Reiter>. Startseite und Zusammenfassung per E-Mail (11.3)
     * zeigen die Listen so, damit man sie in der Mail an derselben Stelle findet wie auf der Startseite.
     *
     * @template T of array{titel: string, anzahl: int, url: string}
     *
     * @param  list<T>  $listen
     * @return array<string, non-empty-list<T>> Bereichsname → Listen; was zu keinem Bereich passt, unter „Weitere“
     */
    public static function nachBereich(array $listen): array
    {
        $bereiche = [];
        foreach ([PostUndDokumente::class, Mitglieder::class, BeitraegeUndLastschrift::class, Kassenbuch::class,
            Bereiche\Spenden::class, VorstandUndAntraege::class, Vereinsleben::class, Verwaltung::class] as $cluster) {
            $name = $cluster::getNavigationLabel();
            $bereiche[$cluster::getSlug()] = $name instanceof Htmlable ? $name->toHtml() : $name;
        }
        // Start › Wiedervorlagen (/verwaltung/start/wiedervorlagen) gehört zum Bereich „Start“, vor allen anderen
        $bereiche = ['start' => 'Start'] + $bereiche;
        $gruppen = array_fill_keys(array_keys($bereiche), []);
        foreach ($listen as $l) {
            $teile = explode('/', trim((string) parse_url($l['url'], PHP_URL_PATH), '/'));
            $slug = $teile[1] ?? '';
            $gruppen[array_key_exists($slug, $bereiche) ? $slug : ''][] = $l;
        }
        $ergebnis = [];
        foreach ($gruppen as $slug => $gruppe) {
            if ($gruppe !== []) {
                $ergebnis[$bereiche[$slug] ?? 'Weitere'] = $gruppe;
            }
        }

        return $ergebnis;
    }

    /**
     * Adressteil, der in der Zielliste einen Auswahlfilter setzt.
     *
     * @return array{tableFilters: array<string, array{value: string}>}
     */
    public static function filter(string $filter, string $wert): array
    {
        return ['tableFilters' => [$filter => ['value' => $wert]]];
    }
}
