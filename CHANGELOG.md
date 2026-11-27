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
