<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated IPs/CIDRs (or '*') of reverse proxies allowed to supply
    | X-Forwarded-* and CF-Connecting-IP headers. Defaults to private RFC1918
    | and loopback networks so Docker and Cloudflare Tunnel hops are trusted
    | without letting direct public clients spoof their IP address.
    |
    */
    'proxies' => env(
        'TRUSTED_PROXIES',
        '127.0.0.1/8,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16,::1,fc00::/7'
    ),
];
