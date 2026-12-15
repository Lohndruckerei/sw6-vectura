<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Carrier;

use Lohndruckerei\Vectura\Core\Content\Source\SourceCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class CarrierEntity extends Entity
{
    use EntityIdTrait;

    protected string $code;

    protected string $name;

    protected ?string $trackingUrl = null;

    protected ?string $trackingPattern = null;

    protected ?string $adapter = null;

    public function getAdapter(): ?string
    {
        return $this->adapter;
    }

    public function setAdapter(?string $adapter): void
    {
        $this->adapter = $adapter;
    }

    /**
     * @var list<string>|null
     */
    protected ?array $mailSenders = null;

    protected string $color = 'c1';

    protected bool $active = true;

    protected ?string $notes = null;

    protected ?int $damageClaimDays = null;

    protected ?string $damageClaimUrl = null;

    protected ?SourceCollection $sources = null;

    public function getDamageClaimDays(): ?int
    {
        return $this->damageClaimDays;
    }

    public function setDamageClaimDays(?int $damageClaimDays): void
    {
        $this->damageClaimDays = $damageClaimDays;
    }

    public function getDamageClaimUrl(): ?string
    {
        return $this->damageClaimUrl;
    }

    public function setDamageClaimUrl(?string $damageClaimUrl): void
    {
        $this->damageClaimUrl = $damageClaimUrl;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): void
    {
        $this->code = $code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getTrackingUrl(): ?string
    {
        return $this->trackingUrl;
    }

    public function setTrackingUrl(?string $trackingUrl): void
    {
        $this->trackingUrl = $trackingUrl;
    }

    /**
     * Tracking-Link für eine Sendungsnummer, null ohne hinterlegte URL.
     */
    public function buildTrackingLink(string $trackingCode): ?string
    {
        if ($this->trackingUrl === null || $this->trackingUrl === '') {
            return null;
        }

        return str_replace('{code}', rawurlencode($trackingCode), $this->trackingUrl);
    }

    public function getTrackingPattern(): ?string
    {
        return $this->trackingPattern;
    }

    public function setTrackingPattern(?string $trackingPattern): void
    {
        $this->trackingPattern = $trackingPattern;
    }

    /**
     * @return list<string>
     */
    public function getMailSenders(): array
    {
        return $this->mailSenders ?? [];
    }

    /**
     * @param list<string>|null $mailSenders
     */
    public function setMailSenders(?array $mailSenders): void
    {
        $this->mailSenders = $mailSenders;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function setColor(string $color): void
    {
        $this->color = $color;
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

    public function getSources(): ?SourceCollection
    {
        return $this->sources;
    }

    public function setSources(SourceCollection $sources): void
    {
        $this->sources = $sources;
    }
}
