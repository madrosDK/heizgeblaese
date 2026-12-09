## 2.17
- Fehler der Version 2.16 beim Anwenden der Konfiguration behoben: keine Kollision mehr zwischen Farben der alten AUS-Aktion 0 und der neuen AUS-Aktion 4.
- Keine automatische Migration oder Loeschung von Schaltpunkten/Aktionen. Bestehende Wochenplaene und alle Zeitangaben bleiben unberuehrt.
- Fehlende Aktion 4 wird mit einer eindeutigen Farbe angelegt; bereits vorhandene Aktionen werden nicht erneut ueberschrieben.
- Bei neuen Wochenplaenen werden Stufen 1 bis 3 und AUS (4) angelegt.

## 2.16
- Fehler beim Uebernehmen der Konfiguration behoben: Wochenplan-Aktions-IDs muessen groesser als 0 sein.
- AUS verwendet jetzt ID 4, Stufe 1/2/3 behalten ihre bisherigen IDs.
- Vorhandene AUS-Schaltpunkte mit alter ActionID 0 werden gezielt auf 4 migriert; alle Zeitangaben und Stufen-Schaltpunkte bleiben erhalten.
- Die alte Aktion 0 wird nur bei nachgewiesener Existenz und ohne verbliebene Referenzen entfernt.

## 2.15
- Optionale Vorlauf- und Ruecklauftemperatur der gemeinsamen Pumpe als Links auf bestehende Float-Variablen.
- Je Heizgeblaese Frostschutz Ein/Aus mit nativem ~Switch-Profil. Temperaturgrenzen im Konfigurationsformular.
- Bei Aktivierung sofort Ventil auf 100 % und Pumpe EIN; Frostschutz bleibt bis zur oberen Temperaturgrenze aktiv, danach erneute Aktivierung bei Unterschreiten der unteren Grenze.
- Schutz wird ausgeloest, wenn mindestens einer der zugeordneten Vor-/Ruecklaufsensoren zu kalt ist, und erst beendet, wenn alle vorhandenen Sensoren warm genug sind.
- Frostschutz hat Vorrang vor normaler Ventilsteuerung und wird in der Pumpenbedarfsermittlung beruecksichtigt. Keine zusaetzlichen Messwertkopien.

## 2.14
- Fehler beim Uebernehmen der Konfiguration behoben: Die alte AUTO-Assoziation (Wert 3) wird nur geloescht, wenn sie in HGC.Mode tatsaechlich existiert.
- Keine Aenderungen an Wochenplaenen, Vorheizauftraegen, Geraetezuordnungen oder der Ventilsteuerung.

## 2.13
- Ventiloeffnung je Geblaese als Link zur originalen Ventilpositionsvariable im WebFront anzeigen.
- Link fuer Bedienung deaktiviert; Originalvariable und Ventilsteuerung bleiben unveraendert.
- Keine neue Messwertvariable; bestehende Archivdaten bleiben erhalten.

## 2.12
- Betriebsart AUTO (ohne Funktion) vollstaendig aus dem Bedienprofil entfernt; bestehender AUTO-Zustand wird auf AUS umgestellt.
- Luefterstufe direkt bei Betriebsart AUS waehlbar: schaltet automatisch auf Manuell statt Fehlermeldung.
- Bestehende Wochenplaene, Vorheizauftraege und Variablen bleiben erhalten.

## 2.11
- Betriebsart, Luefterstufe, Vorheizen und Zeitstatus sind direkte Modulvariablen im jeweiligen Heizgeblaese-Dummy; keine Selbst-Links mehr.
- Pumpendiagnose und letzte Fehlermeldung direkt im Pumpenbereich.
- Bereits bestehende Variablen werden mit unveraenderter ID an die neue Position verschoben, damit Archivhistorie, Aktionen und Werte erhalten bleiben.
- Nur externe Sensor-/Pumpenvariablen werden weiterhin verlinkt.
- Alte Selbst-Links werden gezielt entfernt; Wochenplaene und externe Originale bleiben unveraendert.

## 2.10
- Vorheizen nutzt das native IP-Symcon-Boolean-Profil `~Switch` mit Standardfarben statt des eigenen Profils.
- Bereits bestehende Vorheizvariablen werden beim Update auf `~Switch` umgestellt.
- Keine Aenderungen an Vorheizplanung, Wochenplaenen, Ventilen oder Pumpe.

## 2.9
- Vorheizen je Geblaese jetzt als echter Boolean-Schalter Aus/An im WebFront.
- Einmalige Migration des alten Integer-Buttons ohne Loeschen der gespeicherten Vorheizplanung.
- Zeitfenster und zwei Vorheizstufen weiterhin nur in der Konfiguration.

## 2.8
- Einmaliges Vorheizen mit zwei direkt aufeinanderfolgenden Phasen je Geblaese.
- Beginn, Umschaltzeit, Ende und beide Stufen nur in der Konfiguration.
- Phase 2 uebernimmt ohne Unterbrechung; zum Ende Rueckkehr zum regulaeren Modus.
- Alte bereits geplante Vorheizauftraege aus v2.7 laufen unveraendert zu Ende.
- Bereits konfigurierte Phase 1 bleibt beim Update erhalten.

## 2.7
- Pro Heizgeblaese einmaliger WebFront-Button Vorheizen fuer den naechsten Tag.
- Beginn, Ende und Heizstufe ausschliesslich im Konfigurationsformular.
- Unabhaengige, persistente Einmalplanung ohne Veraenderung des Wochenplans; nach Ablauf Rueckkehr zum regulaeren Betrieb.
- Geplante Vorheizung kann pro Heizgeblaese abgebrochen werden.

# Changelog

## 2.5
- Fehler in der Variablenzuordnung bei dynamisch konfigurierten Heizgeblaesen behoben.
- Geraeteausgaenge und Ventil werden ausschliesslich aus der Fans-Konfigurationsliste gelesen.
- Behebt Warnungen zu nicht vorhandenen Eigenschaften wie WorkshopOut1 und WorkshopValve.
- Keine Aenderung an Wochenplaenen, Variablenstruktur oder Schaltfolge.

## 2.4
- Optionale Ruecklauftemperatur (Float) je Heizgeblaese in der Konfigurationsliste.
- Anzeige als direkter Link auf die Originalvariable inklusive bestehender Archivhistorie.
- Keine neue Messwertvariable und keine Aenderung an der Heiz- oder Pumpensteuerung.

## 2.3
- Ventil-Istposition aus dem WebFront entfernt.
- Bereits vorhandene Istpositions-Links werden beim Update geloescht; die Originalvariablen bleiben unveraendert.
- Ventilsteuerung und sonstige Anzeigen unveraendert.

## 2.2
- Heizgeblaese dynamisch per Konfigurationsliste statt fest Werkstatt/Garage.
- Gemeinsame Pumpe fuer alle konfigurierten Geblaese.
- Ventiloeffnung pro Stufe fest in der Konfiguration, keine manuelle Ventil-Sollwertvariable mehr.
- Bestehende Werkstatt/Garage bei Migration in Listenansicht uebernehmen.
- Native Wochenplaene und bisherige Kennungen erhalten.
- Alte Profilvariablen und ueberfluessige Anzeigen aufraeumen.
