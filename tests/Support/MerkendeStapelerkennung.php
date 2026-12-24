<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Dokumente\Erkennung\TesseractTexterkenner;
use App\Dokumente\Erkennung\Texterkenner;
use App\Dokumente\Stapel\Pdfwerkzeug;
use App\Dokumente\Stapel\PhpQrLeser;
use App\Dokumente\Stapel\QrLeser;
use Illuminate\Contracts\Foundation\Application;

/**
 * Stapel-Erkennung in Tests: dieselben echten Werkzeuge (Poppler, QR-Leser, Tesseract), aber jede
 * Seite wird je Testprozess nur einmal gelesen.
 *
 * Warum? Die Stapeltests legen oft denselben erfundenen Stapel an und lesen ihn neu. Der QR-Leser
 * sucht auf einer Seite ohne Code die ganze Seite ab (rund eine Sekunde je Seite), dazu kommen
 * pdftoppm und Tesseract. Das Ergebnis hängt nur vom Bild ab: Gleiche Datei, gleiches Ergebnis.
 * Darum merkt sich dieser Zwischenspeicher das Ergebnis je Inhalt (SHA-256 der Datei). Der erste
 * Test einer Klasse liest also wirklich, die übrigen bekommen dasselbe Ergebnis sofort.
 *
 * Was die Tests prüfen, bleibt gleich: Jede neue Seite und jeder neue Stapel läuft weiter durch die
 * echten Programme. Tests, die ein Werkzeug gezielt ersetzen (z. B. „Tesseract fällt aus“), binden
 * ihr Ersatzobjekt danach und haben damit Vorrang. Ein Testprozess (auch bei paralleler Ausführung)
 * hält den Speicher bis zu seinem Ende; es sind nur ein paar erfundene Seiten.
 */
final class MerkendeStapelerkennung
{
    /** @var array<string, string|null> Inhalt des Seitenbilds → gelesener QR-Code */
    public static array $qrCodes = [];

    /** @var array<string, string> Inhalt des Seitenbilds → erkannter Text */
    public static array $texte = [];

    /** @var array<string, array<int, string>> Inhalt der PDF und Auflösung → Seitennummer → PNG-Bytes */
    public static array $seitenbilder = [];

    /** @var array<string, string> Inhalt der PDF, Seite und Auflösung → PNG-Bytes */
    public static array $einzelseiten = [];

    public static function einschalten(Application $app): void
    {
        $app->bind(QrLeser::class, fn (): QrLeser => new class(new PhpQrLeser) implements QrLeser
        {
            public function __construct(private readonly QrLeser $echt) {}

            public function lesen(string $bild): ?string
            {
                $schluessel = (string) hash_file('sha256', $bild);
                if (! array_key_exists($schluessel, MerkendeStapelerkennung::$qrCodes)) {
                    MerkendeStapelerkennung::$qrCodes[$schluessel] = $this->echt->lesen($bild);
                }

                return MerkendeStapelerkennung::$qrCodes[$schluessel];
            }
        });

        $app->bind(Texterkenner::class, fn (): Texterkenner => new class(new TesseractTexterkenner) implements Texterkenner
        {
            public function __construct(private readonly Texterkenner $echt) {}

            public function lesen(string $bild): string
            {
                return MerkendeStapelerkennung::$texte[(string) hash_file('sha256', $bild)] ??= $this->echt->lesen($bild);
            }
        });

        $app->bind(Pdfwerkzeug::class, fn (): Pdfwerkzeug => new class extends Pdfwerkzeug
        {
            /** @return array<int, string> */
            public function seitenAlsBilder(string $pdf, string $ordner, int $dpi, int $gleichzeitig = 1): array
            {
                $schluessel = (string) hash_file('sha256', $pdf).'@'.$dpi;
                if (isset(MerkendeStapelerkennung::$seitenbilder[$schluessel])) {
                    // Dieselben Dateien wieder in den Arbeitsordner legen, wie pdftoppm es täte
                    $bilder = [];
                    foreach (MerkendeStapelerkennung::$seitenbilder[$schluessel] as $seite => $inhalt) {
                        $bilder[$seite] = "{$ordner}/seite-{$seite}.png";
                        file_put_contents($bilder[$seite], $inhalt);
                    }

                    return $bilder;
                }

                $bilder = parent::seitenAlsBilder($pdf, $ordner, $dpi, $gleichzeitig);
                MerkendeStapelerkennung::$seitenbilder[$schluessel] = array_map(fn (string $pfad): string => (string) file_get_contents($pfad), $bilder);

                return $bilder;
            }

            public function seiteAlsPng(string $pdf, int $seite, int $dpi, string $arbeitsordner): string
            {
                return MerkendeStapelerkennung::$einzelseiten[(string) hash_file('sha256', $pdf).'#'.$seite.'@'.$dpi] ??= parent::seiteAlsPng($pdf, $seite, $dpi, $arbeitsordner);
            }
        });
    }
}
