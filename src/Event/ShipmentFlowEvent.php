<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Event;

use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\EventData\EntityType;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\MailAware;
use Shopware\Core\Framework\Event\OrderAware;
use Shopware\Core\Framework\Event\SalesChannelAware;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Flow-Ereignis je Sendungs-Schlüssel (`ld_vectura.shipment.shipped`, `ld_vectura.shipment.cancelled`) mit Bestellung,
 * damit Flows und Mails möglich sind. In Mails stehen zusätzlich die Werte `shipment` (Vertrags-Inhalt),
 * `trackingCodes`, `trackingUrls` und `carrierKey` bereit.
 */
class ShipmentFlowEvent extends Event implements FlowEventAware, OrderAware, MailAware, SalesChannelAware, ScalarValuesAware
{
    private string $name = ShipmentStatusEvent::SHIPPED;

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        string $name,
        private readonly OrderEntity $order,
        private readonly array $payload,
        private readonly Context $context,
    ) {
        $this->name = $name;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())->add(OrderAware::ORDER, new EntityType(OrderDefinition::class));
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getOrderId(): string
    {
        return $this->order->getId();
    }

    public function getOrder(): OrderEntity
    {
        return $this->order;
    }

    public function getSalesChannelId(): string
    {
        return $this->order->getSalesChannelId();
    }

    public function getMailStruct(): MailRecipientStruct
    {
        $customer = $this->order->getOrderCustomer();
        if ($customer === null) {
            return new MailRecipientStruct([]);
        }

        return new MailRecipientStruct([
            $customer->getEmail() => trim($customer->getFirstName() . ' ' . $customer->getLastName()),
        ]);
    }

    /**
     * @return array<string, scalar|array<mixed>|null>
     */
    public function getValues(): array
    {
        return [
            'shipment' => $this->payload,
            'trackingCodes' => $this->payload['trackingCodes'] ?? [],
            'trackingUrls' => $this->payload['trackingUrls'] ?? [],
            'carrierKey' => $this->payload['carrierKey'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }
}
