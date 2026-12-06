<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Translation;

use Shopware\Core\Framework\Adapter\Translation\AbstractTranslator;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Übersetzt ein Snippet in der Sprache des Verkaufskanal-Kontexts.
 *
 * Bei Store-API-Aufrufen stellt Shopware den Translator nicht auf die Kundensprache; nach der ersten Übersetzung im
 * Aufruf hat er ein Snippet-Set der Systemsprache (meist Englisch). Deshalb wird er immer kurz auf Kanal, Sprache und
 * Locale des Kontexts gestellt und danach zurückgestellt (injectSettings/resetInjection wie Shopwares MailService).
 * In der Storefront ist die Kontextsprache ohnehin die der Anfrage.
 */
final class ContextTranslator
{
    /**
     * @param array<string, mixed> $parameters
     */
    public static function trans(TranslatorInterface $translator, SalesChannelContext $context, string $id, array $parameters = []): string
    {
        return self::transFor(
            $translator,
            $context->getSalesChannelId(),
            $context->getLanguageId(),
            $context->getLanguageInfo()->localeCode,
            $context->getContext(),
            $id,
            $parameters,
        );
    }

    /**
     * Wie trans(), aber für Kanal, Sprache und Locale ohne Verkaufskanal-Kontext (z. B. einer Bestellung im Admin).
     *
     * @param array<string, mixed> $parameters
     */
    public static function transFor(
        TranslatorInterface $translator,
        string $salesChannelId,
        string $languageId,
        string $localeCode,
        Context $context,
        string $id,
        array $parameters = [],
    ): string {
        if (!$translator instanceof AbstractTranslator) {
            return $translator->trans($id, $parameters);
        }

        try {
            $translator->injectSettings($salesChannelId, $languageId, $localeCode, $context);

            return $translator->trans($id, $parameters);
        } finally {
            $translator->resetInjection();
        }
    }
}
