<?php

declare(strict_types=1);

namespace App\Vorstand;

use App\Filament\Seiten\Vorstand\Themenakte;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Themen und Beiträge des Vorstands (Fachkonzept 12.2). Beiträge sind unveränderlich. */
final class Themen
{
    public function __construct(private readonly Vorstandsmail $mail) {}

    /** @param  list<int>  $benachrichtigen  Konten */
    public function anlegen(string $titel, ?string $beschreibung, ?int $antragId, array $benachrichtigen = []): int
    {
        Vorstandsmail::pruefen();
        $id = DB::transaction(function () use ($titel, $beschreibung, $antragId): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Thema anlegen');

            return (int) DB::table('thema')->insertGetId(['titel' => trim($titel), 'beschreibung' => blank($beschreibung) ? null : trim((string) $beschreibung), 'antrag_id' => $antragId, 'angelegt_von' => Auth::id()]);
        });
        $this->melden($id, $benachrichtigen, 'Im Vorstand gibt es ein neues Thema für dich.');

        return $id;
    }

    /** @param  list<int>  $benachrichtigen */
    public function beitrag(int $themaId, string $text, ?int $dokumentId = null, array $benachrichtigen = []): void
    {
        Vorstandsmail::pruefen();
        DB::transaction(function () use ($themaId, $text, $dokumentId): void {
            $thema = $this->offen($themaId);
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Beitrag zum Thema', bezug: 'thema:'.$thema->id);
            DB::table('thema_beitrag')->insert(['thema_id' => $themaId, 'text' => trim($text), 'dokument_id' => $dokumentId, 'verfasst_von' => Auth::id()]);
        });
        $this->melden($themaId, $benachrichtigen, 'Zu einem Thema im Vorstand gibt es einen neuen Beitrag für dich.');
    }

    public function schliessen(int $themaId, ?string $ergebnis): void
    {
        Vorstandsmail::pruefen();
        DB::transaction(function () use ($themaId, $ergebnis): void {
            $this->offen($themaId);
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Thema schließen', kommentar: $ergebnis, bezug: 'thema:'.$themaId);
            DB::table('thema')->where('id', $themaId)->update(['geschlossen_am' => now(), 'geschlossen_von' => Auth::id(), 'ergebnis' => blank($ergebnis) ? null : trim((string) $ergebnis)]);
        });
    }

    /** @return list<\stdClass> */
    public function liste(bool $geschlossen): array
    {
        return array_values(DB::select('select t.*, u.name as von, (select count(*) from thema_beitrag b where b.thema_id = t.id) as beitraege,
                coalesce((select max(b.verfasst_am) from thema_beitrag b where b.thema_id = t.id), t.angelegt_am)::text as zuletzt
           from thema t join users u on u.id = t.angelegt_von where (t.geschlossen_am is not null) = ?::boolean order by zuletzt desc', [$geschlossen ? 'true' : 'false']));
    }

    public function lesen(int $id): ?\stdClass
    {
        return DB::selectOne('select t.*, u.name as von, a.nummer as antrag from thema t join users u on u.id = t.angelegt_von left join antrag a on a.id = t.antrag_id where t.id = ?', [$id]);
    }

    /** @return list<\stdClass> */
    public function beitraege(int $id): array
    {
        return array_values(DB::select('select b.*, u.name as von, d.titel as dokument, (select max(v.id) from dokument_version v where v.dokument_id = b.dokument_id) as version_id
           from thema_beitrag b join users u on u.id = b.verfasst_von left join dokument d on d.id = b.dokument_id where b.thema_id = ? order by b.id', [$id]));
    }

    /** @return array<int, string> offene Themen */
    public function auswahl(): array
    {
        return DB::table('thema')->whereNull('geschlossen_am')->orderByDesc('id')->pluck('titel', 'id')->all();
    }

    private function offen(int $id): \stdClass
    {
        return DB::table('thema')->where('id', $id)->whereNull('geschlossen_am')->first() ?? throw new \DomainException('Dieses Thema ist geschlossen.');
    }

    /** @param  list<int>  $konten */
    private function melden(int $themaId, array $konten, string $satz): void
    {
        $erlaubt = array_values(array_intersect($konten, array_keys(Vorstandsmail::konten())));
        $this->mail->hinweis($erlaubt, 'Vorstand: Hinweis auf ein Thema', $satz, Themenakte::getUrl(['thema' => $themaId], panel: 'verwaltung'));
    }
}
