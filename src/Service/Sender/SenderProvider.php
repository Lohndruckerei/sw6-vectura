<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Sender;

use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Öffentlicher Dienst „Absender“ für andere Plugins (Vertrag docs/contract/sender.md, vec-26-1 a). Dienst-ID =
 * Klassenname. Eine Regel: `SenderResolver` (wie beim Bestellabschluss). Liest nur, prüft keine Rechte, wirft nicht.
 *
 * Rückgabe: alle `SenderResolver::FIELDS` (leer = null), `source` und `snapshot`; `null` ohne Absender.
 */
class SenderProvider
{
    private const CONFIG_DOMAIN = 'LdVectura.config.';

    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     */
    public function __construct(
        private readonly EntityRepository $orderRepository,
        private readonly SystemConfigService $systemConfig,
        private readonly SenderResolver $resolver,
    ) {
    }

    /**
     * Schnappschuss an der Bestellung, sonst die aktuelle Regel ihres Verkaufskanals; unbekannte Bestellung → null.
     *
     * @return array<string, string|bool|null>|null
     */
    public function forOrder(string $orderId, Context $context): ?array
    {
        $orderId = strtolower(trim($orderId));
        if (!Uuid::isValid($orderId)) {
            return null;
        }

        try {
            $order = $this->orderRepository->search(new Criteria([$orderId]), $context)->getEntities()->first();
        } catch (\Throwable) {
            return null;
        }
        if ($order === null) {
            return null;
        }

        $snapshot = ($order->getCustomFields() ?? [])[SenderResolver::CUSTOM_FIELD] ?? null;
        $sender = $this->resolver->fromSnapshot(\is_array($snapshot) ? $snapshot : null);
        if ($sender !== null) {
            return self::present($sender, true);
        }

        return $this->forSalesChannel($order->getSalesChannelId());
    }

    /**
     * Aktueller Standardabsender des Verkaufskanals (Shopware-Vererbung: Kanal, sonst global); `null` = nur global.
     *
     * @return array<string, string|bool|null>|null
     */
    public function forSalesChannel(?string $salesChannelId): ?array
    {
        $salesChannelId = $salesChannelId !== null ? strtolower(trim($salesChannelId)) : null;
        if ($salesChannelId === '' || ($salesChannelId !== null && !Uuid::isValid($salesChannelId))) {
            $salesChannelId = null;
        }

        $config = [];
        foreach ($this->systemConfig->getDomain(self::CONFIG_DOMAIN, $salesChannelId, true) as $key => $value) {
            $config[substr((string) $key, \strlen(self::CONFIG_DOMAIN))] = $value;
        }

        $sender = $this->resolver->resolve(null, $config);

        return $sender !== null ? self::present($sender, false) : null;
    }

    /**
     * @param array<string, string> $sender
     *
     * @return array<string, string|bool|null>
     */
    private static function present(array $sender, bool $snapshot): array
    {
        $result = [];
        foreach (SenderResolver::FIELDS as $field) {
            $result[$field] = $sender[$field] ?? null;
        }
        $result['source'] = $sender['source'] ?? 'default';
        $result['snapshot'] = $snapshot;

        return $result;
    }
}
