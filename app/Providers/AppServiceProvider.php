<?php

declare(strict_types=1);

namespace App\Providers;

use App\Berichte\Pruefzeitraum;
use App\Betrieb\Hintergrunddienst;
use App\Datenschutz\GesperrtePersonen;
use App\Dokumente\Erkennung\GewaehlterTexterkenner;
use App\Dokumente\Erkennung\GewaehltesSprachmodell;
use App\Dokumente\Erkennung\Sprachmodell;
use App\Dokumente\Erkennung\Texterkenner;
use App\Dokumente\Stapel\PhpQrLeser;
use App\Dokumente\Stapel\QrLeser;
use App\Filament\Aenderungsmarkierung;
use App\Filament\Ausgangshinweis;
use App\Filament\Codeeingabe;
use App\Filament\Dialogknopf;
use App\Filament\Einstellungsknopf;
use App\Filament\Erlaeuterung;
use App\Filament\GesperrteVerbergen;
use App\Filament\Handbuchhilfe;
use App\Filament\Rechtehinweis;
use App\Filament\Reiterzaehler;
use App\Filament\Schnellsuche;
use App\Filament\Spaltenfilter\SpaltenfilterKopf;
use App\Filament\Tabelle\Zeilenmenue;
use App\Filament\Tastatur;
use App\Filament\Vorbelegung;
use App\Formulare\Absendernetz;
use App\Http\Middleware\Drossel;
use App\Jobs\GesendeteMailAblegen;
use App\Models\User;
use App\Portal\Kennwortstand;
use App\Postfach\ImapPostfach;
use App\Postfach\Postfachtreiber;
use App\Support\Datenbank\SavepointFreigabe;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\WarteschlangeBenutzer;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Abmeldeantwort;
use App\Zugang\AnmeldeereignisseProtokollieren;
use App\Zugang\Berechtigungen;
use App\Zugang\KennwortNachricht;
use App\Zugang\Kennwortregel;
use App\Zugang\Kontoanbieter;
use App\Zugang\Recht;
use Filament\Actions\ActionGroup;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Rechte werden je Anfrage einmal gelesen und gemerkt. "scoped" setzt das je Anfrage und je
        // Auftrag der Warteschlange zurück. Fundus läuft heute ohne Worker-Betrieb von FrankenPHP
        // (Caddyfile: php_server ohne worker); mit ihm bliebe das ebenso richtig.
        $this->app->scoped(Berechtigungen::class);
        // Menü „⋮“ je Tabellenzeile erst beim Öffnen aufbauen; ActionGroup::make() holt die Klasse aus dem Container
        $this->app->bind(ActionGroup::class, Zeilenmenue::class);
        // Vereinsparameter merken sich ihre Zeitreihen je Anfrage (Messung 1.12.2026: ein Fünftel aller Abfragen)
        $this->app->scoped(Vereinsparameter::class);
        // Prüfungszeiträume je Anfrage einmal lesen (Messung 6.12.2026: Statistik 216 von 345 Abfragen)
        $this->app->scoped(Pruefzeitraum::class);
        // Gesperrte Personen (Art. 18) fragt jede Liste ab; je Anfrage einmal lesen
        $this->app->scoped(GesperrtePersonen::class);
        // Abmelden leert den Browser-Zwischenspeicher für Fundus (Clear-Site-Data, E-54)
        $this->app->bind(LogoutResponse::class, Abmeldeantwort::class);
        // Deutsche E-Mail zum Kennwort statt der englischen Laravel-Vorlage (Filament holt sie über den Container)
        $this->app->bind(ResetPassword::class, KennwortNachricht::class);

        // QR-Codes auf Scan-Seiten lesen (11.9): heute mit einer reinen PHP-Bibliothek, austauschbar
        $this->app->bind(QrLeser::class, PhpQrLeser::class);
        // Lokal oder Mistral (EU), wie der Verein es einstellt (dokumente.ki_ocr_dienst; 23.11.2026)
        $this->app->bind(Texterkenner::class, GewaehlterTexterkenner::class);
        $this->app->bind(Sprachmodell::class, GewaehltesSprachmodell::class);

        // Vereinspostfach (11.6, E-16): heute IMAP; ein anderer Postfachtyp braucht nur einen zweiten Treiber
        $this->app->bind(Postfachtreiber::class, fn (): Postfachtreiber => ImapPostfach::ausEinstellungen());
    }

    public function boot(): void
    {
        // Anmeldung gegen users mit Vorgang im Änderungsprotokoll für Laravels eigene Schreibzugriffe (E-07)
        Auth::provider('fundus', fn ($app, array $config): Kontoanbieter => new Kontoanbieter($app['hash'], $config['model']));

        // Öffentliche Formulare: 5 Absendungen je 10 Minuten und Absender, bei IPv6 je /64-Netz (15.4, Fuzzing 30.11.2026, F13),
        // je Formular ein eigener Zähler (Drossel)
        RateLimiter::for('formular', fn (Request $request): Limit => Limit::perMinutes(10, 5)->by(Drossel::schluessel($request)));
        // Schnittstelle (13.3): je Absendernetz, vor der Tokenprüfung; eine Plattform schickt selten mehr als einige Anträge am Tag
        RateLimiter::for('schnittstelle', fn (Request $request): Limit => Limit::perMinute(30)->by(Absendernetz::schluessel($request->ip())));

        Livewire::component('einstellungsknopf', Einstellungsknopf::class);
        Livewire::component('handbuchhilfe', Handbuchhilfe::class);
        Livewire::component('schnellsuche', Schnellsuche::class);
        Livewire::component('ausgangshinweis', Ausgangshinweis::class);

        // Orange für den Status „aktiv/gekündigt“ (App\Mitglieder\Statusanzeige), neben Gelb für „beantragt“
        FilamentColor::register(['orange' => Color::Orange]);

        // Jedes Recht der Matrix ist eine Laravel-Fähigkeit:  Gate::allows('kassenbuch_buchen')
        // oder  $user->can(Recht::KassenbuchBuchen->value). Maßgeblich ist der heutige Tag.
        foreach (Recht::cases() as $recht) {
            Gate::define($recht->value, fn (User $user): bool => ! $user->istGesperrt()
                && app(Berechtigungen::class)->darf($user->id, $recht, now()->toDateString()));
        }

        Event::subscribe(AnmeldeereignisseProtokollieren::class);

        // Jobs im Hintergrund schreiben im Änderungsprotokoll unter dem Benutzer, der sie ausgelöst hat
        WarteschlangeBenutzer::registrieren();
        // Nach jeder Änderung zählen die Reiter der Person beim nächsten Zeichnen frisch (30.11.2026)
        Kontext::beobachten('reiterzaehler', Reiterzaehler::veraltet(...));

        // Lebenszeichen der Arbeiter für den Streifen „Hintergrunddienst läuft nicht“ (7.12.2026). Looping kommt vor
        // jedem Griff in die Warteschlange; der Rückgabewert muss null bleiben, false hielte den Arbeiter an.
        Event::listen(Looping::class, function (Looping $ereignis): void {
            Hintergrunddienst::arbeiterMelden((string) $ereignis->queue);
        });

        // Jede versendete Mail bekommt eine Kopie im Ordner „Gesendet“ des Vereinspostfachs (11.3)
        Event::listen(MessageSent::class, fn (MessageSent $ereignis) => GesendeteMailAblegen::nachVersand($ereignis));

        // Portalsitzung an das Kennwort binden: ein neues meldet andere Geräte ab
        Event::listen(Login::class, Kennwortstand::anmelden(...));
        // Eine Kennwortregel für Verwaltung (Filament nutzt Password::default()) und Portal (M3)
        Kennwortregel::registrieren();

        // Links (auch in E-Mails) entstehen aus APP_URL, nie aus dem Host der Anfrage (Sicherheitsprüfung
        // 19.11.2026, H1). Nur in der Entwicklung nicht: Codespaces haben wechselnde Adressen.
        if (! $this->app->environment('local')) {
            $wurzel = rtrim((string) config('app.url'), '/');
            URL::forceRootUrl($wurzel);
            if (str_starts_with($wurzel, 'https://')) {
                URL::forceScheme('https');
            }
        }

        // Verschachtelte Transaktionen geben ihren Savepoint frei; sonst werden lange Vorgänge wie der
        // Altdatenimport mit jeder Zeile langsamer
        SavepointFreigabe::registrieren();

        // Erläuterungen als i-Symbol mit Tooltip, für alle Masken gleich
        Erlaeuterung::registrieren();
        // ->recht(Recht::X) an Aktionen: ausgegraut mit Hinweis statt versteckt
        Rechtehinweis::registrieren();
        // Namen gesperrter Personen (Art. 18) in jeder Seite durch „gesperrte Person“ ersetzen
        GesperrteVerbergen::registrieren();
        // Knöpfe unter Dialogen: Hauptknopf heißt wie die Aktion, dann „Abbrechen“; ->endgueltig() für Rot
        Dialogknopf::registrieren();
        // ->vorbelegen() statt ->vorbelegen(): Dialoge behalten die ->default()-Vorschläge ihrer Felder
        Vorbelegung::registrieren();

        // Geänderte Felder in Dialogen gelb hinterlegen (Feldpfad für den Browser + Skript)
        Aenderungsmarkierung::registrieren();
        Codeeingabe::registrieren();
        // Tastenkürzel: Knöpfe für die Tasten markieren (resources/js/tastatur.js)
        Tastatur::registrieren();
        // Filter im Spaltenkopf wie in Excel (Trichter, App\Filament\Spaltenfilter)
        SpaltenfilterKopf::registrieren();

        // Favicon (public/favicon.svg, .ico als Rückfall), vom eigenen Server. Das Symbol für Startbildschirm und
        // installierte App setzt VerwaltungPanelProvider (Vereinslogo, App\Http\Controllers\Verwaltung\AppSymbol).
        FilamentView::registerRenderHook(PanelsRenderHook::HEAD_END, fn (): string => '<link rel="icon" href="'.asset('favicon.svg').'" type="image/svg+xml">');

        // Seitenwechsel ohne Neuladen (App\Filament\Seitenwechsel): Ändern sich nach einem Update die Dateinamen der
        // eigenen Skripte und Stile (Vite-Hash), lädt Livewire die Seite einmal ganz neu, statt alten Code weiterzuführen.
        Vite::useScriptTagAttributes(['data-navigate-track' => true]);
        Vite::useStyleTagAttributes(['data-navigate-track' => true]);

        // Zahlen deutsch formatieren (Laravel Number, z. B. die Seitenleiste der Tabellen: „von 1.005
        // Ergebnissen“ statt „1,005“); Number nimmt sonst immer „en“
        Number::useLocale((string) config('app.locale'));

        // Tabellen wie eine Tabellenkalkulation: 50 Zeilen je Seite statt 10 (17.11.2026),
        // dazu die dichte Darstellung aus resources/views/filament/teile/kompakt.blade.php
        // Ein- und ausgeblendete Spalten gelten nur, solange man auf der Seite bleibt (Wunsch 20.11.2026):
        // Nach einem Seitenwechsel zeigt jede Liste wieder ihre Standardspalten, statt sich die Auswahl bis zum
        // Abmelden in der Sitzung zu merken (Filament-Vorgabe).
        Table::configureUsing(fn (Table $table): Table => $table
            ->paginationPageOptions([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(50)
            ->persistColumnsInSession(false)
            ->searchDebounce('200ms'));

        // Suche in Auswahlfeldern: Filament wartet sonst eine ganze Sekunde nach dem letzten Tastendruck (25.11.2026).
        // Die Abfrage selbst dauert wenige Millisekunden; überholte Antworten verwirft das Feld von sich aus.
        Select::configureUsing(fn (Select $select): Select => $select->searchDebounce(200));

        // Feldnamen in Meldungen groß, wie sie am Feld stehen: Filament setzt den ersten Buchstaben klein („kontoumsatz muss
        // ausgefüllt werden“), im Deutschen falsch. Ebenso der Knopf unter wiederholten Zeilen („Zu auslagen hinzufügen“).
        Field::configureUsing(fn (Field $feld): Field => $feld->validationAttribute(
            fn (Field $component): string => ($l = $component->getLabel()) instanceof Htmlable ? trim(strip_tags($l->toHtml())) : (string) $l,
        ));
        Repeater::configureUsing(fn (Repeater $zeilen): Repeater => $zeilen->addActionLabel('Zeile hinzufügen'));

        // "php artisan serve" startet den eigentlichen Server (php -S) als Kindprozess und gibt
        // ihm nur eine feste Liste von Umgebungsvariablen mit; alle anderen sieht die App dort
        // nicht. FUNDUS_DEVCONTAINER kommt aus .devcontainer/compose.yaml und schaltet zusammen
        // mit AUTH_DEMO_ANMELDUNG die Demo-Anmeldung frei (DemoAnmeldung::aktiv), muss also durch.
        if ($this->app->runningInConsole()) {
            ServeCommand::$passthroughVariables[] = 'FUNDUS_DEVCONTAINER';
        }
    }
}
