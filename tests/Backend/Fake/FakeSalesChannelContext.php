<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Fake;

use Shopware\Core\Checkout\Shipping\ShippingMethodEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\SalesChannelApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SalesChannel\Context\LanguageInfo;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;

/**
 * Schlanker SalesChannelContext für Unit-Tests (ohne Konstruktor): Kanal, Sprache, Locale, Versandart.
 */
final class FakeSalesChannelContext
{
    public const CHANNEL = '0190a0b0c0d0e0f00000000000000006';

    public const GERMAN = '0190a0b0c0d0e0f000000000000000de';

    public static function create(string $shippingMethodId = '0190a0b0c0d0e0f000000000000000aa', string $locale = 'de-DE', string $languageId = self::GERMAN): SalesChannelContext
    {
        $method = new ShippingMethodEntity();
        $method->setId($shippingMethodId);
        $channel = new SalesChannelEntity();
        $channel->setId(self::CHANNEL);

        $context = (new \ReflectionClass(SalesChannelContext::class))->newInstanceWithoutConstructor();
        foreach ([
            'shippingMethod' => $method,
            'salesChannel' => $channel,
            'context' => new Context(new SalesChannelApiSource(self::CHANNEL), [], Defaults::CURRENCY, array_values(array_unique([$languageId, Defaults::LANGUAGE_SYSTEM]))),
        ] as $name => $value) {
            (new \ReflectionProperty(SalesChannelContext::class, $name))->setValue($context, $value);
        }
        $context->setLanguageInfo(new LanguageInfo('Kanal', $locale));

        return $context;
    }
}
