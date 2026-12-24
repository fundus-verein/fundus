<?php

declare(strict_types=1);

namespace App\Filament\Ablauf;

use App\Filament\Seiten\BeitraegeUndLastschrift\Lastschriftseite;
use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Lastschrift\Lastschriftlaeufe;
use App\Lastschrift\Vorabankuendigungen;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Gate;

/**
 * Der Lastschriftlauf als Ablauf (Fachkonzept 8.3, Baukasten „Ablauf“): welche Schritte, wo der
 * Lauf steht, was als Nächstes zu tun ist und wer es tut. Daraus entstehen die Schrittleiste auf
 * der Seite Lastschrift und die Arbeitslisten der Startseite, damit kein Lauf unbemerkt liegen
 * bleibt (Backlog 24.11.2026).
 *
 * Status und Regeln kommen aus App\Lastschrift\Lastschriftlaeufe (Ereignisse, Trigger); hier wird
 * nichts entschieden.
 */
final class Lastschriftablauf
{
    public const array SCHRITTE = ['Erstellen', 'Freigeben', 'Vorab ankündigen', 'Datei erzeugen', 'Einreichen', 'Gutschrift zuordnen', 'Abschließen'];

    /** Status, mit denen ein Lauf noch Arbeit macht. Abgeschlossen und verworfen sind fertig. */
    public const array OFFEN = ['erstellt', 'freigegeben', 'datei_erzeugt', 'eingereicht', 'gutgeschrieben'];

    public function __construct(
        private readonly Lastschriftlaeufe $laeufe,
        private readonly Vorabankuendigungen $vorab,
        private readonly Freigaben $freigaben,
    ) {}

    /** Der jüngste Lauf, der noch Arbeit macht; die Seite öffnet ihn, wenn nichts gewählt ist. */
    public function offenerLauf(): ?int
    {
        foreach ($this->laeufe->laeufe() as $l) {
            if (in_array($l->status, self::OFFEN, true)) {
                return (int) $l->id;
            }
        }

        return null;
    }

    /** Muss eine zweite Person freigeben? Abhängig vom Einzugstermin (Vereinsparameter, 5.12) und der Betriebsphase. */
    public function zweitfreigabe(\stdClass $lauf): bool
    {
        return $this->freigaben->verlangt(Freigabeaktion::Lastschriftlauf, (string) $lauf->faelligkeit);
    }

    /** Darf diese Person den Lauf jetzt freigeben? Nein, wenn sie ihn erstellt hat und Vier Augen gelten (I8). */
    public function darfFreigeben(\stdClass $lauf, int $userId): bool
    {
        return ! $this->zweitfreigabe($lauf) || $this->freigaben->darfFreigeben((int) $lauf->erstellt_von, $userId);
    }

    /** Stand für einen neuen Lauf (Vorschau): nur der erste Schritt ist dran. */
    public function vorschau(): Ablaufstand
    {
        return Ablaufstand::linear(self::SCHRITTE, 0,
            naechster: 'Einzugstermin und „fällig bis“ wählen, die Vorschau prüfen und „Lauf erstellen“. Danach gibt eine zweite Person frei, sofern die Freigabe eingeschaltet ist.');
    }

    /** Stand eines gespeicherten Laufs, aus Sicht der angemeldeten Person. */
    public function stand(\stdClass $lauf, int $userId): Ablaufstand
    {
        $status = (string) $lauf->status;
        if ($status === 'verworfen') {
            return Ablaufstand::linear(self::SCHRITTE, 1, ende: 'Verworfen: „'.$lauf->verwerfungsgrund.'“. Die Forderungen sind wieder frei für einen neuen Lauf.');
        }

        // Auch nach dem Einreichen: Was noch im Ausgang liegt, hat der Zahler nicht bekommen (Audit 22.12.2026, N9)
        $vorab = in_array($status, ['freigegeben', 'datei_erzeugt', 'eingereicht', 'gutgeschrieben'], true) ? $this->vorab->stand((int) $lauf->id) : null;
        // Was noch im Ausgang wartet, ist nicht angekündigt (11.3)
        $vorabAusgang = $vorab['im_ausgang'] ?? 0;
        $vorabOffen = ($vorab['offen'] ?? 0) + $vorabAusgang;
        // Reihenfolge der Schritte; Vorab ankündigen und Datei erzeugen dürfen in beliebiger Reihenfolge geschehen
        $index = ['erstellt' => 1, 'freigegeben' => $vorabOffen > 0 ? 2 : 3, 'datei_erzeugt' => 4, 'eingereicht' => 5, 'gutgeschrieben' => 6, 'abgeschlossen' => 7][$status] ?? 0;

        $extras = [];
        if ($vorab !== null) {
            $extras[2] = $vorabOffen > 0 ? ['zusatz' => "({$vorabOffen} offen)", 'ton' => 'gefahr'] : ['zusatz' => '✓', 'ton' => 'erfolg'];
        }
        if ($status === 'gutgeschrieben') {
            $extras[6] = ['zusatz' => 'ab '.Anzeige::datum((string) $lauf->abschliessbar_ab)];
        }
        // Datei erzeugt oder eingereicht, aber Vorabankündigungen noch offen: der Schritt bleibt sichtbar offen statt erledigt
        $schritte = array_map(fn (Schritt $s): Schritt => in_array($status, ['datei_erzeugt', 'eingereicht', 'gutgeschrieben'], true) && $vorabOffen > 0 && $s->bezeichnung === self::SCHRITTE[2]
            ? new Schritt($s->bezeichnung, Schrittzustand::Offen, "({$vorabOffen} offen)", 'gefahr') : $s,
            Ablaufstand::linear(self::SCHRITTE, $index, extras: $extras)->schritte);

        $wartet = null;
        $naechster = match ($status) {
            'erstellt' => $this->zweitfreigabe($lauf)
                ? 'Eine zweite Person mit dem Recht „Lastschrift freigeben“ prüft Positionen und Summe und klickt „Freigeben“.'
                : 'Positionen und Summe prüfen und „Freigeben“. Die Zweitfreigabe ist abgeschaltet; die Freigabe wird zur Nachkontrolle vermerkt.',
            'freigegeben' => ($vorab !== null && $vorabOffen > 0 ? ($vorabOffen > $vorabAusgang ? '„Vorabankündigungen erzeugen“ für '.($vorabOffen - $vorabAusgang).' Zahler' : '')
                .($vorabAusgang > 0 ? ($vorabOffen > $vorabAusgang ? ' und ' : '')."{$vorabAusgang} Vorabankündigungen im Ausgang freigeben" : '').' (spätestens am '.Anzeige::datum($vorab['spaetestens']).' beim Zahler), dann ' : '')
                .'„Datei erzeugen“ und herunterladen.',
            'datei_erzeugt' => 'Die Datei bei der Bank einreichen und hier „Eingereicht“ bestätigen.'
                .($vorabOffen > 0 ? " Vorher noch {$vorabOffen} Zahler vorab ankündigen." : ''),
            'eingereicht' => ($vorabAusgang > 0 ? ($vorabAusgang === 1 ? 'Eine Vorabankündigung liegt' : "{$vorabAusgang} Vorabankündigungen liegen").' noch unversendet im Ausgang: dort freigeben. ' : '').'Sobald die Sammelgutschrift im Kassenbuch gebucht ist: „Sammelgutschrift zuordnen“.',
            'gutgeschrieben' => (string) $lauf->abschliessbar_ab <= now()->toDateString()
                ? 'Die Widerspruchsfrist ist vorbei: „Abschließen“.'
                : 'Bis zum Ende der Widerspruchsfrist am '.Anzeige::datum((string) $lauf->abschliessbar_ab).' Rücklastschriften erfassen, danach „Abschließen“.',
            default => null,
        };
        if ($status === 'erstellt' && $this->zweitfreigabe($lauf)) {
            $wartet = Ablaufstand::wartetAufZweitePerson((string) $lauf->ersteller, (int) $lauf->erstellt_von === $userId);
        }

        return new Ablaufstand($schritte, $naechster, $wartet);
    }

    /**
     * Arbeitslisten der Startseite: je Schritt, an dem Läufe warten, eine Zeile. Freigeben zählt die
     * eigenen Läufe nicht mit, solange Vier Augen gelten; ohne Zweitfreigabe gibt der Ersteller selbst frei.
     *
     * @return list<array{titel: string, anzahl: int, url: string}>
     */
    public function arbeitslisten(int $userId): array
    {
        if (! Lastschriftseite::canAccess()) {
            return [];
        }
        // Älteste zuerst: der Link öffnet den Lauf, der am längsten wartet
        $nach = ['freigeben' => [], 'datei' => [], 'einreichen' => [], 'gutschrift' => []];
        $schritt = ['erstellt' => 'freigeben', 'freigegeben' => 'datei', 'datei_erzeugt' => 'einreichen', 'eingereicht' => 'gutschrift'];
        foreach (array_reverse($this->laeufe->laeufe()) as $l) {
            $s = $schritt[$l->status] ?? null;
            if ($s !== null && ($s !== 'freigeben' || $this->darfFreigeben($l, $userId))) {
                $nach[$s][] = (int) $l->id;
            }
        }
        $url = fn (array $ids): string => Lastschriftseite::getUrl($ids === [] ? [] : ['lauf' => $ids[0]]);

        $listen = [];
        if (Gate::allows(Recht::LastschriftFreigeben->value)) {
            $listen[] = ['titel' => 'Lastschriftläufe freigeben', 'anzahl' => count($nach['freigeben']), 'url' => $url($nach['freigeben'])];
        }
        // Die übrigen Schritte erledigt die Kasse (Recht „Lastschrift erstellen“); wer nicht handeln kann, sieht sie nicht
        if (! Gate::allows(Recht::LastschriftErstellen->value)) {
            return $listen;
        }
        $vorab = $this->vorab->offeneLaeufe();
        $listen[] = ['titel' => 'Vorabankündigungen offen', 'anzahl' => array_sum($vorab), 'url' => $url(array_keys($vorab))];
        $listen[] = ['titel' => 'Lastschriftdatei erzeugen', 'anzahl' => count($nach['datei']), 'url' => $url($nach['datei'])];
        $listen[] = ['titel' => 'Einreichung bestätigen', 'anzahl' => count($nach['einreichen']), 'url' => $url($nach['einreichen'])];
        $listen[] = ['titel' => 'Sammelgutschrift zuordnen', 'anzahl' => count($nach['gutschrift']), 'url' => $url($nach['gutschrift'])];
        $faellig = array_map(fn (\stdClass $l): int => (int) $l->id, $this->laeufe->abzuschliessen());
        $listen[] = ['titel' => 'Lastschriftläufe abschließen', 'anzahl' => count($faellig), 'url' => $url($faellig)];

        return $listen;
    }
}
