<?php

declare(strict_types=1);

/*
 * Minimaler Ersatz für die in tests/Backend genutzten PHPUnit-Teile, nur für tests/run.php ohne PHPUnit.
 */

namespace PHPUnit\Framework\Attributes {
    #[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
    final class DataProvider
    {
        public function __construct(public readonly string $methodName)
        {
        }
    }
}

namespace PHPUnit\Framework {
    final class AssertionFailedError extends \RuntimeException
    {
    }

    abstract class TestCase
    {
        public function __construct(private readonly string $name = '')
        {
        }

        public static function assertSame(mixed $expected, mixed $actual, string $message = ''): void
        {
            if ($expected !== $actual) {
                throw new AssertionFailedError(trim($message . ' erwartet ' . var_export($expected, true) . ', erhalten ' . var_export($actual, true)));
            }
        }

        public static function assertTrue(mixed $actual, string $message = ''): void
        {
            self::assertSame(true, $actual, $message);
        }

        public static function assertFalse(mixed $actual, string $message = ''): void
        {
            self::assertSame(false, $actual, $message);
        }

        public static function assertNull(mixed $actual, string $message = ''): void
        {
            self::assertSame(null, $actual, $message);
        }

        public static function assertNotNull(mixed $actual, string $message = ''): void
        {
            if ($actual === null) {
                throw new AssertionFailedError(trim($message . ' erwartet nicht null'));
            }
        }

        public static function assertStringContainsString(string $needle, string $haystack, string $message = ''): void
        {
            if (!str_contains($haystack, $needle)) {
                throw new AssertionFailedError(trim($message . ' erwartet „' . $needle . '“ in „' . $haystack . '“'));
            }
        }
    }
}
