<?php

declare(strict_types=1);

use App\Http\Controllers\Formulare\Pflichtseiten;
use App\Http\Controllers\Formulare\Regelwerkseiten;
use App\Http\Controllers\Portal\Anmeldung;
use App\Http\Controllers\Portal\Auslagen;
use App\Http\Controllers\Portal\Beitraege;
use App\Http\Controllers\Portal\Dateien;
use App\Http\Controllers\Portal\EmailStattBrief;
use App\Http\Controllers\Portal\Kennwort;
use App\Http\Controllers\Portal\Kontaktdaten;
use App\Http\Controllers\Portal\Mitgliedschaft;
use App\Http\Controllers\Portal\Registrierung;
use App\Http\Controllers\Portal\Spenden;
use App\Http\Controllers\Portal\Start;
use App\Http\Controllers\Portal\Veranstaltungen;
use App\Http\Controllers\Portal\Versammlungen;
use App\Http\Middleware\PortalAktiv;
use App\Http\Middleware\PortalAnmeldung;
use App\Http\Middleware\PortalFunktion;
use App\Portal\Portaladresse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Mitgliederportal (Fachkonzept 15.2), Blade ohne Fremdressourcen (15.4). Nur erreichbar, wenn der Verein
 * es eingeschaltet hat. Anfragen, die E-Mails auslösen oder Kennwörter prüfen, sind gedrosselt.
 *
 * Mit PORTAL_URL liegt das Portal unter einem eigenen Hostnamen (App\Portal\Portaladresse): Die Routen gelten dann
 * nur für diesen Host, und route('portal.…') baut Links, auch signierte und die in E-Mails, mit diesem Host. Der
 * Pfad /portal bleibt. Gelesen wird PORTAL_URL beim Registrieren der Routen, im Container also bei route:cache.
 */
$portalhost = Portaladresse::host();
// Einzelne Funktionen schaltet der Verein ab (App\Portal\Portalfunktionen, 15.2): dann 404 (27.11.2026)
$portal = Route::prefix('portal')->name('portal.')->middleware(['web', PortalAktiv::class]);
if ($portalhost !== null) {
    $portal->domain($portalhost);
}
$portal->group(function (): void {
    Route::get('anmelden', [Anmeldung::class, 'formular'])->name('anmelden');
    Route::post('anmelden', [Anmeldung::class, 'anmelden'])->middleware('throttle:10,1')->middleware(PortalFunktion::class.':kennwort');
    Route::post('anmeldelink', [Anmeldung::class, 'linkAnfordern'])->middleware('throttle:5,1')->name('anmeldelink.anfordern')->middleware(PortalFunktion::class.':anmeldelink');
    // Links aus E-Mails: GET zeigt nur einen Knopf, erst POST löst ein (Mail-Scanner rufen Links ab, M2)
    Route::get('anmeldelink/{user}', [Anmeldung::class, 'linkZeigen'])->middleware('signed')->whereNumber('user')->name('anmeldelink')->middleware(PortalFunktion::class.':anmeldelink');
    Route::post('anmeldelink/{user}', [Anmeldung::class, 'linkEinloesen'])->middleware(['signed', 'throttle:10,1'])->whereNumber('user')->middleware(PortalFunktion::class.':anmeldelink');
    Route::get('anmeldelink-person/{partner}', [Anmeldung::class, 'linkZeigen'])->middleware('signed')->whereNumber('partner')->name('anmeldelink.person')->middleware(PortalFunktion::class.':anmeldelink');
    Route::post('anmeldelink-person/{partner}', [Anmeldung::class, 'personLinkEinloesen'])->middleware(['signed', 'throttle:10,1'])->whereNumber('partner')->middleware(PortalFunktion::class.':anmeldelink');
    Route::get('kennwort/{user}', [Kennwort::class, 'formular'])->middleware('signed')->whereNumber('user')->name('kennwort.setzen')->middleware(PortalFunktion::class.':kennwort');
    Route::post('kennwort/{user}', [Kennwort::class, 'setzen'])->middleware(['signed', 'throttle:10,1'])->whereNumber('user')->middleware(PortalFunktion::class.':kennwort');
    Route::get('registrieren', [Registrierung::class, 'formular'])->name('registrieren')->middleware(PortalFunktion::class.':kennwort');
    Route::post('registrieren', [Registrierung::class, 'anfordern'])->middleware('throttle:5,1')->middleware(PortalFunktion::class.':kennwort');
    Route::get('registrieren/{partner}', [Registrierung::class, 'kennwortFormular'])->middleware('signed')->whereNumber('partner')
        ->name('registrieren.abschliessen')->middleware(PortalFunktion::class.':kennwort');
    Route::post('registrieren/{partner}', [Registrierung::class, 'abschliessen'])->middleware(['signed', 'throttle:10,1'])->whereNumber('partner')->middleware(PortalFunktion::class.':kennwort');
    Route::view('gesendet', 'portal.gesendet')->name('gesendet');
    // Pflichtseiten auch unter dem Portalhost (15.4): sonst führte die Fußzeile mit eigener PORTAL_URL auf den Host der
    // Verwaltung und verriete ihn (27.11.2026). Derselbe Text wie unter /formulare, ohne Anmeldung.
    Route::get('impressum', [Pflichtseiten::class, 'impressum'])->name('impressum');
    Route::get('datenschutz', [Pflichtseiten::class, 'datenschutz'])->name('datenschutz');
    Route::get('satzung', Regelwerkseiten::class)->name('satzung');
    Route::get('satzung/{fassung}', [Regelwerkseiten::class, 'wortlaut'])->whereNumber('fassung')->middleware('throttle:30,1')->name('satzung.fassung');
    // „Post lieber per E-Mail?“ hinter dem QR-Code auf Briefen (15.2, 11.4): ohne Anmeldung, jeder Aufruf mit Code gedrosselt
    Route::get('email-statt-brief/{code?}', [EmailStattBrief::class, 'formular'])->middleware('throttle:20,1')
        ->where('code', '[A-Za-z0-9-]{1,30}')->name('email-statt-brief');
    // Laravel zählt alle Aufrufe einer Adresse zusammen; der Weg über Code, Auswahl und eine Korrektur braucht mehr als fünf
    Route::post('email-statt-brief', [EmailStattBrief::class, 'anfordern'])->middleware('throttle:15,1')->name('email-statt-brief.anfordern');
    Route::get('email-statt-brief-bestaetigen', [EmailStattBrief::class, 'bestaetigenZeigen'])->middleware('signed')->name('email-statt-brief.bestaetigen');
    Route::post('email-statt-brief-bestaetigen', [EmailStattBrief::class, 'bestaetigen'])->middleware(['signed', 'throttle:10,1']);

    Route::middleware(PortalAnmeldung::class)->group(function (): void {
        Route::get('/', Start::class)->name('start');
        Route::post('merkmale', [Start::class, 'merkmalSpeichern'])->name('merkmale');
        Route::post('kennwort', [Kennwort::class, 'anfordern'])->middleware('throttle:5,1')->name('kennwort.anfordern')->middleware(PortalFunktion::class.':kennwort');
        Route::get('beitraege', Beitraege::class)->name('beitraege')->middleware(PortalFunktion::class.':beitraege');
        Route::get('auslagen', Auslagen::class)->name('auslagen')->middleware(PortalFunktion::class.':auslagen');
        Route::post('auslagen', [Auslagen::class, 'einreichen'])->middleware('throttle:10,1')->middleware(PortalFunktion::class.':auslagen');
        Route::get('mitgliedschaft', Mitgliedschaft::class)->name('mitgliedschaft');
        Route::get('regelwerke/{fassung}', [Mitgliedschaft::class, 'regelwerk'])->whereNumber('fassung')->name('regelwerk');
        Route::post('mitgliedschaft/kuendigen', [Mitgliedschaft::class, 'kuendigen'])->middleware('throttle:5,1')->name('mitgliedschaft.kuendigen')->middleware(PortalFunktion::class.':kuendigung');
        Route::post('mitgliedschaft/beitrag', [Mitgliedschaft::class, 'beitrag'])->middleware('throttle:10,1')->name('mitgliedschaft.beitrag')->middleware(PortalFunktion::class.':beitrag_aendern');
        Route::post('mitgliedschaft/einwilligung', [Mitgliedschaft::class, 'einwilligung'])->middleware('throttle:10,1')->name('mitgliedschaft.einwilligung')->middleware(PortalFunktion::class.':einwilligungen');
        Route::get('einwilligung/bestaetigen', [Mitgliedschaft::class, 'einwilligungZeigen'])->middleware('signed')->name('einwilligung.bestaetigen')->middleware(PortalFunktion::class.':einwilligungen');
        Route::post('einwilligung/bestaetigen', [Mitgliedschaft::class, 'einwilligungBestaetigen'])->middleware(['signed', 'throttle:10,1'])->middleware(PortalFunktion::class.':einwilligungen');
        Route::get('mitgliedschaft/bescheinigung', [Mitgliedschaft::class, 'bescheinigung'])->middleware('throttle:10,1')->name('mitgliedschaft.bescheinigung')->middleware(PortalFunktion::class.':bescheinigung');
        Route::post('mitgliedschaft/export', [Mitgliedschaft::class, 'export'])->middleware('throttle:3,10')->name('mitgliedschaft.export')->middleware(PortalFunktion::class.':datenexport');
        Route::post('mitgliedschaft/name', [Mitgliedschaft::class, 'name'])->middleware('throttle:5,1')->name('mitgliedschaft.name')->middleware(PortalFunktion::class.':name_aendern');
        Route::get('versammlung', Versammlungen::class)->name('versammlung')->middleware(PortalFunktion::class.':versammlung');
        Route::post('versammlung/{versammlung}/anmelden', [Versammlungen::class, 'anmelden'])->middleware('throttle:20,1')->whereNumber('versammlung')->name('versammlung.anmelden')->middleware(PortalFunktion::class.':versammlung');
        Route::post('versammlung/{versammlung}/antrag', [Versammlungen::class, 'antrag'])->middleware('throttle:10,1')->whereNumber('versammlung')->name('versammlung.antrag')->middleware(PortalFunktion::class.':versammlung_antraege');
        Route::post('versammlung/{versammlung}/abmelden', [Versammlungen::class, 'abmelden'])->middleware('throttle:20,1')->whereNumber('versammlung')->name('versammlung.abmelden')->middleware(PortalFunktion::class.':versammlung');
        Route::get('dateien', Dateien::class)->name('dateien')->middleware(PortalFunktion::class.':dateien');
        Route::get('dateien/{datei}', [Dateien::class, 'datei'])->whereNumber('datei')->middleware('throttle:30,1')->name('datei')->middleware(PortalFunktion::class.':dateien');
        Route::get('spenden', Spenden::class)->name('spenden')->middleware(PortalFunktion::class.':spenden');
        Route::get('spenden/bestaetigung/{bestaetigung}', [Spenden::class, 'bestaetigung'])->whereNumber('bestaetigung')->middleware('throttle:20,1')->name('spenden.bestaetigung')->middleware(PortalFunktion::class.':spenden');
        Route::get('veranstaltungen', Veranstaltungen::class)->name('veranstaltungen')->middleware(PortalFunktion::class.':veranstaltungsseite');
        Route::post('veranstaltungen/{veranstaltung}/anmelden', [Veranstaltungen::class, 'anmelden'])->middleware('throttle:20,1')->whereNumber('veranstaltung')->name('veranstaltung.anmelden')->middleware(PortalFunktion::class.':veranstaltungen');
        Route::post('veranstaltungen/{veranstaltung}/abmelden', [Veranstaltungen::class, 'abmelden'])->middleware('throttle:20,1')->whereNumber('veranstaltung')->name('veranstaltung.abmelden')->middleware(PortalFunktion::class.':veranstaltungen');
        Route::post('kalender', [Veranstaltungen::class, 'kalenderAbo'])->middleware('throttle:10,1')->name('kalender')->middleware(PortalFunktion::class.':veranstaltungsseite');
        Route::post('kalender/beenden', [Veranstaltungen::class, 'kalenderBeenden'])->middleware('throttle:10,1')->name('kalender.beenden')->middleware(PortalFunktion::class.':veranstaltungsseite');
        Route::post('dienste/{dienst}/uebernehmen', [Veranstaltungen::class, 'uebernehmen'])->middleware('throttle:20,1')->whereNumber('dienst')->name('dienst.uebernehmen')->middleware(PortalFunktion::class.':helferdienste');
        Route::post('dienste/{dienst}/absagen', [Veranstaltungen::class, 'absagen'])->middleware('throttle:20,1')->whereNumber('dienst')->name('dienst.absagen')->middleware(PortalFunktion::class.':helferdienste');
        Route::get('kontaktdaten', Kontaktdaten::class)->name('kontaktdaten')->middleware(PortalFunktion::class.':kontaktdaten');
        // Vorschläge beim Tippen (18.7): Der Browser fragt Fundus, das im eigenen Adressverzeichnis sucht; gedrosselt wie in der Verwaltung üblich
        Route::get('kontaktdaten/adressvorschlaege', [Kontaktdaten::class, 'adressvorschlaege'])->middleware('throttle:60,1')
            ->name('kontaktdaten.adressvorschlaege')->middleware(PortalFunktion::class.':anschrift_aendern');
        Route::post('kontaktdaten/anschrift', [Kontaktdaten::class, 'anschriftSpeichern'])->middleware('throttle:20,1')->name('kontaktdaten.anschrift')->middleware(PortalFunktion::class.':anschrift_aendern');
        Route::post('kontaktdaten/email', [Kontaktdaten::class, 'emailAnfordern'])->middleware('throttle:5,1')->name('kontaktdaten.email')->middleware(PortalFunktion::class.':email_aendern');
        Route::get('kontaktdaten/email/bestaetigen', [Kontaktdaten::class, 'emailBestaetigenZeigen'])->middleware('signed')->name('kontaktdaten.email.bestaetigen')->middleware(PortalFunktion::class.':email_aendern');
        Route::post('kontaktdaten/email/bestaetigen', [Kontaktdaten::class, 'emailBestaetigen'])->middleware(['signed', 'throttle:10,1'])->middleware(PortalFunktion::class.':email_aendern');
        Route::post('kontaktdaten/bank', [Kontaktdaten::class, 'bankSpeichern'])->middleware('throttle:10,1')->name('kontaktdaten.bank')->middleware(PortalFunktion::class.':bank_aendern');
        Route::post('abmelden', [Anmeldung::class, 'abmelden'])->name('abmelden');
    });
});

/*
 * Kurzweg für Briefe: Auf dem Brief steht https://<portal>/p, im QR-Code https://<portal>/p/CODE (27.11.2026).
 * Kürzer zum Abtippen als /portal/email-statt-brief, und der QR-Code wird weniger dicht. Leitet nur weiter, damit
 * die Seite eine Adresse behält; gedrosselt wie die Seite selbst. Ohne PORTAL_URL liegt /p unter APP_URL.
 */
$kurzweg = Route::middleware(['web', PortalAktiv::class]);
if ($portalhost !== null) {
    $kurzweg->domain($portalhost);
}
$kurzweg->get('p/{code?}', fn (?string $code = null) => redirect()->route('portal.email-statt-brief', $code === null ? [] : ['code' => $code]))
    ->middleware('throttle:20,1')->where('code', '[A-Za-z0-9-]{1,30}')->name('portal.kurzweg');

/*
 * Alte Portaladressen unter APP_URL (Lesezeichen, QR-Codes auf Briefen, Links in älteren E-Mails) führen auf die
 * eigene Portaladresse, mit Pfad und Abfrage. Das Ziel kommt aus der Konfiguration, nie aus der Anfrage (H1).
 * Vorübergehend (302), damit Browser sich nichts merken, falls PORTAL_URL wieder entfällt. Signierte Links aus der
 * Zeit vor der Umstellung kommen so zwar an, ihre Signatur gilt aber nur für die alte Adresse: Sie enden mit 403,
 * und die Person fordert einen neuen Link an (sie gelten ohnehin nur Minuten bis Stunden).
 */
if ($portalhost !== null && Portaladresse::verwaltungshost() !== '') {
    Route::domain(Portaladresse::verwaltungshost())->get('portal/{pfad?}', fn (Request $request) => redirect(
        Portaladresse::url().'/'.$request->path().($request->getQueryString() !== null ? '?'.$request->getQueryString() : ''),
        302,
    ))->where('pfad', '.*');
}
