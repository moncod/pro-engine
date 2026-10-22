#!/usr/bin/env php
<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$excludedDirectories = [
    '.git', '.pytest_cache', 'docs', 'node_modules', 'storage', 'vendor', 'tmp',
    'public/build', 'bootstrap/ssr',
    'services/build-worker/dist',
    'services/build-worker/node_modules',
    'services/document-worker/node_modules',
    'services/document-worker/.venv',
];
$excludedFiles = [
    'docs/release-manifest.json',
];

/** @return bool */
$isExcluded = static function (string $path) use ($excludedDirectories, $excludedFiles): bool {
    if (basename($path) === '.DS_Store') {
        return true;
    }
    if (in_array($path, $excludedFiles, true)) {
        return true;
    }
    if ($path === '.env' || (str_starts_with($path, '.env.') && $path !== '.env.example')) {
        return true;
    }
    if ($path === 'database/database.sqlite' || str_ends_with($path, '.sqlite')) {
        return true;
    }
    foreach ($excludedDirectories as $directory) {
        if ($path === $directory || str_starts_with($path, $directory.'/')) {
            return true;
        }
    }

    return preg_match('#^storage/app/private/#', $path) === 1
        || preg_match('#^storage/framework/(cache|sessions|views)/#', $path) === 1
        || preg_match('#^storage/logs/#', $path) === 1
        || preg_match('#^bootstrap/cache/[^/]+\.php$#', $path) === 1;
};

$files = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY,
);
foreach ($iterator as $file) {
    $absolute = $file->getPathname();
    $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($absolute, strlen($root) + 1));
    if ($isExcluded($path) || ! $file->isFile()) {
        continue;
    }
    $files[$path] = [
        'mode' => substr(sprintf('%o', $file->getPerms()), -4),
        'sha256' => hash_file('sha256', $absolute),
    ];
}
ksort($files, SORT_STRING);

$hash = hash_init('sha256');
foreach ($files as $path => $evidence) {
    hash_update($hash, $path."\0".$evidence['mode']."\0".$evidence['sha256']."\n");
}

fwrite(STDOUT, json_encode([
    'schema_version' => '1',
    'algorithm' => 'sha256(path\\0mode\\0sha256(content)\\n)',
    'file_count' => count($files),
    'digest' => hash_final($hash),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
