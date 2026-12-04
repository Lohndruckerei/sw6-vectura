# Vertrag Logistik-Vorschläge (Vectura → Mensura)

**Stand 04.12.2026, apiVersion 1, Entwurf zur Prüfung durch Mensura.** Fachliche Grundlage:
[../LOGISTIKPAUSCHALE.md](../LOGISTIKPAUSCHALE.md) §3–§6 und die Entscheidungen LP-1 bis LP-10. Antwortformat nach Mensura
`docs/INTEGRATION.md` §7.2 und `src/Resources/app/administration/src/module/ld-mensura/service/vectura-suggestions.example.json`.

Vectura meldet je Verursacher die Ist-Kosten der Lieferanten (Versand und Service), die unsichtbaren Logistikerlöse aus
Mensura, die Deckung und einen Vorschlag. **Vectura ändert nie etwas von selbst** (LP-8 b): weder Mensura-Regeln noch
eigene Tarife. Mensura übernimmt Vorschläge nur per Klick.

## 1. Route

`GET /api/_action/ld-vectura/logistics/suggestions?from=YYYY-MM-DD&to=YYYY-MM-DD`

| Punkt | Regel |
|---|---|
| Recht | `ld_vectura.cost` (Zusatzrecht „Einkaufskosten“). Ohne Recht **403** (Shopware-Fehler `FRAMEWORK__MISSING_PRIVILEGE_ERROR`). Ohne Vectura gibt es die Route nicht (**404**). |
| Zeitraum | `from` und `to` jeweils einschließlich, Datum der Bestellung (`order.orderDate`) bzw. bei importierten Startdaten das Auftragsdatum. Vorgabe **rollierend 3 Monate** (LP-4): `to` = heute (Zeitzone Europe/Berlin), `from` = `to` − 3 Monate + 1 Tag. Fehlt nur einer der Werte, wird der andere so ergänzt. |
| Fehler | **400** `LD_VECTURA__LOGISTICS_INVALID_PERIOD`, wenn ein Datum ungültig ist, `from` nach `to` liegt oder der Zeitraum länger als 24 Monate ist. |
| Antwort | immer JSON nach Abschnitt 2, auch ohne Daten (`suggestions: []`). |
| Store-API | nie. Kosten und Deckung verlassen die Admin-API nicht. |

## 2. Antwort

Form wie im Mensura-Beispiel. Felder, die dort nicht vorkommen, sind als **Ergänzung** markiert; Mensura darf sie
ignorieren. Felder kommen nur dazu, bestehende ändern ihre Bedeutung nie; bei einem Bruch steigt `apiVersion`.

```json
{
  "apiVersion": 1,
  "period": { "from": "2026-09-05", "to": "2026-12-04" },
  "previousPeriod": { "from": "2026-06-06", "to": "2026-09-04" },
  "generatedAt": "2026-12-04T09:30:00+01:00",
  "targetMargin": 25,
  "corridor": { "min": 1.2, "max": 1.3 },
  "expressDeliveryKeys": ["at-0", "at-05", "at-1", "at-2", "express"],
  "summary": { "costs": 100.0, "revenue": 90.0, "coverage": 0.9, "actualCostShare": 0.82, "cases": 40,
               "unassignedCosts": 3.0, "unassignedRevenue": 0.0, "otherCosts": 1.0 },
  "suggestions": [
    {
      "id": "hartschaum-5mm-bulky",
      "cause": {
        "materialKeys": ["hartschaum-5mm"], "calculationKey": "hartschaum-5-10", "deliveryKey": null,
        "lengthFrom": 1200, "lengthTo": null, "thresholdBasis": null, "thresholdFrom": null
      },
      "costType": "bulky",
      "costs": 40.0, "revenue": 30.0, "coverage": 0.75, "targetCoverage": 1.25, "cases": 12,
      "proposal": { "form": "per_sqm", "value": 10.0, "rampFrom": 1000, "rampTo": 1400, "thresholdBasis": null,
                    "thresholdFrom": null, "thresholdTo": null, "minimumAmount": null, "minimumScope": null },
      "current": { "form": "per_sqm", "value": 9.5 },
      "stable": true,
      "warnings": [],
      "corridorStatus": "below",
      "previousCoverage": 0.8,
      "actualCostShare": 1.0,
      "basis": { "sqm": 5.0, "positions": 12, "orders": 12 }
    }
  ]
}
```

(Zahlen künstlich, nur zur Form.)

### 2.1 Kopf

| Feld | Bedeutung |
|---|---|
| `apiVersion` | 1 |
| `period` | ausgewerteter Zeitraum (nach Vorgaben ergänzt) |
| `previousPeriod` | **Ergänzung.** Vorzeitraum gleicher Länge in Tagen direkt davor, für die Hysterese (2.4) |
| `generatedAt` | Zeitpunkt der Berechnung, ISO 8601 |
| `targetMargin` | Zielmarge in Prozent (Vorgabe 25, Konfiguration `LdVectura.config.logisticsTargetMargin`) |
| `corridor` | **Ergänzung.** Deckungskorridor, Vorgabe 1,20–1,30 (`logisticsCorridorMin`/`Max` in Prozent Marge: 20/30) |
| `expressDeliveryKeys` | **Ergänzung.** Lieferzeit-Schlüssel, die als Express zählen (Abschnitt 4) |
| `summary` | **Ergänzung.** Summe über alle Verursacher: `costs`, `revenue`, `coverage`, `actualCostShare`, `cases` (Aufträge); dazu `unassignedCosts` und `unassignedRevenue` (ohne Verursacher, z. B. Express-Regel an einer Lieferzeit außerhalb von `expressDeliveryKeys`) und `otherCosts` (Kostenart `other`) |

### 2.2 Vorschlag

| Feld | Bedeutung |
|---|---|
| `id` | stabil über Zeiträume: `<materialKey>-<costType>` (z. B. `hartschaum-5mm-bulky`, `hartschaum-5mm-multi-source`), Express `express-<deliveryKey>`. Nur `a-z0-9-`. Je Material und Kostenart höchstens ein Vorschlag |
| `cause.materialKeys` | Material-Schlüssel (`ld_mensura_material.technicalName`, Payload `ldMensura.material.key`), ohne Präfix. Express: `[]` |
| `cause.calculationKey` | Kalkulation (`ld_mensura_calculation.technicalName`, Payload `ldMensura.calculation`), sonst `null` |
| `cause.deliveryKey` | Lieferzeit (`technicalName` des Optionswerts, Payload `ldMensura.delivery`), nur bei `express` |
| `cause.optionKey` | für andere Optionen; in apiVersion 1 nicht belegt (Feld fehlt) |
| `cause.lengthFrom`/`lengthTo` | nur bei `bulky`: immer `1200` / `null` (alle Längen ab 1.200 mm zusammen; eine Mensura-Regel kennt keinen Längenbereich, die Länge wirkt über die Rampe) |
| `cause.thresholdBasis`/`thresholdFrom` | Mengenschwelle, nur bei `quantity`: `total_area` (abgerechnete Fläche der Position, wie Mensura `LogisticsRuleDefinition::THRESHOLD_BASES`) ab Wert |
| `costType` | `base`, `quantity`, `bulky`, `express`, `multi_source` (Kostenart, Abschnitt 3). `other` und Ausland erscheinen nur in `summary` |
| `costs` | Ist-Kosten der Lieferanten netto (EUR), nach Rang (3.2), Ausreißer gekappt (2.4) |
| `revenue` | **nur Logistikanteil**: Summe der Mensura-Logistikzeilen gleicher Kostenart (`ld_mensura_order_line_item_logistics.lines[].amount`) an Positionen dieses Verursachers. Zugeordnet wird über die **Position** (Payload `ldMensura.material.key`, `calculation`, `delivery`), nicht über die Schlüssel der Zeile: Eine Zeile einer Regel an der Kalkulation (nur `calculationKey`, kein `materialKey`) zählt für das Material der Position. Bei `express` gilt `deliveryKey` der Zeile, sonst der Position. Versandpauschale, Verpackungszuschlag, Überlänge und Produktionszeit-Aufschlag (`productionTimeSale`) zählen nicht (getrennte Rechnung) |
| `coverage` | `revenue / costs`, 2 Nachkommastellen; `costs = 0` → `null` |
| `targetCoverage` | `1 + targetMargin / 100` |
| `cases` | Anzahl Aufträge (Bestellungen bzw. importierte Aufträge) mit Positionen dieses Verursachers im Zeitraum, auch ohne Kosten (Datenmenge) |
| `proposal` | Vorschlag (2.3); `null`, wenn es keine Bezugsgröße gibt (z. B. Fläche 0) |
| `current` | zuletzt in Mensura-Schnappschüssen des Zeitraums gesehene Regel des Verursachers `{ form, value }` (Zeile gleicher Kostenart an einer seiner Positionen, auch eine Regel an der Kalkulation), sonst `null` |
| `stable` | Hysterese erfüllt (2.4). Nur stabile Vorschläge darf Mensura übernehmen |
| `warnings` | feste Codes: `few_cases`, `step_limit_exceeded`, `outliers_capped`, `unmapped_key`; **Ergänzung** `estimated_costs` (unter 50 % Ist-Kosten) |
| `corridorStatus` | **Ergänzung.** `below`, `within`, `above` (Deckung zum Korridor). LP-8 b: Gruppen `below` werden gemeldet, auch wenn der Vorschlag nicht stabil ist |
| `previousCoverage` | **Ergänzung.** Deckung im Vorzeitraum, `null` ohne Daten |
| `actualCostShare` | **Ergänzung.** Anteil Ist-Kosten (Rang 1–3) an `costs`, 0–1 („82 % Ist, 18 % geschätzt“) |
| `basis` | **Ergänzung.** Bezugsgrößen: `sqm` (wirksame Fläche: Fläche × Faktor der Rampe bzw. Mengenschwelle wie in Mensura, 2.3), `positions`, `orders` |

### 2.3 Form und Wert

| Kostenart | Form | Wert | Rampe / Schwelle |
|---|---|---|---|
| `base` | `per_sqm` | `costs × targetCoverage ÷ sqm` | – |
| `quantity` | `per_sqm` | dito | `thresholdBasis: total_area`, Rampe `thresholdFrom` 10 → `thresholdTo` 15 m² je Position (immer beide; Mensura kennt keine harte Stufe) |
| `bulky` | `per_sqm` | dito | ein Vorschlag je Material für alle Längen ab 1.200 mm, Rampe 1.000 → 1.400 mm (`rampFrom`/`rampTo`) |
| `express` | `per_position` (LP-3) | `costs × targetCoverage ÷ positions` | `minimumAmount: null` (Mindestbeträge entfallen, LOGISTIKPAUSCHALE §7 Frage 7) |
| `multi_source` | `per_position` | dito | – |

Die Fläche als Bezugsgröße (`sqm` in `basis`) ist die **wirksame** Fläche, so wie Mensura die Regel anwendet: bei
`bulky` Fläche × Rampenfaktor (0 bis 1.000 mm, linear bis 1 bei 1.400 mm), bei `quantity` Fläche × Schwellenfaktor
(0 bis 10 m², linear bis 1 bei 15 m²), jeweils mit der abgerechneten Fläche (`area.billed`). So bringt der Vorschlag nach
Übernahme `costs × targetCoverage` ein (Mensura `Service/Calculation/Logistics::line`).

Werte auf Cent gerundet. `percent` liefert Vectura in apiVersion 1 nicht; Mensura kann bei Übernahme selbst umrechnen.

### 2.4 Warnungen und Hysterese

- `few_cases`: weniger als 10 Aufträge.
- `outliers_capped`: Kosten je Auftrag über dem 95. Perzentil des Verursachers wurden auf den Perzentilwert gekappt
  (ab 20 Aufträgen; LOGISTIKPAUSCHALE 3.5).
- `step_limit_exceeded`: `|proposal.value − current.value|` größer als 1,00 €/m² (`per_sqm`) bzw. 2 Prozentpunkte
  (`percent`). Für `per_position` gibt es keine Grenze, Mensura prüft selbst. Ohne `current` keine Prüfung (Startvorschlag,
  3.4 Nr. 6).
- `unmapped_key`: Ist Mensura installiert und kennt einen der Schlüssel nicht (Material, Kalkulation, Lieferzeit), wird
  gewarnt; der Vorschlag bleibt in der Liste.
- `estimated_costs`: weniger als 50 % der Kosten sind Ist-Kosten.
- **`stable`** (3.4 Nr. 6): Die Deckung liegt im Zeitraum **und** im Vorzeitraum außerhalb des Korridors, beide Male auf
  derselben Seite. Liegt sie im Korridor oder fehlt der Vorzeitraum, ist `stable: false`.

## 3. Kosten und Zuordnung zum Verursacher

### 3.1 Kostenarten

Grundlage ist `ld_vectura_shipping_cost` (Abschnitt 5). Eine Kostenposition hat eine Kostenart; Beträge, die als Summe
kommen (z. B. Comdatek „Zusatzkosten“), zerlegt Vectura nach Lieferantenregel (LOGISTIKPAUSCHALE 3.1):

1. `express` = Service-Preis des Lieferanten für die gewählte Produktionszeit (höchstens der Betrag);
2. `base` = Paketpreis (z. B. Comdatek 5,90 €) vom Rest;
3. Rest: bei einer Position ab 1.200 mm längster Seite `bulky`, sonst `quantity`.

`multi_source` = Kosten der zweiten und weiteren Sendung derselben Bestellung. `other` = alles, was keiner Regel folgt.

### 3.2 Rang (je Bestellung und Kostenart gilt der höchste Rang)

| Herkunft (`origin`) | Rang |
|---|---|
| `invoice` Workflow-Rechnungsabgleich | 1 (endgültig) |
| `supplier_file` Lieferanten-Datei / Portal / Import | 2 |
| `shipment_mail` Versandmail | 3 |
| `estimate` Vectura-Schätzung | 4 |

### 3.3 Zuordnung zur Position

Je Bestellung werden die Kosten auf die Positionen mit Mensura-Payload verteilt:
- `base`, `quantity`: nach abgerechneter Fläche (`ldMensura.area.billed`, ohne Wert `area.total`, wie Mensura bei `per_sqm` und `total_area`); ohne Fläche gleichmäßig.
- `bulky`: nur die Position mit der längsten Seite (`ldMensura.longestSide`), zum Vorschlag `<materialKey>-bulky` ihres Materials.
- `express`: gleichmäßig auf die Positionen, deren `ldMensura.delivery` in `expressDeliveryKeys` steht.
- `multi_source`: auf die Positionen der zweiten und weiteren Sendung.

Positionen ohne Mensura-Payload zählen nicht; ihr Anteil geht in `summary` als nicht zugeordnet ein.

## 4. Express (entschieden)

**Entschieden (Benutzer, 04.12.2026):** Als Express zählen `at-0`, `at-05`, `at-1`, `at-2` und `express`.

| Schlüssel | Arbeitstage | Kalkulationen (Stand LD-DEV, 04.12.2026) |
|---|---:|---|
| `at-0` | 0 | Etiketten (Bogen), Folien, Poster, Rollup |
| `at-05` | 0,5 | `folie-druck-muster` |
| `at-1`, `at-2` | 1, 2 | interne Kalkulationen |
| `express` | 3 | alle `cd-*` und `folie`: Comdatek-Service „Eilproduktion (3 AT)“, den Comdatek berechnet (LP-3) |

`at-3` und langsamer sowie `standard` zählen nicht. Konfiguration `LdVectura.config.logisticsExpressKeys` (Liste),
Vorgabe `at-0, at-05, at-1, at-2, express`. Die Antwort meldet die aktive Liste in `expressDeliveryKeys`. Express-Kosten
eines Auftrags ohne Position mit Express-Lieferzeit stehen in `summary.unassignedCosts`, Erlöse einer Express-Regel an
einer anderen Lieferzeit in `summary.unassignedRevenue`.

## 5. Kosten-Tabelle und Erfassung

`ld_vectura_shipping_cost` (nur Admin-API und DAL, Recht `ld_vectura.cost`, nie Store-API):

| Feld | Bedeutung |
|---|---|
| `orderId` | Bestellung, ohne Fremdschlüssel; `null` bei importierten Altaufträgen |
| `externalReference` | Auftrag beim Lieferanten (z. B. `com-123456`), Idempotenz zusammen mit `origin` und `costType` |
| `shipmentId` | Vectura-Sendung, optional |
| `supplierKey` / `sourceKey` | Lieferant (LieferLotse-ID) bzw. Versandquelle, ohne Fremdschlüssel |
| `costType` | Abschnitt 3.1 (`base`, `quantity`, `bulky`, `express`, `multi_source`, `other`) |
| `amount` | netto EUR |
| `origin`, `rank` | Abschnitt 3.2 (Spalte `cost_rank`) |
| `orderDate` | Datum für die Zeitraum-Auswahl |
| `cause` | JSON, nur bei Altaufträgen ohne Bestellung: `{ materialKey, calculationKey, deliveryKey, longestSide, sqm, positions }` |
| `document` | Beleg (Dateiname, Rechnungsnummer), Freitext |

Schreiben: `Lohndruckerei\Vectura\Service\Logistics\ShippingCostService::record(array $input, Context $context)`
(öffentlicher Dienst für Ordo/Workflow, Rang 1). Ein Eintrag ersetzt für dieselbe Bestellung und Kostenart Werte
niedrigeren Rangs in der Auswertung; gespeichert bleiben alle (Verlauf). Eine Admin-API zum Schreiben
(`POST /api/_action/ld-vectura/cost`) folgt mit Schritt 5 (Workflow), ist nicht Teil dieses Vertrags.

**Startdaten:** Befehl `ld-vectura:shipping-cost:import <csv> --mapping=<json>` liest die CSV von
`docs/werkzeuge/comdatek-auswertung.js` (Herkunft `supplier_file`, Rang 2). Die Datei liegt **außerhalb des Repos**
(F3 a: echte Kosten und Lieferantendaten nie ins Repo, auch nicht als Fixture). Die Zuordnung Comdatek-Material →
Material-Schlüssel und Comdatek-Service → Lieferzeit-Schlüssel steht in der Mapping-Datei, ebenfalls lokal.

## 6. Was Mensura prüft

1. Antwortform gegen INTEGRATION §7.2 und die Ergänzungen (2.1, 2.2).
2. Formen und Werte (2.3): `bulky` ein Vorschlag je Material mit Rampe 1.000 → 1.400, `quantity` mit `total_area` 10 → 15, `express` als `per_position`.
3. Lesen der Erlöse aus `ld_mensura_order_line_item_logistics` (Kostenart der Zeile, Zuordnung über die Position wie 2.2 `revenue`; bei `express` `deliveryKey` der Zeile; nur `lines[].amount`).
4. Express-Schlüssel (Abschnitt 4, vom Benutzer entschieden): Mensura legt Express-Regeln an genau diesen Lieferzeiten an.
