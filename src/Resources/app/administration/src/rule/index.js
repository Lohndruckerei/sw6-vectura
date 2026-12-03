/**
 * Regel-Bedingung „Vectura: Abholung möglich“ im Rule Builder (PHP: Core/Rule/PickupAllowedRule). Ja/Nein-Feld über
 * die generische Bedingung von Shopware.
 */
Shopware.Application.addServiceProviderDecorator('ruleConditionDataProviderService', (ruleConditionService) => {
    ruleConditionService.addCondition('ldVecturaPickupAllowed', {
        component: 'sw-condition-generic',
        label: 'ld-vectura.rule.pickupAllowed',
        scopes: ['cart'],
        group: 'cart',
    });

    return ruleConditionService;
});
