<?php

return ['driver' => env('SESSION_DRIVER', 'database'), 'lifetime' => 120, 'encrypt' => false, 'files' => storage_path('framework/sessions'), 'connection' => null, 'table' => 'sessions', 'store' => null, 'lottery' => [2, 100], 'cookie' => 'generated_session', 'path' => '/', 'domain' => null, 'secure' => env('SESSION_SECURE_COOKIE', false), 'http_only' => true, 'same_site' => 'lax'];
