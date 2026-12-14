<?php

return [
    'timezone' => 'Asia/Amman',
    'hold_hours' => 72,
    'fine_block_fils' => (int) env('LIBRARY_FINE_BLOCK_FILS', 5000),
    'oidc_issuer' => env('OIDC_ISSUER'),
    'oidc_internal_issuer' => env('OIDC_INTERNAL_ISSUER'),
    'oidc_client' => env('OIDC_CLIENT_ID', 'libraloan'),
    'oidc_secret' => env('OIDC_CLIENT_SECRET'),
];
