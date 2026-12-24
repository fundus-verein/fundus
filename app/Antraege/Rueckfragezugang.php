<?php

declare(strict_types=1);

namespace App\Antraege;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Formulare\Anlagen;
use App\Kommunikation\Systemnachricht;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Antragstellerzugang für Rückfragen (Fachkonzept 13.3, 13.5, 15.3).
 *
 * Stellt der Vorstand eine Rückfrage, schickt Fundus der antragstellenden Person eine E-Mail mit einem persönlichen
 * Link (48 Zeichen, in der Datenbank nur sein Hash). Wer den Link hat, hat Zugriff auf die Mail: Das genügt, um die
 * Frage zu lesen und zu beantworten, auch als Nichtmitglied und ohne Konto. Der Link gilt für genau diese Rückfrage
 * und eine Antwort, danach zeigt er sie nur noch an. Er gibt keinen Einblick in andere Anträge (15.3).
 *
 * Die Antwort geht denselben Weg wie die von der Verwaltung erfasste ({@see Antraege::antwortErfassen}), mit Quelle
 * „Portal“ und ohne Erfasser. Anlagen werden Dokumente der Art „Förderantrag“ im DMS und hängen am Antrag; der Link
 * hat die Adresse bewiesen, darum brauchen sie keine Zwischenablage wie im Entwurf.
 */
final class Rueckfragezugang
{
    public function __construct(private readonly Vereinsparameter $parameter, private readonly Antraege $antraege) {}

    /**
     * Den Link zur Rückfrage an die Adresse des Antragstellers schicken.
     *
     * @return bool false, wenn der Antragsteller keine E-Mail-Adresse hat; die Verwaltung erfasst die Antwort dann selbst
     */
    public function versenden(int $rueckfrageId): bool
    {
        $rueckfrage = DB::table('rueckfrage')->where('id', $rueckfrageId)->first();
        if (! $rueckfrage instanceof \stdClass) {
            throw new \DomainException('Diese Rückfrage gibt es nicht.');
        }
        $heute = now()->toDateString();
        $email = DB::scalar(
            'select e.adresse from antrag a cross join lateral partner_email(a.antragsteller_id, ?::date) e
              where a.id = ? and e.rang = 1 and e.zustellbar', [$heute, $rueckfrage->antrag_id],
        );
        if (! is_string($email) || trim($email) === '') {
            return false;
        }
        $email = Str::lower(trim($email));
        $token = Str::random(48);
        $tage = (int) ($this->parameter->wert('antrag.rueckfrage_link_tage', (string) $rueckfrage->gestellt_am) ?? 60);

        DB::transaction(function () use ($rueckfrageId, $email, $token, $tage): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Antwortlink zur Rückfrage verschickt');
            // Einmal setzbare Spalten an der Rückfrage (E-37): ein zweiter Link zur selben Rückfrage geht nicht
            $gesetzt = DB::table('rueckfrage')->where('id', $rueckfrageId)->whereNull('zugang_versendet_am')->update([
                'zugang_versendet_am' => DB::raw('now()'), 'zugang_email' => $email, 'zugang_hash' => hash('sha256', $token),
                'zugang_gueltig_bis' => now()->addDays($tage),
            ]);
            if ($gesetzt !== 1) {
                throw new \DomainException('Zu dieser Rückfrage ist der Antwortlink schon verschickt.');
            }
        });

        $antrag = $this->antraege->antrag((int) $rueckfrage->antrag_id);
        app(Systemnachricht::class)->eilig($email, "Rückfrage zu Ihrem Förderantrag {$antrag->nummer}", 'formulare.mail.rueckfrage', [
            'link' => route('formulare.rueckfrage', ['token' => $token]),
            'nummer' => $antrag->nummer,
            'titel' => $this->antraege->aktuelleVersion((int) $rueckfrage->antrag_id)->titel,
            'frage' => $rueckfrage->frage,
            'frist' => $rueckfrage->frist,
        ]);

        return true;
    }

    /**
     * Rückfrage, Antrag und gegebenenfalls die Antwort zu einem Link.
     *
     * @return array{rueckfrage_id: int, nummer: string, titel: string, frage: string, gestellt_am: string, frist: string|null, gueltig: bool, antwort: \stdClass|null, anlagen: list<string>}|null null, wenn der Link unbekannt ist
     */
    public function laden(string $token): ?array
    {
        $zeile = DB::table('rueckfrage as r')
            ->where('r.zugang_hash', hash('sha256', $token))
            ->selectRaw('r.id as rueckfrage_id, r.zugang_gueltig_bis as gueltig_bis, r.antrag_id, r.frage, r.gestellt_am::text as gestellt_am, r.frist::text as frist')->first();
        if (! $zeile instanceof \stdClass) {
            return null;
        }
        $antwort = DB::table('rueckfrage_antwort')->where('rueckfrage_id', $zeile->rueckfrage_id)->first();
        $anlagen = [];
        if ($antwort instanceof \stdClass) {
            foreach (DB::table('rueckfrage_antwort_anlage as x')->join('dokument as d', 'd.id', '=', 'x.dokument_id')
                ->where('x.antwort_id', $antwort->id)->orderBy('x.id')->pluck('d.titel') as $titel) {
                $anlagen[] = (string) $titel;
            }
        }

        return [
            'rueckfrage_id' => (int) $zeile->rueckfrage_id,
            'nummer' => (string) $this->antraege->antrag((int) $zeile->antrag_id)->nummer,
            'titel' => (string) $this->antraege->aktuelleVersion((int) $zeile->antrag_id)->titel,
            'frage' => (string) $zeile->frage,
            'gestellt_am' => (string) $zeile->gestellt_am,
            'frist' => $zeile->frist === null ? null : (string) $zeile->frist,
            // Beantwortete Rückfragen zeigt der Link weiter an; antworten lässt sich nur vor Ablauf
            'gueltig' => $antwort === null && now()->lessThan($zeile->gueltig_bis),
            'antwort' => $antwort instanceof \stdClass ? $antwort : null,
            'anlagen' => $anlagen,
        ];
    }

    /**
     * Die Antwort der antragstellenden Person speichern.
     *
     * @param  list<array{pfad: string, name: string}>  $dateien  Anlagen (lokale Datei und Name), höchstens Anlagen::MAX_ANLAGEN
     *
     * @throws \DomainException wenn der Link nicht mehr gilt, schon beantwortet ist oder eine Datei nicht angenommen wird
     */
    public function antworten(string $token, string $antwort, array $dateien): void
    {
        if (trim($antwort) === '') {
            throw new \DomainException('Bitte schreiben Sie eine Antwort.');
        }
        if (count($dateien) > Anlagen::MAX_ANLAGEN) {
            throw new \DomainException('Es sind höchstens '.Anlagen::MAX_ANLAGEN.' Anlagen möglich.');
        }
        $gesamt = 0;
        foreach ($dateien as $datei) {
            $gesamt += Anlagen::pruefen($datei['pfad'], $datei['name'])['groesse'];
        }
        if ($gesamt > Anlagen::MAX_BYTE_GESAMT) {
            throw new \DomainException('Alle Anlagen zusammen dürfen höchstens '.intdiv(Anlagen::MAX_BYTE_GESAMT, 1024 * 1024).' MB groß sein.');
        }

        DB::transaction(function () use ($token, $antwort, $dateien): void {
            $zugang = DB::table('rueckfrage')->where('zugang_hash', hash('sha256', $token))->first(['id as rueckfrage_id', 'zugang_gueltig_bis as gueltig_bis']);
            if (! $zugang instanceof \stdClass || now()->greaterThanOrEqualTo($zugang->gueltig_bis)) {
                throw new \DomainException('Dieser Link gilt nicht mehr.');
            }
            // Zwei gleichzeitige Antworten auf dieselbe Rückfrage: die zweite wartet und sieht dann „schon beantwortet“
            // (rueckfrage ist nur anfügbar; FOR UPDATE bräuchte das Recht zum Ändern, darum eine Sperre je Rückfrage)
            DB::select("select pg_advisory_xact_lock(hashtext('rueckfrage_antwort'), (? % 2147483647)::integer)", [(int) $zugang->rueckfrage_id]);
            $rueckfrage = DB::table('rueckfrage')->where('id', $zugang->rueckfrage_id)->sole();
            $heute = now()->toDateString();

            $antwortId = $this->antraege->antwortErfassen((int) $rueckfrage->id, $antwort, $heute, ueberPortal: true);

            $dokumente = app(Dokumente::class);
            foreach ($dateien as $datei) {
                $name = Anlagen::dateiname($datei['name']);
                $dokumentId = $dokumente->ablegen($datei['pfad'], $name, 'Anlage zur Antwort auf eine Rückfrage: '.$name,
                    Eingangsweg::Portal, $heute, 'foerderantrag', quelle: Quelle::Portal);
                $dokumente->antragBezug($dokumentId, (int) $rueckfrage->antrag_id, Bezugsrolle::AnlageZu, Quelle::Portal);
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Portal, 'Anlage zur Antwort auf eine Rückfrage');
                DB::table('rueckfrage_antwort_anlage')->insert(['antwort_id' => $antwortId, 'dokument_id' => $dokumentId]);
            }
        });
    }
}
