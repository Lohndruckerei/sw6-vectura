<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Cart\PlateClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlateClassifierTest extends TestCase
{
    private static function classifier(): PlateClassifier
    {
        return PlateClassifier::fromConfig(
            "aluverbund, acryl;\nhartschaum*",
            'magnetfolie-starr',
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function payloads(): iterable
    {
        yield 'Aluverbund über Kalkulation' => [['ldMensura' => ['calculation' => 'aluverbund', 'material' => ['key' => 'alu-3mm']]], true];
        yield 'Hartschaum über Anfang' => [['ldMensura' => ['calculation' => 'hartschaum-5-10']], true];
        yield 'Banner ist keine Platte' => [['ldMensura' => ['calculation' => 'banner', 'material' => ['key' => 'frontlit']]], false];
        yield 'Material aus der Zusatzliste' => [['ldMensura' => ['calculation' => 'folie', 'material' => ['key' => 'Magnetfolie-Starr']]], true];
        yield 'Kennzeichen plate hat Vorrang' => [['ldMensura' => ['calculation' => 'banner', 'shippingClass' => 'plate']], true];
        yield 'Versandklasse roll schlägt die Liste' => [['ldMensura' => ['calculation' => 'aluverbund', 'material' => ['key' => 'alu-3mm', 'shippingClass' => 'roll']]], false];
        yield 'Versandklasse flat ist keine Platte' => [['ldMensura' => ['calculation' => 'aluverbund', 'shippingClass' => 'flat']], false];
        yield 'Versandklasse parcel ist keine Platte' => [['ldMensura' => ['calculation' => 'acryl', 'shippingClass' => 'PARCEL']], false];
        yield 'unbekannte Versandklasse: Rückfall auf die Liste' => [['ldMensura' => ['calculation' => 'aluverbund', 'shippingClass' => 'film']], true];
        yield 'Versandklasse null: Rückfall auf die Liste' => [['ldMensura' => ['calculation' => 'banner', 'shippingClass' => null]], false];
        yield 'ohne Mensura keine Platte' => [['productNumber' => 'SW10001'], false];
        yield 'leerer Payload' => [[], false];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('payloads')]
    public function testIsPlate(array $payload, bool $expected): void
    {
        self::assertSame($expected, self::classifier()->isPlate($payload));
    }

    public function testLongestSide(): void
    {
        self::assertSame(1250, PlateClassifier::longestSideMm(['ldMensura' => ['longestSide' => 1249.2]]));
        self::assertSame(800, PlateClassifier::longestSideMm(['ldMensura' => ['longestSide' => '800']]));
        self::assertNull(PlateClassifier::longestSideMm(['ldMensura' => ['longestSide' => 0]]));
        self::assertNull(PlateClassifier::longestSideMm(['ldMensura' => ['calculation' => 'acryl']]));
        self::assertNull(PlateClassifier::longestSideMm([]));
    }

    public function testParseList(): void
    {
        self::assertSame(['a', 'b*', 'c'], PlateClassifier::parseList(" A, b* ;\n\nc, a "));
        self::assertSame([], PlateClassifier::parseList(null));
    }
}
