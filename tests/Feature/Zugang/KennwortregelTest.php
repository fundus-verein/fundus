<?php

declare(strict_types=1);

namespace Tests\Feature\Zugang;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Kennwortregel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Eine Kennwortregel für Verwaltung und Portal, Länge als Vereinsparameter (Sicherheitsprüfung M3) */
final class KennwortregelTest extends TestCase
{
    use DatabaseTransactions;

    private function gilt(string $kennwort): bool
    {
        return Validator::make(['kennwort' => $kennwort], ['kennwort' => [Password::defaults()]])->passes();
    }

    #[Test]
    public function vorgabe_sind_zwoelf_zeichen(): void
    {
        $this->assertSame(12, Kennwortregel::mindestlaenge());
        $this->assertFalse($this->gilt('elf-zeichen'));
        $this->assertTrue($this->gilt('zwoelf-zeich'));
    }

    #[Test]
    public function der_verein_stellt_die_laenge_ein(): void
    {
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('anmeldung.kennwort_mindestlaenge', now()->toDateString(), 16);
        });

        $this->assertFalse($this->gilt('fuenfzehn-zeich'));
        $this->assertTrue($this->gilt('sechzehn-zeichen'));
    }
}
