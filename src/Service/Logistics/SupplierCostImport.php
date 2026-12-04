<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Logistics;

/**
 * Startdaten aus der Lieferanten-Auswertung (CSV von `docs/werkzeuge/comdatek-auswertung.js`), reine PHP-Klasse.
 * Zerlegt die „Zusatzkosten“ je Auftrag nach Kostenarten (Vertrag logistik-vorschlaege.md 3.1) und liefert Eingaben
 * für `ShippingCostService::record()` (Herkunft `supplier_file`, Rang 2).
 *
 * Echte Kosten, Preise und Lieferantendaten stehen nur in der lokalen CSV und der lokalen Mapping-Datei, nie im
 * Repository (F3 a). Mapping (JSON):
 * `{ supplierKey, packagePrice, bulkyFrom, homeCountries: ["DE"], defaultDeliveryKey,
 *    services: [{ match, deliveryKey, price }], materials: [{ match, materialKey, calculationKey }] }`
 * `match` = Teiltext ohne Groß-/Kleinschreibung; der erste passende Eintrag gewinnt.
 */
final class SupplierCostImport
{
    public const COLUMNS = ['auftrag', 'datum', 'service', 'land', 'versand_ek', 'warenwert_ek', 'laengste_seite_mm', 'flaeche_m2', 'positionen', 'nur_aluverbund', 'materialien', 'warnungen'];

    public const DOCUMENT = 'supplier-import';

    /**
     * @param array<string, mixed> $mapping
     *
     * @return array{rows: list<array<string, mixed>>, orders: int, skipped: list<string>, warnings: list<string>}
     */
    public static function parse(string $csv, array $mapping, bool $includeWarned = false): array
    {
        $lines = preg_split('/\r\n|\n|\r/', trim($csv)) ?: [];
        $header = array_map(static fn (string $h): string => strtolower(trim($h)), str_getcsv((string) array_shift($lines), ';', '"', ''));
        $missing = array_diff(self::COLUMNS, $header);
        if ($missing !== []) {
            throw new \InvalidArgumentException('Spalten fehlen: ' . implode(', ', $missing));
        }

        $rows = [];
        $skipped = [];
        $warnings = [];
        $orders = 0;
        foreach ($lines as $number => $line) {
            if (trim($line) === '') {
                continue;
            }
            $values = str_getcsv($line, ';', '"', '');
            $record = array_combine($header, array_pad(\array_slice($values, 0, \count($header)), \count($header), ''));
            $reference = trim((string) $record['auftrag']);
            $label = $reference !== '' ? $reference : 'Zeile ' . ($number + 2);

            if (trim((string) $record['warnungen']) !== '' && !$includeWarned) {
                $skipped[] = $label . ': ' . trim((string) $record['warnungen']);
                continue;
            }
            $date = \DateTimeImmutable::createFromFormat('!d.m.Y', trim((string) $record['datum']));
            if ($reference === '' || $date === false) {
                $skipped[] = $label . ': Auftrag oder Datum fehlt';
                continue;
            }
            $total = self::number($record['versand_ek']);
            if ($total === null) {
                $skipped[] = $label . ': Zusatzkosten ohne Betrag';
                continue;
            }

            [$orderRows, $orderWarnings] = self::decompose($reference, $date->format('Y-m-d'), $record, $total, $mapping);
            foreach ($orderWarnings as $warning) {
                $warnings[] = $label . ': ' . $warning;
            }
            $rows = [...$rows, ...$orderRows];
            ++$orders;
        }

        return ['rows' => $rows, 'orders' => $orders, 'skipped' => $skipped, 'warnings' => $warnings];
    }

    /**
     * @param array<string, string> $record
     * @param array<string, mixed> $mapping
     *
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    public static function decompose(string $reference, string $date, array $record, float $total, array $mapping): array
    {
        $warnings = [];
        $service = self::match((string) $record['service'], $mapping['services'] ?? []);
        $material = self::match((string) $record['materialien'], $mapping['materials'] ?? []);
        if ($material === null) {
            $warnings[] = 'Material nicht zugeordnet';
        }

        $longest = self::number($record['laengste_seite_mm']);
        $cause = [
            'materialKey' => $material['materialKey'] ?? null,
            'calculationKey' => $material['calculationKey'] ?? null,
            'deliveryKey' => $service['deliveryKey'] ?? ($mapping['defaultDeliveryKey'] ?? null),
            'longestSide' => $longest !== null && $longest > 0 ? (int) round($longest) : null,
            'sqm' => self::number($record['flaeche_m2']) ?? 0.0,
            'positions' => max(1, (int) (self::number($record['positionen']) ?? 1)),
        ];

        $amounts = [];
        $homeCountries = array_map('strtoupper', (array) ($mapping['homeCountries'] ?? ['DE']));
        $country = strtoupper(trim((string) $record['land']));
        if ($country !== '' && $country !== '?' && !\in_array($country, $homeCountries, true)) {
            // Ausland läuft über die Auslandspauschale, nicht versteckt (LOGISTIKPAUSCHALE 3.1)
            $amounts['other'] = $total;
        } else {
            $rest = $total;
            if ($service !== null && is_numeric($service['price'] ?? null)) {
                $amounts['express'] = min($rest, (float) $service['price']);
                $rest -= $amounts['express'];
            }
            $package = is_numeric($mapping['packagePrice'] ?? null) ? (float) $mapping['packagePrice'] : 0.0;
            $amounts['base'] = min($rest, $package);
            $rest -= $amounts['base'];
            if ($rest > 0.004) {
                $bulkyFrom = is_numeric($mapping['bulkyFrom'] ?? null) ? (int) $mapping['bulkyFrom'] : 1200;
                $amounts[($cause['longestSide'] ?? 0) >= $bulkyFrom ? 'bulky' : 'quantity'] = $rest;
            }
        }

        $rows = [];
        foreach ($amounts as $costType => $amount) {
            // 0 € bleibt als Grundzeile stehen: der Auftrag zählt für Fallzahl und Bezugsgröße (z. B. frei geliefert)
            if ($amount <= 0 && $costType !== 'base') {
                continue;
            }
            $rows[] = [
                'externalReference' => $reference,
                'supplierKey' => \is_string($mapping['supplierKey'] ?? null) ? $mapping['supplierKey'] : null,
                'costType' => $costType,
                'amount' => round(max(0.0, $amount), 2),
                'origin' => 'supplier_file',
                'orderDate' => $date,
                'cause' => $cause,
                'document' => self::DOCUMENT,
            ];
        }

        return [$rows, $warnings];
    }

    /**
     * @param list<array<string, mixed>>|mixed $entries
     *
     * @return array<string, mixed>|null
     */
    private static function match(string $text, mixed $entries): ?array
    {
        if (!\is_array($entries)) {
            return null;
        }
        $text = mb_strtolower($text);
        foreach ($entries as $entry) {
            $needle = \is_array($entry) && \is_string($entry['match'] ?? null) ? mb_strtolower(trim($entry['match'])) : '';
            if ($needle !== '' && str_contains($text, $needle)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Zahl im deutschen Format der Auswertung („5,9“, „1.234,5“), leer = null.
     */
    public static function number(mixed $value): ?float
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
