<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Anlässe für Nachrichten, die Fundus bei einem fachlichen Vorgang vorschlägt (Fachkonzept 11.3; 23.11.2026,
 * Backlog 17).
 *
 * Bei bestimmten Vorgängen entsteht eine Nachricht an die betroffene Person, z. B. die Begrüßung bei der Aufnahme
 * oder die Bestätigung einer Kündigung. Ob und wie, legt der Verein je Anlass als Vereinsparameter fest
 * (Leitlinie „konfigurierbar“, 5.12):
 *
 *   aus          keine Nachricht, kein Häkchen
 *   anbieten     Häkchen im Dialog, nicht gesetzt
 *   vorschlagen  Häkchen im Dialog, gesetzt
 *   automatisch  kein Häkchen; die Nachricht entsteht immer
 *
 * Grundsatz (23.11.2026): Jede dieser Nachrichten an Mitglieder geht in den Ausgang (App\Kommunikation\Ausgang)
 * und erst nach der Freigabe hinaus, auch bei „automatisch“. Nur die Eingangsbestätigung des öffentlichen
 * Mitgliedsantrags ist eine Systemmail, weil es dann noch keinen Partner gibt; sie kennt nur „aus“ und „automatisch“.
 *
 * KATALOG beschreibt jeden Anlass für die Seite „Automatische Nachrichten“ und das Handbuch. Die Vereinsparameter
 * stehen wörtlich hier, damit KatalogWirkungTest sieht, dass sie gelesen werden.
 */
final class Anlaesse
{
    public const string AUS = 'aus';

    public const string ANBIETEN = 'anbieten';

    public const string VORSCHLAGEN = 'vorschlagen';

    public const string AUTOMATISCH = 'automatisch';

    /** @var array<string, string> Modus => Klartext für Auswahl und Liste */
    public const array MODI = [
        // Beschriftung nach 27.11.2026: wie das Häkchen steht und ob man es ändern kann; gespeichert bleibt der Schlüssel
        self::AUS => 'nie',
        self::ANBIETEN => 'aus (wählbar)',
        self::VORSCHLAGEN => 'an (abwählbar)',
        self::AUTOMATISCH => 'immer',
    ];

    /**
     * Anlass => Vereinsparameter, Bezeichnung, wo man ihn auslöst, die Zwecke der Nachricht und ob sie in den Ausgang geht.
     *
     * @var array<string, array{parameter: string, bezeichnung: string, wo: string, zwecke: list<string>, ausgang: bool, hinweis: string}>
     */
    public const array KATALOG = [
        'aufnahme' => [
            'parameter' => 'kommunikation.anlass_aufnahme',
            'bezeichnung' => 'Mitglied aufnehmen',
            'wo' => 'Mitglieder › Neues Mitglied',
            'zwecke' => ['mandatsbestaetigung', 'begruessung'],
            'ausgang' => true,
            'hinweis' => 'Mit Mandat „Begrüßung mit Mandatsbestätigung“ (zugleich Dauer-Vorabankündigung), ohne Mandat „Begrüßung“.',
        ],
        'mandat' => [
            'parameter' => 'kommunikation.anlass_mandat',
            'bezeichnung' => 'SEPA-Mandat erfassen',
            'wo' => 'Partneransicht › Beiträge & Bank › Mandat erfassen',
            'zwecke' => ['mandat_bestaetigung'],
            'ausgang' => true,
            'hinweis' => 'Läuft schon ein Jahresbeitrag über das Mandat, gilt die Bestätigung als Dauer-Vorabankündigung.',
        ],
        'antrag_eingang' => [
            'parameter' => 'kommunikation.anlass_antrag_eingang',
            'bezeichnung' => 'Online-Mitgliedsantrag bestätigt',
            'wo' => 'öffentliches Formular „Mitgliedsantrag“, nach dem Bestätigungslink',
            'zwecke' => [],
            'ausgang' => false,
            'hinweis' => 'Systemmail „Ihr Antrag ist eingegangen“ an die Adresse aus dem Formular, sofort, ohne Ausgang.',
        ],
        'antrag_angenommen' => [
            'parameter' => 'kommunikation.anlass_antrag_angenommen',
            'bezeichnung' => 'Aufnahmeantrag annehmen',
            'wo' => 'Partneransicht › Mitgliedschaft › Annehmen',
            'zwecke' => ['begruessung'],
            'ausgang' => true,
            'hinweis' => '„Begrüßung“; nennt ein vorhandenes Mandat und, wenn schon ein Jahresbeitrag darüber läuft, Betrag und Termin (dann zugleich Dauer-Vorabankündigung).',
        ],
        'antrag_abgelehnt' => [
            'parameter' => 'kommunikation.anlass_antrag_abgelehnt',
            'bezeichnung' => 'Aufnahmeantrag ablehnen',
            'wo' => 'Partneransicht › Mitgliedschaft › Ablehnen',
            'zwecke' => ['aufnahme_abgelehnt'],
            'ausgang' => true,
            'hinweis' => 'Mitteilung an den Antragsteller.',
        ],
        'kuendigung' => [
            'parameter' => 'kommunikation.anlass_kuendigung',
            'bezeichnung' => 'Kündigung erfassen',
            'wo' => 'Partneransicht › Mitgliedschaft › Kündigung erfassen / Kündigen zum GJ-Ende',
            'zwecke' => ['kuendigungsbestaetigung'],
            'ausgang' => true,
            'hinweis' => '„immer“: aus der Vorlage direkt in den Ausgang. „aus (wählbar)“/„an (abwählbar)“: der Haken öffnet Mail oder Brief zum Bearbeiten. Kündigungen ohne Bestätigung zeigt die Arbeitsliste.',
        ],
        // Teil B (23.11.2026): weitere Anlässe, Vorgabe „anbieten“
        'mandat_widerruf' => [
            'parameter' => 'kommunikation.anlass_mandat_widerruf',
            'bezeichnung' => 'SEPA-Mandat widerrufen',
            'wo' => 'Partneransicht › Beiträge & Bank › Widerruf ab …',
            'zwecke' => ['mandat_widerruf'],
            'ausgang' => true,
            'hinweis' => 'Bestätigt dem Zahler den Widerruf; danach zieht der Verein nichts mehr ein.',
        ],
        'kontowechsel' => [
            'parameter' => 'kommunikation.anlass_kontowechsel',
            'bezeichnung' => 'Kontowechsel am Mandat',
            'wo' => 'Partneransicht › Beiträge & Bank › Kontowechsel ab …',
            'zwecke' => ['mandat_kontowechsel'],
            'ausgang' => true,
            'hinweis' => 'Nennt das neue Konto; läuft schon ein Jahresbeitrag über das Mandat, auch Betrag und Termin (dann zugleich neue Vorabankündigung).',
        ],
        'beitragsaenderung' => [
            'parameter' => 'kommunikation.anlass_beitragsaenderung',
            'bezeichnung' => 'Beitrag ändern',
            'wo' => 'Beiträge & Lastschrift › Beitragsvereinbarungen › Ändern ab …',
            'zwecke' => ['beitragsaenderung'],
            'ausgang' => true,
            'hinweis' => 'Nennt den neuen Beitrag; mit aktivem Beitragsmandat auch Betrag und Termin des nächsten Einzugs (dann zugleich neue Vorabankündigung).',
        ],
        'streichung' => [
            'parameter' => 'kommunikation.anlass_streichung',
            'bezeichnung' => 'Mitglied streichen',
            'wo' => 'Partneransicht › Mitgliedschaft › Streichen',
            'zwecke' => ['streichung'],
            'ausgang' => true,
            'hinweis' => 'Mitteilung über die Streichung mit dem letzten Tag der Mitgliedschaft.',
        ],
        'ausschluss' => [
            'parameter' => 'kommunikation.anlass_ausschluss',
            'bezeichnung' => 'Mitglied ausschließen',
            'wo' => 'Partneransicht › Mitgliedschaft › Ausschluss beschließen',
            'zwecke' => ['ausschluss'],
            'ausgang' => true,
            'hinweis' => 'Mitteilung mit Begründung und Hinweis auf die Berufung.',
        ],
        // 26.11.2026: nach dem Zusammenführen einer doppelt geführten Person, Vorgabe „anbieten“
        'zusammenfuehrung' => [
            'parameter' => 'kommunikation.anlass_zusammenfuehrung',
            'bezeichnung' => 'Doppelte Einträge zusammenführen',
            'wo' => 'Mitglieder › Stammdatenpflege › Dubletten › Zusammenführen …',
            'zwecke' => ['zusammenfuehrung_mitteilung'],
            'ausgang' => true,
            'hinweis' => 'Nennt die gültige Mitgliedsnummer, den Eintritt, den Beitrag und die gespeicherten Kontaktdaten zum Prüfen; nie Name oder Anschrift des anderen Eintrags.',
        ],
    ];

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** Der Modus des Anlasses am Tag (Vereinsparameter) */
    public function modus(string $anlass, ?string $tag = null): string
    {
        $schluessel = self::KATALOG[$anlass]['parameter'] ?? throw new \InvalidArgumentException("Unbekannter Anlass: {$anlass}");
        $wert = (string) $this->parameter->wert($schluessel, $tag ?? now()->toDateString());

        return array_key_exists($wert, self::MODI) ? $wert : self::AUS;
    }

    /** Zeigt der Dialog ein Häkchen für die Nachricht? */
    public function haekchen(string $anlass, ?string $tag = null): bool
    {
        return in_array($this->modus($anlass, $tag), [self::ANBIETEN, self::VORSCHLAGEN], true);
    }

    /** Ist das Häkchen vorbelegt? */
    public function vorbelegt(string $anlass, ?string $tag = null): bool
    {
        return $this->modus($anlass, $tag) === self::VORSCHLAGEN;
    }

    /** Entsteht die Nachricht ohne Häkchen? */
    public function automatisch(string $anlass, ?string $tag = null): bool
    {
        return $this->modus($anlass, $tag) === self::AUTOMATISCH;
    }

    /**
     * Soll die Nachricht entstehen? automatisch immer, mit Häkchen nach der Eingabe, aus nie.
     */
    public function gewuenscht(string $anlass, bool $haekchen, ?string $tag = null): bool
    {
        return match ($this->modus($anlass, $tag)) {
            self::AUTOMATISCH => true,
            self::ANBIETEN, self::VORSCHLAGEN => $haekchen,
            default => false,
        };
    }

    /**
     * Für die Seite „Automatische Nachrichten“: je Anlass der Modus heute und ob es für seine Zwecke Vorlagen gibt.
     *
     * @return list<array{anlass: string, bezeichnung: string, wo: string, modus: string, modus_text: string, zwecke: string, vorlagen: string, ausgang: bool, hinweis: string, parameter: string}>
     */
    public function uebersicht(?string $tag = null): array
    {
        $tag ??= now()->toDateString();
        $bezeichnungen = DB::table('kommunikationszweck')->pluck('bezeichnung', 'schluessel')->all();
        $vorlagen = DB::table('vorlage_je_kanal')->select('zweck', 'kanal')->distinct()->get()
            ->groupBy('zweck')->map(fn ($zeilen): array => $zeilen->pluck('kanal')->all())->all();

        $liste = [];
        foreach (self::KATALOG as $anlass => $a) {
            $modus = $this->modus($anlass, $tag);
            $vorhanden = [];
            foreach ($a['zwecke'] as $zweck) {
                // Reihenfolge wie Vorlagen::KANAL (E-Mail vor Brief), nicht wie die Datenbank sie liefert
                $kanaele = array_values(array_intersect_key(Vorlagen::KANAL, array_flip($vorlagen[$zweck] ?? [])));
                $vorhanden[] = ($bezeichnungen[$zweck] ?? $zweck).': '.($kanaele === [] ? 'keine Vorlage' : implode(', ', $kanaele));
            }
            $liste[] = [
                'anlass' => $anlass, 'bezeichnung' => $a['bezeichnung'], 'wo' => $a['wo'],
                'modus' => $modus, 'modus_text' => self::MODI[$modus],
                'zwecke' => implode(', ', array_map(fn (string $z): string => (string) ($bezeichnungen[$z] ?? $z), $a['zwecke'])) ?: 'Eingangsbestätigung',
                'vorlagen' => $vorhanden === [] ? 'fester Text' : implode(' · ', $vorhanden),
                'ausgang' => $a['ausgang'], 'hinweis' => $a['hinweis'], 'parameter' => $a['parameter'],
            ];
        }

        return $liste;
    }
}
