<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Event\ShipmentFlowEvent;
use Lohndruckerei\Vectura\Event\ShipmentStatusEvent;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\LanguageAware;

/**
 * Die Versandmail geht in der Sprache der Bestellung, nicht in der des Admins, der die Sendung erfasst.
 */
final class ShipmentFlowEventTest extends TestCase
{
    private const GERMAN = '0190a0b0c0d0e0f000000000000000de';
    private const ORDER = '0190a0b0c0d0e0f00000000000000001';

    private static function order(?string $languageId): OrderEntity
    {
        $order = new OrderEntity();
        $order->setId(self::ORDER);
        $order->setSalesChannelId('0190a0b0c0d0e0f00000000000000006');
        if ($languageId !== null) {
            $order->setLanguageId($languageId);
        }

        return $order;
    }

    private static function adminContext(): Context
    {
        // Admin arbeitet in Englisch (Systemsprache)
        $context = new Context(new AdminApiSource('0190a0b0c0d0e0f00000000000000009'), [], Defaults::CURRENCY, [Defaults::LANGUAGE_SYSTEM]);
        $context->addState('lv-test');

        return $context;
    }

    public function testMailUsesOrderLanguage(): void
    {
        $admin = self::adminContext();
        $event = new ShipmentFlowEvent(ShipmentStatusEvent::SHIPPED, self::order(self::GERMAN), [], $admin);

        self::assertTrue($event instanceof LanguageAware);
        self::assertSame(self::GERMAN, $event->getLanguageId());
        self::assertSame(self::GERMAN, $event->getContext()->getLanguageId());
        self::assertSame([self::GERMAN, Defaults::LANGUAGE_SYSTEM], $event->getContext()->getLanguageIdChain());
        // Auslöser bleibt erhalten, der Admin-Kontext selbst wird nicht verändert
        self::assertTrue($event->getContext()->getSource() instanceof AdminApiSource);
        self::assertTrue($event->getContext()->hasState('lv-test'));
        self::assertSame(Context::USER_SCOPE, $event->getContext()->getScope());
        self::assertSame(Defaults::LANGUAGE_SYSTEM, $admin->getLanguageId());
    }

    public function testSystemScopeStaysSystem(): void
    {
        $system = Context::createDefaultContext();
        $context = ShipmentFlowEvent::orderContext($system, self::order(self::GERMAN));

        self::assertSame(self::GERMAN, $context->getLanguageId());
        self::assertSame(Context::SYSTEM_SCOPE, $context->getScope());
    }

    public function testSameLanguageKeepsContext(): void
    {
        $admin = self::adminContext();

        self::assertSame($admin, ShipmentFlowEvent::orderContext($admin, self::order(Defaults::LANGUAGE_SYSTEM)));
    }

    public function testWithoutOrderLanguageFallsBack(): void
    {
        $admin = self::adminContext();
        $event = new ShipmentFlowEvent(ShipmentStatusEvent::SHIPPED, self::order(null), [], $admin);

        self::assertNull($event->getLanguageId());
        self::assertSame($admin, $event->getContext());
    }
}
