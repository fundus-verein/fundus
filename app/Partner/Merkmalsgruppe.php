<?php

declare(strict_types=1);

namespace App\Partner;

/**
 * Die zeitabhängigen Merkmalsgruppen eines Partners (Fachkonzept 5.4.1, Grundsatz G2).
 *
 * Jede Gruppe ist eine eigene Zeitreihe in einer eigenen Tabelle. Die ersten drei hängen direkt
 * am Partner (eine Reihe je Partner), die anderen an einem eigenen Anker (eine Reihe je Anschrift,
 * E-Mail-Adresse, Telefonnummer), weil ein Partner davon mehrere haben kann.
 */
enum Merkmalsgruppe: string
{
    case Personenname = 'personenname';
    case Personendaten = 'personendaten';
    case Organisationsname = 'organisationsname';
    case Anschrift = 'anschrift_zustand';
    case Email = 'email_adresse_zustand';
    case Telefon = 'telefonnummer_zustand';

    /** Tabelle der Zeitreihe */
    public function tabelle(): string
    {
        return $this->value;
    }

    /** Spalte, die die Reihe bestimmt: der Partner oder der eigene Anker */
    public function schluesselspalte(): string
    {
        return match ($this) {
            self::Personenname, self::Personendaten, self::Organisationsname => 'partner_id',
            self::Anschrift => 'anschrift_id',
            self::Email => 'email_adresse_id',
            self::Telefon => 'telefonnummer_id',
        };
    }

    /**
     * Fachlich gepflegte Spalten (ohne id, Schlüssel, gueltig).
     *
     * @return list<string>
     */
    public function spalten(): array
    {
        return match ($this) {
            self::Personenname => ['anrede', 'titel', 'vorname', 'nachname', 'namenszusatz', 'briefanrede'],
            self::Personendaten => ['geburtsdatum', 'sterbedatum'],
            self::Organisationsname => ['name', 'namenszusatz', 'rechtsform', 'registernummer', 'briefanrede'],
            self::Anschrift => ['c_o', 'strasse', 'hausnummer', 'adresszusatz', 'plz', 'ort', 'land'],
            self::Email => ['adresse', 'bestaetigt_am', 'unzustellbar_seit'],
            self::Telefon => ['nummer', 'art'],
        };
    }

    /**
     * Pflichtgruppen sind über die ganze Existenz lückenlos (I1): ändern ja, beenden nein.
     */
    public function pflicht(): bool
    {
        return in_array($this, [self::Personenname, self::Organisationsname], true);
    }

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Personenname => 'Name',
            self::Personendaten => 'Geburts- und Sterbedatum',
            self::Organisationsname => 'Name der Organisation',
            self::Anschrift => 'Anschrift',
            self::Email => 'E-Mail-Adresse',
            self::Telefon => 'Telefonnummer',
        };
    }
}
