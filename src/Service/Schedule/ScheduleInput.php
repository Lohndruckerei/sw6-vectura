<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Schedule;

/**
 * Geprüfte Eingabe von `ScheduleProvider::forward` / `backward` (docs/contract/termine.md 4.1). Reine PHP-Klasse.
 */
final class ScheduleInput
{
    public const MAX_POSITIONS = 100;

    /**
     * @param list<array{key: string, lineItemId: ?string, productId: ?string, sourceId: ?string, deliveryKey: ?string, materialId: ?string, mensura: bool}> $positions
     * @param list<string> $invalidFields
     */
    private function __construct(
        public readonly ?\DateTimeImmutable $desiredDate,
        public readonly ?string $countryIso,
        public readonly ?string $zipcode,
        public readonly array $positions,
        public readonly ?string $sourceId,
        public readonly ?\DateTimeImmutable $at,
        public readonly array $invalidFields,
    ) {
    }

    /**
     * @param array<mixed> $input
     */
    public static function parse(array $input, bool $backward, bool $allowAt = true): self
    {
        $invalid = [];

        $desired = null;
        if ($backward) {
            $value = $input['desiredDate'] ?? null;
            if (\is_string($value) && WorkCalendar::isDate($value)) {
                $desired = ScheduleCalculator::dateFromString($value);
            } else {
                $invalid[] = 'desiredDate';
            }
        }

        $countryIso = null;
        if (isset($input['countryIso'])) {
            if (\is_string($input['countryIso']) && preg_match('/^[a-z]{2}$/i', trim($input['countryIso'])) === 1) {
                $countryIso = strtoupper(trim($input['countryIso']));
            } else {
                $invalid[] = 'countryIso';
            }
        }

        $zipcode = null;
        if (isset($input['zipcode'])) {
            if (\is_string($input['zipcode']) || \is_int($input['zipcode'])) {
                $zipcode = trim((string) $input['zipcode']) ?: null;
            } else {
                $invalid[] = 'zipcode';
            }
        }

        $sourceId = null;
        if (isset($input['sourceId'])) {
            $sourceId = self::id($input['sourceId']);
            if ($sourceId === null) {
                $invalid[] = 'sourceId';
            }
        }

        $at = null;
        if (isset($input['at'])) {
            $at = $allowAt && \is_string($input['at']) ? self::moment($input['at']) : null;
            if ($at === null) {
                $invalid[] = 'at';
            }
        }

        $positions = [];
        $raw = $input['positions'] ?? [];
        if (!\is_array($raw) || !array_is_list($raw) || \count($raw) > self::MAX_POSITIONS) {
            $invalid[] = 'positions';
            $raw = [];
        }
        foreach ($raw as $index => $position) {
            $parsed = \is_array($position) ? self::position($position) : null;
            if ($parsed === null) {
                $invalid[] = 'positions.' . $index;
                continue;
            }
            $positions[] = $parsed;
        }

        return new self($desired, $countryIso, $zipcode, $positions, $sourceId, $at, $invalid);
    }

    public function isValid(): bool
    {
        return $this->invalidFields === [];
    }

    /**
     * @param array<mixed> $position
     *
     * @return array{key: string, lineItemId: ?string, productId: ?string, sourceId: ?string, deliveryKey: ?string, materialId: ?string, mensura: bool}|null
     */
    private static function position(array $position): ?array
    {
        $lineItemId = isset($position['lineItemId']) && \is_string($position['lineItemId']) && trim($position['lineItemId']) !== '' ? trim($position['lineItemId']) : null;
        $id = isset($position['id']) && (\is_string($position['id']) || \is_int($position['id'])) && trim((string) $position['id']) !== '' ? trim((string) $position['id']) : null;
        $productId = isset($position['productId']) ? self::id($position['productId']) : null;
        if (isset($position['productId']) && $productId === null) {
            return null;
        }
        $sourceId = isset($position['sourceId']) ? self::id($position['sourceId']) : null;
        if (isset($position['sourceId']) && $sourceId === null) {
            return null;
        }

        $configuration = \is_array($position['configuration'] ?? null) ? $position['configuration'] : [];
        $materialId = isset($configuration['materialId']) ? self::id($configuration['materialId']) : null;
        $deliveryKey = self::text($position['deliveryKey'] ?? null) ?? self::text($configuration['deliveryValue'] ?? null);

        $key = $lineItemId ?? $id ?? $productId;
        if ($key === null) {
            return null;
        }

        return [
            'key' => $key,
            'lineItemId' => $lineItemId,
            'productId' => $productId,
            'sourceId' => $sourceId,
            'deliveryKey' => $deliveryKey,
            'materialId' => $materialId,
            // Mensura-Konfiguration vorhanden = gefertigte Position (sonst evtl. Handelsware, termine.md 4.1)
            'mensura' => $configuration !== [],
        ];
    }

    private static function id(mixed $value): ?string
    {
        return \is_string($value) && preg_match('/^[0-9a-f]{32}$/i', $value) === 1 ? strtolower($value) : null;
    }

    private static function text(mixed $value): ?string
    {
        if (\is_int($value) || \is_float($value)) {
            $value = (string) $value;
        }

        return \is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function moment(string $value): ?\DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2})$/', $value) !== 1) {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }
}
