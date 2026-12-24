<?php

declare(strict_types=1);

namespace App\Portal;

use App\Adressen\Abgleichergebnis;
use App\Adressen\Adressabgleich;
use App\Adressen\Adressverzeichnis;
use App\Adressen\Pruefergebnis;
use App\Partner\Anschriftenart;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Kontaktdaten im Mitgliederportal selbst ändern (Fachkonzept 15.2): Anschrift (hier), E-Mail-Adresse
 * (Bestätigungslink, EigeneEmail) und Bankverbindung (Änderungsantrag, EigeneBankverbindung).
 *
 * Die Person kommt nie über eine Nummer aus der Anfrage, sondern immer über ihr Konto (benutzer_partner). Alle Wege
 * schreiben mit Quelle „Portal“; die Datenbank prüft dasselbe noch einmal (Trigger portal_nur_eigene_kontaktdaten).
 * Eine Änderung gilt frühestens ab heute und wird als Fortschreibung gespeichert, die Vorgeschichte bleibt.
 *
 * Adressprüfung (18.7): Das Adressverzeichnis liefert nur Vorschläge. Weicht die Eingabe ab, zeigt das Portal sie
 * dem Mitglied, das entscheidet. Ohne geladenes Verzeichnis geht die Änderung ohne Prüfung durch.
 */
final class EigeneKontaktdaten
{
    /** Felder einer Anschrift, die das Mitglied im Portal pflegt */
    public const array ANSCHRIFTSFELDER = ['strasse', 'hausnummer', 'adresszusatz', 'plz', 'ort', 'land'];

    public function __construct(
        private readonly Partnerverwaltung $partner,
        private readonly Adressabgleich $abgleich,
        private readonly Adressverzeichnis $verzeichnis,
        private readonly Aenderungsmeldungen $meldungen,
    ) {}

    /**
     * Die Anschriften, die heute gelten (höchstens eine je Art).
     *
     * @return list<array{id: int, art: Anschriftenart, werte: array<string, ?string>}>
     */
    public function anschriften(int $partnerId, string $stichtag): array
    {
        $liste = [];
        $zeilen = DB::table('anschrift as a')->join('anschrift_zustand as z', 'z.anschrift_id', '=', 'a.id')
            ->where('a.partner_id', $partnerId)->whereRaw('z.gueltig @> ?::date', [$stichtag])->orderBy('a.id')
            ->get(['a.id', 'a.art', 'z.c_o', 'z.strasse', 'z.hausnummer', 'z.adresszusatz', 'z.plz', 'z.ort', 'z.land']);
        foreach ($zeilen as $z) {
            $liste[] = [
                'id' => (int) $z->id,
                'art' => Anschriftenart::from((string) $z->art),
                'werte' => array_intersect_key((array) $z, array_flip([...self::ANSCHRIFTSFELDER, 'c_o'])),
            ];
        }

        return $liste;
    }

    /**
     * Prüft die Eingabe gegen das Adressverzeichnis. null heißt: nicht geprüft (Schalter aus oder kein Verzeichnis
     * geladen); dann geht die Änderung ohne Vorschlag durch.
     *
     * @param  array<string, mixed>  $werte
     */
    public function pruefen(array $werte, string $stichtag): ?Pruefergebnis
    {
        if (blank($werte['strasse'] ?? null) || ! $this->verzeichnis->bereit($stichtag)) {
            return null;
        }
        $ergebnis = $this->abgleich->pruefen($werte, $stichtag);

        return $ergebnis->ergebnis === Abgleichergebnis::NichtGeprueft ? null : $ergebnis;
    }

    /**
     * Anschrift ab einem Tag ändern. Ohne vorhandene Anschrift entsteht eine Wohnanschrift.
     *
     * @param  array<string, mixed>  $werte  Felder aus ANSCHRIFTSFELDER
     * @param  string|null  $pruefung  Ausgang der Adressprüfung für den Kommentar im Protokoll
     */
    public function anschriftAendern(int $partnerId, ?int $anschriftId, array $werte, string $ab, ?string $pruefung = null): void
    {
        if ($ab < now()->toDateString()) {
            throw new \DomainException('Im Portal gilt eine Änderung frühestens ab heute.');
        }
        $werte = array_intersect_key($werte, array_flip(self::ANSCHRIFTSFELDER));
        $werte['land'] = strtoupper(trim((string) ($werte['land'] ?? 'DE'))) ?: 'DE';
        foreach (['strasse', 'hausnummer', 'plz', 'ort'] as $pflicht) {
            if (blank($werte[$pflicht] ?? null)) {
                throw new \DomainException('Bitte Straße, Hausnummer, Postleitzahl und Ort angeben.');
            }
        }

        $kommentar = 'Anschrift im Portal geändert'.($pruefung === null ? '' : "; Adressprüfung: {$pruefung}");
        DB::transaction(function () use ($partnerId, $anschriftId, $werte, $ab, $kommentar): void {
            Kontext::vorrang(Aenderungsart::Fortschreibung, Quelle::Portal, 'Anschrift im Portal geändert', null, function () use ($partnerId, $anschriftId, $werte, $ab, $kommentar): void {
                if ($anschriftId === null) {
                    $this->partner->anschriftHinzufuegen($partnerId, Anschriftenart::Wohnanschrift, $ab, $werte, $kommentar);

                    return;
                }
                if (! DB::table('anschrift')->where('id', $anschriftId)->where('partner_id', $partnerId)->exists()) {
                    throw new \DomainException('Diese Anschrift gehört nicht zu Ihnen.');
                }
                $this->partner->fortschreiben(Merkmalsgruppe::Anschrift, $anschriftId, $ab, $werte, Folgezustaende::Erhalten, $kommentar);
            });
        });

        $this->meldungen->melden($partnerId, 'Ihre Anschrift', [
            'Neue Anschrift: '.self::text($werte),
            'Gilt ab: '.Anzeige::datum($ab),
        ]);
    }

    /** @param  array<string, mixed>  $werte */
    public static function text(array $werte): string
    {
        $zeile1 = trim(($werte['strasse'] ?? '').' '.($werte['hausnummer'] ?? ''));
        $zeile2 = trim(($werte['plz'] ?? '').' '.($werte['ort'] ?? ''));
        $land = ($werte['land'] ?? 'DE') === 'DE' ? '' : ', '.$werte['land'];

        return implode(', ', array_filter([$zeile1, $werte['adresszusatz'] ?? null, $zeile2])).$land;
    }
}
