<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Sender\SenderProvider;
use Lohndruckerei\Vectura\Service\Sender\SenderResolver;
use Lohndruckerei\Vectura\Tests\Backend\Fake\MemoryRepository;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SystemConfig\SystemConfigService;

final class SenderProviderTest extends TestCase
{
    private const CHANNEL = '0190a1b2c3d4e5f60718293a4b5c6d7e';
    private const CHANNEL_EMPTY = '0190a1b2c3d4e5f60718293a4b5c6d7f';
    private const ORDER = '0190b1b2c3d4e5f60718293a4b5c6d7e';

    private const FIELDS = ['company', 'department', 'name', 'street', 'additionalAddressLine1', 'zipcode', 'city', 'countryIso', 'phoneNumber', 'email', 'source', 'snapshot'];

    public function testSnapshotWinsAndKeepsSource(): void
    {
        $provider = $this->provider($this->order([SenderResolver::CUSTOM_FIELD => [
            'company' => 'Versand Logistik', 'street' => 'Alte Straße 1', 'zipcode' => '90427', 'city' => 'Nürnberg', 'countryIso' => 'de', 'source' => 'default',
        ]]));

        $sender = $provider->forOrder(self::ORDER, Context::createDefaultContext());

        self::assertSame(self::FIELDS, array_keys($sender ?? []), 'stabile Schlüssel');
        self::assertSame('Alte Straße 1', $sender['street'], 'Schnappschuss, nicht die heutige Konfiguration');
        self::assertSame('DE', $sender['countryIso']);
        self::assertNull($sender['department']);
        self::assertSame('default', $sender['source']);
        self::assertTrue($sender['snapshot']);
    }

    public function testPortalSnapshotWithoutEmptyFieldsGetsAllKeys(): void
    {
        // Das Partnerportal lässt leere Felder beim CartConvertedEvent weg
        $provider = $this->provider($this->order([SenderResolver::CUSTOM_FIELD => ['company' => 'Werbetechnik Muster GmbH', 'city' => 'München', 'source' => 'customer']]));

        $sender = $provider->forOrder(self::ORDER, Context::createDefaultContext());

        self::assertSame(self::FIELDS, array_keys($sender ?? []), 'alle zehn Schlüssel plus source und snapshot');
        self::assertSame('Werbetechnik Muster GmbH', $sender['company']);
        self::assertSame('München', $sender['city']);
        foreach (['department', 'name', 'street', 'additionalAddressLine1', 'zipcode', 'countryIso', 'phoneNumber', 'email'] as $field) {
            self::assertNull($sender[$field], $field . ' fehlt im Schnappschuss → null');
        }
        self::assertSame('customer', $sender['source']);
        self::assertTrue($sender['snapshot']);
    }

    public function testCustomerSnapshotWithoutSource(): void
    {
        $provider = $this->provider($this->order([SenderResolver::CUSTOM_FIELD => ['name' => 'Erika Muster', 'id' => 'x']]));

        $sender = $provider->forOrder(strtoupper(self::ORDER), Context::createDefaultContext());

        self::assertSame('Erika Muster', $sender['name'] ?? null);
        self::assertSame('customer', $sender['source'] ?? null);
        self::assertFalse(isset($sender['id']));
    }

    public function testMissingSnapshotUsesCurrentChannelRule(): void
    {
        $provider = $this->provider($this->order(['ld_partnerportal_reference' => 'R-1', SenderResolver::CUSTOM_FIELD => ['department' => 'nur Abteilung']]));

        $sender = $provider->forOrder(self::ORDER, Context::createDefaultContext());

        self::assertSame('Kanal-Versand', $sender['company'] ?? null);
        self::assertSame('Steinacher Straße 101', $sender['street'] ?? null);
        self::assertTrue(\array_key_exists('department', $sender ?? []));
        self::assertNull($sender['department'], 'unvollständiger Schnappschuss zählt nicht');
        self::assertSame('default', $sender['source'] ?? null);
        self::assertFalse($sender['snapshot'] ?? true);
    }

    public function testChannelWithoutSender(): void
    {
        $provider = $this->provider($this->order([], self::CHANNEL_EMPTY));

        self::assertNull($provider->forSalesChannel(self::CHANNEL_EMPTY));
        self::assertNull($provider->forOrder(self::ORDER, Context::createDefaultContext()));
    }

    public function testGlobalRule(): void
    {
        $provider = $this->provider();

        self::assertSame('Versand Logistik', $provider->forSalesChannel(null)['company'] ?? null);
        self::assertSame('Versand Logistik', $provider->forSalesChannel('kein-kanal')['company'] ?? null, 'ungültige ID wie global');
        self::assertSame('Kanal-Versand', $provider->forSalesChannel(self::CHANNEL)['company'] ?? null);
    }

    public function testUnknownOrderIsNull(): void
    {
        $provider = $this->provider($this->order([]));

        self::assertNull($provider->forOrder('0190c1b2c3d4e5f60718293a4b5c6d7e', Context::createDefaultContext()));
        self::assertNull($provider->forOrder('keine-id', Context::createDefaultContext()));
        self::assertNull($provider->forOrder('', Context::createDefaultContext()));
    }

    /**
     * @param array<string, mixed> $customFields
     */
    private function order(array $customFields, string $salesChannelId = self::CHANNEL): OrderEntity
    {
        $order = new OrderEntity();
        $order->setId(self::ORDER);
        $order->setSalesChannelId($salesChannelId);
        $order->setCustomFields($customFields);

        return $order;
    }

    private function provider(?OrderEntity $order = null): SenderProvider
    {
        $config = new class extends SystemConfigService {
            public function __construct()
            {
            }

            public function getDomain(string $domain, ?string $salesChannelId = null, bool $inherit = false): array
            {
                $global = [
                    'LdVectura.config.senderCompany' => 'Versand Logistik',
                    'LdVectura.config.senderStreet' => 'Steinacher Straße 101',
                    'LdVectura.config.senderCountryIso' => 'DE',
                ];

                return match ($salesChannelId) {
                    null => $global,
                    '0190a1b2c3d4e5f60718293a4b5c6d7e' => ['LdVectura.config.senderCompany' => 'Kanal-Versand'] + $global,
                    default => ['LdVectura.config.senderCompany' => '', 'LdVectura.config.senderName' => ' '] + $global,
                };
            }
        };

        return new SenderProvider(
            new MemoryRepository(OrderCollection::class, OrderEntity::class, $order !== null ? [$order] : []),
            $config,
            new SenderResolver(),
        );
    }
}
