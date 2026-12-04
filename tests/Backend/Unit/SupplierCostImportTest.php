<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Logistics\LogisticsDataLoader;
use Lohndruckerei\Vectura\Service\Logistics\ShippingCostService;
use Lohndruckerei\Vectura\Service\Logistics\SupplierCostImport;
use PHPUnit\Framework\TestCase;

/**
 * Startdaten-Import (Vertrag logistik-vorschlaege.md 3.1, 5). Nur künstliche Aufträge, Preise und Schlüssel (F3 a):
 * keine echten Kosten oder Lieferantendaten im Repository.
 */
final class SupplierCostImportTest extends TestCase
{
    private const HEADER = 'auftrag;datum;service;land;versand_ek;warenwert_ek;laengste_seite_mm;flaeche_m2;positionen;nur_aluverbund;materialien;warnungen';

    /**
     * @return array<string, mixed>
     */
    private static function mapping(): array
    {
        return [
            'supplierKey' => 'test-lieferant',
            'packagePrice' => 4.0,
            'bulkyFrom' => 1200,
            'homeCountries' => ['DE'],
            'defaultDeliveryKey' => 'standard',
            'services' => [
                ['match' => 'Blitz', 'deliveryKey' => 'at-1', 'price' => 10.0],
                ['match' => 'Eil', 'deliveryKey' => 'express', 'price' => 6.0],
            ],
            'materials' => [
                ['match' => 'testschaum', 'materialKey' => 'test-schaum', 'calculationKey' => 'test-kalk'],
                ['match' => 'testplatte', 'materialKey' => 'test-platte', 'calculationKey' => null],
            ],
        ];
    }

    private static function csv(string ...$rows): string
    {
        return implode("\n", [self::HEADER, ...$rows]);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, float>
     */
    private static function amounts(array $rows, string $reference): array
    {
        $result = [];
        foreach ($rows as $row) {
            if ($row['externalReference'] === $reference) {
                $result[$row['costType']] = $row['amount'];
            }
        }
        ksort($result);

        return $result;
    }

    public function testDecomposition(): void
    {
        $result = SupplierCostImport::parse(self::csv(
            // Blitz-Service, lange Platte: Express 10, Grund 4, Rest Sperrgut
            't-1;01.10.2026;Blitz 24h;DE;25,5;100;1500;3,2;2;nein;"Testschaum 5 mm 1500 x 1000 mm x2";""',
            // Standard, kurz: Grund 4, Rest Menge
            't-2;02.10.2026;Standard;DE;9;50;800;12;1;nein;"Testplatte 800 x 600 mm x25";""',
            // frei geliefert: Grundzeile mit 0 € bleibt für die Fallzahl
            't-3;03.10.2026;Standard;DE;0;50;600;0,5;1;ja;"Testplatte 600 x 400 mm x2";""',
            // Ausland: alles „other“
            't-4;04.10.2026;Eilproduktion;AT;30;50;1500;2;1;nein;"Testschaum 1500 x 1000 mm x1";""',
            // Express teurer als die Zusatzkosten: nur Express
            't-5;05.10.2026;Eilproduktion;DE;5;50;500;1;1;nein;"Testplatte 500 x 500 mm x4";""',
        ), self::mapping());

        self::assertSame(5, $result['orders']);
        self::assertSame(['base' => 4.0, 'bulky' => 11.5, 'express' => 10.0], self::amounts($result['rows'], 't-1'));
        self::assertSame(['base' => 4.0, 'quantity' => 5.0], self::amounts($result['rows'], 't-2'));
        self::assertSame(['base' => 0.0], self::amounts($result['rows'], 't-3'));
        self::assertSame(['other' => 30.0], self::amounts($result['rows'], 't-4'));
        self::assertSame(['base' => 0.0, 'express' => 5.0], self::amounts($result['rows'], 't-5'));

        $first = $result['rows'][0];
        self::assertSame('supplier_file', $first['origin']);
        self::assertSame('2026-10-01', $first['orderDate']);
        self::assertSame('test-lieferant', $first['supplierKey']);
        self::assertSame(['materialKey' => 'test-schaum', 'calculationKey' => 'test-kalk', 'deliveryKey' => 'at-1', 'longestSide' => 1500, 'sqm' => 3.2, 'positions' => 2], $first['cause']);
        self::assertSame('standard', self::amountsCause($result['rows'], 't-2')['deliveryKey']);

        // jede Zeile ist eine gültige Eingabe für ShippingCostService::record()
        foreach ($result['rows'] as $row) {
            self::assertSame(2, ShippingCostService::normalize($row)['rank']);
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, mixed>
     */
    private static function amountsCause(array $rows, string $reference): array
    {
        foreach ($rows as $row) {
            if ($row['externalReference'] === $reference) {
                return $row['cause'];
            }
        }

        return [];
    }

    public function testSkipsWarnedAndBrokenRows(): void
    {
        $csv = self::csv(
            't-1;01.10.2026;Standard;DE;9;50;800;1;1;nein;"Testplatte";"Pos 1: Format unlesbar"',
            ';01.10.2026;Standard;DE;9;50;800;1;1;nein;"Testplatte";""',
            't-3;01.10.2026;Standard;DE;;50;800;1;1;nein;"Testplatte";""',
            't-4;01.10.2026;Standard;DE;9;50;800;1;1;nein;"Unbekannt";""',
        );
        $result = SupplierCostImport::parse($csv, self::mapping());

        self::assertSame(1, $result['orders']);
        self::assertSame(3, \count($result['skipped']));
        self::assertSame(['t-4: Material nicht zugeordnet'], $result['warnings']);
        self::assertNull($result['rows'][0]['cause']['materialKey']);

        $withWarned = SupplierCostImport::parse($csv, self::mapping(), true);
        self::assertSame(2, $withWarned['orders']);
    }

    public function testMissingColumns(): void
    {
        $message = null;
        try {
            SupplierCostImport::parse("auftrag;datum\nt-1;01.10.2026", self::mapping());
        } catch (\InvalidArgumentException $e) {
            $message = $e->getMessage();
        }
        self::assertTrue(\is_string($message) && str_contains($message, 'versand_ek'));
    }

    public function testNumbers(): void
    {
        self::assertSame(5.9, SupplierCostImport::number('5,9'));
        self::assertSame(1234.5, SupplierCostImport::number('1.234,5'));
        self::assertSame(1200.0, SupplierCostImport::number('1200'));
        self::assertNull(SupplierCostImport::number(''));
        self::assertNull(SupplierCostImport::number('kostenlos'));
    }

    public function testImportedRowBecomesPosition(): void
    {
        $position = LogisticsDataLoader::importPosition('ext:t-1', '2026-10-01', ['materialKey' => 'test-schaum', 'deliveryKey' => 'at-1', 'longestSide' => 1500, 'sqm' => 3.2, 'positions' => 2]);

        self::assertSame('test-schaum', $position['materialKey']);
        self::assertSame(2, $position['count']);
        self::assertSame([], $position['lines']);
    }
}
