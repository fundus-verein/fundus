<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Versandweg einer Nachricht im Ausgang ändern: E-Mail statt Brief oder umgekehrt (Fachkonzept 11.3; 4.12.2026,
 * Ergänzung zu E-48).
 *
 * Das Ziel bestimmt die Kanalwahl für den ausdrücklich gewählten Kanal (Kanalwahl::fuerKanal): Sperren, Einwilligung,
 * die für den Zweck zulässigen Kanäle und die Vorgabe des Partners gelten wie beim Erzeugen. Ohne zustellbare
 * E-Mail-Adresse bzw. gültige Anschrift geht der Wechsel nicht.
 *
 * Der Inhalt wird für den neuen Weg neu gesetzt. Hat niemand die Nachricht bearbeitet, entsteht sie aus der Vorlage des
 * Zwecks für den neuen Kanal (sonst aus derselben) mit den gespeicherten Werten des Anlasses; so stimmen auch Stellen mit
 * {{#wenn brief}}. Ist sie bearbeitet, bleibt der bearbeitete Text und wird nur neu gesetzt. Anhänge bleiben.
 *
 * Nicht wechseln lassen sich Nachrichten ohne Partner (Weiterleitung, Kontaktantwort), Teile einer Aussendung und
 * Vorabankündigungen: Deren Kanal und Ziel stehen als Nachweis an der Vorabankündigung (8.3); dort verwerfen und neu
 * ankündigen. Eine Mail mit Anhängen, die keine PDF sind, wird kein Brief. Ein Brief, der eine E-Mail nachsendet
 * (Briefnachsendung), bleibt ein Brief.
 *
 * Wie jede Bearbeitung steht der Wechsel in nachricht_bearbeitung (mit kanal_vorher); mit zweiter Person gibt danach
 * nicht frei, wer gewechselt hat. Die Datenbank lässt Kanal und Ziel nur mit diesem Vermerk ändern.
 */
final class Versandwegwechsel
{
    public function __construct(
        private readonly Kanalwahl $kanalwahl,
        private readonly Vorlagen $vorlagen,
        private readonly Nachrichtbearbeitung $bearbeitung,
    ) {}

    /**
     * Wohin die Nachricht wechseln würde, oder warum nicht.
     *
     * @return array{kanal: 'email'|'brief', ziel: ?string, hindernis: ?string} der andere Kanal, das neue Ziel bzw. der Grund, warum es nicht geht
     */
    public function moeglich(int $nachrichtId, ?string $tag = null): array
    {
        $n = $this->nachricht($nachrichtId);
        $neu = $n->kanal === 'email' ? 'brief' : 'email';
        $hindernis = $this->hindernis($n, $neu);
        if ($hindernis !== null) {
            return ['kanal' => $neu, 'ziel' => null, 'hindernis' => $hindernis];
        }
        $weg = $this->kanalwahl->fuerKanal((int) $n->partner_id, (string) $n->zweck, $tag ?? now()->toDateString(), $neu);
        if ($weg->kanal !== $neu) {
            return ['kanal' => $neu, 'ziel' => null, 'hindernis' => 'Als '.Vorlagen::KANAL[$neu].' nicht möglich: '.($weg->ausgeschlossen ?? 'kein Ziel').'.'];
        }

        return ['kanal' => $neu, 'ziel' => $neu === 'email' ? $weg->email : $weg->anschrift, 'hindernis' => null];
    }

    /**
     * Wechselt zum anderen Kanal und setzt Betreff und Inhalt neu.
     *
     * @return string der neue Kanal
     */
    public function wechseln(int $userId, int $nachrichtId, ?string $grund = null, ?string $tag = null): string
    {
        $tag ??= now()->toDateString();
        $grund = $grund !== null && trim($grund) !== '' ? trim($grund) : null;

        return DB::transaction(function () use ($userId, $nachrichtId, $grund, $tag): string {
            // Dieselbe Sperre wie beim Freigeben, Verwerfen und Bearbeiten (Ausgang::entscheiden)
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['nachricht_ausgang']);
            $n = $this->nachricht($nachrichtId);
            $hindernis = $this->bearbeitung->hindernis($userId, (int) $n->erstellt_von);
            if ($hindernis !== null) {
                throw new \DomainException($hindernis);
            }
            $ziel = $this->moeglich($nachrichtId, $tag);
            if ($ziel['hindernis'] !== null) {
                throw new \DomainException($ziel['hindernis']);
            }
            $neu = $n->kanal === 'email' ? 'brief' : 'email';
            $partner = (int) $n->partner_id;
            $zweck = (string) $n->zweck;
            $weg = $this->kanalwahl->fuerKanal($partner, $zweck, $tag, $neu);

            /** @var array<string, string> $werte */
            $werte = array_map(strval(...), (array) json_decode((string) ($n->platzhalterwerte ?? '{}'), true, flags: JSON_THROW_ON_ERROR));
            $bearbeitet = (bool) $n->eigener_text || DB::table('nachricht_bearbeitung')->where('nachricht_id', $nachrichtId)->whereNull('kanal_vorher')->exists();
            $fassungId = $bearbeitet ? (int) $n->vorlage_fassung_id : $this->fassungFuer((int) $n->vorlage_fassung_id, $zweck, $neu, $tag);
            $inhalt = $this->vorlagen->nachFassung($fassungId, $tag, $partner, $neu, $werte,
                $bearbeitet ? ['betreff' => (string) $n->betreff, 'text' => trim((string) ($n->quelltext ?? $n->inhalt_text))] : null, $zweck);

            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Versandweg im Ausgang ändern', 'nachricht:'.$nachrichtId,
                Vorlagen::KANAL[(string) $n->kanal].' → '.Vorlagen::KANAL[$neu].($grund === null ? '' : ': '.$grund));
            DB::table('nachricht_bearbeitung')->insert(['nachricht_id' => $nachrichtId, 'bearbeitet_von' => $userId, 'grund' => $grund, 'kanal_vorher' => $n->kanal]);
            DB::table('nachricht')->where('id', $nachrichtId)->update([
                'kanal' => $neu,
                'ziel' => $ziel['ziel'],
                'vorlage_fassung_id' => $fassungId,
                'betreff' => $inhalt['betreff'],
                'inhalt_html' => $neu === 'email' ? $inhalt['email'] : null,
                'inhalt_text' => $inhalt['text'].($neu === 'email' ? Textsatz::fusstext($partner, $zweck, $tag) : ''),
                'quelltext' => $inhalt['quelltext'],
                'inhalt_satz' => $neu === 'brief'
                    ? json_encode(Briefsatz::satz($partner, (int) $weg->anschriftId, $tag, $inhalt['betreff'], $inhalt['bloecke']) + Briefsatz::girocode($zweck, $partner, $werte, $tag), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                    : null,
            ]);

            return $neu;
        });
    }

    /** Warum diese Nachricht ihren Weg grundsätzlich nicht wechseln kann; null, wenn sie es kann */
    private function hindernis(\stdClass $n, string $neu): ?string
    {
        return match (true) {
            $n->partner_id === null || in_array($n->zweck, Nachrichten::OHNE_VORLAGE, true) => 'Diese Nachricht geht nur per E-Mail an die eingetragene Adresse.',
            $n->aussendung_id !== null => 'Den Weg einer Aussendung legt die Aussendung fest.',
            $n->nachgesandt_von !== null => 'Dieser Brief sendet eine E-Mail nach und bleibt ein Brief. Wenn er nicht mehr nötig ist, bitte verwerfen.',
            DB::table('vorabankuendigung')->where('nachricht_id', $n->id)->exists() => 'Kanal und Ziel einer Vorabankündigung stehen als Nachweis fest. Bitte verwerfen und im Lastschriftlauf neu ankündigen.',
            $neu === 'brief' && DB::table('nachricht_anlage as a')->join('dokument_version as v', 'v.id', '=', 'a.dokument_version_id')
                ->where('a.nachricht_id', $n->id)->where('v.mime', '<>', Anhaenge::PDF)->exists() => 'Ein Brief kann nur PDF-Anhänge tragen. Bitte verwerfen und als Brief neu schreiben.',
            default => null,
        };
    }

    /** Fassung für den neuen Kanal: die eigene Vorlage, wenn sie passt, sonst die heute wählbare Vorlage des Zwecks für den Kanal, sonst dieselbe */
    private function fassungFuer(int $fassungId, string $zweck, string $neu, string $tag): int
    {
        $vorlage = DB::table('vorlage_fassung as f')->join('vorlage as v', 'v.id', '=', 'f.vorlage_id')->where('f.id', $fassungId)->first(['v.id', 'v.kanal']);
        if ($vorlage === null || Vorlagen::passt((string) $vorlage->kanal, $neu)) {
            return $fassungId;
        }
        $andere = $this->vorlagen->jeKanal($zweck)[$neu] ?? null;
        $fassung = $andere === null ? null : $this->vorlagen->fassung($andere, $tag);

        return $fassung === null ? $fassungId : (int) $fassung->id;
    }

    private function nachricht(int $id): \stdClass
    {
        $n = DB::selectOne(
            'select n.*, a.erstellt_von, a.entschieden_am from nachricht n join nachricht_ausgang a on a.nachricht_id = n.id where n.id = ?',
            [$id],
        ) ?? throw new \DomainException('Diese Nachricht liegt nicht im Ausgang.');
        if ($n->entschieden_am !== null) {
            throw new \DomainException('Die Nachricht ist schon entschieden; ihr Versandweg bleibt.');
        }

        return $n;
    }
}
