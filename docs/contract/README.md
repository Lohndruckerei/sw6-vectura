# Vertrag Backend ↔ Frontend (Vectura)

Stand v0.13.0 (Tarife nach KONZEPT 9.2, Sendungen, Versandmail je Sendung, Abholung mit Abholdatum, Logistik-Vorschläge, Verpackungszuschlag in der E-Rechnung je Steuersatz, Sendungen mit Herkunft intern für Opus, Mail „Abholbereit“, Lieferstatus aus Sendungen, Nachtrag-Ereignis, Sendungen an der Bestellung in der Administration). Siehe [../UMSETZUNG.md](../UMSETZUNG.md) und [../ENTWICKLUNG.md](../ENTWICKLUNG.md).
Einkaufspreise, EK-Regeln und Deckung kommen im Vertrag nie vor.

| Datei | Inhalt | Stand |
|---|---|---|
| `schema/cart-extension.schema.json` | Cart-Extension `lvShipping` (Rechenweg ohne Einkaufspreise) | ✅ Schritt 2 |
| `store-api.yaml` | `POST /store-api/ld-vectura/estimate`, `GET /store-api/ld-vectura/order/{id}/shipments` | geplant (2F, 5F) |
| `sendungen.md` | Dienste `ShipmentService::registerExternal`, `ShipmentStatusProvider::forOrder`, Ereignisse `ld_vectura.shipment.*` | ✅ umgesetzt in v0.5.0 (schema 1, nur `shipped`/`cancelled`); Ergänzung Runde 9 (Abschnitt 5: `notifyCustomer`, Positionen in der Mail, `duplicate_tracking`) Entwurf 04.12.2026, Prüfung Ordo |
| `logistik-vorschlaege.md` | `GET /api/_action/ld-vectura/logistics/suggestions` (Vectura → Mensura), Kosten-Tabelle `ld_vectura_shipping_cost`, Rang, Express-Schlüssel | ✅ umgesetzt in v0.8.0 |
| `fixtures/cart/` | Beispielfälle mit Sollwerten | Schritt 2: als PHPUnit-Fälle in `tests/Backend/Unit/TariffCalculatorTest.php` |

## Warenkorb (Schritt 2)

**Versandkosten:** Shopware-Standard (`cart.deliveries[0].shippingCosts`). Vectura ersetzt nur den Betrag, wenn es für
Zone × Versandart einen aktiven Kundentarif gibt; sonst bleibt der Shopware-Preis (`lvShipping.status = fallback`).

**Verpackung nach Format:** eigene Warenkorbposition

| Feld | Wert |
|---|---|
| `id` | `lv-surcharge-format` |
| `type` | `lv-surcharge` |
| `label` | „Verpackung mit Kantenschutz (längste Seite 1.400 mm)“ (Snippet `ldVectura.cart.formatSurcharge`) oder Bezeichnung der Stufe |
| `removable`, `stackable`, `good` | `false` |
| `payload.lvShipping` | `{ kind: "format", longestSideMm, tierFromMm, net }` |
| Steuer | anteilig wie die Waren (wie Shopware-Versand „auto“) |

Das Storefront-Theme zeigt die Position wie eine normale Position ohne Mengenauswahl und ohne Entfernen-Knopf.

**Cart-Extension `lvShipping`** (`cart.extensions.lvShipping`):

```json
{
  "status": "tariff",
  "schema": 1,
  "zoneId": "…", "zoneName": "Deutschland",
  "tariffId": "…", "tariffName": "Deutschland · Standard",
  "shipping": 11.9, "freeShipping": false,
  "longestSideMm": 1400, "tierFromMm": 1400, "formatSurcharge": 24.0,
  "basePrice": 11.9, "weightTier": false, "weightKg": 8.0, "packages": 1,
  "packageSurcharge": 0.0, "oversizeFromMm": 1200, "oversizeSurcharge": 15.0,
  "currencyFactor": 1
}
```

Beträge in der Extension sind **netto in der Basiswährung (EUR)**; angezeigt werden die Shopware-Preise der Lieferung
und der Position. `shipping` = `basePrice` + `packageSurcharge` + `oversizeSurcharge`; `longestSideMm` zählt nur Platten
(ab v0.4.0). Die Felder ab `basePrice` sind in v0.4.0 hinzugekommen (schema bleibt 1, nur ergänzt). `status`: `tariff` (Vectura hat gerechnet), `fallback` (kein Tarif, Shopware-Preis), `manual`
(Versandkosten in der Admin-Bestellbearbeitung von Hand gesetzt, Vectura rechnet nicht).

## Abholung (Branch kern/abholung-bestellung)

Nur bei der Versandart „Abholung“ (`technicalName` `ld_vectura_pickup`). Bei anderen Versandarten gibt es keinen der
folgenden Werte; das Template prüft deshalb nur, ob der Wert da ist.

**Form (schema 1)**, überall gleich:

```json
{
  "schema": 1,
  "address": "Lohndruckerei Produktion\nMusterstraße 1\n12345 Musterstadt",
  "hint": "Abholung nach Fertigstellung, wir melden uns.",
  "hintKey": "ldVectura.cart.pickupHint",
  "date": "2026-12-14"
}
```

| Feld | Bedeutung |
|---|---|
| `address` | Abholadresse der internen Versandquelle (Admin › Vectura › Quellen › „Abholung“), mehrzeilig mit `\n` (im Template `\|nl2br`), `null` = nicht gepflegt |
| `hint` | Hinweis in der Sprache der Bestellung bzw. des Kunden, `null` = kein Text vorhanden |
| `hintKey` | Snippet-Schlüssel des Hinweises, falls das Theme selbst übersetzt |
| `date` | „abholbereit ab“ `Y-m-d` = **spätestes** `payload.ldDeliveryDate` der Warenpositionen (abgeholt wird erst, wenn alles fertig ist); `null`, wenn keine Position einen Termin hat. Festgehalten beim Bestellabschluss wie der Rest. Seit `contract/abholung-datum` (vorher immer `null`), `schema` bleibt 1. Die Mail „Abholbereit“ ist ein eigener Auftrag |

**Wo der Wert steht:**

| Ort | Pfad (Twig) | Quelle |
|---|---|---|
| Checkout, Versandart-Auswahl und „Bestellung abschließen“ | `page.cart.extensions.lvShipping.pickupAddress` (Status `pickup`, siehe Warenkorb) | Warenkorb |
| „Bestellung abschließen“ (`checkout/confirm`) | `page.extensions.lvPickup` | Warenkorb |
| „Vielen Dank“ (`checkout/finish`) | `page.extensions.lvPickup` | Bestellung |
| Bestellung (Bestellbestätigung per Mail, Konto, Belege, Admin-API) | `order.customFields.ld_vectura_pickup` | festgehalten beim Bestellabschluss |

Festgehalten wird beim Umwandeln des Warenkorbs in die Bestellung (`CartConvertedEvent`), also schon beim Anlegen: die
Bestellbestätigung (Flow `checkout.order.placed`) sieht den Wert ohne eigene Mail. Spätere Änderungen an der
Abholadresse ändern alte Bestellungen nicht. Eine Bestellung, die nachträglich im Admin auf eine andere Versandart
umgestellt wird, behält den Wert; maßgeblich für die Anzeige ist dann die Versandart der Lieferung.
