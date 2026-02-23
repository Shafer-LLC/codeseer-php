<?php

/**
 * Optional wrapper for php.ini auto_prepend_file.
 * Only loads CodeSeer when CODESEER_ENABLED=1 or APP_ENV is not production.
 *
 * In php.ini:
 *   auto_prepend_file = /path/to/codeseer-prepend.php
 *
 * Ensure codeseer-global.php is in the same directory.
 */

if (getenv('CODESEER_ENABLED') === '1') {
    require __DIR__ . '/codeseer-global.php';
    return;
}
if (getenv('APP_ENV') !== false && getenv('APP_ENV') !== 'production' && getenv('CODESEER_ENABLED') !== '0') {
    require __DIR__ . '/codeseer-global.php';
}
