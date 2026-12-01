<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Zone;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;
use Shopware\Core\System\Country\CountryCollection;

class ZoneEntity extends Entity
{
    use EntityIdTrait;

    protected string $name;

    protected int $priority = 10;

    /**
     * @var list<string>|null
     */
    protected ?array $zipPatterns = null;

    protected bool $active = true;

    protected ?string $notes = null;

    protected ?CountryCollection $countries = null;

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function setPriority(int $priority): void
    {
        $this->priority = $priority;
    }

    /**
     * @return list<string>
     */
    public function getZipPatterns(): array
    {
        return $this->zipPatterns ?? [];
    }

    /**
     * @param list<string>|null $zipPatterns
     */
    public function setZipPatterns(?array $zipPatterns): void
    {
        $this->zipPatterns = $zipPatterns;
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

    public function getCountries(): ?CountryCollection
    {
        return $this->countries;
    }

    public function setCountries(CountryCollection $countries): void
    {
        $this->countries = $countries;
    }
}
