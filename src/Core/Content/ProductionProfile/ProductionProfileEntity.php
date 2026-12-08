<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\ProductionProfile;

use Lohndruckerei\Vectura\Core\Content\Source\SourceEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ProductionProfileEntity extends Entity
{
    use EntityIdTrait;

    protected string $sourceId;

    protected string $key;

    protected string $name;

    protected float $productionDays;

    protected ?string $cutoff = null;

    protected ?string $dispatchCutoff = null;

    protected ?string $serviceCode = null;

    protected ?array $deliveryKeys = null;

    protected ?array $limits = null;

    protected int $position = 0;

    protected bool $active = true;

    protected ?string $notes = null;

    protected ?SourceEntity $source = null;

    public function getSourceId(): string
    {
        return $this->sourceId;
    }

    public function setSourceId(string $sourceId): void
    {
        $this->sourceId = $sourceId;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function setKey(string $key): void
    {
        $this->key = $key;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getProductionDays(): float
    {
        return $this->productionDays;
    }

    public function setProductionDays(float $productionDays): void
    {
        $this->productionDays = $productionDays;
    }

    public function getCutoff(): ?string
    {
        return $this->cutoff;
    }

    public function setCutoff(?string $cutoff): void
    {
        $this->cutoff = $cutoff;
    }

    public function getDispatchCutoff(): ?string
    {
        return $this->dispatchCutoff;
    }

    public function setDispatchCutoff(?string $dispatchCutoff): void
    {
        $this->dispatchCutoff = $dispatchCutoff;
    }

    public function getServiceCode(): ?string
    {
        return $this->serviceCode;
    }

    public function setServiceCode(?string $serviceCode): void
    {
        $this->serviceCode = $serviceCode;
    }

    public function getDeliveryKeys(): ?array
    {
        return $this->deliveryKeys;
    }

    public function setDeliveryKeys(?array $deliveryKeys): void
    {
        $this->deliveryKeys = $deliveryKeys;
    }

    public function getLimits(): ?array
    {
        return $this->limits;
    }

    public function setLimits(?array $limits): void
    {
        $this->limits = $limits;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): void
    {
        $this->notes = $notes;
    }

    public function getSource(): ?SourceEntity
    {
        return $this->source;
    }

    public function setSource(SourceEntity $source): void
    {
        $this->source = $source;
    }
}
