<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Source;

use Lohndruckerei\Vectura\Core\Content\Calendar\CalendarEntity;
use Lohndruckerei\Vectura\Core\Content\Carrier\CarrierCollection;
use Lohndruckerei\Vectura\Core\Content\ProductionProfile\ProductionProfileCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class SourceEntity extends Entity
{
    use EntityIdTrait;

    protected string $name;

    protected string $type = SourceDefinition::TYPE_INTERNAL;

    protected ?string $supplierId = null;

    protected bool $isDefault = false;

    protected ?string $cutoff = null;

    protected ?string $pickupAddress = null;

    /**
     * @var array<string, array{min?: int, max?: int}>|null
     */
    protected ?array $transitDays = null;

    protected bool $active = true;

    protected ?string $notes = null;

    protected ?CarrierCollection $carriers = null;

    protected ?string $calendarId = null;

    protected ?CalendarEntity $calendar = null;

    protected ?ProductionProfileCollection $productionProfiles = null;

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function getSupplierId(): ?string
    {
        return $this->supplierId;
    }

    public function setSupplierId(?string $supplierId): void
    {
        $this->supplierId = $supplierId;
    }

    public function isDefault(): bool
    {
        return $this->isDefault;
    }

    public function getIsDefault(): bool
    {
        return $this->isDefault;
    }

    public function setIsDefault(bool $isDefault): void
    {
        $this->isDefault = $isDefault;
    }

    public function getCutoff(): ?string
    {
        return $this->cutoff;
    }

    public function setCutoff(?string $cutoff): void
    {
        $this->cutoff = $cutoff;
    }

    public function getPickupAddress(): ?string
    {
        return $this->pickupAddress;
    }

    public function setPickupAddress(?string $pickupAddress): void
    {
        $this->pickupAddress = $pickupAddress;
    }

    /**
     * @return array<string, array{min?: int, max?: int}>
     */
    public function getTransitDays(): array
    {
        return $this->transitDays ?? [];
    }

    /**
     * @param array<string, array{min?: int, max?: int}>|null $transitDays
     */
    public function setTransitDays(?array $transitDays): void
    {
        $this->transitDays = $transitDays;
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

    public function getCarriers(): ?CarrierCollection
    {
        return $this->carriers;
    }

    public function setCarriers(CarrierCollection $carriers): void
    {
        $this->carriers = $carriers;
    }

    public function getCalendarId(): ?string
    {
        return $this->calendarId;
    }

    public function setCalendarId(?string $calendarId): void
    {
        $this->calendarId = $calendarId;
    }

    public function getCalendar(): ?CalendarEntity
    {
        return $this->calendar;
    }

    public function setCalendar(?CalendarEntity $calendar): void
    {
        $this->calendar = $calendar;
    }

    public function getProductionProfiles(): ?ProductionProfileCollection
    {
        return $this->productionProfiles;
    }

    public function setProductionProfiles(ProductionProfileCollection $productionProfiles): void
    {
        $this->productionProfiles = $productionProfiles;
    }
}
