<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Datenschutz\Datenschutzinformation;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Mail\Message;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * E-Mail-Versand in Wellen (Fachkonzept 11.3, technische Konzeption „DMS, Mail, KI“ 5.6).
 *
 * Verschickt werden nur fertige Nachrichten (Momentaufnahme): Betreff, HTML mit Rahmen und Textteil
 * genau so, wie sie in `nachricht` stehen, dazu das Logo und die Anhänge aus `nachricht_anlage` (Mailanhaenge), bei einer
 * Weiterleitung die unveränderte .eml der Eingangsmail. Eine Welle nimmt die ältesten noch offenen E-Mails bis zur
 * Größe aus dem Vereinsparameter; offen heißt: nicht versendet, weniger Fehlversuche als erlaubt und
 * bei Aussendungen der Versandtag erreicht. Jeder Versuch wird als Zustellereignis festgehalten, mit
 * eigener Transaktion je E-Mail, damit ein Fehler nicht die schon versendeten zurückrollt.
 *
 * Der Mail-Server (SMTP des Vereinspostfachs, E-16) ist Betriebseinstellung in der .env.
 */
final class Versand
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** @return int Anzahl der in dieser Welle angenommenen E-Mails */
    public function welle(): int
    {
        $heute = now()->toDateString();
        $groesse = (int) $this->parameter->wert('kommunikation.versand_welle', $heute);
        $versendet = 0;
        foreach ($this->offen($groesse) as $n) {
            if ($this->senden($n)) {
                $versendet++;
            }
        }

        // Weiterleitungen und Antworten auf Kontaktanfragen sind seit 2.12.2026 ebenfalls Nachrichten (Befund 3 der
        // Datenmodell-Durchsicht) und gehen mit derselben Welle hinaus
        return $versendet;
    }

    /** Gibt es noch E-Mails, die eine weitere Welle versenden würde? */
    public function stehtAus(): bool
    {
        return $this->offen(1) !== [];
    }

    /**
     * Versandstand einer Aussendung für die Übersicht.
     *
     * @return array{versendet: int, fehlgeschlagen: int, offen: int}
     */
    public function stand(int $aussendungId): array
    {
        $versuche = (int) $this->parameter->wert('kommunikation.versand_versuche', now()->toDateString());
        $z = DB::selectOne(
            "select count(*) filter (where v.n > 0) as versendet,
                    count(*) filter (where v.n = 0 and f.n >= ?) as fehlgeschlagen,
                    count(*) filter (where v.n = 0 and f.n < ?) as offen
               from nachricht n
               cross join lateral (select count(*) as n from nachricht_zustellung z where z.nachricht_id = n.id and z.ereignis = 'versendet') v
               cross join lateral (select count(*) as n from nachricht_zustellung z where z.nachricht_id = n.id and z.ereignis = 'fehlgeschlagen') f
              where n.aussendung_id = ? and n.kanal = 'email'",
            [$versuche, $versuche, $aussendungId],
        );

        return ['versendet' => (int) $z->versendet, 'fehlgeschlagen' => (int) $z->fehlgeschlagen, 'offen' => (int) $z->offen];
    }

    /** @return list<\stdClass> */
    private function offen(int $anzahl): array
    {
        $heute = now()->toDateString();
        $versuche = (int) $this->parameter->wert('kommunikation.versand_versuche', $heute);

        return array_values(DB::select(
            "select n.id, n.partner_id, n.zweck, n.ziel, n.betreff, n.inhalt_html, n.inhalt_text, n.in_antwort_auf, array_to_json(n.referenzen) as referenzen
               from nachricht n
               left join aussendung a on a.id = n.aussendung_id
              where n.kanal = 'email'
                and (a.id is null or a.versandtag <= ?::date)
                and nachricht_freigegeben(n.id)
                and not exists (select 1 from nachricht_zustellung z where z.nachricht_id = n.id and z.ereignis in ('versendet', 'unzustellbar'))
                and (select count(*) from nachricht_zustellung z where z.nachricht_id = n.id and z.ereignis = 'fehlgeschlagen') < ?
              order by n.id
              limit ?",
            [$heute, $versuche, $anzahl],
        ));
    }

    private function senden(\stdClass $n): bool
    {
        // Gleichzeitige Läufe: wer die Sperre der Nachricht nicht bekommt, überlässt sie dem anderen
        return DB::transaction(function () use ($n): bool {
            if (! (bool) DB::selectOne('select pg_try_advisory_xact_lock(hashtext(?), ?) as frei', ['nachricht_versand', (int) $n->id])->frei
                || DB::table('nachricht_zustellung')->where(['nachricht_id' => $n->id, 'ereignis' => 'versendet'])->exists()) {
                return false;
            }
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'E-Mail-Versand', bezug: 'nachricht:'.$n->id);

            try {
                // Anhänge der Nachricht (genau die festgehaltenen Versionen) und das Logo aus ihrem HTML
                $anlagen = app(Anhaenge::class)->dateien(app(Anhaenge::class)->derNachricht((int) $n->id));
                $gesendet = Mail::html((string) $n->inhalt_html, function (Message $m) use ($n, $anlagen): void {
                    $m->to((string) $n->ziel)->subject((string) $n->betreff)->text((string) $n->inhalt_text);
                    Mailanhaenge::anhaengen($m, (string) $n->inhalt_html, $anlagen);
                    // Abmeldelink auch als Kopfzeile (RFC 2369): Mail-Programme zeigen dann selbst „Abbestellen“ an (11.3);
                    // ohne Partner (Weiterleitung, Kontaktantwort) gibt es nichts abzubestellen
                    $abmelden = app(Abmeldelink::class)->fuer($n->partner_id === null ? null : (int) $n->partner_id, (string) $n->zweck);
                    if ($abmelden !== null) {
                        $m->getSymfonyMessage()->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$abmelden.'>');
                        // Ein-Klick-Abmeldung (RFC 8058): Das Mail-Programm schickt POST an denselben signierten Link
                        $m->getSymfonyMessage()->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                    }
                    // Antwort auf eine Mail: Fadenbezug, damit das Mailprogramm sie in den Faden einsortiert (11.6)
                    if ($n->in_antwort_auf !== null) {
                        $kopf = $m->getSymfonyMessage()->getHeaders();
                        $kopf->addIdHeader('In-Reply-To', (string) $n->in_antwort_auf);
                        /** @var list<string> $referenzen */
                        $referenzen = json_decode((string) $n->referenzen, true, 512, JSON_THROW_ON_ERROR);
                        $kopf->addIdHeader('References', $referenzen === [] ? [(string) $n->in_antwort_auf] : $referenzen);
                    }
                });
            } catch (\Throwable $e) {
                DB::table('nachricht_zustellung')->insert([
                    'nachricht_id' => $n->id, 'ereignis' => 'fehlgeschlagen', 'detail' => mb_substr(trim($e->getMessage()) ?: $e::class, 0, 1000),
                ]);

                return false;
            }

            DB::table('nachricht_zustellung')->insert([
                'nachricht_id' => $n->id, 'ereignis' => 'versendet',
                'message_id' => $gesendet instanceof SentMessage ? $gesendet->getMessageId() : null,
            ]);
            // Trug der Fuß den Link auf die Datenschutzhinweise, ist die Person informiert (17.3, Nachweis)
            app(Datenschutzinformation::class)->nachMail($n, now()->toDateString());

            return true;
        });
    }
}
