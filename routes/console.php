<?php

declare(strict_types=1);

use App\Ablage\Exportanforderungen;
use App\Adressen\Adressverzeichnisstand;
use App\Adressen\Massenabgleich;
use App\Betrieb\Hintergrunddienst;
use App\Betrieb\Zwischenspeicher;
use App\Dokumente\Eingang\KiLesungen;
use App\Jobs\PostfachAbrufen;
use App\Veranstaltungen\Helfererinnerung;
use App\Vorstand\Einladungsnachlauf;
use Illuminate\Support\Facades\Schedule;

// Lebenszeichen des Hintergrunds, jede Minute (App\Betrieb\Hintergrunddienst, 7.12.2026): Bleibt es aus, zeigt
// die Verwaltung einen roten Streifen. Darin steht auch, ob der Hintergrund mit Mistral oder lokal liest (11.9, E-42);
// er hat eine eigene Umgebung, die Einrichtung zeigt so, womit die Aufträge wirklich laufen.
Schedule::call(fn () => app(Hintergrunddienst::class)->zeitplanMelden())->everyMinute()->name('hintergrund-lebenszeichen');

// Vereinspostfach alle fünf Minuten abrufen (Fachkonzept 11.6). Der Zeitplan läuft im Compose-Dienst
// „hintergrund“ (php artisan schedule:work); ohne POSTFACH_HOST tut der Job nichts.
Schedule::job(new PostfachAbrufen)->everyFiveMinutes()->name('postfach-abrufen');

// Unbestätigte Eingänge der öffentlichen Formulare nach Ablauf des Links löschen (Fachkonzept 15.4)
Schedule::command('fundus:formulare-aufraeumen')->dailyAt('03:30')->name('formulare-aufraeumen');

// Protokoll der Postfachabrufe nach der Frist aus postfach.lauf_aufbewahrung_tage löschen (Fachkonzept 11.6, 18.1)
Schedule::command('fundus:postfach-laeufe-aufraeumen')->dailyAt('03:35')->name('postfach-laeufe-aufraeumen');

// Anmeldeprotokoll nach der Frist aus anmeldung.protokoll_aufbewahren_tage löschen (Fachkonzept 17.4, 17.5)
Schedule::command('fundus:anmeldeprotokoll-aufraeumen')->dailyAt('03:40')->name('anmeldeprotokoll-aufraeumen');
// Zugriffsprotokoll nach den Fristen aus datenschutz.zugriffsprotokoll_*_tage löschen (Fachkonzept 17.4, 18.1)
Schedule::command('fundus:zugriffsprotokoll-aufraeumen')->dailyAt('03:45')->name('zugriffsprotokoll-aufraeumen');

// Netz für den E-Mail-Versand (Fachkonzept 11.3): stößt eine Welle an, wenn E-Mails ausstehen, etwa am
// Versandtag einer vorbereiteten Aussendung oder nachdem eine Welle an einem Fehler gescheitert ist.
Schedule::command('fundus:nachrichten-versenden --nur-anstossen')->everyTenMinutes()->name('nachrichten-anstossen')->withoutOverlapping();

// Prüfwert des Änderungsprotokolls (Fachkonzept 5.3, E-05): prüft täglich, meldet im Takt und auf dem Weg
// aus den Vereinsparametern protokoll.pruefwert_melden, _intervall, _weg und _empfaenger
Schedule::command('fundus:protokoll-pruefen --melden')->dailyAt('06:15')->name('protokoll-pruefwert');

// Nachkontrolle (Fachkonzept I64): Vorgänge ohne Zweitfreigabe kurz danach an den Empfänger melden
Schedule::command('fundus:nachkontrolle-melden')->everyTenMinutes()->name('nachkontrolle-melden')->withoutOverlapping();

// Technische Reste mit personenbezogenen Daten nicht unbegrenzt aufheben (Audit 20.11.2026, B-08, DSGVO Art. 5):
// gescheiterte Hintergrundaufträge (enthalten z. B. die E-Mail-Adresse einer Portal-Anfrage) nach 30 Tagen,
// abgelaufene Links zum Kennwort-Setzen täglich. Schutzregel, darum fest (Fachkonzept 5.12).
Schedule::command('queue:prune-failed --hours=720')->dailyAt('03:50')->name('gescheiterte-auftraege-aufraeumen');
Schedule::command('auth:clear-resets')->dailyAt('03:55')->name('kennwortlinks-aufraeumen');
// Abgelaufene Einträge des Datenbank-Zwischenspeichers (Drosselzähler mit IP-Adressen), siehe App\Betrieb\Zwischenspeicher
Schedule::call(fn () => app(Zwischenspeicher::class)->abgelaufeneLoeschen())->dailyAt('03:57')->name('zwischenspeicher-aufraeumen');

// Externe Ablage (Fachkonzept 18.5, docs/technik/ablage.md): Dokumente alle 15 Minuten, Import-Ordner alle fünf
// Minuten, Vereins-Export jede Nacht, wenn er nach ablage.export_rhythmus fällig ist. Ohne Ziel in der .env tun die
// Befehle nichts. Ist das Ziel nicht erreichbar, holt der nächste Lauf nach.
Schedule::command('fundus:ablage-dokumente')->everyFifteenMinutes()->name('ablage-dokumente')->withoutOverlapping();
Schedule::command('fundus:ablage-import')->everyFiveMinutes()->name('ablage-import')->withoutOverlapping();
Schedule::command('fundus:ablage-export')->dailyAt('03:15')->name('ablage-export')->withoutOverlapping();
// Freigabeprüfung (25.11.2026): jede Nacht vor dem Export die Rechte lesen, nur lesend; falsche Freigaben
// erscheinen in der Arbeitsliste „Ablage-Freigabe falsch“
Schedule::command('fundus:ablage-pruefen')->dailyAt('03:10')->name('ablage-pruefen')->withoutOverlapping();

// Ausgang (Fachkonzept 11.3): Ersteller an Nachrichten erinnern, die länger als
// kommunikation.ausgang_erinnerung_stunden auf die Freigabe warten (21.11.2026)
Schedule::command('fundus:ausgang-erinnern')->everyTenMinutes()->name('ausgang-erinnern')->withoutOverlapping();

// Zusammenfassung „Zu erledigen“ per E-Mail (Fachkonzept 11.3; 24.11.2026): wer laut Takt dran ist, bekommt die
// offenen Arbeitslisten ab kommunikation.zusammenfassung_stunde, höchstens einmal am Tag
Schedule::command('fundus:zusammenfassungen-versenden')->everyTenMinutes()->name('zusammenfassungen-versenden')->withoutOverlapping();

// KI-Vorbelegung der Aufnahmemaske (Fachkonzept 11.9, E-15; 21.11.2026): neue Beitrittserklärungen im
// Hintergrund auslesen, damit der Vorschlag beim Öffnen der Maske bereitliegt. Ohne KI_URL tut der Befehl nichts.
// Ein Lauf kann einige Minuten rechnen (CPU), darum ohne Überlappung und im Hintergrund, damit er die anderen
// Aufgaben des Zeitplans (Postfach, Versand) nicht aufhält.
Schedule::command('fundus:aufnahmevorschlaege')->everyMinute()->name('aufnahmevorschlaege')->withoutOverlapping(30)->runInBackground();

// Neue Eingänge lesen (Seiten, Teile, Art) und Belegfelder vorschlagen (10.6.1, 11.9). Wie oben: rechnet auf der CPU.
Schedule::command('fundus:eingang-erkennen')->everyMinute()->name('eingang-erkennen')->withoutOverlapping(30)->runInBackground();

// Lesungen des Bildmodells nach 90 Tagen löschen (E-43, Datenminimierung)
Schedule::call(fn () => app(KiLesungen::class)->aufraeumen())->dailyAt('03:45')->name('ki-lesungen-aufraeumen');

// Eigenbelege als PDF (Fachkonzept 10.6, 23.11.2026): holt das Blatt für Eigenbelege von vor dieser Fassung
// automatisch nach; neue bekommen es beim Anlegen. Findet der Lauf nichts, ist er sofort fertig.
Schedule::command('fundus:eigenbelege-nacherstellen')->hourly()->name('eigenbelege-nacherstellen')->withoutOverlapping();

// Seitenzahl der Dokumente (Fachkonzept 11.7, 23.11.2026): zählt die Seiten älterer PDFs und Fotos nach; neue
// Versionen bekommen sie beim Ablegen. Findet der Lauf nichts, ist er sofort fertig.
Schedule::command('fundus:seitenzahlen-nachtragen')->hourly()->name('seitenzahlen-nachtragen')->withoutOverlapping();

// Abgelaufene Vereins-Exporte löschen (18.4 a)
Schedule::call(fn () => app(Exportanforderungen::class)->aufraeumen())->hourly()->name('vereinsexport-aufraeumen');

// Erinnerung an Helferdienste (14.2)
Schedule::call(fn () => app(Helfererinnerung::class)->lauf())->hourlyAt(7)->between('8:00', '20:00')->name('helfererinnerung')->withoutOverlapping();

// Unzustellbare Einladungen zur Mitgliederversammlung per Brief nachsenden, auch nach Ablehnung schon beim Versand (14.1)
Schedule::call(fn () => app(Einladungsnachlauf::class)->lauf())->everyTenMinutes()->name('einladung-nachlauf')->withoutOverlapping();

// Adressabgleich im Hintergrund (Fachkonzept 18.7 Nr. 2; 30.11.2026): Die Schritte legen sich selbst in die
// Warteschlange. Reißt die Kette ab (Neustart des Dienstes, verlorener Job), stößt dieses Netz einen offenen Lauf
// wieder an.
Schedule::call(fn () => app(Massenabgleich::class)->anstossen())->everyTenMinutes()->name('adressabgleich-anstossen');

// Adressverzeichnis (18.7, E-55): beim ersten Mal und danach monatlich aus dem OpenStreetMap-Auszug laden, nur mit
// ADRESSVERZEICHNIS_QUELLE. Jede Nacht fragen, damit ein gescheiterter Lauf am nächsten Tag nachgeholt wird. Im
// Hintergrund, weil ein Lauf eine Viertelstunde und mehr dauert und die übrigen Aufgaben nicht aufhalten soll.
Schedule::command('fundus:adressverzeichnis-laden --wenn-faellig')->dailyAt(Adressverzeichnisstand::LADEZEIT)->name('adressverzeichnis-laden')
    ->when(fn (): bool => app(Adressverzeichnisstand::class)->ladenErwuenscht())->withoutOverlapping(300)->runInBackground();

// SEPA-Mandate, die 36 Monate ohne Lastschrift waren, jede Nacht als „verfallen“ vermerken (8.2; 30.11.2026), nicht
// erst beim nächsten Lastschriftlauf
Schedule::command('fundus:mandate-verfall')->dailyAt('02:40')->name('mandate-verfall')->withoutOverlapping();

// Festschreiben am letzten Tag der Frist (Fachkonzept 10.8, I50; 30.11.2026). Wirkt nur mit dem
// Vereinsparameter kassenbuch.festschreibung_automatisch (Vorgabe aus); spät am Abend, damit der Tag noch zum
// Nacharbeiten bleibt und die Buchung trotzdem in der Frist festgeschrieben ist.
Schedule::command('fundus:festschreiben-nach-frist')->dailyAt('23:30')->name('festschreiben-nach-frist')->withoutOverlapping();

// Adressabgleich regelmäßig (18.7; 30.11.2026): alle adresspruefung.abgleich_monate Monate ein neuer Lauf, 0 = nur
// von Hand. Nachts; der Lauf selbst geht in Schritten weiter.
Schedule::call(fn () => app(Massenabgleich::class)->regelmaessig(now()->toDateString()))->dailyAt('01:20')->name('adressabgleich-regelmaessig');

// Bankabruf (Fachkonzept 10.7, 8.12.2026): Dateien des Bank-Containers jede Minute einlesen und zu den Uhrzeiten aus
// „Bankabruf: Uhrzeiten“ einen Abruf anfordern. Ohne Container (Compose-Profil „bank“) tut das nichts.
Schedule::command('fundus:bankabruf')->everyMinute()->name('bankabruf')->withoutOverlapping(10);
