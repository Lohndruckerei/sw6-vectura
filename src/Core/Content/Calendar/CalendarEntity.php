<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Calendar;

use Lohndruckerei\Vectura\Core\Content\Source\SourceCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class CalendarEntity extends Entity
{
    use EntityIdTrait;

    protected string $name;

    protected ?string $region = null;

    /**
     * @var list<int>|null
     */
    protected ?array $workingDays = null;

    /**
     * @var list<array{date?: string, name?: string}>|null
     */
    protected ?array $holidays = null;

    protected ?string $notes = null;

    protected ?SourceCollection $sources = null;

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getRegion(): ?string
    {
        return $this->region;
    }

    public function setRegion(?string $region): void
    {
        $this->region = $region;
    }

    /**
     * @return list<int>|null
     */
    public function getWorkingDays(): ?array
    {
        return $this->workingDays;
    }

    /**
     * @param list<int>|null $workingDays
     */
    public function setWorkingDays(?array $workingDays): void
    {
        $this->workingDays = $workingDays;
    }

    /**
     * @return list<array{date?: string, name?: string}>|null
     */
    public function getHolidays(): ?array
    {
        return $this->holidays;
    }

    /**
     * @param list<array{date?: string, name?: string}>|null $holidays
     */
    public function setHolidays(?array $holidays): void
    {
        $this->holidays = $holidays;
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
