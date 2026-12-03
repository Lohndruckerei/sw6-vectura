<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Tariff;

use Lohndruckerei\Vectura\Core\Content\Tariff\Aggregate\FormatTier\FormatTierCollection;
use Lohndruckerei\Vectura\Core\Content\Zone\ZoneEntity;
use Shopware\Core\Checkout\Shipping\ShippingMethodEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class TariffEntity extends Entity
{
    use EntityIdTrait;

    protected string $name;

    protected string $zoneId;

    protected ?ZoneEntity $zone = null;

    protected string $shippingMethodId;

    protected ?ShippingMethodEntity $shippingMethod = null;

    protected float $basePrice = 0.0;

    protected ?float $perAdditionalSource = null;

    protected ?float $freeFrom = null;

    protected string $formatScope = TariffDefinition::SCOPE_ORDER;

    protected ?int $oversizeFromMm = null;

    protected ?float $oversizePrice = null;

    protected ?float $weightFromKg = null;

    protected ?float $weightBasePrice = null;

    protected ?float $perAdditionalPackage = null;

    protected ?float $packageMaxWeight = null;

    protected bool $active = true;

    protected ?string $notes = null;

    protected ?FormatTierCollection $formatTiers = null;

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getZoneId(): string
    {
        return $this->zoneId;
    }

    public function setZoneId(string $zoneId): void
    {
        $this->zoneId = $zoneId;
    }

    public function getZone(): ?ZoneEntity
    {
        return $this->zone;
    }

    public function setZone(ZoneEntity $zone): void
    {
        $this->zone = $zone;
    }

    public function getShippingMethodId(): string
    {
        return $this->shippingMethodId;
    }

    public function setShippingMethodId(string $shippingMethodId): void
    {
        $this->shippingMethodId = $shippingMethodId;
    }

    public function getShippingMethod(): ?ShippingMethodEntity
    {
        return $this->shippingMethod;
    }

    public function setShippingMethod(ShippingMethodEntity $shippingMethod): void
    {
        $this->shippingMethod = $shippingMethod;
    }

    public function getBasePrice(): float
    {
        return $this->basePrice;
    }

    public function setBasePrice(float $basePrice): void
    {
        $this->basePrice = $basePrice;
    }

    public function getPerAdditionalSource(): float
    {
        return $this->perAdditionalSource ?? 0.0;
    }

    public function setPerAdditionalSource(?float $perAdditionalSource): void
    {
        $this->perAdditionalSource = $perAdditionalSource;
    }

    public function getFreeFrom(): ?float
    {
        return $this->freeFrom;
    }

    public function setFreeFrom(?float $freeFrom): void
    {
        $this->freeFrom = $freeFrom;
    }

    public function getFormatScope(): string
    {
        return $this->formatScope;
    }

    public function setFormatScope(string $formatScope): void
    {
        $this->formatScope = $formatScope;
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

    public function getFormatTiers(): ?FormatTierCollection
    {
        return $this->formatTiers;
    }

    public function setFormatTiers(FormatTierCollection $formatTiers): void
    {
        $this->formatTiers = $formatTiers;
    }

    public function getOversizeFromMm(): ?int
    {
        return $this->oversizeFromMm;
    }

    public function setOversizeFromMm(?int $oversizeFromMm): void
    {
        $this->oversizeFromMm = $oversizeFromMm;
    }

    public function getOversizePrice(): ?float
    {
        return $this->oversizePrice;
    }

    public function setOversizePrice(?float $oversizePrice): void
    {
        $this->oversizePrice = $oversizePrice;
    }

    public function getWeightFromKg(): ?float
    {
        return $this->weightFromKg;
    }

    public function setWeightFromKg(?float $weightFromKg): void
    {
        $this->weightFromKg = $weightFromKg;
    }

    public function getWeightBasePrice(): ?float
    {
        return $this->weightBasePrice;
    }

    public function setWeightBasePrice(?float $weightBasePrice): void
    {
        $this->weightBasePrice = $weightBasePrice;
    }

    public function getPerAdditionalPackage(): ?float
    {
        return $this->perAdditionalPackage;
    }

    public function setPerAdditionalPackage(?float $perAdditionalPackage): void
    {
        $this->perAdditionalPackage = $perAdditionalPackage;
    }

    public function getPackageMaxWeight(): ?float
    {
        return $this->packageMaxWeight;
    }

    public function setPackageMaxWeight(?float $packageMaxWeight): void
    {
        $this->packageMaxWeight = $packageMaxWeight;
    }
}
