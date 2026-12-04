<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Logistics;

use Lohndruckerei\Vectura\Core\Content\ShippingCost\ShippingCostDefinition;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Ist-Kosten erfassen (docs/contract/logistik-vorschlaege.md Abschnitt 5). Öffentlicher Dienst für Ordo/Workflow
 * (Rechnungsabgleich, Rang 1) und den Startdaten-Import (Rang 2). Prüft keine Vectura-Rechte: das Recht prüft der
 * Aufrufer.
 *
 * Idempotent: Dieselbe Herkunft, derselbe Auftrag, dieselbe Kostenart, Sendung und Beleg ergeben dieselbe ID, ein
 * zweiter Aufruf ändert nur den Betrag. Andere Herkünfte bleiben gespeichert (Verlauf); in der Auswertung gilt je
 * Auftrag und Kostenart der höchste Rang.
 */
class ShippingCostService
{
    public function __construct(
        private readonly EntityRepository $costRepository,
        private readonly EntityRepository $orderRepository,
    ) {
    }

    /**
     * @param array<string, mixed> $input orderId|externalReference, costType, amount, origin, orderDate?, shipmentId?,
     *                                    supplierKey?, sourceKey?, cause?, document?
     *
     * @return array{id: string, rank: int, costType: string, amount: float}
     */
    public function record(array $input, Context $context): array
    {
        $orderId = self::id($input['orderId'] ?? null, 'orderId');
        if ($orderId !== null && !isset($input['orderDate'])) {
            $input['orderDate'] = $this->orderDate($orderId, $context);
        }

        $row = self::normalize($input);
        $context->scope(Context::SYSTEM_SCOPE, function (Context $context) use ($row): void {
            $this->costRepository->upsert([$row], $context);
        });

        return ['id' => $row['id'], 'rank' => $row['rank'], 'costType' => $row['costType'], 'amount' => $row['amount']];
    }

    /**
     * Prüft und vereinheitlicht eine Eingabe zur Zeile der Tabelle (reine Funktion, getestet).
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        $orderId = self::id($input['orderId'] ?? null, 'orderId');
        $external = self::text($input['externalReference'] ?? null, 64);
        if ($orderId === null && $external === null) {
            throw ShipmentException::invalidInput('orderId oder externalReference fehlt.');
        }

        $costType = (string) ($input['costType'] ?? '');
        if (!\in_array($costType, ShippingCostDefinition::COST_TYPES, true)) {
            throw ShipmentException::invalidInput(\sprintf('Unbekannte Kostenart „%s“.', $costType));
        }
        $origin = (string) ($input['origin'] ?? '');
        $rank = ShippingCostDefinition::RANKS[$origin] ?? null;
        if ($rank === null) {
            throw ShipmentException::invalidInput(\sprintf('Unbekannte Herkunft „%s“.', $origin));
        }
        $amount = $input['amount'] ?? null;
        if (!is_numeric($amount) || !is_finite((float) $amount)) {
            throw ShipmentException::invalidInput('amount muss eine Zahl sein (netto EUR).');
        }

        $date = self::date($input['orderDate'] ?? null);
        if ($date === null) {
            throw ShipmentException::invalidInput('orderDate fehlt oder ist kein Datum (YYYY-MM-DD).');
        }

        $shipmentId = self::id($input['shipmentId'] ?? null, 'shipmentId');
        $document = self::text($input['document'] ?? null, 255);
        $cause = $input['cause'] ?? null;
        if ($cause !== null && !\is_array($cause)) {
            throw ShipmentException::invalidInput('cause muss ein Objekt sein.');
        }

        return [
            'id' => Uuid::fromStringToHex(implode('|', ['ld_vectura.cost', $origin, $orderId ?? 'ext:' . $external, $costType, $shipmentId ?? '', $document ?? ''])),
            'orderId' => $orderId,
            'externalReference' => $external,
            'shipmentId' => $shipmentId,
            'supplierKey' => self::text($input['supplierKey'] ?? null, 64),
            'sourceKey' => self::text($input['sourceKey'] ?? null, 64),
            'costType' => $costType,
            'amount' => round((float) $amount, 2),
            'origin' => $origin,
            'rank' => $rank,
            'orderDate' => $date,
            'cause' => $cause,
            'document' => $document,
        ];
    }

    private function orderDate(string $orderId, Context $context): string
    {
        $order = $this->orderRepository->search(new Criteria([$orderId]), $context)->first();
        if (!$order instanceof OrderEntity) {
            throw ShipmentException::orderNotFound($orderId);
        }

        return $order->getOrderDateTime()->format('Y-m-d');
    }

    private static function id(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!\is_string($value) || !Uuid::isValid($value)) {
            throw ShipmentException::invalidInput(\sprintf('%s ist keine gültige ID.', $field));
        }

        return strtolower($value);
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (!\is_string($value) && !\is_int($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private static function date(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (!\is_string($value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }
}
