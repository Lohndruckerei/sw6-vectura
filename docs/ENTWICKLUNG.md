# Entwicklung Vectura

Wie bei Mensura bleibt Vectura **ein Plugin und ein Repository** mit drei Arbeitsbereichen. Verbunden sind sie nur
über den **Vertrag** in `docs/contract/`.

| Bereich | Ordner | Inhalt |
|---|---|---|
| **Kern** | `src/Core/`, `src/Service/`, `src/Migration/`, `src/Controller/`, `src/Flow/`, `src/Resources/config/`, `tests/Backend/` | Datenmodell, Rechenbausteine, Warenkorb, Sendungen, Postfach |
| **Arbeitsplatz** | `src/Resources/app/administration/` | Administration |
| **Frontend** | `src/Resources/app/storefront/`, `src/Resources/views/storefront/`, `tests/Frontend/` | Versand-Schätzung auf der Produktseite, Aufschlüsselung im Warenkorb, Sendungen im Konto |
| **Vertrag** | `docs/contract/` | Store-API, Schema der Cart-Extension `lvShipping`, Beispielfälle mit Sollwerten |
| gemeinsam | `docs/`, `README.md`, `CLAUDE.md`, `composer.json` | Doku, Version |

## Branches

- `main`: immer lauffähig und im Shop getestet.
- `contract/<thema>` → zuerst nach `main`; danach `kern/<thema>`, `arbeitsplatz/<thema>` bzw. `frontend/<thema>` (Bestand: `vectura/<thema>`).
- Arbeits-Branches holen sich regelmäßig `main`. Kein Force-Push.

## Sitzungen und Worktrees (Schema LD-DEV)
Einheitliches Schema aller Projekte (`../CLAUDE.md`, Abschnitt „Ordner, Worktrees und Sitzungen“). Worktrees bestehen dauerhaft; die Sitzung eines Bereichs
wird erst gestartet, wenn dort gearbeitet wird. Bereiche testen im Worktree mit gezielten Tests; Shop-Tests nur
im Hauptordner, den die Hauptsitzung vergibt (`git checkout --detach <commit>`, danach zurück auf `main`).

| Ebene | Ordner | Branch | Sitzung |
|---|---|---|---|
| Hauptordner | `sw6-vectura/` (vom Container geladen) | `main` | **Vectura-Entwicklung** (Hauptsitzung): Doku, Version, Vertrag, Merges, Shop-Tests; vergibt den Hauptordner |
| Kern | `.claude/worktrees/kern` | `kern/<thema>` | Vectura Kern: Datenmodell, Rechenbausteine, Warenkorb, Sendungen |
| Arbeitsplatz | `.claude/worktrees/arbeitsplatz` | `arbeitsplatz/<thema>` | Vectura Arbeitsplatz: Administration |
| Frontend | `.claude/worktrees/frontend` | `frontend/<thema>` | Vectura Frontend: Versand-Schätzung, Warenkorb, Konto (ab Schritt 2F) |

## Einspielen im Live-Shop (Handgriffe)
Was beim Aktualisieren im Live-Shop von Hand zu tun ist (Plugin-Code ändert keine fremden Flows):

| ab Version | Handgriff | Grund |
|---|---|---|
| 0.6.0 | Flow „Vectura: Versandmail „Ihre Sendung ist unterwegs““ nach Rücksprache einschalten (Admin › Einstellungen › Flow Builder) | wird inaktiv ausgeliefert (sendungen.md 5.4) |
| 0.12.0 | Flow „Vectura: Mail „Abholbereit““ nach Rücksprache einschalten | wird inaktiv ausgeliefert |
| 0.13.0 | Shopware-Flows **„Shipment enters status shipped“** und **„Shipment enters status partially shipped“** ausschalten (Entscheidung des Benutzers 06.12.2026) | Vectura setzt ab 0.13 den Lieferstatus; sonst bekäme der Kunde neben Vecturas Versandmail auch Shopwares Mail (UMSETZUNG Abschnitt 4, Lieferstatus) |

Flows im Admin oder per Admin-API (`PATCH /api/flow/{id}` mit `active`) schalten, nicht per SQL (UMSETZUNG Abschnitt 4).
## Beispielfälle (geplant)

`docs/contract/fixtures/cart/*.request.json` + `*.expected.json`: Positionen (Material, Format, Menge, Quelle,
Fertigstellung), Lieferanschrift, Versandart → erwartete Beträge, Termine und Hinweise. Erste Fälle aus
KONZEPT Abschnitt 5 (Aluverbund 1000 × 1000, Hartschaum 1832 × 288, Mehrquellen Alu + Folie, Österreich, Insel).
Die Rechenbausteine müssen sie ohne Shop exakt treffen (PHPUnit), das Frontend testet gegen dieselben Dateien.

## Anstehend im Bereich Arbeitsplatz
- [x] **Duzen im Admin (Admin-Design 1.8.3, DESIGN.md 7.9, Benutzer 08.12.2026):** erledigt mit `arbeitsplatz/termine`
  (08.12.2026). Echte Anreden waren 3 (Schadensmeldung); die übrigen Treffer („Sie“/„Ihre“ als Fürwort für Sendung,
  Quelle, Mail) sind so umformuliert, dass `grep -rnwE 'Sie|Ihr|Ihre|Ihnen|Ihren|Ihrem|Ihrer'` in `de-DE.json` nur noch
  den Kunden-Mailtitel „Ihre Sendung ist unterwegs“ findet (Kundentext, bleibt).
- [x] **Versand-Arbeitsplatz V1 (umg-30-6 a, gemergt 09.12.2026, aeaf2d1):** Seite `ld.vectura.dispatch` (`/versand/:area?`, Rahmen
  `lv-workspace-frame`) mit Reitern „Zu versenden“, „Abholung“, „Heute versendet“; Liste aus Ordo (`ready_to_ship`, nur lesend, lose
  gekoppelt) über `DispatchLoader`/`DispatchBoard`, Melden und Sammelmeldung über `registerExternal`. Entscheidungen vec-V1-1 a
  (Mail-Häkchen an, wenn Nummer eingetragen), V1-2 a (Abholung nur Ansicht), V1-3 a (alle versandbereiten zeigen). Rechte: viewer zum Sehen,
  `order:update` zum Melden. Keine Vertragsänderung. Knopf „Abgeholt“ und V2 (Label) später.
- [x] **Recht `ld_vectura.ship` (vec-V-R, Vertrag sendungen.md 8, freigegeben 09.12.2026, gemergt 16a97eb):** Melden aus der Liste, Sendung von
  Hand, Storno, Versandart umstellen und „Als gemeldet markieren“ verlangen es zusätzlich zu `order:update`; Knöpfe sonst gesperrt. Auf LD-DEV
  haben es „Vectura – Versand“ und „Vectura – Chef“. Plugin-Version v0.20.0 (Freigabe des Benutzers 09.12.2026), zusammen mit dem Versand-Arbeitsplatz V1.
- [x] **Termine (vec-34-2 a):** erledigt mit `arbeitsplatz/termine` (08.12.2026).
  - Bereich **Kalender** (`ld.vectura.calendar*`): Region (gesetzliche Feiertage), Arbeitstage, Reiter „Freie Tage“.
  - Versandquelle, Reiter **„Termine“**: Kalender der Quelle und **Produktionszeiten** (Liste + Dialog: Schlüssel,
    Produktionstage, Annahmeschluss, Versandschluss, Service, Mensura-Werte `deliveryKeys`, Grenzen, Reihenfolge, aktiv);
    gespeichert mit der Quelle.
  - Bereich **Terminrechner** (`ld.vectura.schedule`, `?sourceId=`): Admin-API `schedule` vorwärts/rückwärts mit
    Bezugszeit `at`, Land/PLZ, Verkaufskanal, gewählter Produktionszeit; zeigt Frist, Start, Versand, Zustellung,
    Grund, gesperrte Tage und die Serverantwort.
  - ACL: `ld_vectura_calendar` wie die Stammdaten, `ld_vectura_production_profile` wie die Unterdaten (Bearbeiten legt
    an/ändert/löscht); Ansehen zusätzlich `sales_channel:read` für den Terminrechner.
  - Grenzen `limits` schreibt die Oberfläche als `{ "maxQuantity": int, "maxAreaM2": float, "maxLengthMm": int }`
    (nur gesetzte Werte, sonst `null`); der Kern wertet sie noch nicht aus.

- **Recht `ld_vectura.damage` (10.12.2026, Vertrag sendungen.md 8.1):** „Als gemeldet markieren“ beim Schadensfall verlangt `ld_vectura.damage` + `order:update` (Server und Knopf), nicht mehr `editor`/`ship`. Rollen Versand, Chef, Kundenservice auf LD-DEV tragen es. Plugin-Version v0.21.0 (Freigabe des Benutzers 10.12.2026).

## Welle 2 (V1–V4, Branch arbeitsplatz/welle-2)
- **V1:** „Melden“ und „Abholbereit melden“ im Versand-Arbeitsplatz nur mit `ld_vectura.ship` (Oberfläche `canShip`, Server `_acl`, Schreiben im
  Systembereich); Vertrag sendungen.md 8.2 (freigegeben vom Benutzer am 15.12.2026 in der Sitzung Vectura-Entwicklung, Antwort „Freigeben (Empfehlung)“).
- **V2:** `Migration1798070400ShipmentMailFlows`: Standard-Flows „Shipment enters status (partially) shipped“ aus, Vectura-Versandmail-Flow an.
- **V3:** Zähler der Leiste = Standardansicht „Heute fällig“ (Abholung eigene Abfrage); leerer Zustand nennt den aktiven Filter, Knopf „Alle anzeigen“.
- **V4:** Standstexte der Ordo-Stufen deutsch (`stageName`), Dialoge in eigenem Behälter (`insertBefore`).

## „Verschieben“ in den Versandkarten (25.12.2026, Ordo-Vertrag 1.52 / 5.34, DESIGN 7.51)
- **Wo:** Karte in „Zu versenden“ und „Abholung“ (Fußleiste, `ldd-station-actions :move`, Reihenfolge Hauptschritt, Verschieben, „…“) und Mehrfachauswahl
  (Leiste „N Positionen markiert“ mit `ldd-move`). Verschoben werden alle noch nicht versendeten Positionen mit Ordo-Position (Status bereit oder fehlt noch).
  Eine eigene Akte hat Vectura nicht; die Ordo-Akte bringt ihren Knopf selbst mit.
- **Server:** Ziele, Sperren, Warnungen, Gründe und Rechte (`ld_ordo.move`) kommen von Ordo; in Vectura steht keine Station fest im Code. Ohne Ordo
  oder ohne Recht erscheint kein Knopf. `DispatchLoader` liest das Kennzeichen „von <Arbeitsplatz>, <Name>: <Grund>“ über den Lesedienst
  `ordo.move_info` (lose, `on-invalid="null"`) als `positions[].moveIn`. Ordo liefert `moveIn` für jede offene Verschiebung, auch für die eigene ausgehende; die Richtung steht nicht darin. Vectura unterscheidet
  über `holdReason`: `moveIn` mit Halt = von uns weggeschickt (`isMovedAway`: bleibt grau mit dem Ordo-Hinweis „Verschoben an …“, nicht mehr verschiebbar,
  sperrt so nicht die Ziele der übrigen Positionen, Browser-Prüfung 25.12.); `moveIn` ohne Halt = an uns zurückgegeben (Ordo erlaubt die Rückgabe an die
  Ursprungsstation immer, Umgebung 25.12.): Karte zeigt „von <Arbeitsplatz>, <Name>: <Grund>“ mit „Zurück an Absender“. Sauberer wäre ein Richtungsfeld
  in `moveIn` (Wunsch an Ordo).
- **Werkzeugkasten (ab Admin-Design 4.25, DESIGN 7.53):** Positionszeile und Sammelleiste benutzen `ldd-position-tools` (Platz 2 „Verschieben“/„Zu mir holen“,
  Platz 3 „Zurückgeben“, Platz 1 „Weiter“ bleibt grau: bei Vectura ist der nächste Schritt der Paketschein). `DispatchLoader` reicht `moveButton` und
  `returnButton` aus `ordo.move_info` (Ordo 1.53.7) unverändert als `positions[].moveButton|returnButton` durch; ohne die Felder greift der Rückfall des Bausteins.
  Der Karten-Knopf (`ldd-station-actions`, alle Positionen) bleibt.
- **Paketschein und Verschieben:** Ein erstellter Paketschein ist in Vectura eine Sendung mit Status `shipped` und macht die Position für Ordo „versendet“;
  Ordo lässt sie dann nicht mehr verschieben („Schon versendet“, Sicherung `shipped`). Wer eine Position zurückgeben will, storniert zuerst den Paketschein
  (Storno am Versandtag, F7); danach ist sie wieder verschiebbar. Ein gedrucktes Label bleibt so nie unbemerkt liegen.
- **Ziel innerhalb von Vectura** bleibt abgemeldet (`acceptsMove` nicht gesetzt); Logistik-Arbeit kommt weiter über Opus' Verpackungs-Stationen.
