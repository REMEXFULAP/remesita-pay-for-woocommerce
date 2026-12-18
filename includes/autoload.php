<?php

defined('ABSPATH') || exit;

if (!class_exists(\Remesita\RemesitaClient::class, false)) {
    spl_autoload_register(static function ($class) {
        $prefix = 'Remesita\\';
        if (strpos($class, $prefix) !== 0) {
            return;
        }

        $relativeClass = substr($class, strlen($prefix));
        $file = __DIR__ . '/sdk/' . str_replace('\\', '/', $relativeClass) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
}
