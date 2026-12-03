<?php

return [
    'issuer' => env('OIDC_ISSUER'),
    'audience' => env('OIDC_AUDIENCE'),
    'jwks_url' => env('OIDC_JWKS_URL'),
    'account_claim' => env('OIDC_ACCOUNT_CLAIM', 'account_id'),
    'clock_skew_seconds' => (int) env('OIDC_CLOCK_SKEW_SECONDS', 30),
    'jwks_cache_seconds' => (int) env('OIDC_JWKS_CACHE_SECONDS', 300),
];
