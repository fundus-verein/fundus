<?php

declare(strict_types=1);

use App\Formulare\Anfrageformulare;
use App\Http\Controllers\Formulare\Abbestellen;
use App\Http\Controllers\Formulare\Anfrage;
use App\Http\Controllers\Formulare\Antragszugang;
use App\Http\Controllers\Formulare\Bestaetigung;
use App\Http\Controllers\Formulare\Foerderantrag;
use App\Http\Controllers\Formulare\Foerderantragsentwurf;
use App\Http\Controllers\Formulare\Mitgliedsantrag;
use App\Http\Controllers\Formulare\Papierformular;
use App\Http\Controllers\Formulare\Pflichtseiten;
use App\Http\Controllers\Formulare\Regelwerkseiten;
use App\Http\Controllers\Formulare\Rueckfrageantwort;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

/*
 * Öffentliche Formulare ohne Konto (Fachkonzept 15.1, 15.4). Jede Anfrage, die eine E-Mail auslöst, ist
 * gedrosselt; zusätzlich schützen verstecktes Feld, Zeitstempel und Grenzen je Adresse (Formularschutz).
 * Ob ein Formular offen ist, entscheidet der Verein mit einem Schalter (Vereinsparameter formulare.*).
 */
Route::prefix('formulare')->name('formulare.')->middleware(['web'])->group(function (): void {
    Route::get('foerderantrag', [Foerderantrag::class, 'formular'])->name('foerderantrag');
    Route::post('foerderantrag', [Foerderantrag::class, 'absenden'])->middleware('throttle:formular');
    // Entwurf des Förderantrags (13.3): Zugang nur mit dem Link aus der E-Mail; Anlagen hochladen, einreichen
    Route::get('foerderantrag/entwurf/{token}', [Foerderantragsentwurf::class, 'zeigen'])->where('token', '[A-Za-z0-9]{48}')->name('entwurf');
    Route::post('foerderantrag/entwurf/{token}', [Foerderantragsentwurf::class, 'speichern'])->middleware('throttle:30,10')->where('token', '[A-Za-z0-9]{48}');
    Route::view('entwurf-gesendet', 'formulare.entwurf-gesendet')->name('entwurf-gesendet');
    Route::view('eingereicht', 'formulare.eingereicht')->name('eingereicht');
    // Antragstellerzugang (13.5, 15.3): Antwort auf eine Rückfrage, nur mit dem Link aus der E-Mail
    Route::get('rueckfrage/{token}', [Rueckfrageantwort::class, 'zeigen'])->where('token', '[A-Za-z0-9]{48}')->name('rueckfrage');
    Route::post('rueckfrage/{token}', [Rueckfrageantwort::class, 'antworten'])->middleware('throttle:10,10')->where('token', '[A-Za-z0-9]{48}');
    Route::get('antrag/{token}', [Antragszugang::class, 'zeigen'])->where('token', '[A-Za-z0-9]{48}')->name('antrag');
    Route::post('antrag/{token}', [Antragszugang::class, 'nachreichen'])->middleware('throttle:10,10')->where('token', '[A-Za-z0-9]{48}');
    Route::get('antrag/{token}/richtlinie', [Antragszugang::class, 'richtlinie'])->where('token', '[A-Za-z0-9]{48}')->name('antrag.richtlinie');
    Route::get('mitgliedsantrag', [Mitgliedsantrag::class, 'formular'])->name('mitgliedsantrag');
    Route::post('mitgliedsantrag', [Mitgliedsantrag::class, 'absenden'])->middleware('throttle:formular');
    foreach ([Anfrageformulare::KONTAKT, Anfrageformulare::SPENDE] as $art) {
        Route::get($art, [Anfrage::class, 'formular'])->defaults('art', $art)->name($art);
        Route::post($art, [Anfrage::class, 'absenden'])->defaults('art', $art)->middleware('throttle:formular');
    }
    Route::get('veranstaltung/{veranstaltung}', [Anfrage::class, 'formular'])->defaults('art', Anfrageformulare::VERANSTALTUNG)->whereNumber('veranstaltung')->name('veranstaltung');
    Route::post('veranstaltung/{veranstaltung}', [Anfrage::class, 'absenden'])->defaults('art', Anfrageformulare::VERANSTALTUNG)->middleware('throttle:formular')->whereNumber('veranstaltung');
    Route::get('abmelden/{anmeldung}', [Anfrage::class, 'abmeldenZeigen'])->middleware('signed')->whereNumber('anmeldung')->name('abmelden');
    Route::post('abmelden/{anmeldung}', [Anfrage::class, 'abmelden'])->middleware(['signed', 'throttle:10,1'])->whereNumber('anmeldung');
    Route::view('gesendet', 'formulare.gesendet')->name('gesendet');
    // Abmeldelink aus Rundbrief, Einladung und Spendenaufruf (11.3): unbefristet signiert, Knopf statt Klick auf den Link
    Route::get('abbestellen/{partner}/{zweck}', [Abbestellen::class, 'zeigen'])->middleware('signed')->whereNumber('partner')->where('zweck', '[a-z_]+')->name('abbestellen');
    // Ohne CSRF-Token: Mail-Programme schicken hierher „List-Unsubscribe=One-Click“ (RFC 8058, verlangt von Gmail und Yahoo
    // bei Massenversand). Schutz gibt die Signatur des Links; ohne sie antwortet die Route mit 403.
    Route::post('abbestellen/{partner}/{zweck}', [Abbestellen::class, 'abbestellen'])->middleware(['signed', 'throttle:10,1'])
        ->withoutMiddleware(ValidateCsrfToken::class)->whereNumber('partner')->where('zweck', '[a-z_]+');

    // Der Link in der Mail zeigt nur eine Seite mit Knopf: Virenscanner und Vorschaufunktionen der
    // Mail-Programme rufen Links ab, und das darf nichts bestätigen. Erst der Knopf (POST) tut es.
    Route::get('bestaetigen/{token}', [Bestaetigung::class, 'zeigen'])->where('token', '[A-Za-z0-9]{48}')->name('bestaetigen');
    Route::post('bestaetigen/{token}', [Bestaetigung::class, 'bestaetigen'])->middleware('throttle:10,1')->where('token', '[A-Za-z0-9]{48}');

    Route::get('papier/{art}', Papierformular::class)->where('art', '[a-z_]+')->middleware('throttle:10,1')->name('papier');
    Route::get('regelwerke', Regelwerkseiten::class)->name('regelwerke');
    Route::get('regelwerke/{fassung}', [Regelwerkseiten::class, 'wortlaut'])->whereNumber('fassung')->middleware('throttle:30,1')->name('regelwerk');
    Route::get('impressum', [Pflichtseiten::class, 'impressum'])->name('impressum');
    Route::get('datenschutz', [Pflichtseiten::class, 'datenschutz'])->name('datenschutz');
});
