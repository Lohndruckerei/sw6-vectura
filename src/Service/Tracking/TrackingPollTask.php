<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Tracking;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Sendungsverfolgung abfragen (sendungen.md 11.3): jede Minute die fälligen Sendungen (`tracking_next_at`); im Testsystem
 * treibt das die Simulation des Testversands.
 */
class TrackingPollTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'ld_vectura.tracking_poll';
    }

    public static function getDefaultInterval(): int
    {
        return 60;
    }
}
