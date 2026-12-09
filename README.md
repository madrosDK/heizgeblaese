# HeizgeblaeseController v2.17

Ein zentraler Controller fuer beliebig viele dreistufige Heizgeblaese an einer gemeinsamen Pumpe.

## Konfiguration
In der editierbaren Liste Heizgeblaese je Geraet eine eindeutige Kennung, den Anzeigenamen, die zwei schaltbaren Boolean-Relaisvariablen, die schaltbare Ventilposition, optional Vorlauf-, Ruecklauf- und Raumtemperatur sowie die Ventiloeffnung fuer Stufe 1, 2 und 3 hinterlegen. Die Kennung eines bereits eingerichteten Geblaeses nicht aendern, da damit die vorhandenen Variablen und Wochenplaene identifiziert werden.

Bei einer bestehenden Installation mit Werkstatt und Garage werden die vorhandenen Einstellungen in der Konfigurationsansicht zur Uebernahme angeboten. Die Zeilen einmal speichern. Neue Installationen starten mit einer leeren Geblaeseliste.

## Bedienung
Je Geblaese: Betriebsart AUS / Manuell / Zeitsteuerung, Stufe 0 bis 3. Die Oeffnung ist an die Stufe gekoppelt und im Konfigurationsformular festgelegt. Stufe 0 schliesst das Ventil. Zeitsteuerung verwendet den nativen IP-Symcon-Wochenplan (Aktionen AUS, Stufe 1-3). Im Zeitmodus gilt eine manuelle Stufenwahl bis zum naechsten Wochenplan-Schaltpunkt. Bei Betriebsart AUS schaltet die direkte Auswahl einer Luefterstufe automatisch auf Manuell.

## Hinweise
* Alle Geblaese teilen sich eine Pumpe; nur bei ausgeschalteten Geblaesen wird sie ausgeschaltet. Rueckmeldungen muessen korrekt zugeordnet sein.
* Messwertanzeigen verlinken Originalvariablen und deren ggf. vorhandene Archivhistorie. Die Ventil-Istposition wird im WebFront nicht angezeigt. Die originale Ventilvariable bleibt zur Steuerung erhalten.
* Vor dem Update die IP-Symcon-Konfiguration sichern. Alte Zeitfenster- und Ventil-Sollwert-Objekte werden bereinigt, die bestehenden Wochenplaene jedoch nicht automatisch geloescht.
* Ungetestet an realen Shelly-Aktoren. Zuerst Schaltfolge und Pumpenabschaltung unter Aufsicht testen.

### Einmaliges Vorheizen
Je Geblaese in der Konfiguration Beginn, Ende (HH:MM) und Stufe 1-3 festlegen. Im WebFront mit dem Boolean-Schalter **Vorheizen: An** fuer morgen einplanen; **Aus** bricht den Auftrag ab. Der Wochenplan wird nicht geaendert. Nach Ablauf wird der bestehende Betriebsmodus wiederhergestellt. Bei Endzeit vor der Startzeit reicht das Fenster bis in den uebernaechsten Tag.

### Vorheizen im WebFront (v2.10)
Vorheizen wird als Aus/An-Schalter je Geblaese angezeigt. An plant die beiden Phasen fuer morgen, Aus storniert die Planung. Die bestehende Planung bleibt auch beim Update erhalten.

### Schalterprofil (v2.10)
Der Vorheizschalter verwendet das native IP-Symcon-Profil `~Switch` mit dessen Standardfarben. Keine eigenen Farb-Assoziationen. Bestehende Boolean-Variablen werden bei der Konfigurationsanwendung umgestellt.

### Frostschutz (v2.15)
Je Geblaese kann Frostschutz ueber den Schalter **Frostschutz** (`~Switch`) scharfgeschaltet werden. Vor-/Ruecklauf sind vorhandene Float-Variablen; mindestens eine davon muss zugeordnet sein. In der Konfiguration wird die untere Aktivierungs- und obere Abschaltgrenze (z. B. 5/10 °C) pro Geblaese eingestellt.

Bei Umschalten auf **An** wird unmittelbar die Pumpe angefordert und das jeweilige Ventil auf 100 % gesetzt. Sobald beide vorhandenen Messwerte die obere Abschaltgrenze erreicht haben, endet der aktuelle Schutzlauf und Frostschutz bleibt scharf. Bei erneutem Unterschreiten der unteren Grenze an einem der Sensoren wird der Schutz wieder aktiv. **Aus** deaktiviert den Schutz und gibt das Ventil an den normalen Heizbetrieb zurueck. Der Ventilator wird durch Frostschutz nicht eingeschaltet. Ein gemeinsamer Pumpenbedarf mehrerer Geblaese wird beruecksichtigt.

Die gemeinsame Pumpe kann optional zusaetzliche Vorlauf- und Ruecklauftemperaturvariablen im Konfigurationsformular erhalten, die im Pumpen-Dummy als Links erscheinen. Die Temperaturwerte der Pumpe dienen nur der Anzeige; der Frostschutz wertet die dem jeweiligen Geblaese zugeordneten Sensoren aus.

**Sicherheit:** Diese softwarebasierte Regelung ersetzt keinen unabhaengigen, sicherheitsgerichteten Frostschutz. Temperaturwerte werden in der aktuellen Version nicht auf Aktualitaet/Zeitstempel ueberwacht. Bei Sensorausfall waehrend eines aktiven Schutzlaufs wird die Pumpe/100%-Oeffnung weiter angefordert und ein Fehler protokolliert. Vor dem produktiven Einsatz Schaltverhalten mit den realen Aktoren pruefen.

### Wochenplan-Korrektur (v2.17)
Bestehende Wochenplaene werden nicht automatisch migriert. Die alten AUS-Aktionen mit ID 0 und ihre Schaltpunkte bleiben erhalten. Die Aktion AUS mit ID 4 steht als letzte Auswahl bereit und erhaelt eine von allen vorhandenen Aktionsfarben abweichende Farbe. Bereits vorhandene Aktionen werden nicht erneut geschrieben. Bei neuen Wochenplaenen werden Stufe 1/2/3 (ID 1/2/3) und AUS (ID 4) erstellt.
