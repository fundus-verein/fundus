<?php

declare(strict_types=1);

namespace App\Vereinsparameter;

use App\Freigaben\Freigaben;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Vereinsparameter über die Oberfläche ändern (Fachkonzept 5.12 Regel 8).
 *
 * Ablauf:
 *   aendern()       Person A mit Recht „Vereinsparameter ändern“ gibt einen neuen Wert ab Datum ein.
 *                   - Nicht finanzieller Parameter: gilt sofort.
 *                   - Finanzieller Parameter, Freigabe „finanzielle Parameter“ (bei den
 *                     Gläubigerangaben „Bankverbindung des Vereins“) eingeschaltet:
 *                     wird ein Antrag und wartet auf eine zweite Person.
 *                   - Finanzieller Parameter, Freigabe ausgeschaltet: gilt sofort, steht aber als
 *                     „ohne Zweitfreigabe“ in parameter_aenderung für die Nachkontrolle (I64).
 *   umsetzen()      Person B (nicht A) setzt den Antrag um; erst dann gilt der neue Wert.
 *   ablehnen()      Person B lehnt mit Grund ab.
 *   zurueckziehen() A zieht den eigenen Antrag zurück.
 *
 * Wer selbst beantragt hat, entscheidet nie selbst (I63); die Datenbank prüft das noch einmal.
 * Das Abschalten einer Freigabe ist selbst eine Änderung eines finanziellen Parameters und läuft
 * darum ebenfalls über einen Antrag, solange die Freigabe noch eingeschaltet ist.
 */
final class Parameteraenderungen
{
    public const string SOFORT = 'umgesetzt';

    public const string BEANTRAGT = 'beantragt';

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Freigaben $freigaben,
        private readonly Berechtigungen $berechtigungen,
    ) {}

    /**
     * @return string self::SOFORT oder self::BEANTRAGT
     */
    public function aendern(
        int $userId,
        string $schluessel,
        string $ab,
        mixed $wert,
        ?string $grundlage = null,
        ?string $kommentar = null,
        ?Folgezustaende $folge = null,
    ): string {
        $heute = $this->heute();
        $this->mussAendernDuerfen($userId, $heute);
        $grundlage = $this->leerAlsNull($grundlage);
        $kommentar = $this->leerAlsNull($kommentar);

        if (! $this->parameter->istFinanziell($schluessel)) {
            $this->parameter->festlegen($schluessel, $ab, $wert, Herkunft::Festgelegt, $grundlage, $kommentar, $folge);

            return self::SOFORT;
        }

        // Schon beim Beantragen prüfen, damit die zweite Person keinen ungültigen Antrag sieht
        $this->parameter->pruefen($schluessel, $ab, $wert, $grundlage, $kommentar, $heute);
        $sofort = ! $this->freigaben->verlangt($this->parameter->freigabeaktion($schluessel), $heute);

        DB::transaction(function () use ($userId, $schluessel, $ab, $wert, $grundlage, $kommentar, $folge, $sofort): void {
            if ($sofort) {
                $this->parameter->festlegen($schluessel, $ab, $wert, Herkunft::Festgelegt, $grundlage, $kommentar, $folge);
            }
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, "Vereinsparameter {$schluessel} beantragen", $grundlage, $kommentar);
            DB::insert(
                'insert into parameter_aenderung (schluessel, ab, wert, grundlage, kommentar, folge, status, beantragt_von, ohne_zweitfreigabe)
                 values (?, ?, ?::jsonb, ?, ?, ?, ?, ?, ?)',
                [
                    $schluessel, $ab, json_encode($wert, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $grundlage, $kommentar,
                    $this->folgeText($folge), $sofort ? self::SOFORT : self::BEANTRAGT, $userId, $sofort,
                ],
            );
        });

        return $sofort ? self::SOFORT : self::BEANTRAGT;
    }

    /** Eine zweite Person setzt den Antrag um: Jetzt erst gilt der neue Wert. */
    public function umsetzen(int $userId, int $antragId): void
    {
        $this->mussAendernDuerfen($userId, $this->heute());

        DB::transaction(function () use ($userId, $antragId): void {
            $antrag = $this->offenerAntrag($antragId);
            $this->mussAnderePersonSein($userId, $antrag);

            // Der Wert gilt ab dem beantragten Tag; festlegen() prüft Leitplanken und Rückwirkung
            // noch einmal mit dem heutigen Stand.
            $this->parameter->festlegen(
                $antrag->schluessel, $antrag->ab, json_decode($antrag->wert, true, flags: JSON_THROW_ON_ERROR),
                Herkunft::Festgelegt, $antrag->grundlage, $antrag->kommentar, $this->folgeAus($antrag->folge),
            );
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, "Vereinsparameter {$antrag->schluessel} umsetzen");
            DB::update("update parameter_aenderung set status = 'umgesetzt', entschieden_von = ?, entschieden_am = now() where id = ?", [$userId, $antragId]);
        });
    }

    public function ablehnen(int $userId, int $antragId, string $grund): void
    {
        $this->mussAendernDuerfen($userId, $this->heute());
        if (trim($grund) === '') {
            throw new ParameterUngueltig('Bitte einen Grund für die Ablehnung angeben.');
        }

        DB::transaction(function () use ($userId, $antragId, $grund): void {
            $antrag = $this->offenerAntrag($antragId);
            $this->mussAnderePersonSein($userId, $antrag);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, "Vereinsparameter {$antrag->schluessel} ablehnen", kommentar: $grund);
            DB::update(
                "update parameter_aenderung set status = 'abgelehnt', entschieden_von = ?, entschieden_am = now(), ablehnungsgrund = ? where id = ?",
                [$userId, trim($grund), $antragId],
            );
        });
    }

    public function zurueckziehen(int $userId, int $antragId): void
    {
        DB::transaction(function () use ($userId, $antragId): void {
            $antrag = $this->offenerAntrag($antragId);
            if ((int) $antrag->beantragt_von !== $userId) {
                throw new ParameterUngueltig('Zurückziehen kann nur, wer den Antrag gestellt hat.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, "Vereinsparameter {$antrag->schluessel} zurückziehen");
            DB::update("update parameter_aenderung set status = 'zurueckgezogen' where id = ?", [$antragId]);
        });
    }

    private function offenerAntrag(int $antragId): \stdClass
    {
        // FOR UPDATE: zwei Personen, die gleichzeitig umsetzen und ablehnen, kommen nacheinander dran
        $antrag = DB::selectOne('select * from parameter_aenderung where id = ? for update', [$antragId]);
        if ($antrag === null) {
            throw new ParameterUngueltig('Den Antrag gibt es nicht.');
        }
        if ($antrag->status !== self::BEANTRAGT) {
            throw new ParameterUngueltig("Der Antrag ist schon abgeschlossen ({$antrag->status}).");
        }

        return $antrag;
    }

    private function mussAnderePersonSein(int $userId, \stdClass $antrag): void
    {
        if (! $this->freigaben->darfFreigeben((int) $antrag->beantragt_von, $userId)) {
            throw new ParameterUngueltig('Umsetzen oder ablehnen muss eine andere Person als die, die beantragt hat (Vier-Augen-Prinzip).');
        }
    }

    private function mussAendernDuerfen(int $userId, string $heute): void
    {
        if (! $this->berechtigungen->darf($userId, Recht::VereinsparameterAendern, $heute)) {
            throw new ParameterUngueltig('Dafür fehlt das Recht „Vereinsparameter ändern“.');
        }
    }

    private function folgeText(?Folgezustaende $folge): ?string
    {
        return match ($folge) {
            Folgezustaende::Erhalten => 'erhalten',
            Folgezustaende::Ersetzen => 'ersetzen',
            null => null,
        };
    }

    private function folgeAus(?string $text): ?Folgezustaende
    {
        return match ($text) {
            'erhalten' => Folgezustaende::Erhalten,
            'ersetzen' => Folgezustaende::Ersetzen,
            default => null,
        };
    }

    private function leerAlsNull(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : trim($text);
    }

    private function heute(): string
    {
        return CarbonImmutable::today()->toDateString();
    }
}
