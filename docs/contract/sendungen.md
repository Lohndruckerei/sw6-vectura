# Vertrag Sendungen: Dienste und Ereignisse (Vectura ↔ Ordo, Opus, Partnerportal)

**Stand 03.12.2026, schema 1, von Ordo gegengelesen, umgesetzt in v0.5.0.** Admin-API für Eingabe und Storno von Hand: `POST /api/_action/ld-vectura/order/{orderId}/shipments` (optional `externalId`), `POST /api/_action/ld-vectura/shipment/{id}/cancel`.

Grundlage:
- Benutzerentscheidung 7a vom 03.12.2026: Ordo ist der einzige Hörer auf LieferLotse und übergibt an Vectura. Siehe Ordo KONZEPT E27 (main ebd989b).
- Statusmodell: Ordo KONZEPT E25 (main 983fd63).
- Paketschein: KONZEPT.md §9 Punkt 10 und Opus `docs/INTEGRATION.md`.

Kopplung lose: Die anderen Plugins prüfen `container->has(<Dienst-ID>)`. Ohne Vectura gibt es keine Sendungen und keine Ereignisse. Die Dienst-ID ist jeweils der Klassenname, öffentlich. Beim internen PHP-Aufruf prüfen die Dienste keine Vectura-Rechte; das Recht prüft der Aufrufer.

## 1. `Lohndruckerei\Vectura\Service\ShipmentService::registerExternal`

Legt eine Sendung an, die außerhalb von Vectura entstanden ist, z. B. aus einer Versandmeldung eines Lieferanten.

```php
public function registerExternal(array $input, Context $context): array
```

| Feld (`$input`) | Typ | Pflicht | Bedeutung |
|---|---|---|---|
| `orderId` | string (Hex-ID) | ja | Bestellung |
| `lineItems` | `[{ orderLineItemId: string, quantity: int \| null }]` | ja, ≥ 1 | Versandte Positionen. Teilmengen sind erlaubt. `quantity = null` heißt: die ganze noch offene Menge (Lieferanten nennen oft keine Mengen). |
| `carrierKey` | string \| null | nein | Vectura-Carrier-Schlüssel (`dhl`, `dpd`, `gls`, `ups` …). Unbekannt oder null: Vectura ermittelt ihn aus der Sendungsnummer. Gelingt das nicht, bleibt er leer. |
| `trackingCodes` | string[] | ja, darf leer sein | Sendungsnummern, wie gemeldet. Leer, z. B. bei Spedition oder Abholung: Die Sendung entsteht ohne Tracking, `shipped` wird trotzdem ausgelöst. |
| `source` | `supplier` \| `manual` | ja | Herkunft. `supplier` führt zu `origin = supplier_message`. |
| `sourceKey` | string \| null | nein | Versandquelle bzw. Lieferant, z. B. die LieferLotse-Lieferanten-ID ohne Fremdschlüssel |
| `externalId` | string | ja | **Idempotenz-Schlüssel**, z. B. `ordo:<supplierReplyId>`, bei mehreren Sendungen aus einer Antwort `ordo:<supplierReplyId>:<n>`. Derselbe Schlüssel liefert dieselbe Sendung, ohne neues Ereignis. |
| `occurredAt` | string (ISO 8601) \| null | nein | Zeitpunkt der Meldung; ohne Angabe gilt die aktuelle Zeit |
| `actor` | `{ type: user\|system\|integration, userId?: string, name?: string }` | ja | Auslöser, für das Ordo-Protokoll |

Ablauf:
1. Positionen der Lieferung (`order_delivery`) zuordnen.
2. Sendung anlegen und `order_delivery.trackingCodes` um neue Nummern ergänzen. Vorhandene Nummern bleiben, keine Duplikate. Einzelne ungültige Nummern werden übersprungen und als Warnung gemeldet.
3. Ereignis `ld_vectura.shipment.shipped` mit `origin = supplier_message` bzw. `manual` auslösen (Abschnitt 3).

Antwort: `{ shipmentId, orderDeliveryId, groupKey, carrierKey, trackingCodes[], trackingUrls[], created: bool, warnings[] }`.
`created = false` heißt: Die Sendung war für diesen `externalId` schon da.

`warnings[]` (die Sendung wird trotzdem angelegt; Ordo schreibt sie ins Protokoll):
- `{ code: "quantity_exceeded", orderLineItemId, ordered, reported }`: Überlieferung (im Druck üblich, ±10 %)
- `{ code: "tracking_code_invalid", trackingCode }`: einzelne Nummer übersprungen
- `{ code: "carrier_unknown", trackingCode }`: Carrier nicht erkannt

Fehler: Exception `ShipmentException` mit `getErrorCode()` aus dieser Liste:
- `order_not_found`
- `line_item_not_found`: Position gehört nicht zur Bestellung
- `delivery_not_found`: Bestellung ohne Lieferung

`getMessage()` ist ein lesbarer Grund auf Deutsch.

## 2. `Lohndruckerei\Vectura\Service\ShipmentStatusProvider::forOrder`

Lesender Dienst zum Nachziehen, z. B. nach einem Ausfall.

```php
public function forOrder(string $orderId, Context $context): array
```

Antwort je Sendung: `{ shipmentId, orderDeliveryId, groupKey, key, status, lineItems[{ orderLineItemId, quantity }], carrierKey, trackingCodes[], trackingUrls[], occurredAt }`. Dabei ist `key` der letzte Status-Schlüssel als voller Ereignisname wie in Abschnitt 3 (`ld_vectura.shipment.shipped`; Ordo gleicht damit den Statuskatalog ab), `status` die Kurzform zur Anzeige (`shipped` | `cancelled`) und `occurredAt` der Zeitpunkt (abgestimmt mit Ordo 03.12.2026). Hat die Bestellung keine Sendungen, ist die Antwort eine leere Liste.

## 3. Ereignisse

Es gibt ein PHP-Ereignis `Lohndruckerei\Vectura\Event\ShipmentStatusEvent` mit `getKey()` und `getPayload(): array`. Dazu gibt es je Schlüssel ein gleichnamiges Flow-Ereignis mit Bestellung, damit Mails und Flows möglich sind.

Schema 1 ist bewusst schlank (Benutzer, 03.12.2026: „Es braucht eigentlich nur "Versendet" und eine Sendungsnummer.
Der genaue Status von den Versanddienstleistern muss nicht einfließen.“):

| Schlüssel | Bedeutung | Auslöser (`origin`) |
|---|---|---|
| `ld_vectura.shipment.shipped` | Versendet, mit Sendungsnummer (auch ohne, z. B. Spedition) | `label` (Paketschein über Opus), `supplier_message` (über Ordo, `registerExternal`), `manual` |
| `ld_vectura.shipment.cancelled` | Sendung storniert | `label` (`cancelLabel`), `manual` |

Ausblick, nicht in schema 1: `packed` (Verpackt, intern), `in_transit`, `delivered`, `exception` (Carrier-Status).
Der Kunde nimmt den Carrier-Status aus der Sendungsverfolgung (`trackingUrls`).

Inhalt, gleich für alle Schlüssel:

```json
{
  "schema": 1,
  "eventId": "…",
  "key": "ld_vectura.shipment.shipped",
  "orderId": "…", "orderNumber": "10042",
  "orderDeliveryId": "…", "shipmentId": "…", "groupKey": "…",
  "sourceKey": "internal",
  "lineItems": [{ "orderLineItemId": "…", "quantity": 2 }],
  "carrierKey": "dhl",
  "trackingCodes": ["00340434…"], "trackingUrls": ["https://…"],
  "occurredAt": "2026-12-03T14:05:00+00:00",
  "origin": "supplier_message", "externalId": "ordo:4711",
  "actorType": "integration", "actorUserId": null, "actorName": "Ordo",
  "reasonCode": null, "reason": null, "customerActionRequired": null
}
```

Regeln für die Felder:
- `eventId`: eindeutig je Meldung (UUID). Bei Wiederholung gleich, damit Empfänger Duplikate erkennen.
- `externalId`: aus `registerExternal`, sonst `null`. Am Präfix `ordo:` erkennt Ordo die eigene Übergabe. Ordo ergänzt dann nur `shipmentId` und `trackingUrls` und schreibt keinen zweiten Statuseintrag.
- Bei `cancelled` sind `reasonCode` (z. B. `label_cancelled`, `wrong_address`, `duplicate`), `reason` (Text) und `customerActionRequired` (bool) Pflicht, sonst `null`.
- Bei `origin = manual` ist `actorType = user` und `actorUserId` gesetzt.

Wie Ordo die Schlüssel abbildet: `shipped` → „Versendet“; `cancelled` → Stand und Protokoll.

## 4. Ausblick (nicht Teil von schema 1)

Paketschein-Dienst (`LabelService::packaging`, `createLabel`, `cancelLabel`): Er steht in KONZEPT.md §9 Punkt 10 und wird mit dem Opus-Vertrag `contract/paketschein` verbindlich.
