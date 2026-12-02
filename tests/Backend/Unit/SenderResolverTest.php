<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Sender\SenderResolver;
use PHPUnit\Framework\TestCase;

final class SenderResolverTest extends TestCase
{
    private const CONFIG = [
        'senderCompany' => 'Versandservice',
        'senderDepartment' => '',
        'senderStreet' => 'Postfach 12 34',
        'senderZipcode' => '10115',
        'senderCity' => 'Berlin',
        'senderCountryIso' => 'de',
        'adminDesign' => 'b',
    ];

    public function testDefaultSenderFromConfig(): void
    {
        $sender = (new SenderResolver())->resolve(null, self::CONFIG);

        self::assertSame('Versandservice', $sender['company'] ?? null);
        self::assertSame('DE', $sender['countryIso'] ?? null);
        self::assertSame('default', $sender['source'] ?? null);
        self::assertFalse(isset($sender['department']), 'leere Felder entfallen');
    }

    public function testCustomerSenderWins(): void
    {
        $customer = ['company' => 'Werbetechnik Muster GmbH', 'department' => 'Einkauf', 'zipcode' => ' 80331 ', 'city' => 'München', 'countryIso' => 'DE', 'source' => 'default', 'id' => 'abc'];
        $sender = (new SenderResolver())->resolve($customer, self::CONFIG);

        self::assertSame('Werbetechnik Muster GmbH', $sender['company'] ?? null);
        self::assertSame('80331', $sender['zipcode'] ?? null);
        self::assertSame('customer', $sender['source'] ?? null);
        self::assertFalse(isset($sender['id']), 'keine IDs im Vertrag');
    }

    public function testEmptyCustomerFallsBackToDefault(): void
    {
        $sender = (new SenderResolver())->resolve(['company' => ' ', 'city' => 'X'], self::CONFIG);

        self::assertSame('default', $sender['source'] ?? null);
    }

    public function testNoSenderWithoutConfig(): void
    {
        self::assertNull((new SenderResolver())->resolve(null, ['senderCity' => 'Berlin']));
    }

    public function testInvalidCountryIsDropped(): void
    {
        $sender = (new SenderResolver())->resolve(['name' => 'Max Muster', 'countryIso' => 'Deutschland'], []);

        self::assertFalse(isset($sender['countryIso']));
        self::assertSame('customer', $sender['source'] ?? null);
    }
}
