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

    private MemoryRepository $orders;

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

        $this->orders = new MemoryRepository(OrderCollection::class, OrderEntity::class, [self::order($pickup)]);

        return new PickupReadySubscriber(
            $this->orders,
            $this->dispatcher,
            new NullLogger(),
        );
    }

    /**
     * Stellvertreter für Opus' Ereignis: nur die Methoden, auf die sich Vectura verlässt.
     *
     * @param list<string>|null $lineItemIds
     * @param list<array<string, mixed>>|null $lineItems `shipmentGroup.lineItems` (Opus-Vertrag 0.13), null = fehlt
     */
    private static function opusEvent(?array $lineItemIds, ?array $lineItems = null): object
    {
        return new class(self::ORDER, $lineItemIds, $lineItems) {
            /**
             * @param list<string>|null $lineItemIds
             * @param list<array<string, mixed>>|null $lineItems
             */
            public function __construct(private readonly string $orderId, private readonly ?array $lineItemIds, private readonly ?array $lineItems)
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
                ] + ($this->lineItems === null ? [] : ['lineItems' => $this->lineItems])]];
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
        self::assertSame([['orderLineItemId' => self::ITEM2, 'positionNumber' => '10500 - 2', 'label' => 'Banner', 'productNumber' => null, 'quantity' => 1]], $values['positions']);
        self::assertSame("Lohndruckerei\nMusterweg 1\n12345 Musterstadt", $values['pickup']['address']);
        self::assertSame('Mo–Fr 8–16 Uhr', $values['pickup']['hint']);
        self::assertSame('g1', $values['groupKey']);
        self::assertSame('Abholung 1', $values['groupLabel']);
        self::assertNull($values['complaintId']);
        self::assertNull($values['complaintNumber']);

        // Merker für einen späteren Wechsel der Versandart, nur dieser Schlüssel wird geschrieben
        self::assertSame(1, \count($this->orders->writes));
        [$kind, $rows] = $this->orders->writes[0];
        self::assertSame('update', $kind);
        self::assertSame(['ld_vectura_pickup_ready'], array_keys($rows[0]['customFields']));
        self::assertSame(['g1'], $rows[0]['customFields']['ld_vectura_pickup_ready']['groupKeys']);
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

    public function testGroupQuantitiesFromOpus013(): void
    {
        // 2 von 3 Plakaten abholbereit: Menge der Gruppe statt Bestellmenge, Reihenfolge wie in der Bestellung
        $this->subscriber(self::PICKUP)->onPickupReady(self::opusEvent(
            [self::ITEM2, self::ITEM1],
            [['orderLineItemId' => self::ITEM2, 'quantity' => 1], ['orderLineItemId' => strtoupper(self::ITEM1), 'quantity' => 2]],
        ));

        $positions = $this->dispatcher->events[0]->getValues()['positions'];
        self::assertSame([self::ITEM1, self::ITEM2], array_column($positions, 'orderLineItemId'));
        self::assertSame([2, 1], array_column($positions, 'quantity'));
        self::assertSame('Plakat A1', $positions[0]['label']);
    }

    public function testGroupQuantitiesIgnoreInvalidEntries(): void
    {
        // Menge 0, ohne Menge und unbekannte Position zählen nicht; was bleibt, gilt
        $this->subscriber(self::PICKUP)->onPickupReady(self::opusEvent(
            [self::ITEM1, self::ITEM2],
            [['orderLineItemId' => self::ITEM1, 'quantity' => 0], ['orderLineItemId' => self::ITEM2], ['orderLineItemId' => '0190a0b0c0d0e0f000000000000000ff', 'quantity' => 4], 'x'],
        ));
        // nichts Gültiges übrig: wie bisher lineItemIds mit Bestellmenge
        self::assertSame([3, 1], array_column($this->dispatcher->events[0]->getValues()['positions'], 'quantity'));

        $this->subscriber(self::PICKUP)->onPickupReady(self::opusEvent(
            [self::ITEM1, self::ITEM2],
            [['orderLineItemId' => self::ITEM1, 'quantity' => 0], ['orderLineItemId' => self::ITEM2, 'quantity' => 1]],
        ));
        $positions = $this->dispatcher->events[0]->getValues()['positions'];
        self::assertSame([self::ITEM2], array_column($positions, 'orderLineItemId'));
        self::assertSame([1], array_column($positions, 'quantity'));
    }

    public function testComplaintGroupFromOpus014(): void
    {
        // Ersatzgruppe (Opus 0.14, sendungen.md 7.5): complaintId und complaintNumber unverändert weiter
        $order = (new \ReflectionMethod(self::class, 'order'))->invoke(null, self::PICKUP);
        $event = PickupReadySubscriber::flowEvent($order, ['groupKey' => 'g2', 'origin' => 'complaint', 'complaintId' => 'c-4711', 'complaintNumber' => 'REKLA_10500 - 1', 'lineItemIds' => [self::ITEM1]], Context::createDefaultContext());
        self::assertSame('c-4711', $event->getValues()['complaintId']);
        self::assertSame('REKLA_10500 - 1', $event->getValues()['complaintNumber']);
    }

    public function testNoMailWithoutPickup(): void
    {
        $this->subscriber(null)->onPickupReady(self::opusEvent([self::ITEM1]));
        self::assertSame([], $this->dispatcher->events);
        self::assertSame([], $this->orders->writes);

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
            'positions' => [['positionNumber' => '10350 - 1', 'label' => 'Plakat A1', 'quantity' => 3]],
        ];
        foreach ([[PickupReadyMailContent::german(), 'Bitte nennen Sie bei der Abholung Ihre Bestellnummer 10350.'], [PickupReadyMailContent::english(), 'Please quote your order number 10350 when collecting.']] as [$content, $sentence]) {
            foreach (['content_html', 'content_plain'] as $part) {
                $text = self::render($content[$part], $values);
                self::assertTrue(str_contains($text, $sentence), $part);
                self::assertFalse(str_contains($text, 'wir melden uns'), $part);
                self::assertTrue(str_contains($text, 'Musterweg 1'), $part);
                // Positionsnummer „Best.-Nr. - Pos.“ vorweg (sendungen.md 5.5)
                self::assertTrue(str_contains($text, '10350 - 1: 3 × Plakat A1'), $part);
            }
        }
    }

    public function testMailShowsOpeningHoursOnlyWhenSet(): void
    {
        $order = (new \ReflectionMethod(self::class, 'order'))->invoke(null, self::PICKUP);
        self::assertSame('Mo–Fr 9–16 Uhr', PickupReadySubscriber::flowEvent($order, [], Context::createDefaultContext(), 'vectura', 'Mo–Fr 9–16 Uhr')->getValues()['pickup']['hours']);
        self::assertNull(PickupReadySubscriber::flowEvent($order, [], Context::createDefaultContext())->getValues()['pickup']['hours']);

        $base = [
            'order' => ['orderNumber' => '10350', 'orderCustomer' => ['firstName' => 'Test', 'lastName' => 'Kunde', 'salutation' => null],
                'customFields' => ['ld_vectura_pickup' => self::PICKUP]],
            'positions' => [],
        ];
        foreach ([[PickupReadyMailContent::german(), 'Öffnungszeiten'], [PickupReadyMailContent::english(), 'Opening hours']] as [$content, $label]) {
            foreach (['content_html', 'content_plain'] as $part) {
                $with = self::render($content[$part], $base + ['pickup' => ['hours' => 'Mo–Fr 9–16 Uhr']]);
                self::assertTrue(str_contains($with, $label) && str_contains($with, 'Mo–Fr 9–16 Uhr'), $part);
                self::assertFalse(str_contains(self::render($content[$part], $base + ['pickup' => ['hours' => null]]), $label), $part);
                self::assertFalse(str_contains(self::render($content[$part], $base), $label), $part);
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
