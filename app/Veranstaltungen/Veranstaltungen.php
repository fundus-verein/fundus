<?php

declare(strict_types=1);

namespace App\Veranstaltungen;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Veranstaltungen anlegen, ändern (auch verschieben) und absagen (Fachkonzept 5.4.12, 14.2).
 * Einziger Weg, auf dem Veranstaltungen geschrieben werden.
 *
 * Die Angaben stehen direkt in der Tabelle `veranstaltung` (E-37). Wer ein Fest auf einen anderen
 * Tag verschiebt, ändert die Zeile; die alte Planung bleibt im Änderungsprotokoll und erscheint im
 * Verlauf (5.4.12: „Verschiebung = Fortschreibung“). Eine Absage ist ein Status mit Grund, kein Löschen.
 */
final class Veranstaltungen
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** Funktionsschalter (5.12): ausgeschaltet bleibt alles erhalten, wird aber nicht angezeigt. */
    public function eingeschaltet(?string $stichtag = null): bool
    {
        return (bool) $this->parameter->wert('veranstaltungen.aktiv', $stichtag ?? now()->toDateString());
    }

    /**
     * Eine Veranstaltung, wie sie jetzt geplant ist. Mit $sperren bleibt die Zeile bis zum Ende der
     * Transaktion gesperrt (Anmeldungen, damit der letzte Platz nicht doppelt vergeben wird).
     */
    public function lesen(int $id, bool $sperren = false): ?\stdClass
    {
        $zeile = DB::selectOne('select * from veranstaltung where id = ?'.($sperren ? ' for update' : ''), [$id]);

        return $zeile === null ? null : self::typen($zeile);
    }

    /**
     * Frühere Planungsstände aus dem Änderungsprotokoll, neueste zuerst: wann geändert und wie die
     * Veranstaltung danach aussah.
     *
     * @return list<array{zeitpunkt: string, stand: \stdClass}>
     */
    public function verlauf(int $id): array
    {
        $eintraege = DB::select(
            "select zeitpunkt::text as zeitpunkt, neu from aenderungsprotokoll
              where tabelle = 'veranstaltung' and datensatz = ? and aktion in ('INSERT', 'UPDATE')
              order by lfd_nr desc",
            [(string) $id],
        );

        return array_values(array_map(fn (\stdClass $e): array => [
            'zeitpunkt' => (string) $e->zeitpunkt,
            'stand' => (object) json_decode((string) $e->neu, true, flags: JSON_THROW_ON_ERROR),
        ], $eintraege));
    }

    /**
     * @param  array{bezeichnung: string, art: Veranstaltungsart, beginn: string, ende: string, ort?: ?string,
     *     verantwortlich_id?: ?int, zielgruppe: Zielgruppe, anmeldung_erforderlich: bool, teilnehmergrenze?: ?int, projekt_id?: ?int, gruppe_id?: ?int}  $daten
     * @return int die ID der Veranstaltung
     */
    public function anlegen(array $daten): int
    {
        $werte = self::werte($daten);

        return DB::transaction(function () use ($werte): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Veranstaltung anlegen');

            return (int) DB::table('veranstaltung')->insertGetId($werte);
        });
    }

    /**
     * Angaben ändern, auch Beginn und Ende (Verschiebung). Die alte Planung bleibt im Verlauf.
     *
     * @param  array{bezeichnung: string, art: Veranstaltungsart, beginn: string, ende: string, ort?: ?string,
     *     verantwortlich_id?: ?int, zielgruppe: Zielgruppe, anmeldung_erforderlich: bool, teilnehmergrenze?: ?int, projekt_id?: ?int, gruppe_id?: ?int}  $daten
     */
    public function aendern(int $id, array $daten, ?string $kommentar = null): void
    {
        $werte = self::werte($daten);
        DB::transaction(function () use ($id, $werte, $kommentar): void {
            $this->nichtAbgesagt($id);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Veranstaltung ändern', kommentar: $kommentar);
            DB::table('veranstaltung')->where('id', $id)->update($werte);
        });
    }

    /** Absagen mit Grund (5.4.12). Anmeldungen und Zusagen bleiben als Nachweis stehen. */
    public function absagen(int $id, string $grund): void
    {
        $grund = self::text($grund);
        if ($grund === null) {
            throw new \DomainException('Eine Absage braucht einen Grund.');
        }

        DB::transaction(function () use ($id, $grund): void {
            $this->nichtAbgesagt($id);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Veranstaltung absagen', kommentar: $grund);
            DB::table('veranstaltung')->where('id', $id)->update(['abgesagt' => true, 'absagegrund' => $grund]);
        });
    }

    private function nichtAbgesagt(int $id): void
    {
        $veranstaltung = $this->lesen($id, sperren: true);
        if ($veranstaltung === null) {
            throw new \DomainException('Diese Veranstaltung gibt es nicht.');
        }
        if ($veranstaltung->abgesagt) {
            throw new \DomainException('Die Veranstaltung ist abgesagt und lässt sich nicht mehr ändern.');
        }
    }

    /** Zahlen und Wahrheitswerte wie in PHP üblich (PDO liefert manches als Text). */
    private static function typen(\stdClass $zeile): \stdClass
    {
        $zeile->id = (int) $zeile->id;
        $zeile->abgesagt = (bool) $zeile->abgesagt;
        $zeile->anmeldung_erforderlich = (bool) $zeile->anmeldung_erforderlich;
        foreach (['teilnehmergrenze', 'verantwortlich_id', 'projekt_id', 'gruppe_id'] as $spalte) {
            $zeile->{$spalte} = $zeile->{$spalte} === null ? null : (int) $zeile->{$spalte};
        }

        return $zeile;
    }

    /**
     * @param  array<string, mixed>  $daten
     * @return array<string, mixed>
     */
    private static function werte(array $daten): array
    {
        $bezeichnung = self::text(isset($daten['bezeichnung']) ? (string) $daten['bezeichnung'] : null);
        if ($bezeichnung === null) {
            throw new \DomainException('Die Veranstaltung braucht einen Titel.');
        }
        $beginn = (string) $daten['beginn'];
        $ende = (string) $daten['ende'];
        if (strtotime($ende) < strtotime($beginn)) {
            throw new \DomainException('Das Ende liegt vor dem Beginn.');
        }
        $anmeldung = (bool) $daten['anmeldung_erforderlich'];
        $grenze = isset($daten['teilnehmergrenze']) && $daten['teilnehmergrenze'] !== '' ? (int) $daten['teilnehmergrenze'] : null;
        if ($grenze !== null && $grenze < 1) {
            throw new \DomainException('Die Teilnehmergrenze ist mindestens 1.');
        }
        $art = $daten['art'];
        $zielgruppe = $daten['zielgruppe'] instanceof Zielgruppe ? $daten['zielgruppe'] : Zielgruppe::from((string) $daten['zielgruppe']);
        $gruppe = isset($daten['gruppe_id']) && $daten['gruppe_id'] !== '' ? (int) $daten['gruppe_id'] : null;
        if ($zielgruppe === Zielgruppe::Gruppe && $gruppe === null) {
            throw new \DomainException('Für welche Gruppe ist die Veranstaltung?');
        }

        return [
            'bezeichnung' => $bezeichnung,
            'art' => $art instanceof Veranstaltungsart ? $art->value : Veranstaltungsart::from((string) $art)->value,
            'beginn' => date('Y-m-d H:i:s', (int) strtotime($beginn)),
            'ende' => date('Y-m-d H:i:s', (int) strtotime($ende)),
            'ort' => self::text(isset($daten['ort']) ? (string) $daten['ort'] : null),
            'verantwortlich_id' => isset($daten['verantwortlich_id']) && $daten['verantwortlich_id'] !== '' ? (int) $daten['verantwortlich_id'] : null,
            'zielgruppe' => $zielgruppe->value,
            // Nur bei Zielgruppe „Gruppe“ (Datenbank: veranstaltung_gruppe_nur_bei_zielgruppe_gruppe)
            'gruppe_id' => $zielgruppe === Zielgruppe::Gruppe ? $gruppe : null,
            'anmeldung_erforderlich' => $anmeldung,
            // Ohne Anmeldung gibt es nichts zu begrenzen (Datenbank: veranstaltung_grenze_nur_mit_anmeldung)
            'teilnehmergrenze' => $anmeldung ? $grenze : null,
            // Projekt (10.11): Einnahmen und Ausgaben des Festes laufen über das Projekt (14.2)
            'projekt_id' => isset($daten['projekt_id']) && $daten['projekt_id'] !== '' ? (int) $daten['projekt_id'] : null,
        ];
    }

    private static function text(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
