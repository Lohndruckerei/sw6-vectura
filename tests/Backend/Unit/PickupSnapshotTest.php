<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Migration\Migration1796428800PickupAndShipmentMail;
use Lohndruckerei\Vectura\Service\Cart\VecturaCartProcessor;
use Lohndruckerei\Vectura\Service\Pickup\PickupSnapshot;
use Lohndruckerei\Vectura\Service\Pickup\PickupSnapshotSubscriber;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\Order\CartConvertedEvent;
use Shopware\Core\Checkout\Cart\Order\OrderConversionContext;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Shipping\ShippingMethodEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Translation\AbstractTranslator;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Struct\Struct;
use Shopware\Core\System\SalesChannel\Context\LanguageInfo;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;
use Symfony\Component\Translation\MessageCatalogue;
use Symfony\Component\Translation\MessageCatalogueInterface;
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

    private const GERMAN = '0190a0b0c0d0e0f000000000000000de';

    private const CHANNEL = '0190a0b0c0d0e0f00000000000000006';

    private static function context(string $shippingMethodId, string $locale = 'de-DE'): SalesChannelContext
    {
        $method = new ShippingMethodEntity();
        $method->setId($shippingMethodId);
        $channel = new SalesChannelEntity();
        $channel->setId(self::CHANNEL);
        $context = (new \ReflectionClass(SalesChannelContext::class))->newInstanceWithoutConstructor();
        foreach ([
            'shippingMethod' => $method,
            'salesChannel' => $channel,
            'context' => new Context(new \Shopware\Core\Framework\Api\Context\SalesChannelApiSource(self::CHANNEL), [], Defaults::CURRENCY, [self::GERMAN, Defaults::LANGUAGE_SYSTEM]),
        ] as $name => $value) {
            (new \ReflectionProperty(SalesChannelContext::class, $name))->setValue($context, $value);
        }
        $context->setLanguageInfo(new LanguageInfo('Deutsch', $locale));

        return $context;
    }

    /**
     * Translator wie Shopwares: ohne Einstellung Englisch (System), nach injectSettings in der Sprache des Kanals.
     */
    private static function shopwareTranslator(): AbstractTranslator
    {
        return new class extends AbstractTranslator {
            private string $locale = 'en-GB';

            private ?string $snippetSetId = null;

            /** @var list<array{string, string, string}> */
            public array $injected = [];

            public bool $reset = false;

            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                $texts = [
                    'de-DE' => 'Abholung nach Fertigstellung, wir melden uns.',
                    'en-GB' => 'Pickup after completion, we will contact you.',
                ];

                return $id === PickupSnapshot::HINT_KEY ? ($texts[$locale ?? $this->locale] ?? $id) : $id;
            }

            public function injectSettings(string $salesChannelId, string $languageId, string $locale, Context $context): void
            {
                $this->injected[] = [$salesChannelId, $languageId, $locale];
                $this->locale = $locale;
                $this->snippetSetId = 'de-set';
            }

            public function resetInjection(): void
            {
                $this->reset = true;
                $this->locale = 'en-GB';
                $this->snippetSetId = null;
            }

            public function getSnippetSetId(?string $locale = null): ?string
            {
                return $this->snippetSetId;
            }

            public function presetSnippetSet(string $locale): void
            {
                $this->locale = $locale;
                $this->snippetSetId = 'request-set';
            }

            public function getLocale(): string
            {
                return $this->locale;
            }

            public function setLocale(string $locale): void
            {
                $this->locale = $locale;
            }

            public function getCatalogue(?string $locale = null): MessageCatalogueInterface
            {
                return new MessageCatalogue($locale ?? $this->locale);
            }

            public function getCatalogues(): array
            {
                return [];
            }

            public function getDecorated(): AbstractTranslator
            {
                return $this;
            }

            public function trace(string $key, \Closure $param)
            {
                return $param();
            }

            public function getTrace(string $key): array
            {
                return [];
            }
        };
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
}
