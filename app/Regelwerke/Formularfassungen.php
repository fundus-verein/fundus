<?php

declare(strict_types=1);

namespace App\Regelwerke;

use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Fassungen der Formulartexte (Fachkonzept 12.5, I59, I61): Einleitung und eine Erklärung, die der Absender bestätigt. Felder
 * und Prüfregeln stehen im Programm und haben dort ihre eigene Nummer; ein Eingang merkt sich beide („1.3“ = Felder 1, Texte 3).
 * Nach der Freigabe ist eine Fassung fest. Formulare mit Bankdaten brauchen eine zweite Person aus Kasse oder Datenschutz.
 */
final class Formularfassungen
{
    /** @var array<string, string> */
    public const array ARTEN = ['mitgliedsantrag' => 'Mitgliedsantrag', 'foerderantrag' => 'Förderantrag', 'spende' => 'Spende', 'kontakt' => 'Kontakt', 'veranstaltung' => 'Anmeldung zur Veranstaltung'];

    public const array ZWEITE_PERSON = ['mitgliedsantrag', 'spende'];

    /** @param  list<int>  $grundlagen  Regelwerksfassungen */
    public function anlegen(string $art, ?string $einleitung, ?string $erklaerung, array $grundlagen): int
    {
        $this->darf(Recht::GremienPflegen);
        if (blank($einleitung) && blank($erklaerung)) {
            throw new \DomainException('Bitte eine Einleitung oder eine Erklärung angeben.');
        }

        return DB::transaction(function () use ($art, $einleitung, $erklaerung, $grundlagen): int {
            DB::select("select pg_advisory_xact_lock(hashtext('formular_fassung'))");
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Formularfassung anlegen');
            $id = (int) DB::table('formular_fassung')->insertGetId(['art' => $art, 'nummer' => 1 + (int) DB::table('formular_fassung')->where('art', $art)->max('nummer'),
                'einleitung' => blank($einleitung) ? null : trim((string) $einleitung), 'erklaerung' => blank($erklaerung) ? null : trim((string) $erklaerung), 'angelegt_von' => Auth::id()]);
            foreach (array_unique($grundlagen) as $g) {
                DB::table('formular_fassung_grundlage')->insert(['formular_fassung_id' => $id, 'regelwerk_fassung_id' => $g]);
            }

            return $id;
        });
    }

    public function freigeben(int $id, string $giltAb): void
    {
        $this->darf(Recht::GremienPflegen);
        if ($giltAb < now()->toDateString()) {
            throw new \DomainException('Eine Formularfassung gilt frühestens ab heute.');
        }
        $this->setzen($id, 'freigegeben_am', ['freigegeben_am' => now(), 'freigegeben_von' => Auth::id(), 'gilt_ab' => $giltAb], 'Formularfassung freigegeben');
    }

    /** Zweite Freigabe aus Kasse oder Datenschutz */
    public function zweiteFreigabe(int $id): void
    {
        if (! Gate::allows(Recht::KassenbuchBuchen->value) && ! Gate::allows(Recht::DatenschutzanfrageBearbeiten->value)) {
            throw new \DomainException('Die zweite Freigabe geben Kasse oder Datenschutz.');
        }
        $f = DB::table('formular_fassung')->where('id', $id)->first();
        if ($f?->freigegeben_am === null) {
            throw new \DomainException('Erst gibt der Vorstand die Fassung frei.');
        }
        if ((int) $f->freigegeben_von === (int) Auth::id()) {
            throw new \DomainException('Die zweite Freigabe gibt eine andere Person.');
        }
        $this->setzen($id, 'zweite_am', ['zweite_am' => now(), 'zweite_von' => Auth::id()], 'Formularfassung zweite Freigabe');
    }

    /** Geltende Fassung oder null (dann gilt der Text der Software) */
    public function am(string $art, string $stichtag): ?\stdClass
    {
        return DB::table('formular_fassung')->where('art', $art)->where('gilt_ab', '<=', $stichtag)
            ->when(in_array($art, self::ZWEITE_PERSON, true), fn ($q) => $q->whereNotNull('zweite_am'))->orderByDesc('nummer')->first();
    }

    /**
     * Die Erklärung muss bestätigt sein, wenn die geltende Fassung eine hat.
     *
     * @param  array<string, mixed>  $eingabe
     */
    public function erklaerungPruefen(string $art, array $eingabe): void
    {
        if ($this->am($art, now()->toDateString())?->erklaerung !== null && ! in_array($eingabe['erklaerung'] ?? null, ['1', 1, true], true)) {
            throw ValidationException::withMessages(['erklaerung' => 'Bitte bestätigen Sie die Erklärung.']);
        }
    }

    /** Kennung für den Eingang: Nummer der Felder, dazu die der Texte */
    public function kennung(string $art, string $felder, string $stichtag): string
    {
        $f = $this->am($art, $stichtag);

        return $f === null ? $felder : $felder.'.'.$f->nummer;
    }

    /** @return list<\stdClass> */
    public function liste(string $stichtag): array
    {
        return array_map(function (\stdClass $f) use ($stichtag): \stdClass {
            $zweite = in_array($f->art, self::ZWEITE_PERSON, true);
            $gilt = $this->am((string) $f->art, $stichtag);
            $f->stand = match (true) {
                $f->freigegeben_am === null => 'Entwurf',
                $zweite && $f->zweite_am === null => 'zweite Freigabe fehlt',
                $f->gilt_ab > $stichtag => 'gilt ab '.Anzeige::datum((string) $f->gilt_ab),
                $gilt !== null && (int) $gilt->id === (int) $f->id => 'gilt',
                default => 'ersetzt',
            };

            return $f;
        }, array_values(DB::select("select f.*, (select string_agg(r.bezeichnung || ' Fassung ' || x.nummer, ', ' order by r.bezeichnung) from formular_fassung_grundlage g join regelwerk_fassung x on x.id = g.regelwerk_fassung_id join regelwerk r on r.id = x.regelwerk_id
                where g.formular_fassung_id = f.id) as grundlagen from formular_fassung f order by f.art, f.nummer desc")));
    }

    /** I61: geltende Formulare, die auf einer abgelösten Regelwerksfassung beruhen */
    public function zuPruefen(string $stichtag): int
    {
        $anzahl = 0;
        foreach (array_keys(self::ARTEN) as $art) {
            $f = $this->am($art, $stichtag);
            if ($f !== null && DB::scalar('select exists (select 1 from formular_fassung_grundlage g join regelwerk_fassung x on x.id = g.regelwerk_fassung_id where g.formular_fassung_id = ? and regelwerk_fassung_am(x.regelwerk_id, ?::date) is distinct from x.id)', [$f->id, $stichtag])) {
                $anzahl++;
            }
        }

        return $anzahl;
    }

    /** @param  array<string, mixed>  $werte */
    private function setzen(int $id, string $kennspalte, array $werte, string $vorgang): void
    {
        DB::transaction(function () use ($id, $kennspalte, $werte, $vorgang): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $vorgang, bezug: 'formular_fassung:'.$id);
            if (DB::table('formular_fassung')->where('id', $id)->whereNull($kennspalte)->update($werte) === 0) {
                throw new \DomainException('Diese Fassung ist schon freigegeben.');
            }
        });
    }

    private function darf(Recht $recht): void
    {
        if (! Gate::allows($recht->value)) {
            throw new \DomainException('Dafür fehlt das Recht „Gremien und Ämter pflegen“.');
        }
    }
}
