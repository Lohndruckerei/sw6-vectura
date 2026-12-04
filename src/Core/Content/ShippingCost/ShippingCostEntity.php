<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\ShippingCost;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ShippingCostEntity extends Entity
{
    use EntityIdTrait;

    protected ?string $orderId = null;

    protected ?string $externalReference = null;

    protected ?string $shipmentId = null;

    protected ?string $supplierKey = null;

    protected ?string $sourceKey = null;

    protected string $costType;

    protected float $amount;

    protected string $origin;

    protected int $rank;

    protected ?\DateTimeInterface $orderDate = null;

    /** @var array<string, mixed>|null */
    protected ?array $cause = null;

    protected ?string $document = null;

    public function getOrderId(): ?string
    {
        return $this->orderId;
    }

    public function setOrderId(?string $orderId): void
    {
        $this->orderId = $orderId;
    }

    public function getExternalReference(): ?string
    {
        return $this->externalReference;
    }

    public function setExternalReference(?string $externalReference): void
    {
        $this->externalReference = $externalReference;
    }

    public function getShipmentId(): ?string
    {
        return $this->shipmentId;
    }

    public function setShipmentId(?string $shipmentId): void
    {
        $this->shipmentId = $shipmentId;
    }

    public function getSupplierKey(): ?string
    {
        return $this->supplierKey;
    }

    public function setSupplierKey(?string $supplierKey): void
    {
        $this->supplierKey = $supplierKey;
    }

    public function getSourceKey(): ?string
    {
        return $this->sourceKey;
    }

    public function setSourceKey(?string $sourceKey): void
    {
        $this->sourceKey = $sourceKey;
    }

    public function getCostType(): string
    {
        return $this->costType;
    }

    public function setCostType(string $costType): void
    {
        $this->costType = $costType;
    }

    public function getAmount(): float
    {
        return $this->amount;
    }

    public function setAmount(float $amount): void
    {
        $this->amount = $amount;
    }

    public function getOrigin(): string
    {
        return $this->origin;
    }

    public function setOrigin(string $origin): void
    {
        $this->origin = $origin;
    }

    public function getRank(): int
    {
        return $this->rank;
    }

    public function setRank(int $rank): void
    {
        $this->rank = $rank;
    }

    public function getOrderDate(): ?\DateTimeInterface
    {
        return $this->orderDate;
    }

    public function setOrderDate(?\DateTimeInterface $orderDate): void
    {
        $this->orderDate = $orderDate;
    }

    /** @return array<string, mixed>|null */
    public function getCause(): ?array
    {
        return $this->cause;
    }

    /** @param array<string, mixed>|null $cause */
    public function setCause(?array $cause): void
    {
        $this->cause = $cause;
    }

    public function getDocument(): ?string
    {
        return $this->document;
    }

    public function setDocument(?string $document): void
    {
        $this->document = $document;
    }
}
