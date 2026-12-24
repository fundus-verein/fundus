<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Partner\Dublettensuche;

/**
 * Hinweis „Dieses Konto nutzen auch: …“ (Fachkonzept 6.4, 26.11.2026). Ein gemeinsames Konto ist bei Familien
 * normal, darum nur ein Hinweis zum Prüfen und kein Dublettentreffer. Steht in der Partneransicht unter der
 * Bankverbindung und überall, wo eine IBAN erfasst wird; zu sehen nur mit dem Recht „Bankdaten sehen“, wie die IBAN.
 */
final class Kontohinweis
{
    /** Zur eingegebenen IBAN, solange sie gültig ist; leer, wenn niemand sonst das Konto nutzt */
    public static function zurIban(?string $iban, ?int $ohnePartner): string
    {
        return self::html(app(Dublettensuche::class)->gleichesKonto($iban, $ohnePartner, now()->toDateString()));
    }

    /** @param  list<array{id: int, anzeige: string}>  $teiler */
    public static function html(array $teiler): string
    {
        if ($teiler === []) {
            return '';
        }
        $links = implode(', ', array_map(fn (array $t): string => '<a href="'.e(PartnerAnsicht::getUrl(['partner' => $t['id']])).'" class="fu-dublette-link">'
            .e($t['anzeige']).'</a>', $teiler));

        // Partnerlinks öffnen die Seitenleiste, Eingaben bleiben stehen (Linkregel V11)
        return '<div class="fu-dublette" style="margin-top: .5rem;" role="status" data-partnerpanel-liste data-partnerpanel-bereich>Dieses Konto nutzen auch: '.$links
            .'. Bei Familien ist das normal; bitte nur prüfen, ob es nicht dieselbe Person ist.</div>';
    }
}
