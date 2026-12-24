<?php

declare(strict_types=1);

namespace App\Postfach;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Die Zuordnung einer Mail zu einem Partner prüfen und berichtigen (Fachkonzept 11.6).
 *
 * Fundus schlägt den Partner nur nach der Absenderadresse vor ({@see Absenderzuordnung}); der Vorschlag
 * gilt als ungeprüft, weil Absender sich fälschen lassen. Ein Mensch bestätigt ihn oder wählt einen
 * anderen. Eine Mail hängt mit ihrer .eml und ihren Anlagen am Partner (Dokumentbezug), damit sie in
 * dessen Dokumenten erscheint; ändert sich die Zuordnung, ziehen die Bezüge mit.
 *
 * Recht und Transaktion der Aufrufer-Seite: Die Oberfläche prüft „Dokumente bearbeiten“. Die Dienste hier
 * öffnen ihre Transaktion selbst und tragen Wer und Warum ins Änderungsprotokoll ein (E-07).
 */
final class Eingangsmails
{
    /** Der Vorschlag stimmt: Ein Mensch hat die Mail angesehen und den Absender erkannt. */
    public function partnerBestaetigen(int $mailId): void
    {
        DB::transaction(function () use ($mailId): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Zuordnung einer E-Mail bestätigen', bezug: 'e-mail:'.$mailId);
            $mail = $this->sperren($mailId);
            if ($mail->partner_id === null) {
                throw new \DomainException('Diese Mail hat noch keinen Partner, den man bestätigen könnte.');
            }
            if ($mail->partner_geprueft_am !== null) {
                throw new \DomainException('Die Zuordnung ist schon bestätigt.');
            }
            DB::table('eingangsmail')->where('id', $mailId)->update(['partner_geprueft_am' => now()]);
        });
    }

    /**
     * Beim Einordnen der .eml mit „Betrifft“ (5.12.2026): Hat die Mail noch keinen Partner, wird sie ihm zugeordnet;
     * schlägt Fundus denselben vor, ist das die Bestätigung. Eine andere, schon bestätigte Zuordnung bleibt unverändert.
     */
    public function ausEinordnen(int $dokumentId, int $partnerId): void
    {
        $mail = DB::table('eingangsmail')->where('dokument_id', $dokumentId)->first(['id', 'partner_id', 'partner_geprueft_am']);
        if (! $mail instanceof \stdClass) {
            return;
        }
        if ($mail->partner_id === null || ($mail->partner_geprueft_am === null && (int) $mail->partner_id !== $partnerId)) {
            $this->partnerZuordnen((int) $mail->id, $partnerId, $mail->partner_id === null ? null : 'Beim Einordnen als „Betrifft“ gewählt');
        } elseif ((int) $mail->partner_id === $partnerId && $mail->partner_geprueft_am === null) {
            $this->partnerBestaetigen((int) $mail->id);
        }
    }

    /**
     * Die Mail einem Partner zuordnen. Wer schon einen Vorschlag oder eine Zuordnung ändert, korrigiert
     * und muss das begründen (G10). Wer eine Mail ohne Partner zuordnet, schreibt sie nur fort.
     */
    public function partnerZuordnen(int $mailId, int $partnerId, ?string $begruendung = null): void
    {
        DB::transaction(function () use ($mailId, $partnerId, $begruendung): void {
            $mail = $this->sperren($mailId);
            $korrektur = $mail->partner_id !== null;
            Kontext::vorgang(
                $korrektur ? Aenderungsart::Korrektur : Aenderungsart::Fortschreibung,
                Quelle::Verwaltung, 'E-Mail einem Partner zuordnen', bezug: 'e-mail:'.$mailId, kommentar: $begruendung,
            );
            if (! DB::table('partner')->where('id', $partnerId)->exists()) {
                throw new \DomainException('Diesen Partner gibt es nicht.');
            }
            if ($mail->partner_id !== null && (int) $mail->partner_id === $partnerId) {
                throw new \DomainException('Die Mail gehört schon zu diesem Partner.');
            }

            $dokumente = $this->dokumente($mailId);
            if ($mail->partner_id !== null) {
                DB::table('dokument_bezug')->whereIn('dokument_id', $dokumente)->where('partner_id', $mail->partner_id)->delete();
            }
            foreach ($dokumente as $dokumentId) {
                DB::table('dokument_bezug')->insertOrIgnore(['dokument_id' => $dokumentId, 'rolle' => 'betrifft', 'partner_id' => $partnerId]);
            }
            // Ein Mensch hat entschieden und damit auch geprüft
            DB::table('eingangsmail')->where('id', $mailId)->update([
                'partner_id' => $partnerId, 'partner_quelle' => 'manuell', 'partner_geprueft_am' => now(),
            ]);
        });
    }

    /** @return list<int> die .eml und alle als Dokument abgelegten Anlagen */
    private function dokumente(int $mailId): array
    {
        $ids = DB::table('eingangsmail_anlage')->where('eingangsmail_id', $mailId)->whereNotNull('dokument_id')->pluck('dokument_id')->all();
        $ids[] = DB::table('eingangsmail')->where('id', $mailId)->value('dokument_id');

        return array_values(array_map('intval', $ids));
    }

    private function sperren(int $mailId): \stdClass
    {
        $mail = DB::table('eingangsmail')->where('id', $mailId)->lockForUpdate()->first();
        if (! $mail instanceof \stdClass) {
            throw new \DomainException('Diese Mail gibt es nicht.');
        }

        return $mail;
    }
}
