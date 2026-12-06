<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Damage;

use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Hört auf Ordos `ordo.complaint.transport_damage` (Ordo-Vertrag 1.10, 5.7.8; Vectura sendungen.md 7.2) **nur über den
 * Namen**, ohne Ordo-Klassen. Gelesen wird `getValues()['complaint']` (Ordo-Vertrag 1.10; ersatzweise die Werte direkt) und `getContext()`.
 * Fehler hier dürfen Ordo nie stören: Sie werden protokolliert, der Schadensfall fehlt dann.
 */
final class TransportDamageSubscriber implements EventSubscriberInterface
{
    public const ORDO_EVENT = 'ordo.complaint.transport_damage';

    public function __construct(
        private readonly DamageReportService $damageReports,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::ORDO_EVENT => 'onTransportDamage'];
    }

    public function onTransportDamage(object $event): void
    {
        try {
            if (!method_exists($event, 'getValues') || !method_exists($event, 'getContext')) {
                return;
            }
            $values = $event->getValues();
            $context = $event->getContext();
            if (!\is_array($values) || !$context instanceof Context) {
                return;
            }
            if ($this->damageReports->fromComplaint($values, $context) === []) {
                $this->logger->warning('LdVectura: ordo.complaint.transport_damage ohne gültige Reklamation bzw. Bestellung, kein Schadensfall.');
            }
        } catch (\Throwable $e) {
            $this->logger->error('LdVectura: Schadensfall aus ordo.complaint.transport_damage nicht angelegt: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
