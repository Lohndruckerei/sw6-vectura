<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Document;

use Lohndruckerei\Vectura\Service\Cart\VecturaCartProcessor;
use Shopware\Core\Checkout\Document\Zugferd\ZugferdInvoiceItemAddedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Verpackungszuschlag (`lv-surcharge`) in der E-Rechnung (ZUGFeRD/XRechnung, Runde 13).
 *
 * Shopwares `ZugferdBuilder::matchByType` übernimmt nur Artikel-, eigene, Rabatt- und Gutschrift-Positionen; für jede
 * Position feuert er danach `zugferd-item-added.<Typ>`. Ohne diesen Subscriber fehlt der Zuschlag in der XML, und die
 * Summen (Positionssumme, Steuerbasis) passen nicht zur Bestellung.
 *
 * Die Position wird wie eine Artikelposition übernommen (`ZugferdDocument::withProductLineItem`): Netto-Preis, Menge,
 * Steuersatz und -kategorie der Position, Bezeichnung = Label, Einheit wie bei Shopware-Positionen (H87, Stück), ohne
 * Artikelnummer. So zählt Shopware sie auch in die Positionssumme.
 *
 * Vorlage für weitere eigene Positionstypen (z. B. Zahlartzuschlag in Pecunia): Ereignisname mit dem eigenen Typ.
 */
final class ZugferdSurchargeSubscriber implements EventSubscriberInterface
{
    public const EVENT = 'zugferd-item-added.' . VecturaCartProcessor::SURCHARGE_TYPE;

    public static function getSubscribedEvents(): array
    {
        // Ereignis gibt es erst ab Shopware 6.7 mit E-Rechnung; ohne die Klasse wird nichts gefeuert
        return [self::EVENT => 'onItemAdded'];
    }

    public function onItemAdded(ZugferdInvoiceItemAddedEvent $event): void
    {
        if ($event->lineItem->getType() !== VecturaCartProcessor::SURCHARGE_TYPE) {
            return;
        }

        $event->document->withProductLineItem($event->lineItem, $event->parentPosition);
    }
}
