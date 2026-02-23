<?php

/**
 * Test script for the global include. Run with CodeSeer prepended:
 *
 *   ./run-with-codeseer.sh php test-global.php
 *
 * Or:
 *   php -d auto_prepend_file=/path/to/codeseer-global.php test-global.php
 *
 * Start the CodeSeer desktop app first.
 */

echo "Testing CodeSeer global include...\n";

cs('Hello from global include!');
cs(42, 'two', ['three' => 3]);
trace('Test trace');
codeseer_log('Global test finished', 'info');

echo "Done. Check the CodeSeer desktop app.\n";
