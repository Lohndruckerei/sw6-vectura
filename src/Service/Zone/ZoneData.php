<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Zone;

/**
 * Zone als einfaches Eingabeobjekt für den ZoneMatcher (ohne Shopware-Entity).
 */
final class ZoneData
{
    /**
     * @param list<string> $countryIds Shopware-Länder-IDs (hex)
     * @param list<string> $zipPatterns
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly int $priority,
        public readonly array $countryIds,
        public readonly array $zipPatterns = [],
        public readonly bool $active = true,
    ) {
    }
}
