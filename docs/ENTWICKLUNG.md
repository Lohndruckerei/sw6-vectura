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
- **Duzen im Admin (Admin-Design 1.8.3, DESIGN.md 7.9, Benutzer 08.12.2026):** de-DE-Snippets auf „du“/„dein“/„dir“
  (klein) umstellen, kein „Sie“/„Ihr“; wo es ohne Anrede geht, Infinitiv. en-GB bleibt „you“. Stand 08.12.: 10 Stellen
  (`grep -rnwE 'Sie|Ihr|Ihre|Ihnen|Ihren|Ihrem|Ihrer'` in den `de-DE.json` außerhalb von `ld-admin-design/`). Mit der
  nächsten ohnehin anstehenden Admin-Änderung erledigen, kein eigener Build nur dafür.
- Termine: ACL für Kalender und Produktionsprofile, Oberfläche Kalender/Profile/Simulator.
