<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Betrieb\Importordner;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Auflösen von Dateinamen für fundus:import (Ordner ./import im Container) */
final class ImportordnerTest extends TestCase
{
    #[Test]
    public function relative_eingabe_wird_im_importordner_gesucht(): void
    {
        $ordner = new Importordner('/app/storage/import/');

        $this->assertSame('/app/storage/import/export.xlsx', $ordner->eingabe('export.xlsx'));
        $this->assertSame('/app/storage/import/pruefliste.csv', $ordner->ausgabe('pruefliste.csv'));
    }

    #[Test]
    public function absolute_pfade_und_vorhandene_dateien_bleiben_unveraendert(): void
    {
        $ordner = new Importordner('/app/storage/import');
        $datei = tempnam(sys_get_temp_dir(), 'imp');

        $this->assertSame('/pfad/x.xlsx', $ordner->eingabe('/pfad/x.xlsx'));
        $this->assertSame('/pfad/b.csv', $ordner->ausgabe('/pfad/b.csv'));
        $this->assertSame($datei, $ordner->eingabe($datei));
        @unlink((string) $datei);
    }
}
