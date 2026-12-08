<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Migration\Migration1797811200CompleteProductionProfiles as Completion;
use PHPUnit\Framework\TestCase;

/**
 * Ergänzung der Beispielprofile (Migration1797811200): nur ergänzen, nichts doppelt, geänderte Profile unberührt.
 */
final class ProfileCompletionTest extends TestCase
{
    public function testInternalStartValuesAreCompleted(): void
    {
        $plan = Completion::plan(self::internal());

        $updates = array_column($plan['update'], 'deliveryKeys', 'id');
        $this->assertSame(['at-05', 'at-0'], $updates['p0.5']);
        $this->assertSame(['at-3', 'express'], $updates['p3']);
        $this->assertSame(['at-5', 'standard'], $updates['p5']);
        $this->assertSame(3, \count($updates));

        $this->assertSame(['4', '6', '8'], array_column($plan['insert'], 'key'));
        $this->assertSame([45, 55, 57], array_column($plan['insert'], 'position'));
        $this->assertSame([4.0, 6.0, 8.0], array_column($plan['insert'], 'productionDays'));
        $this->assertSame([['at-4'], ['at-6'], ['at-8']], array_column($plan['insert'], 'deliveryKeys'));
        $this->assertSame('4 Arbeitstage', $plan['insert'][0]['name']);
    }

    public function testComdatekWithoutHalfDayGetsNoAt0(): void
    {
        $plan = Completion::plan([
            self::profile('1', 1, ['at-1'], 10),
            self::profile('2', 2, ['at-2'], 20),
            self::profile('3', 3, ['at-3'], 30),
            self::profile('5', 5, ['at-5'], 40),
        ]);

        $this->assertSame(['p3', 'p5'], array_column($plan['update'], 'id'));
        $this->assertSame([35, 50, 60], array_column($plan['insert'], 'position'));
        $all = array_merge(...array_column($plan['update'], 'deliveryKeys'), ...array_column($plan['insert'], 'deliveryKeys'));
        $this->assertFalse(\in_array('at-0', $all, true));
        $this->assertFalse(\in_array('at-7', $all, true));
    }

    public function testSecondRunChangesNothing(): void
    {
        $profiles = self::internal();
        $plan = Completion::plan($profiles);
        foreach ($profiles as &$profile) {
            foreach ($plan['update'] as $update) {
                if ($update['id'] === $profile['id']) {
                    $profile['deliveryKeys'] = $update['deliveryKeys'];
                }
            }
        }
        unset($profile);
        foreach ($plan['insert'] as $insert) {
            $profiles[] = ['id' => 'new' . $insert['key']] + $insert;
        }

        $again = Completion::plan($profiles);
        $this->assertSame([], $again['update']);
        $this->assertSame([], $again['insert']);
    }

    public function testUserChangesAreKept(): void
    {
        $plan = Completion::plan([
            self::profile('0.5', 1, ['at-05'], 10),           // Produktionstage geändert: kein at-0
            self::profile('3', 3, ['at-3'], 20),
            self::profile('eil', 2, ['express', 'at-4'], 30), // Werte schon vergeben
            self::profile('6', 7, ['at-7'], 40),              // Schlüssel 6 belegt
            self::profile('5', 5, ['at-5', ' standard '], 50),
        ]);

        $this->assertSame([], $plan['update']);
        $this->assertSame(['8'], array_column($plan['insert'], 'key'));
        $this->assertSame(60, $plan['insert'][0]['position']);
    }

    public function testSourceWithoutProfilesStaysEmpty(): void
    {
        $this->assertSame(['update' => [], 'insert' => []], Completion::plan([]));
    }

    /**
     * @return list<array{id: string, key: string, productionDays: float, deliveryKeys: list<string>, position: int}>
     */
    private static function internal(): array
    {
        return [
            self::profile('0.5', 0.5, ['at-05'], 10),
            self::profile('1', 1, ['at-1'], 20),
            self::profile('2', 2, ['at-2'], 30),
            self::profile('3', 3, ['at-3'], 40),
            self::profile('5', 5, ['at-5'], 50),
            self::profile('10', 10, [], 60),
        ];
    }

    /**
     * @param list<string> $deliveryKeys
     *
     * @return array{id: string, key: string, productionDays: float, deliveryKeys: list<string>, position: int}
     */
    private static function profile(string $key, float $days, array $deliveryKeys, int $position): array
    {
        return ['id' => 'p' . $key, 'key' => $key, 'productionDays' => $days, 'deliveryKeys' => $deliveryKeys, 'position' => $position];
    }
}
