import template from './sw-order-detail-general.html.twig';

/**
 * Karte „Sendungen“ unter den Positionen der Bestellung (Runde 18-2). Sichtbarkeit und Rechte regelt die Karte selbst.
 */
Shopware.Component.override('sw-order-detail-general', {
    template,
});
