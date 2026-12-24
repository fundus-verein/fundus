<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Ein fertiges Dokument (Zuwendungsbestätigung, Rechnung) mit dem Begleittext seines Zwecks in den Ausgang legen
 * (Fachkonzept 9.2, 7.9, 11.3). Den Kanal wählt die Kanalwahl; was im Original hinausmuss, geht nur als Brief.
 */
final class Dokumentversand
{
    public function __construct(private readonly Kanalwahl $kanalwahl, private readonly Nachrichten $nachrichten, private readonly Anlassnachrichten $anlass, private readonly Ausgang $ausgang) {}

    /** @param  list<int>  $dokumentIds */
    public function inAusgang(int $partnerId, string $zweck, array $dokumentIds, bool $nurBrief = false): int
    {
        $heute = now()->toDateString();
        $vorlagen = $this->anlass->vorlagen($zweck);
        $weg = $nurBrief ? $this->kanalwahl->fuerKanal($partnerId, $zweck, $heute, 'brief') : $this->kanalwahl->fuer($partnerId, $zweck, $heute);
        if (! $weg->wirdVersendet()) {
            throw new \DomainException('Kein Versand möglich: '.$weg->ausgeschlossen.'.');
        }
        if (($vorlagen[(string) $weg->kanal] ?? null) === null) {
            throw new \DomainException('Für diesen Zweck gibt es keine '.($weg->kanal === 'email' ? 'E-Mail' : 'Brief').'-Vorlage. Unter Post & Dokumente › Texte „Mustertexte übernehmen“.');
        }
        $versionen = array_map(fn (int $id): int => (int) DB::table('dokument_version')->where('dokument_id', $id)->max('id'), $dokumentIds);

        return DB::transaction(function () use ($partnerId, $zweck, $vorlagen, $heute, $weg, $versionen): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Dokument versenden', bezug: 'partner:'.$partnerId);
            $id = $this->nachrichten->erzeugen($partnerId, $zweck, $vorlagen, $heute, [], $weg, anhaenge: $versionen) ?? throw new \DomainException('Die Nachricht ließ sich nicht erzeugen.');
            $this->ausgang->ablegen($id, (int) Auth::id());

            return $id;
        });
    }

    /** Ist das Dokument schon einmal (nicht verworfen) an die Person gegangen oder liegt im Ausgang? */
    public static function versendet(int $dokumentId): bool
    {
        return DB::selectOne("select exists (select 1 from nachricht_anlage x join dokument_version v on v.id = x.dokument_version_id left join nachricht_ausgang a on a.nachricht_id = x.nachricht_id
             where v.dokument_id = ? and a.entscheidung is distinct from 'verworfen') as ja", [$dokumentId])->ja === true;
    }
}
