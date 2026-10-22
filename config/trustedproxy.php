<?php

return [
    // The framework's default TrustProxies middleware reads this after the
    // configuration repository is bootstrapped, including with cached config.
    'proxies' => env('TRUSTED_PROXIES'),
];
