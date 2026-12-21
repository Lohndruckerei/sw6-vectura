<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Returns;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Service\Carrier\CarrierAdapterException;
use Lohndruckerei\Vectura\Service\Carrier\CarrierAdapterRegistry;
use Lohndruckerei\Vectura\Service\Label\LabelMediaStore;
use Lohndruckerei\Vectura\Service\LabelService;
use Lohndruckerei\Vectura\Service\Sandbox\SandboxCarrierAdapter;
use Lohndruckerei\Vectura\Service\Sender\SenderProvider;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

use Shopware\Core\Framework\Context;

/**
 * Dienst `vectura.return_label` (Vertrag sendungen.md 10.1, Ordo-Vertrag 1.26 5.17.5): Rücksendeschein für eine Ordo-Retoure.
 *
 * Ist ein Versanddienstleister mit nutzbarer Anbindung aktiv (sendungen.md 11.5; im Testsystem „Testversand (Sandbox)“), bestellt
 * `create()` den Schein dort und legt das PDF im privaten Medienordner ab. Sonst antwortet er wie bisher „von Hand“
 * (`manual: true`) und speichert nichts; der Mitarbeiter lädt den Schein in Ordo hoch. Der Dienst wirft nie.
 */
class ReturnLabelService
{
    public const MANUAL_REASON = 'Rücksendeschein von Hand: Versanddienstleister noch nicht angebunden';

    public function __construct(
        private readonly ?LabelService $labelService = null,
        private readonly ?CarrierAdapterRegistry $adapters = null,
        private readonly ?LabelMediaStore $mediaStore = null,
        private readonly ?SenderProvider $senderProvider = null,
        private readonly ?Connection $connection = null,
    ) {
    }

    /**
     * @param array<string, mixed> $request {returnId, returnNumber, orderId, positions[{orderLineItemId, quantity}], addressId, note}
     *
     * @return array{success: bool, manual: bool, shipmentId: ?string, carrier: ?string, trackingCode: ?string, mediaId: ?string, documentId: null, error: ?string}
     */
    public function create(array $request, Context $context): array
    {
        try {
            $problem = self::problem($request);
            if ($problem !== null) {
                return self::manual($problem);
            }

            return $this->viaAdapter($request, $context) ?? self::manual(self::MANUAL_REASON);
        } catch (CarrierAdapterException $e) {
            return self::manual('Rücksendeschein von Hand: ' . $e->getMessage());
        } catch (\Throwable $e) {
            return self::manual($e->getMessage());
        }
    }

    /**
     * Über die Anbindung des ersten nutzbaren Versanddienstleisters (sendungen.md 11.5; im Testsystem der Testversand).
     * Null = keine Anbindung nutzbar (dann wie bisher „von Hand“). Noch ohne eingehende Sendung (`shipmentId` null).
     *
     * @param array<string, mixed> $request
     *
     * @return array<string, mixed>|null
     */
    private function viaAdapter(array $request, Context $context): ?array
    {
        if ($this->labelService === null || $this->adapters === null || $this->mediaStore === null || $this->connection === null) {
            return null;
        }
        $carrier = null;
        foreach ($this->labelService->carriers() as $candidate) {
            if ($candidate['available'] === true) {
                $carrier = $candidate;
                break;
            }
        }
        $adapter = $carrier !== null ? $this->adapters->get($carrier['adapter']) : null;
        if ($adapter === null) {
            return null;
        }
        $orderId = strtolower((string) $request['orderId']);
        if (!Uuid::isValid($orderId)) {
            return self::manual('Rücksendeschein: Bestellung unbekannt');
        }
        $orderNumber = $this->connection->fetchOne('SELECT order_number FROM `order` WHERE id = :id AND version_id = :v', [
            'id' => Uuid::fromHexToBytes($orderId), 'v' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
        ]);
        $customer = $this->customerAddress($orderId, \is_string($request['addressId'] ?? null) ? $request['addressId'] : null);
        if ($customer === null) {
            throw new CarrierAdapterException(CarrierAdapterException::ADDRESS_INVALID, 'Lieferadresse der Bestellung fehlt.');
        }
        $returnAddress = array_map(static fn (mixed $v): ?string => \is_string($v) ? $v : null, $this->senderProvider?->forOrder($orderId, $context) ?? []);
        if (trim((string) ($returnAddress['street'] ?? '')) === '' || trim((string) ($returnAddress['city'] ?? '')) === '') {
            throw new CarrierAdapterException(CarrierAdapterException::SENDER_MISSING, 'Rücksendeanschrift (Neutraler Versand) unvollständig.');
        }
        $label = $adapter->createReturnLabel([
            'returnNumber' => \is_string($request['returnNumber'] ?? null) ? $request['returnNumber'] : null,
            'orderNumber' => \is_string($orderNumber) ? $orderNumber : null,
            'carrierKey' => (string) $carrier['code'],
            'carrierName' => (string) $carrier['name'],
            'sender' => $customer,
            'recipient' => $returnAddress,
            'positions' => array_values((array) $request['positions']),
        ]);
        $mediaId = $this->mediaStore->save($label['pdf'], $label['fileName'], $context);

        return [
            'success' => true, 'manual' => false, 'shipmentId' => null, 'carrier' => (string) $carrier['code'],
            // Anzeigename für Texte an den Kunden („geben Sie es bei … ab“); im Testversand null (dann „beim Paketdienst“)
            'carrierName' => $carrier['adapter'] === SandboxCarrierAdapter::KEY ? null : (string) $carrier['name'],
            'trackingCode' => $label['trackingCode'], 'mediaId' => $mediaId, 'documentId' => null, 'error' => null,
        ];
    }

    /**
     * @return array<string, ?string>|null
     */
    private function customerAddress(string $orderId, ?string $addressId): ?array
    {
        $sql = 'SELECT oa.company, oa.department, oa.first_name, oa.last_name, oa.street, oa.additional_address_line1, oa.zipcode, oa.city, c.iso
            FROM order_address oa LEFT JOIN country c ON c.id = oa.country_id WHERE oa.version_id = :v AND ';
        $params = ['v' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)];
        if ($addressId !== null && Uuid::isValid($addressId)) {
            $row = $this->connection?->fetchAssociative($sql . 'oa.id = :id', $params + ['id' => Uuid::fromHexToBytes(strtolower($addressId))]);
        } else {
            $row = $this->connection?->fetchAssociative(
                $sql . 'oa.id = (SELECT d.shipping_order_address_id FROM order_delivery d WHERE d.order_id = :order AND d.version_id = :v LIMIT 1)',
                $params + ['order' => Uuid::fromHexToBytes($orderId)],
            );
        }
        if (!\is_array($row)) {
            return null;
        }

        return [
            'company' => $row['company'], 'department' => $row['department'],
            'name' => trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
            'street' => $row['street'], 'additionalAddressLine1' => $row['additional_address_line1'],
            'zipcode' => $row['zipcode'], 'city' => $row['city'], 'countryIso' => $row['iso'],
        ];
    }

    /** Fehlende Pflichtangaben der Anfrage als Text, sonst null */
    public static function problem(array $request): ?string
    {
        if (!\is_string($request['returnId'] ?? null) || $request['returnId'] === '') {
            return 'Rücksendeschein: Retoure fehlt';
        }
        if (!\is_string($request['orderId'] ?? null) || $request['orderId'] === '') {
            return 'Rücksendeschein: Bestellung fehlt';
        }
        if (!\is_array($request['positions'] ?? null) || $request['positions'] === []) {
            return 'Rücksendeschein: keine Positionen';
        }

        return null;
    }

    /** @return array{success: bool, manual: bool, shipmentId: ?string, carrier: ?string, trackingCode: ?string, mediaId: ?string, documentId: null, error: ?string} */
    private static function manual(string $error): array
    {
        return [
            'success' => false, 'manual' => true, 'shipmentId' => null, 'carrier' => null, 'trackingCode' => null,
            'mediaId' => null, 'documentId' => null, 'error' => $error,
        ];
    }
}
