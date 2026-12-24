<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;

/**
 * Eine schon gesendete E-Mail noch einmal als Brief nachsenden (Fachkonzept 11.3; 10.12.2026), etwa wenn die Mail
 * unzustellbar war oder die Person auf Papier besteht.
 *
 * Die E-Mail bleibt unverändert als Nachweis stehen. Der Brief ist eine neue Nachricht, die auf sie verweist
 * (`nachricht.nachgesandt_von`), und geht wie jede Einzelnachricht durch den Ausgang (Freigabe) in den Briefstapel.
 * Das unterscheidet ihn vom Versandwegwechsel (Versandwegwechsel), der nur eine noch offene Nachricht im Ausgang umstellt.
 *
 * Der Inhalt entsteht wie beim Versandwegwechsel: Hat niemand die Mail bearbeitet, setzt Fundus sie aus der Briefvorlage
 * ihres Zwecks mit den gespeicherten Werten neu, damit Stellen mit {{#wenn brief}} stimmen; sonst bleibt ihr Text. Lässt
 * der Zweck keinen Brief zu (etwa die Antwort auf eine Mail), geht der Text als „Persönliche Nachricht“. Der Weg folgt der
 * Kanalwahl für ausdrücklich gewählten Brief: Sperren und Einwilligungen gelten, die Anschrift ist die heute geltende.
 * Auf Wunsch steht über der Anrede ein Hinweis auf die E-Mail (Vereinsparameter `kommunikation.nachsendung_hinweis`).
 *
 * Auch Teile einer Aussendung (z. B. die Einladung zur Versammlung) lassen sich so nachsenden; der Brief ist dann eine
 * Einzelnachricht, nicht Teil der Aussendung (10.12.2026). Nicht nachsenden lassen sich Weiterleitungen und
 * Kontaktantworten: Sie haben keine Person mit Anschrift.
 *
 * Recht: „Nachrichten an einzelne Personen schreiben“ wie die persönliche Nachricht.
 */
final class Briefnachsendung
{
    public function __construct(
        private readonly Kanalwahl $kanalwahl,
        private readonly Nachrichten $nachrichten,
        private readonly Vorlagen $vorlagen,
        private readonly Ausgang $ausgang,
        private readonly Berechtigungen $berechtigungen,
        private readonly Vereinsparameter $parameter,
    ) {}

    /** Darf die Person überhaupt nachsenden? (für Knöpfe) */
    public function darf(int $userId): bool
    {
        return $this->berechtigungen->darf($userId, Recht::NachrichtSchreiben, now()->toDateString());
    }

    /** Kommt die Nachricht grundsätzlich für den Knopf in Frage: eine hinausgegangene oder unzustellbare E-Mail an eine Person */
    public function inFrage(int $nachrichtId): bool
    {
        $n = DB::table('nachricht')->where('id', $nachrichtId)->first(['kanal', 'partner_id', 'zweck']);

        return $n !== null && $n->kanal === 'email' && $n->partner_id !== null && ! in_array($n->zweck, Nachrichten::OHNE_VORLAGE, true)
            && $this->versendetAm($nachrichtId) !== null;
    }

    /**
     * Wohin der Brief ginge, oder warum es nicht geht; dazu, ob die Mail unzustellbar war und ob schon Briefe nachgesandt wurden.
     *
     * @return array{ziel: ?string, hindernis: ?string, unzustellbar: bool, email: string, versendet_am: ?string, schon: list<string>}
     */
    public function moeglich(int $nachrichtId, ?string $tag = null): array
    {
        $tag ??= now()->toDateString();
        $n = $this->nachricht($nachrichtId);
        $ergebnis = [
            'ziel' => null, 'hindernis' => null, 'email' => (string) $n->ziel, 'versendet_am' => $this->versendetAm($nachrichtId),
            'unzustellbar' => DB::table('nachricht_zustellung')->where('nachricht_id', $nachrichtId)->where('ereignis', 'unzustellbar')->exists(),
            // Schon nachgesandte Briefe: kein Hindernis (ein Brief kann zurückkommen), aber ein Hinweis im Dialog
            'schon' => array_values(array_map(fn (mixed $am): string => Anzeige::datum((string) $am),
                DB::table('nachricht')->where('nachgesandt_von', $nachrichtId)->orderBy('id')->pluck('erzeugt_am')->all())),
        ];
        $hindernis = $this->hindernis($n);
        if ($hindernis === null) {
            $zweck = $this->briefzweck($n);
            $weg = $this->kanalwahl->fuerKanal((int) $n->partner_id, $zweck, $tag, 'brief');
            if ($weg->kanal !== 'brief') {
                $hindernis = 'Als Brief nicht möglich: '.($weg->ausgeschlossen ?? 'keine gültige Anschrift').'.';
            } elseif ($this->briefvorlage($n, $zweck) === null) {
                $hindernis = 'Es gibt keine Briefvorlage für „'.$this->zweckname($zweck).'“. Bitte unter Post & Dokumente › Texte übernehmen.';
            } else {
                $ergebnis['ziel'] = $weg->anschrift;
            }
        }
        $ergebnis['hindernis'] = $hindernis;

        return $ergebnis;
    }

    /**
     * Legt den Brief an und in den Ausgang.
     *
     * @param  bool  $hinweis  Hinweis auf die E-Mail über der Anrede
     * @return int die ID des Briefs
     */
    public function nachsenden(int $userId, int $nachrichtId, bool $hinweis, ?string $kommentar = null): int
    {
        if (! $this->darf($userId)) {
            throw new \DomainException('Dafür fehlt das Recht „Nachrichten an einzelne Personen schreiben“.');
        }
        $tag = now()->toDateString();
        $kommentar = $kommentar !== null && trim($kommentar) !== '' ? trim($kommentar) : null;

        return DB::transaction(function () use ($userId, $nachrichtId, $hinweis, $kommentar, $tag): int {
            $moeglich = $this->moeglich($nachrichtId, $tag);
            if ($moeglich['hindernis'] !== null) {
                throw new \DomainException($moeglich['hindernis']);
            }
            $n = $this->nachricht($nachrichtId);
            $partner = (int) $n->partner_id;
            $zweck = $this->briefzweck($n);
            $vorlage = (int) $this->briefvorlage($n, $zweck);
            $weg = $this->kanalwahl->fuerKanal($partner, $zweck, $tag, 'brief');

            /** @var array<string, string> $werte */
            $werte = array_map(strval(...), (array) json_decode((string) ($n->platzhalterwerte ?? '{}'), true, flags: JSON_THROW_ON_ERROR));
            $bearbeitet = (bool) $n->eigener_text || DB::table('nachricht_bearbeitung')->where('nachricht_id', $nachrichtId)->whereNull('kanal_vorher')->exists();
            $ausVorlage = ! $bearbeitet && $zweck === $n->zweck
                && array_diff(array_keys(Platzhalter::JE_ZWECK[$zweck] ?? []), array_keys($werte)) === [];
            if ($ausVorlage) {
                $fassung = $this->vorlagen->fassung($vorlage, $tag) ?? throw new \DomainException('Die Briefvorlage hat heute noch keine gültige Fassung.');
                $text = ['betreff' => (string) $fassung->betreff, 'text' => (string) $fassung->text];
            } else {
                // Der Text der Mail, so wie er hinausging (ohne Fußtext der Mail); ältere Nachrichten haben nur inhalt_text
                $text = ['betreff' => (string) $n->betreff, 'text' => trim((string) ($n->quelltext ?? $n->inhalt_text))];
                $werte = $zweck === PersoenlicheNachrichten::ZWECK ? ['betreff' => (string) $n->betreff, 'nachrichtentext' => ''] : $werte;
            }
            $hinweistext = $hinweis ? $this->hinweis($moeglich, $tag) : '';
            if ($hinweistext !== '') {
                $text['text'] = $hinweistext."\n\n".$text['text'];
            }

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'E-Mail als Brief nachsenden', 'nachricht:'.$nachrichtId, $kommentar);
            $id = $this->nachrichten->erzeugen($partner, $zweck, ['brief' => $vorlage], $tag, $werte, $weg,
                eigenerText: $ausVorlage && $hinweistext === '' ? null : $text,
                anhaenge: array_values(array_map(intval(...), DB::table('nachricht_anlage')->where('nachricht_id', $nachrichtId)->orderBy('reihenfolge')->pluck('dokument_version_id')->all())),
                nachgesandtVon: $nachrichtId)
                ?? throw new \DomainException('Der Brief ließ sich nicht erzeugen.');
            $this->ausgang->ablegen($id, $userId);

            return $id;
        });
    }

    /** Warum diese Nachricht grundsätzlich nicht nachgesandt werden kann; null, wenn sie es kann */
    private function hindernis(\stdClass $n): ?string
    {
        return match (true) {
            $n->kanal !== 'email' => 'Nur eine E-Mail lässt sich als Brief nachsenden.',
            $n->partner_id === null || in_array($n->zweck, Nachrichten::OHNE_VORLAGE, true) => 'Diese Nachricht ging an eine Adresse ohne Person; es gibt keine Anschrift.',
            $this->versendetAm((int) $n->id) === null => 'Die E-Mail ist noch nicht hinausgegangen. Im Ausgang lässt sich ihr Versandweg ändern.',
            DB::table('nachricht_anlage as a')->join('dokument_version as v', 'v.id', '=', 'a.dokument_version_id')
                ->where('a.nachricht_id', $n->id)->where('v.mime', '<>', Anhaenge::PDF)->exists() => 'Ein Brief kann nur PDF-Anhänge tragen. Bitte als persönlichen Brief neu schreiben.',
            default => null,
        };
    }

    /** Der Zweck des Briefs: der der Mail, wenn er Briefe zulässt; sonst „Persönliche Nachricht“ */
    private function briefzweck(\stdClass $n): string
    {
        $kanaele = (string) DB::table('kommunikationszweck')->where('schluessel', $n->zweck)->value('kanaele');

        return str_contains($kanaele, 'brief') ? (string) $n->zweck : PersoenlicheNachrichten::ZWECK;
    }

    /** Die Briefvorlage: die der Mail, wenn sie auch Briefe kann, sonst die heute wählbare des Zwecks */
    private function briefvorlage(\stdClass $n, string $zweck): ?int
    {
        if ($zweck === $n->zweck && $n->vorlage_fassung_id !== null) {
            $eigene = DB::table('vorlage_fassung as f')->join('vorlage as v', 'v.id', '=', 'f.vorlage_id')->where('f.id', $n->vorlage_fassung_id)->first(['v.id', 'v.kanal']);
            if ($eigene !== null && Vorlagen::passt((string) $eigene->kanal, 'brief')) {
                return (int) $eigene->id;
            }
        }

        return $this->vorlagen->jeKanal($zweck)['brief'] ?? null;
    }

    /**
     * Der Hinweis über der Anrede, kursiv
     *
     * @param  array{email: string, versendet_am: ?string}  $moeglich
     */
    private function hinweis(array $moeglich, string $tag): string
    {
        $satz = trim(strtr((string) $this->parameter->wert('kommunikation.nachsendung_hinweis', $tag), [
            '{datum}' => Anzeige::datum((string) $moeglich['versendet_am']),
            '{email}' => $moeglich['email'],
        ]));

        return $satz === '' ? '' : '*'.str_replace('*', '\*', $satz).'*';
    }

    /** Tag, an dem die Mail hinausging (erster Versand); null, wenn sie nie hinausging */
    private function versendetAm(int $nachrichtId): ?string
    {
        $am = DB::table('nachricht_zustellung')->where('nachricht_id', $nachrichtId)->whereIn('ereignis', ['versendet', 'unzustellbar'])->min('zeitpunkt');

        return $am === null ? null : date('Y-m-d', (int) strtotime((string) $am));
    }

    private function zweckname(string $zweck): string
    {
        return (string) (DB::table('kommunikationszweck')->where('schluessel', $zweck)->value('bezeichnung') ?? $zweck);
    }

    private function nachricht(int $id): \stdClass
    {
        return DB::table('nachricht')->where('id', $id)->first()
            ?? throw new \DomainException("Die Nachricht {$id} gibt es nicht.");
    }
}
