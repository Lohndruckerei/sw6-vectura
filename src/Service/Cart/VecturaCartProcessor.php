<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Cart;

use Lohndruckerei\Vectura\Migration\Migration1796428800PickupAndShipmentMail;
use Lohndruckerei\Vectura\Service\Pickup\PickupRule;
use Lohndruckerei\Vectura\Service\Pickup\PickupSupplierLookup;
use Lohndruckerei\Vectura\Service\Translation\ContextTranslator;
use Lohndruckerei\Vectura\Service\Price\Breakdown;
use Lohndruckerei\Vectura\Service\Price\ShipmentMetrics;
use Lohndruckerei\Vectura\Service\Price\TariffCalculator;
use Lohndruckerei\Vectura\Service\Zone\ZoneMatcher;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartBehavior;
use Shopware\Core\Checkout\Cart\CartDataCollectorInterface;
use Shopware\Core\Checkout\Cart\CartProcessorInterface;
use Shopware\Core\Checkout\Cart\Delivery\DeliveryProcessor;
use Shopware\Core\Checkout\Cart\Delivery\Struct\Delivery;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Delivery\Struct\DeliveryCollection;
use Shopware\Core\Checkout\Cart\Delivery\DeliveryCalculator;
use Shopware\Core\Checkout\Cart\LineItem\CartDataCollection;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\LineItem\LineItemCollection;
use Shopware\Core\Checkout\Cart\Price\QuantityPriceCalculator;
use Shopware\Core\Checkout\Cart\Price\Struct\AbsolutePriceDefinition;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\QuantityPriceDefinition;
use Shopware\Core\Checkout\Cart\Tax\PercentageTaxRuleBuilder;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Shipping\ShippingMethodEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Shopware-Anbindung der Vectura-Rechenbausteine (UMSETZUNG 3). Läuft nach dem Shopware-DeliveryProcessor (-5000):
 *
 * - ermittelt die Zone der Lieferanschrift und den Kundentarif für Zone × Versandart,
 * - bildet die Kennzahlen der Sendungsgruppe (bis Schritt 3 = ganze Bestellung): Warenwert, längste Seite der
 *   Plattenpositionen (PlateClassifier), Gesamtgewicht und daraus die Paketzahl,
 * - ersetzt die Versandkosten der Lieferung durch den Tarif inkl. Gewichtsstufe, Paket- und Überlängen-Zuschlag
 *   (Steuer wie Shopware je Steuerart der Versandart),
 * - hängt den Format-/Verpackungszuschlag als eigene, nicht entfernbare Position `lv-surcharge` an (Steuer anteilig
 *   wie die Waren),
 * - legt den Rechenweg als Cart-Extension `lvShipping` ab,
 * - prüft die Abholung (PickupRule: alle Positionen abholbar und intern) und legt das Ergebnis als Cart-Extension
 *   `lvPickup` ab; daraus liest die Regel `ldVecturaPickupAllowed` die Verfügbarkeit der Versandart „Abholung“.
 *   Ist „Abholung“ gewählt, kostet der Versand 0 € ohne Verpackungszuschlag.
 *
 * Kein passender aktiver Tarif → Shopware-Betrag bleibt (sicherer Rückfall). Manuelle Versandkosten aus der
 * Admin-Bestellbearbeitung werden nie überschrieben; ein gespeicherter Verpackungszuschlag bleibt dann mit seinem
 * Betrag erhalten (keepStoredSurcharge).
 */
class VecturaCartProcessor implements CartDataCollectorInterface, CartProcessorInterface
{
    public const SURCHARGE_TYPE = 'lv-surcharge';

    public const SURCHARGE_ID = 'lv-surcharge-format';

    public const EXTENSION = 'lvShipping';

    public const PICKUP_EXTENSION = 'lvPickup';

    public const PICKUP_SUPPLIERS_KEY = 'lv-vectura-pickup-suppliers';

    /**
     * Kennzeichen (Context-Erweiterung) für „Versandart umstellen“ (ShippingMethodChanger): Gespeicherte Versandkosten
     * gelten nicht als manuell, Vectura rechnet für die Versandart der Lieferung neu (Abholung 0 €, Tarif bzw.
     * Shopwares Preis der Versandart als Rückfall). Shopware kopiert die Erweiterungen des Admin-Kontexts beim
     * Neuberechnen in den Verkaufskanal-Kontext (OrderConverter::assembleSalesChannelContext).
     */
    public const TARIFF_RECALCULATION = 'lvTariffRecalculation';

    public function __construct(
        private readonly ShippingDataLoader $loader,
        private readonly ZoneMatcher $zoneMatcher,
        private readonly TariffCalculator $tariffCalculator,
        private readonly QuantityPriceCalculator $priceCalculator,
        private readonly PercentageTaxRuleBuilder $taxRuleBuilder,
        private readonly TranslatorInterface $translator,
        private readonly PickupSupplierLookup $pickupSuppliers = new PickupSupplierLookup(),
        private readonly ?DeliveryCalculator $deliveryCalculator = null,
    ) {
    }

    public function collect(CartDataCollection $data, Cart $original, SalesChannelContext $context, CartBehavior $behavior): void
    {
        if (!$data->has(ShippingDataLoader::DATA_KEY)) {
            $data->set(ShippingDataLoader::DATA_KEY, $this->loader->load($context->getContext(), $context->getSalesChannelId()));
        }

        // Standard-Lieferant je Material (LieferLotse) nur für abholbare Positionen; Warenkorb kann sich geändert haben
        $materialIds = [];
        foreach ($original->getLineItems()->filterGoodsFlat() as $lineItem) {
            $materialId = PickupRule::pickupAllowed($lineItem->getPayload()) ? PickupRule::materialId($lineItem->getPayload()) : null;
            if ($materialId !== null) {
                $materialIds[] = $materialId;
            }
        }
        $data->set(self::PICKUP_SUPPLIERS_KEY, $this->pickupSuppliers->lookup($materialIds));
    }

    public function process(CartDataCollection $data, Cart $original, Cart $toCalculate, SalesChannelContext $context, CartBehavior $behavior): void
    {
        $shippingData = $data->get(ShippingDataLoader::DATA_KEY);
        $pickup = $this->pickup($toCalculate, $shippingData instanceof ShippingData ? $shippingData : null, $data->get(self::PICKUP_SUPPLIERS_KEY));
        $toCalculate->addArrayExtension(self::PICKUP_EXTENSION, $pickup);

        $delivery = $toCalculate->getDeliveries()->first();
        if ($delivery === null) {
            return;
        }
        $tariffRecalculation = $context->getContext()->hasExtension(self::TARIFF_RECALCULATION);
        if ($tariffRecalculation) {
            // Versandart umstellen: gespeicherte Kosten bewusst ersetzen
            $toCalculate->removeExtension(DeliveryProcessor::MANUAL_SHIPPING_COSTS);
        } elseif ($original->hasExtension(DeliveryProcessor::MANUAL_SHIPPING_COSTS) || $toCalculate->hasExtension(DeliveryProcessor::MANUAL_SHIPPING_COSTS)) {
            $toCalculate->addArrayExtension(self::EXTENSION, ['status' => 'manual']);
            self::keepStoredSurcharge($original, $toCalculate);

            return;
        }

        if (!$shippingData instanceof ShippingData) {
            return;
        }

        if ($delivery->getShippingMethod()->getId() === Migration1796428800PickupAndShipmentMail::shippingMethodId()) {
            $this->applyPickup($toCalculate, $context);
            $toCalculate->addArrayExtension(self::EXTENSION, [
                'status' => 'pickup',
                'schema' => 1,
                'shipping' => 0.0,
                'formatSurcharge' => 0.0,
                'pickupAllowed' => $pickup['allowed'],
                'pickupAddress' => $pickup['address'],
                // Termine liefern noch keine Fertigstellung: nur der Hinweis (Snippet ldVectura.cart.pickupHint)
                'pickupDate' => null,
            ]);

            return;
        }

        $location = $delivery->getLocation();
        $zone = $this->zoneMatcher->match($shippingData->zones, $location->getCountry()->getId(), $location->getAddress()?->getZipcode());
        $shippingMethod = $delivery->getShippingMethod();
        $tariff = $zone === null ? null : $shippingData->tariffFor($zone->id, $shippingMethod->getId());

        if ($tariff === null) {
            // sicherer Rückfall: Shopware-Versandpreis bleibt; beim Umstellen der Versandart neu aus der Versandart
            if ($tariffRecalculation) {
                $this->standardShippingCosts($data, $delivery, $context);
            }
            $toCalculate->addArrayExtension(self::EXTENSION, ['status' => 'fallback', 'zoneId' => $zone?->id]);

            return;
        }

        $goods = $toCalculate->getLineItems()->filterGoodsFlat();
        $goodsPrices = (new LineItemCollection($goods))->getPrices();
        $factor = $context->getCurrency()->getFactor() ?: 1.0;
        $goodsNetBase = $this->netAmount($goodsPrices->sum()->getTotalPrice(), $goodsPrices->getCalculatedTaxes(), $context) / $factor;

        $breakdown = $this->tariffCalculator->calculate($tariff, $this->metrics($toCalculate, $goodsNetBase, $shippingData->plates));

        $this->applyShipping($toCalculate, $delivery, $shippingMethod, $breakdown, $goods, $context);
        $this->applySurcharge($toCalculate, $breakdown, $goodsPrices->getCalculatedTaxes(), $goodsPrices->sum()->getTotalPrice(), $context);

        $toCalculate->addArrayExtension(self::EXTENSION, [
            'status' => 'tariff',
            'schema' => 1,
            'zoneId' => $zone->id,
            'zoneName' => $zone->name,
            'tariffName' => $tariff->name,
            'currencyFactor' => $factor,
        ] + $breakdown->toArray());
    }

    /**
     * Kennzahlen der Sendungsgruppe. Längste Seite (mm) nur aus Plattenpositionen; Gewicht (kg) = Gewicht je Stück der
     * Lieferinformation × Menge über alle Positionen. Mensura setzt Breite/Höhe/Gewicht aus der Konfiguration, sonst
     * gelten die Werte des Produkts.
     */
    private function metrics(Cart $cart, float $goodsNetBase, PlateClassifier $plates): ShipmentMetrics
    {
        $longest = 0.0;
        $weight = 0.0;
        foreach ($cart->getLineItems()->getFlat() as $lineItem) {
            $info = $lineItem->getDeliveryInformation();
            if ($info === null) {
                continue;
            }
            $weight += max(0.0, (float) $info->getWeight()) * max(1, $lineItem->getQuantity());
            if ($plates->isPlate($lineItem->getPayload())) {
                $longest = max($longest, (float) (PlateClassifier::longestSideMm($lineItem->getPayload())
                    ?? max((float) $info->getWidth(), (float) $info->getHeight(), (float) $info->getLength())));
            }
        }

        return new ShipmentMetrics($goodsNetBase, (int) ceil($longest), $weight);
    }

    /**
     * @param list<LineItem> $goods
     */
    private function applyShipping(Cart $cart, Delivery $first, ShippingMethodEntity $shippingMethod, Breakdown $breakdown, array $goods, SalesChannelContext $context): void
    {
        $goodsPrices = (new LineItemCollection($goods))->getPrices();

        $rules = match ($shippingMethod->getTaxType()) {
            ShippingMethodEntity::TAX_TYPE_HIGHEST => $goodsPrices->getHighestTaxRule(),
            ShippingMethodEntity::TAX_TYPE_FIXED => $shippingMethod->getTaxId() !== null
                ? $context->buildTaxRules($shippingMethod->getTaxId())
                : $this->proportionalRules($goodsPrices->getCalculatedTaxes(), $goodsPrices->sum()->getTotalPrice(), $context),
            default => $this->proportionalRules($goodsPrices->getCalculatedTaxes(), $goodsPrices->sum()->getTotalPrice(), $context),
        };

        $amount = $this->forTaxState($breakdown->shipping * ($context->getCurrency()->getFactor() ?: 1.0), $rules, $context);
        $first->setShippingCosts($this->priceCalculator->calculate(new QuantityPriceDefinition($amount, $rules, 1), $context));

        // Modell A: einmal je Bestellung – weitere Lieferungen ohne eigene Versandkosten
        foreach ($cart->getDeliveries() as $delivery) {
            if ($delivery !== $first) {
                $delivery->setShippingCosts($this->priceCalculator->calculate(new QuantityPriceDefinition(0.0, $rules, 1), $context));
            }
        }
    }

    private function applySurcharge(Cart $cart, Breakdown $breakdown, CalculatedTaxCollection $goodsTaxes, float $goodsTotal, SalesChannelContext $context): void
    {
        if ($breakdown->formatSurcharge <= 0.0 || $breakdown->tierFromMm === null) {
            return;
        }

        $rules = $this->proportionalRules($goodsTaxes, $goodsTotal, $context);
        $amount = $this->forTaxState($breakdown->formatSurcharge * ($context->getCurrency()->getFactor() ?: 1.0), $rules, $context);

        $label = $breakdown->tierLabel ?: self::surchargeLabel($this->translator, $context, $breakdown->longestSideMm);

        $lineItem = new LineItem(self::SURCHARGE_ID, self::SURCHARGE_TYPE, null, 1);
        $lineItem->setLabel($label);
        $lineItem->setGood(false);
        $lineItem->setRemovable(false);
        $lineItem->setStackable(false);
        $lineItem->setPayloadValue('lvShipping', [
            'kind' => 'format',
            'longestSideMm' => $breakdown->longestSideMm,
            'tierFromMm' => $breakdown->tierFromMm,
            'net' => $breakdown->formatSurcharge,
        ]);
        $lineItem->setPriceDefinition(new AbsolutePriceDefinition($amount));
        $lineItem->setPrice($this->priceCalculator->calculate(new QuantityPriceDefinition($amount, $rules, 1), $context));

        $cart->add($lineItem);
    }

    /**
     * Shopwares Preis der Versandart (Preismatrix der Versandart), auch wenn die Bestellbearbeitung die Neuberechnung
     * der Versandkosten sonst überspringt (`SKIP_DELIVERY_PRICE_RECALCULATION`): eigener Hilfs-Warenkorb ohne diese
     * Rechte, Lieferung mit 0 € Ausgangswert. Nur beim Umstellen der Versandart ohne passenden Tarif.
     */
    private function standardShippingCosts(CartDataCollection $data, Delivery $delivery, SalesChannelContext $context): void
    {
        if ($this->deliveryCalculator === null) {
            return;
        }
        $delivery->setShippingCosts(new CalculatedPrice(0.0, 0.0, new CalculatedTaxCollection(), new TaxRuleCollection()));
        $cart = new Cart('lv-vectura-shipping-method');
        $cart->setBehavior(new CartBehavior());
        $this->deliveryCalculator->calculate($data, $cart, new DeliveryCollection([$delivery]), $context);
    }

    /**
     * Gespeicherte Versandkosten (Admin-Bestellbearbeitung, „Neu berechnen“): Den Verpackungszuschlag `lv-surcharge`
     * aus der Bestellung mit seinem gespeicherten Betrag übernehmen, wie die Versandkosten selbst.
     *
     * Hintergrund: Shopware baut beim Neuberechnen (`RecalculationService::recalculate`) den Warenkorb aus der Bestellung
     * (`OrderConverter::convertToCart`, die Position steht in `$original`); `$toCalculate` beginnt ohne Positionen, und
     * jeder Processor übernimmt nur seine eigenen Typen. Ohne diesen Schritt übernimmt niemand `lv-surcharge`, und
     * `deleteOldLineItems` löscht die Position aus der Bestellung (Shop-Test 10364, 06.12.2026).
     */
    public static function keepStoredSurcharge(Cart $original, Cart $toCalculate): void
    {
        foreach ($original->getLineItems()->filterType(self::SURCHARGE_TYPE) as $lineItem) {
            if (!$toCalculate->has($lineItem->getId()) && $lineItem->getPrice() !== null) {
                $toCalculate->add($lineItem);
            }
        }
    }

    /**
     * Abholung je Warenkorb (PickupRule) mit Begründung und Abholadresse der internen Quelle.
     *
     * @return array{allowed: bool, reason: ?string, address: ?string}
     */
    private function pickup(Cart $cart, ?ShippingData $shippingData, mixed $suppliers): array
    {
        $sources = $shippingData?->pickupSources;
        $suppliers = \is_array($suppliers) ? $suppliers : [];
        $positions = [];
        foreach ($cart->getLineItems()->filterGoodsFlat() as $lineItem) {
            $payload = $lineItem->getPayload();
            $supplier = $suppliers[PickupRule::materialId($payload) ?? ''] ?? ['supplierId' => null, 'internal' => false];
            $positions[] = [
                'pickupAllowed' => PickupRule::pickupAllowed($payload),
                'internal' => PickupRule::isInternal($supplier['supplierId'], $supplier['internal'], $sources?->typeBySupplier ?? [], $sources?->defaultType),
            ];
        }

        return PickupRule::evaluate($positions) + ['address' => $sources?->pickupAddress];
    }

    /**
     * Abholung: Versand 0 € in allen Lieferungen, kein Verpackungszuschlag (ersetzt die Gutschein-Notlösung).
     */
    private function applyPickup(Cart $cart, SalesChannelContext $context): void
    {
        $goodsPrices = (new LineItemCollection($cart->getLineItems()->filterGoodsFlat()))->getPrices();
        $rules = $this->proportionalRules($goodsPrices->getCalculatedTaxes(), $goodsPrices->sum()->getTotalPrice(), $context);
        foreach ($cart->getDeliveries() as $delivery) {
            $delivery->setShippingCosts($this->priceCalculator->calculate(new QuantityPriceDefinition(0.0, $rules, 1), $context));
        }
    }

    /**
     * Bezeichnung des Verpackungszuschlags in der Sprache des Kanals (auch bei der Store-API, ContextTranslator).
     */
    public static function surchargeLabel(TranslatorInterface $translator, SalesChannelContext $context, int $longestSideMm): string
    {
        return ContextTranslator::trans($translator, $context, 'ldVectura.cart.formatSurcharge', [
            '%length%' => number_format($longestSideMm, 0, ',', '.'),
        ]);
    }

    private function proportionalRules(CalculatedTaxCollection $taxes, float $total, SalesChannelContext $context): TaxRuleCollection
    {
        return $this->taxRuleBuilder->buildCollectionRules($taxes, round($total, $context->getTotalRounding()->getDecimals()));
    }

    /**
     * Tarifbeträge sind netto gepflegt. Im Brutto-Kontext (z. B. Gäste) wird mit denselben Steuerregeln auf brutto
     * umgerechnet, damit der Kunde netto immer denselben Betrag zahlt.
     */
    private function forTaxState(float $net, TaxRuleCollection $rules, SalesChannelContext $context): float
    {
        if ($context->getTaxState() !== CartPrice::TAX_STATE_GROSS) {
            return $net;
        }

        $rate = 0.0;
        foreach ($rules as $rule) {
            $rate += $rule->getTaxRate() * $rule->getPercentage() / 100;
        }

        return $net * (1 + $rate / 100);
    }

    private function netAmount(float $total, CalculatedTaxCollection $taxes, SalesChannelContext $context): float
    {
        return $context->getTaxState() === CartPrice::TAX_STATE_GROSS ? $total - $taxes->getAmount() : $total;
    }
}
