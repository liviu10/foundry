<?php

declare(strict_types=1);

/*
 * Isolated bootstrap for Foundry live demos.
 * Loads real Foundry classes directly from library/src/ (read-only) with zero third-party dependencies.
 */

$foundrySrc = getenv('FOUNDRY_SRC_DIR');
if (! is_string($foundrySrc) || $foundrySrc === '' || ! is_dir($foundrySrc)) {
    $foundrySrc = dirname(__DIR__).'/library/src';
}

define('FOUNDRY_DEMO_SRC_DIR', rtrim($foundrySrc, '/\\'));

spl_autoload_register(static function (string $class): void {
    $prefix = 'Foundry\\';
    if (str_starts_with($class, $prefix)) {
        $file = FOUNDRY_DEMO_SRC_DIR.'/'.substr($class, strlen($prefix)).'.php';
        if (is_file($file)) {
            require $file;
        }

        return;
    }

    $demoPrefix = 'FoundryDemo\\';
    if (str_starts_with($class, $demoPrefix)) {
        $file = __DIR__.'/'.substr($class, strlen($demoPrefix)).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
