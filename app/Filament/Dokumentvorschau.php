<?php

declare(strict_types=1);

namespace App\Filament;

use App\Dokumente\Dokumente;
use App\Dokumente\Sichtbarkeit;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Filament\Seiten\PostUndDokumente\Maileingang;
use App\Kassenbuch\Erkennung\Erechnung;
use App\Kassenbuch\Kontoauszugansicht;
use App\Kommunikation\Korrespondenz;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Was die Vorschau eines Dokuments zeigt (teile/dokument-vorschau): im Dialog „Ansehen und einordnen“ und im Fenster
 * eines Belegs an der Buchung. Eine Stelle, damit beide dasselbe zeigen.
 *
 *  - PDF und Bilder zeigt der Browser selbst im Rahmen.
 *  - Ein eingelesener Kontoauszug (camt) zeigt seine Umsätze.
 *  - Eine E-Mail (.eml) zeigt Fundus lesbar wie im Maileingang (24.11.2026): Die .eml bleibt das
 *    Original und der Beleg, die Ansicht wird bei jedem Öffnen frisch daraus gelesen und nie gespeichert (Entscheidung
 *    „EML bleibt Original, Ansicht gerendert“, GoBD: das maschinell auswertbare Original aufbewahren). Vorher stand dort
 *    der Hinweis für XML-Dateien.
 *  - Eine E-Rechnung (XML) zeigt Kopf, Positionen und Summen, gelesen mit Erechnung (4.12.2026); die XML bleibt
 *    das Original.
 *  - Für alles andere ein Hinweis.
 */
final class Dokumentvorschau
{
    /** XML-Typen, unter denen eine E-Rechnung abgelegt ist (Dokumente::ERLAUBTE_TYPEN) */
    private const array XML_TYPEN = ['application/xml', 'text/xml'];

    /** Hinweis, wenn der Browser nichts zeigen kann und Fundus die Datei nicht lesbar aufbereitet */
    public const string OHNE_VORSCHAU = 'Für diese Datei zeigt der Browser keine Vorschau. Ansehen lässt sie sich über „Herunterladen“.';

    /**
     * Das Dokument mit Titel, Belegnummer und neuester Version, wenn es es gibt und die Person seine Klasse sehen darf (4.3).
     */
    public static function eintrag(int $dokumentId): ?\stdClass
    {
        $d = DB::table('dokument as d')->leftJoin('beleg as b', function ($join): void {
            $join->on('b.dokument_id', '=', 'd.id')->whereNull('b.storniert_am')->whereNull('b.ersetzt_durch');
        })->where('d.id', $dokumentId)
            ->select('d.id', 'd.titel', 'd.dokumentklasse', 'b.belegnummer')
            ->selectRaw('(select v.id from dokument_version v where v.dokument_id = d.id order by v.nummer desc limit 1) as version_id')
            ->selectRaw('(select v.mime from dokument_version v where v.dokument_id = d.id order by v.nummer desc limit 1) as mime')
            ->first();

        return $d !== null && $d->version_id !== null && app(Sichtbarkeit::class)->darfDokumentSehen((int) Auth::id(), (int) $d->id) ? $d : null;
    }

    /**
     * Klick auf einen Dokument-Link in einer Blade-Ansicht öffnet das Fenster der Seite (Concerns\ZeigtDokument), auch aus
     * einem offenen Dialog heraus. Gehört in das <a>-Element; href bleibt als Ausweg (neuer Tab mit Mittelklick).
     */
    public static function klick(int $dokumentId): HtmlString
    {
        return new HtmlString('wire:click.prevent="mountAction(\'dokumentFenster\', { dokument: '.$dokumentId.' })"');
    }

    /**
     * Knöpfe unter einem Dokument im Fenster: Mail-Knöpfe, Herunterladen, neuer Tab (nur was der Browser zeigt) und der
     * Sprung nach Dokumente (Einordnen und Versionen gibt es nur dort).
     *
     * @param  \stdClass  $d  aus eintrag(): id, version_id, mime
     * @return list<Action>
     */
    public static function fussknoepfe(\stdClass $d): array
    {
        return array_values(array_filter([
            ...self::mailknoepfe((int) $d->id, $d->mime),
            Action::make('dateiHerunterladen')->label('Herunterladen')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->url(Dokumentliste::dateiadresse((int) $d->version_id, true)),
            in_array($d->mime, Dokumentliste::ANZEIGBAR, true)
                ? Action::make('dateiTab')->label('In neuem Tab öffnen')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(Dokumentliste::dateiadresse((int) $d->version_id), shouldOpenInNewTab: true) : null,
            ($url = Querverweise::dokument((int) $d->id)) !== null
                ? Action::make('dateiDokumente')->label('Unter Dokumente öffnen')->icon('heroicon-o-document-text')->color('gray')->url($url) : null,
        ]));
    }

    /**
     * @return array{adresse: ?string, auszuege: array<int, mixed>, hinweis: string, mail: ?array{daten: ?array<string, mixed>, id: int}, rechnung: ?Erechnung}
     */
    public static function daten(int $dokumentId, ?int $versionId, ?string $mime, string $hinweis): array
    {
        $mail = null;
        if ($mime === Dokumente::MAIL_TYP && ($mailId = app(Korrespondenz::class)->mailZumDokument($dokumentId)) !== null) {
            try {
                $mail = ['daten' => app(Korrespondenz::class)->eingangsmail($mailId, (int) Auth::id()), 'id' => $mailId];
            } catch (\DomainException $e) {
                // Prüfsumme passt nicht (GoBD): nichts anzeigen, nur den Grund
                $hinweis = $e->getMessage();
            }
        }

        $auszuege = Kontoauszugansicht::zumDokument($dokumentId);

        return [
            'adresse' => $versionId !== null && in_array($mime, Dokumentliste::ANZEIGBAR, true) ? Dokumentliste::dateiadresse($versionId) : null,
            'auszuege' => $auszuege,
            'hinweis' => $hinweis,
            'mail' => $mail,
            // Eine E-Rechnung (XRechnung, ZUGFeRD-XML) lesbar statt nur des Hinweises (4.12.2026, B3); ein
            // eingelesener Kontoauszug ist auch XML, zeigt aber schon seine Umsätze
            'rechnung' => $auszuege === [] && $versionId !== null && in_array($mime, self::XML_TYPEN, true) ? self::erechnung($versionId) : null,
        ];
    }

    /** Die Datei einer Version als E-Rechnung lesen, oder null (keine E-Rechnung, Datei fehlt oder passt nicht zur Prüfsumme) */
    private static function erechnung(int $versionId): ?Erechnung
    {
        $sha256 = DB::table('dokument_version')->where('id', $versionId)->value('sha256');
        $inhalt = $sha256 === null ? null : Dokumente::ablage()->get(Dokumente::ablagepfad((string) $sha256));

        return $inhalt === null || hash('sha256', $inhalt) !== $sha256 ? null : Erechnung::lesen($inhalt);
    }

    /**
     * Hat die Vorschau etwas zu zeigen? Die reine Ansicht (Dokumentliste::ansicht) lässt die linke Hälfte sonst weg,
     * statt einen leeren Rahmen zu zeigen; ein Hinweis (z. B. „Datei verändert“) zählt mit.
     *
     * @param  array{adresse: ?string, auszuege: array<int, mixed>, hinweis: string, mail: ?array<string, mixed>, rechnung: ?Erechnung}  $daten
     */
    public static function zeigtEtwas(array $daten): bool
    {
        return $daten['mail'] !== null || $daten['adresse'] !== null || $daten['auszuege'] !== [] || $daten['rechnung'] !== null || $daten['hinweis'] !== '';
    }

    /**
     * Knöpfe unter einer E-Mail in der Vorschau (24.11.2026): Antworten, Weiterleiten
     * und Zuordnen gibt es im Maileingang, dort mit allen Sicherungen (bestätigter Partner, Ausgang mit Freigabe). Der Knopf öffnet
     * die Mail dort gleich mit dem passenden Dialog, statt die Maske ein zweites Mal zu bauen.
     *
     * @return list<Action>
     */
    public static function mailknoepfe(int $dokumentId, ?string $mime): array
    {
        if ($mime !== Dokumente::MAIL_TYP || ! Maileingang::canAccess()) {
            return [];
        }
        $mail = DB::table('eingangsmail')->where('dokument_id', $dokumentId)->first(['id', 'art', 'partner_id', 'partner_geprueft_am']);
        if (! $mail instanceof \stdClass) {
            return [];
        }
        $bestaetigt = $mail->partner_id !== null && $mail->partner_geprueft_am !== null;
        $beantwortet = DB::table('nachricht')->where('eingangsmail_id', $mail->id)->exists();

        return array_values(array_filter([
            // Ohne bestätigten Partner an die Absenderadresse, ohne Platzhalter (18.12.2026)
            $mail->art === 'normal' && ! $beantwortet
                ? Action::make('mailAntworten')->label('Antworten')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                    ->url(Maileingang::getUrl(['tableAction' => $bestaetigt ? 'antworten' : 'antwortenOhnePartner', 'tableActionRecord' => $mail->id])) : null,
            // Weiterleiten geht ohne bestätigten Partner: Die Mail geht als Anlage an jemanden, den der Mensch wählt
            Action::make('mailWeiterleiten')->label('Weiterleiten')->icon('heroicon-o-arrow-uturn-right')->color('gray')
                ->url(Maileingang::getUrl(['tableAction' => 'weiterleiten', 'tableActionRecord' => $mail->id])),
            ! $bestaetigt
                ? Action::make('mailZuordnen')->label($mail->partner_id === null ? 'Partner zuordnen' : 'Zuordnung prüfen')
                    ->icon('heroicon-o-user-plus')->color('gray')
                    ->tooltip('Mit bestätigtem Partner geht eine Antwort an seine Adresse und darf Daten aus Fundus enthalten: Absender lassen sich fälschen.')
                    ->url(Maileingang::getUrl(['tableAction' => $mail->partner_id === null ? 'zuordnen' : 'bestaetigen', 'tableActionRecord' => $mail->id])) : null,
        ]));
    }
}
