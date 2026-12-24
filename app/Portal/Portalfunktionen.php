<?php

declare(strict_types=1);

namespace App\Portal;

use App\Vereinsparameter\Vereinsparameter;

/**
 * Welche Funktionen das Mitgliederportal heute anbietet (Fachkonzept 15.2; 27.11.2026). Jede Funktion hat einen Vereinsparameter mit „gilt ab“ (5.12). Ausgeschaltet
 * verschwinden Kachel, Abschnitt und Knopf, und die Adresse antwortet mit 404 (Middleware PortalFunktion).
 * Erfasstes bleibt erhalten.
 *
 * Einige Funktionen hängen zusätzlich am Schalter ihres Bereichs: Auslagen an auslagen.aktiv, Veranstaltungen und
 * Helferdienste an veranstaltungen.aktiv. Der Zugang (Kennwort, Anmeldelink oder beides) ist eine Auswahl statt zwei
 * Schalter, damit nie beide Wege zugleich aus sind.
 */
final class Portalfunktionen
{
    public const string KENNWORT = 'kennwort';

    public const string ANMELDELINK = 'anmeldelink';

    public const string KONTAKTDATEN = 'kontaktdaten';

    public const string VERANSTALTUNGSSEITE = 'veranstaltungsseite';

    /** Auswahlwerte von portal.zugang */
    public const string ZUGANG_BEIDES = 'Kennwort und Anmeldelink';

    public const string ZUGANG_NUR_LINK = 'nur Anmeldelink';

    public const string ZUGANG_NUR_KENNWORT = 'nur Kennwort';

    /** @var array<string, string> Funktion => Vereinsparameter (Ja/Nein) */
    public const array SCHALTER = [
        'beitraege' => 'portal.beitraege',
        'beitrag_aendern' => 'portal.beitrag_aendern',
        'kuendigung' => 'portal.kuendigung',
        'name_aendern' => 'portal.name_aendern',
        'einwilligungen' => 'portal.einwilligungen',
        'bescheinigung' => 'portal.bescheinigung',
        'datenexport' => 'portal.datenexport',
        'anschrift_aendern' => 'portal.anschrift_aendern',
        'email_aendern' => 'portal.email_aendern',
        'bank_aendern' => 'portal.bank_aendern',
        'spenden' => 'portal.spenden',
        'auslagen' => 'portal.auslagen',
        'veranstaltungen' => 'portal.veranstaltungen',
        'helferdienste' => 'portal.helferdienste',
        'versammlung' => 'portal.versammlung',
        'versammlung_antraege' => 'portal.versammlung_antraege',
        'dateien' => 'portal.dateien',
    ];

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** Ist die Funktion am Stichtag (Vorgabe heute, Tag des Aufrufs) eingeschaltet? */
    public function an(string $funktion, ?string $stichtag = null): bool
    {
        $tag = $stichtag ?? now()->toDateString();

        return match ($funktion) {
            self::KENNWORT => $this->zugang($tag) !== self::ZUGANG_NUR_LINK,
            self::ANMELDELINK => $this->zugang($tag) !== self::ZUGANG_NUR_KENNWORT,
            self::KONTAKTDATEN => $this->an('anschrift_aendern', $tag) || $this->an('email_aendern', $tag) || $this->an('bank_aendern', $tag),
            self::VERANSTALTUNGSSEITE => $this->an('veranstaltungen', $tag) || $this->an('helferdienste', $tag),
            'auslagen' => $this->schalter('auslagen', $tag) && $this->parameter->wert('auslagen.aktiv', $tag) === true,
            'veranstaltungen', 'helferdienste' => $this->schalter($funktion, $tag) && $this->parameter->wert('veranstaltungen.aktiv', $tag) === true,
            default => $this->schalter($funktion, $tag),
        };
    }

    public function zugang(?string $stichtag = null): string
    {
        $wert = $this->parameter->wert('portal.zugang', $stichtag ?? now()->toDateString());

        return is_string($wert) ? $wert : self::ZUGANG_BEIDES;
    }

    private function schalter(string $funktion, string $tag): bool
    {
        $schluessel = self::SCHALTER[$funktion] ?? throw new \InvalidArgumentException("Unbekannte Portalfunktion „{$funktion}“.");

        return $this->parameter->wert($schluessel, $tag) === true;
    }
}
