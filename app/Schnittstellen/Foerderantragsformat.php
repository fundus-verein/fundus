<?php

declare(strict_types=1);

namespace App\Schnittstellen;

use App\Antraege\Antraege;
use App\Kassenbuch\Geldkonten;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Das Format „fundus.foerderantrag/1“ der Schnittstelle für bewilligte Förderanträge (Fachkonzept 13.3;
 * Beschreibung für den Betreiber: docs/technik/schnittstelle-foerderantraege.md).
 *
 * Entscheidungen 2.12.2026, die das Format prägen:
 *  - Nur bewilligte und teilbewilligte Anträge; der Beschluss fiel auf der Plattform im Umlauf und ist verbindlich.
 *  - Antragsteller ist immer eine Organisation (Schule, Fachschaft); dazu ein erwachsener Ansprechpartner. Eine Rolle
 *    „Schüler“ gibt es darum nicht: Daten Minderjähriger kommen nicht nach Fundus.
 *  - Die IBAN kommt mit, weil der Antrag schon bewilligt ist (13.7: Bankdaten erst nach der Bewilligung).
 *
 * Beträge sind Text mit Punkt („1240.00“), nie Gleitkommazahlen. Daten im Format JJJJ-MM-TT.
 */
final class Foerderantragsformat
{
    public const string SCHEMA = 'fundus.foerderantrag/1';

    /** @var array<string, string> */
    public const array ROLLE = ['lehrkraft' => 'Lehrkraft', 'schulleitung' => 'Schulleitung', 'eltern' => 'Eltern', 'sonstige' => 'sonstige'];

    /** @var array<string, string> */
    public const array AUSZAHLUNG = ['ueberweisung' => 'Überweisung an den Empfänger', 'sachfoerderung' => 'Sachförderung (der Verein kauft selbst)'];

    /** @var array<string, string> */
    public const array VERFAHREN = ['umlauf' => 'Umlauf', 'sitzung' => 'Sitzung'];

    private const string BETRAG = '/^\d{1,9}(\.\d{1,2})?$/';

    /**
     * Die Angaben prüfen.
     *
     * @param  array<string, mixed>  $daten  das JSON des Aufrufs
     * @return array<string, list<string>> Feld => Meldungen; leer, wenn alles stimmt
     */
    public static function fehler(array $daten): array
    {
        $heute = now()->toDateString();
        $betrag = ['required', 'regex:'.self::BETRAG, 'gt:0'];
        $validator = Validator::make($daten, [
            'schema' => ['required', Rule::in([self::SCHEMA])],
            'externe_id' => ['required', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/'],
            'antragsart' => ['required', 'string', Rule::in(array_keys(self::antragsarten($heute)))],
            'titel' => ['required', 'string', 'max:200'],
            'beschreibung' => ['required', 'string', 'max:5000'],
            'begruendung' => ['nullable', 'string', 'max:5000'],
            'eingegangen_am' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$heute],
            'antragsteller' => ['required', 'array'],
            'antragsteller.name' => ['required', 'string', 'max:200'],
            'antragsteller.empfaengerart' => ['required', Rule::in(array_keys(Antraege::EMPFAENGERART))],
            'antragsteller.strasse' => ['nullable', 'string', 'max:120'],
            'antragsteller.hausnummer' => ['nullable', 'string', 'max:20'],
            'antragsteller.plz' => ['nullable', 'string', 'max:10'],
            'antragsteller.ort' => ['nullable', 'required_with:antragsteller.strasse', 'string', 'max:100'],
            'ansprechpartner' => ['required', 'array'],
            'ansprechpartner.vorname' => ['required', 'string', 'max:100'],
            'ansprechpartner.nachname' => ['required', 'string', 'max:100'],
            'ansprechpartner.email' => ['required', 'email', 'max:254'],
            'ansprechpartner.telefon' => ['nullable', 'string', 'max:40'],
            'ansprechpartner.rolle' => ['required', Rule::in(array_keys(self::ROLLE))],
            'betrag_beantragt' => $betrag,
            'kosten_gesamt' => ['nullable', 'regex:'.self::BETRAG],
            'zielgruppe' => ['nullable', 'string', 'max:200'],
            'finanzierungsplan' => ['nullable', 'string', 'max:3000'],
            'zeitraum' => ['nullable', 'array'],
            'zeitraum.ab' => ['nullable', 'required_with:zeitraum.bis', 'date_format:Y-m-d'],
            'zeitraum.bis' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:zeitraum.ab'],
            'beschluss' => ['required', 'array'],
            // Nur Bewilligungen (2.12.2026): Abgelehnte Anträge braucht Fundus nicht
            'beschluss.ergebnis' => ['required', Rule::in(['bewilligt', 'teilbewilligt'])],
            'beschluss.betrag' => $betrag,
            'beschluss.gefasst_am' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$heute, 'after_or_equal:eingegangen_am'],
            'beschluss.verfahren' => ['required', Rule::in(array_keys(self::VERFAHREN))],
            'beschluss.stimmen' => ['required', 'array'],
            'beschluss.stimmen.ja' => ['required', 'integer', 'min:1', 'max:99'],
            'beschluss.stimmen.nein' => ['required', 'integer', 'min:0', 'max:99'],
            'beschluss.stimmen.enthaltung' => ['required', 'integer', 'min:0', 'max:99'],
            'beschluss.stimmen.stimmberechtigt' => ['required', 'integer', 'min:1', 'max:99'],
            'beschluss.auflagen' => ['nullable', 'string', 'max:2000'],
            'beschluss.frist_verwendungsnachweis' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:beschluss.gefasst_am'],
            'auszahlung' => ['required', 'array'],
            'auszahlung.weg' => ['required', Rule::in(array_keys(self::AUSZAHLUNG))],
            'auszahlung.kontoinhaber' => ['nullable', 'required_if:auszahlung.weg,ueberweisung', 'string', 'max:70'],
            'auszahlung.iban' => ['nullable', 'required_if:auszahlung.weg,ueberweisung', 'string', 'max:42',
                fn (string $attribut, mixed $wert, \Closure $fehler) => is_string($wert) && ! Geldkonten::ibanGueltig(Geldkonten::ibanOhneLeerzeichen($wert))
                    ? $fehler('Die IBAN stimmt nicht: Prüfziffer oder Länge passen nicht.') : null],
            'auszahlung.bic' => ['nullable', 'string', 'regex:/^[A-Za-z]{6}[A-Za-z0-9]{2}([A-Za-z0-9]{3})?$/'],
            'auszahlung.verwendungszweck' => ['nullable', 'string', 'max:140'],
            'link' => ['nullable', 'url:https', 'max:500'],
            'anlagen' => ['nullable', 'array', 'max:10'],
            'anlagen.*.name' => ['required', 'string', 'max:200'],
            'anlagen.*.sha256' => ['required', 'regex:/^[0-9a-f]{64}$/'],
        ], self::meldungen());

        $validator->after(function (\Illuminate\Validation\Validator $v) use ($daten): void {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $beantragt = self::cent((string) $daten['betrag_beantragt']);
            $bewilligt = self::cent((string) $daten['beschluss']['betrag']);
            if ($daten['beschluss']['ergebnis'] === 'teilbewilligt' && $bewilligt >= $beantragt) {
                $v->errors()->add('beschluss.betrag', 'Bei einer Teilbewilligung liegt der Betrag unter dem beantragten.');
            }
            if ($daten['beschluss']['ergebnis'] === 'bewilligt' && $bewilligt > $beantragt) {
                $v->errors()->add('beschluss.betrag', 'Bewilligt wird höchstens der beantragte Betrag.');
            }
            $s = $daten['beschluss']['stimmen'];
            if ((int) $s['ja'] + (int) $s['nein'] + (int) $s['enthaltung'] > (int) $s['stimmberechtigt']) {
                $v->errors()->add('beschluss.stimmen', 'Es sind mehr Stimmen abgegeben, als es Stimmberechtigte gibt.');
            }
            if ((int) $s['ja'] <= (int) $s['nein']) {
                $v->errors()->add('beschluss.stimmen', 'Mit diesen Stimmen ist nichts bewilligt (nicht mehr Ja als Nein).');
            }
        });

        return array_map(array_values(...), $validator->errors()->toArray());
    }

    /**
     * Die geprüften Angaben flach wie bei den Formularen, damit Eingangskorb und Übernahme sie gleich behandeln.
     * Die IBAN steht hier im Klartext; verschlüsselt wird beim Speichern (Iban::inAngabenVerschluesseln).
     *
     * @param  array<string, mixed>  $d
     * @return array<string, string>
     */
    public static function angaben(array $d): array
    {
        $beschreibung = trim((string) $d['beschreibung']);
        if (filled($d['begruendung'] ?? null)) {
            $beschreibung .= "\n\nBegründung:\n".trim((string) $d['begruendung']);
        }
        $werte = [
            'externe_id' => $d['externe_id'],
            'antragsteller_art' => 'organisation',
            'organisation' => $d['antragsteller']['name'],
            'empfaengerart' => $d['antragsteller']['empfaengerart'],
            'strasse' => $d['antragsteller']['strasse'] ?? null,
            'hausnummer' => $d['antragsteller']['hausnummer'] ?? null,
            'plz' => $d['antragsteller']['plz'] ?? null,
            'ort' => $d['antragsteller']['ort'] ?? null,
            'vorname' => $d['ansprechpartner']['vorname'],
            'nachname' => $d['ansprechpartner']['nachname'],
            'email' => mb_strtolower(trim((string) $d['ansprechpartner']['email'])),
            'telefon' => $d['ansprechpartner']['telefon'] ?? null,
            'rolle' => $d['ansprechpartner']['rolle'],
            'antragsart_id' => (string) self::antragsarten(now()->toDateString())[$d['antragsart']],
            'titel' => $d['titel'],
            'beschreibung' => $beschreibung,
            'zielgruppe' => $d['zielgruppe'] ?? null,
            'zeitraum_ab' => $d['zeitraum']['ab'] ?? null,
            'zeitraum_bis' => $d['zeitraum']['bis'] ?? null,
            'eingegangen_am' => $d['eingegangen_am'],
            'betrag' => self::betrag((string) $d['betrag_beantragt']),
            'kosten_gesamt' => isset($d['kosten_gesamt']) ? self::betrag((string) $d['kosten_gesamt']) : null,
            'finanzierungsplan' => $d['finanzierungsplan'] ?? null,
            'beschluss_ergebnis' => $d['beschluss']['ergebnis'],
            'beschluss_betrag' => self::betrag((string) $d['beschluss']['betrag']),
            'beschluss_am' => $d['beschluss']['gefasst_am'],
            'beschluss_verfahren' => $d['beschluss']['verfahren'],
            'stimmen_ja' => (string) $d['beschluss']['stimmen']['ja'],
            'stimmen_nein' => (string) $d['beschluss']['stimmen']['nein'],
            'stimmen_enthaltung' => (string) $d['beschluss']['stimmen']['enthaltung'],
            'stimmberechtigt' => (string) $d['beschluss']['stimmen']['stimmberechtigt'],
            'auflagen' => $d['beschluss']['auflagen'] ?? null,
            'frist_verwendungsnachweis' => $d['beschluss']['frist_verwendungsnachweis'] ?? null,
            'auszahlung_weg' => $d['auszahlung']['weg'],
            'kontoinhaber' => $d['auszahlung']['weg'] === 'ueberweisung' ? $d['auszahlung']['kontoinhaber'] : null,
            'iban' => $d['auszahlung']['weg'] === 'ueberweisung' ? Geldkonten::ibanOhneLeerzeichen((string) $d['auszahlung']['iban']) : null,
            'bic' => $d['auszahlung']['weg'] === 'ueberweisung' && filled($d['auszahlung']['bic'] ?? null) ? strtoupper((string) $d['auszahlung']['bic']) : null,
            'verwendungszweck' => $d['auszahlung']['verwendungszweck'] ?? null,
            'link' => $d['link'] ?? null,
        ];
        $angaben = [];
        foreach ($werte as $feld => $wert) {
            $wert = trim((string) $wert);
            if ($wert !== '') {
                $angaben[$feld] = $wert;
            }
        }

        return $angaben;
    }

    /**
     * Antragsarten, die die Plattform angeben kann: Schlüssel => ID (heute gültig).
     *
     * @return array<string, int>
     */
    public static function antragsarten(string $stichtag): array
    {
        return DB::table('antragsart as a')->join('antragsart_zustand as z', 'z.antragsart_id', '=', 'a.id')
            ->whereRaw('z.gueltig @> ?::date', [$stichtag])->orderBy('z.reihenfolge')
            ->pluck('a.id', 'a.schluessel')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /** @return array<string, string> */
    private static function meldungen(): array
    {
        return [
            'schema.in' => 'Unbekanntes Format; erwartet wird „'.self::SCHEMA.'“.',
            'externe_id.regex' => 'Die Nummer der Plattform besteht aus Buchstaben, Ziffern, Punkt, Binde- und Unterstrich (höchstens 100 Zeichen).',
            'antragsart.in' => 'Unbekannte Antragsart; die erlaubten Schlüssel liefert GET …/antragsarten.',
            'beschluss.ergebnis.in' => 'Übertragen werden nur bewilligte oder teilbewilligte Anträge.',
            'ansprechpartner.rolle.in' => 'Unbekannte Rolle. Ansprechpartner ist immer eine erwachsene Person (Lehrkraft, Schulleitung, Eltern, sonstige).',
            'eingegangen_am.before_or_equal' => 'Das Eingangsdatum liegt in der Zukunft.',
            'beschluss.gefasst_am.before_or_equal' => 'Das Beschlussdatum liegt in der Zukunft.',
            'beschluss.gefasst_am.after_or_equal' => 'Der Beschluss liegt vor dem Eingang des Antrags.',
            '*.regex' => 'Das Format stimmt nicht.',
            'betrag_beantragt.regex' => 'Beträge als Text mit Punkt, z. B. „1240.00“.',
            'beschluss.betrag.regex' => 'Beträge als Text mit Punkt, z. B. „1240.00“.',
            'auszahlung.kontoinhaber.required_if' => 'Für eine Überweisung fehlt der Kontoinhaber.',
            'auszahlung.iban.required_if' => 'Für eine Überweisung fehlt die IBAN.',
        ];
    }

    private static function cent(string $betrag): int
    {
        [$euro, $cent] = array_pad(explode('.', $betrag, 2), 2, '0');

        return (int) $euro * 100 + (int) str_pad(substr($cent, 0, 2), 2, '0');
    }

    private static function betrag(string $betrag): string
    {
        $cent = self::cent($betrag);

        return intdiv($cent, 100).'.'.str_pad((string) ($cent % 100), 2, '0', STR_PAD_LEFT);
    }
}
