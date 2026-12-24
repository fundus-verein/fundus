<?php

declare(strict_types=1);

namespace App\Postfach;

use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Vorstand\Einladungsnachlauf;
use Illuminate\Support\Facades\DB;

/**
 * Aus einem Zustellbericht im Postfach folgt, dass eine Nachricht von Fundus nicht angekommen ist
 * (Fachkonzept 11.3 und 11.6): Zur Nachricht entsteht das Zustellereignis „unzustellbar“, und die
 * E-Mail-Adresse bekommt „unzustellbar seit“; die Kommunikationsauswahl nimmt dann den Brief
 * (Kanalwahl, Zustellweg).
 *
 * Was Fundus dabei NICHT aus der Mail übernimmt: Welche Adresse betroffen ist, bestimmt allein die
 * eigene Nachricht (`nachricht.ziel`), nicht der Text des Berichts. Zugeordnet wird über die
 * Message-ID, die Fundus beim Versand selbst vergeben hat und die niemand erraten kann. Ein
 * gefälschter Bericht kann also keine fremde Adresse sperren. Vorläufige Fehler (Postfach voll,
 * Server nicht erreichbar, Status 4.x.x) sperren nichts.
 *
 * Läuft innerhalb der Transaktion, die die Mail übernimmt: Zustellereignis, Adresse und Mail
 * entstehen zusammen oder gar nicht.
 */
final class Zustellfehler
{
    public function __construct(private readonly Partnerverwaltung $partner) {}

    /**
     * @return ?int die ID der Nachricht, auf die sich der Bericht bezieht (null: Fundus kennt die Mail nicht)
     */
    public function verbuchen(Zustellbericht $bericht, string $heute): ?int
    {
        if ($bericht->urspruenglicheMessageId === null || ! $bericht->endgueltig) {
            return null;
        }

        // Die beim Versand gespeicherte Kennung ist die des Mail-Servers, mit oder ohne spitze Klammern
        $kennung = trim($bericht->urspruenglicheMessageId, '<> ');
        $nachricht = DB::selectOne(
            "select n.id, n.partner_id, n.ziel
               from nachricht_zustellung z
               join nachricht n on n.id = z.nachricht_id
              where z.ereignis = 'versendet' and lower(trim(both '<> ' from z.message_id)) = lower(?)",
            [$kennung],
        );
        if ($nachricht === null) {
            return null;
        }

        $detail = trim('Rückläufer'.($bericht->status === null ? '' : ' (Status '.$bericht->status.')').($bericht->grund === null ? '' : ': '.$bericht->grund));
        // Ein Rückläufer je Nachricht genügt; Server melden manchmal mehrfach
        if (! DB::table('nachricht_zustellung')->where(['nachricht_id' => $nachricht->id, 'ereignis' => 'unzustellbar'])->exists()) {
            DB::table('nachricht_zustellung')->insert([
                'nachricht_id' => $nachricht->id, 'ereignis' => 'unzustellbar', 'detail' => mb_substr($detail, 0, 1000),
            ]);
        }

        // Ohne Partner (Weiterleitung an freie Adresse, Kontaktantwort) gibt es keine Adresse in den Stammdaten zu markieren
        if ($nachricht->partner_id !== null) {
            $this->adresseMarkieren((int) $nachricht->partner_id, (string) $nachricht->ziel, $heute);
        }
        // Einladung zur Mitgliederversammlung: sofort Brief hinterher (14.1), erst wenn Ereignis und Adresse festgeschrieben sind
        DB::afterCommit(fn (): int => app(Einladungsnachlauf::class)->lauf());

        return (int) $nachricht->id;
    }

    private function adresseMarkieren(int $partnerId, string $adresse, string $heute): void
    {
        $zeilen = DB::select(
            'select e.email_adresse_id as id, e.unzustellbar_seit from partner_email(?, ?::date) e where lower(e.adresse) = lower(btrim(?))',
            [$partnerId, $heute, $adresse],
        );
        foreach ($zeilen as $zeile) {
            // Schon markiert: Der frühere Tag bleibt, er sagt, seit wann die Adresse nicht mehr geht
            if ($zeile->unzustellbar_seit !== null) {
                continue;
            }
            $this->partner->fortschreiben(
                Merkmalsgruppe::Email, (int) $zeile->id, $heute, ['unzustellbar_seit' => $heute],
                Folgezustaende::Erhalten, 'Rückläufer aus dem Vereinspostfach',
            );
        }
    }
}
