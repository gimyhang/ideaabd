<?php

// Only our own pages may read the API from a browser. Apps and servers are not affected by this list.
$own = rtrim((string) env('APP_URL', 'https://www.ideaabd.com'), '/');

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
    'allowed_origins' => array_values(array_unique([$own, 'https://ideaabd.com', 'https://www.ideaabd.com'])),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Content-Type', 'X-CSRF-TOKEN', 'X-Requested-With', 'Authorization'],
    'exposed_headers' => [],
    'max_age' => 600,
    'supports_credentials' => false,
];
