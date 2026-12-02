<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Tariff\Aggregate\FormatTier;

use Lohndruckerei\Vectura\Core\Content\Tariff\TariffEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class FormatTierEntity extends Entity
{
    use EntityIdTrait;

    protected string $tariffId;

    protected ?TariffEntity $tariff = null;

    protected int $fromMm = 0;

    protected float $price = 0.0;

    protected ?string $label = null;

    public function getTariffId(): string
    {
        return $this->tariffId;
    }

    public function setTariffId(string $tariffId): void
    {
        $this->tariffId = $tariffId;
    }

    public function getTariff(): ?TariffEntity
    {
        return $this->tariff;
    }

    public function setTariff(TariffEntity $tariff): void
    {
        $this->tariff = $tariff;
    }

    public function getFromMm(): int
    {
        return $this->fromMm;
    }

    public function setFromMm(int $fromMm): void
    {
        $this->fromMm = $fromMm;
    }

    public function getPrice(): float
    {
        return $this->price;
    }

    public function setPrice(float $price): void
    {
        $this->price = $price;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(?string $label): void
    {
        $this->label = $label;
    }
}
