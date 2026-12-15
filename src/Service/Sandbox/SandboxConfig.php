<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Sandbox;

use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Schalter der Versand-Sandbox S1 (Plugin-Konfiguration, global): `sandboxActive` (ab Werk aus) und
 * `sandboxStepMinutes` (Minuten je Stand der Simulation, 0 = nur per Knopf).
 */
class SandboxConfig
{
    public const KEY_ACTIVE = 'LdVectura.config.sandboxActive';
    public const KEY_STEP_MINUTES = 'LdVectura.config.sandboxStepMinutes';
    public const DEFAULT_STEP_MINUTES = 5;

    public function __construct(private readonly SystemConfigService $systemConfig)
    {
    }

    public function isActive(): bool
    {
        return $this->systemConfig->getBool(self::KEY_ACTIVE);
    }

    public function stepMinutes(): int
    {
        $value = $this->systemConfig->get(self::KEY_STEP_MINUTES);

        return is_numeric($value) ? max(0, min(1440, (int) $value)) : self::DEFAULT_STEP_MINUTES;
    }
}
