<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

/**
 * Eine Seite oder ein Bild ist zu groß, um es im Arbeitsspeicher des Hintergrunddienstes zu lesen. Die Meldung nennt
 * Seite und Maß, damit der Mensch weiß, was er tun kann. Als DomainException wird sie nicht wiederholt (Eingangserkennung).
 */
final class UebergrosseSeite extends \DomainException {}
