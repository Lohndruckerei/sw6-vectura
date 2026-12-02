<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Sender;

use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Hält den Absender jeder Bestellung fest (KONZEPT 7.1, Vertrag mit Partnerportal und LieferLotse):
 * nach dem Bestellabschluss steht in `order.customFields.ld_shipping_sender` immer der Absender – der Kundenabsender
 * aus dem Partnerportal (`source: customer`) oder der Standardabsender dieses Verkaufskanals (`source: default`).
 * Spätere Änderungen am Standardabsender ändern alte Bestellungen nicht.
 *
 * Niedrige Priorität, damit Subscriber anderer Plugins vorher laufen; das Partnerportal schreibt schon beim
 * CartConvertedEvent. Ist kein Standardabsender gepflegt, bleibt das Feld leer (nie die Lohndruckerei als Rückfall).
 */
class SenderSnapshotSubscriber implements EventSubscriberInterface
{
    private const CONFIG_DOMAIN = 'LdVectura.config.';

    public function __construct(
        private readonly EntityRepository $orderRepository,
        private readonly SystemConfigService $systemConfig,
        private readonly SenderResolver $resolver,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [CheckoutOrderPlacedEvent::class => ['onOrderPlaced', -100]];
    }

    public function onOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        $order = $event->getOrder();
        $customFields = $order->getCustomFields() ?? [];
        $existing = $customFields[SenderResolver::CUSTOM_FIELD] ?? null;

        $config = [];
        foreach ($this->systemConfig->getDomain(self::CONFIG_DOMAIN, $event->getSalesChannelId(), true) as $key => $value) {
            $config[substr((string) $key, \strlen(self::CONFIG_DOMAIN))] = $value;
        }

        $sender = $this->resolver->resolve(\is_array($existing) ? $existing : null, $config);
        if ($sender === null || $sender === $existing) {
            return;
        }

        $event->getContext()->scope(Context::SYSTEM_SCOPE, function (Context $context) use ($order, $sender): void {
            // Custom-Fields werden zusammengeführt, andere Schlüssel (z. B. ld_partnerportal_*) bleiben
            $this->orderRepository->update([[
                'id' => $order->getId(),
                'customFields' => [SenderResolver::CUSTOM_FIELD => $sender],
            ]], $context);
        });

        $order->setCustomFields([SenderResolver::CUSTOM_FIELD => $sender] + $customFields);
    }
}
