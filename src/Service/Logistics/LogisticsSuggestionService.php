<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Logistics;

use Lohndruckerei\Vectura\Service\ShipmentException;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Antwort der Vorschlags-Route (docs/contract/logistik-vorschlaege.md): Zeitraum ergänzen, beide Zeiträume laden,
 * zuordnen, Vorschläge bauen. Liest nur, schreibt nichts.
 */
class LogisticsSuggestionService
{
    public const API_VERSION = 1;

    private const CONFIG_DOMAIN = 'LdVectura.config.';

    private const MAX_MONTHS = 24;

    public function __construct(
        private readonly LogisticsDataLoader $loader,
        private readonly SystemConfigService $systemConfig,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function suggestions(?string $from, ?string $to, Context $context, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin'));
        [$periodFrom, $periodTo] = self::period($from, $to, $now);
        [$previousFrom, $previousTo] = self::previous($periodFrom, $periodTo);

        $config = LogisticsConfig::fromConfig($this->config(), $this->loader->knownKeys($context));
        $aggregator = new LogisticsAggregator($config);
        $period = $this->loader->load($periodFrom->format('Y-m-d'), $periodTo->format('Y-m-d'), $context);
        $previous = $this->loader->load($previousFrom->format('Y-m-d'), $previousTo->format('Y-m-d'), $context);
        $result = (new SuggestionBuilder($config))->build(
            $aggregator->aggregate($period['positions'], $period['costs']),
            $aggregator->aggregate($previous['positions'], $previous['costs']),
        );

        return [
            'apiVersion' => self::API_VERSION,
            'period' => ['from' => $periodFrom->format('Y-m-d'), 'to' => $periodTo->format('Y-m-d')],
            'previousPeriod' => ['from' => $previousFrom->format('Y-m-d'), 'to' => $previousTo->format('Y-m-d')],
            'generatedAt' => $now->format(\DATE_ATOM),
            'targetMargin' => $config->targetMargin,
            'corridor' => ['min' => $config->coverageMin(), 'max' => $config->coverageMax()],
            'expressDeliveryKeys' => $config->expressKeys,
            'summary' => $result['summary'],
            'suggestions' => $result['suggestions'],
        ];
    }

    /**
     * Zeitraum nach Vertrag 1: Vorgabe rollierend 3 Monate bis heute; fehlt ein Wert, wird er ergänzt.
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    public static function period(?string $from, ?string $to, \DateTimeImmutable $now): array
    {
        $parse = static function (?string $value): ?\DateTimeImmutable {
            if ($value === null || $value === '') {
                return null;
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if ($date === false || $date->format('Y-m-d') !== $value) {
                throw ShipmentException::invalidInput(\sprintf('Datum „%s“ ist ungültig (YYYY-MM-DD).', $value));
            }

            return $date;
        };

        $fromDate = $parse($from);
        $toDate = $parse($to);
        if ($toDate === null) {
            $toDate = $fromDate !== null ? $fromDate->modify('+3 months')->modify('-1 day') : \DateTimeImmutable::createFromFormat('!Y-m-d', $now->format('Y-m-d'));
        }
        $fromDate ??= $toDate->modify('-3 months')->modify('+1 day');

        if ($fromDate > $toDate) {
            throw ShipmentException::invalidInput('from liegt nach to.');
        }
        if ($fromDate < $toDate->modify(\sprintf('-%d months', self::MAX_MONTHS))) {
            throw ShipmentException::invalidInput(\sprintf('Der Zeitraum ist länger als %d Monate.', self::MAX_MONTHS));
        }

        return [$fromDate, $toDate];
    }

    /**
     * Vorzeitraum gleicher Länge (in Tagen) direkt vor dem Zeitraum.
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    public static function previous(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $days = (int) $from->diff($to)->days;
        $previousTo = $from->modify('-1 day');

        return [$previousTo->modify(\sprintf('-%d days', $days)), $previousTo];
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        $config = [];
        foreach ($this->systemConfig->getDomain(self::CONFIG_DOMAIN, null, true) as $key => $value) {
            $config[substr((string) $key, \strlen(self::CONFIG_DOMAIN))] = $value;
        }

        return $config;
    }
}
