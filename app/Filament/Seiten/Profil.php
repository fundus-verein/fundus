<?php

declare(strict_types=1);

namespace App\Filament\Seiten;

use App\Kommunikation\Zusammenfassungen;
use App\Models\User;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Filament\Auth\Pages\EditProfile;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Profilseite (Menü oben rechts › Profil): Name, Anmelde-Adresse, Kennwort wie bei Filament, dazu die eigene Wahl für die
 * Zusammenfassung „Zu erledigen“ per E-Mail (Fachkonzept 11.3; 24.11.2026: Vorgabe je Rolle, Person darf ändern).
 */
final class Profil extends EditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getNameFormComponent(),
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->getCurrentPasswordFormComponent(),
            Select::make('zusammenfassung_takt')
                ->label('Zusammenfassung „Zu erledigen“ per E-Mail')
                ->options(Zusammenfassungen::TAKTE)
                // Leer = Vorgabe des Vereins für die eigenen Rollen; die Auswahl nennt, was das gerade heißt
                ->placeholder(fn (): string => 'wie für meine Rollen vorgesehen ('.$this->vorgabe().')')
                ->erlaeuterung('Eine E-Mail mit den Arbeitslisten deiner Startseite, in denen etwas offen ist: Titel, Anzahl, '
                    .'Veränderung seit der letzten Zusammenfassung und ein Link, keine Namen oder Beträge. Ist nichts offen, '
                    .'kommt keine Mail. Uhrzeit und Wochentag stellt der Verein ein (Verwaltung › Einrichtung).'),
        ]);
    }

    /** Takt, den der Verein für die heutigen Rollen vorsieht, in Worten */
    private function vorgabe(): string
    {
        /** @var User $ich */
        $ich = $this->getUser();
        $takt = app(Zusammenfassungen::class)->taktDerRollen($ich->id, now()->toDateString());

        return Zusammenfassungen::TAKTE[$takt] ?? $takt;
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // users führt das Änderungsprotokoll: Wer hat was am eigenen Konto geändert (E-07)
        return DB::transaction(function () use ($record, $data): Model {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Eigenes Profil ändern');

            return parent::handleRecordUpdate($record, $data);
        });
    }
}
