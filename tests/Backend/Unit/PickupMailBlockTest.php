<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Migration\Migration1796688000PickupOrderConfirmationMail;
use Lohndruckerei\Vectura\Migration\Migration1796774400PickupMailBlockVersion2;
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
    private static function render(string $template, ?array $pickup, string $method = 'ld_vectura_pickup', bool $html = true, string $description = ''): string
    {
        $twig = new Environment(new ArrayLoader(['t' => $template]), ['autoescape' => $html ? 'html' : false]);
        if (class_exists(\Twig\Extra\Intl\IntlExtension::class)) {
            $twig->addExtension(new \Twig\Extra\Intl\IntlExtension());
        }

        return $twig->render('t', [
            'delivery' => ['shippingMethod' => ['translated' => ['name' => 'Abholung']]],
            'order' => [
                'customFields' => $pickup === null ? null : ['ld_vectura_pickup' => $pickup],
                'deliveries' => ['first' => ['shippingMethod' => ['technicalName' => $method, 'translated' => ['description' => $description]]]],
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
    private static function pickup(?string $address = "Lohndruckerei XXL GmbH\nNimrodstr. 9 / Gebäude 5\n90441 Nürnberg", ?string $date = null): array
    {
        return ['schema' => 1, 'address' => $address, 'hint' => 'Abholung nach Fertigstellung, wir melden uns.', 'hintKey' => 'ldVectura.cart.pickupHint', 'date' => $date];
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
        self::assertTrue(str_contains($plain, "\nAbholadresse:\nMüller & Co\nNimrodstr. 9\nAbholung nach Fertigstellung, wir melden uns.\n\n"), 'Leerzeile davor und danach');

        $missing = self::render($content['content_html'], self::pickup(null));
        self::assertTrue(str_contains($missing, 'Die Abholadresse teilen wir Ihnen mit'));

        self::assertFalse(str_contains(self::render($content['content_html'], null), 'Abholadresse'));
        self::assertFalse(str_contains(self::render($content['content_html'], self::pickup(), 'dhl'), 'Abholadresse'), 'später umgestellte Versandart');
        self::assertFalse(str_contains(self::render($content['content_plain'], null, 'x', false), 'Abholadresse'));
    }

    public function testHintOnlyOnceAndReadyDate(): void
    {
        $content = Migration1796688000PickupOrderConfirmationMail::insertion(self::row());
        self::assertTrue($content !== null);
        $description = '<p>Abholung nach Fertigstellung, wir melden uns.</p>';

        $html = self::render($content['content_html'], self::pickup(), 'ld_vectura_pickup', true, $description);
        self::assertTrue(str_contains($html, 'Abholadresse:'));
        self::assertFalse(str_contains($html, 'Abholung nach Fertigstellung'), 'steht schon in der Beschreibung der Versandart');

        $plain = self::render($content['content_plain'], self::pickup(), 'ld_vectura_pickup', false, $description);
        self::assertFalse(str_contains($plain, 'Abholung nach Fertigstellung'));
        self::assertTrue(str_ends_with(rtrim($plain, ' '), "90441 Nürnberg\n\nRechnungsadresse:\n"), 'Leerzeile vor Rechnungsadresse');

        if (class_exists(\Twig\Extra\Intl\IntlExtension::class)) {
            $dated = self::render($content['content_html'], self::pickup(null, '2026-12-14'));
            self::assertTrue(str_contains($dated, 'Abholbereit ab 14.12.2026<br>'));
            $en = Migration1796688000PickupOrderConfirmationMail::insertion(self::row(['locale' => 'en-GB']));
            self::assertTrue($en !== null && str_contains(self::render($en['content_plain'], self::pickup(null, '2026-12-14'), 'ld_vectura_pickup', false), 'Ready for pickup from 14 Dec 2026'));
        }
    }

    public function testUpgradeReplacesUnchangedVersionOne(): void
    {
        $v1 = [
            'content_html' => PickupMailBlock::insert(self::HTML, PickupMailBlock::htmlV1('de-DE')),
            'content_plain' => PickupMailBlock::insert(self::PLAIN, PickupMailBlock::plainV1('de-DE')),
        ];
        $upgraded = Migration1796774400PickupMailBlockVersion2::upgrade(self::row($v1));

        self::assertTrue($upgraded !== null);
        self::assertSame(Migration1796688000PickupOrderConfirmationMail::insertion(self::row()), $upgraded, 'gleich wie Neuinstallation');
        self::assertNull(Migration1796774400PickupMailBlockVersion2::upgrade(self::row($upgraded)), 'Fassung 2 bleibt');
        self::assertNull(Migration1796774400PickupMailBlockVersion2::upgrade(self::row($v1 + ['updated_at' => '2026-12-05 08:00:00.000'])), 'bearbeitet');

        $edited = $v1;
        $edited['content_html'] = str_replace('<strong>Abholadresse:</strong>', '<b>Abholung:</b>', $v1['content_html']);
        $partly = Migration1796774400PickupMailBlockVersion2::upgrade(self::row($edited));
        self::assertTrue($partly !== null);
        self::assertSame($edited['content_html'], $partly['content_html'], 'von Hand geänderter Block bleibt');
        self::assertSame($upgraded['content_plain'], $partly['content_plain']);

        self::assertNull(Migration1796774400PickupMailBlockVersion2::upgrade(self::row()), 'ohne Block nichts zu tun');
    }

    public function testHintOmittedForDifferentDescription(): void
    {
        $content = Migration1796688000PickupOrderConfirmationMail::insertion(self::row());
        self::assertTrue($content !== null);
        $description = 'Abholung nach Fertigstellung in unserer Produktion, wir melden uns. Nur möglich, wenn alle Positionen abholbar sind.';

        foreach (['content_html' => true, 'content_plain' => false] as $part => $html) {
            $withDescription = self::render($content[$part], self::pickup(), 'ld_vectura_pickup', $html, $description);
            self::assertTrue(str_contains($withDescription, 'Abholadresse:'), $part);
            self::assertFalse(str_contains($withDescription, 'Abholung nach Fertigstellung, wir melden uns.'), $part . ': Beschreibung steht schon darüber');

            $withoutDescription = self::render($content[$part], self::pickup(), 'ld_vectura_pickup', $html, " <p> </p> ");
            self::assertTrue(str_contains($withoutDescription, 'Abholung nach Fertigstellung, wir melden uns.'), $part . ': leere Beschreibung');
        }
    }

    public function testUpgradeFromVersionTwo(): void
    {
        $v2 = [
            'content_html' => PickupMailBlock::insert(self::HTML, PickupMailBlock::htmlV2('en-GB')),
            'content_plain' => PickupMailBlock::insert(self::PLAIN, PickupMailBlock::plainV2('en-GB')),
            'locale' => 'en-GB',
        ];
        $upgraded = Migration1796774400PickupMailBlockVersion2::upgrade(self::row($v2));

        self::assertSame(Migration1796688000PickupOrderConfirmationMail::insertion(self::row(['locale' => 'en-GB'])), $upgraded);
        self::assertNull(Migration1796774400PickupMailBlockVersion2::upgrade(self::row($upgraded + ['locale' => 'en-GB'])), 'aktuelle Fassung bleibt');
        self::assertTrue(PickupMailBlock::htmlV2('de-DE') !== PickupMailBlock::html('de-DE'));
    }

    public function testVersionThreeUpgradesToHoursVersion(): void
    {
        $v3 = [
            'content_html' => PickupMailBlock::insert(self::HTML, PickupMailBlock::htmlV3('de-DE')),
            'content_plain' => PickupMailBlock::insert(self::PLAIN, PickupMailBlock::plainV3('de-DE')),
        ];
        $upgraded = Migration1796774400PickupMailBlockVersion2::upgrade(self::row($v3));

        self::assertTrue($upgraded !== null);
        self::assertSame(Migration1796688000PickupOrderConfirmationMail::insertion(self::row()), $upgraded);
        self::assertTrue(str_contains($upgraded['content_html'], 'lvPickup.hours') && str_contains($upgraded['content_plain'], 'lvPickup.hours'));
        self::assertFalse(str_contains($v3['content_html'], 'lvPickup.hours'));
        self::assertNull(Migration1796774400PickupMailBlockVersion2::upgrade(self::row($upgraded)), 'Fassung 4 bleibt');
    }
}
