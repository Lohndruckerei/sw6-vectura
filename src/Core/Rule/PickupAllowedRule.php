<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Rule;

use Lohndruckerei\Vectura\Service\Cart\VecturaCartProcessor;
use Shopware\Core\Checkout\Cart\Rule\CartRuleScope;
use Shopware\Core\Framework\Rule\Rule;
use Shopware\Core\Framework\Rule\RuleConfig;
use Shopware\Core\Framework\Rule\RuleConstraints;
use Shopware\Core\Framework\Rule\RuleScope;
use Shopware\Core\Framework\Struct\ArrayStruct;

/**
 * Regel-Bedingung „Vectura: Abholung möglich“ (Rule Builder, Gruppe Warenkorb): wahr, wenn alle Positionen abholbar
 * und intern sind. Das Ergebnis rechnet der VecturaCartProcessor (PickupRule) und legt es als Cart-Extension `lvPickup`
 * ab; Shopware wertet die Regeln nach jeder Warenkorbberechnung aus. Verfügbarkeit der Versandart „Abholung“.
 */
class PickupAllowedRule extends Rule
{
    final public const RULE_NAME = 'ldVecturaPickupAllowed';

    public function __construct(protected bool $isPickupAllowed = true)
    {
        parent::__construct();
    }

    public function match(RuleScope $scope): bool
    {
        if (!$scope instanceof CartRuleScope) {
            return false;
        }

        $pickup = $scope->getCart()->getExtension(VecturaCartProcessor::PICKUP_EXTENSION);
        $allowed = $pickup instanceof ArrayStruct && $pickup->get('allowed') === true;

        return $allowed === $this->isPickupAllowed;
    }

    public function getConstraints(): array
    {
        return ['isPickupAllowed' => RuleConstraints::bool(true)];
    }

    public function getConfig(): RuleConfig
    {
        return (new RuleConfig())->booleanField('isPickupAllowed');
    }
}
