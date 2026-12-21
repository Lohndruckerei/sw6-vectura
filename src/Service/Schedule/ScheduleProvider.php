<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Schedule;

use Lohndruckerei\Vectura\Core\Content\Source\SourceDefinition;
use Lohndruckerei\Vectura\Core\Content\Source\SourceEntity;
use Lohndruckerei\Vectura\Service\Pickup\PickupRule;
use Lohndruckerei\Vectura\Service\Pickup\PickupSupplierLookup;
use Lohndruckerei\Vectura\Service\Zone\ZoneData;
use Lohndruckerei\Vectura\Service\Zone\ZoneMatcher;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Öffentlicher Dienst „Termine“ (docs/contract/termine.md 4): vorwärts ab jetzt, rückwärts ab Wunschtag. Schreibt
 * nichts, löst keine Ereignisse aus, prüft keine Rechte. Fachliche Fälle stehen in `reason`, keine Ausnahmen.
 *
 * Andere Plugins hängen ihn mit `on-invalid="null"` ein (Dienst-ID = Klassenname, `public="true"`).
 */
class ScheduleProvider
{
    public const MENSURA_CUTOFF = 'LdMensura.config.orderCutoff';
    public const MENSURA_WORKING_DAYS = 'LdMensura.config.workingDays';
    public const MENSURA_HOLIDAYS = 'LdMensura.config.holidays';
    public const DEFAULT_CUTOFF = '11:30';

    private readonly ScheduleBuilder $builder;

    private readonly ZoneMatcher $zoneMatcher;

    /** @var \Closure(): \DateTimeImmutable */
    private readonly \Closure $clock;

    public function __construct(
        private readonly EntityRepository $sourceRepository,
        private readonly EntityRepository $zoneRepository,
        private readonly EntityRepository $countryRepository,
        private readonly SystemConfigService $systemConfig,
        private readonly PickupSupplierLookup $supplierLookup,
        private readonly ?CartService $cartService = null,
        ?\Closure $clock = null,
        private readonly ?object $ordoCalendar = null,
    ) {
        $this->builder = new ScheduleBuilder();
        $this->zoneMatcher = new ZoneMatcher();
        $this->clock = $clock ?? static fn (): \DateTimeImmutable => new \DateTimeImmutable('now', ScheduleCalculator::timezone());
    }

    /**
     * Termine je Produktionszeit ab jetzt (bzw. `at`).
     *
     * @param array<mixed> $input
     *
     * @return array<string, mixed>
     */
    public function forward(array $input, SalesChannelContext|Context $context): array
    {
        return $this->run($input, $context, false, true);
    }

    /**
     * Fristen je Produktionszeit für einen Wunschtag (`desiredDate`).
     *
     * @param array<mixed> $input
     *
     * @return array<string, mixed>
     */
    public function backward(array $input, SalesChannelContext|Context $context): array
    {
        return $this->run($input, $context, true, true);
    }

    /**
     * Admin-API: Richtung nach `desiredDate`, mit `at` und `salesChannelId`.
     *
     * @param array<mixed> $input
     *
     * @return array<string, mixed>
     */
    public function forAdminApi(array $input, Context $context): array
    {
        return $this->run($input, $context, isset($input['desiredDate']), true);
    }

    /**
     * Für die Store-API: ohne `at`.
     *
     * @param array<mixed> $input
     *
     * @return array<string, mixed>
     */
    public function forStoreApi(array $input, SalesChannelContext $context): array
    {
        return $this->run($input, $context, isset($input['desiredDate']), false);
    }

    /**
     * @param array<mixed> $input
     *
     * @return array<string, mixed>
     */
    private function run(array $input, SalesChannelContext|Context $context, bool $backward, bool $allowAt): array
    {
        $now = ($this->clock)();
        $parsed = ScheduleInput::parse($input, $backward, $allowAt);
        $salesChannelContext = $context instanceof SalesChannelContext ? $context : null;
        $dalContext = $context instanceof SalesChannelContext ? $context->getContext() : $context;

        $invalid = $parsed->invalidFields;
        if ($salesChannelContext === null && array_filter($parsed->positions, static fn (array $p): bool => $p['lineItemId'] !== null) !== []) {
            $invalid[] = 'positions.lineItemId';
        }

        // Verkaufskanal für Mensuras Einstellungen: aus dem Kontext, sonst `salesChannelId` der Eingabe (Admin-API)
        $salesChannelId = $salesChannelContext?->getSalesChannelId()
            ?? (\is_string($input['salesChannelId'] ?? null) && preg_match('/^[0-9a-f]{32}$/i', $input['salesChannelId']) === 1 ? strtolower($input['salesChannelId']) : null);
        $sources = $invalid === [] ? $this->loadSources($dalContext, $salesChannelId) : [];
        if ($parsed->sourceId !== null && !isset($sources[$parsed->sourceId])) {
            $invalid[] = 'sourceId';
        }
        if ($invalid !== []) {
            return $this->builder->invalid(array_values(array_unique($invalid)), $now, $backward);
        }

        $positions = $this->positions($parsed, $sources, $salesChannelContext);
        $zone = $this->zone($parsed, $salesChannelContext, $dalContext);

        return $this->builder->build(
            $positions,
            $zone === null ? null : ['id' => $zone->id, 'name' => $zone->name],
            $now,
            $parsed->at,
            $parsed->desiredDate,
            $salesChannelContext?->getShippingMethod()->getId(),
        );
    }

    /**
     * @param array<string, SourceSchedule> $sources
     *
     * @return list<SchedulePosition>
     */
    private function positions(ScheduleInput $input, array $sources, ?SalesChannelContext $context): array
    {
        $default = $this->defaultSource($sources);
        if ($input->positions === []) {
            $source = $input->sourceId !== null ? $sources[$input->sourceId]->schedule : $default;

            return [new SchedulePosition('source', $source, null, null, null, $source === null ? ScheduleBuilder::REASON_NO_PROFILE : null)];
        }

        $cart = null;
        $rows = [];
        foreach ($input->positions as $position) {
            $materialId = $position['materialId'];
            $deliveryKey = $position['deliveryKey'];
            $productId = $position['productId'];
            $mensura = $position['mensura'];
            $reason = null;

            if ($position['lineItemId'] !== null && $context !== null) {
                $cart ??= $this->cartService?->getCart($context->getToken(), $context);
                $lineItem = $cart?->get($position['lineItemId']);
                if ($lineItem === null) {
                    $reason = ScheduleBuilder::REASON_UNKNOWN_LINE_ITEM;
                } else {
                    $payload = $lineItem->getPayload();
                    $materialId ??= PickupRule::materialId($payload);
                    $mensuraPayload = \is_array($payload['ldMensura'] ?? null) ? $payload['ldMensura'] : [];
                    $deliveryKey ??= \is_string($mensuraPayload['delivery'] ?? null) ? $mensuraPayload['delivery'] : null;
                    $productId ??= $lineItem->getReferencedId();
                    $mensura = $mensuraPayload !== [];
                    // Zuschläge, Rabatte usw. sind keine Ware mit Produktion
                    if ($lineItem->getType() !== LineItem::PRODUCT_LINE_ITEM_TYPE) {
                        $reason = ScheduleBuilder::REASON_NOT_SCHEDULED;
                    }
                }
            }
            $rows[] = ['position' => $position, 'materialId' => $materialId, 'deliveryKey' => $deliveryKey, 'productId' => $productId, 'mensura' => $mensura, 'reason' => $reason];
        }

        $materials = array_values(array_filter(array_column($rows, 'materialId')));
        $suppliers = $materials === [] ? [] : $this->supplierLookup->lookup($materials);
        $bySupplier = [];
        foreach ($sources as $source) {
            if ($source->supplierId !== null) {
                $bySupplier[$source->supplierId] ??= $source->schedule;
            }
        }

        $result = [];
        foreach ($rows as $row) {
            $position = $row['position'];
            $source = $position['sourceId'] !== null ? ($sources[$position['sourceId']]->schedule ?? null) : null;
            if ($source === null && $row['materialId'] !== null && isset($suppliers[$row['materialId']])) {
                $supplier = $suppliers[$row['materialId']];
                $source = $supplier['internal'] ? null : ($bySupplier[$supplier['supplierId'] ?? ''] ?? null);
            }
            $source ??= $default;

            // Ohne Produktion (Handelsware, Zubehör): keine Mensura-Daten, keine Quelle angegeben und kein Profil passt
            // zum Mensura-Wert → `not_scheduled` (termine.md 4.1)
            $reason = $row['reason'];
            if ($reason === null && !$row['mensura'] && $position['sourceId'] === null && $source?->profile($row['deliveryKey']) === null) {
                $reason = ScheduleBuilder::REASON_NOT_SCHEDULED;
            }

            $result[] = new SchedulePosition(
                $position['key'],
                $reason === null ? $source : null,
                $row['deliveryKey'],
                $position['lineItemId'],
                $row['productId'],
                $reason ?? ($source === null ? ScheduleBuilder::REASON_NO_PROFILE : null),
            );
        }

        return $result;
    }

    /**
     * @param array<string, SourceSchedule> $sources
     */
    private function defaultSource(array $sources): ?SourceSchedule
    {
        $fallback = null;
        foreach ($sources as $source) {
            if ($source->isDefault) {
                return $source->schedule;
            }
            if ($fallback === null && $source->schedule->type === SourceDefinition::TYPE_INTERNAL) {
                $fallback = $source->schedule;
            }
        }

        return $fallback;
    }

    private function zone(ScheduleInput $input, ?SalesChannelContext $salesChannelContext, Context $context): ?ZoneData
    {
        $countryId = null;
        $zipcode = $input->zipcode;
        if ($input->countryIso !== null) {
            $countryId = $this->countryRepository->search((new Criteria())->addFilter(new EqualsFilter('iso', $input->countryIso))->setLimit(1), $context)->getEntities()->first()?->getId();
        } elseif ($salesChannelContext !== null) {
            $location = $salesChannelContext->getShippingLocation();
            $countryId = $location->getCountry()->getId();
            $zipcode ??= $location->getAddress()?->getZipcode();
        }
        if ($countryId === null) {
            return null;
        }

        $zones = [];
        $criteria = (new Criteria())->addFilter(new EqualsFilter('active', true))->addAssociation('countries');
        foreach ($this->zoneRepository->search($criteria, $context)->getEntities() as $zone) {
            $zones[] = new ZoneData($zone->getId(), $zone->getName(), $zone->getPriority(), array_values($zone->getCountries()?->getIds() ?? []), $zone->getZipPatterns(), $zone->isActive());
        }

        return $this->zoneMatcher->match($zones, $countryId, $zipcode);
    }

    /**
     * Ordo `ordo.work_calendar` (Vertrag 1.29) nur über Methodennamen; ohne Ordo oder bei Fehlern bleibt der Kalender unverändert.
     */
    private function withCentralCalendar(WorkCalendar $calendar): WorkCalendar
    {
        $ordo = $this->ordoCalendar;
        if ($ordo === null || !method_exists($ordo, 'isDay')) {
            return $calendar;
        }

        return $calendar->withExternal(static function (\DateTimeImmutable $day) use ($ordo): ?string {
            try {
                return $ordo->isDay($day->format('Y-m-d'), 'production') ? null : 'Betriebsferien';
            } catch (\Throwable) {
                return null;
            }
        });
    }

    /**
     * Aktive Quellen mit Kalender, aktiven Profilen und Carrier.
     *
     * @return array<string, object{schedule: SourceSchedule, supplierId: ?string, isDefault: bool}>
     */
    private function loadSources(Context $context, ?string $salesChannelId): array
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('active', true))
            ->addAssociation('calendar')
            ->addAssociation('carriers')
            ->addAssociation('productionProfiles');
        $criteria->getAssociation('productionProfiles')
            ->addFilter(new EqualsFilter('active', true))
            ->addSorting(new FieldSorting('position'), new FieldSorting('productionDays'));

        $mensuraCutoff = ProfileData::normalizeTime($this->systemConfig->get(self::MENSURA_CUTOFF, $salesChannelId)) ?? self::DEFAULT_CUTOFF;
        $mensuraCalendar = null;

        $sources = [];
        /** @var SourceEntity $source */
        foreach ($this->sourceRepository->search($criteria, $context)->getEntities() as $source) {
            $calendarEntity = $source->getCalendar();
            $calendar = $calendarEntity !== null
                ? WorkCalendar::fromFields($calendarEntity->getWorkingDays(), $calendarEntity->getRegion(), $calendarEntity->getHolidays())
                : ($mensuraCalendar ??= WorkCalendar::fromMensuraConfig(
                    $this->systemConfig->get(self::MENSURA_WORKING_DAYS, $salesChannelId),
                    $this->systemConfig->get(self::MENSURA_HOLIDAYS, $salesChannelId),
                ));
            // Eigener Standort: zusätzlich gesperrt, was der zentrale Kalender als Produktionstag sperrt (Betriebsferien, G-30)
            if ($source->getType() === SourceDefinition::TYPE_INTERNAL) {
                $calendar = $this->withCentralCalendar($calendar);
            }
            $sourceCutoff = ProfileData::normalizeTime($source->getCutoff()) ?? $mensuraCutoff;

            $profiles = [];
            foreach ($source->getProductionProfiles() ?? [] as $profile) {
                $days = $profile->getProductionDays();
                if ($days <= 0) {
                    continue;
                }
                $profiles[] = new ProfileData(
                    $profile->getKey(),
                    $profile->getName(),
                    $days,
                    ProfileData::normalizeTime($profile->getCutoff()) ?? $sourceCutoff,
                    ProfileData::normalizeTime($profile->getDispatchCutoff()),
                    array_values(array_filter(array_map(static fn (mixed $k): string => trim((string) $k), array_filter($profile->getDeliveryKeys() ?? [], 'is_scalar')), static fn (string $k): bool => $k !== '')),
                );
            }

            $carrier = null;
            foreach ($source->getCarriers() ?? [] as $candidate) {
                if ($candidate->isActive() && ($carrier === null || strcmp($candidate->getName(), $carrier['name']) < 0)) {
                    $carrier = ['code' => $candidate->getCode(), 'name' => $candidate->getName()];
                }
            }

            $schedule = new SourceSchedule($source->getId(), $source->getName(), $source->getType(), $calendar, $profiles, $source->getTransitDays(), $carrier);
            $sources[$source->getId()] = new class($schedule, $source->getSupplierId(), $source->isDefault()) {
                public function __construct(public readonly SourceSchedule $schedule, public readonly ?string $supplierId, public readonly bool $isDefault)
                {
                }
            };
        }

        return $sources;
    }
}
