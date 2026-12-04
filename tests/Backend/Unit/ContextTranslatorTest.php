<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Cart\VecturaCartProcessor;
use Lohndruckerei\Vectura\Service\Translation\ContextTranslator;
use Lohndruckerei\Vectura\Tests\Backend\Fake\FakeSalesChannelContext;
use Lohndruckerei\Vectura\Tests\Backend\Fake\FakeShopwareTranslator;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;

/**
 * Texte im Warenkorb in der Sprache des Kanals, auch bei der Store-API (Translator steht dort auf der Systemsprache).
 */
final class ContextTranslatorTest extends TestCase
{
    private static function translator(): FakeShopwareTranslator
    {
        return new FakeShopwareTranslator(['ldVectura.cart.formatSurcharge' => [
            'de-DE' => 'Verpackung mit Kantenschutz (längste Seite %length% mm)',
            'en-GB' => 'Packaging with edge protection (longest side %length% mm)',
        ]]);
    }

    public function testSurchargeLabelInChannelLanguage(): void
    {
        $translator = self::translator();

        // Store-API: Kanal Deutsch, Translator Englisch → deutsche Bezeichnung
        $label = VecturaCartProcessor::surchargeLabel($translator, FakeSalesChannelContext::create(), 600);
        self::assertSame('Verpackung mit Kantenschutz (längste Seite 600 mm)', $label);
        self::assertSame([[FakeSalesChannelContext::CHANNEL, FakeSalesChannelContext::GERMAN, 'de-DE']], $translator->injected);
        self::assertTrue($translator->reset);
        self::assertSame('en-GB', $translator->getLocale());
    }

    public function testAfterEarlierTranslation(): void
    {
        // im selben Aufruf schon englisch übersetzt (Snippet-Set gesetzt): trotzdem Deutsch, Tausenderpunkt deutsch
        $translator = self::translator();
        $translator->presetSnippetSet('en-GB');

        self::assertSame('Verpackung mit Kantenschutz (längste Seite 1.400 mm)', VecturaCartProcessor::surchargeLabel($translator, FakeSalesChannelContext::create(), 1400));
    }

    public function testEnglishChannelStaysEnglish(): void
    {
        $context = FakeSalesChannelContext::create(locale: 'en-GB', languageId: Defaults::LANGUAGE_SYSTEM);

        self::assertSame('Packaging with edge protection (longest side 600 mm)', VecturaCartProcessor::surchargeLabel(self::translator(), $context, 600));
    }

    public function testPlainTranslatorWithoutInjection(): void
    {
        $plain = new class implements \Symfony\Contracts\Translation\TranslatorInterface {
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $id . ':' . ($parameters['%n%'] ?? '');
            }

            public function getLocale(): string
            {
                return 'de-DE';
            }
        };

        self::assertSame('a.b:3', ContextTranslator::trans($plain, FakeSalesChannelContext::create(), 'a.b', ['%n%' => '3']));
    }
}
