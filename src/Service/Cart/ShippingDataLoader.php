<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Cart;

use Lohndruckerei\Vectura\Core\Content\Source\SourceCollection;
use Lohndruckerei\Vectura\Core\Content\Tariff\TariffCollection;
use Lohndruckerei\Vectura\Core\Content\Zone\ZoneCollection;
use Lohndruckerei\Vectura\Service\Pickup\PickupSources;
use Lohndruckerei\Vectura\Service\Price\TariffData;
use Lohndruckerei\Vectura\Service\Zone\ZoneData;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Lädt aktive Zonen und Tarife einmal je Warenkorbberechnung und übersetzt sie in die einfachen Eingabeobjekte der
 * Rechenbausteine. Liest dazu die Listen „Plattenkalkulationen“ und „Plattenmaterialien“ aus der Konfiguration.
 */
class ShippingDataLoader
{
    public const DATA_KEY = 'lv-vectura-shipping-data';

    public const CONFIG_PLATE_CALCULATIONS = 'LdVectura.config.plateCalculations';

    public const CONFIG_PLATE_MATERIALS = 'LdVectura.config.plateMaterials';

    /**
     * @param EntityRepository<ZoneCollection> $zoneRepository
     * @param EntityRepository<TariffCollection> $tariffRepository
     * @param ?EntityRepository<SourceCollection> $sourceRepository
     */
    public function __construct(
        private readonly EntityRepository $zoneRepository,
        private readonly EntityRepository $tariffRepository,
        private readonly SystemConfigService $systemConfig,
        private readonly ?EntityRepository $sourceRepository = null,
    ) {
    }

    public function load(Context $context, ?string $salesChannelId = null): ShippingData
    {
        $zoneCriteria = (new Criteria())
            ->addFilter(new EqualsFilter('active', true))
            ->addAssociation('countries');

        $zones = [];
        foreach ($this->zoneRepository->search($zoneCriteria, $context)->getEntities() as $zone) {
            $zones[] = new ZoneData(
                $zone->getId(),
                $zone->getName(),
                $zone->getPriority(),
                array_values($zone->getCountries()?->getIds() ?? []),
                $zone->getZipPatterns(),
                $zone->isActive(),
            );
        }

        $tariffCriteria = (new Criteria())
            ->addFilter(new EqualsFilter('active', true))
            ->addAssociation('formatTiers');

        $tariffs = [];
        foreach ($this->tariffRepository->search($tariffCriteria, $context)->getEntities() as $tariff) {
            $tiers = [];
            foreach ($tariff->getFormatTiers() ?? [] as $tier) {
                $tiers[$tier->getFromMm()] = ['price' => $tier->getPrice(), 'label' => $tier->getLabel()];
            }

            $tariffs[$tariff->getZoneId() . '|' . $tariff->getShippingMethodId()] = new TariffData(
                $tariff->getId(),
                $tariff->getName(),
                $tariff->getBasePrice(),
                $tariff->getFreeFrom(),
                $tiers,
                $tariff->getOversizeFromMm(),
                (float) ($tariff->getOversizePrice() ?? 0.0),
                $tariff->getWeightFromKg(),
                $tariff->getWeightBasePrice(),
                (float) ($tariff->getPerAdditionalPackage() ?? 0.0),
                $tariff->getPackageMaxWeight(),
            );
        }

        $plates = PlateClassifier::fromConfig(
            $this->systemConfig->get(self::CONFIG_PLATE_CALCULATIONS, $salesChannelId),
            $this->systemConfig->get(self::CONFIG_PLATE_MATERIALS, $salesChannelId),
        );

        return new ShippingData($zones, $tariffs, $plates, $this->pickupSources($context));
    }

    /**
     * Aktive Quellen mit Abholadresse (auch für die Abholung nach einem Wechsel der Versandart, PickupChangeSubscriber).
     */
    public function pickupSources(Context $context): PickupSources
    {
        if ($this->sourceRepository === null) {
            return new PickupSources();
        }

        $rows = [];
        $criteria = (new Criteria())->addFilter(new EqualsFilter('active', true));
        foreach ($this->sourceRepository->search($criteria, $context)->getEntities() as $source) {
            $rows[] = [
                'type' => $source->getType(),
                'supplierId' => $source->getSupplierId(),
                'isDefault' => $source->isDefault(),
                'pickupAddress' => $source->getPickupAddress(),
            ];
        }

        return PickupSources::fromRows($rows);
    }
}
