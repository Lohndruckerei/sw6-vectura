# Vertrag Absender: öffentlicher Dienst `SenderProvider` (Vectura ↔ Partnerportal, LieferLotse, Opus)

**Umgesetzt in v0.17.0** (Entwurf 07.12.2026, Benutzerentscheidung vec-26-1 a vom 07.12.2026); Antwort des Partnerportals vom
07.12.2026 eingearbeitet (Abschnitt 4), vom Portal bestätigt.
Grundlage: KONZEPT 7.1 „Neutraler Versand“ (Schnappschuss `order.customFields.ld_shipping_sender`, Standardabsender in
der Plugin-Konfiguration).

## 1. Zweck und Kopplung

Vectura bietet den Absender einer Bestellung bzw. eines Verkaufskanals als **öffentlichen PHP-Dienst** an. Damit gibt
es genau eine Regel, welcher Absender gilt (`SenderResolver`, auch beim Bestellabschluss benutzt).

- **Dienst-ID** = Klassenname `Lohndruckerei\Vectura\Service\Sender\SenderProvider`, `public="true"`.
- Lose Kopplung wie bei den Sendungen: Aufrufer prüfen `container->has('Lohndruckerei\Vectura\Service\Sender\SenderProvider')`.
  Ohne Vectura gibt es keinen Absender (der Aufrufer zeigt dann keinen bzw. seinen eigenen Hinweis).
- **Andere Plugins lesen `LdVectura.config.sender*` nicht mehr selbst** (ersetzt den Satz in KONZEPT 7.1 „Den
  Standardabsender liest das Portal … aus der Plugin-Konfiguration“). Die Namen der Konfigurationsschlüssel sind damit
  kein Vertrag mehr und dürfen sich ändern.
- Der Schnappschuss `order.customFields.ld_shipping_sender` bleibt Vertrag (KONZEPT 7.1): Das Partnerportal schreibt den
  Kundenabsender weiter beim `CartConvertedEvent`, Vectura den Standardabsender beim Bestellabschluss. Lesen sollen
  Plugins künftig über `forOrder`, damit Bestellungen ohne Schnappschuss gleich behandelt werden.
- Der Dienst prüft keine Rechte; das Recht prüft der Aufrufer. Er schreibt nichts (auch keinen fehlenden Schnappschuss
  nach) und löst keine Ereignisse aus.

## 2. Methoden

```php
public function forOrder(string $orderId, Context $context): ?array
public function forSalesChannel(?string $salesChannelId): ?array
```

### `forOrder`

1. Hat die Bestellung einen Schnappschuss in `order.customFields.ld_shipping_sender` mit Firma oder Ansprechpartner,
   gilt er (bereinigt wie beim Bestellabschluss). `source` bleibt die des Schnappschusses (`customer` | `default`),
   `snapshot: true`.
2. Sonst gilt die **aktuelle** Regel des Verkaufskanals der Bestellung wie `forSalesChannel(order.salesChannelId)`,
   `snapshot: false`. Das betrifft Bestellungen von vor Vectura 4N oder solche, bei denen beim Abschluss kein
   Standardabsender gepflegt war.
3. Unbekannte Bestellung oder keine gültige ID → `null`, **keine Ausnahme**.

### `forSalesChannel`

Aktuelle Regel ohne Bestellung, z. B. zur Anzeige „Standardabsender“ im Partnerportal: Standardabsender aus der
Konfiguration des Verkaufskanals, sonst der globale (Shopware-Vererbung). `null` als Kanal (oder keine gültige ID) = nur global.
`source: default`, `snapshot: false`. Ein Kundenabsender kommt hier nie vor.

## 3. Rückgabe

`null`, wenn es keinen Absender gibt (Firma und Ansprechpartner leer). Nie die Lohndruckerei als Rückfall.

Sonst ein Array mit **immer denselben Schlüsseln** (leer = `null`):

```json
{
  "company": "Versand Logistik",
  "department": null,
  "name": null,
  "street": "Steinacher Straße 101",
  "additionalAddressLine1": null,
  "zipcode": "90427",
  "city": "Nürnberg",
  "countryIso": "DE",
  "phoneNumber": null,
  "email": null,
  "source": "default",
  "snapshot": false
}
```

| Schlüssel | Typ | Bedeutung |
|---|---|---|
| `company`, `department`, `name`, `street`, `additionalAddressLine1`, `zipcode`, `city`, `phoneNumber`, `email` | string \| null | einfache Texte, getrimmt, höchstens 255 Zeichen |
| `countryIso` | string \| null | ISO 3166-1 Alpha-2 in Großbuchstaben (`DE`); ungültige Werte → `null` |
| `source` | string | `customer` = Kundenabsender aus dem Partnerportal, `default` = Standardabsender. Weitere Werte können dazukommen; Unbekanntes wie `default` behandeln |
| `snapshot` | bool | `true` = aus dem Schnappschuss der Bestellung (fest), `false` = aktuelle Regel (kann sich mit der Konfiguration ändern) |

Die Feldnamen sind dieselben wie im Schnappschuss `ld_shipping_sender` (KONZEPT 7.1). Neue Schlüssel kommen nur dazu,
bestehende ändern sich nicht.

## 4. Nutzung durch das Partnerportal (Antwort vom 07.12.2026)

- Das Portal hängt den Dienst mit `on-invalid="null"` ein. Ohne Vectura bekommt es `null` und zeigt keinen
  Standardabsender. Service-ID und `public="true"` bleiben deshalb stabil.
- Zuerst nutzt das Portal `forSalesChannel(salesChannelId)` für die Anzeige des Standardabsenders, später auch
  `forOrder(orderId, Context)`.
- Das Portal erwartet genau die zehn Felder aus Abschnitt 3, jedes als String oder `null`, `countryIso` in
  Großbuchstaben, und `null` statt eines leeren Arrays, wenn kein Absender da ist. `source` und `snapshot` sind
  Zusatzschlüssel; das Portal darf sie nutzen, braucht sie aber nicht.
