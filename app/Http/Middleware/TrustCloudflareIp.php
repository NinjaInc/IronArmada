<?php

namespace OGame\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the real client IP from Cloudflare's CF-Connecting-IP header when the request arrived
 * through a trusted proxy (Docker / cloudflared). Direct connections from untrusted IPs cannot
 * spoof the header.
 */
class TrustCloudflareIp
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isFromTrustedProxy()) {
            $cfIp = trim((string)$request->headers->get('CF-Connecting-IP', ''));
            if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP) !== false) {
                $request->headers->set('X-Forwarded-For', $cfIp);
            }
        }

        return $next($request);
    }
}
