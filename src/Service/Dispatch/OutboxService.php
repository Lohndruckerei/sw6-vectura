<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Dispatch;

use Lohndruckerei\Vectura\Service\ShipmentException;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Ausgangskorb an oder aus (Stationen Stufe 4, Opus-Vertrag 0.19). Öffentlicher Dienst, Dienst-ID = Klassenname; Opus prüft
 * `container->has()` und ruft `isEnabled()`: Ist der Korb an, endet der Opus-Job mit dem Quittieren an der Verpackung (je
 * Position, kein Sammeln, kein „Versand fertig“, kein `pickup_ready`), und die Station Versand von Vectura sammelt je Bestellung.
 *
 * An = Ordo vorhanden (die frühere Einstellung `outboxActive` ist seit 22.12.2026 entfallen) (ohne Ordo kennt Vectura keinen
 * Versandstatus und damit keinen Korb).
 */
class OutboxService
{
    public const CONFIG_KEY = 'LdVectura.config.outboxActive';

    public function __construct(
        private readonly SystemConfigService $systemConfig,
        private readonly DispatchLoader $loader,
    ) {
    }

    /**
     * Für Opus (Opus-Vertrag 0.19): gleich isActive() ohne Verkaufskanal.
     */
    public function isEnabled(): bool
    {
        return $this->isActive();
    }

    public function isActive(?string $salesChannelId = null): bool
    {
        // Seit 22.12.2026 (U-2) gibt es keinen Schalter mehr: Opus bündelt nicht mehr, der Korb ist immer an, sobald Ordo da ist.
        return $this->loader->hasOrdo();
    }

    /**
     * Sperre des Ausgangskorbs für Meldungen und Paketscheine. Null = keine Ordo-Akte (frei), sonst die Karte der Bestellung;
     * sonst `ShipmentException` mit dem Grund. Ohne gewählte Positionen (`lineItems` leer) gelten alle Positionen der Bestellung
     * (so wie der Paketschein sie vorbelegt): Ist etwas noch nicht versandbereit, kommt der Schein nur mit Freigabe (Teillieferung).
     *
     * @param mixed $lineItems `[{ orderLineItemId }]`
     *
     * @return array<string, mixed>|null
     */
    public function guard(string $orderId, mixed $lineItems, ?string $languageId): ?array
    {
        if (!$this->isActive() || !$this->loader->hasOrdoPositions($orderId)) {
            return null;
        }
        $ids = [];
        foreach (\is_array($lineItems) ? $lineItems : [] as $item) {
            if (\is_array($item) && \is_string($item['orderLineItemId'] ?? null)) {
                $ids[] = $item['orderLineItemId'];
            }
        }
        $card = $this->loader->outboxOrder($orderId, $languageId)['order'];
        if ($ids === [] && $card !== null) {
            $ids = array_map(static fn (array $position): string => (string) $position['orderLineItemId'], $card['positions']);
        }
        $reason = DispatchBoard::denyReason($card, $ids);
        if ($reason !== null) {
            throw ShipmentException::orderIncomplete($reason);
        }

        return $card;
    }
}
