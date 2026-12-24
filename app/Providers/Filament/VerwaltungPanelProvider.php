<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Betrieb\Betriebshinweise;
use App\Einrichtung\Betriebsphase;
use App\Filament\Ausgangshinweis;
use App\Filament\Handbuchhilfe;
use App\Filament\InitialenAvatar;
use App\Filament\Schnellsuche;
use App\Filament\Seiten\Anmeldung;
use App\Filament\Seiten\KennwortAnfordern;
use App\Filament\Seiten\KennwortSetzen;
use App\Filament\Seiten\Profil;
use App\Filament\Seiten\Start;
use App\Filament\Seitenwechsel;
use App\Handbuch\Handbuch;
use App\Http\Controllers\DokumentHerunterladen;
use App\Http\Controllers\EingangsmailAnhang;
use App\Http\Controllers\HandbuchBild;
use App\Http\Controllers\PdfVorschau;
use App\Http\Controllers\StapelSeitenbild;
use App\Http\Controllers\VereinsexportLaden;
use App\Http\Controllers\Zaehlprotokoll;
use App\Http\Middleware\AbmeldungNachInaktivitaet;
use App\Http\Middleware\PartnerEinbetten;
use App\Http\Middleware\RueckmeldungenZeigen;
use App\Http\Middleware\VertraulichkeitBestaetigen;
use App\Kommunikation\Erscheinungsbild;
use App\Zugang\DemoAnmeldung;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Vite;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Livewire;

/**
 * Die Verwaltungsoberfläche unter /verwaltung (Filament).
 *
 * Aufbau wie im Mockup: links acht Hauptbereiche (Start, Post & Dokumente, Mitglieder, Beiträge & Lastschrift, Kassenbuch,
 * Vorstand & Anträge, Vereinsleben, Verwaltung), die Seiten eines Bereichs als Reiter über dem
 * Inhalt. Ein Bereich ist ein Filament-"Cluster" (app/Filament/Bereiche); er erscheint erst, wenn
 * es darin eine Seite gibt, die die angemeldete Person sehen darf.
 *
 * Anmeldung (Fachkonzept 17.5):
 *  - Zweiter Faktor ist Pflicht (App-Code mit Wiederherstellungscodes). Wer ihn noch nicht
 *    eingerichtet hat, wird nach der Anmeldung zuerst dorthin geführt.
 *  - Hinein kommt nur, wer heute eine Rolle hat und nicht gesperrt ist (User::canAccessPanel).
 *  - Fünf Versuche je Minute, danach kurze Sperre (Filament), protokolliert.
 *  - Automatische Abmeldung nach Inaktivität laut Vereinsparameter.
 *  - Ausnahme nur im Devcontainer: App\Zugang\DemoAnmeldung (ohne zweiten Faktor, Kurznamen).
 *
 * Datenschutz: Die Oberfläche lädt nichts von fremden Servern (Schrift, Avatare kommen mit).
 */
final class VerwaltungPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('verwaltung')
            ->path('verwaltung')
            ->viteTheme('resources/css/filament/verwaltung/theme.css')
            ->brandName('Fundus')
            // Vereinslogo oben in der Seitenleiste und auf der Anmeldeseite, daneben klein „Fundus“ (26.11.2026).
            // Einmal je Anfrage gelesen.
            ->brandLogo(fn (): HtmlString => once(fn (): HtmlString => new HtmlString(
                view('filament.teile.marke', ['logo' => Erscheinungsbild::webLogo(now()->toDateString())])->render())))
            ->brandLogoHeight('2.25rem')
            // Keine Brotkrumen: Der Bereich steht schon in den Reitern darüber (Test 18.11.2026)
            ->breadcrumbs(false)
            ->colors(['primary' => Color::Teal])
            // keine Bilder von fremden Servern (Datenschutz): Initialen statt ui-avatars.com
            ->defaultAvatarProvider(InitialenAvatar::class)
            ->login(Anmeldung::class)
            ->passwordReset(KennwortAnfordern::class, KennwortSetzen::class)
            ->profile(Profil::class, isSimple: false)
            ->sidebarCollapsibleOnDesktop()
            // Seitenwechsel ohne Neuladen, ohne Vorladen; Dateien und Portal ausgenommen (App\Filament\Seitenwechsel, E-54)
            ->spa()
            ->spaUrlExceptions(Seitenwechsel::AUSNAHMEN)
            // Keine Kopfzeile (26.11.2026, Mockup „v1-ohne-kopfzeile“): Marke und Einklapp-Pfeil oben in der
            // Seitenleiste, Benutzermenü (Profil, Abmelden) und Version unten darin; die Reiterleiste steht ganz oben in
            // der Inhaltsspalte. Unter lg zeigt Filament statt der Kopfzeile einen Menüknopf, der die Seitenleiste öffnet.
            ->topbar(false)
            // Kompakt für kleine Bildschirme (14 Zoll): Inhalt über die ganze Breite statt
            // mittig mit Rand, schmalere Seitenleiste, dichtere Abstände (filament.teile.kompakt)
            ->maxContentWidth(Width::Full)
            ->sidebarWidth('14rem')
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('filament.teile.kompakt')->render())
            // Als App installierbar: Manifest, Titelleistenfarbe, Startbildschirm-Symbol (App\Http\Controllers\Verwaltung, E-54)
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('filament.teile.app-kopf')->render())
            // Tastenkürzel (resources/js/tastatur.js) und Texteditor für Markdown (App\Filament\Markdownfeld), vom eigenen Server
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => (string) app(Vite::class)('resources/js/verwaltung.js'))
            // Tastenübersicht (Taste „?“, Benutzermenü › Tastenkürzel), 26.11.2026
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => auth()->check() ? view('filament.teile.tastenhilfe')->render() : '')
            // Seitenpanel für Partner auf jeder Seite, auch über Dialogen (5.12.2026); nicht in sich selbst
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => auth()->check() && ! request()->boolean('eingebettet') ? view('filament.teile.partnerpanel')->render() : '')
            ->userMenuItems([
                Action::make('tastenkuerzel')->label('Tastenkürzel')->icon('heroicon-o-command-line')
                    ->alpineClickHandler("\$dispatch('open-modal', { id: 'fundus-tastenhilfe' })"),
            ])
            // Titelleiste der installierten App mit „Person suchen“ (Window Controls Overlay, nur wenn aktiv; E-54)
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => auth()->check() ? view('filament.teile.titelleiste')->render() : '')
            // oben in der Seitenleiste: „Person suchen“, Strg+K (App\Filament\Schnellsuche, 28.11.2026)
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): string => Schnellsuche::sichtbar()
                ? Livewire::mount('schnellsuche', [], 'schnellsuche') : '')
            // darunter: „✉ 3 im Ausgang“, solange Nachrichten auf die Freigabe warten (App\Filament\Ausgangshinweis, 5.12.2026)
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): string => Ausgangshinweis::sichtbar()
                ? Livewire::mount('ausgangshinweis', [], 'ausgangshinweis') : '')
            // unten in der Seitenleiste: Release und Commit, damit klar ist, welcher Stand läuft
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): string => view('filament.teile.version')->render())
            // Band, wenn der Hintergrunddienst nicht läuft (alle, 7.12.2026) oder Betriebseinstellungen nicht für den
            // Echtbetrieb taugen (nur Administration, Audit B-09, B-10)
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): string => auth()->check()
                && ($hinweise = Betriebshinweise::fuerSeite(Gate::allows(Recht::BenutzerVerwalten->value))) !== []
                    ? view('filament.teile.betriebshinweise', ['hinweise' => $hinweise])->render() : '')
            // Band, solange der Verein in Einrichtung ist (E-38)
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): string => auth()->check() && app(Betriebsphase::class)->inEinrichtung()
                ? view('filament.teile.einrichtung-band')->render() : '')
            // Zahnrad-Menü des Bereichs (App\Filament\Einstellungsknopf): ab 768 px in der Reiterleiste (eigene Ansicht
            // resources/views/vendor/filament-panels/components/page/sub-navigation/tabs.blade.php), auf dem Handy neben
            // der Auswahlliste, die Filament dort statt der Reiter zeigt (26.11.2026)
            ->renderHook(PanelsRenderHook::PAGE_SUB_NAVIGATION_MOBILE_MENU_AFTER, fn (array $scopes): string => is_string($scopes[0] ?? null)
                ? Livewire::mount('einstellungsknopf', ['seite' => $scopes[0]], 'einstellungsknopf-mobil') : '')
            // (?) neben dem Seitentitel: Handbuch-Abschnitt der Seite im Seitenpanel (26.11.2026)
            ->renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_AFTER, fn (array $scopes): string => Handbuchhilfe::sichtbar($scopes[0] ?? null)
                ? Livewire::mount('handbuchhilfe', ['seite' => $scopes[0]], 'handbuchhilfe') : '')
            ->discoverClusters(in: app_path('Filament/Bereiche'), for: 'App\\Filament\\Bereiche')
            ->discoverPages(in: app_path('Filament/Seiten'), for: 'App\\Filament\\Seiten')
            ->discoverResources(in: app_path('Filament/Bereiche'), for: 'App\\Filament\\Bereiche')
            ->pages([Start::class])
            // Dateien des DMS: nur angemeldet, mit zweitem Faktor wie jede Seite, und die Route prüft
            // selbst, ob die Person die Dokumentklasse sehen darf (Fachkonzept 11.7)
            ->authenticatedRoutes(function (Panel $panel): void {
                Route::get('dokumente/version/{version}', DokumentHerunterladen::class)
                    ->whereNumber('version')
                    ->middleware($panel->isMultiFactorAuthenticationRequired() ? [$panel->getMultiFactorAuthenticationRequiredMiddleware()] : [])
                    ->name('dokument.herunterladen');
                // Anlagen einer Mail aus dem Vereinspostfach, auch nicht abgelegte (11.6); die Route prüft die Rechte selbst
                Route::get('e-mails/{mail}/anlage/{pfad}', EingangsmailAnhang::class)
                    ->whereNumber('mail')
                    ->where('pfad', '[0-9]+(\\.[0-9]+){0,3}')
                    ->middleware($panel->isMultiFactorAuthenticationRequired() ? [$panel->getMultiFactorAuthenticationRequiredMiddleware()] : [])
                    ->name('eingangsmail.anhang');
                // Vorschaubild einer Stapelseite für „Stapel aufteilen“ (11.7); die Route prüft die Rechte selbst
                Route::get('dokumente/stapel/{version}/seite/{seite}', StapelSeitenbild::class)
                    ->whereNumber(['version', 'seite'])
                    ->middleware($panel->isMultiFactorAuthenticationRequired() ? [$panel->getMultiFactorAuthenticationRequiredMiddleware()] : [])
                    ->name('stapel.seite');
                // Gerade erzeugte PDFs (Briefvorschau, Briefstapel) im Browser ansehen; nur für die Person, die sie erzeugt hat
                Route::get('pdf/{schluessel}', PdfVorschau::class)
                    ->where('schluessel', '[A-Za-z0-9]{40}')
                    ->middleware($panel->isMultiFactorAuthenticationRequired() ? [$panel->getMultiFactorAuthenticationRequiredMiddleware()] : [])
                    ->name('pdf.vorschau');
                // Vereins-Export auf Anforderung (18.4 a); die Route prüft Person, Recht und Frist selbst
                Route::get('vereins-export/{id}', VereinsexportLaden::class)
                    ->whereNumber('id')
                    ->middleware($panel->isMultiFactorAuthenticationRequired() ? [$panel->getMultiFactorAuthenticationRequiredMiddleware()] : [])
                    ->name('vereinsexport.laden');
                // Kassenzählprotokoll zum Ausdrucken (Fachkonzept 10.7); die Route prüft das Recht selbst
                Route::get('kassenberichte/{abgleich}/zaehlprotokoll', Zaehlprotokoll::class)
                    ->whereNumber('abgleich')
                    ->middleware($panel->isMultiFactorAuthenticationRequired() ? [$panel->getMultiFactorAuthenticationRequiredMiddleware()] : [])
                    ->name('kassenbericht.zaehlprotokoll');
                // Bilder des Handbuchs für die Seite „Handbuch“ (App\Handbuch\Handbuch), nur Dateinamen, nur hell
                Route::get('handbuch/bilder/{datei}', HandbuchBild::class)
                    ->where('datei', Handbuch::BILD_MUSTER)
                    ->middleware($panel->isMultiFactorAuthenticationRequired() ? [$panel->getMultiFactorAuthenticationRequiredMiddleware()] : [])
                    ->name('handbuch.bild');
            })
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                AbmeldungNachInaktivitaet::class,
                // Vor dem ersten Blick auf Daten die Verpflichtung auf Vertraulichkeit bestätigen (17.7)
                VertraulichkeitBestaetigen::class,
                // Meldungen aus dem Hintergrund („Adressabgleich fertig“) beim nächsten Aufruf zeigen
                RueckmeldungenZeigen::class,
                // Partneransicht im Seitenpanel einer Liste (?eingebettet=1): Einbetten nur für Fundus selbst erlauben
                PartnerEinbetten::class,
            ], isPersistent: true);

        // Im Devcontainer zum Testen ganz ohne zweiten Faktor, auch für Konten, die ihn schon haben
        if (! DemoAnmeldung::aktiv()) {
            $panel->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()->brandName('Fundus')],
                isRequired: true,
            );
        }

        return $panel;
    }
}
