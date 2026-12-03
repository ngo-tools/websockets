<?php

return [
    'api-token' => env('NGO_API_TOKEN'),

    /*
     * How long (in seconds) an app fetched from NGO.Tools stays cached. After that the next
     * connection fetches it again, so changed allowed origins (e.g. after a tenant's domain
     * changed) take effect without clearing the cache by hand.
     */
    'websocket-apps-cache-ttl' => (int) env('NGO_TOOLS_WEBSOCKET_APPS_CACHE_TTL', 300),
];
