<?php

declare(strict_types=1);

// Hinter einem Reverse-Proxy (VM, Codespaces) kommt die Anfrage per HTTP an; damit
// Laravel trotzdem https-Adressen erzeugt, vertraut es den hier genannten Proxys.
// Leer = keinem (Vorgabe). Beispiele: TRUSTED_PROXIES=127.0.0.1,10.0.0.1  oder  TRUSTED_PROXIES=*
//
// Gelesen von der Middleware TrustProxies, die Laravel global einhängt. Die Konfiguration
// wird erst nach der .env geladen, deshalb wirkt ein Eintrag dort zuverlässig.

return [
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
