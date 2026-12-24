<?php

declare(strict_types=1);

namespace App\Vorstand;

use App\Filament\Seiten\Vorstand\Sitzungsakte;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Sitzungen des Vorstands: Termin, Tagesordnung, Anwesenheit, Protokoll, Beschlüsse aus TOPs (Fachkonzept 12.2). */
final class Sitzungen
{
    /** @var array<string, string> */
    public const array ANWESENHEIT = ['anwesend' => 'anwesend', 'entschuldigt' => 'entschuldigt', 'fehlt' => 'fehlt', 'gast' => 'Gast'];

    public function __construct(private readonly Vorstandsmail $mail, private readonly Besetzungen $besetzungen, private readonly Beschluesse $beschluesse) {}

    public function anlegen(int $gremiumId, string $beginn, string $ort, bool $benachrichtigen = true): int
    {
        $this->leiten();
        $id = DB::transaction(function () use ($gremiumId, $beginn, $ort): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Sitzung anlegen');

            return (int) DB::table('sitzung')->insertGetId(['gremium_id' => $gremiumId, 'beginn' => $beginn, 'ort' => trim($ort), 'angelegt_von' => Auth::id()]);
        });
        if ($benachrichtigen) {
            $this->mail->hinweis(array_keys(Vorstandsmail::konten()), 'Vorstand: Neue Sitzung', 'Für den '.date('d.m.Y, H:i', (int) strtotime($beginn)).' Uhr ist eine Sitzung angesetzt.', Sitzungsakte::getUrl(['sitzung' => $id], panel: 'verwaltung'));
        }

        return $id;
    }

    public function aendern(int $id, string $beginn, string $ort): void
    {
        $this->schreiben($id, 'Sitzung ändern', fn () => DB::table('sitzung')->where('id', $id)->update(['beginn' => $beginn, 'ort' => trim($ort)]));
    }

    public function absagen(int $id, string $grund): void
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        $this->schreiben($id, 'Sitzung absagen', fn () => DB::table('sitzung')->where('id', $id)->update(['abgesagt_grund' => trim($grund)]));
    }

    public function punkt(int $id, string $titel, ?int $themaId = null, ?int $antragId = null): void
    {
        Vorstandsmail::pruefen();
        $this->schreiben($id, 'Sitzung: Tagesordnung', fn () => DB::table('sitzung_punkt')->insert(['sitzung_id' => $id, 'titel' => trim($titel), 'thema_id' => $themaId, 'antrag_id' => $antragId,
            'nummer' => 1 + (int) DB::table('sitzung_punkt')->where('sitzung_id', $id)->max('nummer')]), leiten: false);
    }

    public function punktEntfernen(int $punktId): void
    {
        $p = $this->punktLesen($punktId);
        if ($p->beschluss_id !== null || $p->niederschrift !== null) {
            throw new \DomainException('Zu diesem Punkt steht schon etwas im Protokoll.');
        }
        $this->schreiben((int) $p->sitzung_id, 'Sitzung: Punkt entfernen', function () use ($p): void {
            DB::table('sitzung_punkt')->where('id', $p->id)->delete();
            DB::update('update sitzung_punkt set nummer = nummer - 1 where sitzung_id = ? and nummer > ?', [$p->sitzung_id, $p->nummer]);
        });
    }

    public function niederschrift(int $punktId, string $text): void
    {
        $p = $this->punktLesen($punktId);
        $this->schreiben((int) $p->sitzung_id, 'Sitzung: Niederschrift', fn () => DB::table('sitzung_punkt')->where('id', $punktId)->update(['niederschrift' => blank($text) ? null : trim($text)]));
    }

    /** Beschluss direkt aus dem Punkt, für die Entscheidungsdatenbank (12.4) */
    public function beschluss(int $punktId, string $wortlaut, string $ergebnis): void
    {
        $p = $this->punktLesen($punktId);
        if ($p->beschluss_id !== null) {
            throw new \DomainException('Zu diesem Punkt gibt es schon einen Beschluss.');
        }
        $s = $this->lesen((int) $p->sitzung_id) ?? throw new \DomainException('Diese Sitzung gibt es nicht.');
        $this->schreiben((int) $p->sitzung_id, 'Sitzung: Beschluss', function () use ($p, $s, $wortlaut, $ergebnis, $punktId): void {
            $id = $this->beschluesse->erfassen((int) $s->gremium_id, substr((string) $s->beginn, 0, 10), 'sitzung', (string) $p->titel, $wortlaut, $ergebnis);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Sitzung: Beschluss', bezug: 'beschluss:'.$id);
            DB::table('sitzung_punkt')->where('id', $punktId)->update(['beschluss_id' => $id]);
        });
    }

    /** @param  array<int, string>  $status  Partner-ID => Status */
    public function anwesenheit(int $id, array $status): void
    {
        $this->schreiben($id, 'Sitzung: Anwesenheit', function () use ($id, $status): void {
            foreach ($status as $partner => $wert) {
                if (! isset(self::ANWESENHEIT[$wert])) {
                    throw new \InvalidArgumentException($wert);
                }
                DB::table('sitzung_teilnahme')->upsert([['sitzung_id' => $id, 'partner_id' => $partner, 'status' => $wert]], ['sitzung_id', 'partner_id'], ['status']);
            }
        });
    }

    /** Protokoll abschließen; danach ist die Sitzung mit allem fest */
    public function abschliessen(int $id, string $protokoll): void
    {
        $s = $this->lesen($id);
        if ($s === null || $s->beginn > now()->toDateTimeString()) {
            throw new \DomainException('Abschließen geht erst nach der Sitzung.');
        }
        if (trim($protokoll) === '') {
            throw new \DomainException('Bitte das Protokoll ergänzen, mindestens Leitung, Ende und Protokollführung.');
        }
        if (DB::table('sitzung_teilnahme')->where('sitzung_id', $id)->doesntExist()) {
            throw new \DomainException('Bitte zuerst die Anwesenheit erfassen.');
        }
        $this->schreiben($id, 'Sitzungsprotokoll abschließen', fn () => DB::table('sitzung')->where('id', $id)->update(['protokoll' => trim($protokoll), 'abgeschlossen_am' => now(), 'abgeschlossen_von' => Auth::id()]));
    }

    public function lesen(int $id): ?\stdClass
    {
        return DB::selectOne('select s.*, (select z.bezeichnung from gremium_zustand z where z.gremium_id = s.gremium_id order by (z.gueltig @> s.beginn::date) desc, lower(z.gueltig) desc limit 1) as gremium from sitzung s where s.id = ?', [$id]);
    }

    /** @return list<\stdClass> */
    public function liste(): array
    {
        return array_values(DB::select('select s.*, (select z.bezeichnung from gremium_zustand z where z.gremium_id = s.gremium_id order by (z.gueltig @> s.beginn::date) desc, lower(z.gueltig) desc limit 1) as gremium,
                (select count(*) from sitzung_punkt p where p.sitzung_id = s.id) as punkte, (select count(*) from sitzung_punkt p where p.sitzung_id = s.id and p.beschluss_id is not null) as beschluesse
           from sitzung s order by s.beginn desc'));
    }

    /** @return list<\stdClass> */
    public function punkte(int $id): array
    {
        return array_values(DB::select('select p.*, t.titel as thema, a.nummer as antrag, b.nummer as beschluss, b.wortlaut, b.ergebnis from sitzung_punkt p left join thema t on t.id = p.thema_id left join antrag a on a.id = p.antrag_id
              left join beschluss b on b.id = p.beschluss_id where p.sitzung_id = ? order by p.nummer', [$id]));
    }

    /** @return list<array{partner_id: int, name: string, status: ?string}> Besetzung am Tag und wer sonst erfasst ist */
    public function teilnehmer(int $id): array
    {
        $s = $this->lesen($id) ?? throw new \DomainException('Diese Sitzung gibt es nicht.');
        $status = DB::table('sitzung_teilnahme')->where('sitzung_id', $id)->pluck('status', 'partner_id')->all();
        $liste = [];
        foreach ($this->besetzungen->am(substr((string) $s->beginn, 0, 10), gremiumId: (int) $s->gremium_id) as $b) {
            $liste[(int) $b->partner_id] = ['partner_id' => (int) $b->partner_id, 'name' => (string) $b->name, 'status' => $status[(int) $b->partner_id] ?? null];
        }
        foreach (array_diff_key($status, $liste) as $partner => $wert) {
            $name = DB::scalar('select anzeigename from partner_name_am(?, current_date)', [$partner]);
            $liste[(int) $partner] = ['partner_id' => (int) $partner, 'name' => (string) $name, 'status' => (string) $wert];
        }

        return array_values($liste);
    }

    private function punktLesen(int $id): \stdClass
    {
        return DB::table('sitzung_punkt')->where('id', $id)->first() ?? throw new \DomainException('Diesen Punkt gibt es nicht.');
    }

    private function schreiben(int $id, string $vorgang, callable $schritt, bool $leiten = true): void
    {
        if ($leiten) {
            $this->leiten();
        }
        DB::transaction(function () use ($id, $vorgang, $schritt): void {
            $s = DB::table('sitzung')->where('id', $id)->lockForUpdate()->first() ?? throw new \DomainException('Diese Sitzung gibt es nicht.');
            if ($s->abgeschlossen_am !== null) {
                throw new \DomainException('Das Protokoll dieser Sitzung ist abgeschlossen.');
            }
            if ($s->abgesagt_grund !== null) {
                throw new \DomainException('Diese Sitzung ist abgesagt.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $vorgang, bezug: 'sitzung:'.$id);
            $schritt();
        });
    }

    private function leiten(): void
    {
        if (! Gate::allows(Recht::GremienPflegen->value)) {
            throw new \DomainException('Sitzungen planen und protokollieren darf, wer „Gremien und Ämter pflegen“ hat.');
        }
    }
}
