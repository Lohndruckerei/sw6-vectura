<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Pickup;

use Lohndruckerei\Vectura\Service\Cart\VecturaCartProcessor;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\Order\CartConvertedEvent;
use Shopware\Core\Framework\Adapter\Translation\AbstractTranslator;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\Framework\Struct\Struct;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Abholung an der Bestellung und auf den Checkout-Seiten (PickupSnapshot, Vertrag docs/contract/README.md):
 * - beim Umwandeln des Warenkorbs in die Bestellung (CartConvertedEvent) `order.customFields.ld_vectura_pickup`,
 *   nur bei der Versandart „Abholung“. So steht der Wert schon beim Anlegen in der Bestellung und damit auch in der
 *   Bestellbestätigung (Flow `checkout.order.placed`), ohne eigene Mail;
 * - Page-Extension `lvPickup` auf „Bestellung abschließen“ (aus dem Warenkorb) und „Vielen Dank“ (aus der Bestellung).
 *
 * Der Hinweis wird in der Sprache des Verkaufskanal-Kontexts übersetzt: Bei Store-API-Aufrufen stellt Shopware den
 * Translator nicht auf die Kundensprache, deshalb wird er dafür kurz eingestellt (wie Shopwares MailService).
 *
 * Storefront-Ereignisse als Klassennamen-Zeichenketten: Vectura hängt nur von shopware/core ab; ohne Storefront
 * werden sie nie ausgelöst.
 */
class PickupSnapshotSubscriber implements EventSubscriberInterface
{
    private const CONFIRM_PAGE_LOADED = 'Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent';

    private const FINISH_PAGE_LOADED = 'Shopware\Storefront\Page\Checkout\Finish\CheckoutFinishPageLoadedEvent';

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CartConvertedEvent::class => 'onCartConverted',
            self::CONFIRM_PAGE_LOADED => 'onConfirmPageLoaded',
            self::FINISH_PAGE_LOADED => 'onFinishPageLoaded',
        ];
    }

    public function onCartConverted(CartConvertedEvent $event): void
    {
        $snapshot = $this->fromCart($event->getCart(), $event->getSalesChannelContext());
        if ($snapshot !== null) {
            $event->setConvertedCart(PickupSnapshot::intoConvertedCart($event->getConvertedCart(), $snapshot));
        }
    }

    /**
     * @param object $event CheckoutConfirmPageLoadedEvent
     */
    public function onConfirmPageLoaded(object $event): void
    {
        $page = $event->getPage();
        $snapshot = $this->fromCart($page->getCart(), $event->getSalesChannelContext());
        if ($snapshot !== null) {
            $page->addArrayExtension(PickupSnapshot::PAGE_EXTENSION, $snapshot);
        }
    }

    /**
     * @param object $event CheckoutFinishPageLoadedEvent
     */
    public function onFinishPageLoaded(object $event): void
    {
        $page = $event->getPage();
        $snapshot = PickupSnapshot::fromCustomFields($page->getOrder()->getCustomFields());
        if ($snapshot !== null) {
            $page->addArrayExtension(PickupSnapshot::PAGE_EXTENSION, $snapshot);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fromCart(Cart $cart, SalesChannelContext $context): ?array
    {
        $shippingMethodId = $cart->getDeliveries()->first()?->getShippingMethod()->getId() ?? $context->getShippingMethod()->getId();
        if (!PickupSnapshot::isPickupMethod($shippingMethodId)) {
            return null;
        }

        return PickupSnapshot::fromCart(
            $shippingMethodId,
            self::extension($cart->getExtension(VecturaCartProcessor::PICKUP_EXTENSION)),
            $this->hint($context),
        );
    }

    /**
     * Hinweis in der Sprache des Kontexts. Der Translator wird immer kurz auf sie gestellt: Nach der ersten Übersetzung
     * im selben Aufruf (z. B. Verpackungszuschlag im Cart-Processor) hat er schon ein Snippet-Set, bei der Store-API das
     * der Systemsprache. In der Storefront ist die Kontextsprache ohnehin die der Anfrage.
     */
    private function hint(SalesChannelContext $context): string
    {
        $translator = $this->translator;
        if (!$translator instanceof AbstractTranslator) {
            return $translator->trans(PickupSnapshot::HINT_KEY);
        }

        try {
            $translator->injectSettings(
                $context->getSalesChannelId(),
                $context->getLanguageId(),
                $context->getLanguageInfo()->localeCode,
                $context->getContext(),
            );

            return $translator->trans(PickupSnapshot::HINT_KEY);
        } finally {
            $translator->resetInjection();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function extension(?Struct $extension): array
    {
        return $extension instanceof ArrayStruct ? $extension->all() : [];
    }
}
