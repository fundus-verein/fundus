<?php

declare(strict_types=1);

namespace App\Datenschutz;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Datenschutzvorfälle mit 72-Stunden-Frist (Art. 33, 34 DSGVO; Fachkonzept 17.8, I38). */
final class Datenschutzvorfaelle
{
    /** Art. 33 Abs. 1 DSGVO, gesetzlich und deshalb kein Vereinsparameter */
    public const int FRIST_STUNDEN = 72;

    /** @var array<string, string> */
    public const array RISIKO = ['kein' => 'kein Risiko', 'risiko' => 'Risiko', 'hoch' => 'hohes Risiko'];

    public function __construct(private readonly Vereinsparameter $parameter) {}

    public function melden(string $kenntnisSeit, string $beschreibung, ?string $sofortmassnahmen): int
    {
        if (CarbonImmutable::parse($kenntnisSeit)->isFuture()) {
            throw new \DomainException('Die Kenntnis kann nicht in der Zukunft liegen.');
        }

        return $this->vorgang(Aenderungsart::Ersterfassung, 'Datenschutzvorfall melden', fn (): int => (int) DB::table('datenschutzvorfall')->insertGetId([
            'gemeldet_am' => now(), 'gemeldet_von' => Auth::id(), 'kenntnis_seit' => CarbonImmutable::parse($kenntnisSeit),
            'beschreibung' => trim($beschreibung), 'sofortmassnahmen' => self::leer($sofortmassnahmen),
        ]));
    }

    public function bewerten(int $id, string $risiko, string $begruendung, string $datenarten, ?int $anzahlPersonen, ?string $sofortmassnahmen): void
    {
        if (! array_key_exists($risiko, self::RISIKO)) {
            throw new \DomainException('Bitte das Risiko wählen.');
        }
        $this->aendern($id, 'Datenschutzvorfall bewerten', [
            'risiko' => $risiko, 'risiko_begruendung' => trim($begruendung), 'datenarten' => trim($datenarten), 'anzahl_personen' => $anzahlPersonen,
            'sofortmassnahmen' => self::leer($sofortmassnahmen), 'bewertet_am' => now(), 'bewertet_von' => Auth::id(),
        ]);
    }

    public function behoerdeGemeldet(int $id, string $am, ?string $aktenzeichen): void
    {
        if ($this->offen($id)->risiko === null) {
            throw new \DomainException('Erst das Risiko bewerten.');
        }
        $this->aendern($id, 'Meldung an die Aufsichtsbehörde', ['behoerde_am' => CarbonImmutable::parse($am), 'behoerde_aktenzeichen' => self::leer($aktenzeichen)]);
    }

    public function betroffeneInformiert(int $id, string $am): void
    {
        $this->aendern($id, 'Betroffene benachrichtigt', ['betroffene_am' => $am]);
    }

    public function abschliessen(int $id, string $am, string $ursache, string $massnahmen): void
    {
        $v = $this->offen($id);
        $fehlt = match (true) {
            $v->risiko === null => 'Erst das Risiko bewerten.',
            $v->risiko !== 'kein' && $v->behoerde_am === null => 'Bei einem Risiko fehlt noch die Meldung an die Aufsichtsbehörde.',
            $v->risiko === 'hoch' && $v->betroffene_am === null => 'Bei hohem Risiko fehlt noch die Benachrichtigung der Betroffenen.',
            default => null,
        };
        if ($fehlt !== null) {
            throw new \DomainException($fehlt);
        }
        $this->aendern($id, 'Datenschutzvorfall abschließen', ['abgeschlossen_am' => $am, 'ursache' => trim($ursache), 'massnahmen' => trim($massnahmen)]);
    }

    /** Entwurf der Meldung mit den Pflichtangaben nach Art. 33 Abs. 3 DSGVO */
    public function entwurf(\stdClass $v): string
    {
        $heute = now()->toDateString();

        return implode("\n", [
            'Meldung einer Verletzung des Schutzes personenbezogener Daten (Art. 33 DSGVO)',
            'Verantwortlicher: '.$this->parameter->wert('verein.name', $heute),
            'Aufsichtsbehörde: '.($this->parameter->wert('datenschutz.aufsichtsbehoerde', $heute) ?: '(Vereinsparameter fehlt)'),
            'Bekannt seit: '.CarbonImmutable::parse((string) $v->kenntnis_seit)->setTimezone((string) config('app.timezone'))->format('d.m.Y H:i'),
            'Art der Verletzung: '.$v->beschreibung,
            'Betroffene Datenarten: '.($v->datenarten ?? '(noch offen)'),
            'Ungefähre Zahl der Betroffenen: '.($v->anzahl_personen ?? '(unbekannt)'),
            'Wahrscheinliche Folgen: '.($v->risiko_begruendung ?? '(noch offen)'),
            'Ergriffene Maßnahmen: '.($v->sofortmassnahmen ?? '(noch offen)'),
            'Anlaufstelle für Rückfragen: (bitte ergänzen)',
        ]);
    }

    /** @return list<\stdClass> mit frist (72 Stunden nach Kenntnis) und stand */
    public function register(): array
    {
        $stunden = (int) $this->parameter->wert('datenschutz.vorfall_erinnerung_stunden', now()->toDateString());

        return array_values(DB::table('datenschutzvorfall')->orderByRaw('abgeschlossen_am is not null')->orderByDesc('kenntnis_seit')->get()
            ->each(function (\stdClass $v) use ($stunden): void {
                $kenntnis = CarbonImmutable::parse((string) $v->kenntnis_seit);
                $v->frist = $kenntnis->addHours(self::FRIST_STUNDEN)->toIso8601String();
                $meldenOffen = $v->risiko !== 'kein' && $v->behoerde_am === null;
                $v->stand = match (true) {
                    $v->abgeschlossen_am !== null => 'abgeschlossen',
                    $meldenOffen && $kenntnis->addHours(self::FRIST_STUNDEN)->isPast() => '72 Stunden überschritten',
                    $v->risiko === null && $kenntnis->addHours($stunden)->isPast() => 'Bewertung überfällig',
                    $v->risiko === null => 'zu bewerten',
                    $meldenOffen => 'zu melden',
                    default => 'in Arbeit',
                };
            })->all());
    }

    /** I38: alles, was noch eine Bewertung oder Meldung braucht */
    public function dringend(): int
    {
        return count(array_filter($this->register(), fn (\stdClass $v): bool => ! in_array($v->stand, ['abgeschlossen', 'in Arbeit'], true)));
    }

    private function offen(int $id): \stdClass
    {
        return DB::table('datenschutzvorfall')->where('id', $id)->whereNull('abgeschlossen_am')->first()
            ?? throw new \DomainException('Dieser Vorfall ist schon abgeschlossen.');
    }

    /** @param  array<string, mixed>  $werte */
    private function aendern(int $id, string $vorgang, array $werte): void
    {
        $this->offen($id);
        $this->vorgang(Aenderungsart::Fortschreibung, $vorgang, fn (): int => DB::table('datenschutzvorfall')->where('id', $id)->update($werte));
    }

    private static function leer(?string $text): ?string
    {
        return blank($text) ? null : trim((string) $text);
    }

    private function vorgang(Aenderungsart $art, string $vorgang, \Closure $tun): int
    {
        return DB::transaction(function () use ($art, $vorgang, $tun): int {
            Kontext::vorgang($art, Quelle::Verwaltung, $vorgang);

            return $tun();
        });
    }
}
