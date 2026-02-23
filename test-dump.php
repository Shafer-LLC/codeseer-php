<?php

/**
 * Quick test: run with PHP CLI while desktop app is running.
 *   php test-dump.php
 */

require __DIR__ . '/vendor/autoload.php';

echo "Sending test dumps to CodeSeer desktop app...\n\n";

// Basic types
cs('Hello from CodeSeer!');
cs(42);
cs(3.14);
cs(true);
cs(null);

// Arrays
cs(['key' => 'value', 'nested' => ['a' => 1, 'b' => 2]]);
cs(['one', 'two', 'three']);

// Objects
$obj = new stdClass();
$obj->name = 'Test';
$obj->value = 123;
cs($obj);

// Multiple values
cs('First', 'Second', ['third' => 'value']);

// Stack trace
trace('Test trace');

// Log messages
codeseer_log('Info message', 'info');
codeseer_log('Warning message', 'warn');
codeseer_log('Error message', 'error');

// Complex nested structure
cs([
    'user' => [
        'id' => 1,
        'name' => 'John Doe',
        'email' => 'john@example.com',
        'tags' => ['admin', 'developer'],
    ],
    'settings' => [
        'theme' => 'dark',
        'notifications' => true,
    ],
]);

// Table data
codeseer_table([
    ['id' => 1, 'name' => 'Alice', 'role' => 'Admin'],
    ['id' => 2, 'name' => 'Bob', 'role' => 'User'],
    ['id' => 3, 'name' => 'Charlie', 'role' => 'User'],
], 'Users Table');

echo "Done! Check the CodeSeer desktop app for the dumps.\n";
