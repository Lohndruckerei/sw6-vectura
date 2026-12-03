# Vertrag Backend ↔ Frontend (Vectura)

Stand v0.5.0 (Tarife nach KONZEPT 9.2, Sendungen). Siehe [../UMSETZUNG.md](../UMSETZUNG.md) und [../ENTWICKLUNG.md](../ENTWICKLUNG.md).
Einkaufspreise, EK-Regeln und Deckung kommen im Vertrag nie vor.

| Datei | Inhalt | Stand |
|---|---|---|
| `schema/cart-extension.schema.json` | Cart-Extension `lvShipping` (Rechenweg ohne Einkaufspreise) | ✅ Schritt 2 |
| `store-api.yaml` | `POST /store-api/ld-vectura/estimate`, `GET /store-api/ld-vectura/order/{id}/shipments` | geplant (2F, 5F) |
| `sendungen.md` | Dienste `ShipmentService::registerExternal`, `ShipmentStatusProvider::forOrder`, Ereignisse `ld_vectura.shipment.*` | ✅ umgesetzt in v0.5.0 (schema 1, nur `shipped`/`cancelled`) |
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
