<?php
/**
 * Turmite for OpenCart. MIT License, https://turmite.com
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'Turmite\\OpenCart\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        $file = __DIR__ . '/' . substr($class, strlen($prefix)) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});
