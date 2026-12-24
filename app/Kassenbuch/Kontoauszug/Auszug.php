<?php

declare(strict_types=1);

namespace App\Kassenbuch\Kontoauszug;

/** Ein Kontoauszug, wie er in der Datei der Bank steht (camt.053: ein Stmt-Block, camt.052: ein Rpt-Block). */
final readonly class Auszug
{
    /**
     * @param  list<Posten>  $posten  nur gebuchte Posten (Status BOOK), in der Reihenfolge der Datei
     * @param  int  $vorgemerkt  Posten mit anderem Status (z. B. PDNG); sie werden nicht übernommen
     * @param  int  $ohneBetrag  gebuchte Posten über 0,00 € (Hinweisbuchungen der Bank); sie werden nicht übernommen
     */
    public function __construct(
        public string $iban,
        public ?string $kennung,
        public ?string $auszugsnummer,
        public string $von,
        public string $bis,
        public ?string $anfangssaldo,
        public ?string $endsaldo,
        public array $posten,
        public int $vorgemerkt,
        public int $ohneBetrag = 0,
    ) {}
}
