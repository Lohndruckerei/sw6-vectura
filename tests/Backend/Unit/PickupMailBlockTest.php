<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Migration\Migration1796688000PickupOrderConfirmationMail;
use Lohndruckerei\Vectura\Service\Mail\PickupMailBlock;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * Abholungs-Block in der Bestellbestätigung: Einfügen nur in unveränderte Vorlagen, Rückbau nur des markierten Blocks.
 */
final class PickupMailBlockTest extends TestCase
{
    /** Ausschnitt der Shopware-Standardvorlage (HTML, 6.7) rund um den Anker */
    private const HTML = "        {% if delivery %}\n"
        . "            <strong>Gewählte Versandart:</strong> {{ delivery.shippingMethod.translated.name }}<br>\n"
        . "            <br>\n"
        . "        {% endif %}\n"
        . "\n"
        . "        {% set billingAddress = order.addresses.get(order.billingAddressId) %}\n"
        . "        <strong>Rechnungsadresse:</strong><br>\n";

    private const PLAIN = "{% if delivery %}\n"
        . "Gewählte Versandart: {{ delivery.shippingMethod.translated.name }}\n"
        . "{% endif %}\n"
        . "{% set billingAddress = order.addresses.get(order.billingAddressId) %}\n"
        . "Rechnungsadresse:\n";

    /**
     * @return array<string, mixed>
     */
    private static function row(array $overrides = []): array
    {
        return $overrides + ['content_html' => self::HTML, 'content_plain' => self::PLAIN, 'updated_at' => null, 'locale' => 'de-DE'];
    }

    /**
     * @param array<string, mixed>|null $pickup
     */
    private static function render(string $template, ?array $pickup, string $method = 'ld_vectura_pickup', bool $html = true): string
    {
        $twig = new Environment(new ArrayLoader(['t' => $template]), ['autoescape' => $html ? 'html' : false]);

        return $twig->render('t', [
            'delivery' => ['shippingMethod' => ['translated' => ['name' => 'Abholung']]],
            'order' => [
                'customFields' => $pickup === null ? null : ['ld_vectura_pickup' => $pickup],
                'deliveries' => ['first' => ['shippingMethod' => ['technicalName' => $method]]],
                'addresses' => new class {
                    public function get(?string $id): array
                    {
                        return [];
                    }
                },
                'billingAddressId' => 'x',
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function pickup(?string $address = "Lohndruckerei XXL GmbH\nNimrodstr. 9 / Gebäude 5\n90441 Nürnberg"): array
    {
        return ['schema' => 1, 'address' => $address, 'hint' => 'Abholung nach Fertigstellung, wir melden uns.', 'hintKey' => 'ldVectura.cart.pickupHint', 'date' => null];
    }

    public function testInsertsBeforeAnchorInUnchangedTemplate(): void
    {
        $content = Migration1796688000PickupOrderConfirmationMail::insertion(self::row());

        self::assertTrue($content !== null);
        $html = $content['content_html'];
        self::assertSame(1, substr_count($html, 'ld-vectura-pickup:start'));
        self::assertTrue(strpos($html, 'ld-vectura-pickup:end') < strpos($html, PickupMailBlock::ANCHOR));
        self::assertTrue(strpos($html, 'Gewählte Versandart') < strpos($html, 'ld-vectura-pickup:start'));
        self::assertTrue(str_contains($html, '        ' . PickupMailBlock::ANCHOR), 'Anker behält seine Einrückung');
        self::assertTrue(str_contains($html, 'Abholadresse:'));
        self::assertTrue(str_contains($content['content_plain'], "Abholadresse:\n"));
    }

    public function testEnglishTextsForOtherLocales(): void
    {
        $content = Migration1796688000PickupOrderConfirmationMail::insertion(self::row(['locale' => 'en-GB']));

        self::assertTrue($content !== null && str_contains($content['content_html'], 'Pickup address:'));
        self::assertFalse(str_contains($content['content_html'], 'Abholadresse:'));
    }

    public function testAlreadyPresentIsLeftAlone(): void
    {
        $once = Migration1796688000PickupOrderConfirmationMail::insertion(self::row());
        self::assertTrue($once !== null);

        self::assertNull(Migration1796688000PickupOrderConfirmationMail::insertion(self::row($once)));
        self::assertNull(PickupMailBlock::insert($once['content_html'], PickupMailBlock::html('de-DE')));
    }

    public function testMissingOrAmbiguousAnchorIsLeftAlone(): void
    {
        $noAnchor = str_replace(PickupMailBlock::ANCHOR, '{% set billingAddress = order.billingAddress %}', self::HTML);
        self::assertNull(Migration1796688000PickupOrderConfirmationMail::insertion(self::row(['content_html' => $noAnchor])));

        $twice = self::HTML . PickupMailBlock::ANCHOR . "\n";
        self::assertNull(PickupMailBlock::insert($twice, PickupMailBlock::html('de-DE')));

        // Anker nur im Text-Teil: auch HTML bleibt unverändert (beide Fassungen nur zusammen)
        $noAnchorPlain = str_replace(PickupMailBlock::ANCHOR, '', self::PLAIN);
        self::assertNull(Migration1796688000PickupOrderConfirmationMail::insertion(self::row(['content_plain' => $noAnchorPlain])));
    }

    public function testEditedTemplateIsLeftAlone(): void
    {
        self::assertNull(Migration1796688000PickupOrderConfirmationMail::insertion(self::row(['updated_at' => '2026-11-30 10:00:00.000'])));
    }

    public function testRemoveRestoresOriginalAndKeepsOwnChanges(): void
    {
        $content = Migration1796688000PickupOrderConfirmationMail::insertion(self::row());
        self::assertTrue($content !== null);

        self::assertSame(self::HTML, PickupMailBlock::remove($content['content_html']));
        self::assertSame(self::PLAIN, PickupMailBlock::remove($content['content_plain']));

        $edited = str_replace('Rechnungsadresse:', 'Rechnung an:', $content['content_html']);
        self::assertSame(str_replace('Rechnungsadresse:', 'Rechnung an:', self::HTML), PickupMailBlock::remove($edited));

        self::assertNull(PickupMailBlock::remove(self::HTML));
        self::assertNull(PickupMailBlock::remove(PickupMailBlock::MARKER_START . "\nohne Ende"));
    }

    public function testRendersAddressAndHintOnlyForPickup(): void
    {
        $content = Migration1796688000PickupOrderConfirmationMail::insertion(self::row());
        self::assertTrue($content !== null);

        $html = self::render($content['content_html'], self::pickup("Müller & Co\nNimrodstr. 9"));
        self::assertTrue(str_contains($html, '<strong>Abholadresse:</strong><br>'));
        self::assertTrue(str_contains($html, "Müller &amp; Co<br />\nNimrodstr. 9<br>"));
        self::assertTrue(str_contains($html, 'Abholung nach Fertigstellung, wir melden uns.<br>'));
        self::assertFalse(str_contains($html, 'ld-vectura-pickup'), 'Marker sind Twig-Kommentare');

        $plain = self::render($content['content_plain'], self::pickup("Müller & Co\nNimrodstr. 9"), 'ld_vectura_pickup', false);
        self::assertTrue(str_contains($plain, "Abholadresse:\nMüller & Co\nNimrodstr. 9\nAbholung nach Fertigstellung, wir melden uns.\n"));

        $missing = self::render($content['content_html'], self::pickup(null));
        self::assertTrue(str_contains($missing, 'Die Abholadresse teilen wir Ihnen mit'));

        self::assertFalse(str_contains(self::render($content['content_html'], null), 'Abholadresse'));
        self::assertFalse(str_contains(self::render($content['content_html'], self::pickup(), 'dhl'), 'Abholadresse'), 'später umgestellte Versandart');
        self::assertFalse(str_contains(self::render($content['content_plain'], null, 'x', false), 'Abholadresse'));
    }
}
