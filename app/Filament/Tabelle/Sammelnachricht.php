<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

use App\Filament\Dialogbreite;
use App\Filament\Markdownfeld;
use App\Filament\Seiten\PostUndDokumente\Ausgangliste;
use App\Filament\TestmailKnopf;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Kommunikation\Testmail;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * „Nachricht an Markierte …“ für jede Liste mit Personen (8.12.2026: Mehrfachauswahl, wiederverwendbar). Ein
 * Betreff und ein Text, ausgehend von einer Vorlage; je Person entscheidet die Kanalwahl (5.6), ob eine Mail oder ein
 * Brief entsteht. Jede Nachricht ist eine persönliche Nachricht wie aus der Partneransicht
 * (PersoenlicheNachrichten::senden) und wartet im Ausgang auf die Freigabe. Wer nicht erreichbar ist, wird mit Grund
 * übersprungen. Für einen festen Anlass mit eigenen Platzhaltern (Mahnung, Mandat erbitten) gibt es eigene Dienste.
 *
 * Für viele Empfänger nach einer gespeicherten Auswahl bleibt die Aussendung der Weg (11.4); das hier ist für eine
 * Handvoll markierter Personen, z. B. „die zwölf Klassenvertreter“.
 */
final class Sammelnachricht
{
    /**
     * @param  \Closure(Collection<array-key, mixed>): array<int, string>  $empfaenger  Partner-ID => Name aus den markierten Zeilen
     */
    public static function aktion(\Closure $empfaenger, string $name = 'nachrichtAnMarkierte', string $label = 'Nachricht schreiben …'): BulkAction
    {
        $dienst = app(PersoenlicheNachrichten::class);
        $vorlage = fn (array $data): ?int => filled($data['vorlage'] ?? null) ? (int) $data['vorlage'] : null;

        return Sammelaktion::fuerAlle($name, $label, function (Collection $zeilen, array $data) use ($empfaenger, $dienst, $vorlage): Sammelergebnis {
            $personen = $empfaenger($zeilen);
            [$betreff, $text] = [(string) $data['betreff'], (string) $data['text']];
            $ergebnis = new Sammelergebnis(['Nachricht', 'Nachrichten'], 'erstellt');
            $heute = now()->toDateString();
            // Die Kanalwahl gilt für den Zweck der Vorlage (Sperren, Einwilligungen), wie beim Schreiben an eine Person
            $zweck = (string) (DB::table('vorlage')->where('id', $vorlage($data))->value('zweck') ?? PersoenlicheNachrichten::ZWECK);
            $wege = app(Kanalwahl::class)->fuerViele(array_keys($personen), $zweck, $heute);
            $passtBrief = array_key_exists((int) $vorlage($data), $dienst->auswahl('brief'));
            foreach ($personen as $partnerId => $name) {
                Sammelaktion::eineZeile($ergebnis, $name, function () use ($wege, $partnerId, $dienst, $betreff, $text, $vorlage, $data, $passtBrief): void {
                    $weg = $wege[$partnerId];
                    if (! $weg->wirdVersendet()) {
                        Sammelaktion::ueberspringen((string) $weg->ausgeschlossen);
                    }
                    if ($weg->kanal !== 'email' && $weg->kanal !== 'brief') {
                        Sammelaktion::ueberspringen('nur über das Portal erreichbar, dafür gibt es noch keinen Versand');
                    }
                    // Passt die gewählte Vorlage nicht zum Brief, nimmt der Brief die Standardvorlage mit demselben Text
                    $dienst->senden($partnerId, $weg->kanal, $betreff, $text, $weg->kanal === 'brief' && ! $passtBrief ? null : $vorlage($data));
                }, fn (string $name): string => $name);
            }

            return $ergebnis;
        }, fn (Sammelergebnis $e): array => $e->erledigt > 0 && Ausgangliste::canAccess()
            ? [Action::make('ausgang')->label('Zum Ausgang')->button()->url(Ausgangliste::getUrl())] : [])
            ->icon('heroicon-o-envelope')->color('gray')
            ->recht(Recht::NachrichtSchreiben)
            ->modalHeading('Nachricht an die markierten Personen')
            ->modalDescription('Je Person entsteht eine Mail oder ein Brief, wie die Kanalwahl es für persönliche Nachrichten ergibt. Alle warten im Ausgang und gehen erst nach der Freigabe hinaus. Platzhalter wie {{briefanrede}} setzt Fundus je Person ein.')
            ->modalWidth(Dialogbreite::BREIT)
            ->schema([
                Select::make('vorlage')->label('Vorlage')->required()->live()->selectablePlaceholder(false)
                    ->options(fn (): array => $dienst->auswahlInGruppen('email'))
                    ->default(fn (): ?int => $dienst->vorlage('email'))
                    ->afterStateUpdated(function (mixed $state, Set $set) use ($dienst): void {
                        if (filled($state)) {
                            $entwurf = $dienst->entwurf((int) $state);
                            $set('betreff', $entwurf['betreff']);
                            $set('text', $entwurf['text']);
                        }
                    }),
                TextInput::make('betreff')->label('Betreff')->required()->maxLength(200)
                    ->default(fn (): ?string => ($id = $dienst->vorlage('email')) === null ? null : $dienst->entwurf($id)['betreff']),
                Markdownfeld::make('text')->label('Text')->required()->rows(9)
                    ->default(fn (): ?string => ($id = $dienst->vorlage('email')) === null ? null : $dienst->entwurf($id)['text']),
            ])
            ->modalSubmitActionLabel('Nachrichten erstellen')
            // Testmail: die Nachricht an die erste markierte Person, an die eigene Adresse
            ->extraModalFooterActions(fn (Action $action): array => [TestmailKnopf::fuss($action)])
            ->before(function (array $data, array $arguments, Collection $records, Action $action) use ($empfaenger, $dienst, $vorlage): void {
                if (! TestmailKnopf::istTest($arguments)) {
                    return;
                }
                try {
                    $erste = array_key_first($empfaenger($records)) ?? throw new \DomainException('Bitte Personen markieren.');
                    $v = $dienst->mailVorschau($erste, (string) $data['betreff'], (string) $data['text'], $vorlage($data));
                    $e = app(Testmail::class)->senden(TestmailKnopf::ich(), $v['betreff'], $v['html'], $v['text']);
                } catch (\DomainException $ex) {
                    $e = ['ok' => false, 'text' => $ex->getMessage()];
                }
                TestmailKnopf::melden($e, $action);
            });
    }
}
