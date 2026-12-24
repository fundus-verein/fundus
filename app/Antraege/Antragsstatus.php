<?php

declare(strict_types=1);

namespace App\Antraege;

/**
 * Lebenszyklus eines Antrags (Fachkonzept 13.4) bis zum Abschluss nach dem Verwendungsnachweis (13.7). Welche Wechsel erlaubt sind, steht
 * in der Tabelle `antrag_status_uebergang` und prüft ein Trigger; hier stehen nur Namen und wer
 * welchen Wechsel auslöst.
 */
enum Antragsstatus: string
{
    case Eingereicht = 'eingereicht';
    case InVorpruefung = 'in_vorpruefung';
    case Unvollstaendig = 'unvollstaendig';
    case FormalAbgelehnt = 'formal_abgelehnt';
    case InBeratung = 'in_beratung';
    case RueckfrageOffen = 'rueckfrage_offen';
    case InAbstimmung = 'in_abstimmung';
    case Bewilligt = 'bewilligt';
    case Teilbewilligt = 'teilbewilligt';
    case Abgelehnt = 'abgelehnt';
    case Vertagt = 'vertagt';
    case ZusageVersandt = 'zusage_versandt';
    case Zurueckgezogen = 'zurueckgezogen';
    case Ausgezahlt = 'ausgezahlt';
    case NachweisOffen = 'nachweis_offen';
    case NachweisGeprueft = 'nachweis_geprueft';
    case Abgeschlossen = 'abgeschlossen';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Eingereicht => 'eingereicht',
            self::InVorpruefung => 'in Vorprüfung',
            self::Unvollstaendig => 'unvollständig (Rückfrage)',
            self::FormalAbgelehnt => 'formal abgelehnt',
            self::InBeratung => 'in Beratung',
            self::RueckfrageOffen => 'Rückfrage offen',
            self::InAbstimmung => 'in Abstimmung',
            self::Bewilligt => 'bewilligt',
            self::Teilbewilligt => 'teilbewilligt',
            self::Abgelehnt => 'abgelehnt',
            self::Vertagt => 'vertagt',
            self::ZusageVersandt => 'Zusage versandt',
            self::Zurueckgezogen => 'zurückgezogen',
            self::Ausgezahlt => 'ausgezahlt (Raten offen)',
            self::NachweisOffen => 'Verwendungsnachweis offen',
            self::NachweisGeprueft => 'Verwendungsnachweis geprüft',
            self::Abgeschlossen => 'abgeschlossen',
        };
    }

    /** Farbe des Badges: offen (grau/gelb), positiv entschieden (grün), negativ beendet (rot) */
    public function farbe(): string
    {
        return match ($this) {
            self::Unvollstaendig, self::RueckfrageOffen, self::Vertagt => 'warning',
            self::Bewilligt, self::Teilbewilligt, self::ZusageVersandt, self::NachweisGeprueft, self::Abgeschlossen => 'success',
            self::Ausgezahlt, self::NachweisOffen => 'info',
            self::FormalAbgelehnt, self::Abgelehnt, self::Zurueckgezogen => 'danger',
            default => 'gray',
        };
    }

    /** Noch nicht entschieden und nicht zurückgezogen */
    public function offen(): bool
    {
        return in_array($this, [self::Eingereicht, self::InVorpruefung, self::Unvollstaendig, self::InBeratung,
            self::RueckfrageOffen, self::InAbstimmung, self::Vertagt], true);
    }

    /**
     * Wechsel, die man direkt wählt. Die übrigen entstehen aus einem Vorgang: Rückfrage stellen
     * (unvollständig, Rückfrage offen) und beantworten (zurück), Abstimmung eröffnen (in Abstimmung), Entscheidung eintragen, Auszahlung
     * freigeben (ausgezahlt, Verwendungsnachweis offen), Verwendungsnachweis prüfen.
     */
    public function direktWaehlbar(): bool
    {
        return in_array($this, [self::InVorpruefung, self::InBeratung, self::FormalAbgelehnt,
            self::ZusageVersandt, self::Zurueckgezogen, self::Abgeschlossen], true);
    }

    /** Ein Kommentar ist Pflicht (prüft auch die Datenbank) */
    public function begruendungPflicht(): bool
    {
        return in_array($this, [self::FormalAbgelehnt, self::Zurueckgezogen], true);
    }

    /** @return array<string, string> Wert => Bezeichnung */
    public static function auswahl(): array
    {
        $auswahl = [];
        foreach (self::cases() as $status) {
            $auswahl[$status->value] = $status->bezeichnung();
        }

        return $auswahl;
    }
}
