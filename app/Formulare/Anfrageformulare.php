<?php

declare(strict_types=1);

namespace App\Formulare;

use App\Kassenbuch\Kontoart;
use App\Rechnungen\Girocodeerzeugung;
use App\Veranstaltungen\Veranstaltungen;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator as Pruefung;
use Illuminate\Validation\Validator;

/**
 * Die kurzen öffentlichen Formulare (Fachkonzept 15.1): Kontakt, Spende und Anmeldung zu einer öffentlichen
 * Veranstaltung. Sie gehen denselben Weg wie die Anträge (Formulareingaenge): bestätigte Adresse, dann entscheidet ein Mensch.
 */
final class Anfrageformulare
{
    public const string KONTAKT = 'kontakt';

    public const string SPENDE = 'spende';

    public const string VERANSTALTUNG = 'veranstaltung';

    /** @var array<string, string> Art => Bezeichnung */
    public const array BEZEICHNUNG = [self::KONTAKT => 'Kontakt', self::SPENDE => 'Spende', self::VERANSTALTUNG => 'Anmeldung zur Veranstaltung'];

    public const string FASSUNG = '1';

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** @param  array<string, mixed>  $eingabe */
    public static function pruefer(string $art, array $eingabe): Validator
    {
        $regeln = [
            'vorname' => ['required', 'string', 'max:100'], 'nachname' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:254'], 'telefon' => ['nullable', 'string', 'max:40'],
            'datenschutz' => ['accepted'],
        ] + match ($art) {
            self::KONTAKT => ['titel' => ['required', 'string', 'max:200'], 'beschreibung' => ['required', 'string', 'max:5000']],
            self::SPENDE => [
                'betrag' => ['required', 'regex:/^\d{1,6}(\.\d{1,2})?$/', 'gt:0'], 'spendenzweck' => ['nullable', 'string', 'max:200'], 'bescheinigung' => ['nullable', 'in:1'],
                'strasse' => ['nullable', 'required_with:bescheinigung', 'string', 'max:120'], 'hausnummer' => ['nullable', 'string', 'max:20'],
                'plz' => ['nullable', 'required_with:bescheinigung', 'string', 'max:10'], 'ort' => ['nullable', 'required_with:bescheinigung', 'string', 'max:100'],
            ],
            default => ['personen' => ['required', 'integer', 'min:1', 'max:20']],
        };

        return Pruefung::make($eingabe, $regeln, [
            'vorname.required' => 'Bitte den Vornamen angeben.', 'nachname.required' => 'Bitte den Nachnamen angeben.',
            'email.*' => 'Bitte eine gültige E-Mail-Adresse angeben; dorthin schicken wir den Bestätigungslink.',
            'titel.required' => 'Bitte einen Betreff angeben.', 'beschreibung.required' => 'Bitte Ihre Nachricht eingeben.',
            'betrag.*' => 'Bitte den Betrag als Zahl angeben, zum Beispiel 50,00.',
            'strasse.required_with' => 'Für eine Zuwendungsbestätigung brauchen wir Ihre Straße.', 'plz.required_with' => 'Für eine Zuwendungsbestätigung brauchen wir Ihre Postleitzahl.',
            'ort.required_with' => 'Für eine Zuwendungsbestätigung brauchen wir Ihren Ort.',
            'personen.*' => 'Bitte angeben, wie viele Personen kommen (1 bis 20).',
            'datenschutz.accepted' => 'Bitte bestätigen Sie, dass Sie die Datenschutzhinweise gelesen haben.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $eingabe
     * @return array<string, mixed>
     */
    public static function vorbereiten(array $eingabe): array
    {
        if (isset($eingabe['betrag']) && is_string($eingabe['betrag'])) {
            $betrag = trim(str_replace([' ', '€'], '', $eingabe['betrag']));
            $eingabe['betrag'] = str_contains($betrag, ',') ? str_replace(',', '.', str_replace('.', '', $betrag)) : $betrag;
        }

        return $eingabe;
    }

    /**
     * @param  array<string, mixed>  $geprueft
     * @return array<string, string>
     */
    public static function angaben(array $geprueft): array
    {
        unset($geprueft['datenschutz']);

        return array_filter(array_map(fn (mixed $w): string => trim((string) $w), $geprueft), fn (string $w): bool => $w !== '');
    }

    /** Öffentliche Veranstaltung mit offener Anmeldung, oder null */
    public function veranstaltung(int $id): ?\stdClass
    {
        $dienst = app(Veranstaltungen::class);
        $v = $dienst->eingeschaltet() ? $dienst->lesen($id) : null;

        return $v !== null && $v->zielgruppe === 'oeffentlich' && $v->anmeldung_erforderlich && ! $v->abgesagt && $v->beginn > now()->toDateTimeString() ? $v : null;
    }

    /**
     * Konto für die Spende (auch eines, das Fundus erst ab dem Beginn der Buchführung führt) mit GiroCode (als Bild im Seitentext, nichts von fremden Servern); null ohne Girokonto.
     *
     * @return array{empfaenger: string, iban: string, zweck: string, qr: string}|null
     */
    public function ueberweisung(string $betrag, string $name): ?array
    {
        $heute = now()->toDateString();
        $iban = DB::scalar('select z.iban from geldkonto k join geldkonto_zustand z on z.geldkonto_id = k.id where k.kontoart = ? and z.iban is not null and (upper_inf(z.gueltig) or upper(z.gueltig) > ?::date) order by z.gueltig @> ?::date desc, lower(z.gueltig), k.id limit 1', [Kontoart::Girokonto->value, $heute, $heute]);
        if (! is_string($iban)) {
            return null;
        }
        $empfaenger = trim((string) ($this->parameter->wert('lastschrift.name_bei_bank', $heute) ?: $this->parameter->wert('verein.name', $heute)));
        $zweck = 'Spende '.$name;
        $iban = str_replace(' ', '', $iban);

        return ['empfaenger' => $empfaenger, 'iban' => trim(chunk_split($iban, 4, ' ')), 'zweck' => $zweck,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode(Girocodeerzeugung::svg(Girocodeerzeugung::inhalt($empfaenger, $iban, number_format((float) $betrag, 2, '.', ''), $zweck)))];
    }
}
