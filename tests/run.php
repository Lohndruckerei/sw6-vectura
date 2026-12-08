<?php

declare(strict_types=1);

/*
 * Führt die Backend-Unit-Tests aus – mit PHPUnit, wenn vorhanden, sonst mit einem kleinen Ersatz für die hier
 * genutzten Teile (TestCase::assertSame/True/False/Null, Attribut DataProvider). Die Shopware-Installation im
 * Container hat keine Entwickler-Pakete.
 *
 * Aufruf im Container: php custom/plugins/LdVectura/tests/run.php [Filter]
 * Filter (optional): nur Testdateien, deren Name den Text enthält, z. B. `Schedule`.
 */
require __DIR__ . '/bootstrap.php';

if (!class_exists(\PHPUnit\Framework\TestCase::class)) {
    require __DIR__ . '/phpunit-shim.php';
}

$filter = $argv[1] ?? '';
$failures = 0;
$count = 0;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/Backend'));

foreach ($files as $file) {
    if (!str_ends_with($file->getFilename(), 'Test.php') || ($filter !== '' && !str_contains($file->getFilename(), $filter))) {
        continue;
    }
    $relative = substr($file->getPathname(), strlen(__DIR__ . '/'));
    $class = 'Lohndruckerei\\Vectura\\Tests\\' . str_replace(['/', '.php'], ['\\', ''], $relative);
    $reflection = new ReflectionClass($class);

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        $sets = ['' => []];
        foreach ($method->getAttributes() as $attribute) {
            if (str_ends_with($attribute->getName(), 'DataProvider')) {
                $provider = $attribute->getArguments()[0];
                $sets = iterator_to_array($class::$provider());
            }
        }
        foreach ($sets as $name => $arguments) {
            ++$count;
            $label = $reflection->getShortName() . '::' . $method->getName() . ($name !== '' ? ' [' . $name . ']' : '');
            try {
                $method->invokeArgs(new $class($method->getName()), $arguments);
                echo '  ok   ' . $label . PHP_EOL;
            } catch (Throwable $e) {
                ++$failures;
                echo '  FAIL ' . $label . ': ' . $e->getMessage() . PHP_EOL;
            }
        }
    }
}

echo PHP_EOL . ($failures === 0 ? 'OK' : 'FEHLER') . " – {$count} Fälle, {$failures} fehlgeschlagen" . PHP_EOL;
exit($failures === 0 ? 0 : 1);
