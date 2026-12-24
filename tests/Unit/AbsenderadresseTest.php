<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Betrieb\Absenderadresse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Warnung, wenn Fundus hinter dem Proxy nur eine interne Adresse sieht (Audit 20.11.2026, B-03) */
final class AbsenderadresseTest extends TestCase
{
    /** @return array<string, array{?string, string, bool}> */
    public static function faelle(): array
    {
        return [
            'öffentlicher Name, Brückenadresse von Docker' => ['172.18.0.1', 'https://fundus.example.org', true],
            'öffentlicher Name, Adresse aus dem Heimnetz' => ['192.168.178.10', 'https://fundus.example.org', true],
            'öffentlicher Name, Loopback' => ['127.0.0.1', 'https://fundus.example.org', true],
            'öffentlicher Name, echte Adresse' => ['8.8.8.8', 'https://fundus.example.org', false],
            'öffentlicher Name, echte IPv6-Adresse' => ['2a01:4f8::1', 'https://fundus.example.org', false],
            'Test-VM unter ihrer IP-Adresse' => ['192.168.178.20', 'http://192.168.178.205:8108', false],
            'Name nur im Heimnetz' => ['192.168.178.20', 'http://fundus.fritz.box', false],
            'localhost' => ['127.0.0.1', 'http://localhost:8080', false],
            'ohne Adresse (Konsole)' => [null, 'https://fundus.example.org', false],
        ];
    }

    #[Test]
    #[DataProvider('faelle')]
    public function warnt_nur_bei_oeffentlichem_namen_und_interner_adresse(?string $ip, string $url, bool $warnung): void
    {
        $this->assertSame($warnung, Absenderadresse::hinweis($ip, $url) !== null);
    }

    #[Test]
    public function in_der_entwicklung_warnt_nichts(): void
    {
        $this->assertNull(Absenderadresse::hinweis('172.18.0.1', 'https://fundus.example.org', entwicklung: true));
    }
}
