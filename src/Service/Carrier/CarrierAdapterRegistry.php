<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Carrier;

/**
 * Alle Adapter (Tag `ld_vectura.carrier_adapter`), nach Schlüssel.
 */
class CarrierAdapterRegistry
{
    /** @var array<string, CarrierAdapterInterface> */
    private array $adapters = [];

    /**
     * @param iterable<CarrierAdapterInterface> $adapters
     */
    public function __construct(iterable $adapters)
    {
        foreach ($adapters as $adapter) {
            $this->adapters[$adapter->getKey()] = $adapter;
        }
    }

    public function get(?string $key): ?CarrierAdapterInterface
    {
        return $key !== null ? ($this->adapters[$key] ?? null) : null;
    }

    /** @return array<string, string> Schlüssel → Name, für die Auswahl am Versanddienstleister */
    public function names(): array
    {
        return array_map(static fn (CarrierAdapterInterface $adapter): string => $adapter->getName(), $this->adapters);
    }
}
