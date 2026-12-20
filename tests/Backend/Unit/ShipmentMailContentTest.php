<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Migration\Migration1796601600ShipmentMailPositions;
use Lohndruckerei\Vectura\Service\Mail\PickupReadyMailContent;
use Lohndruckerei\Vectura\Service\Mail\ShipmentMailContent;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * Versandmail mit Positionen (Vertrag sendungen.md 5.2) und Aktualisierung nur unveränderter Vorlagen.
 */
final class ShipmentMailContentTest extends TestCase
{
    /**
     * @param array<string, mixed> $values
     */
    private static function render(string $template, array $values): string
    {
        return (new Environment(new ArrayLoader(['t' => $template])))->render('t', $values);
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(bool $withPositions = true): array
    {
        $values = [
            'order' => ['orderNumber' => '10001', 'orderCustomer' => ['firstName' => 'Test', 'lastName' => 'Kunde', 'salutation' => null]],
            'trackingCodes' => ['TEST0001'],
            'trackingUrls' => ['https://carrier.example/TEST0001'],
        ];
        if ($withPositions) {
            $values['positions'] = [
                ['orderLineItemId' => 'a', 'positionNumber' => '10001 - 1', 'label' => 'Testplakat A1', 'productNumber' => 'TEST-1', 'quantity' => 2],
                ['orderLineItemId' => 'b', 'label' => 'Testbanner', 'productNumber' => null, 'quantity' => 1],
            ];
        }

        return $values;
    }

    public function testGermanListsPositions(): void
    {
        $content = ShipmentMailContent::german();
        $html = self::render($content['content_html'], self::values());
        $plain = self::render($content['content_plain'], self::values());

        self::assertTrue(str_contains($html, 'In dieser Sendung:'));
        // Positionsnummer „Best.-Nr. - Pos.“ vorweg (sendungen.md 5.5), ohne Nummer wie bisher
        self::assertTrue(str_contains($html, '<li>10001 - 1: 2 × Testplakat A1</li>'));
        self::assertTrue(str_contains($plain, "- 10001 - 1: 2 × Testplakat A1\n- 1 × Testbanner\n"));
        self::assertTrue(str_contains($plain, '- TEST0001: https://carrier.example/TEST0001'));
    }

    public function testEnglishListsPositions(): void
    {
        $content = ShipmentMailContent::english();
        $plain = self::render($content['content_plain'], self::values());

        self::assertTrue(str_contains($plain, "In this shipment:\n- 10001 - 1: 2 × Testplakat A1\n- 1 × Testbanner\n"));
    }

    public function testUnknownQuantityShowsAdditionalParcel(): void
    {
        // weiteres Paket ohne Stückzahl (vec-22-1 b): ohne Menge, Sendungsnummer und Link wie bisher
        $values = self::values();
        $values['positions'] = [['orderLineItemId' => 'a', 'positionNumber' => '10001 - 1', 'label' => 'Aluverbund (Mensura-Demo)', 'productNumber' => null, 'quantity' => null, 'quantityUnknown' => true]];
        foreach ([[ShipmentMailContent::german(), '10001 - 1: weiteres Paket zu: Aluverbund (Mensura-Demo)'], [ShipmentMailContent::english(), '10001 - 1: additional parcel for: Aluverbund (Mensura-Demo)']] as [$content, $text]) {
            $html = self::render($content['content_html'], $values);
            $plain = self::render($content['content_plain'], $values);
            self::assertTrue(str_contains($html, '<li>' . $text . '</li>'));
            self::assertTrue(str_contains($plain, '- ' . $text . "\n"));
            self::assertFalse(str_contains($plain, '×'));
            self::assertTrue(str_contains($plain, 'https://carrier.example/TEST0001'));
        }
    }

    public function testSubjectsFitColumn(): void
    {
        // mail_template_translation.subject ist VARCHAR(255) (Shop-Test kern/reklamation: Migration brach ab)
        foreach ([ShipmentMailContent::german(), ShipmentMailContent::english(), PickupReadyMailContent::german(), PickupReadyMailContent::english()] as $content) {
            self::assertTrue(mb_strlen($content['subject']) <= 255, $content['subject'] . ' (' . mb_strlen($content['subject']) . ')');
        }
    }

    public function testReplacementDeliveryForComplaint(): void
    {
        // Ersatzsendung (sendungen.md 7.5): Betreff und erste Zeile mit Reklamation
        $values = ['shipment' => ['complaintId' => 'c-1', 'complaintNumber' => 'REKLA_10001 - 1'], 'complaintId' => 'c-1', 'complaintNumber' => 'REKLA_10001 - 1'] + self::values();
        $de = ShipmentMailContent::german();
        self::assertSame('Ersatzlieferung zu Reklamation REKLA_10001 - 1, Bestellung 10001', self::render($de['subject'], $values));
        // Zeilenumbruch nach der Ersatz-Zeile (Shop-Test 10366)
        self::assertTrue(str_contains(self::render($de['content_plain'], $values), "Ersatzlieferung zu Reklamation REKLA_10001 - 1 (Bestellung 10001): Der Ersatz ist unterwegs.\nIn dieser Sendung:\n"));
        self::assertTrue(str_contains(self::render(ShipmentMailContent::english()['content_plain'], $values), "(order 10001): the replacement is on its way.\nIn this shipment:\n"));
        self::assertTrue(str_contains(self::render($de['content_html'], $values), '<p>Ersatzlieferung zu Reklamation REKLA_10001 - 1 (Bestellung 10001)'));
        $en = ShipmentMailContent::english();
        self::assertSame('Replacement delivery for complaint REKLA_10001 - 1, order 10001', self::render($en['subject'], $values));

        // ohne Nummer
        $values['shipment']['complaintNumber'] = null;
        $values['complaintNumber'] = null;
        self::assertSame('Ersatzlieferung zur Bestellung 10001', self::render($de['subject'], $values));
        self::assertSame('Replacement delivery for order 10001', self::render($en['subject'], $values));

        // normale Sendung wie bisher
        $normal = ['shipment' => ['complaintId' => null]] + self::values();
        self::assertSame('Bestellung Nr. 10001: unterwegs', self::render($de['subject'], $normal));
        self::assertSame('Bestellung Nr. 10001: unterwegs', self::render($de['subject'], self::values()));
        self::assertTrue(str_contains(self::render($de['content_plain'], self::values()), "Ihre Bestellung Nr. 10001 ist teilweise unterwegs; weitere Sendungen folgen.\nIn dieser Sendung:\n"));

        // letzte Sendung (Mail-Wert `orderCompleted`, Testtag B15): Abschluss-Fassung
        $done = ['orderCompleted' => true] + self::values();
        self::assertSame('Bestellung Nr. 10001: komplett versandt', self::render($de['subject'], $done));
        self::assertTrue(str_contains(self::render($de['content_plain'], $done), 'Mit dieser Sendung ist Ihre Bestellung Nr. 10001 vollständig unterwegs.'));
        self::assertSame('Order no. 10001: shipped in full', self::render($en['subject'], $done));
    }

    public function testWithoutPositionsBlockIsLeftOut(): void
    {
        // z. B. ein Flow, der vor dem Update verzögert gespeichert wurde
        $plain = self::render(ShipmentMailContent::german()['content_plain'], self::values(false));

        self::assertFalse(str_contains($plain, 'In dieser Sendung'));
        self::assertTrue(str_contains($plain, 'TEST0001'));
    }

    public function testOnlyUnchangedTemplatesAreReplaced(): void
    {
        // aktuelle Fassung ist keine alte (sonst liefe die Migration jedes Mal)
        foreach ([ShipmentMailContent::german(), ShipmentMailContent::english()] as $content) {
            self::assertFalse(\in_array(ShipmentMailContent::fingerprint($content), [...ShipmentMailContent::PREVIOUS_VERSIONS['de-DE'], ...ShipmentMailContent::PREVIOUS_VERSIONS['en-GB']], true));
            self::assertNull(Migration1796601600ShipmentMailPositions::replacementFor($content));
        }

        $changed = ShipmentMailContent::german();
        $changed['subject'] .= ' (angepasst)';
        self::assertNull(Migration1796601600ShipmentMailPositions::replacementFor($changed));
    }

    public function testLinkSentenceOnlyWithTrackingUrl(): void
    {
        foreach ([[ShipmentMailContent::german(), 'Link beim Versanddienstleister'], [ShipmentMailContent::english(), "carrier's link"]] as [$content, $sentence]) {
            $html = self::render($content['content_html'], self::values());
            self::assertTrue(str_contains($html, $sentence));

            // Carrier unbekannt: Nummer ohne Link → kein Satz zum Link
            $html = self::render($content['content_html'], ['trackingUrls' => []] + self::values());
            self::assertTrue(str_contains($html, 'TEST0001'));
            self::assertFalse(str_contains($html, $sentence));
        }
    }
}
