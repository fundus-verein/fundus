<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Vereinsparameter\Werttyp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class WerttypTest extends TestCase
{
    /** @return iterable<string, array{Werttyp, mixed, array<string, mixed>, bool}> */
    public static function faelle(): iterable
    {
        yield 'Betrag korrekt' => [Werttyp::Betrag, '10.22', [], true];
        yield 'Betrag als Zahl abgelehnt (Rundung!)' => [Werttyp::Betrag, 10.22, [], false];
        yield 'Betrag ohne Nachkommastellen abgelehnt' => [Werttyp::Betrag, '10', [], false];
        yield 'Betrag unter Mindestwert' => [Werttyp::Betrag, '5.00', ['min' => 10.22], false];
        yield 'Monatstag gültig' => [Werttyp::Monatstag, '07-01', [], true];
        yield 'Monatstag ungültig' => [Werttyp::Monatstag, '02-30', [], false];
        yield 'Datum gültig' => [Werttyp::Datum, '2027-02-28', [], true];
        yield 'Datum ungültig' => [Werttyp::Datum, '2027-02-29', [], false];
        yield 'Auswahl erlaubt' => [Werttyp::Auswahl, 'Vorsitz', ['werte' => ['Vorsitz', 'Vorstand']], true];
        yield 'Auswahl nicht erlaubt' => [Werttyp::Auswahl, 'Hausmeister', ['werte' => ['Vorsitz']], false];
        $rhythmen = ['werte' => ['jaehrlich', 'halbjaehrlich', 'monatlich']];
        yield 'Mehrfachauswahl erlaubt' => [Werttyp::Mehrfachauswahl, ['jaehrlich', 'monatlich'], $rhythmen, true];
        yield 'Mehrfachauswahl leer abgelehnt' => [Werttyp::Mehrfachauswahl, [], $rhythmen, false];
        yield 'Mehrfachauswahl fremder Wert' => [Werttyp::Mehrfachauswahl, ['woechentlich'], $rhythmen, false];
        yield 'Mehrfachauswahl doppelt' => [Werttyp::Mehrfachauswahl, ['jaehrlich', 'jaehrlich'], $rhythmen, false];
        yield 'Mehrfachauswahl andere Reihenfolge' => [Werttyp::Mehrfachauswahl, ['monatlich', 'jaehrlich'], $rhythmen, false];
        yield 'Mehrfachauswahl als Text abgelehnt' => [Werttyp::Mehrfachauswahl, 'jaehrlich', $rhythmen, false];
        yield 'Ja/Nein' => [Werttyp::JaNein, false, [], true];
        yield 'Ja/Nein als Text abgelehnt' => [Werttyp::JaNein, 'nein', [], false];
        yield 'Text mit Muster' => [Werttyp::Text, '{jahr}-{nummer:4}', ['muster' => '\{nummer(:\d)?\}'], true];
        yield 'Text ohne Pflichtteil' => [Werttyp::Text, '{jahr}', ['muster' => '\{nummer(:\d)?\}'], false];
    }

    /** @param  array<string, mixed>  $leitplanken */
    #[Test]
    #[DataProvider('faelle')]
    public function pruefung(Werttyp $typ, mixed $wert, array $leitplanken, bool $gueltig): void
    {
        $this->assertSame($gueltig, $typ->pruefe($wert, $leitplanken) === null);
    }

    #[Test]
    public function mehrfachauswahl_anzeigen(): void
    {
        $this->assertSame('jährlich, monatlich', Werttyp::Mehrfachauswahl->anzeigen(['jaehrlich', 'monatlich']));
    }
}
