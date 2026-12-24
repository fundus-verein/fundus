<?php

declare(strict_types=1);

namespace App\Veranstaltungen;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Helferdienste einer Veranstaltung und die Zusagen dazu (Fachkonzept 5.4.12, 14.2), z. B.
 * „Kuchenstand 14 bis 16 Uhr, 3 Personen“.
 *
 * Ein Dienst steht mit Bezeichnung, Zeitfenster und Bedarf in einer Zeile (E-37); Änderungen hält das
 * Änderungsprotokoll fest. Ein gestrichener Dienst wird gekennzeichnet, nicht gelöscht. Zusagen sind
 * Ereignisse; je Dienst und Helfer gilt das letzte. Mehr Zusagen als Bedarf sind erlaubt (lieber eine
 * Hand zu viel), die Übersicht zeigt das.
 */
final class Dienste
{
    public function __construct(private readonly Veranstaltungen $veranstaltungen) {}

    /**
     * Dienste einer Veranstaltung (ohne gestrichene) nach Beginn, mit Besetzung.
     *
     * @return list<\stdClass> mit id, bezeichnung, beginn, ende, benoetigt, besetzt
     */
    public function zurVeranstaltung(int $veranstaltungId): array
    {
        return array_values(DB::select(
            "select d.id, d.veranstaltung_id, d.bezeichnung, d.beginn, d.ende, d.benoetigt,
                    (select count(*) from (
                        select distinct on (partner_id) status from dienst_zusage
                         where dienst_id = d.id order by partner_id, id desc) l
                      where l.status <> 'abgesagt') as besetzt
               from dienst d
              where d.veranstaltung_id = ? and not d.gestrichen
              order by d.beginn, d.bezeichnung, d.id",
            [$veranstaltungId],
        ));
    }

    /** @return int die ID des Dienstes */
    public function anlegen(int $veranstaltungId, string $bezeichnung, string $beginn, string $ende, int $benoetigt): int
    {
        $werte = self::werte($bezeichnung, $beginn, $ende, $benoetigt);

        return DB::transaction(function () use ($veranstaltungId, $werte): int {
            $veranstaltung = $this->veranstaltungen->lesen($veranstaltungId);
            if ($veranstaltung === null) {
                throw new \DomainException('Diese Veranstaltung gibt es nicht.');
            }
            if ($veranstaltung->abgesagt) {
                throw new \DomainException('Die Veranstaltung ist abgesagt.');
            }
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Dienst anlegen');

            return (int) DB::table('dienst')->insertGetId(['veranstaltung_id' => $veranstaltungId, ...$werte]);
        });
    }

    public function aendern(int $id, string $bezeichnung, string $beginn, string $ende, int $benoetigt): void
    {
        $werte = self::werte($bezeichnung, $beginn, $ende, $benoetigt);
        DB::transaction(function () use ($id, $werte): void {
            $this->vorhanden($id);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Dienst ändern');
            DB::table('dienst')->where('id', $id)->update($werte);
        });
    }

    /** Dienst streichen. Zusagen bleiben als Nachweis stehen. */
    public function streichen(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $this->vorhanden($id);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Dienst streichen');
            DB::table('dienst')->where('id', $id)->update(['gestrichen' => true]);
        });
    }

    /** Den Dienst gibt es und er ist nicht gestrichen. */
    private function vorhanden(int $id): void
    {
        if (! DB::table('dienst')->where('id', $id)->where('gestrichen', false)->exists()) {
            throw new \DomainException('Diesen Dienst gibt es nicht (mehr).');
        }
    }

    /** Ein Helfer sagt zu (auch erneut nach einer Absage). */
    public function zusagen(int $dienstId, int $partnerId, ?string $bemerkung = null, Quelle $quelle = Quelle::Verwaltung): void
    {
        $status = $this->zusagestatus($dienstId, $partnerId);
        if ($status !== null && $status->besetzt()) {
            throw new \DomainException('Diese Person hat für den Dienst schon zugesagt.');
        }
        $this->vorhanden($dienstId);
        $this->ereignis($dienstId, $partnerId, Zusagestatus::Zugesagt, 'Dienst: Zusage', $bemerkung, $quelle);
    }

    public function absagen(int $dienstId, int $partnerId, ?string $bemerkung = null, Quelle $quelle = Quelle::Verwaltung): void
    {
        if ($this->zusagestatus($dienstId, $partnerId) !== Zusagestatus::Zugesagt) {
            throw new \DomainException('Absagen geht nur nach einer Zusage.');
        }
        $this->ereignis($dienstId, $partnerId, Zusagestatus::Abgesagt, 'Dienst: Absage', $bemerkung, $quelle);
    }

    public function erschienen(int $dienstId, int $partnerId): void
    {
        if ($this->zusagestatus($dienstId, $partnerId) !== Zusagestatus::Zugesagt) {
            throw new \DomainException('Erschienen kann nur sein, wer zugesagt hat.');
        }
        $this->ereignis($dienstId, $partnerId, Zusagestatus::Erschienen, 'Dienst: erschienen', null);
    }

    public function zusagestatus(int $dienstId, int $partnerId): ?Zusagestatus
    {
        $status = DB::table('dienst_zusage')->where('dienst_id', $dienstId)->where('partner_id', $partnerId)->orderByDesc('id')->value('status');

        return $status === null ? null : Zusagestatus::from((string) $status);
    }

    private function ereignis(int $dienstId, int $partnerId, Zusagestatus $status, string $vorgang, ?string $bemerkung, Quelle $quelle = Quelle::Verwaltung): void
    {
        $bemerkung = trim((string) $bemerkung);
        DB::transaction(function () use ($dienstId, $partnerId, $status, $vorgang, $bemerkung, $quelle): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, $quelle, $vorgang, kommentar: $bemerkung === '' ? null : $bemerkung);
            DB::table('dienst_zusage')->insert([
                'dienst_id' => $dienstId,
                'partner_id' => $partnerId,
                'status' => $status->value,
                // Zeit der Anwendung, nicht der Datenbank
                'zeitpunkt' => now(),
                'bemerkung' => $bemerkung === '' ? null : $bemerkung,
            ]);
        });
    }

    /** @return array<string, mixed> */
    private static function werte(string $bezeichnung, string $beginn, string $ende, int $benoetigt): array
    {
        $bezeichnung = trim($bezeichnung);
        if ($bezeichnung === '') {
            throw new \DomainException('Der Dienst braucht eine Bezeichnung.');
        }
        if (strtotime($ende) <= strtotime($beginn)) {
            throw new \DomainException('Das Zeitfenster endet vor seinem Beginn.');
        }
        if ($benoetigt < 1) {
            throw new \DomainException('Ein Dienst braucht mindestens eine Person.');
        }

        return [
            'bezeichnung' => $bezeichnung,
            'beginn' => date('Y-m-d H:i:s', (int) strtotime($beginn)),
            'ende' => date('Y-m-d H:i:s', (int) strtotime($ende)),
            'benoetigt' => $benoetigt,
        ];
    }
}
