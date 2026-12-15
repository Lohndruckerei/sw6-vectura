# Vertrag Backend ↔ Frontend (Vectura)

Stand v0.21.0 (Recht `ld_vectura.damage` zum Melden von Schadensfällen; Tarife nach KONZEPT 9.2, Sendungen, Versandmail je Sendung, Abholung mit Abholdatum, Logistik-Vorschläge, Verpackungszuschlag in der E-Rechnung je Steuersatz, Sendungen mit Herkunft intern für Opus, Mail „Abholbereit“, Lieferstatus aus Sendungen, Nachtrag-Ereignis, Sendungen an der Bestellung in der Administration, Versandart umstellen mit Trockenlauf, Abholbereit mit Teilmengen, weiteres Paket ohne Stückzahl, Positionsnummer „Best.-Nr. - Pos.“, Reklamation „Transportschaden“ mit Schadensmeldung und Ersatzsendung, Absender als öffentlicher Dienst `SenderProvider`, freier Name des Versanddienstleisters `carrierName`, Deutsche Post, Admin-Design 1.8.2, Modul Termine mit Kalendern, Produktionsprofilen und Terminrechnung vorwärts/rückwärts `ScheduleProvider`, Versand-Arbeitsplatz, eigenes Recht `ld_vectura.ship` zum Melden von Sendungen). Siehe [../UMSETZUNG.md](../UMSETZUNG.md) und [../ENTWICKLUNG.md](../ENTWICKLUNG.md).
Einkaufspreise, EK-Regeln und Deckung kommen im Vertrag nie vor.

| Datei | Inhalt | Stand |
|---|---|---|
| `schema/cart-extension.schema.json` | Cart-Extension `lvShipping` (Rechenweg ohne Einkaufspreise) | ✅ Schritt 2 |
| `store-api.yaml` | `POST /store-api/ld-vectura/estimate`, `GET /store-api/ld-vectura/order/{id}/shipments` | geplant (2F, 5F) |
| `sendungen.md` | Dienste `ShipmentService::registerExternal`, `ShipmentStatusProvider::forOrder`, Ereignisse `ld_vectura.shipment.*` | ✅ umgesetzt in v0.5.0 (schema 1, nur `shipped`/`cancelled`); Ergänzung Runde 9 (Abschnitt 5: `notifyCustomer`, Positionen in der Mail, `duplicate_tracking`) Entwurf 04.12.2026, Prüfung Ordo; 5.5 Positionsnummer `positionNumber` („Best.-Nr. - Pos.“) umgesetzt in v0.15.0; Abschnitt 7 Reklamation „Transportschaden“ (Schadensfrist, Schadensfall, `ordo.complaint.transport_damage`, `ld_vectura.damage.reported`, Ersatzsendung mit `complaintId`) umgesetzt in v0.16.0; 1.1 freier Name des Versanddienstleisters `carrierName` umgesetzt in v0.18.0 (Entwurf 08.12.2026, Benutzer, von Ordo bestätigt); Ordo schickt den Namen aus der Lieferantenmeldung immer mit, wenn einer gemeldet ist; Abschnitt 11 Paketschein (`LabelService`), Anbindung der Versanddienstleister, Sendungsverfolgung (`in_transit`, `delivered`, `exception`, `trackingStatus`) und Testversand: Entwurf 15.12.2026 auf `contract/paketschein`, nur ergänzend |
| `sender.md` | Öffentlicher Dienst `SenderProvider::forOrder` / `forSalesChannel` (Absender, KONZEPT 7.1); andere Plugins lesen `LdVectura.config.sender*` nicht mehr selbst | ✅ umgesetzt in v0.17.0 (Entwurf 07.12.2026, vec-26-1 a, vom Partnerportal bestätigt) |
| `termine.md` | Termine: Dienst `ScheduleProvider::forward` / `backward` (vorwärts ab jetzt, rückwärts ab Wunschtag), Store-API `POST /store-api/ld-vectura/schedule`, Kalender und Produktionsprofile je Quelle (TERMINE.md) | gültig ab v0.19.0, freigegeben vom Benutzer 08.12.2026 (Entwurf vec-33-1 b, gegengelesen von Partnerportal und Mensura) |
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
Abholadresse ändern alte Bestellungen nicht.

### Wechsel der Versandart im Admin (Ergänzung 06.12.2026, umgesetzt in v0.14.0; Benutzer Runde 21, opus-r21-2 c)

*Ersetzt die frühere Regel „behält den Wert“.* Benutzer: „Sofern von "Versand" auf "Abholung" manuell gewechselt wird,
oder umgekehrt, soll dies entsprechend auch überall angepasst werden.“

- **Auslöser:** Die Versandart einer Lieferung (`order_delivery.shippingMethodId`) der Bestellung wird nachträglich
  geändert (Admin-Bestellbearbeitung oder Admin-API). Vectura ändert Versandart und Lieferadresse nie selbst.
- **Feld aktuell halten:** auf Abholung → `order.customFields.ld_vectura_pickup` wird in Form schema 1 neu festgehalten
  (Adresse und Hinweis wie beim Bestellabschluss, `date` aus den Positionen); weg von Abholung → das Feld wird entfernt.
  Ab dann gilt wieder: **Feld vorhanden ⇔ Abholung.** Leser (Opus, Mails, Storefront) lesen weiter nur das Feld.
- **Was schon passiert ist, bleibt:** Bestehende Sendungen werden nicht storniert, verschickte Mails nicht
  zurückgenommen, der Lieferstatus folgt weiter den Sendungen. Gab es schon Sendungen oder „Abholbereit“, zeigt die
  Administration an der Bestellung einen Hinweis zum Prüfen; gesperrt wird nichts.
- **Ereignis** `ld_vectura.pickup.changed`: PHP-Ereignis `Lohndruckerei\Vectura\Event\PickupChangedEvent` (`getPayload()`)
  und gleichnamiges Flow-Ereignis mit Bestellung. Nur bei einem echten Wechsel (nicht beim Bestellabschluss, nicht wenn
  sich nur Adresse/Termin ändern). Lose koppeln: Empfänger hören auf den Namen.

```json
{
  "schema": 1,
  "eventId": "…",
  "orderId": "…", "orderNumber": "10042",
  "orderDeliveryId": "…",
  "pickup": true,
  "previous": false,
  "pickupData": { "schema": 1, "address": "…", "hint": "…", "hintKey": "…", "date": "2026-12-14" },
  "occurredAt": "2026-12-06T14:05:00+00:00"
}
```

`pickup` = neuer Zustand, `previous` = vorher, `pickupData` = neuer Feldinhalt oder `null` (weg von Abholung). Jede
Auslösung hat eine eigene `eventId`. Opus bildet darauf offene Sendungsgruppen neu (Opus-Entwicklung, 06.12.2026).

#### Versandart umstellen per Admin-API (Ergänzung 06.12.2026, umgesetzt in v0.14.0; Benutzer 06.12.2026, nur für Vecturas Administration)

`POST /api/_action/ld-vectura/order/{orderId}/shipping-method`, Recht `order:update`.

```json
{ "shippingMethodId": "…", "orderDeliveryId": "…", "dryRun": false }
```

`orderDeliveryId` ist optional, ohne Angabe gilt die Hauptlieferung (`primaryOrderDeliveryId`, sonst die erste Lieferung).
Andere Felder im Body werden mit `LD_VECTURA__INVALID_INPUT` abgelehnt (kein stilles Umstellen bei Tippfehlern).

**Trockenlauf** (*Ergänzung 06.12.2026, umgesetzt in v0.14.0; für die Vorschau „vorher → nachher“ im Dialog*): `dryRun` (bool,
optional, Vorgabe `false`; kein Bool → `LD_VECTURA__INVALID_INPUT`). Mit `dryRun: true` läuft derselbe Ablauf in
einer Entwurfsversion bis einschließlich Neuberechnen, ohne Merge; die Antwort (Kosten, Summe, Warnungen) kommt aus der
Entwurfsversion, danach wird sie verworfen. Die Bestellung bleibt unverändert: kein Ereignis
`ld_vectura.pickup.changed`, keine Flows und Mails, kein Abholfeld, kein Vermerk. Die Antwort trägt zusätzlich
`dryRun: true` (sonst `false`). Fehler wie beim Umstellen (auch `unchanged`).

**Ablauf** wie Shopwares Bestellbearbeitung, im Hintergrund: Entwurfsversion anlegen → Versandart der Lieferung ändern →
neu berechnen → zusammenführen (merge). Beim Neuberechnen rechnet Vectura die Versandkosten **für diesen Aufruf**
ausdrücklich neu für die neue Versandart: Abholung 0 € ohne Verpackungszuschlag, Versand nach Tarif inkl.
Verpackungszuschlag bzw. ohne passenden Tarif Shopwares Preis der Versandart (Rückfall). Sonst gilt weiter
„gespeicherte Versandkosten nicht überschreiben“. Ausnahme: Waren die Versandkosten vorher **von Hand** gesetzt
(gespeicherter Betrag ≠ Vecturas Betrag für die bisherige Versandart nach heutigem Tarif), bleiben sie unverändert,
Warnung `manual_shipping_costs`. Nach dem Merge greift der Abschnitt oben (Feld, Ereignis `ld_vectura.pickup.changed`,
Vermerk). Lieferung, Positionen und Sendungen behalten ihre IDs.

**Antwort** (`200`, `data`):

```json
{
  "orderId": "…", "orderDeliveryId": "…", "shippingMethodId": "…",
  "pickup": true, "previousPickup": false,
  "shippingCosts": { "before": 12.9, "after": 0.0 },
  "amountTotal": { "before": 210.5, "after": 197.6 },
  "warnings": [
    { "code": "had_shipments" },
    { "code": "shipping_method_blocked", "reason": "rule not matching or inactive" },
    { "code": "cart_errors", "errors": [{ "key": "…", "level": 10, "message": "…" }] }
  ]
}
```

`shippingCosts` = `order.shippingTotal`, `amountTotal` = `order.amountTotal` (Währung der Bestellung, brutto bzw. netto
nach Steuerstatus der Bestellung). Warnungen sind Objekte mit `code` (Ergänzung 06.12.2026 nach dem Shop-Test):
- `had_shipments` – nicht stornierte Sendungen vorhanden;
- `pickup_ready_sent` – „Abholbereit“ schon ausgelöst;
- `manual_shipping_costs` – Versandkosten waren von Hand gesetzt und bleiben (siehe oben);
- `shipping_method_blocked` mit `reason` – die neue Versandart ist laut ihrer Verfügbarkeitsregel für diese Bestellung
  gesperrt (z. B. Abholung, obwohl eine Position nicht abholbar ist); umgestellt wird trotzdem;
- `cart_errors` mit `errors[{ key, level, message }]` – übrige Meldungen aus Shopwares Neuberechnung (`key` =
  Shopwares `messageKey`, `level` 0 Hinweis / 10 Warnung / 20 Fehler, `message` Shopwares Text, Englisch). Harmlose
  Wechsel-Hinweise (`shipping-method-changed`, `payment-method-changed`) entfallen.

**Fehler** (`errors[0].code`): `LD_VECTURA__ORDER_NOT_FOUND` (404), `LD_VECTURA__DELIVERY_NOT_FOUND` (404, Lieferung
gehört nicht zur Bestellung), `LD_VECTURA__SHIPPING_METHOD_NOT_FOUND` (404), `LD_VECTURA__UNCHANGED` (400, gleiche
Versandart), `LD_VECTURA__INVALID_INPUT` (400, `shippingMethodId` fehlt oder ist keine ID). Bei einem Fehler bleibt die
Bestellung unverändert (Entwurfsversion wird verworfen).
