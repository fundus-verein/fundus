<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Schnittstellen\Schnittstellen;
use App\Schnittstellen\Zugriffsfehler;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aufrufe der Schnittstelle nur mit gültigem Sicherheitstoken (Fachkonzept 13.3; 2.12.2026). Das Token steht in
 * der Kopfzeile `Authorization: Bearer fundus_…`, nie in der Adresse (Adressen landen in Logs von Proxys).
 * Die gefundene Schnittstelle steht danach im Attribut `schnittstelle` der Anfrage.
 */
final class SchnittstellenToken
{
    public function __construct(private readonly Schnittstellen $schnittstellen) {}

    public function handle(Request $request, Closure $next, string $zweck): Response
    {
        try {
            $schnittstelle = $this->schnittstellen->pruefen($request->bearerToken(), (string) $request->ip());
            if ($schnittstelle->zweck !== $zweck) {
                throw new Zugriffsfehler(403, 'Dieses Token gilt nicht für diesen Zweck.');
            }
        } catch (Zugriffsfehler $f) {
            return response()->json(['meldung' => $f->getMessage()], $f->status,
                $f->status === 401 ? ['WWW-Authenticate' => 'Bearer realm="fundus"'] : []);
        }
        $this->schnittstellen->benutzt((int) $schnittstelle->id, (string) $request->ip());
        $request->attributes->set('schnittstelle', $schnittstelle);

        return $next($request);
    }
}
