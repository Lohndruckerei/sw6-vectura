<?php declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Dispatch\ReplayGate;
use Lohndruckerei\Vectura\Service\ShipmentException;
use PHPUnit\Framework\TestCase;

/**
 * N24: Nachfrage mit demselben Schlüssel NACH dem ersten Erfolg (nacheinander, nicht gleichzeitig).
 */
final class ReplayGateTest extends TestCase
{
    public function testFirstCallPassesGuardAndContinues(): void
    {
        $guarded = 0;
        [$existing, $denied] = ReplayGate::run(static fn (): ?array => null, static function () use (&$guarded): void {
            ++$guarded;
        });

        static::assertNull($existing);
        static::assertNull($denied);
        static::assertSame(1, $guarded);
    }

    public function testReplayAfterSuccessReturnsExistingWithoutGuard(): void
    {
        $guarded = 0;
        [$existing, $denied] = ReplayGate::run(static fn (): array => ['shipmentId' => 'abc'], static function () use (&$guarded): void {
            ++$guarded;
            throw ShipmentException::orderIncomplete('Positionen nicht versandbereit');
        });

        static::assertSame(['shipmentId' => 'abc'], $existing);
        static::assertNull($denied);
        static::assertSame(0, $guarded, 'Nach dem ersten Erfolg darf die Sperre des Ausgangskorbs nicht mehr gefragt werden.');
    }

    public function testFirstCallFinishesBetweenLookupAndGuard(): void
    {
        $lookups = 0;
        [$existing, $denied] = ReplayGate::run(static function () use (&$lookups): ?array {
            return ++$lookups >= 2 ? ['shipmentId' => 'abc'] : null;
        }, static function (): void {
            throw ShipmentException::orderIncomplete('Positionen nicht versandbereit');
        });

        static::assertSame(['shipmentId' => 'abc'], $existing);
        static::assertNull($denied);
        static::assertSame(2, $lookups);
    }

    public function testDeniedWithoutExistingKeepsTheDenial(): void
    {
        [$existing, $denied] = ReplayGate::run(static fn (): ?array => null, static function (): void {
            throw ShipmentException::orderIncomplete('Positionen nicht versandbereit');
        });

        static::assertNull($existing);
        static::assertTrue($denied instanceof ShipmentException);
    }
}
