<?php

declare(strict_types=1);

namespace App\Mitglieder;

/**
 * Status, wie ihn Listen und Partneransicht zeigen (Fachkonzept 6.2, 20.11.2026).
 *
 * Fachlich bleibt ein gekündigtes Mitglied bis zum Austritt „aktiv“ (oder „ruhend“): Es zahlt Beitrag,
 * hat Stimmrecht und bekommt Einladungen. Damit die erfasste Kündigung trotzdem auffällt, unterscheidet
 * die Anzeige „aktiv“ und „aktiv/gekündigt“. Gekündigt heißt: Nach dem Stichtag beginnt schon ein
 * Statuseintrag „beendet“ mit dem Grund Kündigung. Andere künftige Enden (Tod, Streichung) bleiben
 * „aktiv“; sie stehen in der Spalte Austritt.
 *
 * Die Werte sind auch die Häkchen im Spaltenfilter „Status“ der Mitgliederliste. Für aktiv und ruhend
 * gibt es darum je zwei, die sich nicht überschneiden; App\Mitglieder\Mitgliederfilter fasst ein Paar
 * wieder zum Status zusammen (gespeicherte Filter mit „aktiv“ meinen weiter alle Aktiven).
 */
enum Statusanzeige: string
{
    case Beantragt = 'beantragt';
    case Abgelehnt = 'abgelehnt';
    case Aktiv = 'aktiv_ungekuendigt';
    case AktivGekuendigt = 'aktiv_gekuendigt';
    case Ruhend = 'ruhend_ungekuendigt';
    case RuhendGekuendigt = 'ruhend_gekuendigt';
    case Beendet = 'beendet';

    /** Anzeige zu einem Status am Stichtag; $gekuendigt: Austritt wegen Kündigung steht schon fest. */
    public static function aus(Status $status, bool $gekuendigt): self
    {
        return match ($status) {
            Status::Beantragt => self::Beantragt,
            Status::Abgelehnt => self::Abgelehnt,
            Status::Aktiv => $gekuendigt ? self::AktivGekuendigt : self::Aktiv,
            Status::Ruhend => $gekuendigt ? self::RuhendGekuendigt : self::Ruhend,
            Status::Beendet => self::Beendet,
        };
    }

    /** Der fachliche Status dahinter */
    public function status(): Status
    {
        return match ($this) {
            self::Beantragt => Status::Beantragt,
            self::Abgelehnt => Status::Abgelehnt,
            self::Aktiv, self::AktivGekuendigt => Status::Aktiv,
            self::Ruhend, self::RuhendGekuendigt => Status::Ruhend,
            self::Beendet => Status::Beendet,
        };
    }

    public function gekuendigt(): bool
    {
        return $this === self::AktivGekuendigt || $this === self::RuhendGekuendigt;
    }

    public function bezeichnung(): string
    {
        return match ($this) {
            self::AktivGekuendigt => 'aktiv/gekündigt',
            self::RuhendGekuendigt => 'ruhend/gekündigt',
            default => $this->status()->bezeichnung(),
        };
    }

    /** Für den Klartext eines Filters: „aktiv“ allein hieße dort alle Aktiven, darum ausdrücklich */
    public function klartext(): string
    {
        return match ($this) {
            self::Aktiv => 'aktiv, nicht gekündigt',
            self::Ruhend => 'ruhend, nicht gekündigt',
            default => $this->bezeichnung(),
        };
    }

    /** Farbe für Filament-Badges: gekündigt in Orange, damit es neben Grün („aktiv“) auffällt */
    public function farbe(): string
    {
        return $this->gekuendigt() ? 'orange' : $this->status()->farbe();
    }

    /**
     * Status-Paare, die zusammen genau einen Status ergeben (für Mitgliederfilter).
     *
     * @return array<string, array{0: self, 1: self}>
     */
    public static function paare(): array
    {
        return [
            Status::Aktiv->value => [self::Aktiv, self::AktivGekuendigt],
            Status::Ruhend->value => [self::Ruhend, self::RuhendGekuendigt],
        ];
    }

    /**
     * SQL-Ausdruck für die Anzeige, über einer Zeile `s` aus mitgliedschaft_status (gültig am Stichtag).
     * Ein Bindungsparameter: der Stichtag.
     */
    public const string SQL = "case when s.status in ('aktiv', 'ruhend') then s.status || case when exists (
            select 1 from mitgliedschaft_status k
             where k.mitgliedschaft_id = s.mitgliedschaft_id and k.status = 'beendet'
               and k.beendigungsgrund = 'kuendigung' and lower(k.gueltig) > ?::date
        ) then '_gekuendigt' else '_ungekuendigt' end else s.status end";
}
