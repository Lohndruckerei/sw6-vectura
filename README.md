# Vectura – Versand, Verpackung und Sendungen für Shopware 6

Shopware-6.7-Plugin der Lohndruckerei (Arbeitsname). **In Entwicklung:** Nutzbar sind die Stammdaten
(Admin-Menü **Versand**: Kundentarife, Zonen, Versandquellen, Carrier, Rollen „Vectura (Versand)“) und der
Warenkorb: Versand je Zone × Versandart und Verpackung nach der längsten Seite, wie lohndruckerei.eu heute.
Vectura soll den Shopware-Versand erweitern um:

- **Kundenpreise:** Pauschale je Zone (DE, Inseln, AT …), Format-/Verpackungszuschlag nach der
  längsten Seite, Mehrquellen-Zuschlag, Zusatzservices
- **Zustelltermin:** Fertigstellung (Mensura) + Laufzeit je Versandquelle und Zone
- **Einkaufskosten und Deckung:** EK-Regeln je Lieferant (z. B. Comdatek mit Sperrgut), Schnappschuss je
  Bestellung, Übersicht und Simulator
- **Sendungen:** Sendungsnummern aus Comdatek-XML und Versandmails, Übernahme in die Shopware-Lieferung,
  Flow-Event für Versandmitteilungen

Konzept, Analyse der Ist-Kosten und Fahrplan: [docs/KONZEPT.md](docs/KONZEPT.md) ·
technische Umsetzung: [docs/UMSETZUNG.md](docs/UMSETZUNG.md) ·
Liefer-Countdown und Termine: [docs/TERMINE.md](docs/TERMINE.md) ·
Logistikpauschale (Modell D): [docs/LOGISTIKPAUSCHALE.md](docs/LOGISTIKPAUSCHALE.md) ·
Backend/Frontend und Vertrag: [docs/ENTWICKLUNG.md](docs/ENTWICKLUNG.md)

```
Mensura (Positionspreis, Maße, Produktionszeit) ─► Vectura (Bestellung: Versand, Termin, EK)
LieferLotse (Lieferanten, Eingang) ─► Vectura-Sendungen ─► Flow Builder / Workflow-Plugin
```

Status: v0.3.0
- Schritt 1: Stammdaten (Zonen, Carrier, Versandquellen mit Laufzeit je Zone, Rollen, Admin nach Designsystem,
  Startwerte GLS/DPD/DHL/UPS, Deutschland/Österreich, „Interne Produktion“)
- Schritt 2: Kundentarife mit Format-Staffel (Startwerte Deutschland · Standard 11,90 € + Verpackung 7–40 €,
  Österreich · Standard 17,90 €), `VecturaCartProcessor`, Cart-Extension `lvShipping` (Vertrag: `docs/contract`)

Tests der Rechenbausteine: `php custom/plugins/LdVectura/tests/run.php` im Container (läuft mit oder ohne PHPUnit).
Im Container eingebunden (`custom/plugins/LdVectura`), installiert und aktiv.
