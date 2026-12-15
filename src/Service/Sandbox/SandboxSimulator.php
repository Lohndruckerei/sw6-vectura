<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Sandbox;

use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentEntity;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Lohndruckerei\Vectura\Service\Tracking\TrackingService;
use Lohndruckerei\Vectura\Service\Tracking\TrackingStatus;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Knöpfe der Versand-Sandbox (KONZEPT-SANDBOX S1): Stand einer Testsendung von Hand weiterschalten. Meldet über den
 * Empfangs-Weg (TrackingService::apply), also mit denselben Ereignissen wie später ein Webhook eines Dienstleisters.
 */
class SandboxSimulator
{
    public const ACTION_NEXT = 'next';
    public const ACTIONS = [self::ACTION_NEXT, TrackingStatus::DELIVERED, TrackingStatus::DELIVERY_FAILED, TrackingStatus::RETURNED];

    /**
     * @param EntityRepository<ShipmentCollection> $shipmentRepository
     */
    public function __construct(
        private readonly EntityRepository $shipmentRepository,
        private readonly TrackingService $tracking,
        private readonly SandboxConfig $config,
    ) {
    }

    /**
     * @param array{type: string, userId: ?string, name: ?string} $actor
     *
     * @return array<string, mixed>
     */
    public function trigger(string $shipmentId, string $action, array $actor, Context $context): array
    {
        if (!$this->config->isActive()) {
            throw ShipmentException::invalidInput('Die Sandbox ist ausgeschaltet.');
        }
        if (!\in_array($action, self::ACTIONS, true)) {
            throw ShipmentException::invalidInput('Unbekannte Aktion „' . $action . '“.');
        }
        $shipment = Uuid::isValid($shipmentId)
            ? $this->shipmentRepository->search(new Criteria([$shipmentId]), $context)->getEntities()->first()
            : null;
        if (!$shipment instanceof ShipmentEntity) {
            throw ShipmentException::shipmentNotFound($shipmentId);
        }
        if ($this->tracking->adapterFor($shipment->getCarrierKey(), $context)?->getKey() !== SandboxCarrierAdapter::KEY) {
            throw ShipmentException::invalidInput('Nur Sendungen des Testversands lassen sich simulieren.');
        }
        $status = $action === self::ACTION_NEXT ? TrackingStatus::next($shipment->getTrackingStatus()) : $action;
        if ($status === null) {
            throw ShipmentException::invalidInput('Die Sendung hat ihren Endstand erreicht.');
        }

        return $this->tracking->apply($shipment->getId(), $status, $context, [
            'source' => 'sandbox',
            'text' => TrackingStatus::label($status) . ' (Simulation, von Hand)',
            'actor' => $actor,
        ]);
    }
}
