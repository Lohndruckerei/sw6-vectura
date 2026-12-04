# Logistikpauschale (Modell D) – Vorschläge

Stand: 07.11.2026 · Entscheidung: **Modell D** · Datenbasis: 500 Comdatek-Aufträge vom 17.03. bis 06.11.2026

## 1. Entschieden (07.11.2026)

- Die **Versandpauschale bleibt** (DE 11,90 €, AT 17,90 €). Der **Verpackungszuschlag** nach der längsten Seite wird
  sichtbar aufgeschlagen.
- Die **tatsächlichen Versand- und Servicekosten** werden ausgewertet. Sie kommen aus Lieferanten-XML, Versandmails
  oder dem **Rechnungsabgleich im Workflow-Plugin** (manuell oder automatisch, nur wenn keine andere Quelle sie liefert).
- **Mensura** schlägt auf Basis der Vectura-Daten eine **Logistikpauschale** vor, verteilt auf eine oder mehrere
  Optionen, und rechnet sie bei Bedarf in den VK ein. Ziel ist **im Schnitt 20–30 % Marge** auf die Versand- und
  Servicekosten. **Der Kunde bemerkt die Logistikanteile nicht.**
- Liefer-Countdown und Terminplanung: **Modul „Termine“ in Vectura** ([TERMINE.md](TERMINE.md)).
- **Getrennt rechnen** (Entscheidung vom 07.11.2026): Versandpauschale und Verpackungszuschlag werden **nicht** auf
  die Lieferantenkosten angerechnet. Sie decken die eigene Abwicklung, Verpackung und Gemeinkosten. Die
  **Logistikpauschale allein** deckt die Versand- und Servicekosten der Lieferanten × 1,20–1,30.

## 2. Was die Daten sagen

| Kennzahl (500 Aufträge, 8 Monate) | Wert |
|---|---:|
| Versand- und Servicekosten Comdatek | **4.236,80 €** |
| davon Grundpaket (5,90 € je Paket)¹ | 1.821,00 € |
| davon Sperrgut-Zuschläge | 1.694,10 € |
| davon Express-Services (Eil 12 €, 48h 15 €, 24h 20 €) | 721,70 € |
| Erlös Versandpauschale (geschätzt) | 5.950,00 € |
| Erlös Verpackungszuschlag (geschätzt) | 7.098,70 € |
| **Deckung mit Pauschale + Verpackung** | **3,08** (= 208 % Marge) |
| Deckung nur mit Pauschale | 1,40 (= 40 % Marge) |
| Aufträge einzeln unter dem Ziel 1,25 | 83 (17 %), Lücke zusammen 1.139 € |
| Deckung je Monat | 2,1 (Sep.) bis 3,8 (Mai) |

¹ 1.821,00 € ÷ 5,90 € = 308,6 – kein ganzzahliges Vielfaches. Einzelne Aufträge haben also abweichende
Paketpreise oder Teilbeträge (z. B. anteilig, gutgeschrieben); bei der nächsten Auswertung mit der CSV prüfen.

**Deckung je Verursacher** (Pauschale anteilig nach Warenwert, Verpackung und Sperrgut auf die Position mit der
längsten Seite, Express nach Fläche):

| Verursacher | Aufträge | Kosten | Erlös Pauschale + Verpackung | Deckung | Lücke zu 1,25 |
|---|---:|---:|---:|---:|---:|
| Aluverbund (alle Längen) | 245 | 330 € | 7.000 € | **18–27** | – |
| Hartschaum/Stadur **1.200–2.449 mm** | 27 | 1.011 € | 1.090 € | **1,08** ⚠ | 174 € |
| Hartschaum/Stadur < 1.200 / ≥ 2.450 mm | 50 | 760 € | 1.279 € | 1,92 / 1,36 | – |
| Papier/Karton/Wabe < 1.200 mm (große Mengen, viele Pakete) | 26 | 427 € | 358 € | **0,84** ⚠ | 176 € |
| Acryl 1.200–2.449 mm (wenige Fälle) | 5 | 183 € | 191 € | **1,04** ⚠ | 38 € |
| Acryl, PS/PVC, Magnet, Folie, Banner, Hohlkammer | 151 | 1.100 € | 2.300 € | 1,6–3,5 | – |
| *davon* Eilproduktion ≥ 1 m² / 24h Express² | *(24)* | *(575 €)* | *(584 €)* | **0,98–1,08** ⚠ | ohne Produktionszeit-Aufschlag gerechnet |

² **Überschneidung:** Die Express-Zeile ist keine eigene Gruppe. Ihre 24 Aufträge stecken mit Kosten und Erlös
bereits in den Material-Zeilen darüber (Kosten = alle Versand- und Servicekosten dieser Aufträge, nicht nur der
Express-Service). Deshalb ergeben alle Zeilen zusammen 528 Aufträge, 4.386 € Kosten und 12.802 € Erlös statt
500 / 4.236,80 € / 13.048,70 €. Auch ohne die Express-Zeile gehen die Spalten nicht genau auf (504 Aufträge,
3.811 € Kosten, 12.218 € Erlös). Aufträge mit mehreren Materialien zählen in mehreren Zeilen (504 statt 500),
und die Werte sind grob gerundet (z. B. 7.000 €, 2.300 €). Die Lücke bei Kosten (426 € weniger) und Erlös (831 €
weniger) ist damit aber nicht belegt → bei der nächsten Auswertung je Zeile mit Kontrollsumme ausweisen
(offene Frage 6).

**Erkenntnisse:**

> Die Deckungswerte in dieser Tabelle rechnen Pauschale und Verpackung an. Nach der Entscheidung „getrennt rechnen“
> dienen sie nur zur Information. Steuergröße ist die Logistik-Deckung (Abschnitt 3.2/3.3).

1. **Mit Pauschale und Verpackung ist in Summe mehr als genug gedeckt.** Diese Erlöse bleiben aber für die eigene
   Abwicklung reserviert (getrennte Rechnung).
2. **Aluverbund subventioniert den Rest** (Deckung 18–27). Fällt die Alu-Kondition weg (223 Standard-Aufträge × 5,90 €
   = +1.316 € in 8 Monaten), sinkt die Gesamtdeckung von 3,1 auf etwa **2,35**. Das ist immer noch gedeckt, das Risiko ist kleiner als zunächst
   angenommen.
3. **Die Kosten sind sehr ungleich verteilt:** sperriger Hartschaum mittlerer Länge, Papier/Karton in großen Mengen,
   große Acrylplatten und Express kosten weit überdurchschnittlich, Aluverbund fast nichts. Darum wird die
   Logistikpauschale nach Verursachern verteilt und nicht gleichmäßig auf alles.
4. Bei Express fehlt in der Rechnung noch der Erlös aus dem Produktionszeit-Aufschlag (je m²). Mit ihm ist Express
   ab etwa 1–2 m² gedeckt, bei kleinen Positionen nicht.
5. **Noch nicht in den Daten:** interne Produktion (GLS/DPD), eigene Verpackung, andere Lieferanten und
   **Mehrquellen-Bestellungen**. Die Zahlen gelten nur für Comdatek-Dropshipping.

## 3. Vorschlag: verursachergerechte Logistikpauschale

### 3.1 Kosten zerlegen, Verursachern zuordnen (Vectura)

Jede Ist-Kostenposition wird in **Kostenarten** zerlegt und dem **Verursacher** zugeordnet:

| Kostenart | Erkennung | Verursacher → Mensura-Option |
|---|---|---|
| Grundversand | Paketpreis je Lieferant (Comdatek 5,90 €, intern GLS-Tarif) | **Material** (Aluverbund: 0) |
| Paketmenge | Vielfache des Paketpreises bei großen Mengen | **Material × Menge/Fläche** (Papier, Karton, Etiketten) |
| Sperrgut | Rest nach Abzug Grund + Express, bzw. Lieferantenregel (Länge, Gurtmaß, Gewicht) | **Material × längste Seite** |
| Express-Service | Service des Lieferanten (Eil, 48h, 24h) | **Produktionszeit** |
| Mehrquellen | zweite und weitere Sendung derselben Bestellung | **Material/Quelle**, das die zweite Sendung auslöst (z. B. Folie intern + Platte Comdatek) |
| Ausland | Zone AT | über die AT-Pauschale, nicht versteckt |

### 3.2 Getrennte Rechnung (entschieden)

`Ziel: Logistikanteile (VK) ≥ Lieferanten-Versand- und Servicekosten × (1 + Marge)`, Korridor **20–30 %**, Zielwert
25 %, je Verursacher und im Schnitt.

| Erlös | zählt für die Logistik-Deckung? |
|---|---|
| Versandpauschale | **nein**: eigene Abwicklung, Gemeinkosten, eigener Versand |
| Verpackungszuschlag | **nein**: eigene Verpackung, Kantenschutz |
| Produktionszeit-Aufschlag | **nein**: Produktionsaufwand; Express-Services der Lieferanten trägt der Logistikanteil der Produktionszeit-Option |
| Logistikanteil (unsichtbar) | **ja**, das ist das Stellglied |

Das Dashboard zeigt beide Sichten nebeneinander: **Logistik-Deckung** (Steuergröße, Ziel 1,20–1,30) und
**Gesamt-Deckung** inklusive Pauschale und Verpackung (nur zur Information, heute 3,1).

### 3.3 Startvorschlag aus den Daten (Ziel 25 %, getrennt gerechnet)

Bedarf gesamt: 4.237 € × 1,25 = **5.296 € in 8 Monaten (ca. 660 €/Monat)**. Das sind im Schnitt **6,9 % auf den
Waren-EK** (76.562 €), verursachergerecht verteilt aber sehr ungleich:

**a) Grundanteil je Material** (Grundpaket 5,90 € je Paket, nach Warenwert verteilt)

| Material | % vom Waren-EK | oder €/m² | Bemerkung |
|---|---:|---:|---|
| Aluverbund (auch kaschiert) | 0,34 % | 0,16 € | praktisch 0, solange Comdatek frei liefert |
| Folie / Etiketten | 2,82 % | 0,43 € | |
| Hohlkammer | 4,76 % | 0,27 € | wenig Daten (5) |
| Papier / Karton / Wabe | 5,19 % | 0,44 € | plus Mengenanteil, siehe b) |
| Banner / Textil | 6,04 % | 1,21 € | |
| Hartschaum / Stadur | 6,82 % | 1,60 € | plus Sperrgut, siehe b) |
| Acryl | 7,24 % | 4,19 € | |
| PS / Hart-PVC | 8,46 % | 1,37 € | viele kleine Pakete |
| Magnet | 12,0 % | 4,88 € | schwer, kleine Flächen |

**b) Sperrgut- und Mengenanteil je Material × längste Seite** (nur die Position mit der längsten Seite verursacht ihn)

| Verursacher | €/m² | je Position | Fälle | Form |
|---|---:|---:|---:|---|
| Hartschaum/Stadur 1.200–2.449 mm | **11,63 €** | 36,19 € | 27 | Rampe 1.000 → 1.400 mm |
| Hartschaum/Stadur ≥ 2.450 mm | 8,39 € | 35,24 € | 9 | Rampe weiterführen, kein zweiter Sprung |
| Hartschaum/Stadur < 1.200 mm | 0,94 € | 2,36 € | 41 | |
| Acryl 1.200–2.449 mm | 17,77 € | 29,77 € | 5 | wenig Daten → je Position, beobachten |
| Banner / Textil 1.200–2.449 mm | 6,90 € | 18,61 € | 16 | gerollt; Canvas-Ausreißer gekappt |
| Papier / Karton / Wabe < 1.200 mm (Mengen) | 0,46 € | 6,32 € | 26 | Mengenschwelle gleitend ab ca. 10 m² |
| Magnet < 1.200 mm | 0,87 € | 1,18 € | 15 | |

> **Vorbehalt Mengen:** Das Auswertungsskript las Stückzahlen mit Tausenderpunkt („1.000 Stück“) bis zur Korrektur
> vom 09.11.2026 als 1. Falls Comdatek so ausgibt, ist die Fläche der Mengenaufträge zu klein und die €/m²-Werte
> (vor allem Papier/Karton 0,46 €/m², Mengenschwelle ca. 10 m²) sind zu hoch. Vor der Übernahme 3–4
> Großmengen-Aufträge im Portal gegen die CSV prüfen und neu rechnen.

**c) Expressanteil je Produktionszeit-Option** (Lieferanten-Service × 1,25)

| Comdatek-Service (Produktionszeit) | je Bestellung | je Position | €/m² | Vorschlag |
|---|---:|---:|---:|---|
| Eilproduktion (3 AT) | 15,00 € | 6,29 € | 2,37 € | €/m² mit **Mindestbetrag 15 € je Bestellung**, verteilt auf deren Express-Positionen |
| 48h Express (2 AT) | 18,30 € | 6,93 € | 1,61 € | dito, Minimum 18,75 € |
| 24h Express (1 AT) | 22,70 € | 15,61 € | 4,18 € | dito, Minimum 25 € |

Das Minimum je Bestellung ist wichtig: 6 der 11 Aufträge mit 24h Express waren unter 1 m². Ein reiner €/m²-Satz
würde sie nicht decken.

> **Offen (fachliche Entscheidung steht aus, offene Frage 7):** Die Minima 18,75 € (48h) und 25 € (24h) liegen
> **über** dem Bedarf je Bestellung (18,30 € bzw. 22,70 €). Mit `max(€/m² × Fläche, Minimum)` wäre damit jede
> 48h-/24h-Bestellung über 1,25 gedeckt, im Widerspruch zu „jeder Verursacher bei etwa 1,25“. Die Minima entsprechen
> Listenpreis × 1,25 (15 € × 1,25, 20 € × 1,25); die Spalte „je Bestellung“ ist bei Eil genau 12 € × 1,25, bei
> 48h/24h aber kleiner – ihre Herleitung fehlt. Bis zur Entscheidung bleiben die Werte unverändert.

**Wirkung:** Mit a) + b) + c) liegt jeder Verursacher bei etwa 1,25 (Express je nach Entscheidung zu den Minima
etwas darüber), im Schnitt 5.296 € statt 4.237 €. Aluverbund bleibt
praktisch unverändert. Teurer werden vor allem großer Hartschaum, Acryl, Magnet, PS/PVC und Express-Aufträge.

**Plausibilitätsprüfung vor Übernahme:** Für jeden Verursacher zeigt Mensura den Anteil am VK (z. B. „Hartschaum 5 mm,
1.500 × 1.000: Grund 2,40 € + Sperrgut 17,45 € = +x % auf den VK“). Liegt er über einer Schwelle (Vorschlag 15 % des VK), wird gewarnt.
So sticht kein Preis im Wettbewerbsvergleich auffällig heraus. Ab dieser Schwelle ist eher ein Angebot oder
ein sichtbarer Sperrgutzuschlag die ehrlichere Lösung.

**Vergleich (verworfen): mit Anrechnung** von Pauschale und Verpackung wären heute nur Hartschaum 1.200–2.449 mm
(ca. 2,10 €/m²), Papier/Karton in Mengen (ca. 0,50 €/m²), Acryl ≥ 1.200 mm (ca. 7 €/Position) und Express nötig
gewesen, ca. 390 € in 8 Monaten.

### 3.4 Unsichtbar machen: Regeln für Mensura

1. **Keine eigene Zeile.** Die Logistik steckt im Grundpreis bzw. im **Aufpreis der Option**, die sie verursacht. Die
   Aufpreis-Hinweise im Konfigurator („+ 12,40 €“) enthalten sie bereits, damit die Summe für den Kunden immer
   aufgeht.
2. **Gleitend statt Sprung.** Keine Stufe „ab 1.200 mm + 30 €“, die beim Vergleich zweier Formate auffällt.
   Stattdessen €/m² mit linearer Rampe über einen Längenbereich.
3. **Reihenfolge im Rechenweg:** Grundpreis → Optionen → Mindestpreis → **Logistikanteile** → Kundengruppen-Aufschlag
   → Rundung. Der Logistikanteil kommt erst nach dem Mindestpreis, damit er nicht im Mindestpreis verschwindet:
   Kleine Aufträge zahlen Mindestpreis plus Logistik, und auch der Express-Mindestbetrag (3.3 c) bringt bei ihnen
   Erlös. Gewerbe zahlt über den Kundengruppen-Aufschlag verhältnismäßig mit.
4. **Überall gleich:** Produktseite, Preismatrix (Menge × Lieferzeit), Warenkorb und Schnappschuss nutzen dieselbe
   Rechnung, sonst entstehen Abweichungen, die auffallen.
5. **Nie nach außen:** Die Store-API und der Payload `ldMensura` enthalten nur den Gesamtpreis. Die Zeile „Logistik“
   sieht man nur im Admin-Rechenweg und im Schnappschuss, mit eigenem Recht (`ld_mensura.logistics`).
6. **Preise stabil halten:** Ein Vorschlag gilt erst, wenn der Korridor **zwei Zeiträume hintereinander** verlassen
   wird (Hysterese). Höchstens ±1 €/m² bzw. ±2 Prozentpunkte je Anpassung. Übernahme nur per Klick mit gültig-ab.
   Der **Startvorschlag** (3.3, z. B. Hartschaum 11,63 €/m²) wird einmalig **direkt** gesetzt; Hysterese und
   Begrenzung gelten erst für die Anpassungen danach.

### 3.5 Weitere Ideen aus den Daten

- **Sichtbare Gebühren senken statt verstecken.** Die Verpackungszuschläge bringen allein 7.099 € bei
  4.237 € Gesamtkosten. Ein günstigerer sichtbarer Verpackungszuschlag, z. B. bis 1.000 mm halbiert, wäre ein
  Wettbewerbsargument. Fehlende Deckung käme dann gezielt über die unsichtbare Logistik. Der Vectura-Simulator rechnet
  das vorher über die Altbestellungen durch.
- **Aluverbund als Zugpferd:** Bei Aluverbund-Bestellungen ist die Deckung so hoch, dass z. B. „Verpackung gratis ab
  250 € Warenwert“ nur bei Aluverbund-Bestellungen (oder „versandkostenfrei ab …“) ohne Risiko möglich wäre.
- **Ausreißer kappen:** Einzelaufträge wie Canvas mit 195 € Versand verzerren €/m²-Vorschläge. Im Vorschlag werden
  Kosten oberhalb des 95. Perzentils je Verursacher gekappt und als „Sonderfall – besser per Angebot“ gemeldet.
- **Frühwarnung:** Liegt die **Logistik-Deckung** eines Monats unter 1,2, meldet das Dashboard, welcher Verursacher
  es war. Ein Vorschlag kommt aber erst nach der Hysterese. (Die Gesamt-Deckung von 2,1 im September, dem
  schwächsten Monat, löst diese Warnung nicht aus: Sie enthält Pauschale und Verpackung und ist nur Information.)
- **Schätzung gegen Ist:** Jede Bestellung hat eine Vectura-Schätzung und später den Ist-Wert. Die Abweichung je
  Lieferant zeigt, wann die EK-Regeln nachgeschärft werden müssen.

## 4. Ist-Kosten erfassen (Vectura)

Neue Tabelle `ld_vectura_shipping_cost`: Bestellung, Sendung (optional), Lieferant/Quelle, Kostenart (Grund,
Paketmenge, Sperrgut, Express, Mehrquellen, sonstiges), Betrag netto, **Herkunft** und Beleg.

| Herkunft | Rang | Wie |
|---|---|---|
| Workflow-Rechnungsabgleich | 1 (endgültig) | `POST /api/_action/ld-vectura/cost` bzw. `ShippingCostService::record()`; ersetzt Werte niedrigeren Rangs |
| Lieferanten-Datei / Portal (Comdatek „Zusatzkosten“, XML) | 2 | Parser je Lieferant (LieferLotse-Eingang) |
| Versandmail | 3 | soweit Beträge enthalten |
| Vectura-Schätzung | 4 | aus EK-Regeln beim Bestellabschluss |

Je Bestellung gilt immer der Wert mit dem höchsten Rang. Die Deckung zeigt an, wie viel davon schon „Ist“ ist
(z. B. „82 % Ist-Kosten, 18 % geschätzt“).

## 5. Schnittstelle Vectura ↔ Mensura

| Richtung | Was |
|---|---|
| Mensura → Vectura | Schnappschuss je Position enthält **Logistikanteil (VK)** und **Produktionszeit-Aufschlag** getrennt. Nur so kann Vectura die Erlösseite messen. |
| Vectura → Mensura | Admin-API `GET /api/_action/ld-vectura/logistics/suggestions?from=&to=`: je Verursacher (Material-`key`, Längenbereich, Mengenschwelle, Produktionszeit-Schlüssel) Ist-Kosten, Erlöse, Deckung, **Vorschlag** (Form, Wert, Rampe), Datenmenge, Warnungen |
| Mensura (Admin) | Karte **„Logistikanteil“** an Kalkulation, Material und Optionswert: Form (% / €/m² / € je Stück / € je Position, Rampe von–bis mm, Mengenschwelle), Wert, gültig-ab; Hinweis „Vorschlag aus Vectura: 2,10 €/m² (Deckung 1,08 → 1,25)“ mit **Übernehmen** und Vorschau („Hartschaum 5 mm, 1.500 × 1.000: +3,15 € unsichtbar“) |
| ohne Vectura | Mensura läuft weiter, der Logistikanteil wird von Hand gepflegt |

Kopplung lose: Mensura ruft die Vorschläge nur ab, wenn Vectura installiert ist. Material-Schlüssel und
Produktionszeit-Schlüssel sind die gemeinsame Sprache, ohne Fremdschlüssel.

## 6. Reihenfolge

| Schritt | Plugin | Inhalt |
|---|---|---|
| 1 | Vectura | `ld_vectura_shipping_cost` + Import der Comdatek-Auswertung (500 Aufträge) als Startdaten |
| 2 | Vectura | Zerlegung nach Kostenarten/Verursachern, Deckungs-Heatmap (Material × Längenbereich), Simulation |
| 3 | Mensura | Logistikanteil an Kalkulation/Material/Optionswert, Rechenweg-Schritt, Schnappschuss-Felder, Recht |
| 4 | Vectura + Mensura | Vorschlags-API, Karte „Vorschlag übernehmen“, Hysterese |
| 5 | Workflow (künftig) | Rechnungsabgleich schreibt Ist-Kosten (Rang 1) |

## 7. Offene Fragen

1. ~~Anrechnung~~ → **getrennt rechnen** (07.11.2026).
2. Warnschwelle Logistikanteil am VK (Vorschlag 15 %)? Ab wann sichtbarer Sperrgutzuschlag oder Angebot?
3. Zeitraum für Vorschläge: rollierend 3 Monate (Vorschlag) oder 6 Monate?
4. Sollen die sichtbaren Verpackungszuschläge gesenkt werden (Idee 3.5)?
5. GLS/DPD-Tarife der internen Produktion und Kosten der eigenen Verpackung je Längenstufe
6. Verursacher-Tabelle (Abschnitt 2): Warum gehen die Material-Zeilen nicht auf die Kopfzahlen auf (3.811 € statt
   4.236,80 € Kosten, 12.218 € statt 13.048,70 € Erlös)? Bei der nächsten Auswertung mit Kontrollsummen prüfen.
7. ~~Express-Mindestbeträge~~ → entfallen (03.12.2026, kein Mindestbetrag, siehe 8 V4). Alt: Express-Mindestbeträge (3.3 c): Minimum 18,75 € (48h) bzw. 25 € (24h) liegt über dem Bedarf je Bestellung
   (18,30 € bzw. 22,70 €). Minimum auf den Bedarf senken oder bewusst höher lassen? Herleitung der Spalte
   „je Bestellung“ ergänzen.
8. **Je Artikelgruppe entschieden** (03.12.2026). Neu offen: Die Logistikpauschale soll sich **anteilig auf andere
   Optionen umlegen** lassen, damit der Preisanstieg nicht so deutlich wird („muss noch genauer durchdacht werden“).
   Vorschlag für die nächste Runde: je Artikelgruppe ein Anteil am Grundpreis und je Option ein Prozentsatz, zusammen
   100 %, mit Vorschau in Mensura (3.4, Regel 1).
9. **Produktionszeit-Aufschlag** (03.12.2026): variabel je Position als % der Position, € je m² der Position oder
   € je Stück, gewählt über die Artikeloption; kein fester Mindestbetrag. Zuständig Mensura (Kalkulation); Vectura
   bekommt den Aufschlag getrennt im Schnappschuss (Abschnitt 5) und misst die Erlöse.
10. **Versand und Verpackung je Sendungsgruppe** (Lieferant, Produktionszeit, Adresse) als Pauschale:
    KONZEPT.md 9.1.

## 8. Vorschläge zur Umlage (Wunsch des Benutzers, 03.12.2026)

Der Benutzer hat entschieden: Die Logistikpauschale gilt **je Artikelgruppe** und soll sich **anteilig auf andere
Optionen** umlegen lassen, damit der Preisanstieg nicht auffällt. Das Wie bespricht er später und wünscht dafür
Vorschläge. Hier sind sie, jeweils mit Beispiel. Umgesetzt wird nichts, bevor er sich entschieden hat.

**V1 – Grundanteil im Grundpreis der Artikelgruppe** (Tabelle 3.3 a)
Bleibt wie vorgeschlagen: € je m² bzw. % vom EK im Grundpreis, ohne eigene Option. Dieser Anteil ist klein
(0,16–4,88 €/m²) und fällt im Grundpreis nicht auf.

**V2 – Sperrgutanteil auf drei Stellen verteilen** (Tabelle 3.3 b)
Statt eines Satzes auf der Fläche wird der Anteil gestreut:
- 50 % als gleitende Rampe auf das **Format** (längste Seite 1.000 → 1.400 mm),
- 30 % auf die Option **Materialstärke** (dicke Platten verursachen das Sperrgut),
- 20 % auf die **Mengenstaffel** (Preis je Stück ab 2 Stück).

Beispiel Hartschaum 5 mm, 1.500 × 1.000 mm, Restbedarf nach V3 6,81 €/m² × 1,5 m² ≈ 10,22 €:
- Format: +5,11 €
- Stärke: +3,07 €
- Menge: +2,04 €

Keine Stelle steigt um mehr als etwa 5 €. Mensura zeigt die Summe in der Vorschau (3.4 Regel 1).

**V3 – Neuen sichtbaren Überlängen-Zuschlag anrechnen** (neu durch KONZEPT.md 9.2)
Seit dem 03.12.2026 zahlt der Kunde bei Platten ab 1.200 mm sichtbar +15 € (AT +27 €). Dieser Zuschlag deckt
genau das Sperrgut. Vorschlag: Er wird – abweichend von „getrennt rechnen“ in §1 – auf den Sperrgutanteil
angerechnet, sonst zahlt der Kunde das Sperrgut doppelt.
- Hartschaum/Stadur 1.200–2.449 mm: Bedarf 36,19 € je Position − 15 € = **21,19 €**, also ca. **6,81 €/m²** statt
  11,63 €/m². Grundlage ist eine Durchschnittsfläche von 3,11 m².
- Acryl 1.200–2.449 mm: 29,77 € − 15 € = **14,77 €** je Position.
- Banner/Textil: kein Zuschlag, da Banner gerollt wie Folie gehen; der Anteil bleibt wie in 3.3 b.

**V4 – Expressanteil über die Produktionszeit-Option** (Tabelle 3.3 c)
Mensura bietet je Optionswert % / € je m² / € je Stück ohne Mindestbetrag an (entschieden 03.12.2026). Offene
Frage 7 ist damit erledigt: Es gibt keine Minima mehr. Damit kleine Aufträge unter 1 m² gedeckt bleiben, gilt der
Expressanteil als **% der Position**. Vectura rechnet den Prozentsatz je Produktionszeit aus den Ist-Kosten, sobald
§4 läuft. Bis dahin bleibt der €/m²-Satz aus 3.3 c.

**V5 – Grenzen**
- Warnung ab 15 % Logistikanteil am VK (offene Frage 2).
- Startwerte direkt setzen, danach Hysterese (3.4 Regel 6).
- Bei mehr als 15 % lieber ein Angebot oder ein sichtbarer Sperrgutzuschlag.

**Entschieden (03.12.2026):** V1–V4 wie vorgeschlagen („Gute Idee … müsste man mal testen“), V3 ja („sonst zahlt
der Kunde doppelt“). Gegenrechnung als Beleg: Abschnitt 9.

**Ursprünglich zu entscheiden:**
- Sollen V2 und V3 so umgesetzt werden?
- Ist die Verteilung 50/30/20 richtig, oder soll der Sperrgutanteil nur auf das Format gehen?
- Soll die Anrechnung (V3) nur für Sperrgut gelten oder auch für die Inselpauschale?

## 9. Gegenrechnung an Beispielbestellungen (Beleg, 03.12.2026)

Sechs typische Bestellungen aus den Verursachern in Abschnitt 2 und 3.3. Gerechnet wird mit V1–V4 und mit dem
sichtbaren Überlängen-Zuschlag (V3, angerechnet).

Grundlagen:
- **Kosten Lieferant** = Grundpaket 5,90 € + Sperrgut (aus 3.3 b zurückgerechnet: Hartschaum ≈ 28,95 €,
  Acryl ≈ 23,82 €) + Express-Service (24h 20 €).
- **Ziel** = Kosten × 1,25.
- **Deckung** = Logistik gesamt ÷ Kosten. Das Ziel ist 1,25.

> **Vorbehalt:** Die Netto-VK sind Annahmen (Hartschaum 28 €/m², Acryl 65 €/m², Aluverbund 40 €/m², Folie 13,65 €/m²,
> mindestens 1 m²). Die echten VK aus Mensura sind angefragt. Die Rohdaten (CSV) der 500 Aufträge liegen nicht im
> Repository; für einen Beleg mit echten Bestellungen die Auswertung `docs/werkzeuge/comdatek-auswertung.js` neu laufen
> lassen.

| Bestellung | Kosten Lieferant | Ziel ×1,25 | sichtbar Überlänge (V3) | unsichtbar V1 Grund | V2 Sperrgut (Format/Stärke/Menge) | V4 Express | Logistik gesamt | Deckung | unsichtbar in % vom VK |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| A Aluverbund 3 mm, 1 × 1.000 × 700, Standard | 0,00 € | 0,00 € | – | 0,11 € | – | – | 0,11 € | ∞ | 0,3 % |
| B Hartschaum 5 mm, 2 × 1.500 × 1.000, Standard | 34,85 € | 43,56 € | 15,00 € | 4,80 € | 20,43 € (10,21 €/6,13 €/4,09 €) | – | 40,23 € | 1,15 | 30,0 % |
| C Acryl 3 mm, 1 × 1.400 × 1.000, Standard | 29,72 € | 37,15 € | 15,00 € | 5,87 € | 14,77 € (7,38 €/4,43 €/2,95 €) | – | 35,64 € | 1,20 | 22,7 % |
| D Folie mit Druck, 10 m² auf Rolle, Standard | 5,90 € | 7,38 € | – | 4,30 € | – | – | 4,30 € | 0,73 | 3,2 % |
| E Hartschaum 5 mm, 1 × 1.500 × 1.000, 24h Express | 54,85 € | 68,56 € | 15,00 € | 2,40 € | 10,21 € (5,11 €/3,06 €/2,04 €) | 6,27 € | 33,88 € | 0,62 | 45,0 % |
| F Hartschaum 5 mm, 1 × 800 × 600, Standard | 5,90 € | 7,38 € | – | 0,77 € | 0,45 € (0,23 €/0,14 €/0,09 €) | – | 1,22 € | 0,21 | 4,4 % |

Sichtbar kommen getrennt gerechnet hinzu, ohne Anrechnung:
- Versandpauschale 11,90 €.
- Verpackung nach Staffel: A 17 €, B 27 €, C 24 €, D 0 €, E 27 €, F 7 €.

**Was die Rechnung zeigt:**
1. **Große Platten (B, C) kommen nahe ans Ziel** (Deckung 1,15–1,20). V3 (Überlänge angerechnet) und V2 tragen den
   größten Teil. Ohne V3 müsste der unsichtbare Sperrgutanteil 11,63 statt 6,81 €/m² betragen. Bei B zahlte der Kunde
   dann 15 € sichtbar plus 34,89 € unsichtbar, also das Sperrgut doppelt.
2. **Der unsichtbare Anteil ist bei großem Hartschaum hoch**: 30 % vom angenommenen VK. Das liegt über der
   Warnschwelle von 15 %. Mit echten VK kann das deutlich weniger sein. Bleibt es darüber, ist ein höherer
   **sichtbarer** Sperrgutzuschlag ehrlicher als ein unsichtbarer (Frage LP-4).
3. **Kleine Standardaufträge (D, F) liegen einzeln unter dem Ziel** (0,21–0,73). Das ist gewollt: Der Grundanteil V1
   ist nach Warenwert über alle Aufträge verteilt, nicht je Auftrag. In Summe deckt er das Grundpaket × 1,25
   (1.821 € × 1,25 = 2.276 € in 8 Monaten).
4. **Express bei kleinen Positionen (E) ist nicht gedeckt** (0,62). Mit V4 als €/m² kommen nur 6,27 € herein, gebraucht
   werden 25 € für den Service. Der Produktionszeit-Aufschlag zählt laut Mensura nicht als Logistik-Erlös. Abhilfe:
   den Expressanteil als **€ je Position** (24h 15,61 €, 3.3 c) statt €/m² führen. E käme so auf 0,79 (Frage LP-3).
5. **Im Schnitt** (Gewichtung nach Fallzahlen in 3.3): Mit V3 kommen rund 41 Überlängen-Fälle × 15 € = **615 €** in
   8 Monaten sichtbar herein. Um diesen Betrag sinkt der unsichtbare Bedarf, von 5.296 € auf etwa **4.680 €**.

### 9.1 Nachrechnung mit echten VK aus Mensura (03.12.2026)

Die Netto-VK stammen von Mensura, Stand Testdaten: Wiederverkäufer, Standard-Lieferzeit, über die Store-API gerechnet.
Für E rechnet die Nachrechnung mit Express 3 AT, weil es 24h für Hartschaum nicht gibt; Lieferanten-Service Eil
12 €, Expressanteil je Position 6,29 € (LP-3 a).

| Bestellung | Netto-VK (Mensura) | Kosten Lieferant | Überlänge sichtbar | unsichtbar V1–V4 | Deckung | unsichtbar in % vom VK | heute schon im VK (Comdatek-Preisanteil) |
|---|---:|---:|---:|---:|---:|---:|---:|
| A Aluverbund 3 mm, 1 × 1.000 × 700 | 25,24 € | 0,00 € | – | 0,11 € | – | 0,4 % | 0,50 € |
| B Hartschaum 5 mm, 2 × 1.500 × 1.000 | 83,31 € | 34,85 € | 15,00 € | 25,23 € | 1,15 | 30,3 % | 18,78 € |
| C Acryl 3 mm, 1 × 1.400 × 1.000 | 93,35 € | 29,72 € | 15,00 € | 20,64 € | 1,20 | 22,1 % | 18,28 € |
| D Folie mit Druck, 10 m² Rolle | 132,80 € | 5,90 € | – | 4,30 € | 0,73 | 3,2 % | – |
| E Hartschaum 5 mm, 1 × 1.500 × 1.000, Express 3 AT | 52,16 € | 46,85 € | 15,00 € | 18,91 € | 0,72 | 36,2 % | 9,39 € |
| F Hartschaum 5 mm, 1 × 800 × 600 | 16,67 € | 5,90 € | – | 1,22 € | 0,21 | 7,3 % | nicht trennbar |

**Neu erkannt:**
1. **Die heutigen VK enthalten schon einen Logistikanteil.** Er ist bei Comdatek als Preisanteil eingerechnet,
   bei B 18,78 € (6,26 €/m²) und bei C 18,28 € (13,06 €/m²). V1–V4 **ersetzen** diesen Anteil, sie kommen nicht
   oben drauf. Der Preis steigt nur um die Differenz: B +6,45 € (+7,7 %), C +2,36 € (+2,5 %), E +9,52 € (+18 %).
   A, D und F würden günstiger oder bleiben gleich.
2. **Die Prozentwerte bleiben fast gleich**, weil die angenommenen VK nahe an den echten lagen. Das Urteil aus 9
   gilt deshalb weiter: Große Platten kommen nahe ans Ziel, kleiner Express und kleine Aufträge liegen einzeln
   darunter.
3. **Express:** Der heutige Aufschlag für Express 3 AT liegt bei ≈ 10,50 € (`productionTimeSale`). Rechnete man ihn
   als Logistik-Erlös an, käme E auf eine Deckung von (33,91 + 10,50) / 46,85 = **0,95**. Mensura rechnet ihn aber
   bewusst getrennt (Mensura 7.2).
4. **F** (Mindestpreis greift): Den Logistikanteil kann man dort nicht herausrechnen. Kleine Platten zahlen ihren
   Anteil über den Mindestpreis.

Alle Werte sind Testdaten. Endgültig gilt das erst mit den echten Gewerbe-Preisen aus dem Sortiment-Import und
einer neuen Comdatek-Auswertung (Fragenkatalog F1).

### 9.2 Entscheidungen Runde 5 (03.12.2026)

| Frage | Entscheidung | Wirkung |
|---|---|---|
| LP-1 Warnschwelle | **15 %** unsichtbarer Anteil am Netto-VK der Position | Mensura warnt in Vorschau und Rechenweg |
| LP-2 über der Schwelle | **sichtbaren Sperrgutzuschlag erhöhen** (z. B. Überlänge 25 € statt 15 €) | Der unsichtbare Sperrgutanteil Hartschaum 1.200–2.449 mm sinkt auf (36,19 − 25) / 3,11 m² ≈ **3,60 €/m²**. Beispiel B: unsichtbar 4,80 + 10,80 = 15,60 € = 18,7 % vom VK (vorher 30 %) |
| LP-3 Express | **fester Anteil je Position**: 24h 15,61 €, 48h 6,93 €, Eil 6,29 € | am Optionswert der Lieferzeit in Mensura, getrennt vom `productionTimeSale` |
| LP-4 Zeitraum | **rollierend 3 Monate** | Vorschlags-API Vectura |
| LP-5 Verpackung | **sichtbare Staffel um 10–20 % senken**, Rest unsichtbar | erst zusammen mit den Logistikanteilen in Mensura scharf schalten, damit die Erlöse nicht vorher fehlen |

Abgestimmt mit Mensura (03.12.2026), dort ohne Codeänderung:
- **LP-1:** Die Schwelle steht in `LdMensura.config.logisticsWarnPercent` (Vorgabe 15).
- **LP-2:** Mensura übernimmt den niedrigeren Sperrgutanteil über die Vorschlagskarte.
- **LP-3:** Der Expressanteil ist bei Mensura eine Logistikregel `costType = express`, `form = per_position` am
  Optionswert der Lieferzeit. Die Vorschlags-API von Vectura liefert ihn so: `costType express`,
  `proposal.form per_position`, `cause.deliveryKey`.
- **LP-5:** Mensura-Schritt 3 ist umgesetzt, es fehlen nur die Daten.

**Reihenfolge** (Vorschlag Mensura, **entschieden 04.12.2026: so**, LP-10 a):
1. Sortiment-Import mit echten VK **ohne** Logistikanteil im Preisanteil. Sonst zählt die Pauschale doppelt, weil sie
   heute in den Comdatek-Test-VK steckt.
2. Vectura-Vorschläge in Mensura übernehmen.
3. LP-5 und LP-2 bei Vectura scharf schalten. Die Tarifänderungen bei Vectura (Überlänge 25 €, Staffel −15 %) kommen gemeinsam
mit Mensura-Schritt 3 (Logistikanteil) und nicht vorher.

### 9.3 Entscheidungen Runde 6 (04.12.2026)

Grundlage ist die Auswertung echter Comdatek-Bestellungen. Die Einzelzahlen liegen nur lokal und nicht im Repository
(F3 a).
- **LP-7 b:** Die Überlänge gilt **auch für Aluverbund**. Die Überdeckung bei Alu ist gewollt, sie gleicht Gruppen
  unter dem Ziel aus.
- **LP-8 b:** Der Grundanteil V1 für kleine Platten und Folie **bleibt**, weil er im Schnitt gedeckt ist. Die
  Vorschlags-API meldet einzelne Gruppen unter dem Ziel weiterhin, ändert aber nichts von selbst.
- **LP-9 b:** Für die interne Produktion bleibt es bei **Pauschale und Staffel wie heute** (Variante A in §10). Es gibt
  keinen unsichtbaren Logistikanteil und keine Überlänge für Rollen. Die Unterdeckung bei langen Rollen wird bewusst
  hingenommen. Vectura misst die Ist-Kosten trotzdem, sobald GLS-/DPD-Rechnungen erfasst werden.
- **LP-10 a:** Reihenfolge wie in §9.2. Vectura ändert die Tarife (Überlänge 25 €, Staffel −15 %) erst, wenn der
  Sortiment-Import und Mensura-Schritt 3 stehen.

## 10. Versandkosten der internen Produktion – Vorschlag (für den Benutzer, 03.12.2026)

Heute läuft alles über die Versandpauschale von 11,90 €. Der Benutzer fragt, wie man es am besten löst: mit einer
Pauschale, einem Logistikzuschlag oder mit echten Carrier-Tarifen plus Verpackung. Hier sind drei Varianten mit
Beispielrechnung.

**Annahmen**, bis eure GLS/DPD-Verträge vorliegen (alle Werte netto):
- **Paket:** 6,50 € je Paket. Bei DPD kommen 31 % Energie und 3,5 % Emergency hinzu, also × 1,345.
- **Überlänge:** DPD berechnet ab 120 cm einen NC-Zuschlag von 7,50 €. Bei GLS beginnt die Überlänge ab 150 cm.
- **Eigene Verpackung:** Karton 1,50 €, Rollenhülse 1,6 m 4,50 €, Plattenkarton mit Kantenschutz bis 1.000 mm 6,00 €.
- **Packzeit:** 5 Minuten zu 40 €/h, also 3,33 €.

| Beispiel (interne Produktion) | eigene Kosten | A heute: 11,90 € (+ Staffel bei Platten) | B: A + unsichtbarer Logistikanteil | C: echte Tarife + Verpackung + 25 % |
|---|---:|---:|---:|---:|
| 1 Folie 3 m² flach im Karton, 2 kg | 8,74 + 4,83 = **13,57 €** | 11,90 € → Deckung 0,88 | 11,90 + 5,06 € unsichtbar → 1,25 | **16,96 €** sichtbar |
| 2 Banner 3 × 1 m gerollt (Rolle 1,6 m), 4 kg | 18,83 + 7,83 = **26,66 €** | 11,90 € → Deckung **0,45** | 11,90 + 21,43 € unsichtbar → 1,25 | **33,33 €** sichtbar |
| 3 20 PVC-Schilder 1.000 × 700, 12 kg (2 Pakete) | 17,48 + 9,33 = **26,81 €** | 11,90 + 17,00 € Staffel → Deckung 1,08 | 28,90 + 4,61 € unsichtbar → 1,25 | **33,51 €** sichtbar |

**Vor- und Nachteile:**

| | A Pauschale (heute) | B Pauschale + Logistikanteil | C echte Tarife + Verpackung |
|---|---|---|---|
| Kunde sieht | 11,90 €, bei Platten die Staffel | dasselbe | je Bestellung einen anderen Betrag |
| Deckung | Rollen und kleine Folienaufträge nicht gedeckt | jede Gruppe ≈ 1,25 | immer 1,25 |
| Aufwand | keiner | Vectura misst die Ist-Kosten, Mensura übernimmt die Vorschläge (wie bei Comdatek) | Carrier-Tarife pflegen, Energiezuschläge monatlich nachziehen |
| Risiko | Verlust bei langen Rollen | unsichtbarer Anteil über 15 % (dann sichtbar, LP-2) | Kunden vergleichen und brechen ab, die Preise schwanken |

**Empfehlung: B**, also dasselbe Modell wie bei Comdatek. **Entschieden 04.12.2026: A** (LP-9 b, §9.3).
- Die Pauschale von 11,90 € und die Staffel bleiben sichtbar.
- Den Rest holt ein unsichtbarer Logistikanteil je Material. Vectura schlägt ihn aus den echten GLS/DPD-Kosten vor, sobald die Rechnungen erfasst werden.
- Die echten Carrier-Tarife (C) nutzt Vectura **intern** als EK-Regeln für die Deckung, nicht als Kundenpreis.
- **Zusatz für lange Rollen** (Beispiel 2, Deckung 0,45): Die Überlänge gilt heute nur für Platten. Rollen über 1.200 mm lösen bei DPD aber genauso den NC-Zuschlag aus. Vorschlag: Der Überlängen-Zuschlag gilt auch für `roll` ab 1.200 mm Rollenbreite, oder der Anteil wird bei Banner unsichtbar über den Logistikanteil geholt.
