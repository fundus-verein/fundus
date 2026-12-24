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

/**
 * Satzung, Ordnungen und Richtlinien als Fassungen (Fachkonzept 12.5). Welche Fassung gilt, folgt aus „gilt ab“ und, bei der
 * Satzung, aus der Eintragung; gespeichert wird kein Stand. Vorgänge merkt sich die Datenbank selbst (vorgang_grundlage).
 */
final class Regelwerke
{
    /** @var array<string, string> */
    public const array ARTEN = [
        'satzung' => 'Satzung', 'beitragsordnung' => 'Beitragsordnung', 'foerderrichtlinie' => 'Förderrichtlinie', 'erstattungsordnung' => 'Erstattungsordnung',
        'datenschutzordnung' => 'Datenschutzordnung', 'geschaeftsordnung' => 'Geschäftsordnung', 'datenschutzhinweise' => 'Datenschutzhinweise', 'impressum' => 'Impressum', 'sonstige' => 'sonstige Ordnung',
    ];

    /**
     * Impressum und Datenschutzhinweise werden nur noch unter „Texte“ gepflegt (25.11.2026): Dort gelten sie ab Datum, und
     * dieser Wortlaut steht auf der Seite. Ältere Regelwerke dieser Arten bleiben erhalten, neue kommen nicht dazu.
     *
     * @var list<string>
     */
    public const array NUR_UNTER_TEXTE = ['datenschutzhinweise', 'impressum'];

    /** @return array<string, string> Arten, die man neu anlegen kann */
    public static function neueArten(): array
    {
        return array_diff_key(self::ARTEN, array_flip(self::NUR_UNTER_TEXTE));
    }

    /** @var array<string, string> */
    public const array ORGANE = ['mitgliederversammlung' => 'Mitgliederversammlung', 'vorstand' => 'Vorstand'];

    /** @var array<string, string> */
    public const array STAND = ['entwurf' => 'Entwurf', 'beschlossen' => 'beschlossen', 'in_kraft' => 'in Kraft', 'ausser_kraft' => 'außer Kraft'];

    public function anlegen(string $art, string $bezeichnung, string $organ, bool $oeffentlich): int
    {
        $this->darf();
        if (in_array($art, self::NUR_UNTER_TEXTE, true)) {
            throw new \DomainException(self::ARTEN[$art].' werden unter Post & Dokumente › Einstellungen › Texte gepflegt, nicht als Regelwerk.');
        }
        if (! in_array($art, ['geschaeftsordnung', 'sonstige'], true) && DB::table('regelwerk')->where('art', $art)->exists()) {
            throw new \DomainException('Dieses Regelwerk gibt es schon ('.self::ARTEN[$art].'). Bitte dort eine neue Fassung anlegen.');
        }

        return DB::transaction(function () use ($art, $bezeichnung, $organ, $oeffentlich): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Regelwerk anlegen');

            return (int) DB::table('regelwerk')->insertGetId(['art' => $art, 'bezeichnung' => trim($bezeichnung), 'organ' => $organ, 'oeffentlich' => $oeffentlich]);
        });
    }

    public function aendern(int $id, string $bezeichnung, string $organ, bool $oeffentlich): void
    {
        $this->darf();
        DB::transaction(function () use ($id, $bezeichnung, $organ, $oeffentlich): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Regelwerk ändern');
            DB::table('regelwerk')->where('id', $id)->update(['bezeichnung' => trim($bezeichnung), 'organ' => $organ, 'oeffentlich' => $oeffentlich]);
        });
    }

    /** Neue Fassung als Entwurf; der Wortlaut ist ein Dokument und danach unveränderlich */
    public function fassung(int $regelwerkId, int $dokumentId, ?string $aenderungen): int
    {
        $this->darf();

        return DB::transaction(function () use ($regelwerkId, $dokumentId, $aenderungen): int {
            DB::table('regelwerk')->where('id', $regelwerkId)->lockForUpdate()->first() ?? throw new \DomainException('Dieses Regelwerk gibt es nicht.');
            if (DB::table('dokument_version')->where('dokument_id', $dokumentId)->where('mime', 'application/pdf')->doesntExist()) {
                throw new \DomainException('Der Wortlaut muss ein PDF sein.');
            }
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Regelwerk: Fassung anlegen', bezug: 'regelwerk:'.$regelwerkId);

            return (int) DB::table('regelwerk_fassung')->insertGetId(['regelwerk_id' => $regelwerkId, 'nummer' => 1 + (int) DB::table('regelwerk_fassung')->where('regelwerk_id', $regelwerkId)->max('nummer'),
                'dokument_id' => $dokumentId, 'aenderungen' => blank($aenderungen) ? null : trim((string) $aenderungen), 'angelegt_von' => Auth::id()]);
        });
    }

    /** Fassung mit Beschluss in Kraft setzen (I58); die erste Fassung auch mit einem Hinweis auf einen Beschluss vor Fundus */
    public function beschliessen(int $fassungId, string $giltAb, ?int $beschlussId, ?string $hinweis, ?string $beschlossenAm): void
    {
        $this->darf();
        DB::transaction(function () use ($fassungId, $giltAb, $beschlussId, $hinweis, $beschlossenAm): void {
            $f = $this->sperren($fassungId);
            if ($f->gilt_ab !== null) {
                throw new \DomainException('Diese Fassung ist schon beschlossen. Änderungen ergeben eine neue Fassung.');
            }
            if ($beschlussId !== null) {
                $beschlossenAm = (string) (DB::table('beschluss')->where('id', $beschlussId)->value('gefasst_am') ?? throw new \DomainException('Diesen Beschluss gibt es nicht.'));
                $organ = (string) DB::table('regelwerk')->where('id', $f->regelwerk_id)->value('organ');
                $gremium = (string) DB::scalar('select g.art from beschluss b join gremium g on g.id = b.gremium_id where b.id = ?', [$beschlussId]);
                if ($organ !== $gremium) {
                    throw new \DomainException('Zuständig ist: '.self::ORGANE[$organ].'. Der gewählte Beschluss stammt von einem anderen Gremium.');
                }
            } elseif ((int) $f->nummer !== 1 || blank($hinweis) || $beschlossenAm === null) {
                throw new \DomainException('Bitte den Beschluss wählen. Nur bei der ersten Fassung genügt ein Hinweis auf einen Beschluss vor Fundus mit Datum.');
            }
            if ($giltAb < $beschlossenAm) {
                throw new \DomainException('Eine Fassung gilt frühestens ab dem Tag ihres Beschlusses ('.Anzeige::datum($beschlossenAm).').');
            }
            $vorher = DB::table('regelwerk_fassung')->where('regelwerk_id', $f->regelwerk_id)->where('nummer', '<', $f->nummer)->max('gilt_ab');
            if ($vorher !== null && $giltAb <= $vorher) {
                throw new \DomainException('Die vorige Fassung gilt seit '.Anzeige::datum((string) $vorher).'; die neue muss später beginnen.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Regelwerk: Fassung beschlossen', bezug: $beschlussId === null ? null : 'beschluss:'.$beschlussId);
            DB::table('regelwerk_fassung')->where('id', $fassungId)->update(['gilt_ab' => $giltAb, 'beschluss_id' => $beschlussId, 'beschluss_hinweis' => $beschlussId === null ? trim((string) $hinweis) : null, 'beschlossen_am' => $beschlossenAm]);
        });
    }

    /** Eintragung der Satzung ins Vereinsregister (§ 71 BGB, I56) */
    public function eintragen(int $fassungId, string $am): void
    {
        $this->darf();
        if ($am > now()->toDateString()) {
            throw new \DomainException('Die Eintragung kann nicht in der Zukunft liegen.');
        }
        DB::transaction(function () use ($fassungId, $am): void {
            $f = $this->sperren($fassungId);
            if ($f->gilt_ab === null || $f->eingetragen_am !== null) {
                throw new \DomainException('Eintragen lässt sich eine beschlossene Fassung, und nur einmal.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Satzung eingetragen', bezug: 'regelwerk_fassung:'.$fassungId);
            DB::table('regelwerk_fassung')->where('id', $fassungId)->update(['eingetragen_am' => $am, 'eingetragen_von' => Auth::id()]);
        });
    }

    /** Parameter beruht auf dieser Fassung (I31) */
    public function parameterPruefen(int $fassungId, string $schluessel, string $fundstelle): void
    {
        $this->darf();
        DB::transaction(function () use ($fassungId, $schluessel, $fundstelle): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Parameter gegen Regelwerk geprüft', bezug: 'regelwerk_fassung:'.$fassungId);
            DB::table('regelwerk_fassung_parameter')->insert(['regelwerk_fassung_id' => $fassungId, 'parameter_schluessel' => $schluessel, 'fundstelle' => trim($fundstelle), 'geprueft_von' => Auth::id()]);
        });
    }

    /** @return list<\stdClass> mit geltender Fassung */
    public function liste(string $stichtag): array
    {
        return array_values(DB::select('select r.*, f.id as fassung_id, f.nummer, regelwerk_fassung_wirksam(f)::text as gilt_seit, f.dokument_id, (select max(v.id) from dokument_version v where v.dokument_id = f.dokument_id) as version_id,
                (select min(regelwerk_fassung_wirksam(k))::text from regelwerk_fassung k where k.regelwerk_id = r.id and regelwerk_fassung_wirksam(k) > ?::date) as naechste_ab
           from regelwerk r left join regelwerk_fassung f on f.id = regelwerk_fassung_am(r.id, ?::date) order by r.bezeichnung', [$stichtag, $stichtag]));
    }

    /** @return list<\stdClass> Fassungen, neueste zuerst, mit stand, wirksam_ab, beschluss, vorige_id (für die Gegenüberstellung) */
    public function fassungen(int $regelwerkId, string $stichtag): array
    {
        return array_values(DB::select("select f.id, f.regelwerk_id, f.nummer, f.dokument_id, f.aenderungen, f.gilt_ab::text as gilt_ab, f.beschlossen_am::text as beschlossen_am, f.beschluss_hinweis, f.eingetragen_am::text as eingetragen_am, f.eingetragen_von, f.angelegt_am, f.angelegt_von, r.art,
                b.nummer as beschluss, regelwerk_fassung_wirksam(f)::text as wirksam_ab,
                (select v.id from regelwerk_fassung v where v.regelwerk_id = f.regelwerk_id and v.nummer < f.nummer order by v.nummer desc limit 1) as vorige_id, (select max(v.id) from dokument_version v where v.dokument_id = f.dokument_id) as version_id,
                case when f.gilt_ab is null then 'entwurf' when regelwerk_fassung_wirksam(f) is null or regelwerk_fassung_wirksam(f) > ?::date then 'beschlossen'
                     when f.id = regelwerk_fassung_am(f.regelwerk_id, ?::date) then 'in_kraft' else 'ausser_kraft' end as stand
           from regelwerk_fassung f join regelwerk r on r.id = f.regelwerk_id left join beschluss b on b.id = f.beschluss_id
          where f.regelwerk_id = ? order by f.nummer desc", [$stichtag, $stichtag, $regelwerkId]));
    }

    /**
     * Arbeitsliste „Parameter prüfen“: letzter Verweis zeigt auf eine Fassung, die nicht mehr gilt.
     *
     * @return list<\stdClass> parameter_schluessel, bezeichnung, fundstelle, regelwerk, alt, neu_id, neu
     */
    public function parameterZuPruefen(string $stichtag): array
    {
        return array_values(DB::select('select p.parameter_schluessel, d.bezeichnung, p.fundstelle, r.bezeichnung as regelwerk, f.nummer as alt, n.id as neu_id, n.nummer as neu
           from (select distinct on (parameter_schluessel, r.id) p.*, r.id as regelwerk_id from regelwerk_fassung_parameter p join regelwerk_fassung f on f.id = p.regelwerk_fassung_id join regelwerk r on r.id = f.regelwerk_id
                  order by parameter_schluessel, r.id, p.id desc) p
           join regelwerk_fassung f on f.id = p.regelwerk_fassung_id join regelwerk r on r.id = f.regelwerk_id join parameter_definition d on d.schluessel = p.parameter_schluessel
           join regelwerk_fassung n on n.id = regelwerk_fassung_am(r.id, ?::date)
          where n.id <> f.id and n.nummer > f.nummer order by r.bezeichnung, d.bezeichnung', [$stichtag]));
    }

    /** @return list<\stdClass> bezeichnung, nummer, version_id der Fassungen, die beim Vorgang galten */
    public function grundlagen(string $spalte, int $id): array
    {
        if (! in_array($spalte, ['mitgliedschaft_id', 'antrag_id', 'sepa_mandat_id', 'auslagenantrag_id', 'beitragslauf_id', 'abstimmung_id'], true)) {
            throw new \InvalidArgumentException($spalte);
        }

        return array_values(DB::table('vorgang_grundlage as g')->join('regelwerk_fassung as f', 'f.id', '=', 'g.regelwerk_fassung_id')->join('regelwerk as r', 'r.id', '=', 'f.regelwerk_id')
            ->where('g.'.$spalte, $id)->orderBy('r.bezeichnung')->get(['r.bezeichnung', 'f.nummer', 'f.id', 'r.oeffentlich', 'g.stichtag'])->all());
    }

    private function sperren(int $id): \stdClass
    {
        return DB::table('regelwerk_fassung')->where('id', $id)->lockForUpdate()->first() ?? throw new \DomainException('Diese Fassung gibt es nicht.');
    }

    private function darf(): void
    {
        if (! Gate::allows(Recht::GremienPflegen->value)) {
            throw new \DomainException('Dafür fehlt das Recht „Gremien und Ämter pflegen“.');
        }
    }
}
