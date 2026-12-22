<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Dispatch;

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
}
