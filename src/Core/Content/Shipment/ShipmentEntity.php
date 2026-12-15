<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Shipment;

use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ShipmentEntity extends Entity
{
    use EntityIdTrait;

    protected string $orderId;

    protected string $orderVersionId;

    protected ?string $orderDeliveryId = null;

    protected string $groupKey;

    protected ?string $sourceKey = null;

    protected string $origin;

    protected ?string $externalId = null;

    protected string $status;

    protected array $lineItems = [];

    protected ?string $carrierKey = null;

    protected ?string $carrierName = null;

    protected ?string $complaintId = null;

    protected ?string $complaintNumber = null;

    protected ?array $trackingCodes = [];

    protected \DateTimeInterface $shippedAt;

    protected string $shippedEventId;

    protected ?\DateTimeInterface $cancelledAt = null;

    protected ?string $cancelledEventId = null;

    protected ?string $reasonCode = null;

    protected ?string $reason = null;

    protected ?bool $customerActionRequired = null;

    protected ?array $actor = null;

    protected ?array $cancelActor = null;

    protected ?OrderEntity $order = null;

    protected ?string $trackingStatus = null;

    /** @var list<array<string, mixed>>|null */
    protected ?array $trackingEvents = null;

    protected ?\DateTimeInterface $trackingNextAt = null;

    protected ?string $labelReference = null;

    protected ?string $labelMediaId = null;

    public function getTrackingStatus(): ?string
    {
        return $this->trackingStatus;
    }

    public function setTrackingStatus(?string $trackingStatus): void
    {
        $this->trackingStatus = $trackingStatus;
    }

    /** @return list<array<string, mixed>> */
    public function getTrackingEvents(): array
    {
        return array_values($this->trackingEvents ?? []);
    }

    /** @param list<array<string, mixed>>|null $trackingEvents */
    public function setTrackingEvents(?array $trackingEvents): void
    {
        $this->trackingEvents = $trackingEvents;
    }

    public function getTrackingNextAt(): ?\DateTimeInterface
    {
        return $this->trackingNextAt;
    }

    public function setTrackingNextAt(?\DateTimeInterface $trackingNextAt): void
    {
        $this->trackingNextAt = $trackingNextAt;
    }

    public function getLabelReference(): ?string
    {
        return $this->labelReference;
    }

    public function setLabelReference(?string $labelReference): void
    {
        $this->labelReference = $labelReference;
    }

    public function getLabelMediaId(): ?string
    {
        return $this->labelMediaId;
    }

    public function setLabelMediaId(?string $labelMediaId): void
    {
        $this->labelMediaId = $labelMediaId;
    }

    public function getComplaintId(): ?string
    {
        return $this->complaintId;
    }

    public function setComplaintId(?string $complaintId): void
    {
        $this->complaintId = $complaintId;
    }

    public function getComplaintNumber(): ?string
    {
        return $this->complaintNumber;
    }

    public function setComplaintNumber(?string $complaintNumber): void
    {
        $this->complaintNumber = $complaintNumber;
    }

    public function getOrderId(): string
    {
        return $this->orderId;
    }

    public function setOrderId(string $orderId): void
    {
        $this->orderId = $orderId;
    }

    public function getOrderVersionId(): string
    {
        return $this->orderVersionId;
    }

    public function setOrderVersionId(string $orderVersionId): void
    {
        $this->orderVersionId = $orderVersionId;
    }

    public function getOrderDeliveryId(): ?string
    {
        return $this->orderDeliveryId;
    }

    public function setOrderDeliveryId(?string $orderDeliveryId): void
    {
        $this->orderDeliveryId = $orderDeliveryId;
    }

    public function getGroupKey(): string
    {
        return $this->groupKey;
    }

    public function setGroupKey(string $groupKey): void
    {
        $this->groupKey = $groupKey;
    }

    public function getSourceKey(): ?string
    {
        return $this->sourceKey;
    }

    public function setSourceKey(?string $sourceKey): void
    {
        $this->sourceKey = $sourceKey;
    }

    public function getOrigin(): string
    {
        return $this->origin;
    }

    public function setOrigin(string $origin): void
    {
        $this->origin = $origin;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function setExternalId(?string $externalId): void
    {
        $this->externalId = $externalId;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function getLineItems(): array
    {
        return $this->lineItems;
    }

    public function setLineItems(array $lineItems): void
    {
        $this->lineItems = $lineItems;
    }

    public function getCarrierKey(): ?string
    {
        return $this->carrierKey;
    }

    public function setCarrierKey(?string $carrierKey): void
    {
        $this->carrierKey = $carrierKey;
    }

    public function getCarrierName(): ?string
    {
        return $this->carrierName;
    }

    public function setCarrierName(?string $carrierName): void
    {
        $this->carrierName = $carrierName;
    }

    public function getTrackingCodes(): ?array
    {
        return $this->trackingCodes;
    }

    public function setTrackingCodes(?array $trackingCodes): void
    {
        $this->trackingCodes = $trackingCodes;
    }

    public function getShippedAt(): \DateTimeInterface
    {
        return $this->shippedAt;
    }

    public function setShippedAt(\DateTimeInterface $shippedAt): void
    {
        $this->shippedAt = $shippedAt;
    }

    public function getShippedEventId(): string
    {
        return $this->shippedEventId;
    }

    public function setShippedEventId(string $shippedEventId): void
    {
        $this->shippedEventId = $shippedEventId;
    }

    public function getCancelledAt(): ?\DateTimeInterface
    {
        return $this->cancelledAt;
    }

    public function setCancelledAt(?\DateTimeInterface $cancelledAt): void
    {
        $this->cancelledAt = $cancelledAt;
    }

    public function getCancelledEventId(): ?string
    {
        return $this->cancelledEventId;
    }

    public function setCancelledEventId(?string $cancelledEventId): void
    {
        $this->cancelledEventId = $cancelledEventId;
    }

    public function getReasonCode(): ?string
    {
        return $this->reasonCode;
    }

    public function setReasonCode(?string $reasonCode): void
    {
        $this->reasonCode = $reasonCode;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function setReason(?string $reason): void
    {
        $this->reason = $reason;
    }

    public function getCustomerActionRequired(): ?bool
    {
        return $this->customerActionRequired;
    }

    public function setCustomerActionRequired(?bool $customerActionRequired): void
    {
        $this->customerActionRequired = $customerActionRequired;
    }

    public function getActor(): ?array
    {
        return $this->actor;
    }

    public function setActor(?array $actor): void
    {
        $this->actor = $actor;
    }

    public function getCancelActor(): ?array
    {
        return $this->cancelActor;
    }

    public function setCancelActor(?array $cancelActor): void
    {
        $this->cancelActor = $cancelActor;
    }

    public function getOrder(): ?OrderEntity
    {
        return $this->order;
    }

    public function setOrder(?OrderEntity $order): void
    {
        $this->order = $order;
    }
}
