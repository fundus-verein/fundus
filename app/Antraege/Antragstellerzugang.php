<?php

declare(strict_types=1);

namespace App\Antraege;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Formulare\Anlagen;
use App\Kommunikation\Systemnachricht;
use App\Regelwerke\Regelwerke;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Zugang des Antragstellers zu genau seinem Antrag (Fachkonzept 13.3, 15.3): Stand sehen, Unterlagen nachreichen, Fassung der
 * Förderrichtlinie lesen. Nur mit dem Link aus der E-Mail; in der Datenbank steht sein Hash. Kein Einblick in interne Notizen.
 */
final class Antragstellerzugang
{
    /** Mehr Unterlagen nimmt der Zugang je Antrag nicht an (Missbrauch, Ablage) */
    private const int HOECHSTENS_DATEIEN = 30;

    public function __construct(private readonly Antraege $antraege, private readonly Vereinsparameter $parameter, private readonly Regelwerke $regelwerke) {}

    /** @return bool false, wenn der Antragsteller keine E-Mail-Adresse hat */
    public function versenden(int $antragId): bool
    {
        $heute = now()->toDateString();
        // Versandadresse wie bei jeder Mail: zustellbar, bestätigt, neueste (partner_email, 11.1)
        $email = DB::scalar('select e.adresse from antrag a cross join lateral partner_email(a.antragsteller_id, ?::date) e
                              where a.id = ? and e.rang = 1 and e.zustellbar', [$heute, $antragId]);
        if (! is_string($email) || trim($email) === '') {
            return false;
        }
        $email = Str::lower(trim($email));
        $token = Str::random(48);
        $antrag = $this->antraege->antrag($antragId);
        DB::transaction(function () use ($antragId, $email, $token, $antrag): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Zugang zum Antrag verschickt', bezug: 'antrag:'.$antragId);
            DB::table('antrag_zugang')->insert(['antrag_id' => $antragId, 'email' => $email, 'hash' => hash('sha256', $token), 'versendet_von' => Auth::id(),
                'gueltig_bis' => now()->addDays((int) $this->parameter->wert('antrag.zugang_tage', now()->toDateString()))]);
            app(Systemnachricht::class)->eilig($email, "Ihr Förderantrag {$antrag->nummer}", 'formulare.mail.antragszugang', ['link' => route('formulare.antrag', ['token' => $token]), 'nummer' => (string) $antrag->nummer,
                'titel' => (string) $this->antraege->aktuelleVersion($antragId)->titel]);
        });

        return true;
    }

    /** @return array{antrag_id: int, nummer: string, titel: string, eingang_am: string, status: string, unterlagen: list<string>, richtlinie: ?\stdClass}|null */
    public function laden(string $token): ?array
    {
        $id = DB::table('antrag_zugang')->where('hash', hash('sha256', $token))->where('gueltig_bis', '>', now())->value('antrag_id');
        if ($id === null) {
            return null;
        }
        $id = (int) $id;
        $antrag = $this->antraege->antrag($id);

        return ['antrag_id' => $id, 'nummer' => (string) $antrag->nummer, 'titel' => (string) $this->antraege->aktuelleVersion($id)->titel, 'eingang_am' => (string) $antrag->eingang_am,
            'status' => self::fuerAussen($this->antraege->status($id)), 'richtlinie' => $this->regelwerke->grundlagen('antrag_id', $id)[0] ?? null,
            'unterlagen' => array_values(DB::table('dokument_bezug as b')->join('dokument as d', 'd.id', '=', 'b.dokument_id')->where('b.antrag_id', $id)->orderBy('d.id')->pluck('d.titel')->map(strval(...))->all())];
    }

    /** @param  list<array{pfad: string, name: string}>  $dateien */
    public function nachreichen(string $token, array $dateien): int
    {
        $z = $this->laden($token) ?? throw new \DomainException('Dieser Link gilt nicht mehr.');
        if (count($z['unterlagen']) + count($dateien) > self::HOECHSTENS_DATEIEN) {
            throw new \DomainException('Für diesen Antrag liegen schon viele Unterlagen vor. Bitte melden Sie sich beim Verein.');
        }
        foreach ($dateien as $d) {
            Anlagen::pruefen($d['pfad'], $d['name']);
        }

        return DB::transaction(function () use ($z, $dateien): int {
            $dokumente = app(Dokumente::class);
            foreach ($dateien as $d) {
                $id = $dokumente->ablegen($d['pfad'], $d['name'], 'Nachgereicht zu '.$z['nummer'].': '.$d['name'], Eingangsweg::Portal, now()->toDateString(), 'foerderantrag', quelle: Quelle::Portal);
                $dokumente->antragBezug($id, $z['antrag_id'], Bezugsrolle::AnlageZu);
            }

            return count($dateien);
        });
    }

    /** Was der Antragsteller sieht: keine internen Zwischenstände */
    private static function fuerAussen(Antragsstatus $status): string
    {
        return match ($status) {
            Antragsstatus::Eingereicht => 'eingegangen',
            Antragsstatus::InVorpruefung, Antragsstatus::InBeratung, Antragsstatus::InAbstimmung, Antragsstatus::Vertagt => 'in Bearbeitung',
            Antragsstatus::Unvollstaendig => 'Unterlagen fehlen',
            Antragsstatus::RueckfrageOffen => 'Rückfrage an Sie offen (siehe E-Mail)',
            // Die Entscheidung teilt der Bescheid mit, nicht diese Seite
            Antragsstatus::Bewilligt, Antragsstatus::Teilbewilligt, Antragsstatus::Abgelehnt, Antragsstatus::FormalAbgelehnt => 'entschieden, Sie bekommen Bescheid',
            default => $status->bezeichnung(),
        };
    }
}
