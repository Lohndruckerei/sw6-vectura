<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Fake;

use Shopware\Core\Framework\Adapter\Translation\AbstractTranslator;
use Shopware\Core\Framework\Context;
use Symfony\Component\Translation\MessageCatalogue;
use Symfony\Component\Translation\MessageCatalogueInterface;

/**
 * Translator wie Shopwares: ohne Einstellung Englisch (System), nach injectSettings in der Sprache des Kanals.
 * Merkt sich jede Umstellung und das Zurückstellen.
 */
final class FakeShopwareTranslator extends AbstractTranslator
{
    private string $locale = 'en-GB';

    private ?string $snippetSetId = null;

    /** @var list<array{string, string, string}> */
    public array $injected = [];

    public bool $reset = false;

    /**
     * @param array<string, array<string, string>> $texts Schlüssel => [Locale => Text]
     */
    public function __construct(private readonly array $texts)
    {
    }

    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        $text = $this->texts[$id][$locale ?? $this->locale] ?? $id;

        return strtr($text, array_map('strval', $parameters));
    }

    public function injectSettings(string $salesChannelId, string $languageId, string $locale, Context $context): void
    {
        $this->injected[] = [$salesChannelId, $languageId, $locale];
        $this->locale = $locale;
        $this->snippetSetId = 'kanal-set';
    }

    public function resetInjection(): void
    {
        $this->reset = true;
        $this->locale = 'en-GB';
        $this->snippetSetId = null;
    }

    public function getSnippetSetId(?string $locale = null): ?string
    {
        return $this->snippetSetId;
    }

    /**
     * Wie nach einer ersten Übersetzung im selben Aufruf: Snippet-Set schon gesetzt.
     */
    public function presetSnippetSet(string $locale): void
    {
        $this->locale = $locale;
        $this->snippetSetId = 'request-set';
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    public function getCatalogue(?string $locale = null): MessageCatalogueInterface
    {
        return new MessageCatalogue($locale ?? $this->locale);
    }

    public function getCatalogues(): array
    {
        return [];
    }

    public function getDecorated(): AbstractTranslator
    {
        return $this;
    }

    public function trace(string $key, \Closure $param)
    {
        return $param();
    }

    public function getTrace(string $key): array
    {
        return [];
    }
}
