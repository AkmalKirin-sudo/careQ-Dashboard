<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The careq-ticket.* host is a lightweight REDIRECTOR app. Its Wasmer
 * instance may be provisioned far from the database (the Hobby plan
 * offers no region control), so it must never open a DB connection.
 * Every non-static request is forwarded to the fast instance
 * (careq-dashboard.wasmer.app, co-located with the MySQL database)
 * with its path preserved — old QR links keep working.
 */
class RedirectTicketHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Str::contains($request->host(), 'ticket')) {
            $path = $request->getPathInfo();

            // Serve the static PWA shell (icons, fonts, manifest, service
            // worker, built assets) straight from this instance.
            $isStatic = $path === '/manifest.json'
                || $path === '/sw.js'
                || $path === '/pwa-offline'
                || Str::startsWith($path, ['/build/', '/icons/', '/fonts/']);

            if (! $isStatic) {
                return redirect()->away('https://careq-dashboard.wasmer.app'.$path, 302);
            }
        }

        return $next($request);
    }
}
