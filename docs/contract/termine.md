# Vertrag Termine: Dienst `ScheduleProvider` und Store-API `schedule` (Vectura ↔ Partnerportal, Mensura, Storefront)

**Gültig ab v0.19.0**, freigegeben vom Benutzer am 08.12.2026; von Mensura („passt“) und Partnerportal gegengelesen, beider Hinweise
eingearbeitet. Grundlagen: [../TERMINE.md](../TERMINE.md) (Abschnitte 3, 4, 7 und die
Entscheidungen in Abschnitt 8, vec-33-1 b) und Mensura INTEGRATION.md §9 (Annahmeschluss, Arbeitstage).
Gegenlesen: Partnerportal (Stufe 3e, Liefertermin rückwärts), Mensura (Schritt 3F, Termine im Konfigurator).

## 1. Zweck und Kopplung

Vectura rechnet, **wann eine Position frühestens ankommt** (vorwärts, ab jetzt) und **bis wann Bestellung und
Druckdaten da sein müssen, damit sie zu einem Wunschtag ankommt** (rückwärts, ab Wunschtag). Termine rechnet nur der
Server. Andere Plugins rechnen nicht selbst mit Vecturas Kalendern oder Profilen.

| Zugang | Für wen | Abschnitt |
|---|---|---|
| PHP-Dienst `Lohndruckerei\Vectura\Service\Schedule\ScheduleProvider`, `public="true"` | Partnerportal, Mensura | 4 |
| Store-API `POST /store-api/ld-vectura/schedule` | Storefront-Theme (Countdown, Kacheln), Portal-JS | 5 |
| Admin-API `POST /api/_action/ld-vectura/schedule` (Simulator) und die Entities zum Lesen | Vecturas Administration | 6 |

- **Lose Kopplung:** Aufrufer hängen den Dienst mit `on-invalid="null"` ein bzw. prüfen
  `container->has(…ScheduleProvider)`. Ohne Vectura gibt es keine Termine (Portal: Bereich `deliverydate` bleibt aus;
  Mensura: eigener Rückfall wie bisher). Dienst-ID und `public="true"` bleiben stabil.
- Der Dienst schreibt nichts, löst keine Ereignisse aus und prüft keine Rechte (das tut der Aufrufer).
- Preise kommen hier nie vor (der Aufschlag je Produktionszeit bleibt bei Mensura), Einkaufsdaten ohnehin nicht.
- **Folgt (nicht Teil dieses Vertrags):** eigene Versandpauschale je Position bzw. je Termin (TERMINE.md 8, Frage 4).
  Das betrifft die Tarife und `lvShipping`; eigener Schritt mit Rückfrage. Termine im Warenkorb (`lvShipping`) und an
  der Bestellung (`ld_vectura_schedule`, `confirm/hold/resume/reschedule`) folgen mit 3F bzw. Schritt 5.

## 2. Rechenregel (verbindlich)

**Zeitzone** Europe/Berlin. Datumsangaben `YYYY-MM-DD` (Ortsdatum), Zeitpunkte ISO 8601 mit Versatz
(`2026-12-07T11:00:00+01:00`).

**Kalender der Quelle.** Jede Versandquelle hat einen Kalender (Abschnitt 3). Arbeitstag = Wochentag in `workingDays`
und kein Feiertag bzw. Schließtag. Derselbe Kalender gilt für Produktion **und** Laufzeit: Feiertage zählen nur am
Produktionsort, Samstag ist weder Produktions- noch Zustelltag (TERMINE.md 8, Fragen 3 und 6). Feiertage am Zielort
kommen später; dann ändern sich nur Daten, nicht die Felder.
Ohne Kalender an der Quelle gilt Mensuras `LdMensura.config.workingDays` und `holidays`, ohne Mensura Mo–Fr ohne
Feiertage. Leseregeln wie Mensura INTEGRATION.md §9: `workingDays` als Liste von Ints oder Strings (`["1","2"]`),
unbekannte Werte werden ignoriert, leere Liste = Mo–Fr; `holidays` Text mit einem `YYYY-MM-DD` je Zeile;
`orderCutoff` `HH:MM`, ungültig = 11:30.

**Annahmeschluss** (`cutoff`, `HH:MM`) des Profils, sonst der Quelle (`ld_vectura_source.cutoff`), sonst
`LdMensura.config.orderCutoff`, sonst 11:30. Er gilt für Bestellung **und** vollständige Druckdaten (Frage 1).
Eingang bis einschließlich `HH:MM:00` eines Arbeitstags zählt für diesen Tag.

**Vorwärts** (Bezugszeit `t`, Vorgabe jetzt):

```
Produktionsstart = Tag von t, wenn Arbeitstag und t ≤ Annahmeschluss an diesem Tag, sonst nächster Arbeitstag
Frist            = Produktionsstart um Annahmeschluss  (orderDeadline = artworkDeadline)
Versandtag       = Produktionsstart + Produktionstage Arbeitstage; Profil 0,5 AT: Versand am Starttag
Zustellung       = Versandtag + Laufzeit {min, max} der Quelle für die Zone, in Arbeitstagen
```

**Rückwärts** (Wunschtag `W` = Zustell- bzw. Montagetag):

```
W muss ein Arbeitstag sein (sonst reason no_delivery_day bzw. holiday)
Versandtag       = W − Laufzeit max Arbeitstage      (sicher: kommt auch bei der längsten Laufzeit bis W an)
Produktionsstart = Versandtag − Produktionstage Arbeitstage; 0,5 AT: Starttag = Versandtag
Frist            = Produktionsstart um Annahmeschluss
reachable        = t ≤ Frist
```

Bei `min < max` kann die Ware vor `W` ankommen; geliefert wird „bis `W`“.

**Positionen getrennt** (Frage 4): Jede Position hat ihren eigenen Termin. Es gibt keine gemeinsame Sendung zum spätesten
Termin. `order` ist nur Gesamtinfo: der späteste Termin aller Positionen.

**Beispiele** (Sollwerte, als Unit-Tests): Quelle intern, Kalender Bayern, Laufzeit DE `{1, 1}`, Mo = 07.12.2026.

| Fall | Ergebnis |
|---|---|
| vorwärts 0,5 AT (11:00), `t` Mo 10:20 | Frist Mo 11:00 (Countdown 40 min), Start Mo, Versand Mo, Zustellung Di 08.12. |
| vorwärts 0,5 AT, `t` Mo 11:05 | Frist Di 11:00, Start Di, Versand Di, Zustellung Mi 09.12. |
| vorwärts 1 AT (11:30), `t` Mo 11:05 | Frist Mo 11:30, Start Mo, Versand Di, Zustellung Mi |
| vorwärts 5 AT, `t` Mo 09:00 | Versand Mo 14.12., Zustellung Di 15.12. |
| vorwärts 1 AT, `t` Fr 18.12. 12:00 | Start Mo 21.12., Versand Di 22.12., Zustellung Mi 23.12. |
| vorwärts 2 AT, `t` Mi 23.12. 09:00 | Versand Mo 28.12. (24.12. ist Arbeitstag, 25./26.12. Feiertag), Zustellung Di 29.12. |
| rückwärts 2 AT, `W` Fr 11.12., `t` Mo 10:00 | Versand Do 10.12., Start Di 08.12., Frist Di 11:30, `reachable` |
| rückwärts 0,5 AT, `W` Di 08.12., `t` Mo 11:05 | Versand Mo, Frist Mo 11:00 → `reachable: false`, `too_late` |
| rückwärts, `W` Sa 12.12. | `reachable: false`, `no_delivery_day` |
| rückwärts, `W` Fr 25.12. | `reachable: false`, `holiday` |

## 3. Datenmodell (lesbar über die Admin-API, nicht in der Store-API)

| Entity | Felder |
|---|---|
| `ld_vectura_calendar` | `name`, `region` (`DE`, `DE-BY`, `DE-NW` oder leer: gesetzliche Feiertage werden für jedes Jahr gerechnet, auch die beweglichen), `workingDays` (ISO 1–7, Vorgabe `[1,2,3,4,5]`), `holidays` (zusätzliche freie Tage, `[{ "date": "2026-12-24", "name": "Betriebsruhe" }]`), `notes` |
| `ld_vectura_source` (+) | `calendarId` (Kalender der Quelle, leer = Mensura-Rückfall), `productionProfiles` |
| `ld_vectura_production_profile` | `sourceId`, `key` (`0.5`, `1` … `10`, je Quelle eindeutig), `name` (Anzeige, z. B. „1 Arbeitstag“), `productionDays` (0,5 oder ganze Zahl 1–30), `cutoff` (`HH:MM`, leer = Quelle), `dispatchCutoff` (Versandschluss `HH:MM`, nur Info), `serviceCode` (Lieferanten-Service, z. B. Comdatek `24h`), `deliveryKeys` (Mensura-Werte vom Typ `delivery`, die zu diesem Profil gehören), `limits` (vorbereitet, noch nicht ausgewertet), `position`, `active` |

`DE-BY` enthält die landesweiten Feiertage Bayerns. Mariä Himmelfahrt (15.08.) und das Augsburger Friedensfest
gelten nur in einem Teil der Gemeinden (z. B. nicht in Nürnberg) und gehören bei Bedarf in `holidays`.

Startwerte (Beispiele, im Admin änderbar): Laufzeit (`transitDays` der Quelle) Deutschland 1 Werktag, Österreich 3 Werktage
(vec-34-1 b) an beiden Startquellen. Kalender „Bayern (Nürnberg)“ `DE-BY` → Quelle „Interne Produktion“;
Kalender „Nordrhein-Westfalen“ `DE-NW` → neue Quelle „Comdatek“ (Lieferant, mit dem LieferLotse-Lieferanten verknüpft,
falls vorhanden). Profile intern 0,5 (Annahmeschluss 11:00)/1/2/3/4/5/6/8/10 AT, Comdatek 1/2/3/4/5/6/8 AT (Service
24h/48h/Eil/Standard bei 1/2/3/5 AT), ohne Grenzen. `deliveryKeys` der Startwerte = technicalNames der Mensura-Werte auf
LD-DEV (Stand 08.12.2026):

| Profil | `deliveryKeys` |
|---|---|
| 0,5 AT (nur intern) | `at-05`, `at-0` (Same-Day, kein eigenes Profil) |
| 1 / 2 AT | `at-1` / `at-2` |
| 3 AT | `at-3`, `express` (Mensura-Demokatalog) |
| 4 AT | `at-4` |
| 5 AT | `at-5`, `standard` (Mensura-Demokatalog) |
| 6 / 8 AT | `at-6` / `at-8` |
| 10 AT (nur intern) | keiner |

`at-7` hat kein Profil: Eine Mensura-Position mit `at-7` bekommt `selectedKey: null` und alle Profile der Quelle
(4.1). Die 4/6/8-AT-Profile und die Zusatzwerte ergänzt eine eigene Migration nur dort, wo Schlüssel und
Produktionstage noch den Startwerten entsprechen; vom Benutzer geänderte Profile bleiben unberührt. Im Admin anpassen,
wenn Mensura Werte umbenennt.

## 4. PHP-Dienst `ScheduleProvider`

```php
public function forward(array $input, SalesChannelContext|Context $context): array
public function backward(array $input, SalesChannelContext|Context $context): array
```

Wirft keine Ausnahmen für fachliche Fälle; Fehler stehen in `reason`. Ungültige Eingaben → Antwort mit
`reason: "invalid_input"`, `invalidFields` (z. B. `desiredDate`, `countryIso`, `sourceId` unbekannt, `positions.3`,
`positions.lineItemId` ohne `SalesChannelContext`) und leeren `positions`. Alle Schlüssel aus 4.2 sind immer da
(leer = `null` bzw. `[]`).

### 4.1 Eingabe

```json
{
  "desiredDate": "2026-12-18",
  "countryIso": "DE",
  "zipcode": "90427",
  "positions": [
    { "lineItemId": "…" },
    { "id": "frei-1", "productId": "…", "configuration": { "materialId": "…", "deliveryValue": "1-at" }, "quantity": 10 },
    { "id": "frei-2", "sourceId": "…", "deliveryKey": "2" }
  ],
  "sourceId": null,
  "at": null
}
```

| Feld | Bedeutung |
|---|---|
| `desiredDate` | nur `backward`, Pflicht: Wunsch- bzw. Montagetag |
| `countryIso`, `zipcode` | Lieferland ISO-2 und PLZ → Zone (Regeln wie beim Versand). Fehlen beide: Lieferadresse des `SalesChannelContext`, sonst kein Zielort (Zustellung `null`, `no_zone`) |
| `positions` | `lineItemId` = Position aus dem Warenkorb des `SalesChannelContext` (nur mit `SalesChannelContext`); sonst eine Auswahl mit frei gewähltem `id` |
| `positions[].configuration` | Mensura-Konfiguration: `materialId` bestimmt die Quelle (Standard-Lieferant laut LieferLotse), `deliveryValue` die gewählte Produktionszeit |
| `positions[].sourceId`, `deliveryKey` | Quelle bzw. Produktionszeit ausdrücklich (gehen vor `configuration`) |
| `sourceId` | nur ohne `positions`: alle Produktionszeiten einer Quelle (Produktseite); ohne beides gilt die Standardquelle |
| `at` | Bezugszeit statt jetzt (ISO). Nur PHP-Dienst und Admin-API, **nicht** Store-API |

**Quelle einer Position:** `sourceId` → Quelle des Standard-Lieferanten des Materials (LieferLotse
`MaterialSupplierProvider`, Lieferant „intern“ = Standardquelle) → Standardquelle.
**Gewählte Produktionszeit:** `deliveryKey` bzw. Mensura `deliveryValue` (Payload `ldMensura.delivery`) wird nur
**exakt** mit den `deliveryKeys` eines Profils abgeglichen, nie über `key`, die Anzeige oder ein Namensmuster (Mensura
kann Werte umbenennen). Ohne Treffer ist `selectedKey: null`; die Profile kommen trotzdem alle.

**Position ohne Produktion** (Handelsware, Zubehör): `reason: "not_scheduled"` auf Positionsebene, `reachable: null`,
`source`, `carrier`, `deliveryDate` `null`, `profiles: []`. Vectura erkennt sie so:
- Warenkorb (`lineItemId`): Position ist kein Produkt (`type` ≠ `product`, z. B. Verpackungszuschlag, Rabatt), **oder**
- sie hat keine Mensura-Daten (Warenkorb: kein Payload `ldMensura`; Auswahl: keine `configuration`), **und** keine
  ausdrückliche `sourceId`, **und** ihr `deliveryKey` passt zu keinem `deliveryKeys` der Quelle (oder fehlt).

Solche Positionen zählen weder für `reachable`, `reason`, `earliestDeliveryDate` und `order` gesamt noch für
`closedDays`. Sind alle Positionen `not_scheduled`, ist gesamt `reachable: true`, `reason: null`, `order.deliveryDate: null`.

### 4.2 Ausgabe

```json
{
  "schema": 1,
  "direction": "backward",
  "serverNow": "2026-12-07T10:20:00+01:00",
  "reference": "2026-12-07T10:20:00+01:00",
  "timezone": "Europe/Berlin",
  "deadline": "2026-12-07T11:00:00+01:00",
  "desiredDate": "2026-12-18",
  "zone": { "id": "…", "name": "Deutschland" },
  "reachable": true,
  "reason": null,
  "earliestDeliveryDate": "2026-12-08",
  "positions": [
    {
      "key": "…", "lineItemId": "…", "productId": "…",
      "source": { "id": "…", "name": "Interne Produktion", "type": "internal" },
      "shippingMethodId": "…",
      "carrier": { "code": "gls", "name": "GLS" },
      "selectedKey": "1",
      "deliveryDate": "2026-12-18",
      "earliestDeliveryDate": "2026-12-08",
      "reachable": true,
      "reason": null,
      "profiles": [
        {
          "key": "1", "label": "1 Arbeitstag", "productionDays": 1, "cutoff": "11:30", "dispatchCutoff": null,
          "orderDeadline": "2026-12-16T11:30:00+01:00", "artworkDeadline": "2026-12-16T11:30:00+01:00",
          "startsToday": false, "productionStart": "2026-12-16", "shipDate": "2026-12-17",
          "delivery": { "earliest": "2026-12-18", "latest": "2026-12-18" },
          "reachable": true, "reason": null
        }
      ]
    }
  ],
  "order": { "deliveryDate": "2026-12-18" },
  "closedDays": [ { "date": "2026-12-12", "reason": "weekend", "name": null }, { "date": "2026-12-25", "reason": "holiday", "name": "1. Weihnachtstag" } ]
}
```

| Feld | Bedeutung |
|---|---|
| `serverNow` | Uhrzeit des Servers. Das JS zählt gegen diesen Wert herunter, nicht gegen die Uhr des Kunden |
| `reference` | Bezugszeit der Rechnung (= `serverNow`, außer mit `at`) |
| `deadline` | frühester Zeitpunkt, an dem sich eine Frist dieser Antwort ändert (kleinste noch offene `orderDeadline`); dann neu laden. `null`, wenn keine offen ist |
| `positions[].key` | `lineItemId`, sonst `id`, sonst `productId`; ohne `positions` `"source"` |
| `shippingMethodId` | angenommene Versandart: die des Kontexts, sonst `null` |
| `carrier` | angenommener Carrier: erster aktiver Carrier der Quelle, sonst `null` |
| `selectedKey` | gewählte Produktionszeit der Position oder `null` |
| `deliveryDate` | vorwärts: `delivery.latest` des gewählten Profils; rückwärts: `desiredDate`, wenn das gewählte Profil `reachable` ist; sonst `null` |
| `earliestDeliveryDate` | frühester sicherer Liefertag (kleinstes `delivery.latest` vorwärts über alle Profile); gesamt: der späteste der Positionen (ohne `not_scheduled`) |
| `profiles[]` | aktive Profile der Quelle, nach `position` bzw. Produktionstagen. Vorwärts ist `reachable` immer `true` (Gründe wie `no_transit` stehen trotzdem in `reason`) |
| `startsToday` | `false` = der Annahmeschluss heute ist vorbei bzw. heute ist kein Arbeitstag; das Frontend zeigt „ab jetzt zählt `productionStart`“ |
| `delivery` | `{earliest, latest}`; `null` ohne Zone bzw. ohne Laufzeit für die Zone |
| `reachable` (gesamt / Position) | Position: gewähltes Profil erreichbar, ohne Auswahl irgendein Profil; `null` bei `not_scheduled`. Gesamt: alle Positionen außer `not_scheduled` (und kein `past_date`) |
| `order.deliveryDate` | spätester `deliveryDate` der Positionen außer `not_scheduled`, nur Gesamtinfo; `null`, wenn eine fehlt |
| `closedDays` | rückwärts: Nicht-Liefertage von heute bis `desiredDate` + 31 Tage, vereinigt über die Kalender der beteiligten Quellen (`weekend`, `holiday`; Feiertag geht vor Wochenende); vorwärts `[]` |
| `desiredDate` | rückwärts der Wunschtag, vorwärts `null` |

**`reason`** (fester Schlüssel, Texte macht der Aufrufer; Unbekanntes wie „nicht erreichbar“ behandeln):

| Schlüssel | Ebene | Bedeutung |
|---|---|---|
| `too_late` | Profil, Position, gesamt | Frist für den Wunschtag ist vorbei |
| `no_delivery_day` | gesamt, Position | Wunschtag ist kein Liefertag (Wochenende) |
| `holiday` | gesamt, Position | Wunschtag ist Feiertag bzw. Schließtag am Produktionsort |
| `past_date` | gesamt | Wunschtag liegt vor heute |
| `no_zone` | gesamt | kein Lieferland bzw. keine Zone gefunden |
| `no_transit` | Profil, Position | keine Laufzeit der Quelle für die Zone gepflegt |
| `no_profile` | Position | Quelle hat keine aktiven Produktionsprofile |
| `unknown_line_item` | Position | `lineItemId` nicht im Warenkorb |
| `not_scheduled` | Position | Position ohne Produktion (Handelsware, Zubehör), siehe 4.1; zählt nicht für die Gesamtwerte |
| `invalid_input` | gesamt | Eingabe ungültig (`invalidFields`) |

`reason` gesamt (vorwärts und rückwärts): `invalid_input`, sonst `past_date`, sonst `no_zone`, sonst der `reason` der
**ersten nicht erreichbaren Position** (ohne `not_scheduled`) in der Reihenfolge der Eingabe; hat sie keinen, gilt
`too_late`. Sind alle erreichbar: `null`. So zeigt der Aufrufer nicht „zu spät“, wenn z. B. eine Laufzeit fehlt
(`no_transit`).

Neue Felder und Schlüssel kommen nur dazu; bestehende ändern ihre Bedeutung nicht (`schema` bleibt 1).

## 5. Store-API `POST /store-api/ld-vectura/schedule`

Body wie 4.1 ohne `at` und `salesChannelId`. Mit `desiredDate` rückwärts, sonst vorwärts. Antwort wie 4.2 (`200`). Der Warenkorb ist der des
Kontext-Tokens. Fehler: `400` `LD_VECTURA__SCHEDULE_INVALID_INPUT` (mit `meta.invalidFields`), z. B. bei `at`, falschem
Datum oder mehr als 100 Positionen.

## 6. Admin-API

- `POST /api/_action/ld-vectura/schedule`, Recht `ld_vectura_source:read`: Body wie 4.1 mit `at` und optional
  `salesChannelId` (für Mensuras Einstellungen je Verkaufskanal). Mit `desiredDate` rückwärts, sonst vorwärts.
  `lineItemId` gibt es hier nicht, `shippingMethodId` ist `null`. Antwort wie 4.2, Fehler wie 5.
- Lesen und Pflegen der Entities über die Standard-Admin-API (`/api/search/ld-vectura-calendar`,
  `/api/search/ld-vectura-production-profile`). Die Oberfläche baut der Bereich Arbeitsplatz.

## 7. Nutzung

- **Partnerportal (Stufe 3e):** `backward` mit `desiredDate`, Land/PLZ und den Positionen (Warenkorb oder Auswahl);
  zeigt je Position und Produktionszeit `orderDeadline`, `artworkDeadline`, `reachable` und sperrt `closedDays` im
  Kalender. Ist der Wunschtag nicht erreichbar, bietet es `earliestDeliveryDate` an.
- **Mensura / Storefront (3F):** `forward` ohne `desiredDate`; Kacheln je Profil mit `delivery`, Countdown bis
  `deadline` gegen `serverNow`; Zuordnung Mensura-Wert ↔ Profil über `deliveryKeys`.
