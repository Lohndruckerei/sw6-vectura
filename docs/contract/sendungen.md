# Vertrag Sendungen: Dienste und Ereignisse (Vectura ↔ Ordo, Opus, Partnerportal)

*Entwurf 13.12.2026 (Stationen Stufe 4): Abschnitt 9 Ausgangskorb, Teillieferung, Abholung – wartet auf Freigabe des Benutzers.*
*Entwurf 15.12.2026 (Versand-Sandbox S1, `fragenkatalog/KONZEPT-SANDBOX.md`, Branch `contract/paketschein`): Abschnitt 11 Paketschein-Dienst, Anbindung der Versanddienstleister, Sendungsverfolgung (`in_transit`, `delivered`, `exception`), nur ergänzend – freigegeben vom Benutzer am 15.12.2026 in der Sitzung Vectura-Entwicklung (Antwort „Freigeben (Empfehlung)“), Zustimmung Opus- und Ordo-Entwicklung 15.12.2026.*
*Entwurf 14.12.2026 (Stationen Stufe 6, Ordo-Vertrag 1.26): Abschnitt 10 Retouren (`vectura.return_label`, `vectura.return.received`/`in_transit`, Station „Retouren-Eingang“), nur ergänzend – freigegeben vom Benutzer am 14.12.2026 (über Vectura-Entwicklung), Zustimmung Ordo-Entwicklung 14.12.2026.*

**Stand 04.12.2026, schema 1, von Ordo gegengelesen, umgesetzt in v0.5.0. Ergänzung Runde 9 (04.12.2026, KONZEPT §9 Punkt 14): Kundenbenachrichtigung, Positionen in der Mail, Wiederholungen (Abschnitt 5). Ergänzung 05.12.2026 (Opus 0.12, N6a Sammelversand): Herkunft `internal` und `groupKey` (Abschnitt 6).**
Admin-API für Eingabe und Storno von Hand: `POST /api/_action/ld-vectura/order/{orderId}/shipments` (optional `externalId`, `notifyCustomer`), `POST /api/_action/ld-vectura/shipment/{id}/cancel`.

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
| `lineItems` | `[{ orderLineItemId: string, quantity: int \| null }]` | ja, ≥ 1 | Versandte Positionen. Teilmengen sind erlaubt. `quantity = null` heißt: die ganze noch offene Menge (Lieferanten nennen oft keine Mengen). Ist nichts mehr offen, gilt „weiteres Paket ohne Stückzahl“ (unten). |
| `carrierKey` | string \| null | nein | Vectura-Carrier-Schlüssel (`dhl`, `dpd`, `gls`, `ups` …). Unbekannt oder null: Vectura ermittelt ihn aus der Sendungsnummer. Gelingt das nicht, bleibt er leer. |
| `carrierName` | string \| null | nein | *Ergänzung 08.12.2026 (Entwurf), Abschnitt 1.1:* Name des Versanddienstleisters als freier Text, wie gemeldet (z. B. „Spedition Müller“), höchstens 100 Zeichen. Nur zur Anzeige, ohne Tarife und ohne Sendungsverfolgung. |
| `trackingCodes` | string[] | ja, darf leer sein | Sendungsnummern, wie gemeldet. Leer, z. B. bei Spedition oder Abholung: Die Sendung entsteht ohne Tracking, `shipped` wird trotzdem ausgelöst. |
| `source` | `supplier` \| `manual` \| `internal` | ja | Herkunft. `supplier` führt zu `origin = supplier_message`, `internal` (interne Produktion, Opus „Versand fertig“) zu `origin = internal` (Abschnitt 6). |
| `groupKey` | string \| null | nein | Sendungsgruppe des Aufrufers, z. B. der `groupKey` der Opus-Gruppe (1–64 Zeichen). Ohne Angabe `default`. Steht an der Sendung, in der Antwort, in `forOrder` und im Ereignis. |
| `sourceKey` | string \| null | nein | Versandquelle bzw. Lieferant, z. B. die LieferLotse-Lieferanten-ID ohne Fremdschlüssel |
| `externalId` | string | ja | **Idempotenz-Schlüssel**, z. B. `ordo:<supplierReplyId>`, bei mehreren Sendungen aus einer Antwort `ordo:<supplierReplyId>:<n>`. Derselbe Schlüssel liefert dieselbe Sendung, ohne neues Ereignis. |
| `occurredAt` | string (ISO 8601) \| null | nein | Zeitpunkt der Meldung; ohne Angabe gilt die aktuelle Zeit |
| `actor` | `{ type: user\|system\|integration, userId?: string, name?: string }` | ja | Auslöser, für das Ordo-Protokoll |
| `notifyCustomer` | bool \| null | nein | Kunden per Mail benachrichtigen (Abschnitt 5.1). Ohne Angabe: `true` bei `source = supplier`, `false` bei `manual`. |

Ablauf:
1. Positionen der Lieferung (`order_delivery`) zuordnen.
2. Sendung anlegen und `order_delivery.trackingCodes` um neue Nummern ergänzen. Vorhandene Nummern bleiben, keine Duplikate. Einzelne ungültige Nummern werden übersprungen und als Warnung gemeldet.
   *Ergänzung 06.12.2026 (KONZEPT §6, Entscheidung des Benutzers):* Danach setzt Vectura den Shopware-Lieferstatus
   dieser `order_delivery` über die State Machine: `ship_partially`, wenn ein Teil der Warenpositionen
   (`good == true`) in nicht stornierten Sendungen steckt, `ship`, wenn alle Mengen vollständig drin sind; nach einem
   Storno bzw. angehängten Positionen (5.3) entsprechend `reopen` bzw. `ship_partially`. Nur erlaubte Übergänge; steht
   die Lieferung in einem anderen Zustand (z. B. `returned`, `cancelled`), erzwingt Vectura nichts. Ein Fehler beim
   Übergang verhindert die Sendung nicht.
3. Ereignis `ld_vectura.shipment.shipped` mit `origin = supplier_message` bzw. `manual` auslösen (Abschnitt 3); das
   Flow-Ereignis nur mit `notifyCustomer` (Abschnitt 5.1).

Vor Schritt 1 prüft Vectura Wiederholungen (Abschnitt 5.3): erst `externalId`, dann die Sendungsnummern.

Antwort: `{ shipmentId, orderDeliveryId, groupKey, carrierKey, carrierName, trackingCodes[], trackingUrls[], created: bool, warnings[] }`
(`carrierName` seit der Ergänzung 08.12.2026, Abschnitt 1.1).
`created = false` heißt: Die Sendung war schon da, für diesen `externalId` oder mit allen gemeldeten Sendungsnummern
(dann mit Warnung `duplicate_tracking`, Abschnitt 5.3). In beiden Fällen gibt es kein Ereignis; Ausnahme
(Ergänzung 06.12.2026): angehängte Positionen in Fall 2 von 5.3 lösen `shipped` mit `supplement = true` aus.

**Weiteres Paket ohne Stückzahl** (*Ergänzung 06.12.2026, umgesetzt in v0.14.0; Benutzer vec-22-1 b*): Meldet `registerExternal`
eine Position ohne Menge (`quantity = null`), die schon vollständig in nicht stornierten Sendungen steckt (offene Menge
0), speichert Vectura sie in der neuen Sendung als `{ orderLineItemId, quantity: null, quantityUnknown: true }`, **ohne**
Warnung `quantity_exceeded` (bisher: bestellte Menge mit Warnung). Die Position zählt schon als versendet; eine
unbekannte Menge zählt für Mengen und Lieferstatus als 0 und ändert nichts. Gleiches gilt beim Nachtragen an eine
vorhandene Sendung (5.3) für eine neue Position ohne Menge. Mit ausdrücklicher Menge bleibt es bei der Überlieferung mit
`quantity_exceeded`. Das Feld `quantityUnknown` steht nur an solchen Einträgen (`true`), sonst fehlt es; so bleiben
bestehende Einträge unverändert.

`warnings[]` (die Sendung wird trotzdem angelegt; Ordo schreibt sie ins Protokoll):
- `{ code: "quantity_exceeded", orderLineItemId, ordered, reported }`: Überlieferung (im Druck üblich, ±10 %)
- `{ code: "tracking_code_invalid", trackingCode }`: einzelne Nummer übersprungen
- `{ code: "carrier_unknown", trackingCode }`: Carrier nicht erkannt
- `{ code: "duplicate_tracking", shipmentId, externalId, trackingCodes[], addedLineItems[] }`: Wiederholung, alle
  Nummern stecken schon in dieser Sendung; keine neue Sendung, kein Ereignis (Abschnitt 5.3, Felder dort)

### 1.1 Freier Name des Versanddienstleisters `carrierName` (umgesetzt in v0.18.0; Entwurf 08.12.2026, Benutzer „Ja, carrierName“, von Ordo bestätigt)

Lieferanten nennen oft einen Versanddienstleister, den Vectura nicht kennt (Spedition, Kurier, eigener Fahrer). Bisher
ging dieser Name verloren, die Sendung stand ohne Versanddienstleister da. Neu, nur zusätzliche Felder, `schema` bleibt 1:

- **Eingang:** `registerExternal` nimmt das optionale Feld `carrierName` (string | null). Vectura schneidet Leerzeichen
  am Rand ab; leer heißt `null`. Längere Texte kürzt Vectura auf 100 Zeichen, ohne Fehler und ohne Warnung (eine
  Lieferantenmeldung wird dafür nie abgelehnt). Dasselbe Feld nimmt die Admin-API für die Eingabe von Hand
  (`POST …/order/{orderId}/shipments`).
- **Speichern:** Vectura speichert den Namen an der Sendung so, wie gemeldet, unabhängig von `carrierKey`. Er legt
  keinen Versanddienstleister in den Stammdaten an, ändert `carrierKey` nicht und erzeugt keine `trackingUrls`. Die
  Warnung `carrier_unknown` kommt weiter, wenn kein Schlüssel ermittelt werden konnte, auch mit `carrierName`.
- **Wiederholung (5.3):** Eine vorhandene Sendung behält ihren Namen. Fehlt er dort und bringt die Wiederholung
  einen mit, trägt Vectura ihn nach, ohne Ereignis.
- **Ausgang:** `carrierName` (string | null) steht zusätzlich in der Antwort von `registerExternal`, in `forOrder`
  (Abschnitt 2), im Inhalt von `ShipmentStatusEvent` (Abschnitt 3) und in den Werten des Flow-Ereignisses (Mail-Vorlage `{{ carrierName }}` bzw.
  `{{ shipment.carrierName }}`). Ältere Sendungen und Sendungen ohne Angabe liefern `null`.
- **Anzeige:** Die Administration zeigt den Namen des Stammdaten-Versanddienstleisters, wenn `carrierKey` bekannt ist,
  sonst `carrierName` (neutrale Farbe). Im Datenblock des Schadensfalls (7.3) ist `carrier` dann
  `{ key: null, name: carrierName }`; eine Schadensfrist gibt es ohne Schlüssel weiter nicht (`reason = carrier_unknown`).
- **Empfänger:** Ordo schickt den Namen aus der Lieferantenmeldung mit, wenn es keinen `carrierKey` zuordnen kann (und
  darf ihn auch zusätzlich schicken). Wer das Feld nicht kennt, ignoriert es.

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

Antwort je Sendung: `{ shipmentId, orderDeliveryId, groupKey, key, status, lineItems[{ orderLineItemId, positionNumber, quantity, quantityUnknown? }], carrierKey, carrierName (seit 08.12.2026, 1.1), trackingCodes[], trackingUrls[], occurredAt }`. Dabei ist `key` der letzte Status-Schlüssel als voller Ereignisname wie in Abschnitt 3 (`ld_vectura.shipment.shipped`; Ordo gleicht damit den Statuskatalog ab), `status` die Kurzform zur Anzeige (`shipped` | `cancelled`) und `occurredAt` der Zeitpunkt (abgestimmt mit Ordo 03.12.2026). Hat die Bestellung keine Sendungen, ist die Antwort eine leere Liste. Einträge „weiteres Paket ohne Stückzahl“ (Abschnitt 1)
stehen als `{ orderLineItemId, quantity: null, quantityUnknown: true }` darin (Ergänzung 06.12.2026, umgesetzt in v0.14.0); die
Administration zeigt „Menge unbekannt“.

*Ergänzung 05.12.2026 (für die Sendungsliste in der Administration, Runde 18-2, nur zusätzliche Felder):* Jede Sendung
enthält außerdem `origin`, `externalId`, `reasonCode`, `reason` (wie bisher schon geliefert), `sourceKey` (string | null)
sowie `actor` und `cancelActor` (je `{ type, userId, name }` oder null): wer die Sendung gemeldet bzw. storniert hat.
`forOrder` ist ein Dienst für Plugins und die Admin-API (Recht `order:read`); diese Felder gehen nie in die Store-API
oder an Kunden.

## 3. Ereignisse

Es gibt ein PHP-Ereignis `Lohndruckerei\Vectura\Event\ShipmentStatusEvent` mit `getKey()` und `getPayload(): array`. Dazu gibt es je Schlüssel ein gleichnamiges Flow-Ereignis mit Bestellung, damit Mails und Flows möglich sind.

Schema 1 ist bewusst schlank (Benutzer, 03.12.2026: „Es braucht eigentlich nur "Versendet" und eine Sendungsnummer.
Der genaue Status von den Versanddienstleistern muss nicht einfließen.“):

| Schlüssel | Bedeutung | Auslöser (`origin`) |
|---|---|---|
| `ld_vectura.shipment.shipped` | Versendet, mit Sendungsnummer (auch ohne, z. B. Spedition) | `label` (Paketschein über Opus), `supplier_message` (über Ordo, `registerExternal`), `internal` (Opus „Versand fertig“, `registerExternal`), `manual` |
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
  "carrierKey": "dhl", "carrierName": null,
  "trackingCodes": ["00340434…"], "trackingUrls": ["https://…"],
  "occurredAt": "2026-12-03T14:05:00+00:00",
  "origin": "supplier_message", "externalId": "ordo:4711",
  "actorType": "integration", "actorUserId": null, "actorName": "Ordo",
  "notifyCustomer": true,
  "supplement": false,
  "reasonCode": null, "reason": null, "customerActionRequired": null
}
```

Regeln für die Felder:
- `eventId`: eindeutig je Meldung (UUID). Bei Wiederholung gleich, damit Empfänger Duplikate erkennen.
- `externalId`: aus `registerExternal`, sonst `null`. Am Präfix `ordo:` erkennt Ordo die eigene Übergabe. Ordo ergänzt dann nur `shipmentId` und `trackingUrls` und schreibt keinen zweiten Statuseintrag.
- Bei `cancelled` sind `reasonCode` (z. B. `label_cancelled`, `wrong_address`, `duplicate`), `reason` (Text) und `customerActionRequired` (bool) Pflicht, sonst `null`.
- Bei `origin = manual` ist `actorType = user` und `actorUserId` gesetzt.
- `notifyCustomer` (seit Runde 9, Feld kommt nur dazu): ob der Kunde benachrichtigt wird (Abschnitt 5.1). Bei
  `cancelled` immer `null`.
- `lineItems` (Ergänzung 06.12.2026, umgesetzt in v0.14.0; Benutzer vec-22-1 b): Ein Eintrag kann
  `{ orderLineItemId, quantity: null, quantityUnknown: true }` sein: weiteres Paket zu einer Position, die schon
  vollständig versendet war, Stückzahl unbekannt (Abschnitt 1). Empfänger zählen dafür **keine** Menge dazu; laut Ordo
  F25 a gilt eine Position ohne Stückzahl als „komplett“. `quantityUnknown` fehlt bei allen anderen Einträgen.
- `supplement` (Ergänzung 06.12.2026, Feld kommt nur dazu, bool): `true` nur bei `shipped` für Positionen, die an eine
  **vorhandene** Sendung angehängt wurden (Abschnitt 5.3): dieselbe `shipmentId`, `lineItems` = nur die angehängten
  Positionen bzw. Mengen, `notifyCustomer = false`, kein Flow-Ereignis (keine Mail). Sonst `false`. Empfänger zählen
  die Positionen zur vorhandenen Sendung dazu, statt eine neue anzulegen.

Wie Ordo die Schlüssel abbildet: `shipped` → „Versendet“; `cancelled` → Stand und Protokoll.

## 4. Ausblick (nicht Teil von schema 1)

Paketschein-Dienst (`LabelService::packaging`, `createLabel`, `cancelLabel`): Er steht in KONZEPT.md §9 Punkt 10 und wird mit dem Opus-Vertrag `contract/paketschein` verbindlich. **Umgesetzt in Abschnitt 11** (Versand-Sandbox S1, 15.12.2026).

## 5. Versandmail und Wiederholungen (Runde 9, 04.12.2026)

### 5.1 Kunden benachrichtigen (Entscheidung 3 c)

Die Mail „Ihre Sendung ist unterwegs“ hängt am Flow-Ereignis `ld_vectura.shipment.shipped`. Technisch getrennt:

| Ereignis | wann | für wen |
|---|---|---|
| PHP `ShipmentStatusEvent` (`shipped`, `cancelled`) | **immer**, bei jeder neuen Sendung und jedem Storno | Ordo, Opus, Partnerportal usw.: sehen weiter jede Sendung |
| Flow `ld_vectura.shipment.shipped` (`ShipmentFlowEvent`) | **nur mit Benachrichtigung** (`notifyCustomer = true`) | Flow Builder, Mail an den Kunden |
| Flow `ld_vectura.shipment.cancelled` | immer (keine Mail ausgeliefert) | Flow Builder |

`notifyCustomer` je Auslöser:

| `origin` | Vorgabe | änderbar |
|---|---|---|
| `supplier_message` (Ordo, `registerExternal` mit `source = supplier`) | `true` (wie bisher) | ja, über `notifyCustomer` |
| `label` (Paketschein über Opus, noch nicht gebaut) | `true` (wie bisher geplant) | – |
| `internal` (Opus „Versand fertig“, `registerExternal` mit `source = internal`) | `true` | ja: Opus reicht sein Häkchen „Kunden benachrichtigen“ immer ausdrücklich durch |
| `manual` (Admin-API, `registerExternal` mit `source = manual`) | `false` | ja: Häkchen „Kunden benachrichtigen“, Feld `notifyCustomer` |

Admin-API: `POST /api/_action/ld-vectura/order/{orderId}/shipments` nimmt `notifyCustomer` (bool, Vorgabe `false`).
Das Häkchen in der Oberfläche baut später der Bereich Arbeitsplatz.

Flows auf `ld_vectura.shipment.shipped` bedeuten damit „Kunde soll benachrichtigt werden“. Wer **jede** Sendung braucht,
hört auf `ShipmentStatusEvent`, nicht auf den Flow. Eine Flow-Bedingung auf `notifyCustomer` gibt es nicht
(Regeln im Flow Builder prüfen Bestellung und Warenkorb, keine Ereigniswerte).

### 5.2 Positionen in der Mail (Entscheidung 4 a)

Das Flow-Ereignis liefert zusätzlich den Wert `positions`: die Positionen **dieser** Sendung in Bestellreihenfolge,
`[{ orderLineItemId, label, productNumber, quantity }]` (`label` = Name der Bestellposition, `productNumber` aus dem
Payload, sonst `null`; `quantity` = versandte Menge). Die Vorlage `ld_vectura_shipment_shipped` (de und en) zeigt Name
und Menge. *Ergänzung 06.12.2026 (umgesetzt in v0.14.0, vec-22-1 b):* Eine Position „weiteres Paket ohne Stückzahl“ steht als
`{ …, quantity: null, quantityUnknown: true }` in `positions`; die Vorlage zeigt sie ohne Menge („weiteres Paket zu:
Aluverbund“ bzw. „additional parcel for: …“). Sendungsnummer und Link wie bisher. Vorhandene Vorlagen aktualisiert eine Migration nur, wenn sie noch unverändert ausgeliefert sind; geänderte
bleiben, wie sie sind (Variable `positions` steht dort trotzdem bereit).

### 5.3 Wiederholungen (Entscheidung 6 a)

`registerExternal` legt keine neue Sendung an und löst kein Ereignis aus (Ausnahme: angehängte Positionen, siehe
unten), wenn

1. derselbe `externalId` schon eine Sendung hat (wie bisher), oder
2. es dieselbe Bestellung ist und **alle** gemeldeten, gültigen Sendungsnummern schon in **einer** nicht stornierten
   Sendung dieser Bestellung stecken (Vergleich ohne Leerzeichen, Groß-/Kleinschreibung egal).

Im Fall 2 ist die Antwort die vorhandene Sendung mit `created = false` und der Warnung `duplicate_tracking`. Ohne
Nummern (Spedition, Abholung) greift Fall 2 nicht, dann zählt nur der `externalId`. Ist mindestens eine Nummer neu,
entsteht eine Sendung wie bisher. Ob Fall 2 vorliegt, hängt nur an den Nummern, nicht an Positionen und Mengen.

**Positionen nachtragen (Hinweis Ordo, 04.12.2026):** Meldet der Lieferant zum selben Paket eine weitere Position
(getrennte Mail, dieselben Nummern), trägt Vectura in Fall 2 die fehlenden Positionen bzw. Mengen still an der
vorhandenen Sendung nach, **ohne Mail**. *Ergänzung 06.12.2026 (Entscheidung „Ereignis ohne Mail“):* Werden dabei
Positionen bzw. Mengen angehängt (`addedLineItems` nicht leer), löst Vectura für diese `ld_vectura.shipment.shipped`
aus (nur `ShipmentStatusEvent`, kein Flow-Ereignis), mit derselben `shipmentId`, `lineItems` = nur die angehängten
Positionen (zusätzliche Menge) und `supplement = true` (Abschnitt 3). `created` bleibt `false`, die Warnung
`duplicate_tracking` bleibt. Ohne angehängte Positionen gibt es weiter kein Ereignis. Regeln: Eine neue Position bekommt die gemeldete Menge
(`null` = offene Menge); eine Position, die schon in der Sendung steht, wächst nur, wenn eine größere Menge gemeldet
wird (`null` = unverändert). Dieselbe Meldung zweimal ändert also nichts. Überlieferung meldet wie sonst
`quantity_exceeded`. Positionen der Bestellung, die es nicht gibt, sind wie sonst ein Fehler `line_item_not_found`.
`ShipmentStatusProvider::forOrder` zeigt danach die ergänzten Positionen.

Warnung `duplicate_tracking`, Felder:

| Feld | Typ | Bedeutung |
|---|---|---|
| `code` | `"duplicate_tracking"` | Wiederholung erkannt |
| `shipmentId` | string | vorhandene Sendung (dieselbe wie `shipmentId` der Antwort) |
| `externalId` | string \| null | `externalId` der vorhandenen Sendung (z. B. `ordo:4711` oder `manual:…`) |
| `trackingCodes` | string[] | gemeldete gültige Nummern, wie gemeldet (Vergleich ohne Leerzeichen und Groß-/Kleinschreibung) |
| `addedLineItems` | `[{ orderLineItemId, quantity }]` | nachgetragene Positionen bzw. Mengen (zusätzliche Menge), sonst leer |

Lesbarer Text für Ordo, z. B.: „Wiederholte Versandmeldung: Sendung schon vorhanden (Sendungsnummer …), keine neue
Sendung und keine Mail.“ und bei `addedLineItems` „… Positionen ergänzt.“

### 5.4 Auslieferung des Flows (Entscheidung 5 b)

Der Flow „Vectura: Versandmail …“ wird weiter **ausgeschaltet** ausgeliefert und im Live-Shop von Hand eingeschaltet.
Im Testshop LD-DEV ist er eingeschaltet.

### 5.4a Abschluss-Fassung der Versandmail: `orderCompleted` (ergänzt 20.12.2026, Testtag B15, Freigabe durch Umgebung nach Regel 13.12.)

Das Flow-Ereignis `ld_vectura.shipment.shipped` trägt zusätzlich den Mail-Wert `orderCompleted` (bool, oberste Ebene wie `complaintId`; nicht Teil der Nutzlast `shipment`):
- Vectura liest den Bestellstatus **kurz vor dem Auslösen frisch** aus der Datenbank: `completed` (Ordo setzt ihn vor dem Ereignis, auch bei Lieferantensendungen aus `registerExternal`) oder, ohne Ordo, alle Lieferungen `shipped`, ergibt `true`. Bei Fehlern gilt `false`.
- Ersatzsendungen (`complaintId` gesetzt) und andere Ereignisse als `shipped` haben immer `false`.
- Die Vorlage „Sendung versendet“ zeigt bei `true` die Abschluss-Fassung („… komplett versandt“, „Mit dieser Sendung ist Ihre Bestellung Nr. … vollständig unterwegs.“), sonst „… unterwegs“ und „teilweise unterwegs; weitere Sendungen folgen.“. Der Betreff bleibt wegen der 255-Zeichen-Spalte kurz. Es geht immer genau eine Mail je Sendung hinaus; der Shopware-Flow „Order enters status completed“ bleibt aus.
- Reine Ergänzung: bestehende Werte und Texte anderer Plugins ändern sich nicht. Eigene Vorlagen ohne den Wert zeigen weiter ihren bisherigen Text.

### 5.5 Positionsnummer „Best.-Nr. - Pos.“ (umgesetzt in v0.15.0, 06.12.2026, Benutzer vec-24-1 b, Ordo F27 a)

Vectura nennt Positionen überall mit der Positionsnummer vorweg, in derselben Schreibweise wie Ordo, Opus, Proba,
Partnerportal und Mensura (N3 „Einstellungen wie Best.-Nr. …“, `RepeatOf::label`): **Bestellnummer, Leerzeichen,
Bindestrich, Leerzeichen, Position**, z. B. `269453 - 1`.

- **Quelle:** `order.orderNumber` und `order_line_item.position` (1, 2, …) der Live-Version, nur Positionen der obersten
  Ebene, wie bei Mensura N3. Keine eigene Zählung nur der Warenpositionen.
- **Feld `positionNumber`** (string | null), nur zusätzlich, `schema` bleibt 1. `null`, wenn die Bestellnummer fehlt, die
  Position kleiner als 1 ist oder die Position unter einer anderen hängt (`parentId`).
  - in `positions` des Flow-Ereignisses der Versandmail (5.2) und der Mail „Abholbereit“:
    `[{ orderLineItemId, positionNumber, label, productNumber, quantity, quantityUnknown? }]`;
  - in `lineItems` von `forOrder` (Abschnitt 2) und damit in der Admin-API der Sendungen
    (`GET /api/_action/ld-vectura/order/{orderId}/shipments`):
    `{ orderLineItemId, positionNumber, quantity, quantityUnknown? }`. Die Administration zeigt sie in der Sendungskarte.
  - Nicht im Ereignis-Inhalt `ld_vectura.shipment.*` (Abschnitt 3); Empfänger kennen `orderNumber` und die Position.
- **Mails** (Versandmail und „Abholbereit“, HTML und Text, de und en): eine Zeile je Position, Nummer vorweg,
  - `269453 - 1: 2 × Aluverbund` bzw. `269453 - 1: 2 × Aluminium composite`;
  - weiteres Paket ohne Stückzahl: `269453 - 1: weiteres Paket zu: Aluverbund` bzw.
    `269453 - 1: additional parcel for: …`;
  - ohne `positionNumber` wie bisher ohne Nummer.
  Vorhandene Vorlagen ersetzt eine Migration nur, wenn sie noch unverändert ausgeliefert sind (wie 5.2).

## 6. Interne Produktion: Meldung „Versand fertig“ von Opus (05.12.2026, Opus-Vertrag 0.12, N6a)

Abgestimmt mit Opus Kern (Opus `docs/contract/README.md` Abschnitt 0.12, „Meldung an Vectura“, Opus main 287ad52).
Opus sammelt die internen Positionen einer Bestellung mit gleichem Termin und gleicher Lieferadresse an der Station
„Versand“ und meldet je Gruppe **einmal** „Versand fertig“. Opus ruft dafür `registerExternal` als PHP-Dienst
(`container->has()`), nicht die HTTP-Route.

**Erkennung:** Die Erweiterung ist vorhanden, wenn die öffentliche Konstante
`Lohndruckerei\Vectura\Service\ShipmentService::SOURCE_INTERNAL` (= `'internal'`) existiert. Opus prüft sie zusätzlich
zu `has()`; fehlt sie (ältere Vectura-Version), meldet Opus nichts an Vectura und arbeitet wie ohne Vectura.
`origin` gibt der Aufrufer nicht mit, Vectura leitet ihn aus `source` ab.

| Feld | Wert von Opus |
|---|---|
| `source` | `internal` → `origin = internal` |
| `externalId` | `opus:<groupId>`, wird nie neu vergeben; „trotzdem freigeben“ ergibt eine neue Gruppe mit neuer ID |
| `groupKey` | `groupKey` der Opus-Gruppe |
| `lineItems` | alle nicht stornierten Jobs der Gruppe, `quantity` immer ausdrücklich (Menge des Jobs) |
| `trackingCodes` | von Hand eingetragene Nummern, **auch leer** (z. B. Spedition, Bote) |
| `notifyCustomer` | Häkchen „Kunden benachrichtigen“, Vorgabe an |
| `actor` | `{ type: "user", userId, name }` des Mitarbeiters, der „Versand fertig“ auslöst (Pflicht) |
| `occurredAt` | Zeitpunkt von „Versand fertig“ |
| `complaintId`, `complaintNumber` | ab Opus 0.14 aus der Gruppe (Ersatzgruppe einer Reklamation), sonst `null`; Abschnitt 7.5 |

Regeln:
- Vectura legt **eine** Sendung an (auch mit mehreren Nummern), löst `ShipmentStatusEvent` `shipped` aus und mit
  `notifyCustomer` das Flow-Ereignis, also **eine** Mail. Ordo setzt daraus „Versendet“ wie bei allen Sendungen.
- **Ohne Nummern** entsteht die Sendung ohne Tracking. Die Mail „Ihre Sendung ist unterwegs“ nennt dann nur die
  Positionen; der Block mit Sendungsnummern entfällt (Vorlage unverändert). `trackingCodes`/`trackingUrls` sind leer.
- **Wiederholung:** Derselbe `externalId` liefert dieselbe Sendung mit `created = false`, ohne Ereignis und ohne Mail.
  Ohne Nummern greift die Nummernprüfung aus 5.3 nicht, dann schützt nur der `externalId`. Opus speichert
  `shipmentId` auch bei `created = false`.
- **Ablehnung:** wie in Abschnitt 1 über `ShipmentException` (`getErrorCode()`); Opus fängt `\RuntimeException` und
  liest den Code über `method_exists($e, 'getErrorCode')`. Warnungen (`warnings[]`) sind kein Fehler.
- **Abholung:** Bei Bestellungen mit `order.customFields.ld_vectura_pickup` ruft Opus `registerExternal` **nicht**;
  Opus löst stattdessen `opus.shipment.pickup_ready` aus. Eine Mail „Abholbereit“ von Vectura darauf ist geplant
  (KONZEPT §9 Punkt 14), nicht Teil dieser Ergänzung.
- Das Payload-Feld `externalId` trägt das Präfix `opus:`; Ordo behandelt die Sendung wie jede fremde Meldung.

**Paketschein (N6b, später):** `registerExternal` bekommt dann `labelReference`; eine beim Label vorbereitete Sendung
(`prepared`, ohne Ereignis, Nummern noch nicht in `order_delivery`) wird damit versendet. Nicht Teil von schema 1.

## 7. Reklamation „Transportschaden“ und Ersatzsendung (umgesetzt in v0.16.0; Entwurf 06.12.2026, Benutzer vec-25-1 a, Ordo F29 a, Ordo-Vertrag 1.10 5.7.8)

Ordo führt die Reklamation (Ordo-Vertrag 1.10, 5.7). Vectura hilft bei der Schadensmeldung beim Versanddienstleister und
verschickt den Ersatz. Es gibt keine Schnittstelle zum Versanddienstleister; die kommt mit N6b (Sendungsverfolgung,
Zustelldatum, Meldung direkt aus Vectura). Kopplung nur lose: Ereignisnamen als String, IDs ohne Fremdschlüssel.

### 7.1 Versanddienstleister: Schadensfrist und Schadensformular

Zwei neue Felder am Versanddienstleister (`ld_vectura_carrier`), vom Benutzer gepflegt (Vectura gibt keine Rechtsauskunft):

| Feld | Typ | Bedeutung |
|---|---|---|
| `damageClaimDays` | int \| null | Schadensfrist in Tagen. `0` = unverzüglich, `null` = nicht gepflegt (keine Frist angezeigt). Beispiel DHL: 7 |
| `damageClaimUrl` | string \| null | Link zum Schadensformular des Versanddienstleisters (http/https, ≤ 500 Zeichen) |

**Frist „Schaden melden bis“:** Vectura kennt das Zustelldatum nicht (erst mit N6b). Gerechnet wird deshalb ab dem
Versanddatum der Sendung (`shippedAt`, Datum in der Zeitzone des Shops): `deadline = Versanddatum + damageClaimDays`
Kalendertage. Das liegt eher zu früh als zu spät. Bei `0` ist `deadline` das Versanddatum und `immediately = true`
(Anzeige „unverzüglich“). Ohne gepflegte Frist oder ohne Versanddienstleister ist `deadline` `null`.

### 7.2 Eingang: Ereignis `ordo.complaint.transport_damage` (von Ordo)

Vectura hört auf den Namen `ordo.complaint.transport_damage` (Flow-Ereignis, `ScalarValuesAware`) und liest die Werte
unter `getValues()['complaint']` (festgelegt von Ordo, Vertrag 1.10, 5.7.8, wie `payment`, `stage`, `position`; als
Rückfall auch auf oberster Ebene):

```json
{
  "complaintId": "…", "complaintNumber": "REKLA_270001 - 1", "orderId": "…",
  "positions": [{ "orderLineItemId": "…", "positionReference": "REKLA_270001 - 1", "quantity": 2 }],
  "shipmentIds": ["…"],
  "receivedAt": "2026-12-08"
}
```

Ordo hat den Entwurf geprüft (06.12.2026): Werte unter `complaint`, Zusatzfelder in `ld_vectura.damage.reported` (7.4)
passen; doppelte Meldungen erkennt Ordo an der `eventId`.

Ablauf:
1. Je betroffener Sendung speichert Vectura einen **Schadensfall** (`ld_vectura_damage_report`). Betroffen sind die
   Sendungen aus `shipmentIds`, soweit sie zur Bestellung gehören. Ist `shipmentIds` leer, nimmt Vectura alle nicht
   stornierten Sendungen der Bestellung, die eine der Positionen enthalten (Ersatzsendungen anderer Reklamationen
   zählen mit). Gibt es keine, entsteht ein Schadensfall ohne Sendung (`shipmentId = null`), damit die Administration
   ihn trotzdem zeigt.
2. Kommt das Ereignis für dieselbe Reklamation erneut (Ordo sendet es auch bei Änderung der Art auf Transportschaden),
   aktualisiert Vectura Nummer, Positionen und `receivedAt` des Schadensfalls (Schlüssel `complaintId` + `shipmentId`).
   „Gemeldet am“ und Aktenzeichen bleiben. Unbekannte Bestellung oder fehlende `complaintId`: nichts speichern, nur
   protokollieren (Log), nie eine Ausnahme an Ordo.

**Schadensfall** (Felder mit stabilen Schlüsseln, für spätere Auswertungen; nie umbenennen):

| Feld | Typ | Bedeutung |
|---|---|---|
| `id` | Hex-ID | fest aus `complaintId` + `shipmentId` gebildet |
| `orderId`, `shipmentId` | Hex-ID, `shipmentId` \| null | Bestellung, Sendung (ohne Fremdschlüssel) |
| `complaintId`, `complaintNumber` | string | Reklamation in Ordo, z. B. `REKLA_270001 - 1` |
| `problemType` | string | immer `transport_damage` (stabiler Schlüssel wie bei Ordo) |
| `positions` | `[{ orderLineItemId, positionReference, quantity }]` | betroffene Positionen, wie von Ordo |
| `receivedAt` | `Y-m-d` \| null | „erhalten am“ laut Kunde |
| `carrierKey` | string \| null | Versanddienstleister der Sendung beim Anlegen |
| `deadlineAt` | `Y-m-d` \| null | „Schaden melden bis“ (7.1), beim Anlegen festgehalten, bei jedem Lesen neu gerechnet |
| `reportedAt` | `Y-m-d` \| null | „gemeldet am“ (beim Versanddienstleister) |
| `carrierReference` | string \| null | Aktenzeichen des Versanddienstleisters |
| `reportedBy` | `{ type, userId, name }` \| null | wer „gemeldet“ eingetragen hat |
| `createdAt`, `updatedAt` | Zeitpunkt | |

### 7.3 Admin-API

`GET /api/_action/ld-vectura/order/{orderId}/damage-reports` (Recht `order:read`): Liste der Schadensfälle der Bestellung,
älteste zuerst. Je Eintrag die Felder aus 7.2 und dazu:

- `deadline`: `{ date: "Y-m-d" | null, days: int | null, immediately: bool, overdue: bool, reason: string | null }`
  (`overdue`: Datum vorbei und noch nicht gemeldet). `reason` sagt, warum es keine Frist gibt (Ergänzung 07.12.2026,
  Shop-Test): `no_shipment` (Schadensfall ohne Sendung), `carrier_unknown` (Sendung ohne Versanddienstleister bzw.
  unbekannter Schlüssel), `not_configured` (Frist am Versanddienstleister nicht gepflegt); mit Frist `null`;
- `claimUrl`: Link zum Schadensformular des Versanddienstleisters oder `null`;
- `data`: der **Datenblock** zum Kopieren in das Schadensformular:
  - `carrier` `{ key, name }` | null, `trackingCodes[]`, `trackingUrls[]`, `shippedAt` (`Y-m-d`);
  - `recipient` `{ company, name, street, additionalAddressLine1, additionalAddressLine2, zipcode, city, country }`
    (Lieferadresse der Lieferung, Ländername in der Sprache der Bestellung);
  - `positions[]`: Inhalt der Sendung `{ orderLineItemId, positionNumber („Best.-Nr. - Pos.“, 5.5), label, quantity,
    quantityUnknown?, valueNet }`; `valueNet` = Netto-Stückpreis × Menge, `null` bei unbekannter Menge;
  - `goodsValueNet` (Summe der bekannten `valueNet`, zwei Nachkommastellen), `goodsValueComplete` (false, wenn eine
    Menge unbekannt ist), `currency` (ISO-Code der Bestellung);
  - `text`: derselbe Block als fertiger Text (Zeilen, Sprache der Administration nach `Accept-Language`, sonst de).
  Ohne Sendung (`shipmentId = null`) ist `data` `null`.

`POST /api/_action/ld-vectura/damage-report/{id}/reported` (Recht `ld_vectura.damage`, ab 8.5 ohne `order:update`), Inhalt
`{ reportedAt?: "Y-m-d" (Vorgabe heute), carrierReference: string (1–100 Zeichen, Pflicht) }`; unbekannte Felder werden
abgelehnt. Speichert „gemeldet am“, Aktenzeichen und `reportedBy` (angemeldeter Benutzer) und löst danach
`ld_vectura.damage.reported` aus (7.4). Erneutes Speichern ändert die Werte und löst das Ereignis erneut aus (neue
`eventId`). Antwort: der Schadensfall wie im GET. Fehler (`errors[0].code`): `LD_VECTURA__DAMAGE_REPORT_NOT_FOUND` (404),
`LD_VECTURA__INVALID_INPUT` (400).

`forOrder` (Abschnitt 2) liefert je Sendung zusätzlich `complaintId` und `complaintNumber` (Ersatzsendung, 7.5, sonst
`null`) sowie `damageReports[]` `{ id, complaintId, complaintNumber, deadlineAt, reportedAt, carrierReference }`.

### 7.4 Ausgang: Ereignis `ld_vectura.damage.reported` (an Ordo)

PHP-Ereignis `Lohndruckerei\Vectura\Event\DamageReportedEvent` (`getPayload()`) und gleichnamiges Flow-Ereignis mit
Bestellung, Werte in `getValues()['damage']`. Inhalt (Felder von Ordo 5.7.8 plus Bezug):

```json
{
  "schema": 1, "eventId": "…",
  "complaintId": "…", "complaintNumber": "REKLA_270001 - 1",
  "orderId": "…", "orderNumber": "270001",
  "shipmentId": "…", "damageReportId": "…",
  "carrierKey": "dhl", "trackingCodes": ["…"],
  "reportedAt": "2026-12-09", "carrierReference": "DHL-123456",
  "actorType": "user", "actorUserId": "…", "actorName": "…",
  "occurredAt": "2026-12-09T10:15:00+00:00"
}
```

### 7.5 Ersatzsendung: `registerExternal` mit `complaintId`

Neue optionale Felder in `$input` (Abschnitt 1):

| Feld | Typ | Bedeutung |
|---|---|---|
| `complaintId` | string \| null | Reklamation in Ordo (1–64 Zeichen). Gesetzt = **Ersatzsendung** |
| `complaintNumber` | string \| null | Anzeige, z. B. `REKLA_270001 - 1`; ohne Angabe nimmt Vectura die Nummer aus einem Schadensfall derselben Reklamation, sonst `null` |

Regeln für Ersatzsendungen:
- Sie gehören zur **ursprünglichen** Bestellung und Lieferung. Vectura ändert die Bestellung nicht und berechnet
  **keine** Versandkosten (auch sonst berechnet `registerExternal` keine).
- **Mengen:** Ersatz kommt zur Originalmenge dazu. Eine ausdrückliche Menge gilt, wie sie ist, ohne
  `quantity_exceeded`. `quantity = null` heißt: die Menge der Position im Schadensfall derselben Reklamation, sonst die
  bestellte Menge.
- **Lieferstatus:** Ersatzsendungen zählen nicht zu den versendeten Mengen (Schritt 2 in Abschnitt 1, `shippedQuantities`)
  und ändern den Shopware-Lieferstatus nicht. Ebenso zählen sie nicht bei der offenen Menge normaler Sendungen.
- **Wiederholungen (5.3):** Fall 2 vergleicht nur Sendungen mit derselben `complaintId` (bzw. beide ohne).
- **Ereignis:** `ld_vectura.shipment.shipped` (und `cancelled` bei Storno) trägt `complaintId` und `complaintNumber` in
  der Nutzlast (Abschnitt 3; bei normalen Sendungen `null`). Ordo ordnet die Sendung damit der Reklamation zu und zählt
  sie nicht als Mehrmenge (Ordo-Vertrag 1.10, 5.7.8).
- **Mail:** Die Versandmail (5.1/5.2) einer Ersatzsendung hat den Betreff „Ersatzlieferung zu Reklamation
  REKLA_270001 - 1, Bestellung 270001“ bzw. „Replacement delivery for complaint …, order …“ (ohne Nummer
  „Ersatzlieferung zur Bestellung …“ / „Replacement delivery for order …“; Betreff höchstens 255 Zeichen, Spalte
  `mail_template_translation.subject`; dafür trägt das Flow-Ereignis zusätzlich die Werte `complaintId` und
  `complaintNumber` auf oberster Ebene) und die Zeile „Ersatzlieferung zu Reklamation …“ / „Replacement delivery for
  complaint …“ über den Positionen. Ohne Nummer: „Ersatzlieferung zu Ihrer Reklamation“. Neue Vorlagen per Migration nur, wenn unverändert (wie 5.2).
- `forOrder` und die Antwort von `registerExternal` tragen `complaintId` und `complaintNumber`.

**Ersatz aus der internen Produktion (Opus 0.14, mit Opus abgestimmt 06.12.2026):** Ab Opus 0.14 tragen alle
Opus-Ereignisse mit `shipmentGroup` die Felder `complaintId` und `complaintNumber` (z. B. `REKLA_270001 - 1`, unverändert
übernommen) und `origin = "complaint"`; bei normalen Gruppen sind beide `null`. Eine Ersatzgruppe ist immer eine eigene,
neue Gruppe, ihre `lineItems` enthalten nur Ersatzmengen.
- „Versand fertig“ (Abschnitt 6): Opus gibt `complaintId` und `complaintNumber` der Gruppe an `registerExternal` mit.
  Die Sendung entsteht als Ersatzsendung mit allen Regeln oben.
- „Abholbereit“ (`opus.shipment.pickup_ready`): Vectura liest `shipmentGroup.complaintId` und
  `shipmentGroup.complaintNumber` und gibt sie im Flow-Ereignis `ld_vectura.pickup.ready` als Werte `complaintId` und
  `complaintNumber` weiter (sonst `null`). Die Mail „Abholbereit“ bleibt unverändert.

## 8. Eigenes Recht `ld_vectura.ship` zum Melden von Sendungen (freigegeben vom Benutzer am 09.12.2026, vec-V-R)

**Anlass:** Beim Probedurchlauf der Testphase (09.12.2026) konnte die Buchhaltung Sendungen melden, weil die Admin-API nur das
Shopware-Recht `order:update` prüfte, das Buchhaltung für Rechnungen und Dokumente hat.

**Neu:** zusätzliches Recht `ld_vectura.ship` („Sendungen melden“; Bereich „Zusätzliche Berechtigungen“, abhängig von
`ld_vectura.viewer`, ohne eigene Entity-Rechte). Die folgenden Admin-API-Routen verlangen künftig **beides**,
`ld_vectura.ship` **und** `order:update`; ein fehlendes Recht ergibt 403:
| Route | bisher |
|---|---|
| `POST /api/_action/ld-vectura/dispatch/ship` (Versand-Arbeitsplatz, Melden und Sammelmeldung) | `order:update` |
| `POST /api/_action/ld-vectura/order/{orderId}/shipments` (Sendung von Hand) | `order:update` (ab 8.3 entfällt, nur `ld_vectura.ship`) |
| `POST /api/_action/ld-vectura/shipment/{id}/cancel` (Storno) | `order:update` (ab 8.3 entfällt, nur `ld_vectura.ship`) |
| `POST /api/_action/ld-vectura/order/{orderId}/shipping-method` (Versandart umstellen) | `order:update` (ab 8.4 nur `ld_vectura.change_shipping_method`) |
| `POST /api/_action/ld-vectura/damage-report/{id}/reported` („Als gemeldet markieren“, 7.3) | `order:update` (ab v0.20.0 `ld_vectura.ship`, ab 8.1 `ld_vectura.damage`, die Oberfläche verlangte bis dahin zusätzlich `ld_vectura.editor`; **ab 8.5 nur `ld_vectura.damage`**, E-1d) |

Lesende Routen (`order:read`, `ld_vectura_shipment:read`) bleiben unverändert. **Nicht betroffen:** die Dienste für andere
Plugins (`registerExternal` für Opus und Ordo, Abschnitt 1 und 6): Sie prüfen kein Benutzerrecht, wie bisher.
**Oberfläche:** Die Knöpfe „Sendung von Hand anlegen“, „Stornieren“, „Versandart umstellen“, „Als versendet melden“ und
„Gewählte als versendet melden“ sind ohne das Recht gesperrt (Hinweis „Keine Berechtigung …“).
**Rollen auf LD-DEV:** „Vectura – Versand“ und „Vectura – Chef“ bekommen `ld_vectura.ship` (Handarbeit im Testsystem, Plugin-Rollen
tragen es nicht von selbst). Kundenservice, Produktion und Buchhaltung bleiben ohne (sehen nur). *Hinweis:* Die Probedurchlauf-Sitzung
nannte „Versand und Produktion“; Produktion soll nach dem Probedurchlauf (Sepp bekommt 403) bewusst nicht melden dürfen.
**Rückwärtsverträglichkeit:** Wer bisher `order:update` hatte und nicht `ld_vectura.ship`, verliert die Melderechte; Admin-Benutzer
(Administrator-Flag) sind nicht betroffen. Keine Änderung an Schema, Diensten oder Ereignissen; nur Rechte der Admin-API.
Gültig ab v0.20.0 (Version freigegeben vom Benutzer am 09.12.2026).

### 8.1 Schmales Recht `ld_vectura.damage` zum Melden von Schadensfällen (freigegeben vom Benutzer am 10.12.2026; gültig ab v0.21.0)
Anlass (Testplan Schritt 15): „Als gemeldet markieren“ soll Versand und Kundenservice möglich sein, ohne dass sie Tarife und Zonen
ändern dürfen (`editor`) oder Sendungen stornieren (`ship`). Neues zusätzliches Recht `ld_vectura.damage` („Schaden als gemeldet
markieren“, hängt von `ld_vectura.viewer` ab, keine eigenen Entity-Rechte). `POST …/damage-report/{id}/reported` verlangt künftig
**`ld_vectura.damage` und `order:update`** (statt `ld_vectura.ship` und `order:update`); Knopf „Schaden gemeldet“ genau dieses Paar
(kein `editor` mehr). Lesen unverändert (`order:read`). **Rückwärtsverträglich nur mit Handarbeit:** Rollen mit `ld_vectura.ship`
verlieren das Melden von Schäden, bis `ld_vectura.damage` dazukommt; auf LD-DEV bekommen „Vectura – Versand“, „Vectura – Chef“ und
„Vectura – Kundenservice“ beides bzw. `damage`. Keine Änderung an Schema, Diensten oder Ereignissen.

### 8.2 Versand-Arbeitsplatz ohne `order:update` (Welle 2 V1, freigegeben vom Benutzer am 15.12.2026 in der Sitzung Vectura-Entwicklung, Antwort „Freigeben (Empfehlung)“)
Anlass: Die Rolle Logistik (Lisa) hat `ld_vectura.ship`, aber kein `order:update`; „Melden“ im Versand-Arbeitsplatz war gesperrt.
Die Routen `POST /api/_action/ld-vectura/dispatch/ship` und `…/dispatch/pickup-ready` verlangen künftig nur **`ld_vectura.ship`**
(bisher zusätzlich `order:update`); Vectura schreibt dafür im Systembereich. Alle anderen Routen aus Abschnitt 8 bleiben unverändert.
Rückwärtsverträglich: Wer beides hatte, kann weiter melden; es kommt nur ein Weg hinzu. Keine Änderung an Schema, Diensten, Ereignissen.

### 8.3 Sendung von Hand und Storno ohne `order:update` (Freigabe des Benutzers 20.12.2026, Wortlaut „Nur eigenes Recht (Empfohlen)“, weitergegeben von Umgebung LD-DEV)
`POST …/order/{orderId}/shipments` und `POST …/shipment/{id}/cancel` verlangen künftig nur **`ld_vectura.ship`** (bisher zusätzlich
`order:update`); Vectura schreibt im Systembereich, wie in 8.2. Unverändert bleiben `…/shipping-method` (ändert Bestellung und Summen)
und `…/damage-report/{id}/reported` (`ld_vectura.damage` + `order:update`). Rückwärtsverträglich: Wer beides hat, arbeitet wie bisher.

### 8.4 Versandart umstellen mit eigenem Recht und Protokoll (Benutzer 21.12.2026, Wortlaut „A - Aber man sollte ein Recht dafür setzen können. Die Änderung muss in der Übersicht oder Akte erscheinen …“, weitergegeben von Umgebung LD-DEV)
`POST …/order/{orderId}/shipping-method` verlangt künftig nur das neue Recht **`ld_vectura.change_shipping_method`** („Versandart einer Bestellung
umstellen“, in der Rollenverwaltung unter „Zusätzliche Berechtigungen“ setzbar); `order:update` und `ld_vectura.ship` entfallen dafür. Die
Migration 1798675200 trägt es in Rollen mit `ld_vectura.ship` und „Arbeitsplatz – Kundenservice“ ein. **Protokoll:** Jede echte Umstellung
(kein Trockenlauf) hängt an `order.customFields.ld_vectura_method_log` einen Eintrag an (letzte 20): `{ at (ISO UTC), userId, userName,
fromId, fromName, toId, toName, shippingBefore, shippingAfter, totalBefore, totalAfter }`. Vectura zeigt den letzten Eintrag auf der
Versandkarte; Ordo darf das Feld lesen (rein additiv, kein neues Ereignis). Bestehendes bleibt verträglich (Antwort des Endpunkts unverändert).

## 9. Ausgangskorb, Teillieferung und Abholung (Stationen Stufe 4; freigegeben vom Benutzer am 13.12.2026)

Grundlage: `fragenkatalog/KONZEPT-STATIONEN.md` Fassung 2.1, §4.7 (vec-ST-2 a, vec-ST-3 a, vec-ST-4 a, E13), §11.4 (eine Rechnung
am Ende), abgestimmt mit Opus (Opus-Vertrag 0.19) und Ordo (Ordo-Vertrag 1.24). **Nur ergänzt:** Schema, Dienste und Ereignisse aus 1–8
bleiben; neu ist eine Sperre an der Route des Versand-Arbeitsplatzes und das Lesen einer Ordo-Freigabe.

### 9.1 Begriffe
| Begriff | Bedeutung |
|---|---|
| **Verpackung** (Opus, je Position) | Teil prüfen, verpacken, **quittieren**. Der Opus-Job endet damit; Ordo setzt die Position wie bisher auf `ready_to_ship` |
| **Ausgangskorb** (Vectura, Station „Versand“ bzw. „Abholung“) | Karte je Bestellung, sobald mindestens eine Position `ready_to_ship` ist und offene Menge hat; sortiert nach Liefertermin |
| **vollständig** | keine Position fehlt mehr. Fehlend ist jede Warenposition (`good`), die nicht storniert, nicht versendet und nicht im Korb ist – außer Lieferantenware, die direkt zum Kunden geht (Ordo `target = supplier` ohne `goodsIn`; Anzeige „kommt direkt vom Lieferanten“) |
| **Teillieferung** | von Ordo freigegebene Auswahl von Positionen mit Grund (Knopf und Vertrag bei Ordo, 9.4); gilt für genau eine Sendung |

### 9.2 Schalter und Dienst für Opus (Opus-Vertrag 0.19)
- Die frühere Plugin-Einstellung `LdVectura.config.outboxActive` entfällt seit 22.12.2026 (Opus bündelt nicht mehr, U-2); der Korb ist an, sobald Ordo da ist.
- Öffentlicher Dienst `Lohndruckerei\Vectura\Service\Dispatch\OutboxService` (Dienst-ID = Klassenname; registriert nur, wenn Vectura aktiv
  ist) mit `isEnabled(): bool` (für Opus) und `isActive(?string $salesChannelId = null): bool` (gleich, je Verkaufskanal). `true` nur, wenn die
  Einstellung an ist **und** Ordo vorhanden ist. Opus prüft `container->has()` und ruft `isEnabled()`: bei `true` endet der Job mit dem
  Quittieren an der Verpackung (kein Sammeln, kein „Versand fertig“, kein `opus.shipment.pickup_ready`); sonst N6a wie bisher (Abschnitt 6).
- **Umstellung:** Sendungsgruppen, die beim Einschalten schon sammeln (`collecting`/`ready`), laufen nach dem alten Weg zu Ende; Vectura nimmt
  ihr `registerExternal` weiter an (ohne Sperre, 9.3). Neue Jobs gehen in den Korb.

### 9.3 Sperre beim Versenden (nur Station Versand)
`POST /api/_action/ld-vectura/dispatch/ship` (Rechte unverändert, Abschnitt 8): Ist der Korb aktiv und hat die Bestellung Positionen in Ordo,
gehen nur Positionen raus, die im Korb liegen, und nur, wenn die Bestellung **vollständig** ist oder eine offene **Teillieferung** sie umfasst.
Sonst lehnt Vectura diese Bestellung ab: Ergebnis `{ orderId, ok: false, code: "LD_VECTURA__ORDER_INCOMPLETE", error }` (Text für den
Benutzer), die anderen Bestellungen der Sammelmeldung laufen weiter. Intern `ShipmentException` mit `getErrorCode() = order_incomplete`.
**Nicht gesperrt:** `registerExternal` (Lieferant, Opus, Ordo; Abschnitte 1, 6, 7.5) und die Sendung von Hand in der Bestellung
(`POST …/order/{orderId}/shipments`, Korrekturen). Ohne Ordo oder bei abgeschaltetem Korb keine Sperre (wie bis v0.21).

### 9.4 Teillieferung (Knopf und Vertrag bei Ordo, Ordo-Vertrag 1.24, 5.15.3)
- Der Knopf „Teillieferung …“ an der Karte im Ausgangskorb ruft Ordos Route `POST /api/_action/ld-ordo/order/{ordoOrderId}/partial-delivery`
  (bzw. Ordos Dialog `lo-partial-delivery-modal`, wenn registriert) mit Positionen und **Grund (Pflicht)**; die Versandkosten entscheidet der
  Kundenservice (Ordo). Ohne Ordo-Recht dazu (403) stellt Vectura stattdessen eine **Anfrage** an den Kundenservice
  (`…/partial-delivery/request`, Recht `ld_vectura.ship`).
- Vectura speichert keine Freigabe selbst. Es liest die **offenen** Teillieferungen (`status = released`) und den aktuellen Schritt jeder Position
  (`stepLabel`) aus Ordos öffentlichem Lesedienst **`ordo.shipping_overview`** (`forOrders(array $orderIds)`, ein Aufruf je Liste, nur mit
  `container->has()`). Ohne den Dienst (Ordo vor 1.24) gibt es keine Teillieferung im Korb; Stand und Status kommen dann aus 9.7.
- Versendbar sind die freigegebenen Positionen, die im Korb liegen (Meldung mit `quantity: null`, ganze offene Menge). Ordo erkennt an den
  `orderLineItemId` der Sendung (`ShipmentStatusEvent`), dass die Teillieferung versendet ist, und setzt sie auf `shipped`; damit ist sie
  erledigt, der Rest bleibt im Korb und wartet wieder auf Vollständigkeit (oder eine neue Freigabe).
- **Rechnung:** Vectura erzeugt keine Belege. Bei Teillieferung gibt es **eine Rechnung am Ende** nach der letzten Sendung (§11.4; Ordo
  `ordo.order.fully_shipped`). Den Lieferstatus setzt Vectura wie bisher (`ship_partially`, dann `ship`, Abschnitt 1).

### 9.5 Abholung
Gleiche Karte im Bereich „Abholung“. Statt Paketschein:
- **„Abholbereit melden“** `POST /api/_action/ld-vectura/dispatch/pickup-ready` (Rechte `ld_vectura.ship` und `order:update`), Anfrage
  `{ orderId, lineItemIds[], notifyCustomer? }` (Vorgabe `true`), gleiche Sperre wie 9.3 (400 `LD_VECTURA__ORDER_INCOMPLETE`; keine Abholbestellung →
  400 `LD_VECTURA__NOT_PICKUP`). Vectura setzt den Merker `order.customFields.ld_vectura_pickup_ready` und ergänzt ihn um `lineItemIds`
  (gemeldete Positionen; fehlt die Liste, gilt der Merker wie bisher für die ganze Bestellung) und löst mit `notifyCustomer` das bestehende
  Flow-Ereignis `ld_vectura.pickup.ready` aus (Wert `source = vectura` statt `opus`). Antwort `{ orderId, lineItemIds, notifyCustomer }`.
- **„Abgeholt“** = `dispatch/ship` ohne Sendungsnummer (`carrierName` „Abholung“, keine Mail): Sendung `shipped` wie bisher, Ordo setzt „Versendet“.

### 9.6 Sammelhinweis (E13, vec-ST-4 a)
Die Karte nennt weitere Bestellungen **desselben Kunden** (`order_customer.customerId`) im selben Bereich des Korbs, mit „vollständig“ bzw.
„unvollständig“, nur als Vorschlag (gerechnet aus dem Korb selbst; Ordos `bundleHint` aus 5.15.4 ist gleichwertig). Keine gemeinsame
Sendung über Bestellungen (später).

### 9.7 Auftragsweg (Ordo-Vertrag 1.22, 5.13.2)
Vectura hört auf `ordo.position_path.collect` (nur der Name) und meldet im Abschnitt `shipping` je Position **einen** Schritt `vectura:label`
„Paketschein“ bzw. bei Abholung `vectura:pickup` „Abholung“: `current` bei `ready_to_ship`, `done` bei `shipped`/`delivered`, sonst `planned`
(storniert: keiner); `stationIds` = Ordo-Stationen der Typen `list:ld.vectura.dispatch/ship` bzw. `/pickup`; keine Aktionen, nicht überspringbar.

### 9.8 Daten aus Ordo (lesend, lose)
Vectura liest per SQL nur lesend `ld_ordo_position` (Status, `target`, `goods_in`, `hold_reason`, `stage_id`) und `ld_ordo_stage_translation`
(Stand als Text, Sprache des Benutzers) – wie seit V1, ohne Klassen und Fremdschlüssel. Ändert Ordo diese Spalten, gilt das als
Vertragsänderung für Vectura.

### 9.9 Startseiten-Kacheln (Stationen Stufe 5, Ordo-Vertrag 1.25, 5.16.4; nur ergänzend)
Vectura hört auf `ordo.home_tiles.collect` (nur der Name, keine Ordo-Klasse; `Service\Station\StationSubscriber`) und liefert Kacheln nur,
wenn die Startseite **eigene** Stationen hat (Plugin `vectura`, Typ `list:ld.vectura.dispatch/ship|pickup|done`) und der Benutzer
`ld_vectura.viewer` hat (`getContext()->isAllowed()`). Rollengruppe `logistics`:
| Kachel | Wert | Zeilen | Ziel |
|---|---|---|---|
| `vectura.pickup_waiting` „Abholung wartet“ | Bestellungen im Bereich Abholung des Ausgangskorbs; `warn`, wenn eine überfällig ist | abholbereit gemeldet, noch nicht gemeldet, überfällig | `ld.vectura.dispatch` `{area: pickup}` |
| `vectura.labels_today` „Paketscheine heute“ | Sendungen von heute (wie Zähler „Versendet“) | versandfertig im Korb (vollständige Bestellungen, `?complete=1`) | `ld.vectura.dispatch` `{area: done}` |
| `vectura.station_due` an Station „Versand“ bzw. „Abholung“ | überfällig (`err`) bzw. heute fällig (`warn`), nur wenn > 0 | – | Bereich der Station |
- Deadlines heute, unvollständige Bestellungen und Sammelhinweise zeigt Ordo selbst; Vectura doppelt sie nicht.
- Eine Positionsabfrage für beide Bereiche und alle Stationen plus eine Zählung der Sendungen (`DispatchLoader::homeData`); „heute“ nach
  `getTimeZone()` des Ereignisses. Fehler → Log, Ordos übrige Kacheln bleiben. Texte sind Snippet-Schlüssel `ld-vectura.home.*`.

### Vorgemerkt (Benutzer 09.12.2026): Versandart → Versanddienstleister
Eine Zuordnung der Versandart (bzw. der Quelle) zu einem Versanddienstleister, damit interne Sendungen ohne Nummernmuster ihre
Schadensfrist bekommen (7.1), kommt „später mit den Zugängen“, also mit N6b/V2 nach der Testphase.

## 10. Retouren: Rücksendeschein, Eingang, Station „Retouren-Eingang“ (Stationen Stufe 6, Ordo-Vertrag 1.26, 5.17.5; nur ergänzend)

Grundlage: `fragenkatalog/KONZEPT-STATIONEN.md` Fassung 2.1, §9 **E14**; Ordo-Vertrag 1.26 (`sw6-ordo/docs/contract/admin-api.md` 5.17.5 und
5.17.8, Zeile „Vectura“). Die Retoure selbst (`ld_ordo_return`, `RT-{n}`, Status, Entscheidung, Erstattung, Mails) führt **Ordo**. Vectura liefert
nur den Versand-Teil: Rücksendeschein (Dienst) und Eingang der Ware (Station und Ereignis). **Nur ergänzt:** Schema, Dienste und Ereignisse
aus 1–9 bleiben unverändert. Ohne Ordo gibt es keine Retouren; der Dienst antwortet trotzdem, die Station bleibt leer.

### 10.1 Dienst `vectura.return_label` (Rücksendeschein)
- Öffentliche Dienst-ID `vectura.return_label` (Klasse `Lohndruckerei\Vectura\Service\Returns\ReturnLabelService`, nur registriert, wenn
  Vectura aktiv ist). Ordo bindet ihn lose (`on-invalid="null"`, nur `method_exists`).
- `create(array $request, Context $context): array`, Anfrage wie Ordo sie schickt:
  `{returnId, returnNumber, orderId, positions[{orderLineItemId, quantity}], addressId (Lieferadresse der Bestellung), note}`.
- Antwort immer mit allen Schlüsseln:
  `{success: bool, manual: bool, shipmentId: ?string, carrier: ?string, trackingCode: ?string, mediaId: ?string, documentId: null, error: ?string}`.
  Bei `success` ist `mediaId` gesetzt (PDF im privaten Medienordner); Vectura erzeugt **keine** Shopware-Dokumente, `documentId` ist immer `null`.
- **Bis zur Anbindung der Versanddienstleister (N6b/V2)** antwortet `create()` immer
  `{success: false, manual: true, error: "Rücksendeschein von Hand: Versanddienstleister noch nicht angebunden", …: null}` und speichert nichts.
  Der Mitarbeiter lädt den Schein in Ordo hoch (`label-upload`); Ordo legt die Aufgabe `return_label` an.
- Der Dienst **wirft nie**; fehlende oder ungültige Angaben ergeben `{success: false, manual: true, error: "<Grund>"}`.
- Ab N6b/V2 (eigener Nachtrag): Der Schein wird beim Versanddienstleister bestellt; Vectura legt dazu eine **eingehende Sendung**
  (`direction = inbound`) an. Eingehende Sendungen sind nie im Ausgangskorb (9.), nicht in Kacheln oder Zählern der Ausgangsseite, lösen keine
  Sperre `ORDER_INCOMPLETE`, keine Versandmail und kein `ld_vectura.shipment.*` aus.

### 10.2 Station „Retouren-Eingang“ (Logistik)
- Neuer Eintrag `returns` „Retouren-Eingang“ im Arbeitsplatz `ld.vectura.dispatch` (Admin-Design 7.18/7.20); damit gibt es den Stationstyp
  `list:ld.vectura.dispatch/returns` ohne weitere Anmeldung. Rechte wie alle Einträge der Route (Ordo-Vertrag 5.14.2): Ansehen
  `ld_vectura.viewer`, Bearbeiten (Eingang buchen) `ld_vectura.ship`. Kein neues Recht.
- Zeigt die **erwarteten** Retouren (Ordo-Status `approved` oder `label_sent`) mit Nummer `RT-…`, Bestellung, Kunde, Positionen und Mengen,
  Grund, Sendungsnummer des Scheins (falls bekannt) und seit wann erwartet; darunter die **heute** gebuchten Eingänge. Suche nach `RT-`Nummer,
  Bestellnummer, Sendungsnummer oder Kunde (Scanner tippt in das Suchfeld; ein eindeutiger Treffer wird zum Buchen geöffnet).
- **Eingang buchen:** Zustand `ok` „in Ordnung“, `damaged` „beschädigt“ oder `incomplete` „unvollständig“, Notiz optional (≤ 1000 Zeichen).
  Danach löst Vectura `vectura.return.received` aus (10.3); Ordo setzt die Retoure auf `received` und legt `return_decide` an.
- **Daten aus Ordo (lesend, lose, wie 9.8):** Vectura liest per SQL nur lesend `ld_ordo_return` (`id`, `number`, `order_id`, `positions`,
  `reason`, `note`, `state`, `label`, `created_at`, `updated_at`), dazu `order` und `order_customer` von Shopware. Ändert Ordo diese Spalten
  oder die Bedeutung von `approved`/`label_sent`, gilt das als Vertragsänderung für Vectura. Vectura schreibt nie in Ordos Tabellen.

| Route (Präfix `/api/_action/ld-vectura`) | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET returns/inbox?term=` | `ld_vectura.viewer` | – | `{ordo: bool, expected: [Retoure], received: [Eingang heute], counts: {expected, receivedToday}}` |
| `POST returns/{returnId}/receive` | `ld_vectura.ship` | `{condition, note?}` | `{returnId, returnNumber, state, eventId}`; Fehler 400 `LD_VECTURA__RETURN_CONDITION`, 404 `LD_VECTURA__RETURN_NOT_FOUND`, 409 `LD_VECTURA__RETURN_NOT_EXPECTED` (nicht `approved`/`label_sent` oder schon gebucht) |

- **Eigenes Protokoll** `ld_vectura_return_receipt` (je Retoure höchstens eine Buchung, eindeutig über `return_id`, ohne Fremdschlüssel):
  `return_id`, `return_number`, `order_id`, `condition`, `note`, `received_at`, `user_id`, `actor_name`, `event_id`, `created_at`.
  Es dient der Liste „Heute eingegangen“ und verhindert doppelte Buchungen.
- **Kachel** (`ordo.home_tiles.collect`, wie 9.9): an der Station „Retouren-Eingang“ `vectura.returns_expected` „Retouren erwartet“ (Zahl,
  `state` `ok`, nur wenn > 0; Ziel `ld.vectura.dispatch` `{area: returns}`). Eine Zählung je Startseite. Die Kacheln aus 9.9 zählen Retouren nicht.

### 10.3 Ereignisse `vectura.return.received` und `vectura.return.in_transit`
PHP-Ereignis `Lohndruckerei\Vectura\Event\ReturnEvent`, ausgelöst unter dem **Namen** des Schlüssels (Empfänger hören nur auf den Namen,
keine Vectura-Klasse nötig), mit `getName()`, `getPayload(): array`, `getValues(): array` (gleicher Inhalt) und `getContext()` (Admin-Quelle
des buchenden Benutzers). Kein Flow-Ereignis: Mails zur Retoure verschickt Ordo. Bezug zu Ordo nur über `returnId` (= `ld_ordo_return.id`) und
`returnNumber` (`RT-{n}`), ohne Fremdschlüssel.

```json
{
  "schema": 1,
  "eventId": "…",
  "key": "vectura.return.received",
  "returnId": "…", "returnNumber": "RT-1007",
  "orderId": "…", "orderNumber": "10077",
  "shipmentId": null,
  "receivedAt": "2026-12-14T09:12:00+00:00",
  "condition": "ok",
  "note": null,
  "actor": { "type": "user", "userId": "…", "name": "Lena Lager" }
}
```

- `condition`: `ok` | `damaged` | `incomplete` (wie Ordo `receipt.condition`). `note`: Text oder `null`. `receivedAt`: Zeitpunkt der Buchung (ATOM).
- `shipmentId`: eingehende Sendung (10.1, ab N6b/V2); bis dahin und wenn der Kunde selbst schickt `null`.
- `actor`: `{type: "user", userId, name}`; ohne Benutzer (Integration) `{type: "integration"}`.
- `eventId`: eindeutig je Buchung (UUID, im Protokoll gespeichert). Vectura löst je Retoure genau einmal aus; Empfänger erkennen
  Wiederholungen an der `eventId` (Ordo zusätzlich am Status).
- **`vectura.return.in_transit`** (optional, nur Protokoll bei Ordo): gleicher Aufbau mit `key`, `returnId`, `returnNumber`, `orderId`,
  `orderNumber`, `shipmentId`, `carrierKey`, `trackingCode`, `occurredAt` statt `receivedAt`/`condition`/`note`/`actor`. Kommt erst mit der
  Sendungsverfolgung eingehender Sendungen (N6b/V2); bis dahin löst Vectura es nicht aus.

## 11. Paketschein, Anbindung der Versanddienstleister und Sendungsverfolgung (Versand-Sandbox S1; nur ergänzend)

Grundlage: `fragenkatalog/KONZEPT-SANDBOX.md` S1 (Umgebung, 15.12.2026), KONZEPT.md §9 Punkt 10, Opus `docs/INTEGRATION.md`
„Opus → Vectura: Paketschein“. Löst Abschnitt 4 (Ausblick Paketschein) ein. **Nur ergänzt:** Schema, Dienste und Ereignisse aus 1–10
bleiben, wie sie sind; neue Felder und Schlüssel kommen dazu. Ohne eingerichtete Anbindung ändert sich nichts.

### 11.1 Anbindung (Adapter)
- Schnittstelle `Lohndruckerei\Vectura\Service\Carrier\CarrierAdapterInterface`: Paketschein erstellen und stornieren, Rücksendeschein,
  Status abfragen (`fetchTracking`) bzw. empfangen (`TrackingService::apply`), Link zur Sendungsverfolgung. Adapter sind Dienste mit dem Tag
  `ld_vectura.carrier_adapter`. Ein echter Dienstleister (DHL, GLS …) kommt später nur als weiterer Adapter dazu; Abläufe, Ereignisse und
  Oberfläche bleiben.
- Je Versanddienstleister (`ld_vectura_carrier.adapter`) steht, welcher Adapter gilt: `null` = keine Anbindung (Nummern wie bisher von Hand),
  `sandbox` = Testversand. Andere Plugins brauchen den Adapter nicht; sie rufen nur LabelService bzw. `vectura.return_label`.

### 11.2 Dienst `Lohndruckerei\Vectura\Service\LabelService` (öffentlich, Dienst-ID = Klassenname)
Opus prüft `container->has()`; beim internen Aufruf prüft der Dienst keine Vectura-Rechte. Er **wirft nie**.

| Methode | Anfrage | Antwort |
|---|---|---|
| `packaging(string $orderId, Context)` | – | `[{ groupKey, orderDeliveryId, carrierKey, packages[{ weightKg, lengthMm, widthMm, heightMm }] }]`; bis die Sendungsgruppen (9.1) gebaut sind: eine Gruppe `default` je Lieferung, ein Paket ohne Maße, `carrierKey` = erster aktiver Versanddienstleister mit nutzbarer Anbindung |
| `createLabel(array $request, Context)` | `{ orderId, orderDeliveryId?, groupKey?, carrierKey?, packages[]?, reference, lineItems[{orderLineItemId, quantity\|null}]?, notifyCustomer?, actor? }` | `{ success, shipmentId, reference, carrierKey, trackingCodes[], trackingUrls[], labelMediaId, created, errors[{ code, detail }] }` |
| `cancelLabel(string $reference, Context, array $options = [])` | `$options`: `{ actor?, reason? }` | `{ success, shipmentId, reference, cancelled, errors[{ code, detail }] }` |

- `reference`: Idempotenz-Schlüssel (Opus: `opus:<orderDeliveryId|orderId>:<groupKey>:<n>`, Administration: `vectura:<uuid>`), höchstens 200
  Zeichen. Gleiche `reference` → derselbe Schein mit `created = false`. Ist der Schein zur `reference` storniert: `already_cancelled`; ein neuer
  Schein braucht eine neue `reference` (Opus: `n + 1`).
- Ohne `lineItems`: alle Warenpositionen der Lieferung mit ihrer offenen Menge. Ohne `carrierKey`: der erste aktive Versanddienstleister mit
  nutzbarer Anbindung.
- **Eine Sendung je Schein**, sofort `shipped` mit `origin = label` und `externalId = label:<reference>` (Abschnitt 3, Ereignis
  `ld_vectura.shipment.shipped`, Versandmail mit Tracking-Link nach 5.1, Vorgabe `notifyCustomer = true`). **Kein Zwischenstand `prepared`;
  `labelReference` in `registerExternal` (Abschnitt 6, „später“) entfällt.** Meldet Opus danach „Versand fertig“ per `registerExternal` mit
  denselben `trackingCodes`, greift die Wiederholungsregel 5.3 (`created = false`, `duplicate_tracking`, keine zweite Mail).
- `cancelLabel` storniert beim Adapter (nur vor der Übergabe, Stand `label_created`) und die Sendung (`ld_vectura.shipment.cancelled`,
  `reasonCode = label_cancelled`); die Nummer verschwindet aus der Lieferung.
- Fehler-`code`: `address_invalid`, `sender_missing`, `credentials_missing`, `carrier_unavailable`, `carrier_rejected`, `weight_exceeded`,
  `dimensions_exceeded`, `already_cancelled` (wie mit Opus abgestimmt), dazu `invalid_input` (Anfrage unvollständig) und `not_found`
  (Bestellung bzw. Schein unbekannt).
- PDF: im privaten Medienordner (`labelMediaId`, Dateiname `paketschein-<nr>`), geöffnet über die Admin-API (11.6).
- Ereignisse `ld_vectura.label.created` und `ld_vectura.label.cancelled`: PHP-Ereignis `Lohndruckerei\Vectura\Event\LabelEvent`, ausgelöst
  unter dem Namen, `getPayload()`/`getValues()`:
  `{ schema: 1, eventId, key, reference, shipmentId, orderId, orderNumber, orderDeliveryId, groupKey, carrierKey, trackingCodes[], labelMediaId,
  occurredAt, actor{type, userId, name} }`. Zusätzlich zu `ld_vectura.shipment.shipped` bzw. `.cancelled`.

### 11.3 Sendungsverfolgung
Stände (`trackingStatus`): `label_created` (Paketschein erstellt) → `handed_over` (übergeben) → `in_transit` (unterwegs) → `delivered`
(zugestellt); ab `handed_over` jederzeit `delivery_failed` (Zustellung fehlgeschlagen, danach neuer Versuch über `in_transit`) oder `returned`
(Rücksendung an den Absender). `delivered` und `returned` sind Endstände. Ein Adapter darf Stände überspringen.

| Stand | Ereignis (`ShipmentStatusEvent` + gleichnamiges Flow-Ereignis) | Lieferstatus (`order_delivery`) |
|---|---|---|
| `label_created` | keins (dafür `shipped` und `ld_vectura.label.created`) | wie bisher (`shipped`/`shipped_partially`) |
| `handed_over`, `in_transit` | `ld_vectura.shipment.in_transit` | – |
| `delivered` | `ld_vectura.shipment.delivered` | – (Shopware kennt keinen Zustand „zugestellt“) |
| `delivery_failed` | `ld_vectura.shipment.exception` | – |
| `returned` | `ld_vectura.shipment.exception` | `retour` (einzige Sendung der Lieferung) bzw. `retour_partially` |

- Inhalt wie Abschnitt 3, dazu **neues Feld `trackingStatus`** (bei `shipped`/`cancelled` `null`). Bei den drei neuen Schlüsseln:
  `notifyCustomer = false`, `supplement = false`, `reasonCode`/`reason`/`customerActionRequired` `null`, `actor` = Dienstleister
  (`{type: integration, name}`) bzw. der Mitarbeiter am Sandbox-Knopf. Die Schlüssel stehen schon in Ordos `StageEvents::VECTURA`.
- Flow-Ereignisse der drei Schlüssel gibt es immer; Vectura liefert dafür keine Mail aus (Flows nach Bedarf im Flow Builder).
- `forOrder` (Abschnitt 2) liefert je Sendung zusätzlich `trackingStatus`, `trackingEvents[{ status, occurredAt, text, location, source }]`,
  `labelReference`, `labelMediaId` (nur Plugins und Admin-API, nie Store-API).
- Wege: **Empfangen** über `TrackingService::apply()` (Webhook, Sandbox-Knopf), **Abfragen** über die geplante Aufgabe
  `ld_vectura.tracking_poll` (jede Minute, fällige Sendungen) und beim Öffnen der Sendungsliste bzw. der Tracking-Seite.

### 11.4 Testversand (Sandbox)
- Versanddienstleister `sandbox` „Testversand (Sandbox)“ (Migration, ab Werk **inaktiv**), Anbindung `sandbox`; jeder andere
  Versanddienstleister kann im Testsystem dieselbe Anbindung bekommen.
- Wirkt nur mit Schalter `LdVectura.config.sandboxActive` (ab Werk aus); sonst `carrier_unavailable`. Keine externe Verbindung.
- Nummern `TEST-JJMMTT-XXXXXX`, Rücksendescheine `TEST-RJJMMTT-XXXXXX`; PDF A6 mit Aufdruck „MUSTER – nur Test“.
- Tracking-Link `<APP_URL>/sandbox/sendung/<nr>` (Shop-Seite mit Stand und Verlauf, ohne Anschrift).
- Simulation: alle `LdVectura.config.sandboxStepMinutes` Minuten (Vorgabe 5, 0 = nur per Knopf) ein Stand auf dem Regelweg; Knöpfe in der
  Bestellung: nächster Stand, zustellen, Zustellung fehlgeschlagen, Retoure. Höchstgewicht 31,5 kg je Paket (`weight_exceeded` testbar).

### 11.5 Rücksendeschein (`vectura.return_label`, Ergänzung zu 10.1)
Ist ein aktiver Versanddienstleister mit nutzbarer Anbindung da, antwortet `create()` mit `{success: true, manual: false, carrier, trackingCode,
mediaId, shipmentId: null, documentId: null, error: null}` (PDF `ruecksendeschein-<nr>` im privaten Medienordner). Eine eingehende Sendung
legt Vectura noch nicht an (`shipmentId` bleibt `null`, `vectura.return.in_transit` kommt weiter nicht). Ohne Anbindung unverändert „von Hand“.

### 11.6 Admin-API (Präfix `/api/_action/ld-vectura`)

| Route | Recht | Inhalt |
|---|---|---|
| `GET sandbox` | angemeldet | `{active, stepMinutes}` (gelbes Band „SANDBOX – nur Test“) |
| `GET label/carriers` | `ld_vectura.viewer` | `[{code, name, adapter, adapterName, available, reason}]` |
| `GET order/{orderId}/packaging` | `ld_vectura.viewer` | wie `packaging()` |
| `POST order/{orderId}/label` | `ld_vectura.ship` | Anfrage wie `createLabel` ohne `orderId`; 200 `{data}`, Fehler 422 `{errors[{code: LD_VECTURA__LABEL_<CODE>, detail}], data}` |
| `POST label/cancel` | `ld_vectura.ship` | `{reference}`; wie `cancelLabel` |
| `GET label/{mediaId}/pdf` | `ld_vectura.viewer` | PDF (nur Vectura-Scheine) |
| `POST shipment/{id}/sandbox/{action}` | `ld_vectura.ship` | `next` \| `delivered` \| `delivery_failed` \| `returned`; nur Testversand, nur bei eingeschalteter Sandbox |

### 8.5 Ergänzungen 22.12.2026 (nur ergänzt, Bestehendes bleibt)
- Schaden gemeldet braucht nur `ld_vectura.damage` (kein `order:update`, E-1d).
- Paketschein stornieren (`label/cancel`) geht nur am Versandtag (Europe/Berlin); danach Antwort 422 `LD_VECTURA__LABEL_CANCEL_WINDOW_OVER`. Mit echter Paketdienst-Anbindung später: bis zur Übernahme durch den Paketdienst (F7).
- `ship-replacement` kennt `createLabel`, `carrierKey`, `reference`: Paketschein für den Ersatz (Sendung mit `complaintId`, G-32).
- Kundenmails beginnen mit „Guten Tag Vorname Nachname,“ (F17).
