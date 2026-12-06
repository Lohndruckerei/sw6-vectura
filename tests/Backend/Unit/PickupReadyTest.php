<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Event\PickupReadyFlowEvent;
use Lohndruckerei\Vectura\Service\Mail\PickupReadyMailContent;
use Lohndruckerei\Vectura\Service\Pickup\PickupReadySubscriber;
use Lohndruckerei\Vectura\Tests\Backend\Fake\MemoryRepository;
use Lohndruckerei\Vectura\Tests\Backend\Fake\RecordingDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;

/**
 * Mail „Abholbereit“: Subscriber auf Opus' `opus.shipment.pickup_ready` (nur über den Namen, ohne Opus-Klassen) löst
 * `ld_vectura.pickup.ready` nur bei Abholbestellungen aus, mit den Positionen der Gruppe bzw. allen Warenpositionen.
 */
final class PickupReadyTest extends TestCase
{
    private const ORDER = '0190a0b0c0d0e0f00000000000000001';
    private const ITEM1 = '0190a0b0c0d0e0f00000000000000003';
    private const ITEM2 = '0190a0b0c0d0e0f00000000000000008';
    private const FEE = '0190a0b0c0d0e0f00000000000000009';

    private RecordingDispatcher $dispatcher;

    private static function order(?array $pickup): OrderEntity
    {
        $items = [];
        foreach ([[self::ITEM1, 'Plakat A1', 3, true, 1], [self::ITEM2, 'Banner', 1, true, 2], [self::FEE, 'Verpackung', 1, false, 3]] as [$id, $label, $quantity, $good, $position]) {
            $item = new OrderLineItemEntity();
            $item->setId($id);
            $item->setLabel($label);
            $item->setQuantity($quantity);
            $item->setGood($good);
            $item->setPosition($position);
            $items[] = $item;
        }

        $order = new OrderEntity();
        $order->setId(self::ORDER);
        $order->setOrderNumber('10500');
        $order->setSalesChannelId('0190a0b0c0d0e0f00000000000000006');
        $order->setLineItems(new OrderLineItemCollection($items));
        $order->setCustomFields($pickup === null ? [] : ['ld_vectura_pickup' => $pickup]);

        return $order;
    }

    private function subscriber(?array $pickup): PickupReadySubscriber
    {
        $this->dispatcher = new RecordingDispatcher();

        return new PickupReadySubscriber(
            new MemoryRepository(OrderCollection::class, OrderEntity::class, [self::order($pickup)]),
            $this->dispatcher,
            new NullLogger(),
        );
    }

    /**
     * Stellvertreter für Opus' Ereignis: nur die Methoden, auf die sich Vectura verlässt.
     *
     * @param list<string>|null $lineItemIds
     */
    private static function opusEvent(?array $lineItemIds): object
    {
        return new class(self::ORDER, $lineItemIds) {
            /** @param list<string>|null $lineItemIds */
            public function __construct(private readonly string $orderId, private readonly ?array $lineItemIds)
            {
            }

            public function getOrderId(): string
            {
                return $this->orderId;
            }

            public function getContext(): Context
            {
                return Context::createDefaultContext();
            }

            /** @return array<string, mixed> */
            public function getValues(): array
            {
                return ['opus' => ['shipmentGroup' => $this->lineItemIds === null ? null : [
                    'groupId' => '0190a0b0c0d0e0f000000000000000aa',
                    'groupKey' => 'g1',
                    'label' => 'Abholung 1',
                    'status' => 'done',
                    'pickup' => true,
                    'lineItemIds' => $this->lineItemIds,
                ]]];
            }
        };
    }

    private const PICKUP = ['schema' => 1, 'address' => "Lohndruckerei\nMusterweg 1\n12345 Musterstadt", 'hint' => 'Mo–Fr 8–16 Uhr', 'hintKey' => 'ldVectura.cart.pickupHint', 'date' => null];

    public function testListensToOpusEventName(): void
    {
        self::assertSame(['opus.shipment.pickup_ready' => 'onPickupReady'], PickupReadySubscriber::getSubscribedEvents());
    }

    public function testGroupPositionsOnly(): void
    {
        $this->subscriber(self::PICKUP)->onPickupReady(self::opusEvent([self::ITEM2]));

        self::assertSame(1, \count($this->dispatcher->events));
        $event = $this->dispatcher->events[0];
        self::assertTrue($event instanceof PickupReadyFlowEvent);
        self::assertSame('ld_vectura.pickup.ready', $event->getName());
        $values = $event->getValues();
        self::assertSame([['orderLineItemId' => self::ITEM2, 'label' => 'Banner', 'productNumber' => null, 'quantity' => 1]], $values['positions']);
        self::assertSame("Lohndruckerei\nMusterweg 1\n12345 Musterstadt", $values['pickup']['address']);
        self::assertSame('Mo–Fr 8–16 Uhr', $values['pickup']['hint']);
        self::assertSame('g1', $values['groupKey']);
        self::assertSame('Abholung 1', $values['groupLabel']);
    }

    public function testWithoutGroupAllGoods(): void
    {
        $this->subscriber(self::PICKUP)->onPickupReady(self::opusEvent(null));

        $positions = $this->dispatcher->events[0]->getValues()['positions'];
        self::assertSame([self::ITEM1, self::ITEM2], array_column($positions, 'orderLineItemId'));
        self::assertSame([3, 1], array_column($positions, 'quantity'));

        // unbekannte IDs zählen wie keine Angabe
        $this->subscriber(self::PICKUP)->onPickupReady(self::opusEvent(['0190a0b0c0d0e0f000000000000000ff']));
        self::assertSame([self::ITEM1, self::ITEM2], array_column($this->dispatcher->events[0]->getValues()['positions'], 'orderLineItemId'));
    }

    public function testNoMailWithoutPickup(): void
    {
        $this->subscriber(null)->onPickupReady(self::opusEvent([self::ITEM1]));
        self::assertSame([], $this->dispatcher->events);

        $this->subscriber(['schema' => 2])->onPickupReady(self::opusEvent([self::ITEM1]));
        self::assertSame([], $this->dispatcher->events);
    }

    public function testForeignObjectsAreIgnored(): void
    {
        $subscriber = $this->subscriber(self::PICKUP);
        $subscriber->onPickupReady(new \stdClass());
        self::assertSame([], $this->dispatcher->events);
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function render(string $template, array $values): string
    {
        return (new \Twig\Environment(new \Twig\Loader\ArrayLoader(['t' => $template])))->render('t', $values);
    }

    public function testMailShowsOrderNumberNotCheckoutHint(): void
    {
        $pickup = ['hint' => 'Abholung nach Fertigstellung, wir melden uns.'] + self::PICKUP;
        $values = [
            'order' => ['orderNumber' => '10350', 'orderCustomer' => ['firstName' => 'Test', 'lastName' => 'Kunde', 'salutation' => null],
                'customFields' => ['ld_vectura_pickup' => $pickup]],
            'positions' => [['label' => 'Plakat A1', 'quantity' => 3]],
        ];
        foreach ([[PickupReadyMailContent::german(), 'Bitte nennen Sie bei der Abholung Ihre Bestellnummer 10350.'], [PickupReadyMailContent::english(), 'Please quote your order number 10350 when collecting.']] as [$content, $sentence]) {
            foreach (['content_html', 'content_plain'] as $part) {
                $text = self::render($content[$part], $values);
                self::assertTrue(str_contains($text, $sentence), $part);
                self::assertFalse(str_contains($text, 'wir melden uns'), $part);
                self::assertTrue(str_contains($text, 'Musterweg 1'), $part);
                self::assertTrue(str_contains($text, 'Plakat A1'), $part);
            }
        }
    }

    public function testOnlyUnchangedTemplatesAreReplaced(): void
    {
        foreach ([PickupReadyMailContent::german(), PickupReadyMailContent::english()] as $content) {
            self::assertNull(PickupReadyMailContent::replacementFor($content));
        }
        $changed = PickupReadyMailContent::german();
        $changed['subject'] .= ' (angepasst)';
        self::assertNull(PickupReadyMailContent::replacementFor($changed));
    }
}
