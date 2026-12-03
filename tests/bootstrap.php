<?php

declare(strict_types=1);

/*
 * Bootstrap für die reinen Rechenbaustein-Tests (ohne Shopware-Kernel). Lädt den Autoloader der Shopware-Installation
 * (PHPUnit, Shopware-Klassen) und ergänzt die Namensräume des Plugins.
 *
 * Aufruf im Container: cd custom/plugins/LdVectura && ../../../vendor/bin/phpunit
 * Aus einer Kopie außerhalb von custom/plugins (z. B. Worktree): SHOPWARE_ROOT=/var/www/html php …/tests/run.php
 */
$root = getenv('SHOPWARE_ROOT') ?: dirname(__DIR__, 4);
require $root . '/vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    $map = [
        'Lohndruckerei\\Vectura\\Tests\\' => __DIR__ . '/',
        'Lohndruckerei\\Vectura\\' => dirname(__DIR__) . '/src/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});
