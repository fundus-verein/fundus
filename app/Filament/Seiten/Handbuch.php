<?php

declare(strict_types=1);

namespace App\Filament\Seiten;

use App\Handbuch\Handbuch as Handbuchinhalt;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/**
 * Das Benutzerhandbuch in Fundus (App\Handbuch\Handbuch): links Kapitel und Abschnitte mit Suche, rechts das Kapitel.
 * Jede angemeldete Person darf es lesen; es zeigt nur, wie Fundus funktioniert, keine Vereinsdaten.
 *
 * Die Seite steht als letzter Eintrag in der Seitenleiste; die übliche Tür ist der Knopf „Handbuch“ oben rechts in
 * jeder Seite, der hier im neuen Reiter beim passenden Abschnitt aufschlägt.
 */
final class Handbuch extends Page
{
    protected static ?string $title = 'Handbuch';

    protected static ?string $navigationLabel = 'Handbuch';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?int $navigationSort = 100;

    protected static ?string $slug = 'handbuch';

    protected string $view = 'filament.seiten.handbuch';

    #[Url]
    public string $kapitel = 'README';

    public string $suche = '';

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    /** Im Browser-Reiter das Kapitel, damit mehrere offene Handbuch-Reiter unterscheidbar sind */
    public function getTitle(): string
    {
        return 'Handbuch: '.app(Handbuchinhalt::class)->kapitel($this->kapitel)['titel'];
    }

    /** Die Kapitelüberschrift steht schon im Text */
    public function getHeading(): string
    {
        return 'Handbuch';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $handbuch = app(Handbuchinhalt::class);

        return [
            'inhalt' => $handbuch->inhalt(),
            'aktuell' => Handbuchinhalt::gibtEs($this->kapitel) ? $this->kapitel : 'README',
            'kapitelHtml' => $handbuch->kapitel($this->kapitel)['html'],
            'treffer' => $handbuch->suchen($this->suche),
        ];
    }
}
