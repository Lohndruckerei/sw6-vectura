<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Dispatch\NeutralShipping;
use PHPUnit\Framework\TestCase;

final class NeutralShippingTest extends TestCase
{
    public function testNormalOrderHasNoNeutralBlock(): void
    {
        $this->assertNull(NeutralShipping::fromCustomFields([]));
        $this->assertNull(NeutralShipping::fromCustomFields(['ld_shipping_sender' => ['source' => 'default', 'company' => 'Versand Logistik']]));
        // Referenz allein macht noch keinen neutralen Versand
        $this->assertNull(NeutralShipping::fromCustomFields(['ld_partnerportal_reference' => 'PO-1']));
    }

    public function testCustomerSenderNoteReferenceAndCommission(): void
    {
        $result = NeutralShipping::fromCustomFields([
            'ld_shipping_sender' => ['source' => 'customer', 'company' => 'Werbetechnik Muster GmbH', 'name' => 'Max Muster', 'street' => 'Musterweg 5', 'zipcode' => '90402', 'city' => 'Nürnberg'],
            'ld_customer_delivery_note' => '01a2971544647f89987d98ffb5118e9b',
            'ld_partnerportal_reference' => 'PO-4711',
            'ld_partnerportal_commission' => ['name' => 'Messe Frühjahr', 'reference' => 'MF-26'],
        ]);

        $this->assertSame('Werbetechnik Muster GmbH', $result['sender']['company']);
        $this->assertSame('Musterweg 5, 90402 Nürnberg', $result['sender']['address']);
        $this->assertTrue($result['deliveryNote']);
        $this->assertSame('PO-4711', $result['reference']);
        $this->assertSame('Messe Frühjahr · MF-26', $result['commission']);
    }

    public function testDeliveryNoteAloneCountsAsNeutral(): void
    {
        $result = NeutralShipping::fromCustomFields(['ld_customer_delivery_note' => 'abc']);

        $this->assertNull($result['sender']);
        $this->assertTrue($result['deliveryNote']);
    }
}
