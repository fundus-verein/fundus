<?php

declare(strict_types=1);

namespace App\Regelwerke;

use App\Antraege\Antragsarten;
use App\Formulare\Foerderantragsformular;
use App\Formulare\Formulareingaenge;
use App\Formulare\Mitgliedsantragsformular;
use App\Kommunikation\Briefsatz;
use App\Kommunikation\Erscheinungsbild;
use App\Kommunikation\Typst;
use App\Lastschrift\Mandatstext;
use App\Portal\Portalfunktionen;
use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Formulare zum Ausdrucken und Ausfüllen (Fachkonzept 12.5; 25.11.2026). Texte, Mitgliedsarten, Antragsarten und
 * Mandatswortlaut kommen aus derselben Quelle wie beim Online-Formular, die Fassung steht unten auf dem Blatt. Der QR-Code
 * führt zum Online-Formular bzw. ins Portal, wenn der Verein es geöffnet hat; sonst fehlt er. Kommt das Blatt ausgefüllt
 * zurück, erkennt der Eingang es wie bisher am Titel (11.7), nicht am Code.
 */
final class Papiervorlagen
{
    /** @var array<string, string> */
    public const array ARTEN = ['mitgliedsantrag' => 'Beitrittserklärung', 'foerderantrag' => 'Förderantrag', 'spende' => 'Spende', 'sepa_mandat' => 'SEPA-Lastschriftmandat',
        'auslagen' => 'Auslagenerstattung', 'aenderung' => 'Änderungsmitteilung', 'kuendigung' => 'Kündigung der Mitgliedschaft'];

    private const array PERSON = [['Vorname', 'Nachname'], ['Geburtsdatum'], ['Straße und Hausnummer'], ['PLZ', 'Ort'], ['E-Mail', 'Telefon (freiwillig)']];

    public function __construct(
        private readonly Formularfassungen $fassungen,
        private readonly Vereinsparameter $parameter,
        private readonly Mandatstext $mandat,
        private readonly Formulareingaenge $eingaenge,
    ) {}

    public function pdf(string $art, string $tag): string
    {
        $titel = self::ARTEN[$art] ?? throw new \DomainException('Dieses Formular gibt es nicht.');
        $verein = (string) $this->parameter->wert('verein.name', $tag);
        $fassung = $this->fassungen->am($art, $tag);
        $teile = match ($art) {
            'mitgliedsantrag' => $this->beitritt($tag, $verein),
            'foerderantrag' => $this->foerderantrag($tag),
            'spende' => $this->spende(),
            'sepa_mandat' => $this->sepa($tag),
            'auslagen' => $this->auslagen(),
            'aenderung' => $this->aenderung(),
            default => [['titel' => 'Mitglied', 'felder' => [['Vorname', 'Nachname'], ['Mitgliedsnummer (falls bekannt)']]],
                ['titel' => 'Kündigung', 'texte' => ['Ich kündige meine Mitgliedschaft im '.$verein.' zum nächstmöglichen Termin laut Satzung.'], 'felder' => [['Wunschtermin (freiwillig)'], ['Grund (freiwillig)']]]],
        };
        $ziel = $this->ziel($art);

        return Typst::pdf('formular.typ', [
            'titel' => $titel, 'verein' => $verein, 'kopf' => Erscheinungsbild::daten($tag), 'einleitung' => Briefsatz::bloecke((string) ($fassung->einleitung ?? ''), []),
            'teile' => array_map(fn (array $t): array => $t + ['titel' => '', 'texte' => [], 'felder' => [], 'wahl' => [], 'freitext' => 0], $teile),
            'erklaerungen' => array_values(array_filter([$fassung->erklaerung ?? null, in_array($art, ['mitgliedsantrag'], true) ? 'Ich erkenne die Satzung des Vereins an.' : null,
                'Ich habe die Datenschutzhinweise des Vereins erhalten. Der Verein verarbeitet meine Angaben, um dieses Anliegen zu bearbeiten.'])),
            'unterschrift' => ['Ort, Datum', $art === 'mitgliedsantrag' ? 'Unterschrift (bei Minderjährigen: gesetzliche Vertretung)' : 'Unterschrift'],
            'qr' => $ziel === null ? null : ['datei' => 'qr.svg', 'text' => 'Lieber online? Code scannen:', 'adresse' => $ziel],
            'fuss' => $titel.' · Fassung '.($fassung->nummer ?? 'der Software').' · Stand '.Anzeige::datum($tag),
        ], Erscheinungsbild::dateien($tag) + ($ziel === null ? [] : ['qr.svg' => (new Writer(new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd)))->writeString($ziel)]));
    }

    /** Öffentlich herunterladbar sind die Vorlagen, deren Online-Formular offen ist */
    public function oeffentlich(string $art): bool
    {
        return in_array($art, ['mitgliedsantrag', 'foerderantrag', 'spende'], true) && $this->eingaenge->offen($art);
    }

    private function ziel(string $art): ?string
    {
        return match ($art) {
            'mitgliedsantrag', 'foerderantrag', 'spende' => $this->eingaenge->offen($art) ? route('formulare.'.$art) : null,
            // QR-Code nur, wenn das Portal die passende Funktion heute anbietet (Portalfunktionen, 15.2)
            default => $this->parameter->wert('portal.aktiv', now()->toDateString()) === true && app(Portalfunktionen::class)->an(match ($art) {
                'auslagen' => 'auslagen', 'kuendigung' => 'kuendigung', 'sepa_mandat' => 'bank_aendern', default => Portalfunktionen::KONTAKTDATEN,
            })
                ? route(match ($art) {
                    'auslagen' => 'portal.auslagen', 'kuendigung' => 'portal.mitgliedschaft', default => 'portal.kontaktdaten'
                }) : null,
        };
    }

    /** @return list<array<string, mixed>> */
    private function beitritt(string $tag, string $verein): array
    {
        $arten = app(Mitgliedsantragsformular::class)->arten($tag);

        $teile = [
            ['titel' => 'Ich möchte Mitglied werden', 'texte' => ['Verein: '.$verein, 'Über die Aufnahme entscheidet der Verein.'], 'felder' => self::PERSON],
            ['titel' => 'Mitgliedschaft und Beitrag', 'wahl' => array_values(array_map(fn (array $a): string => $a['bezeichnung'].($a['mindest'] === null ? '' : ' (mindestens '.Anzeige::euro($a['mindest']).' im Jahr)'), $arten)),
                'felder' => [['Mein Jahresbeitrag in Euro', 'Beginn']]],
        ];
        if ($this->mandat->verfuegbar($tag)) {
            $teile[] = ['titel' => 'SEPA-Lastschriftmandat (freiwillig)', 'texte' => [$this->mandat->text($tag)], 'felder' => [['Kontoinhaber'], ['IBAN'], ['Ort, Datum', 'Unterschrift Kontoinhaber']]];
        }

        return $teile;
    }

    /** @return list<array<string, mixed>> */
    private function foerderantrag(string $tag): array
    {
        return [
            ['titel' => 'Wer stellt den Antrag?', 'wahl' => array_values(Foerderantragsformular::ANTRAGSTELLER), 'felder' => [['Organisation (falls zutreffend)'], ['Vorname', 'Nachname'], ['Straße und Hausnummer'], ['PLZ', 'Ort'], ['E-Mail', 'Telefon (freiwillig)']]],
            ['titel' => 'Worum geht es?', 'wahl' => array_values(app(Antragsarten::class)->auswahl($tag)), 'felder' => [['Titel'], ['Zielgruppe'], ['Zeitraum von', 'bis'], ['Beantragter Betrag in Euro']]],
            ['titel' => 'Beschreibung', 'freitext' => 7],
            ['titel' => 'Finanzierungsplan (Gesamtkosten, Eigenanteil, andere Mittel)', 'freitext' => 5],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function spende(): array
    {
        return [
            ['titel' => 'Meine Spende', 'felder' => [['Betrag in Euro', 'Zweck (freiwillig)']], 'wahl' => ['Ich überweise den Betrag.', 'Ich übergebe ihn bar.']],
            ['titel' => 'Meine Angaben', 'felder' => [['Vorname', 'Nachname'], ['Straße und Hausnummer'], ['PLZ', 'Ort'], ['E-Mail', 'Telefon (freiwillig)']], 'wahl' => ['Ich möchte eine Zuwendungsbestätigung (dann bitte mit Anschrift).']],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function sepa(string $tag): array
    {
        if (! $this->mandat->verfuegbar($tag)) {
            throw new \DomainException('Für das Mandat fehlen Gläubiger-ID, Name bei der Bank oder der Mandatstext in den Vereinsparametern.');
        }

        return [
            ['titel' => 'Mitglied', 'felder' => [['Vorname', 'Nachname'], ['Mitgliedsnummer (falls bekannt)']]],
            ['titel' => 'Mandat', 'texte' => [$this->mandat->text($tag), 'Die Mandatsreferenz teilt der Verein mit.'], 'felder' => [['Kontoinhaber'], ['Anschrift des Kontoinhabers'], ['IBAN']]],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function auslagen(): array
    {
        $zeile = ['Datum', 'Zweck', 'Betrag oder km'];

        return [
            ['titel' => 'Meine Angaben', 'felder' => [['Vorname', 'Nachname'], ['IBAN'], ['Kontoinhaber (falls abweichend)']], 'wahl' => ['Bitte überweisen.', 'Ich verzichte auf die Erstattung (Aufwandsspende).']],
            ['titel' => 'Auslagen', 'texte' => ['Quittungen bitte beilegen; bei Fahrten Strecke und Kilometer angeben.'], 'felder' => array_fill(0, 6, $zeile)],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function aenderung(): array
    {
        return [
            ['titel' => 'Mitglied', 'felder' => [['Vorname', 'Nachname'], ['Mitgliedsnummer (falls bekannt)', 'Änderung gilt ab']]],
            ['titel' => 'Neue Angaben (nur ausfüllen, was sich ändert)', 'felder' => [['Name'], ['Straße und Hausnummer'], ['PLZ', 'Ort'], ['E-Mail', 'Telefon'], ['IBAN'], ['Kontoinhaber']]],
        ];
    }
}
