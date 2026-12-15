# Vectura – Vorschläge zur technischen Umsetzung

Stand: 07.11.2026. Grundlage ist [KONZEPT.md](KONZEPT.md) (fachlich: was und warum). Dieses Dokument beschreibt,
**wie** es in Shopware 6.7 gebaut wird, in welcher Reihenfolge und wo es an Mensura und LieferLotse andockt.
Die Aufteilung in Backend und Frontend regelt [ENTWICKLUNG.md](ENTWICKLUNG.md).

---

## 1. Leitlinien

1. **Shopware rechnet weiter, Vectura korrigiert nur.** Versandart, Verfügbarkeit (Rule Builder), Steuer der
   Versandkosten und `order_delivery` bleiben Shopware. Vectura ersetzt **nach** dem Shopware-`DeliveryProcessor`
   den Betrag und hängt einen Rechenweg an den Warenkorb.
2. **Rechnen ohne Shopware-Kernel testbar.** Alle Rechenbausteine (Zone, Format, Tarif, EK, Termin) sind reine PHP-Klassen
   mit einfachen Eingabe-Objekten. Der Warenkorb-Prozessor übersetzt nur zwischen Shopware und diesen Klassen. Damit
   sind sie mit PHPUnit und Beispielfällen prüfbar, wie bei Mensura.
3. **Lose gekoppelt.** Mensura und LieferLotse werden nur verwendet, wenn sie installiert sind
   (`class_exists` bzw. bedingt registrierte Subscriber). Lieferanten-IDs werden ohne Fremdschlüssel gespeichert.
   Fehlt alles, ist jede Bestellung „eine Quelle, Standardquelle“, und Vectura rechnet trotzdem.
4. **Einkaufsdaten getrennt halten.** EK-Regeln, EK-Schätzung und Deckung liegen in eigenen Entities mit eigenem
   Recht (`ld_vectura_cost`), nie `ApiAware`, nie in der Store-API, nie im Warenkorb-Payload.

---

## 2. Bausteine im Backend

```
src/
├── Core/Content/            Entities (DAL): Zone, Carrier, Source, Tariff, FormatTier, Service,
│                            CostRule, LogisticsRate, OrderShipping, Shipment(+Item), MailMatch
├── Service/
│   ├── Model/               reine Datenobjekte: ShippingLine, ShipmentGroup, Breakdown, Money
│   ├── Zone/ZoneResolver               Land + PLZ der Lieferanschrift → Zone (Inseln über PLZ-Liste)
│   ├── Source/SourceResolver           Position → Versandquelle (Mensura-Vorschlag → LieferLotse → Standard)
│   ├── Source/GroupBuilder             Positionen je Quelle → ShipmentGroup (längste Seite, Gewicht, Fertigstellung)
│   ├── Format/FormatResolver           längste Seite/Packart aus Payload `ldMensura` bzw. Lieferinformation
│   ├── Price/TariffCalculator          Kundenpreis (Pauschale, Format-Staffel, Mehrquellen, Service) → Breakdown
│   ├── Cost/CostEstimator              EK je Gruppe aus CostRules (Paket, Sperrgut, Material-Ausnahme, Express)
│   ├── Date/DeliveryDateCalculator     Fertigstellung + Laufzeit je Quelle/Zone, Arbeitstage/Feiertage
│   ├── Logistics/RateSuggester         Vorschlag Logistikpauschale aus Schnappschüssen eines Zeitraums
│   ├── Cart/VecturaCartProcessor       Shopware-Anbindung (siehe 3)
│   ├── Order/SnapshotSubscriber        CartConvertedEvent → ld_vectura_order_shipping
│   ├── Shipment/ShipmentService        Sendung anlegen, Tracking in order_delivery, Lieferstatus, Flow-Event
│   ├── Shipment/Parser/ComdatekXmlParser   (LieferLotse-Eingang)
│   └── Mail/MailboxFetcher, Mail/CarrierMailParser, Mail/OrderMatcher   (Phase 6)
├── Controller/              Admin-API: Simulator, Vorschlag, Sendung manuell; Store-API: Schätzung
├── Flow/                    VecturaShipmentCreatedEvent (+ Mail-Template-Typ lv_shipment_notice)
└── Resources/app/administration/src/module/ld-vectura/   Admin (Designsystem lv-)
```

### 2.1 Datenmodell (Kurzform)

| Entity | Wichtige Felder | Recht |
|---|---|---|
| `ld_vectura_zone` | name, priority, countryIds (M:N `country`), zipPatterns (JSON, z. B. `["18565","25846-25849"]`), active | editor |
| `ld_vectura_carrier` | code (`gls`…), name, trackingUrl (`…{code}`), trackingPattern (Regex), mailSenders (JSON), color (`c1`…`c4`) | editor |
| `ld_vectura_source` | name, type (`internal`/`supplier`), supplierId (LieferLotse, ohne FK), isDefault, cutoff, carrierIds, transitDays (JSON je Zone `{min,max}`), services (z. B. Comdatek-Servicecodes je Produktionszeit) | editor |
| `ld_vectura_tariff` | zoneId, shippingMethodId (Shopware), basePrice, perAdditionalSource, freeFrom, formatScope (`order`/`shipment`), ruleId (optional, Kundengruppen) | editor |
| `ld_vectura_format_tier` | tariffId, fromMm, price, label | editor |
| `ld_vectura_service` | key, name (übersetzt), price, conditions (JSON: Quellen, Zonen, max. Länge) | editor |
| `ld_vectura_cost_rule` | sourceId, zoneId, service, perPackage, packageMaxLength/Weight, bulkyTiers (JSON), materialExceptions (JSON), validFrom | **cost** |
| `ld_vectura_logistics_rate` | materialGroup, basis (`percent`/`per_sqm`/`per_position`), value, margin, validFrom, suggestion (JSON mit Herleitung), confirmedBy/At | **cost** |
| `ld_vectura_order_shipping` | orderId (1:1), schema, groups (JSON), sale (Breakdown), estimatedCost, actualCost, coverage | **cost** (VK-Teil viewer) |
| `ld_vectura_shipment` (+ `_item`) | orderId, sourceId, carrierId, trackingCodes (JSON), shippedAt, origin (`comdatek_xml`/`mail`/`gls_api`/`manual`), reference, items (orderLineItemId, quantity), actualCost | viewer / editor |
| `ld_vectura_mail_match` | messageId, from, subject, receivedAt, carrier, trackingCode, candidates (JSON), status (`auto`/`review`/`done`/`ignored`) | editor |

Materialgruppen der Logistikpauschale sind ein schlichter Schlüssel (`alu`, `hartschaum`, …) mit einer Zuordnung
zu Mensura-Materialien (Material-`key`) bzw. zu Shopware-Kategorien für Artikel ohne Mensura.

---

## 3. Warenkorb: so greift Vectura in Shopware ein

Shopware ruft die Cart-Prozessoren nach Priorität auf; der `DeliveryProcessor` hat `-5000`. Am Ende berechnet
Shopware die Gesamtsumme aus Positionen **und** Versandkosten neu.

| Priorität | Schritt | Was passiert |
|---|---|---|
| `-4900` | `VecturaCartProcessor::collect/process` (Teil 1) | Gruppen bilden (Quelle, längste Seite, Gewicht, Fertigstellung); Format-/Verpackungszuschlag und Zusatzservices als **eigene Position** `type = lv-surcharge` (nicht entfernbar, nicht stapelbar, Steuer wie die Waren, Label „Verpackung mit Kantenschutz (längste Seite 1.400 mm)“) |
| `-5000` | Shopware `DeliveryProcessor` | Versandart, Lieferungen, Standard-Versandkosten |
| `-5100` | `VecturaCartProcessor` (Teil 2, eigener Service) | Versandkosten jeder Lieferung durch den Vectura-Tarif ersetzen (`Delivery::setShippingCosts`, Steuer nach der Steuerart der Versandart wie Shopwares `DeliveryCalculator`); Rechenweg als Cart-Extension `lvShipping` (Gruppen, Beträge, Termine, Hinweise) |

- **Manuelle Versandkosten** (Admin-Bestellbearbeitung, `MANUAL_SHIPPING_COSTS`) werden nie überschrieben.
- **Keine Vectura-Tarif-Zeile** für Zone + Versandart → Shopware-Betrag bleibt (sicherer Rückfall).
- **Adresswechsel im Checkout** löst ohnehin eine Neuberechnung aus; maßgeblich ist `SalesChannelContext::getShippingLocation()`.
- **Hinweise** im Warenkorb als Shopware-`Error` mit Level `notice` (z. B. „Platte und Folie kommen getrennt“,
  „kurze Produktionszeit bringt nichts, weil …“).

### 3.1 Logistikpauschale im Artikelpreis

- **Mensura-Artikel:** Mensura löst nach jeder Berechnung `MensuraPriceCalculatedEvent` aus (in Mensura INTEGRATION 5
  geplant, **kleiner Schritt in Mensura nötig**). Vectura hört darauf und ergänzt eine Rechenweg-Zeile „Logistik“
  (VK) je nach Bezugsgröße (% Warenwert, €/m² oder €/Position), und zwar **nach dem Mindestpreis**, vor
  Kundengruppen-Aufschlag und Rundung (siehe [LOGISTIKPAUSCHALE.md](LOGISTIKPAUSCHALE.md) 3.4). Damit stimmen Produktseite, Warenkorb und
  Schnappschuss automatisch überein.
- **Andere Artikel:** In Phase 1 kein Eingriff in den Preis; das Admin zeigt den empfohlenen Aufschlag je Kategorie
  zum Einpflegen. Später optional ein Preis-Prozessor für Kategorien.
- **Vorschlag** (`RateSuggester`): je Materialgruppe über einen Zeitraum aus `ld_vectura_order_shipping`
  `Σ Versand-EK (Ist, sonst Schätzung) × (1 + Marge) [− Anteil Kundenpauschale] ÷ Σ Bezugsgröße`, mit Herleitung,
  Anzahl Bestellungen und Warnung bei zu wenig Daten (< 20 Positionen). Übernahme nur per Klick, mit gültig-ab.
- **Startwerte** ohne eigene Schnappschüsse: Import der Comdatek-Auswertung (`docs/werkzeuge/comdatek-auswertung.js`
  → CSV → Admin „Daten importieren“).
- **Umgesetzt (Branch `kern/logistik-vorschlaege`, Vertrag [contract/logistik-vorschlaege.md](contract/logistik-vorschlaege.md)):**
  - Tabelle `ld_vectura_shipping_cost` (Kostenart, Herkunft, Rang in Spalte `cost_rank`, lose Bestellung/Sendung),
    Dienst `Logistics\ShippingCostService::record()` (öffentlich, idempotent).
  - `Logistics\LogisticsAggregator` (Zuordnung zu Verursachern), `Logistics\SuggestionBuilder` (Deckung, Vorschlag,
    Kappung, Warnungen, Hysterese), `Logistics\LogisticsDataLoader` (Kosten, Positionen, Mensura-Erlöse lose per DAL),
    Route `GET /api/_action/ld-vectura/logistics/suggestions` mit Recht `ld_vectura.cost`.
  - Einstellungen „Logistik-Vorschläge“: Zielmarge, Korridor, Lieferzeiten, die als Express zählen.
  - Startdaten: `docker/sw "bin/console ld-vectura:shipping-cost:import <csv> --mapping=<json> [--dry-run]"`. CSV aus
    `docs/werkzeuge/comdatek-auswertung.js`, CSV und Mapping **nur lokal** (z. B. `docker/backups/`, F3 a). Zeilen mit
    Warnungen der Auswertung werden übersprungen (`--include-warned` übernimmt sie). Wiederholbar; ändert sich die
    Zerlegung (anderes Mapping), bleiben Einträge alter Kostenarten stehen – dann vorher die Einträge mit
    `document = supplier-import` löschen. Aufbau der Mapping-Datei (Werte hier künstlich):

    ```json
    { "supplierKey": "<LieferLotse-ID>", "packagePrice": 4.0, "bulkyFrom": 1200, "homeCountries": ["DE"],
      "defaultDeliveryKey": "standard",
      "services": [ { "match": "24h", "deliveryKey": "at-1", "price": 10.0 } ],
      "materials": [ { "match": "aluminiumverbund", "materialKey": "alu-3mm", "calculationKey": "cd-aluverbund" } ] }
    ```
  - Offen: Rang 4 (Vectura-Schätzung beim Bestellabschluss) braucht die EK-Regeln; Rang 1 schreibt künftig der
    Workflow über `record()`. Die Admin-Oberfläche (Kosten, Deckung, Rechte-Liste der Rolle `cost` für
    `ld_vectura_shipping_cost`) gehört zum Bereich Arbeitsplatz.

### 3.2 Zustelltermin

> Erweitert durch das Modul „Termine“ (Produktionsprofile je Quelle, Countdown, Terminverlauf): siehe
> [TERMINE.md](TERMINE.md). Die folgenden Punkte sind der Grundfall ohne Produktionsprofile.

- Fertigstellung je Position: `payload.ldDeliveryDate` von Mensura bzw. Shopware-Lieferzeit des Produkts.
- Gruppe = späteste Fertigstellung ihrer Positionen, + Laufzeit der Quelle für die Zone (Arbeitstage, Feiertage aus
  Vectura-Einstellungen; Vorgabe: Werte aus `LdMensura.config.workingDays/holidays` übernehmen, wenn vorhanden).
- Ergebnis je Gruppe `{earliest, latest}` in `lvShipping`; Bestellung = späteste Gruppe.
- **Übergabe an LieferLotse:** Für Lieferanten gelten die **Positionstermine** (`payload.ldDeliveryDate` der
  Positionen des jeweiligen Lieferanten). LieferLotse verwendet diesen Termin **vor** dem Bestelltermin (`DeliveryDateResolver`).
  Vectura setzt am Bestellkopf (`order.customFields.ld_delivery_date`) den spätesten Termin nur als Gesamtinfo und
  Rückfall für Positionen ohne eigenen Termin; sonst bekämen alle Lieferanten den Termin der langsamsten Sendung.

---

## 4. Bestellung, Sendungen, Mitteilungen

- **Schnappschuss** bei `CartConvertedEvent`: Gruppen, Breakdown VK, EK-Schätzung, Schema-Version. Preisänderungen
  ändern alte Bestellungen nie.
- **Comdatek-XML:** Wenn LieferLotse installiert ist, Subscriber auf `SupplierFileReceivedEvent`. Parser nur für
  Lieferanten, deren Quelle `parser = comdatek_xml` hat. Zuordnung über unsere Referenz (Comdatek „Referenz“ =
  Bestellnummer, ggf. mit „- 1“) und Positionsnummer. Danach Datei nach `archive`, bei Fehlern nach `error`
  (LieferLotse-Ordner).
- **Sendungen, schlank** (gebaut auf `kern/sendungen`, Vertrag [contract/sendungen.md](contract/sendungen.md), schema 1):
  - Tabelle `ld_vectura_shipment`: Bestellung (Fremdschlüssel, löschen = Sendungen weg), Lieferung, `groupKey`
    (vom Aufrufer, sonst `default`; seit `kern/sendung-intern`), `sourceKey`, `origin` (`label` | `supplier_message` |
    `internal` | `manual`), `externalId` (eindeutig),
    Status `shipped` | `cancelled`, Positionen als JSON `[{ orderLineItemId, quantity }]`, `carrierKey`,
    `trackingCodes`, Zeitpunkte und Event-IDs je Status, Storno-Grund, Auslöser.
  - `Service\ShipmentService::registerExternal` (öffentlich): idempotent über `externalId`, `quantity = null` = offene
    Menge, Überlieferung und ungültige bzw. nicht zuordenbare Nummern als `warnings[]` (reine Bausteine
    `Shipment\ShipmentPlanner`, `Shipment\CarrierResolver`, getestet). Ergänzt `order_delivery.trackingCodes`
    (`TrackingMerger`). `cancel()` storniert und nimmt die Nummern wieder aus der Lieferung, soweit keine andere Sendung
    sie trägt. Schreiben im System-Scope (Rechte prüft der Aufrufer).
  - **Lieferstatus** (`kern/sendung-status`, KONZEPT §6, Entscheidung des Benutzers 06.12.2026, Vertrag §1 Schritt 2):
    `Shipment\DeliveryStateUpdater` setzt nach jeder neuen Sendung, jedem Storno und angehängten Positionen den
    Status der `order_delivery` über die State Machine (`StateMachineRegistry::transition`, System-Scope). Ziel aus
    den Warenpositionen (`good == true`) der Lieferung (ohne Positionsliste: alle Warenpositionen) gegen die Mengen
    in nicht stornierten Sendungen: nichts → `open`, ein Teil → `shipped_partially`, alles → `shipped`. Wege:
    open → `ship` | `ship_partially`; shipped_partially → `ship` | `reopen`; shipped → `reopen` bzw. `reopen` +
    `ship_partially` (Shopware hat keinen direkten Übergang shipped → shipped_partially). Aus `returned`,
    `returned_partially`, `cancelled` erzwingt Vectura nichts (Warnung im Log); Fehler beim Übergang landen im Log
    und verhindern die Sendung nicht.
    **Achtung, doppelte Mails:** Shopware liefert die Flows „Shipment enters status shipped“ und „… partially
    shipped“ (`state_enter.order_delivery.state.shipped` bzw. `.shipped_partially`, Aktion „E-Mail versenden“ an den
    Kunden) aus; im Testshop LD-DEV sind sie **aktiv** (geprüft 06.12.2026). Mit dem Lieferstatus bekäme der Kunde
    dann neben Vecturas „Ihre Sendung ist unterwegs“ auch Shopwares Versandmail, bei einem Storno einer
    vollständigen Sendung mit verbleibender Teilsendung zusätzlich „teilweise versandt“. **Entscheidung des Benutzers
    (06.12.2026): Shopwares beiden Flows werden ausgeschaltet, Vecturas Mail bleibt.** Im Testshop LD-DEV per API
    deaktiviert (Hauptsitzung). Im Live-Shop ist das ein Handgriff beim Einspielen von v0.13 (docs/ENTWICKLUNG.md,
    „Einspielen im Live-Shop“); Vectura ändert fremde Flows nicht per Code.
    Hinweis in der Administration (geprüft, nicht gebaut): Ein Hinweis „Shopware-Versandmail aktiv – Kunde bekommt zwei
    Mails“ wäre klein im Kern (lesender Admin-API-Endpunkt, der `flow` nach `event_name`
    `state_enter.order_delivery.state.shipped` / `.shipped_partially` mit `active = 1` und Aktion `action.mail.send`
    sucht), braucht aber eine Anzeige im Bereich Arbeitsplatz (Komponente, Snippets de/en, Admin-Build) nach
    `ld-admin-design`. Daher nur notiert; bei Bedarf als Paket Kern-Endpunkt + Arbeitsplatz-Hinweis (Übersichtsseite).
  - **Interne Produktion** (`kern/sendung-intern`, Vertrag sendungen.md Abschnitt 6, Opus „Versand fertig“, N6a):
    `source = internal` (Konstante `ShipmentService::SOURCE_INTERNAL`, an der Opus die Erweiterung erkennt) →
    `origin = internal` (`ShipmentService::originFor`), Vorgabe `notifyCustomer = true`, `actor` Pflicht (sonst
    `invalid_input`). Unbekanntes `source` → `invalid_input` mit allen drei Werten. Neues Feld `groupKey`
    (`ShipmentService::groupKey`: 1–64 Zeichen nach `trim`, sonst `invalid_input`; ohne Angabe `default`) für alle
    Herkünfte; steht an der Sendung, in der Antwort, in `forOrder` und im Payload. **Änderung:** Vorher war `groupKey`
    ohne Angabe der `sourceKey`; jetzt nach Vertrag `default`. Bestehende Sendungen behalten ihren Wert; gelesen hat
    `groupKey` bisher niemand. Eine feste Liste von `origin` gibt es nur in `ShipmentDefinition::ORIGIN_*` (Feld ist
    ein freier String, Admin-Anzeige und Snippets für `origin` gibt es noch nicht); beim Bau der Anzeige: `internal`
    = „Interne Produktion“ / „In-house production“. Leere `trackingCodes`: Sendung ohne Tracking, Lieferung bleibt
    unverändert, Mail ohne Nummernblock. Wiederholung über `externalId` (`opus:<groupId>`): `created = false`, kein
    Ereignis.
  - `Service\ShipmentStatusProvider::forOrder` (öffentlich): je Sendung `key` (voller Ereignis-Schlüssel) und `status`
    (kurz), Positionen, Nummern, Tracking-Links, `occurredAt`.
    Seit `kern/sendung-actor` (Runde 18-2, Vertrag §2 „Ergänzung 05.12.2026“, für die Sendungsliste im Admin) zusätzlich
    `sourceKey` (string | null), `actor` und `cancelActor` (je `{ type, userId, name }` oder null,
    `ShipmentStatusProvider::actor`). Aufrufer sind nur Plugins und die Admin-API (`ShipmentController`, Scope `api`,
    `order:read`); Vectura hat keine Store-API-Route, die `forOrder` nutzt.
  - Ereignisse: `Event\ShipmentStatusEvent` (`getKey()`, `getPayload()` nach Vertrag, `Shipment\ShipmentPayload`) und je
    Schlüssel ein Flow-Ereignis `Event\ShipmentFlowEvent` mit Bestellung (Mail an den Kunden möglich, Werte
    `shipment`, `trackingCodes`, `trackingUrls`, `carrierKey`, `positions`; `shipped` nur mit Benachrichtigung).
  - Admin-API: `GET|POST /api/_action/ld-vectura/order/{orderId}/shipments`, `POST /api/_action/ld-vectura/shipment/{id}/cancel`
    (Rechte `order:read` bzw. `order:update`). Oberfläche an der Bestellung: Karte „Sendungen“ (Abschnitt 5, Runde 18-2).
  - Versandmail (gebaut auf `kern/abholung`): Mail-Template-Typ `ld_vectura_shipment_shipped` mit Vorlage „Ihre Sendung
    ist unterwegs“ (de/en, Absendername „Versand Logistik“, Sendungsnummern mit Tracking-Links, ohne Nummer ein
    Spedition-Hinweis) und Flow „Vectura: Versandmail …“ auf `ld_vectura.shipment.shipped`, **inaktiv** ausgeliefert; im Testshop seit 04.12.2026 eingeschaltet (F4 a, eine Mail je Sendung, KONZEPT §9 Punkt 14).
  - Sprache der Mail (`kern/versandmail-sprache`): `ShipmentFlowEvent` ist `LanguageAware` (Sprache der Bestellung) und
    trägt einen Kontext mit der Bestellsprache vorn in der Sprachkette, Kopie des Auslöser-Kontexts (Quelle, Scope,
    Zustände bleiben). Shopware wählt die Übersetzung der Vorlage nach diesem Kontext; vorher kam sie in der Sprache des
    Admins.
  - Versandmail Runde 9 (`kern/versandmail-sendung`, Vertrag sendungen.md Abschnitt 5, KONZEPT §9 Punkt 14):
    - **Häkchen (3 c):** `notifyCustomer` in `registerExternal` und `POST …/order/{orderId}/shipments` (Vorgabe: von
      Hand `false`, Lieferant `true`). `ShipmentStatusEvent` kommt immer (Ordo usw. sehen jede Sendung), das
      Flow-Ereignis `shipped` nur mit Benachrichtigung; `notifyCustomer` steht im Payload. Das Häkchen in der
      Oberfläche steht in der Karte „Sendungen“ an der Bestellung (Abschnitt 5, Vorgabe an).
    - **Positionen (4 a):** Flow-Wert `positions` (`ShipmentFlowEvent::positions`: Name, Artikelnummer, versandte
      Menge, Bestellreihenfolge); die Vorlage zeigt Name und Menge. `Migration1796601600ShipmentMailPositions`
      ersetzt nur Übersetzungen, deren Betreff und Texte einer ausgelieferten Fassung entsprechen (Prüfsummen in
      `ShipmentMailContent::PREVIOUS_VERSIONS`); angepasste Vorlagen bleiben. Bei jeder künftigen Textänderung die
      Prüfsumme der alten Fassung dort ergänzen und eine eigene Migration anlegen.
    - **Auslieferung (5 b):** Der Flow bleibt ausgeschaltet ausgeliefert und wird im Live-Shop von Hand eingeschaltet;
      im Testshop ist er eingeschaltet.
    - **Wiederholungen (6 a):** Stecken alle gemeldeten, gültigen Nummern schon in einer nicht stornierten Sendung
      derselben Bestellung (`ShipmentService::duplicateOf`), gibt es keine neue Sendung und kein Ereignis, sondern die
      vorhandene mit `created = false` und Warnung `duplicate_tracking` (`shipmentId`, `externalId`, `trackingCodes`,
      `addedLineItems`). Fehlende Positionen bzw. Mengen trägt Vectura dabei still nach (`ShipmentPlanner::supplement`,
      Hinweis Ordo). Ohne Nummern zählt nur `externalId`.
    - **Angehängte Positionen melden** (`kern/sendung-status`, Ergänzung 06.12.2026, Entscheidung „Ereignis ohne
      Mail“): Hängt Vectura dabei Positionen an, kommt `ShipmentStatusEvent` `shipped` mit derselben `shipmentId`,
      `lineItems` = nur die angehängten Positionen und `supplement = true` (`notifyCustomer = false`), ohne
      Flow-Ereignis. Payload-Feld `supplement` ist sonst `false`.
    - **Keine Nullmengen** (`kern/sendung-status`, Fund „0 ד aus dem Shop-Test 06.12.2026, Bestellung 10366):
      Ohne Mengenangabe gilt die offene Menge; ist nichts mehr offen (weitere Paketnummer für eine schon versendete
      Position), nimmt `ShipmentPlanner` die bestellte Menge mit Warnung `quantity_exceeded` (auch beim Nachtragen).
      Positionen mit Menge 0 kommen nie in die Sendung (auch ausdrücklich 0), `ShipmentFlowEvent::positions` lässt
      sie in der Mail weg. Ausdrücklich angegebene Mengen bleiben wie bisher. Schon gespeicherte Sendungen mit 0
      (Testshop) ändert Vectura nicht.
    - **Weiteres Paket ohne Stückzahl** (`kern/abholung-wechsel`, Benutzer vec-22-1 b, 06.12.2026, Vertrag sendungen.md
      §1, §2, §3, 5.2; ersetzt „bestellte Menge mit `quantity_exceeded`“ oben): Ohne Menge und ohne offene Menge speichert
      `ShipmentPlanner` den Eintrag `{ orderLineItemId, quantity: null, quantityUnknown: true }`, ohne Warnung; beim
      Nachtragen (5.3) ebenso für eine neue Position. Eine unbekannte Menge zählt in `shippedQuantities` und damit im
      Lieferstatus als 0 (die Position war schon voll versendet, der Status bleibt). Kommt später für dieselbe Position
      der Sendung eine ausdrückliche Menge, ersetzt sie den Eintrag. Weitergereicht unverändert in
      `ShipmentStatusProvider::lineItems` (forOrder, Ereignis `lineItems`, `addedLineItems`) und
      `ShipmentFlowEvent::positions` (`quantity: null`, `quantityUnknown: true`; `quantity: null` ohne Kennzeichen und 0
      bleiben draußen). Versandmail: „weiteres Paket zu: …“ / „additional parcel for: …“ statt „n × …“, Migration
      `Migration1797206400ShipmentMailQuantityUnknown` (ersetzt nur unveränderte Vorlagen, Prüfsummen der Fassung
      v0.13 in `ShipmentMailContent::PREVIOUS_VERSIONS`). Die Sendungskarte zeigt dafür „Menge unbekannt“
      (`arbeitsplatz/versandart-umstellen`); die offene Menge rechnet sie mit 0.
    - **Positionsnummer „Best.-Nr. - Pos.“** (`kern/positionsnummer`, Benutzer vec-24-1 b, Ordo F27 a, 06.12.2026,
      Vertrag sendungen.md 5.5): Formatierer `Service\Order\PositionNumber` (`orderNumber - position`, Schreibweise
      wie Mensura N3 `RepeatOf::label`; Quelle `order_line_item.position`, nur oberste Ebene, Unterpositionen und
      fehlende Werte → null). `ShipmentFlowEvent::positions` (Versandmail, „Abholbereit“) trägt `positionNumber`;
      `forOrder` lädt die Bestellung einmal (`order.repository`, optionales drittes Argument) und setzt
      `lineItems[].positionNumber`. Der Ereignis-Inhalt `ld_vectura.shipment.*` bleibt ohne das Feld. Beide Mails zeigen
      „269453 - 1: 2 × Aluverbund“ bzw. „269453 - 1: weiteres Paket zu: …“; Migrationen
      `Migration1797292800ShipmentMailPositionNumber` und `Migration1797292860PickupReadyMailPositionNumber` ersetzen nur
      unveränderte Vorlagen (Prüfsummen der v0.14-Fassungen in den `PREVIOUS_VERSIONS`).
    - **Reklamation „Transportschaden“** (`kern/reklamation`, Benutzer vec-25-1 a, Ordo F29 a, 06.12.2026, Vertrag
      sendungen.md 7, Ordo-Vertrag 1.10 5.7.8): Versanddienstleister mit `damageClaimDays` (0 = unverzüglich) und
      `damageClaimUrl`; Tabelle `ld_vectura_damage_report` (Migration `Migration1797379200DamageReport`, auch die neuen
      Spalten an Carrier und Sendung). `TransportDamageSubscriber` hört nur über den Namen auf
      `ordo.complaint.transport_damage` (Werte unter `complaint` oder direkt), `DamageReportService` legt je
      betroffener Sendung einen Schadensfall an (ID fest aus Reklamation + Sendung, erneutes Ereignis behält „gemeldet“).
      Frist = Versanddatum (Europe/Berlin) + Tage, eher zu früh. Admin-API `DamageReportController`
      (`GET …/order/{orderId}/damage-reports` mit Datenblock und Text, `POST …/damage-report/{id}/reported`), danach
      `DamageReportedEvent` und Flow-Ereignis `ld_vectura.damage.reported` (Werte `damage`). Ersatzsendung:
      `registerExternal` mit `complaintId`/`complaintNumber`; Mengen aus dem Schadensfall bzw. der Bestellmenge, keine
      `quantity_exceeded`, zählt nicht in `shippedQuantities` (Lieferstatus) und nicht in die Wiederholungsprüfung
      normaler Sendungen; Nutzlast und `forOrder` mit `complaintId`/`complaintNumber`, `forOrder` mit `damageReports[]`.
      Versandmail mit Betreff/Zeile „Ersatzlieferung zu Reklamation …“ (Migration `Migration1797379260ShipmentMailReplacement`,
      nur unveränderte Vorlagen). Keine Schnittstelle zum Versanddienstleister (N6b).
    - **Link-Satz** (`kern/sendung-status`, Fehler aus dem Opus-Test N6a): „Den aktuellen Stand sehen Sie über den
      Link …“ steht nur mit mindestens einem Tracking-Link (Carrier unbekannt → kein Link). Migration
      `Migration1797033600ShipmentMailTrackingHint` (gleiche Logik wie 1796601600, ersetzt nur unveränderte
      Vorlagen; Prüfsummen der v0.7-Fassung in `ShipmentMailContent::PREVIOUS_VERSIONS`).
  - Flow aktivieren: im Admin (Einstellungen › Flow Builder) oder per Admin-API (`PATCH /api/flow/{id}` mit
    `active: true`). Dabei baut Shopware den Flow-Payload sofort. **Nicht per SQL umschalten**: Shopware baut den
    Payload nur für aktive Flows (`FlowPayloadUpdater`), ein inaktiv ausgelieferter Flow hat daher keinen, und ein
    `UPDATE flow SET active = 1` stößt keinen Indexer an. Wer doch per SQL schaltet, führt danach
    `docker/sw "bin/console dal:refresh:index --only=flow.indexer && bin/console cache:clear"` aus.
- **Mail „Abholbereit“** (`kern/sendung-intern`, KONZEPT §9 Punkt 14, Freigabe Runde 18-1 vom 05.12.2026):
  - Opus löst bei Abholbestellungen statt „Versand fertig“ je Sendungsgruppe einmal `opus.shipment.pickup_ready` aus
    (Opus-Vertrag 0.12; Daten `order` und `opus`, Positionen in `opus.shipmentGroup.lineItemIds`).
  - **Entscheidung: kein Flow auf den fremden Namen, sondern Subscriber.** Geprüft (Shopware 6.7): Ein Flow mit
    `event_name = opus.shipment.pickup_ready` macht ohne Opus im Backend keinen Fehler (`FlowLoader` gruppiert nur nach
    Namen, das Ereignis kommt nie). Im Flow Builder fehlt dann aber der Auslöser (`triggerEvent` undefiniert): Aktionen
    erscheinen gesperrt, und das Bearbeiten der Aktion „E-Mail versenden“ bricht ab (`sw-flow-mail-send-modal` liest
    `triggerEvent.aware`). Ein Flow nur bei installiertem Opus fehlte, wenn Opus nach Vectura kommt. Deshalb:
    `Service\Pickup\PickupReadySubscriber` hört **nur über den Namen** auf `opus.shipment.pickup_ready` (keine
    Opus-Klassen; liest `getOrderId()`, `getContext()`, `getValues()['opus']['shipmentGroup']`) und löst bei
    Bestellungen mit `order.customFields.ld_vectura_pickup` (schema 1) das eigene Flow-Ereignis
    `ld_vectura.pickup.ready` aus (`Event\PickupReadyFlowEvent`, wie `ShipmentFlowEvent`: Bestellung, Sprache der
    Bestellung, Mail an den Kunden). Ohne Opus hört er nichts; Fehler werden protokolliert und brechen Opus' Aktion nicht
    ab. Das Ereignis ist kein Vertragsbestandteil (nur Flow Builder/Mail).
  - Werte für die Vorlage: `positions` (Positionen der Gruppe mit Bestellmenge; ohne bzw. ohne passende IDs alle
    Warenpositionen `good == true`; `PickupReadyFlowEvent::positionsFor`), `pickup` (address, hint, date),
    `groupKey`, `groupLabel`, `source` (`opus`); `pickup.hint` nutzt die Vorlage seit Fassung 2 nicht mehr.
  - `Migration1796947200PickupReadyMail`: Mail-Template-Typ `ld_vectura_pickup_ready` mit Vorlage „Ihre Bestellung ist
    abholbereit“ (de/en, `Mail\PickupReadyMailContent`; Abholadresse und Hinweis aus
    `order.customFields.ld_vectura_pickup`, ohne Adresse „teilen wir Ihnen gesondert mit“) und Flow „Vectura: Mail
    „Abholbereit““ auf `ld_vectura.pickup.ready`, **inaktiv** ausgeliefert wie die Versandmail (sendungen.md 5.4);
    im Testshop einschalten (Admin oder `PATCH /api/flow/{id}`, nicht per SQL, siehe oben).
  - Fassung 2 (`kern/sendung-status`, 06.12.2026, Fund aus dem Opus-Test, Bestellung 10350): Der Abholhinweis aus dem
    Checkout (`hint`, „Abholung nach Fertigstellung, wir melden uns.“) steht nicht mehr in der Mail, er widerspricht
    „ist abholbereit“; stattdessen „Bitte nennen Sie bei der Abholung Ihre Bestellnummer …“ / „Please quote your order
    number … when collecting.“ `Migration1797120000PickupReadyMailOrderNumber` ersetzt nur unveränderte Vorlagen
    (Prüfsummen in `PickupReadyMailContent::PREVIOUS_VERSIONS`).
  - Teilmengen (`kern/abholung-wechsel`, 06.12.2026, Opus-Vertrag 0.13/N6c): Trägt `shipmentGroup` das Feld
    `lineItems: [{orderLineItemId, quantity}]`, zeigt die Mail diese Mengen der Gruppe (300 von 500 Stück → „300 ד).
    Einträge ohne Menge > 0 oder mit unbekannter Position zählen nicht. Fehlt das Feld (Opus vor 0.13) oder bleibt nichts
    Gültiges übrig, gilt das bisherige Verhalten: `lineItemIds` mit der Bestellmenge, sonst alle Warenpositionen
    (`PickupReadyFlowEvent::positionsFor($order, $lineItemIds, $lineItems)`).
  - Merker `order.customFields.ld_vectura_pickup_ready` `{at, groupKeys}` (intern, kein Vertragsfeld): Nach jeder
    ausgelösten Mail „Abholbereit“ schreibt der Subscriber Zeitpunkt und gemeldete Gruppen (nur dieser Schlüssel,
    Shopware mischt Custom-Fields). Grundlage für den Vermerk beim Wechsel der Versandart; Fehler hier verhindern die
    Mail nicht.
- **Wechsel der Versandart im Admin** (`kern/abholung-wechsel`, Vertrag `contract/pickup-wechsel`, Benutzer Runde 21,
  opus-r21-2 c: „… soll dies entsprechend auch überall angepasst werden“):
  - `Service\Pickup\PickupChangeSubscriber` erkennt den Wechsel über Shopwares **ChangeSet**: Auf
    `PreWriteValidationEvent` fordert er für Updates von `order_delivery` in der Live-Version, die
    `shipping_method_id` schreiben, den Vorher-Wert an; auf `order_delivery.written` vergleicht er vorher/nachher.
    Ein Wechsel zählt nur zwischen „Abholung“ (`ld_vectura_pickup`) und einer anderen Versandart (DHL → UPS nicht).
    Damit gilt: direkte Admin-API-Schreibvorgänge und das Zusammenführen einer Bestellbearbeitung (merge schreibt die
    Live-Version mit eigenem Schreibvorgang) lösen aus; Entwurfsversionen, das Anlegen der Bestellung (Insert, kein
    ChangeSet) und Store-API-Bestellungen nicht. Begründung gegen „Feld vorhanden ≠ Versandart“: Bei einer
    Neuberechnung im Entwurf setzt `PickupSnapshotSubscriber` (CartConvertedEvent) das Feld schon im Entwurf, der
    Wechsel wäre beim Merge nicht mehr erkennbar; und Altbestellungen ohne Feld würden bei jedem Schreiben der
    Lieferung (z. B. Sendungsnummern) fälschlich „wechseln“.
  - Maßgeblich ist der gespeicherte Stand nach dem Schreiben (Lieferung neu geladen) und nur die Hauptlieferung
    (`primaryOrderDeliveryId`, sonst erste Lieferung ohne negative Kosten). Passt der gespeicherte Stand nicht mehr zum
    ChangeSet (gleich zurückgestellt), passiert nichts.
  - Auf Abholung: `ld_vectura_pickup` neu festhalten wie beim Bestellabschluss (`PickupSnapshot::fromOrder`):
    Adresse der internen Standardquelle (`ShippingDataLoader::pickupSources`), Hinweis in der Sprache der Bestellung
    (`ContextTranslator::transFor` mit Kanal, Sprache und Locale der Bestellung), `date` = spätestes
    `payload.ldDeliveryDate` der Warenpositionen. Weg von Abholung: Schlüssel **entfernen** per SQL `JSON_REMOVE`
    (Live-Version, `OrderCustomFieldWriter`), weil die DAL einen Custom-Field-Schlüssel nur auf `null` setzen kann und
    der Vertrag „Feld vorhanden ⇔ Abholung“ verlangt. Setzen läuft über die DAL.
  - Ereignis `ld_vectura.pickup.changed`: PHP-Ereignis `Event\PickupChangedEvent` (Hörer abonnieren den Klassennamen,
    `getPayload()` nach Vertrag) und Flow-Ereignis `Event\PickupChangedFlowEvent` unter dem Namen (wie
    `ShipmentFlowEvent`: Bestellung mit schon aktualisierten Custom-Fields, Sprache der Bestellung; Werte `pickup`,
    `previous`, `pickupData`, `pickupChange`; im Flow Builder angemeldet, Vectura liefert keinen Flow und keine Mail
    dazu). Jede Auslösung mit eigener `eventId` (Uuid), `occurredAt` = Zeitpunkt der Verarbeitung.
  - **Nichts wird zurückgesetzt**: keine Stornos, keine Mails zurückgenommen, Sendungen bleiben an ihrer Lieferung.
  - Vermerk für die Administration `order.customFields.ld_vectura_pickup_changed` (schema 1):
    `{schema: 1, at: ISO-8601, pickup: bool (neu), previous: bool (vorher), hadShipments: bool, pickupReady: bool}`.
    Gesetzt, wenn beim Wechsel nicht stornierte Vectura-Sendungen der Bestellung bestehen (`hadShipments`) oder schon
    „Abholbereit“ ausgelöst wurde (`pickupReady`, Merker `ld_vectura_pickup_ready`). Sonst wird ein alter Vermerk
    entfernt: Er gilt immer nur für den letzten Wechsel. Anzeige („Versandart nachträglich geändert – Sendungen bzw.
    Abholbereit-Mail prüfen“) baut der Arbeitsplatz; gesperrt wird nichts.
  - **Lieferstatus:** kein eigener Schritt. Die Lieferung (ID) und ihre Sendungen bleiben, `DeliveryStateUpdater`
    würde denselben Zielzustand errechnen; Shopwares Neuberechnung übernimmt den Lieferstatus ausdrücklich
    (`RecalculationService::upsertRecalculatedOrder` setzt `stateId` der Hauptlieferung).
  - **Versandkosten (geprüft in Shopware 6.7, nicht umgebaut):** Shopware rechnet beim Wechsel **nicht** neu.
    (1) Die Versandart-Auswahl der Admin-Bestellbearbeitung ist in 6.7 fest gesperrt (`sw-order-detail-details`,
    `sw-entity-single-select … disabled`); ein Wechsel geht nur über die Admin-API (`PATCH /api/order-delivery/{id}`)
    oder Fremdcode. (2) Ein direktes Schreiben von `shippingMethodId` ändert keine Beträge. (3) „Neu berechnen“ in der
    Bestellbearbeitung läuft mit `OrderConverter::ADMIN_EDIT_ORDER_PERMISSIONS` inkl.
    `SKIP_DELIVERY_PRICE_RECALCULATION`: Shopware übernimmt die gespeicherten Versandkosten als „manuell“
    (`DeliveryProcessor::MANUAL_SHIPPING_COSTS`), und der `VecturaCartProcessor` überschreibt manuelle Versandkosten
    bewusst nie (`lvShipping.status = manual`). Folge: Versand → Abholung behält die Tarif-Versandkosten;
    Abholung → Versand bleibt bei 0 €. Die Beträge muss die Administration von Hand anpassen (Versandkosten-Feld der
    Bestellung); eine automatische Neuberechnung wäre ein Eingriff in Shopwares Bestellbearbeitung und ist an die
    Hauptsitzung gemeldet.
  - **Verpackungszuschlag beim Neuberechnen** (Fehler aus dem Shop-Test, Bestellung 10364, unabhängig vom Wechsel):
    `POST /api/_action/order/{id}/recalculate` entfernte `lv-surcharge`. Ursache: `OrderConverter::convertToCart` legt
    die Position in den Ausgangs-Warenkorb (`$original`), `$toCalculate` beginnt leer und jeder Processor übernimmt nur
    seine Typen; der `VecturaCartProcessor` kehrte bei gespeicherten Versandkosten (`manual`, wegen
    `SKIP_DELIVERY_PRICE_RECALCULATION` in `ADMIN_EDIT_ORDER_PERMISSIONS`) vorher zurück, also übernahm niemand die
    Position, und `RecalculationService::deleteOldLineItems` löschte sie. Jetzt übernimmt
    `VecturaCartProcessor::keepStoredSurcharge` im Fall `manual` den Zuschlag aus der Bestellung mit seinem
    gespeicherten Betrag (wie die Versandkosten; kein Neuberechnen aus dem Tarif, keine Doppelung).
- **Versandart umstellen per Admin-API** (`kern/abholung-wechsel`, Benutzer 06.12.2026, Vertrag „Versandart umstellen
  per Admin-API“): `POST /api/_action/ld-vectura/order/{orderId}/shipping-method` (`Controller\ShippingMethodController`,
  `order:update`), Dienst `Service\Pickup\ShippingMethodChanger`. Die Anzeige baut der Arbeitsplatz.
  - Ablauf wie Shopwares Bestellbearbeitung (System-Scope, Recht prüft die Route): `createVersion` → `order_delivery`
    im Entwurf auf die neue Versandart → `RecalculationService::recalculate` im Entwurf → `merge`. Beim Merge greift der
    `PickupChangeSubscriber` (Feld, Ereignis, Vermerk) wie bei jedem anderen Weg.
  - **Tarif statt gespeicherter Kosten nur für diesen Aufruf:** Der Kontext trägt die Erweiterung
    `VecturaCartProcessor::TARIFF_RECALCULATION`; Shopware kopiert Kontext-Erweiterungen beim Neuberechnen in den
    Verkaufskanal-Kontext (`OrderConverter::assembleSalesChannelContext`). Der Processor entfernt dann
    `MANUAL_SHIPPING_COSTS` und rechnet für die Versandart der Lieferung: Abholung 0 € ohne Zuschlag, Tarif mit
    Verpackungszuschlag, ohne Tarif Shopwares Preis der Versandart (`DeliveryCalculator` mit eigenem Hilfs-Warenkorb ohne
    `SKIP_DELIVERY_PRICE_RECALCULATION`, Lieferung mit 0 € Ausgangswert).
  - **Warum nicht die Rechte überschreiben:** `recalculate` nimmt zwar `PERMISSIONS` als Option, ohne
    `SKIP_DELIVERY_PRICE_RECALCULATION` baut Shopware die Lieferungen aber neu (`DeliveryBuilder`, ohne `ORIGINAL_ID`):
    Es entstünde eine **zweite** Lieferung, die alte (mit den Sendungen) bliebe stehen. Mit dem Kennzeichen bleiben
    Lieferung, Positionen und IDs erhalten.
  - **Von Hand gesetzte Versandkosten:** Shopware speichert nicht, ob Versandkosten von Hand kamen. Deshalb Probelauf
    ohne Schreiben (`convertToCart`, `Processor::process` mit Kennzeichen, Live-Version): Weicht der gespeicherte Betrag
    der Lieferung auf den Cent von Vecturas Betrag für die **bisherige** Versandart ab, gilt er als von Hand gesetzt →
    normales Neuberechnen (Kosten und Zuschlag bleiben), Warnung `manual_shipping_costs`. Grenze: Hat sich der Tarif
    seit der Bestellung geändert, gilt das ebenso als „von Hand“ (bewusst: nichts stillschweigend ändern). Schlägt der
    Probelauf fehl, wird protokolliert und nach Tarif gerechnet.
  - Warnungen als Objekte `{ code, … }`: `had_shipments`, `pickup_ready_sent` (Merker `ld_vectura_pickup_ready`),
    `manual_shipping_costs`, `shipping_method_blocked` (`reason`) und `cart_errors` (`errors[{key, level, message}]`)
    aus der Fehlerliste von `recalculate` (`ShippingMethodChanger::cartWarnings`). Shop-Test 10364 (06.12.2026): Bei
    DHL → Abholung meldete Shopware `shipping-method-blocked` (Stufe 10), weil „Vectura-Testartikel 7 %“ kein
    `ldMensura.pickupAllowed` hat und die Regel „Vectura: Abholung möglich“ deshalb nicht greift. Das ist kein harmloser
    Hinweis, sondern sagt, dass die Abholung laut Regel nicht erlaubt wäre; deshalb eigene Warnung statt Filter. Ein
    harmloser Wechsel-Hinweis kommt bei der Neuberechnung in Shopware 6.7 nicht vor; `shipping-method-changed` und
    `payment-method-changed` (Storefront) würden ausgefiltert. Antwortbeträge: `order.shippingTotal` und
    `order.amountTotal` vor und nach dem Merge.
  - Fehler über `ShipmentException` (`invalid_input`, `order_not_found`, `delivery_not_found`,
    `shipping_method_not_found`, `unchanged`); sie fallen vor dem Anlegen der Entwurfsversion. Bricht später etwas ab,
    bleibt die Entwurfsversion liegen wie in Shopwares Bestellbearbeitung (kein `deleteVersion` in der DAL).
  - **Trockenlauf** (`dryRun: true`, Vorschau „vorher → nachher“ im Dialog): derselbe Ablauf bis einschließlich
    Neuberechnen in der Entwurfsversion, die Antwort liest die Bestellung aus dem Entwurf, danach wird der Entwurf
    verworfen wie Shopwares `api.deleteVersion` („Änderungen verwerfen“): Bestellung in der Version mit
    `VersionManager::DISABLE_AUDIT_LOG` löschen, `version_commit`-Einträge der Version löschen, Version löschen
    (`ShippingMethodChanger::discardVersion`, auch nach einem Fehler, `finally`). Kein Merge → der
    `PickupChangeSubscriber` sieht nur Schreibvorgänge im Entwurf und tut nichts (kein Ereignis, kein Abholfeld, kein
    Vermerk); Flows und Mails hängen nicht an DAL-Schreibvorgängen im Entwurf. Gewählt statt Transaktion mit Rollback:
    Ereignisse innerhalb einer Transaktion würden trotzdem ausgelöst, die Entwurfsversion ist Shopwares eigener Weg.
    Unbekannte Felder im Body (z. B. `dryrun`) und ein `dryRun` ohne Bool → `invalid_input`; die Antwort trägt `dryRun`.
  - Flow Builder: Snippets `sw-flow.triggers.pickup` und `.ready` (de/en) in der Admin-Snippetdatei; Shopware liest
    Plugin-Snippets der Administration zur Laufzeit (`Administration\Snippet\SnippetFinder`), also ohne Admin-Build,
    nur `cache:clear`. `changed` („Geändert“) bringt Shopware selbst mit.
- **Abholung** (gebaut auf `kern/abholung`, KONZEPT 9 Punkt 14):
  - Versandart „Abholung“ (`ld_vectura_pickup`, 0 €, alle Storefront-Kanäle) mit der Regel „Vectura: Abholung möglich“
    als Verfügbarkeit. Bedingung `ldVecturaPickupAllowed` (Rule Builder, Gruppe Warenkorb) liest die Cart-Extension
    `lvPickup`, die der `VecturaCartProcessor` je Berechnung setzt (`Pickup\PickupRule`, getestet).
  - Abholbar = **alle** Warenpositionen `ldMensura.pickupAllowed === true` **und** intern. Intern: Standard-Lieferant des
    Materials im LieferLotse (`MaterialSupplierProvider`, lose, `on-invalid="null"`) ist intern oder hat eine interne
    Vectura-Quelle; ohne Lieferanten-Zuordnung bzw. ohne LieferLotse entscheidet die Vectura-Standardquelle.
    Produkt-Zuordnungen des LieferLotse (`ld_supplier_product`) liest Vectura noch nicht (kein öffentlicher Dienst).
  - Bei Abholung: Versand 0 €, kein Verpackungszuschlag; `lvShipping.status = pickup` mit `pickupAddress` (neues Feld
    „Abholadresse“ an der Versandquelle, Typ intern) und `pickupDate = null` – bis Termine die Fertigstellung liefern,
    gilt der Hinweis `ldVectura.cart.pickupHint` („Abholung nach Fertigstellung, wir melden uns.“).
  - Abholung an der Bestellung (`kern/abholung-bestellung`): `Pickup\PickupSnapshotSubscriber` hält beim
    `CartConvertedEvent` `order.customFields.ld_vectura_pickup` fest (nur Versandart Abholung, Form `Pickup\PickupSnapshot`,
    schema 1) und legt die Page-Extension `lvPickup` auf „Bestellung abschließen“ und „Vielen Dank“ an. `date` =
    spätestes `payload.ldDeliveryDate` der Warenpositionen (`PickupSnapshot::latestDeliveryDate`, ungültige Werte und
    der Zuschlag zählen nicht), null ohne Termin (`contract/abholung-datum`, Testbericht F7). Vertrag:
    contract/README.md, Abschnitt Abholung. Getestet in `PickupSnapshotTest`.
  - Anzeige in der Storefront (`frontend/abholadresse`): `component/ld-vectura/pickup-info.html.twig` (Titel
    „Abholadresse“, Adresse mit `|e|nl2br`, sonst Text `ldVectura.pickup.addressMissing`, darunter `hint` bzw.
    `hintKey|trans`; Klassen `lv-pickup-info*` auf Bootstrap `alert alert-info`). Eingebunden per `sw_extends` in
    `confirm-shipping` (Block `page_checkout_confirm_shipping_form`, unter der Versandart-Auswahl) und `finish-details`
    (Block `page_checkout_finish_order_dispatch_method`, unter der Versandart), jeweils nur bei `page.extensions.lvPickup`.
  - Mail „Bestellbestätigung“ (`frontend/abholadresse`, Option A der Hauptsitzung): `Migration1796688000PickupOrderConfirmationMail`
    fügt den Block aus `Mail\PickupMailBlock` in HTML und Text von `order_confirmation_mail` ein, und zwar nur, wenn
    - die Übersetzung nie bearbeitet wurde (`updated_at IS NULL`),
    - der Marker `ld-vectura-pickup:start` noch fehlt und
    - der Anker `{% set billingAddress = order.addresses.get(order.billingAddressId) %}` in **beiden** Fassungen genau
      einmal vorkommt (Block steht dann direkt nach der gewählten Versandart).
    Sonst bleibt die Vorlage unverändert. Texte fest je Sprache (Locale `de-*` Deutsch, sonst Englisch); `updated_at` bleibt
    leer, damit Shopware-Updates der Standardvorlage weiter greifen – ersetzt ein Update die Vorlage, ist der Block weg und
    muss von Hand (unten) nachgetragen werden. Angezeigt wird er nur, wenn `ld_vectura_pickup` (schema 1) gesetzt ist und
    die Lieferung noch die Versandart `ld_vectura_pickup` hat. Rückbau: `LdVectura::uninstall()` ohne „Daten behalten“
    entfernt nur den Teil zwischen den Markern, auch in inzwischen bearbeiteten Vorlagen. Tests: `PickupMailBlockTest`.
    Theme bzw. wer die Mailvorlage anpasst: den markierten Block stehen lassen oder als Ganzes verschieben.
  - **Von Hand einfügen** (angepasste Vorlage, Admin › Einstellungen › E-Mail-Templates › Bestellbestätigung), HTML,
    z. B. nach der Versandart:

    ```twig
    {# ld-vectura-pickup:start (LdVectura, Abholadresse) #}
    {% set lvPickup = order.customFields.ld_vectura_pickup|default(null) %}
    {% set lvPickupMethod = order.deliveries.first.shippingMethod.technicalName|default('ld_vectura_pickup') %}
    {% if lvPickup and lvPickup.schema|default(0) == 1 and lvPickupMethod == 'ld_vectura_pickup' %}
    {% set lvPickupHintShown = lvPickup.hint|default(null) and lvPickup.hint in (order.deliveries.first.shippingMethod.translated.description|default('')|striptags) %}
                <strong>Abholadresse:</strong><br>
                {% if lvPickup.address|default(null) %}{{ lvPickup.address|nl2br }}<br>
    {% else %}Die Abholadresse teilen wir Ihnen mit, sobald Ihre Bestellung fertig ist.<br>
    {% endif %}
                {% if lvPickup.date|default(null) %}Abholbereit ab {{ lvPickup.date|format_date('medium', locale='de-DE') }}<br>
    {% endif %}
                {% if lvPickup.hint|default(null) and not lvPickupHintShown %}{{ lvPickup.hint }}<br>
    {% endif %}
                <br>
    {% endif %}
    {# ld-vectura-pickup:end #}
    ```

    Text-Fassung: genaue Form `PickupMailBlock::plain()` (gleiche Bedingungen, ohne HTML, mit Leerzeile davor und danach).
    Englisch: „Pickup address“ / „Ready for pickup from“ (`locale='en-GB'`) / „We will send you the pickup address as soon
    as your order is ready.“ Im Code von Hand: die Zeile `lvPickupHintShown` ab Fassung 3 lautet
    `{% set lvPickupHintShown = (order.deliveries.first.shippingMethod.translated.description|default('')|striptags|trim) is not empty %}`.
  - Fassung 2 des Blocks (`frontend/testbericht-f5-f7`, Testbericht 04.12.2026 F7): Hinweis nur, wenn er nicht schon in
    der Beschreibung der Versandart steht (die zeigt die Vorlage direkt darüber); „Abholbereit ab …“ aus
    `ld_vectura_pickup.date`; Leerzeile vor und nach dem Block im Text-Teil.
    `Migration1796774400PickupMailBlockVersion2` tauscht in nie bearbeiteten Übersetzungen nur einen Block, der genau
    Fassung 1 entspricht (HTML und Text einzeln); Neuinstallationen bekommen Fassung 2 direkt.
  - Fassung 3 (zweite Testrunde F7): Der Hinweis entfällt, sobald die Versandart überhaupt eine Beschreibung hat (unsere
    eigene lautet anders als der Hinweis, „Abholung nach Fertigstellung in unserer Produktion …“). Migration1796774400
    tauscht jetzt jede ältere unveränderte Fassung (1 oder 2) gegen die aktuelle; `Migration1796860800PickupMailBlockVersion3`
    wiederholt das für Shops, in denen sie schon mit Fassung 2 lief. Storefront ebenso: `hintShownIn` nicht leer → kein
    Hinweis im Kasten (Bestätigen); auf „Vielen Dank“ steht keine Beschreibung, dort bleibt er.
  - Storefront (Testbericht F7): Abholkasten auf „Bestellung abschließen“ ohne den Hinweis, wenn er in der Beschreibung der
    Versandart steht (`hintShownIn`); „Abholbereit ab …“ im Kasten aus `date`. An der Position (`component/line-item/type/
    product.html.twig`, Block `component_line_item_type_product_delivery_date`) bei Abholung „Abholbereit ab
    <payload.ldDeliveryDate>“ (Fertigstellung, keine Laufzeit) statt Mensuras „Liefertermin“; Abholung erkannt an
    `lvShipping.status = pickup` bzw. `order.customFields.ld_vectura_pickup` und Versandart der Lieferung.
    **Reihenfolge:** Mensura überschreibt denselben Block ohne `parent()`. Vectura greift nur, wenn sein Template vor dem
    von Mensura geladen wird; das ist der Fall, wenn LdVectura nach LdMensura installiert wurde (Shopware lädt Plugins
    nach `installed_at`, das zuletzt installierte zuerst; auf LD-DEV so). Sonst bleibt „Liefertermin“ stehen.
- **E-Rechnung** (`kern/zugferd-zuschlag`, Runde 13): Shopwares `ZugferdBuilder::matchByType` übernimmt nur Artikel-,
  eigene, Rabatt- und Gutschrift-Positionen; `lv-surcharge` fehlte daher in ZUGFeRD/XRechnung, der Betrag landete als
  `RoundingAmount`. `Service\Document\ZugferdSurchargeSubscriber` hört auf `zugferd-item-added.lv-surcharge` und
  übernimmt die Position wie einen Artikel (`ZugferdDocument::withProductLineItem`: Netto-Preis, Menge 1, Steuersatz,
  Label, Einheit H87, ohne Artikelnummer). Geprüft an Testbestellungen 10336/10337 (Positionssumme + Versandkosten =
  Steuerbasis, `RoundingAmount` 0,00). Vorlage für weitere eigene Positionstypen (z. B. Zahlartzuschlag in Pecunia):
  Ereignis `zugferd-item-added.<Typ>`. Hinweis: Shopware markiert den Builder als experimentell (Ersatz in 6.9).
  - **Gemischte Steuersätze** (`kern/sendung-intern`, Befund LdPecunia 05.12.2026): `withProductLineItem` liest nur den
    ersten Steuersatz. Hat der Zuschlag mehrere (Waren zu 19 % und 7 %), fehlte der Rest in den Positionen und landete
    als `RoundingAmount`. Jetzt `ZugferdSurchargeSubscriber::splitByTaxRate` wie Pecunia (Commit b546614): je
    Steuersatz eine Position mit dem Anteil (LineID `<Position>-1`, `-2`), auf Cent gerundet, Rundungsrest auf dem
    letzten Anteil; mit einem Steuersatz unverändert eine Position. Tests mit echter XRechnung-XML (Positionen je Satz =
    Steuerbasis, kein `RoundingAmount`, Gegenprobe mit alter Übernahme).
- **Warenkorb-Anzeige** (Testbericht 04.12.2026, F5): Nur Ware zählt als Position: eigene Zählung
  `lineItems|filter(lvItem => lvItem.good)|length`. Verpackungszuschlag (`lv-surcharge`), Zahlartzuschlag von LdPecunia
  (`lz-payment-surcharge`), Rabatte und Gutscheine haben `good = false` und zählen nicht; Produkte und Mensura-Positionen
  (Typ `product`) zählen. Pecunia nutzt dieselbe Regel, damit das Ergebnis nicht davon abhängt, welches Plugin den Block
  zuletzt überschreibt. Zählung in Warenkorb- und
  Kassen-Kopf (`page_checkout_cart_header`, `page_checkout_confirm_header`), Offcanvas
  (`component_offcanvas_cart_header_item_counter`), Warenkorb-Symbol (`layout_header_actions_cart_widget`, Theme ruft
  `parent()`) und den Screenreader-Ansagen (`page_checkout_summary_live_update`, `component_offcanvas_summary_cart_live_update`).
  Die Zuschlagszeile zeigt statt des Platzhalterbilds das Shopware-Symbol `package-closed`
  (`component/line-item/type/generic.html.twig`, Block `component_line_item_type_generic_image_inner`).
- **Neutraler Versand** (KONZEPT 7.1):
  - Standardabsender als Plugin-Konfiguration `LdVectura.config.senderCompany`, `senderDepartment`, `senderName`, `senderStreet`,
    `senderAdditionalAddressLine1`, `senderZipcode`, `senderCity`, `senderCountryIso`, `senderPhoneNumber`,
    `senderEmail` (je Verkaufskanal überschreibbar; `senderCountryIso` als Alpha-2, z. B. `DE`). Feldnamen =
    `ld_shipping_sender` ohne Präfix `sender`. Seit `kern/sender-provider` lesen andere Plugins sie **nicht mehr** selbst
    über `SystemConfigService`.
  - Öffentlicher Dienst `SenderProvider` (`kern/sender-provider`, Benutzer vec-26-1 a, 07.12.2026, Vertrag
    `docs/contract/sender.md`): `forOrder` = Schnappschuss (`SenderResolver::fromSnapshot`, `source` bleibt,
    `snapshot: true`), sonst die aktuelle Regel des Kanals der Bestellung; `forSalesChannel` = Kanal-Konfiguration mit
    Vererbung (`SenderResolver::resolve`, `snapshot: false`). Immer alle Felder (leer `null`), `null` ohne Absender bzw.
    bei unbekannter Bestellung, wirft nie, schreibt nichts.
  - `SenderSnapshotSubscriber` auf `CheckoutOrderPlacedEvent` (niedrige Priorität, nach dem Portal): fehlt
    `order.customFields.ld_shipping_sender`, wird der Standardabsender mit `source: default` eingetragen, sonst
    `source: customer` ergänzt. Bestellungen aus der Administration genauso (Order-Written mit Prüfung, ob das Feld fehlt).
  - Neutraler Lieferschein: Vorlage `delivery_note` überschreiben (`views/documents/delivery_note.html.twig`): kein
    Logo, Absenderzeile und Fußzeile aus `ld_shipping_sender` statt Firmendaten aus der Belegkonfiguration, Kommission
    und Referenz im Kopf. Daten über `DocumentTemplateRendererParameterEvent`. Gilt nur für `delivery_note`; Rechnung,
    Gutschrift und Storno bleiben unverändert. Weil die Vorlage selbst neutral ist, ist **jeder** `delivery_note`-Beleg
    neutral – LieferLotse (ab 0.17.0) nimmt beim Senden an den Lieferanten den neuesten `delivery_note` der Bestellung
    und liest dazu `ld_shipping_sender`, `ld_partnerportal_reference`, `ld_partnerportal_commission` (Bestellung und
    Position) und `ld_customer_delivery_note`. Einen nicht neutralen Lieferschein gibt es nicht.
  - Schalter `LdVectura.config.neutralDeliveryNote` (bool, je Verkaufskanal, Vorgabe **an**) kommt mit 4N, zusammen mit
    der neutralen Vorlage. Bedeutet: „der `delivery_note` dieses Verkaufskanals ist neutral“. LieferLotse (ab 0.17.2)
    legt den Lieferschein nur bei gesetztem Schalter bei und erzeugt ihn beim Senden, falls er fehlt; ohne Vectura oder
    Schalter gehen nur Kundenlieferschein, Absender und der Hinweis „neutral versenden“ mit (Entscheidung des Benutzers,
    01.12.2026). Vor 4N gibt es den Schalter nicht – absichtlich, solange der Standard-Lieferschein nicht neutral ist.
  - Kundenlieferschein (`ld_customer_delivery_note`, privates Media): beim Erzeugen der Versandunterlagen als zweites
    PDF mitgeben; Lieferanten bekommen es über LieferLotse (Anhang der Bestellung).
  - Paketscheine (Schritt 5N): `LabelService` je Carrier (GLS ShipIT, UPS, DPD) mit Absender aus dem Schnappschuss,
    Sendungsnummer direkt als `ld_vectura_shipment` + `order_delivery.trackingCodes`.
- **Postfach (Phase 6):** Bibliothek `webklex/php-imap` (die PHP-Erweiterung `imap` ist ab PHP 8.4 nicht mehr dabei),
  geplante Aufgabe `vectura.mailbox_fetch`, Zugangsdaten verschlüsselt (Verfahren wie LieferLotse `SecretVault`, eigene
  Kopie). Erkennung je Carrier über Absender + Nummernmuster; Zuordnung über Bestellnummer im Betreff/Text, dann
  Empfänger-PLZ + Datum. Sicher → automatisch; unsicher → `ld_vectura_mail_match` zur Prüfung im Admin. Keine
  Mitteilung ohne Zuordnung.

---

### 4.x Paketschein, Anbindung und Versand-Sandbox (S1, 15.12.2026)

Vertrag: `docs/contract/sendungen.md` Abschnitt 11. Konzept: `fragenkatalog/KONZEPT-SANDBOX.md` S1.

| Baustein | Aufgabe |
|---|---|
| `Service/Carrier/CarrierAdapterInterface` | Schnittstelle je Versanddienstleister: Schein erstellen/stornieren, Rücksendeschein, Status abfragen, Tracking-Link. Adapter = Dienst mit Tag `ld_vectura.carrier_adapter`; Zuordnung über `ld_vectura_carrier.adapter` |
| `Service/Sandbox/SandboxCarrierAdapter` | erster Adapter „Testversand (Sandbox)“: `TEST-…`, Muster-PDF (`Label/LabelPdfRenderer`, Dompdf), Simulation über `fetchTracking`; nur mit Schalter `sandboxActive` |
| `Service/LabelService` | `packaging`, `createLabel`, `cancelLabel` (Opus und Administration); legt über `ShipmentService::registerLabel` eine Sendung `origin = label` an |
| `Service/Tracking/TrackingService` | ein Weg für alle Stände: `apply()` (empfangen) und `pollDue()` (abfragen; geplante Aufgabe `ld_vectura.tracking_poll`, Nachholen beim Öffnen der Sendungsliste und der Tracking-Seite) |
| `Service/Sandbox/SandboxSimulator` | Knöpfe in der Bestellung (nächster Stand, zustellen, fehlgeschlagen, Retoure) |
| `Storefront/Controller/SandboxTrackingController` | Seite `/sandbox/sendung/<nr>` (Tracking-Link der Versandmail) |
| Administration | `sandbox-band.js` (gelbes Band), `lv-order-shipments` (Paketschein, Stand, Knöpfe), Versanddienstleister: Feld „Anbindung“ |

Einrichten im Testsystem: Vectura-Konfiguration „Sandbox aktiv“ an, Versanddienstleister „Testversand (Sandbox)“ aktivieren (oder einem
anderen Dienstleister die Anbindung „Testversand (Sandbox)“ geben). Nach `plugin:update` `scheduled-task:register` aufrufen.

## 5. Administration (Designsystem, Präfix `lv-`)

- Modul `ld-vectura`, Routen `ld.vectura.*`, eigener Hauptmenüpunkt **„Versand“** (`type: 'core'` wie Mensura),
  Farbe `#0B6E79`, Icon `regular-truck`; Unterpunkte nach KONZEPT Abschnitt 8.
- Seiten nach DESIGN.md: Listen mit Filterchips (B) bzw. Kennzahl-Kacheln (C), Detailseiten mit Kopfkarte und Reitern,
  leere Zustände mit Einrichtungsschritten (1 Zonen → 2 Versandquellen → 3 Tarif).
- **Simulator** als Kernstück: Positionen (Material, Format, Menge, Produktionszeit), Land/PLZ, Versandart →
  ruft dieselben Rechenbausteine über `POST /api/_action/ld-vectura/simulate` auf; zeigt VK, Termin und (mit Recht)
  EK und Deckung Zeile für Zeile.
- **Format-Staffel** als Tabelle mit Live-Vorschau („Platte 1.250 mm → 23,00 €“).
- Carrier-Chips über `lv-chip` mit fester Kategorie-Farbe (neu in DESIGN.md eintragen).
- ACL-Rollen: `ld_vectura.viewer`, `.editor`, `.cost`, `.admin`; nicht erlaubte Bereiche deaktiviert mit Tooltip.
- **Sendungen an der Bestellung** (Runde 18-2, `arbeitsplatz/sendungen-bestellung`): Karte `lv-order-shipments` unter
  den Positionen in `sw-order-detail-general` (Override in `extension/sw-order-detail-general`, Block
  `sw_order_detail_general_line_items_card` mit `{% parent %}`, wie LieferLotse).
  - Liste über `GET …/order/{orderId}/shipments`, neueste zuerst: Status (`lv-status`: Versendet = ok, Storniert = off),
    Herkunft als `lv-chip` (Lieferant c1 `regular-cloud-download`, Von Hand c3 `regular-user`, Interne Produktion /
    In-house production c2 `regular-printer`, Paketschein c4), Carrier-Chip mit fester Carrier-Farbe, Gruppe
    (`groupKey`, nur wenn es mehr als `default` gibt), Positionen mit Menge (Namen aus `order_line_item`),
    Sendungsnummern mit Tracking-Link (`trackingUrls` gleich indiziert), Zeitpunkt und „gemeldet von“. Storno mit Grund.
    Leerer Zustand mit einem Satz und Knopf.
  - „Gemeldet von“ aus `actor.name`, „storniert von“ aus `cancelActor.name` (`forOrder`, Vertrag `contract/sendung-actor`
    bd763a4, sendungen.md §2, Kern auf `kern/sendung-actor`). Sind sie `null`, zeigt die Karte nur die Herkunft.
    `sourceKey` wird nicht angezeigt (ID ohne lesbaren Namen). Unbekannte `reasonCode` erscheinen als Schlüssel.
  - Sendung von Hand: Dialog nur mit Ware (`good === true`, wie die Positionszähler in Vectura und Pecunia; Zuschläge
    wie `lv-surcharge`, Rabatte, Gutschriften nie) und Positionen (Häkchen, Menge; Vorgabe = offene Menge aus
    Bestellmenge minus nicht stornierte Sendungen), Sendungsnummern (eine je Zeile, auch Komma/Semikolon; leer = ohne Tracking), Häkchen
    „Kunden benachrichtigen“ (Vorgabe **an**, wird immer ausdrücklich gesendet). `externalId = manual:<uuid>` je
    geöffnetem Dialog, damit ein Doppelklick keine zweite Sendung erzeugt. Carrier wird aus der Nummer erkannt
    (kein Auswahlfeld). Warnungen (`quantity_exceeded`, `tracking_code_invalid`, `carrier_unknown`,
    `duplicate_tracking` mit nachgetragenen Positionen) und `created = false` als Banner; Fehlercodes
    `LD_VECTURA__*` als Satz mit Handlungshinweis, `INVALID_INPUT` mit dem Grund der API.
  - Storno mit Rückfrage (`sw-modal`): Grund (`manual` Sonstiges, `wrong_address`, `duplicate`), Erläuterung, „Kunde
    muss etwas tun“ (`customerActionRequired`).
  - Positionsnummer (sendungen.md 5.5, `arbeitsplatz/positionsnummer`): Positionen in der Karte als
    „269453 - 1: 2 × Aluverbund“ bzw. „269453 - 1: Menge unbekannt · Aluverbund“ aus `lineItems[].positionNumber`
    der API; ohne Nummer wie bisher. Im Dialog „Sendung von Hand anlegen“ gleiche Schreibweise aus
    `orderNumber` (Store der Bestellseite, nur wenn er dieselbe Bestellung hält) und `order_line_item.position`
    (`positionNumber()` in `shipments.js`).
  - Wechsel zu einer anderen Bestellung ohne Neuladen: Positionen, Sendungen und Ergebnis werden zurückgesetzt und neu
    geladen; späte Antworten der vorigen Bestellung werden verworfen (vorher „Unbekannte Position“).
  - Rechte: Karte nur mit `order:read`; Anlegen und Stornieren nur mit `order:update`, Knöpfe sonst ausgeblendet.
  - Hilfsfunktionen ohne Vue in `component/lv-order-shipments/shipments.js` (Aufruf, Fehler- und Warnungstexte,
    Nummern trennen, offene Mengen).
  - „Menge unbekannt“: Positionen mit `quantityUnknown: true` bzw. `quantity: null` (weiteres Paket ohne Stückzahl)
    zeigen „Menge unbekannt“ statt „n ד; die offene Menge rechnet sie weiter mit 0.
  - Vermerk `order.customFields.ld_vectura_pickup_changed` (`{at, pickup, previous, hadShipments, pickupReady}`) als
    Banner „Versandart am … auf „Abholung“ umgestellt / von „Abholung“ auf Versand umgestellt – bitte prüfen“ mit den
    Punkten „Es gab schon Sendungen“ und „„Abholbereit“ war schon verschickt“. Gelesen aus der Bestellung der
    Bestellseite (`Store swOrderDetail`).
- **Reklamation „Transportschaden“** (sendungen.md 7, Benutzer vec-25-1 a, `arbeitsplatz/reklamation`):
  - Versanddienstleister: Karte „Schadensmeldung“ mit „Schadensfrist (Tage)“ (Textfeld, leer = nicht gepflegt → `null`,
    0 = unverzüglich, 0–365) und „Link zum Schadensformular“ (http/https, ≤ 500 Zeichen), je mit Hilfetext und Hinweis.
  - Sendungskarte: Komponente `lv-order-damage-reports` über der Liste, je Schadensfall ein Kasten „Transportschaden –
    Reklamation <complaintNumber>“ (Status: Noch nicht gemeldet = warn, Frist überschritten = err, Gemeldet = ok),
    „Schaden melden bis …“ (`deadline`, unverzüglich bzw. ohne Frist eigener Text), Link zum Schadensformular
    (`claimUrl`), „Kopieren“ (`data.text` in die Zwischenablage, Rückfall über verstecktes Textfeld, sonst Text
    aufklappen), „Daten anzeigen“ und „Als gemeldet markieren“ / „Meldung ändern“ (Dialog: Datum, Aktenzeichen
    1–100 Zeichen, `POST …/damage-report/{id}/reported`), danach „gemeldet am … · Aktenzeichen … · eingetragen von …“.
    Anfragen tragen `Accept-Language` der Administration (Sprache des Datenblocks).
    Fälle derselben Reklamation (`complaintId`) stehen unter **einer** Kopfzeile (Status: überschritten, wenn ein
    offener Fall überschritten ist; gemeldet, wenn alle gemeldet sind; Icon passend: Häkchen, Fehler, Warndreieck),
    darunter je Sendung Frist, Formular, Daten und Meldung. Ohne Frist: `deadline.reason = carrier_unknown` →
    „Versanddienstleister der Sendung unbekannt – Frist und Formular nicht verfügbar“ (ohne Grund in der Antwort: kein
    Versanddienstleister am Fall und im Datenblock gilt als `carrier_unknown`), sonst „Keine Schadensfrist gepflegt“.
  - Sendungen: Chip „Ersatz · <complaintNumber>“ (`color="neutral"`, `regular-undo`; Merkmal, braucht ld-admin-design 1.6.0) bei `complaintId`, Status
    „Transportschaden“ bei `damageReports[]`. Ersatzsendungen zählen nicht zur offenen Menge im Dialog „Sendung von
    Hand anlegen“.
  - Rechte: Schadensfälle sehen mit `ld_vectura.viewer` (+ `order:read`, Privileg `ld_vectura_damage_report:read`),
    melden mit `ld_vectura.editor` (+ `order:update`).
- **Versandart umstellen** (`arbeitsplatz/versandart-umstellen`, Benutzer 06.12.2026): Shopware 6.7 sperrt die
  Versandart in der Bestellbearbeitung und rechnet die Versandkosten nicht neu. Knopf „Versandart umstellen“ in der
  Kopfzeile der Sendungskarte (Komponente `lv-order-shipping-method`, Hilfsfunktionen in `shipping-method.js`).
  - Dialog: neue Versandart (aktive Versandarten, die bisherige mit „(bisher)“) → sofort **Trockenlauf**
    (`dryRun: true`, Vertrag e0e3602, Kern f863dbc) → Vorschau vorher → nachher (Versandart, Abholung ja/nein,
    Versandkosten, Gesamtsumme) mit den Warnungen des Trockenlaufs → „Versandart umstellen“ (echter Aufruf,
    `dryRun: false`) → Ergebnis mit den echten Beträgen. Bestätigen erst, wenn der Trockenlauf zur gewählten Versandart
    fehlerfrei da ist; bei schnellem Umwählen zählt nur die letzte Antwort. Antwortet der Kern auf einen Trockenlauf
    ohne `dryRun: true` (alter Kern), zeigt der Dialog das als Ergebnis (es wurde dann schon umgestellt).
  - Warnungen im Trockenlauf mit eigenen Texten, wo das Ergebnis in der Vergangenheit spricht
    (`manual_shipping_costs`, `shipping_method_blocked`: „würde trotzdem umgestellt“; `warningsPreview.*`).
  - Beschriftung der Beträge: Versandkosten (`shippingTotal`) nach Steuerstatus der Bestellung (B2B: netto),
    Gesamtsumme (`amountTotal`) immer „inkl. MwSt.“ (steuerfrei: „ohne MwSt.“). Eine Summe ohne MwSt. für „nachher“
    liefert die Antwort nicht.
  - `POST …/order/{orderId}/shipping-method` mit `shippingMethodId`, `orderDeliveryId` (Hauptlieferung, sonst die
    erste) und `dryRun`. Warnungen als Banner: `had_shipments`, `pickup_ready_sent`, `manual_shipping_costs` (von Hand gesetzte
    Versandkosten bleiben), `shipping_method_blocked` mit `reason`, `cart_errors` mit den Einzelmeldungen
    (Stufe + Shopwares Text). Fehlercodes `UNCHANGED`, `ORDER_NOT_FOUND`, `DELIVERY_NOT_FOUND`,
    `SHIPPING_METHOD_NOT_FOUND`, `INVALID_INPUT` als Satz.
  - Gesperrt (mit Tooltip) ohne `order:update`, ohne Lieferung und solange in Shopwares Bestellbearbeitung
    Änderungen offen sind (`swOrderDetail.isEditing`). Nach dem Umstellen verwirft die Komponente die veraltete
    Entwurfsversion der Seite, legt eine neue an und lädt die Bestellung (`swOrderDetailOnReloadEntityData`), so wie
    Shopwares „Abbrechen“.
  - Flow Builder: Text `sw-flow.triggers.changed` („Geändert“) für `ld_vectura.pickup.changed`.

---

## 6. Frontend (Storefront) – eigener Bereich

| Stelle | Anzeige | Datenquelle |
|---|---|---|
| Produktseite / Konfigurator | „zzgl. 11,90 € Versand · Zustellung voraussichtlich Di 17.11.“ | Store-API `POST /store-api/ld-vectura/estimate` (Vertrag) |
| Warenkorb / Checkout | Versand, Verpackung, Service aufgeschlüsselt; je Sendung Termin und Positionen; Hinweise | Cart-Extension `lvShipping` |
| Bestellbestätigung / Konto | Sendungen mit Carrier, Nummer, Tracking-Link, Positionen | Store-API `GET /store-api/ld-vectura/order/{id}/shipments` |

Gestaltung über das Storefront-Theme (Bootstrap), nicht über das Admin-Designsystem.

---

## 7. Fahrplan mit Größe

| Schritt | Inhalt | Bereich | Größe |
|---|---|---|---|
| 1 ✅ | Entities Zone, Carrier, Quelle + Admin-Grundgerüst, Rollen, Einrichtungsschritte (v0.2.0, 01.12.2026) | Backend | M |
| 2 ✅ (v0.3.0, 02.12.2026) | Tarif, Format-Staffel, `VecturaCartProcessor` (Modell A), Steuer, Rückfall, Beispielfälle – Startwerte DE 11,90 € + Staffel, AT 17,90 €; Vertrag `docs/contract`. Warenkorb über die Store-API geprüft (DE brutto 14,16 € + Verpackung 8,33 €, AT 21,48 €, Express = Shopware-Preis); Admin-Seite „Kundentarife“ noch ohne Klicktest | Backend + Vertrag | M |
| 2F | Warenkorb-Aufschlüsselung, Schätzung auf der Produktseite | Frontend | S |
| 3 | Quellen-Gruppierung (Mensura/LieferLotse), Zustelltermin, Hinweise; Kalender, Produktionsprofile, Store-API `schedule` (TERMINE.md) | Backend + Vertrag | L |
| 3F | Countdown und Zeitleiste in Konfigurator und Warenkorb | Frontend + Mensura | M |
| 4 | EK-Regeln (Vorlage Comdatek), Schnappschuss, Übersicht/Deckung, Simulator, Comdatek-Import | Backend | L |
| 4N | Neutraler Versand 1: Standardabsender, Schnappschuss `ld_shipping_sender`, neutraler Lieferschein, Kundenlieferschein (4) | Backend + Vertrag Partnerportal | M |
| 5 | Sendungen, Comdatek-XML, Tracking in `order_delivery`, Flow-Event + Mailvorlage; Terminverlauf `confirm/hold/resume/reschedule` | Backend | L |
| 5F | Sendungen im Kundenkonto | Frontend | S |
| 5N | Neutraler Versand 2: Paketscheine GLS/UPS/DPD mit Absender (Carrier-APIs) | Backend | L |
| 6 | Postfach-Auswertung mit Prüfliste | Backend | L |
| 7 | Logistikpauschale: Vorschlag, Bestätigung, Mensura-Event | Backend + Mensura | M |

**Abhängigkeiten außerhalb von Vectura:** Mensura `MensuraPriceCalculatedEvent` (für 7) und Material-Gruppen-Schlüssel;
LieferLotse unverändert nutzbar (Inbox-Event, `ld_delivery_date`, `SupplierResolver`); für 4N/5N liest LieferLotse den
Absender und den Kundenlieferschein aus `order.customFields` (kleine Ergänzung dort), das Partnerportal schreibt die
Kundenangaben (KONZEPT 7.1).

**Übergang bis Schritt 2 (ohne Plugin):** Shopware-Versandart „Standard DE“ 11,90 € / „Standard AT“ 17,90 € über
Länder-Regeln; Verpackung vorerst nicht automatisch.
