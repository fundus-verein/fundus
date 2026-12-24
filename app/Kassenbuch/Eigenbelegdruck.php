<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Kommunikation\Erscheinungsbild;
use App\Kommunikation\Typst;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Ein Eigenbeleg als PDF (Fachkonzept 10.6): Fundus setzt ihn beim Anlegen und legt ihn als Dokument
 * der Art „Systembeleg“ ab. Ändert sich, was auf dem Blatt steht (Bestätigung, Berichtigung), kommt eine
 * neue Version dazu; die alte bleibt (3.8 Regel 6). Für Eigenbelege von vorher holt
 * {@see nacherstellen()} das PDF nach; der Zeitplan ruft das auf.
 */
final class Eigenbelegdruck
{
    public const DOKUMENTKLASSE = 'systembeleg';

    public function __construct(
        private readonly Dokumente $dokumente,
        private readonly Vereinsparameter $parameter,
    ) {}

    /** Das PDF eines Eigenbelegs, so wie er jetzt in der Datenbank steht */
    public function pdf(int $belegId, ?string $heute = null): string
    {
        $heute ??= now()->toDateString();
        $b = DB::selectOne(
            'select g.*, j.bezeichnung as jahr, a.name as angelegt_name, s.name as bestaetigt_name
               from beleg g
               join geschaeftsjahr j on j.id = g.geschaeftsjahr_id
               left join users a on a.id = g.angelegt_von
               left join users s on s.id = g.bestaetigt_von
              where g.id = ?', [$belegId]);
        if (! $b instanceof \stdClass || $b->belegart !== Belege::EIGENBELEG) {
            throw new \DomainException("Beleg {$belegId} ist kein Eigenbeleg.");
        }
        $titel = 'Eigenbeleg '.$b->belegnummer;

        return Typst::pdf('eigenbeleg.typ', [
            'titel' => $titel,
            'verein' => (string) $this->parameter->wert('verein.name', $heute),
            'kopf' => Erscheinungsbild::daten($heute),
            'angaben' => [
                ['Belegnummer', (string) $b->belegnummer],
                ['Geschäftsjahr', (string) $b->jahr],
                ['Belegdatum', Anzeige::datum($b->belegdatum)],
                // Ohne Betrag: Vorgang ohne Geldfluss, z. B. Ausgleich auf 0 (10.6)
                ['Betrag', $b->betrag === null ? 'kein Geldfluss' : Anzeige::euro($b->betrag)],
                ['Aussteller', (string) $b->aussteller],
                ['Angelegt', ($b->angelegt_name ?? 'System').' am '.Anzeige::datum($b->angelegt_am)],
                ['Ablageort (Papier)', (string) ($b->ablageort ?? '–')],
            ],
            'begruendung' => (string) $b->eigenbeleg_begruendung,
            'bestaetigung' => match (true) {
                $b->bestaetigt_von !== null => 'Bestätigt von '.$b->bestaetigt_name.' am '.Anzeige::datum($b->bestaetigt_am).' (zweite Person).',
                (bool) $b->ohne_zweitfreigabe => 'Ohne Zweitfreigabe angelegt; die Nachkontrolle wurde benachrichtigt.',
                default => 'Noch nicht bestätigt. Erst mit der Bestätigung durch eine zweite Person belegt der Eigenbeleg eine Buchung.',
            },
            // Papierlos ist die Vorgabe: Wer wann angelegt und bestätigt hat, steht schon in den Angaben
            // und im Änderungsprotokoll; Unterschriftsfelder nur auf Wunsch des Vereins (10.6, GoBD)
            'unterschriften' => $this->parameter->wert('kassenbuch.eigenbeleg_unterschriftsfelder', $heute) === true
                ? ['Aussteller', 'Bestätigung'] : [],
            'ohne_unterschrift' => 'Elektronisch in Fundus erstellt, gültig ohne Unterschrift. '
                .'Wer den Beleg wann angelegt, bestätigt oder berichtigt hat, steht im Änderungsprotokoll.',
            'fusszeile' => $titel.' · erstellt von Fundus am '.Anzeige::datum($heute),
        ], Erscheinungsbild::dateien($heute));
    }

    /**
     * PDF setzen und ablegen: beim ersten Mal als neues Dokument am Beleg, danach als neue Version.
     * Läuft in der Transaktion des Aufrufers.
     *
     * @return int ID des Dokuments
     */
    public function ablegen(int $belegId, string $grund): int
    {
        $pdf = $this->pdf($belegId);
        $beleg = DB::table('beleg')->where('id', $belegId)->sole(['belegnummer', 'dokument_id']);
        $datei = tempnam(sys_get_temp_dir(), 'eigenbeleg');
        file_put_contents($datei, $pdf);
        try {
            $name = 'eigenbeleg-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $beleg->belegnummer).'.pdf';
            if ($beleg->dokument_id !== null) {
                $this->dokumente->neueVersion((int) $beleg->dokument_id, $datei, $name, $grund);

                return (int) $beleg->dokument_id;
            }
            $dokumentId = $this->dokumente->ablegen($datei, $name, 'Eigenbeleg '.$beleg->belegnummer,
                Eingangsweg::System, now()->toDateString(), self::DOKUMENTKLASSE, quelle: Quelle::System);
            DB::table('beleg')->where('id', $belegId)->update(['dokument_id' => $dokumentId]);

            return $dokumentId;
        } finally {
            @unlink($datei);
        }
    }

    /**
     * Eigenbelege ohne PDF nachholen (von vor dieser Funktion). Jeder in eigener Transaktion, damit ein
     * Fehler nicht die anderen aufhält; der nächste Lauf versucht es wieder.
     *
     * @return array{erstellt: int, fehler: list<string>}
     */
    public function nacherstellen(): array
    {
        $erstellt = 0;
        $fehler = [];
        $offen = DB::table('beleg')->where('belegart', Belege::EIGENBELEG)->whereNull('dokument_id')
            ->whereNull('storniert_am')->orderBy('id')->pluck('belegnummer', 'id');
        foreach ($offen as $id => $nummer) {
            try {
                DB::transaction(function () use ($id): void {
                    Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Eigenbeleg als PDF nacherstellen');
                    DB::table('beleg')->where('id', $id)->lockForUpdate()->first();
                    $this->ablegen((int) $id, 'Eigenbeleg nacherstellt');
                });
                $erstellt++;
            } catch (\Throwable $e) {
                $fehler[] = "{$nummer}: {$e->getMessage()}";
            }
        }

        return ['erstellt' => $erstellt, 'fehler' => $fehler];
    }
}
