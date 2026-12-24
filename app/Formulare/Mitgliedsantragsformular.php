<?php

declare(strict_types=1);

namespace App\Formulare;

use App\Kassenbuch\Geldkonten;
use App\Lastschrift\Mandatstext;
use App\Mitglieder\Mitgliedsarten;
use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator as Pruefung;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Das öffentliche Formular „Mitgliedsantrag“ (Fachkonzept 15.1, 6.1, 8.1): welche Angaben es verlangt und wie
 * sie geprüft werden. Es beantragt die Mitgliedschaft einer natürlichen Person; Organisationen nehmen
 * Mitarbeitende des Vereins weiterhin selbst auf.
 *
 * Beitrag: Bei freiem Beitragsmodell wählt die Person ihren Jahresbeitrag, mindestens den Mindestbetrag der
 * gewählten Mitgliedsart (Beitragssatz). Beim festen Modell fragt das Formular nicht nach einem Betrag.
 *
 * SEPA-Mandat: nur auf ausdrücklichen Wunsch, nie vorbelegt (15.4). Wer es wählt, bestätigt den Wortlaut des
 * Vereins mit einem eigenen Häkchen; Wortlaut, Fassung und Gläubiger-ID werden mit der Eingabe gespeichert.
 * Die Bankdaten kommen in ein eigenes Dokument (Migration 2026_12_28_110000), nicht in die Beitrittserklärung.
 */
final class Mitgliedsantragsformular
{
    public const string ART = 'mitgliedsantrag';

    public const string FASSUNG = '1';

    /** Felder, die nur im Mandat-Dokument stehen, nie in der Beitrittserklärung */
    public const array BANKFELDER = ['kontoinhaber', 'iban', 'bic', 'mandatstext', 'mandatstext_fassung', 'glaeubiger_id'];

    public function __construct(
        private readonly Mitgliedsarten $arten,
        private readonly Vereinsparameter $parameter,
        private readonly Mandatstext $mandatstext,
    ) {}

    /**
     * Mitgliedsarten, die eine Person beantragen darf (Schalter „im öffentlichen Antrag wählbar“), mit Mindestbeitrag, falls der Verein ein freies Beitragsmodell hat.
     *
     * @return array<int, array{bezeichnung: string, mindest: string|null, vorschlag: string|null}>
     */
    public function arten(string $stichtag): array
    {
        $frei = $this->parameter->wert('beitrag.modell', $stichtag) === 'frei';
        $ergebnis = [];
        foreach ($this->arten->imAntragWaehlbar($stichtag) as $id => $bezeichnung) {
            $saetze = $frei ? DB::table('beitragssatz as s')
                ->join('beitragsart_zustand as z', fn ($j) => $j->on('z.beitragsart_id', '=', 's.beitragsart_id')->whereRaw('z.gueltig @> ?::date', [$stichtag]))
                ->where('s.mitgliedsart_id', $id)->where('z.kategorie', 'regelmaessig')->whereRaw('s.gueltig @> ?::date', [$stichtag])
                ->get(['s.mindestbetrag', 's.vorschlagsbetrag']) : collect();
            // Genau ein regelmäßiger Satz: eindeutig. Sonst fragt das Formular nicht nach dem Betrag; das klärt der Verein.
            $satz = $saetze->count() === 1 ? $saetze->first() : null;
            $ergebnis[$id] = [
                'bezeichnung' => $bezeichnung,
                'mindest' => $satz === null ? null : number_format((float) $satz->mindestbetrag, 2, '.', ''),
                'vorschlag' => $satz === null || $satz->vorschlagsbetrag === null ? null : number_format((float) $satz->vorschlagsbetrag, 2, '.', ''),
            ];
        }

        return $ergebnis;
    }

    /**
     * Beträge schreibt man mit Komma („1.234,50“): in die Form der Regeln bringen („1234.50“).
     *
     * @param  array<string, mixed>  $eingabe
     * @return array<string, mixed>
     */
    public static function vorbereiten(array $eingabe): array
    {
        if (isset($eingabe['jahresbeitrag']) && is_string($eingabe['jahresbeitrag'])) {
            $betrag = trim(str_replace([' ', '€'], '', $eingabe['jahresbeitrag']));
            $eingabe['jahresbeitrag'] = str_contains($betrag, ',') ? str_replace(',', '.', str_replace('.', '', $betrag)) : $betrag;
        }
        if (isset($eingabe['iban']) && is_string($eingabe['iban'])) {
            $eingabe['iban'] = Geldkonten::ibanOhneLeerzeichen($eingabe['iban']);
        }

        return $eingabe;
    }

    /** @param  array<string, mixed>  $eingabe */
    public function pruefer(array $eingabe, string $stichtag): Validator
    {
        $arten = $this->arten($stichtag);
        $mitMandat = ! empty($eingabe['mandat']);
        // Nur eine Art: Das Formular fragt nicht danach
        if (count($arten) === 1 && blank($eingabe['mitgliedsart_id'] ?? null)) {
            $eingabe['mitgliedsart_id'] = (string) array_key_first($arten);
        }

        $pruefer = Pruefung::make($eingabe, [
            'vorname' => ['required', 'string', 'max:100'],
            'nachname' => ['required', 'string', 'max:100'],
            'geburtsdatum' => ['required', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'strasse' => ['required', 'string', 'max:120'],
            'hausnummer' => ['required', 'string', 'max:20'],
            'plz' => ['required', 'string', 'max:10'],
            'ort' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:254'],
            'telefon' => ['nullable', 'string', 'max:40'],
            'mitgliedsart_id' => ['required', Rule::in(array_keys($arten))],
            'jahresbeitrag' => ['nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
            'satzung' => ['accepted'],
            'datenschutz' => ['accepted'],
            'mandat' => ['nullable', 'in:1'],
            'mandat_bestaetigung' => [$mitMandat ? 'accepted' : 'nullable'],
            'kontoinhaber' => [$mitMandat ? 'required' : 'nullable', 'string', 'max:70'],
            'iban' => [$mitMandat ? 'required' : 'nullable', 'string', 'max:34'],
            'bic' => ['nullable', 'string', 'regex:/^[A-Za-z]{6}[A-Za-z0-9]{2}([A-Za-z0-9]{3})?$/'],
        ], [
            'vorname.required' => 'Bitte den Vornamen angeben.',
            'nachname.required' => 'Bitte den Nachnamen angeben.',
            'geburtsdatum.required' => 'Bitte das Geburtsdatum angeben.',
            'geburtsdatum.*' => 'Das Geburtsdatum stimmt nicht. Bitte so eingeben: 31.12.1980.',
            'strasse.required' => 'Bitte die Straße angeben.',
            'hausnummer.required' => 'Bitte die Hausnummer angeben.',
            'plz.required' => 'Bitte die Postleitzahl angeben.',
            'ort.required' => 'Bitte den Ort angeben.',
            'email.*' => 'Bitte eine gültige E-Mail-Adresse angeben; dorthin schicken wir den Bestätigungslink.',
            'mitgliedsart_id.*' => 'Bitte die Art der Mitgliedschaft wählen.',
            'jahresbeitrag.regex' => 'Bitte den Jahresbeitrag als Zahl angeben, zum Beispiel 24,00.',
            'satzung.accepted' => 'Bitte bestätigen Sie, dass Sie die Satzung des Vereins anerkennen.',
            'datenschutz.accepted' => 'Bitte bestätigen Sie, dass Sie die Datenschutzhinweise gelesen haben.',
            'mandat_bestaetigung.accepted' => 'Bitte bestätigen Sie den Text des Lastschriftmandats, wenn Sie es erteilen möchten.',
            'kontoinhaber.required' => 'Bitte den Kontoinhaber angeben.',
            'iban.required' => 'Bitte die IBAN angeben.',
            'bic.regex' => 'Die BIC hat nicht das richtige Format (8 oder 11 Zeichen).',
        ]);

        $pruefer->after(function (Validator $v) use ($eingabe, $arten, $stichtag, $mitMandat): void {
            $this->weitere($v, $eingabe, $arten, $stichtag, $mitMandat);
        });

        return $pruefer;
    }

    /**
     * Prüfungen, die mehrere Felder brauchen: Mindestalter, Mindestbeitrag, IBAN, Mandat nur wenn möglich.
     *
     * @param  array<string, mixed>  $eingabe
     * @param  array<int, array{bezeichnung: string, mindest: string|null, vorschlag: string|null}>  $arten
     */
    private function weitere(Validator $v, array $eingabe, array $arten, string $stichtag, bool $mitMandat): void
    {
        if (! $v->errors()->has('geburtsdatum') && filled($eingabe['geburtsdatum'] ?? null)) {
            $mindestalter = (int) $this->parameter->wert('mitgliedschaft.mindestalter', $stichtag);
            if ($mindestalter > 0 && CarbonImmutable::parse((string) $eingabe['geburtsdatum'])->addYears($mindestalter)->toDateString() > $stichtag) {
                $v->errors()->add('geburtsdatum', "Die Mitgliedschaft ist erst ab {$mindestalter} Jahren möglich.");
            }
        }

        $art = $arten[(int) ($eingabe['mitgliedsart_id'] ?? 0)] ?? null;
        if ($art !== null && $art['mindest'] !== null) {
            $betrag = (string) ($eingabe['jahresbeitrag'] ?? '');
            if ($betrag === '' && ! $v->errors()->has('jahresbeitrag')) {
                $v->errors()->add('jahresbeitrag', 'Bitte Ihren Jahresbeitrag angeben, mindestens '.Anzeige::euro($art['mindest']).'.');
            } elseif ($betrag !== '' && ! $v->errors()->has('jahresbeitrag') && (float) $betrag < (float) $art['mindest']) {
                $v->errors()->add('jahresbeitrag', 'Der Jahresbeitrag beträgt mindestens '.Anzeige::euro($art['mindest']).'.');
            }
        }

        if ($mitMandat) {
            if (! $this->mandatstext->verfuegbar($stichtag)) {
                $v->errors()->add('mandat', 'Ein Lastschriftmandat ist hier zurzeit nicht möglich. Bitte lassen Sie das Häkchen weg; der Verein meldet sich wegen der Zahlung.');
            }
            if (! $v->errors()->has('iban') && ! Geldkonten::ibanGueltig(Geldkonten::ibanOhneLeerzeichen((string) ($eingabe['iban'] ?? '')))) {
                $v->errors()->add('iban', 'Die IBAN stimmt nicht: Länge oder Prüfziffer passen nicht.');
            }
        }
    }

    /**
     * Die geprüften Eingaben als Angaben des Eingangs: nur Felder des Formulars, ohne Leeres. Beim Mandat kommen
     * der Wortlaut und die Fassung dazu, die die Person vor sich hatte.
     *
     * @param  array<string, mixed>  $geprueft
     * @return array<string, string>
     */
    public function angaben(array $geprueft, string $stichtag): array
    {
        $felder = ['vorname', 'nachname', 'geburtsdatum', 'strasse', 'hausnummer', 'plz', 'ort', 'email', 'telefon', 'mitgliedsart_id', 'jahresbeitrag'];
        $angaben = [];
        foreach ($felder as $feld) {
            $wert = trim((string) ($geprueft[$feld] ?? ''));
            if ($wert !== '') {
                $angaben[$feld] = $wert;
            }
        }
        if (! empty($geprueft['mandat'])) {
            $text = $this->mandatstext->text($stichtag);
            $angaben += [
                'mandat' => '1',
                'kontoinhaber' => trim((string) $geprueft['kontoinhaber']),
                'iban' => Geldkonten::ibanOhneLeerzeichen((string) $geprueft['iban']),
                'mandatstext' => $text,
                'mandatstext_fassung' => Mandatstext::fassung($text, $stichtag),
                'glaeubiger_id' => $this->mandatstext->glaeubigerId($stichtag),
            ];
            if (filled($geprueft['bic'] ?? null)) {
                $angaben['bic'] = strtoupper(trim((string) $geprueft['bic']));
            }
        }

        return $angaben;
    }
}
