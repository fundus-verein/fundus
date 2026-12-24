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

/** Anfragen nach Art. 15 bis 21 DSGVO als Vorgang mit Monatsfrist (Fachkonzept 17.3, I43). */
final class Betroffenenanfragen
{
    /** @var array<string, string> */
    public const array ARTEN = [
        'auskunft' => 'Auskunft (Art. 15)', 'berichtigung' => 'Berichtigung (Art. 16)', 'loeschung' => 'Löschung (Art. 17)',
        'einschraenkung' => 'Einschränkung (Art. 18)', 'uebertragbarkeit' => 'Datenübertragbarkeit (Art. 20)',
        'widerspruch' => 'Widerspruch (Art. 21)', 'widerruf' => 'Widerruf einer Einwilligung (Art. 7)',
    ];

    /** @var array<string, string> */
    public const array WEGE = ['portal' => 'Portal', 'email' => 'E-Mail', 'brief' => 'Brief', 'persoenlich' => 'persönlich'];

    public function __construct(private readonly Vereinsparameter $parameter) {}

    public function erfassen(?int $partnerId, string $person, string $art, string $eingangAm, string $weg): int
    {
        if ($eingangAm > now()->toDateString()) {
            throw new \DomainException('Der Eingang kann nicht in der Zukunft liegen.');
        }
        if (trim($person) === '') {
            throw new \DomainException('Bitte angeben, wer anfragt.');
        }

        return $this->vorgang(Aenderungsart::Ersterfassung, 'Betroffenenanfrage erfassen', fn (): int => (int) DB::table('betroffenenanfrage')->insertGetId([
            'partner_id' => $partnerId, 'person' => trim($person), 'art' => $art, 'eingang_am' => $eingangAm, 'eingangsweg' => $weg,
            // Art. 12 Abs. 3 DSGVO: ein Monat nach Eingang, gesetzlich, kein Vereinsparameter
            'frist_bis' => CarbonImmutable::parse($eingangAm)->addMonthNoOverflow()->toDateString(), 'angelegt_von' => Auth::id(),
        ]));
    }

    public function identitaetPruefen(int $id, string $am, string $wie): void
    {
        $this->aendern($this->offen($id), 'Identität geprüft', ['identitaet_am' => $am, 'identitaet_wie' => trim($wie), 'identitaet_von' => Auth::id()]);
    }

    public function verlaengern(int $id, string $bis, string $grund): void
    {
        $a = $this->offen($id);
        if (now()->toDateString() > (string) $a->frist_bis) {
            throw new \DomainException('Die Frist ist abgelaufen. Eine Verlängerung muss innerhalb des ersten Monats mitgeteilt werden (Art. 12 Abs. 3).');
        }
        if ($bis <= (string) $a->frist_bis || $bis > CarbonImmutable::parse((string) $a->frist_bis)->addMonthsNoOverflow(2)->toDateString()) {
            throw new \DomainException('Verlängern geht um höchstens zwei Monate (Art. 12 Abs. 3).');
        }
        $this->aendern($a, 'Frist verlängert', ['verlaengert_bis' => $bis, 'verlaengerungsgrund' => trim($grund)]);
    }

    public function massnahmen(int $id, string $massnahmen, ?string $empfaenger): void
    {
        $this->aendern($this->offen($id), 'Maßnahmen festgehalten', ['massnahmen' => trim($massnahmen), 'empfaenger_informiert' => blank($empfaenger) ? null : trim((string) $empfaenger)]);
    }

    public function abschliessen(int $id, string $am, string $ergebnis, ?int $nachrichtId = null): void
    {
        $a = $this->offen($id);
        if ($a->identitaet_am === null) {
            throw new \DomainException('Vor dem Abschluss muss die Identität geprüft sein.');
        }
        if ($nachrichtId !== null && ! array_key_exists($nachrichtId, $this->antworten($a))) {
            throw new \DomainException('Diese Nachricht ging nicht an die Person oder vor dem Eingang der Anfrage.');
        }
        $this->aendern($a, 'Betroffenenanfrage abgeschlossen', ['abgeschlossen_am' => $am, 'ergebnis' => trim($ergebnis), 'antwort_nachricht_id' => $nachrichtId]);
    }

    /**
     * Nachrichten an die Person seit dem Eingang, als Antwort zur Auswahl. Ob sie den Verein schon verlassen hat,
     * zeigt der Kommunikationsverlauf; freigegeben wird im Ausgang (11.3).
     *
     * @return array<int, string> nachricht_id => Beschreibung
     */
    public function antworten(\stdClass $anfrage): array
    {
        if ($anfrage->partner_id === null) {
            return [];
        }
        $liste = [];
        foreach (DB::select("select id, betreff, kanal, to_char(erzeugt_am, 'DD.MM.YYYY') as tag from nachricht
              where partner_id = ? and erzeugt_am >= ?::date order by id desc", [$anfrage->partner_id, $anfrage->eingang_am]) as $n) {
            $liste[(int) $n->id] = $n->tag.': '.($n->kanal === 'brief' ? 'Brief' : 'E-Mail').' „'.$n->betreff.'“';
        }

        return $liste;
    }

    /** @return list<\stdClass> mit name, frist (Verlängerung eingerechnet) und stand */
    public function register(string $heute): array
    {
        $warnung = (int) $this->parameter->wert('datenschutz.anfrage_warnung_tage', $heute);

        return array_values(DB::table('betroffenenanfrage')->orderByRaw('abgeschlossen_am is not null')->orderBy('frist_bis')->orderBy('id')->get()
            ->each(function (\stdClass $a) use ($heute, $warnung): void {
                $a->frist = (string) ($a->verlaengert_bis ?? $a->frist_bis);
                $a->stand = match (true) {
                    $a->abgeschlossen_am !== null => $a->abgeschlossen_am <= $a->frist ? 'abgeschlossen' : 'verspätet abgeschlossen',
                    $heute > $a->frist => 'überfällig',
                    $a->verlaengert_bis === null && $heute >= CarbonImmutable::parse((string) $a->eingang_am)->addDays($warnung)->toDateString() => 'Frist läuft ab',
                    default => 'offen',
                };
            })->all());
    }

    /** I43: zu warnende Anfragen */
    public function dringend(string $heute): int
    {
        return count(array_filter($this->register($heute), fn (\stdClass $a): bool => in_array($a->stand, ['überfällig', 'Frist läuft ab'], true)));
    }

    /**
     * Wer von diesen Personen hat eine laufende Anfrage?
     *
     * @param  list<int>  $partnerIds
     * @return list<int>
     */
    public function laufendeFuer(array $partnerIds): array
    {
        return array_values(DB::table('betroffenenanfrage')->whereIn('partner_id', $partnerIds)->whereNull('abgeschlossen_am')
            ->distinct()->pluck('partner_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    private function offen(int $id): \stdClass
    {
        $a = DB::table('betroffenenanfrage')->where('id', $id)->whereNull('abgeschlossen_am')->first();

        return $a ?? throw new \DomainException('Diese Anfrage ist schon abgeschlossen.');
    }

    /** @param  array<string, mixed>  $werte */
    private function aendern(\stdClass $anfrage, string $vorgang, array $werte): void
    {
        $this->vorgang(Aenderungsart::Fortschreibung, $vorgang, fn (): int => DB::table('betroffenenanfrage')->where('id', $anfrage->id)->update($werte));
    }

    private function vorgang(Aenderungsart $art, string $vorgang, \Closure $tun): int
    {
        return DB::transaction(function () use ($art, $vorgang, $tun): int {
            Kontext::vorgang($art, Quelle::Verwaltung, $vorgang);

            return $tun();
        });
    }
}
