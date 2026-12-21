<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Migration\Migration1796428800PickupAndShipmentMail;
use Lohndruckerei\Vectura\Service\Cart\VecturaCartProcessor;
use Lohndruckerei\Vectura\Service\Pickup\PickupSnapshot;
use Lohndruckerei\Vectura\Service\Pickup\PickupSnapshotSubscriber;
use Lohndruckerei\Vectura\Tests\Backend\Fake\FakeSalesChannelContext;
use Lohndruckerei\Vectura\Tests\Backend\Fake\FakeShopwareTranslator;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Order\CartConvertedEvent;
use Shopware\Core\Checkout\Cart\Order\OrderConversionContext;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Struct\Struct;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Abholung an der Bestellung (`order.customFields.ld_vectura_pickup`) und Page-Extension `lvPickup`.
 */
final class PickupSnapshotTest extends TestCase
{
    private const ADDRESS = "Lohndruckerei – Produktion\nMusterstraße 1\n12345 Musterstadt";

    private const OTHER_METHOD = '0190a0b0c0d0e0f000000000000000aa';

    private static function translator(string $text = 'Abholung nach Fertigstellung, wir melden uns.'): TranslatorInterface
    {
        return new class($text) implements TranslatorInterface {
            public function __construct(private readonly string $text)
            {
            }

            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $id === PickupSnapshot::HINT_KEY ? $this->text : $id;
            }

            public function getLocale(): string
            {
                return 'de-DE';
            }
        };
    }

    private static function cart(?string $address): Cart
    {
        $cart = new Cart('lv-test');
        $cart->addArrayExtension(VecturaCartProcessor::PICKUP_EXTENSION, ['allowed' => true, 'reason' => null, 'address' => $address]);

        return $cart;
    }

    private const GERMAN = FakeSalesChannelContext::GERMAN;

    private const CHANNEL = FakeSalesChannelContext::CHANNEL;

    private static function context(string $shippingMethodId, string $locale = 'de-DE'): SalesChannelContext
    {
        return FakeSalesChannelContext::create($shippingMethodId, $locale);
    }

    private static function shopwareTranslator(): FakeShopwareTranslator
    {
        return new FakeShopwareTranslator([PickupSnapshot::HINT_KEY => [
            'de-DE' => 'Abholung nach Fertigstellung, wir melden uns.',
            'en-GB' => 'Pickup after completion, we will contact you.',
        ]]);
    }

    public function testHintInChannelLanguage(): void
    {
        $translator = self::shopwareTranslator();
        $subscriber = new PickupSnapshotSubscriber($translator);

        // Store-API: Kanal Deutsch, Translator ohne Einstellung Englisch → deutscher Hinweis
        $snapshot = $subscriber->fromCart(self::cart(self::ADDRESS), self::context(Migration1796428800PickupAndShipmentMail::shippingMethodId()));
        self::assertSame('Abholung nach Fertigstellung, wir melden uns.', $snapshot['hint'] ?? null);
        self::assertSame([[self::CHANNEL, self::GERMAN, 'de-DE']], $translator->injected);
        // danach wieder zurückgestellt
        self::assertTrue($translator->reset);
        self::assertSame('en-GB', $translator->getLocale());

        // Translator hat im selben Aufruf schon übersetzt (Snippet-Set der Systemsprache Englisch): trotzdem Deutsch
        $translator = self::shopwareTranslator();
        $translator->presetSnippetSet('en-GB');
        $snapshot = (new PickupSnapshotSubscriber($translator))->fromCart(self::cart(self::ADDRESS), self::context(Migration1796428800PickupAndShipmentMail::shippingMethodId()));
        self::assertSame('Abholung nach Fertigstellung, wir melden uns.', $snapshot['hint'] ?? null);
        self::assertSame([[self::CHANNEL, self::GERMAN, 'de-DE']], $translator->injected);
        self::assertTrue($translator->reset);

        // Kanal Englisch bleibt Englisch
        $translator = self::shopwareTranslator();
        $snapshot = (new PickupSnapshotSubscriber($translator))->fromCart(self::cart(self::ADDRESS), self::context(Migration1796428800PickupAndShipmentMail::shippingMethodId(), 'en-GB'));
        self::assertSame('Pickup after completion, we will contact you.', $snapshot['hint'] ?? null);
    }

    public function testSnapshotOnlyForPickup(): void
    {
        $pickup = Migration1796428800PickupAndShipmentMail::shippingMethodId();
        $snapshot = PickupSnapshot::fromCart($pickup, ['address' => "  Musterstraße 1\r\n12345 Musterstadt \n"], 'Hinweis');

        self::assertSame([
            'schema' => 1,
            'address' => "Musterstraße 1\n12345 Musterstadt",
            'hint' => 'Hinweis',
            'hintKey' => 'ldVectura.cart.pickupHint',
            'date' => null,
        ], $snapshot);
        self::assertNull(PickupSnapshot::fromCart(self::OTHER_METHOD, ['address' => self::ADDRESS], 'Hinweis'));
        self::assertNull(PickupSnapshot::fromCart(null, ['address' => self::ADDRESS], 'Hinweis'));
    }

    public function testEmptyAddressAndUntranslatedHint(): void
    {
        $snapshot = PickupSnapshot::fromCart(Migration1796428800PickupAndShipmentMail::shippingMethodId(), ['address' => '  '], PickupSnapshot::HINT_KEY);

        self::assertTrue(\is_array($snapshot) && \array_key_exists('address', $snapshot) && \array_key_exists('hint', $snapshot));
        self::assertNull($snapshot['address']);
        self::assertNull($snapshot['hint']);
        self::assertSame(PickupSnapshot::HINT_KEY, $snapshot['hintKey']);
    }

    public function testCustomFieldsKeepOtherKeys(): void
    {
        $converted = ['orderNumber' => '10400', 'customFields' => ['ld_partnerportal_reference' => 'PO-7']];
        $snapshot = ['schema' => 1, 'address' => self::ADDRESS, 'hint' => null, 'hintKey' => PickupSnapshot::HINT_KEY, 'date' => null];

        $result = PickupSnapshot::intoConvertedCart($converted, $snapshot);

        self::assertSame('PO-7', $result['customFields']['ld_partnerportal_reference']);
        self::assertSame($snapshot, $result['customFields'][PickupSnapshot::CUSTOM_FIELD]);
        self::assertSame($converted, PickupSnapshot::intoConvertedCart($converted, null));
        self::assertSame($snapshot, PickupSnapshot::fromCustomFields($result['customFields']));
        self::assertNull(PickupSnapshot::fromCustomFields(['ld_vectura_pickup' => ['schema' => 2]]));
        self::assertNull(PickupSnapshot::fromCustomFields(null));
    }

    public function testCartConvertedWritesCustomField(): void
    {
        $subscriber = new PickupSnapshotSubscriber(self::translator());
        $converted = ['customFields' => ['ld_shipping_sender' => ['source' => 'default']]];

        $event = new CartConvertedEvent(self::cart(self::ADDRESS), $converted, self::context(Migration1796428800PickupAndShipmentMail::shippingMethodId()), new OrderConversionContext());
        $subscriber->onCartConverted($event);
        $fields = $event->getConvertedCart()['customFields'];

        self::assertSame(['source' => 'default'], $fields['ld_shipping_sender']);
        self::assertSame(self::ADDRESS, $fields['ld_vectura_pickup']['address']);
        self::assertSame('Abholung nach Fertigstellung, wir melden uns.', $fields['ld_vectura_pickup']['hint']);
        self::assertNull($fields['ld_vectura_pickup']['date']);

        // andere Versandart: kein Feld
        $event = new CartConvertedEvent(self::cart(self::ADDRESS), $converted, self::context(self::OTHER_METHOD), new OrderConversionContext());
        $subscriber->onCartConverted($event);
        self::assertSame($converted, $event->getConvertedCart());
    }

    public function testFinishPageReadsOrder(): void
    {
        $subscriber = new PickupSnapshotSubscriber(self::translator());
        $snapshot = ['schema' => 1, 'address' => self::ADDRESS, 'hint' => 'Hinweis', 'hintKey' => PickupSnapshot::HINT_KEY, 'date' => null];

        $order = new OrderEntity();
        $order->setCustomFields([PickupSnapshot::CUSTOM_FIELD => $snapshot]);
        $page = self::page($order);
        $subscriber->onFinishPageLoaded(self::event($page));
        self::assertSame($snapshot, $page->getExtension(PickupSnapshot::PAGE_EXTENSION)?->all());

        $other = new OrderEntity();
        $other->setCustomFields(['ld_shipping_sender' => ['source' => 'default']]);
        $page = self::page($other);
        $subscriber->onFinishPageLoaded(self::event($page));
        self::assertFalse($page->hasExtension(PickupSnapshot::PAGE_EXTENSION));
    }

    public function testConfirmPageReadsCart(): void
    {
        $subscriber = new PickupSnapshotSubscriber(self::translator());
        $page = self::page(null, self::cart(self::ADDRESS));
        $subscriber->onConfirmPageLoaded(self::event($page, self::context(Migration1796428800PickupAndShipmentMail::shippingMethodId())));
        self::assertSame(self::ADDRESS, $page->getExtension(PickupSnapshot::PAGE_EXTENSION)?->get('address'));

        $page = self::page(null, self::cart(self::ADDRESS));
        $subscriber->onConfirmPageLoaded(self::event($page, self::context(self::OTHER_METHOD)));
        self::assertFalse($page->hasExtension(PickupSnapshot::PAGE_EXTENSION));
    }

    private static function page(?OrderEntity $order, ?Cart $cart = null): Struct
    {
        return new class($order, $cart) extends Struct {
            public function __construct(private readonly ?OrderEntity $order, private readonly ?Cart $cart)
            {
            }

            public function getOrder(): ?OrderEntity
            {
                return $this->order;
            }

            public function getCart(): ?Cart
            {
                return $this->cart;
            }
        };
    }

    private static function event(Struct $page, ?SalesChannelContext $context = null): object
    {
        return new class($page, $context) {
            public function __construct(private readonly Struct $page, private readonly ?SalesChannelContext $context)
            {
            }

            public function getPage(): Struct
            {
                return $this->page;
            }

            public function getSalesChannelContext(): ?SalesChannelContext
            {
                return $this->context;
            }
        };
    }

    private static function item(string $id, mixed $date, bool $good = true): LineItem
    {
        $item = new LineItem($id, $good ? LineItem::PRODUCT_LINE_ITEM_TYPE : 'lv-surcharge');
        $item->setGood($good);
        if ($date !== null) {
            $item->setPayloadValue('ldDeliveryDate', $date);
        }

        return $item;
    }

    public function testLatestDeliveryDateOfGoods(): void
    {
        self::assertSame('2026-12-14', PickupSnapshot::latestDeliveryDate([
            self::item('a', '2026-12-10'),
            self::item('b', '2026-12-14'),
            self::item('c', null),
            self::item('d', '2026-12-31', false),
            self::item('e', '2026-02-30'),
            self::item('f', '14.12.2026'),
            self::item('g', 20261220),
        ]), 'Waren mit gültigem Termin, Zuschlag zählt nicht');
        self::assertNull(PickupSnapshot::latestDeliveryDate([self::item('a', null), self::item('d', '2026-12-31', false)]));
        self::assertNull(PickupSnapshot::latestDeliveryDate([]));
    }

    public function testCartConvertedWritesLatestDate(): void
    {
        $cart = self::cart(self::ADDRESS);
        $cart->add(self::item('a', '2026-12-10'));
        $cart->add(self::item('b', '2026-12-14'));
        $event = new CartConvertedEvent($cart, [], self::context(Migration1796428800PickupAndShipmentMail::shippingMethodId()), new OrderConversionContext());

        (new PickupSnapshotSubscriber(self::translator()))->onCartConverted($event);

        self::assertSame('2026-12-14', $event->getConvertedCart()['customFields']['ld_vectura_pickup']['date']);
        self::assertSame(1, $event->getConvertedCart()['customFields']['ld_vectura_pickup']['schema']);
    }

    public function testHoursOnlyWhenSet(): void
    {
        $id = \Lohndruckerei\Vectura\Migration\Migration1796428800PickupAndShipmentMail::shippingMethodId();
        $with = PickupSnapshot::fromCart($id, ['address' => 'Musterweg 1', 'hours' => ' Mo–Fr 9–16 Uhr '], null);
        $without = PickupSnapshot::fromCart($id, ['address' => 'Musterweg 1', 'hours' => null], null);

        self::assertSame('Mo–Fr 9–16 Uhr', $with['hours']);
        self::assertFalse(array_key_exists('hours', $without));
    }
}
