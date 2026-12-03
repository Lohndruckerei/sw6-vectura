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
        yield 'Kennzeichen film schlägt die Liste' => [['ldMensura' => ['calculation' => 'aluverbund', 'material' => ['key' => 'alu-3mm', 'shippingClass' => 'film']]], false];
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

    public function testParseList(): void
    {
        self::assertSame(['a', 'b*', 'c'], PlateClassifier::parseList(" A, b* ;\n\nc, a "));
        self::assertSame([], PlateClassifier::parseList(null));
    }
}
