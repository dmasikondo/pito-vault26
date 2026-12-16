<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Addresses of proxies in front of the site, such as Cloudflare or a load
    | balancer, separated by commas. Without this, every visitor seems to come
    | from the proxy and shares one allowance for reports and tracking. Leave
    | it empty when visitors connect straight to the web server: otherwise
    | they could fake their address to get around the limits.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
