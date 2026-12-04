# Konfiguration und Betrieb

Die Kennung ist ein stabiler interner Ident und darf nur aus Buchstaben, Zahlen und Unterstrich bestehen, beginnend mit einem Buchstaben. Sie sollte nach Anlage nicht geaendert werden. Die Beschriftung kann jederzeit geaendert werden.

Die Relais muessen schaltbare Boolean-Variablen sein. Stufe 1: Ausgang 1 EIN; Stufe 2: Ausgang 2 EIN; Stufe 3: beide EIN. Stufe 0: beide AUS und Ventil 0 %. Bei Bedarf startet die gemeinsame Pumpe vor dem Einschalten der Relais.

Der Wochenplan verwaltet die Zeiten selbst. Aktionen: AUS, Stufe 1, Stufe 2, Stufe 3. Die grafische Editorlogik von IP-Symcon kann bei neuen Bereichen eine angrenzende Stufe fortfuehren; AUS-Schaltpunkte explizit setzen.

**Migration:** Bei einer bestehenden Instanz die angezeigten Zeilen Werkstatt/Garage einmal speichern, damit die Konfiguration in die neue Liste uebernommen wird. Vor dem Speichern sicherstellen, dass beide Zeilen komplett sind.

Die Ruecklauftemperatur wird je Geblaese optional als Float-Originalvariable zugeordnet und im WebFront als Link mit der vorhandenen Archivhistorie angezeigt. Ohne Zuordnung wird kein Link angezeigt.

### Vorheizen (zwei Phasen, nur morgen)
Im Konfigurationsformular je Geblaese: Phase 1 Beginn (`PreheatFrom`), Phase 1 Ende / Phase 2 Beginn (`PreheatTo`), Phase 1 Stufe (`PreheatStage`), Phase 2 Ende (`Preheat2To`), Phase 2 Stufe (`Preheat2Stage`). Gueltige Reihenfolge: Beginn < Wechsel < Ende, innerhalb desselben Tages. Beispiel: 04:00-08:00 Stufe 2, danach 08:00-18:00 Stufe 1. Die Ventilposition folgt automatisch der Stufe. Der WebFront-Schalter **Vorheizen** plant bei **An** beide Phasen ausschliesslich fuer morgen; **Aus** bricht ab. Die normale Wochenplanung bleibt unveraendert, ihre Steuerung wird nach Ende der Vorheizung wieder aktiv. Bereits geplante v2.7-Auftraege bleiben bis zum Ende in ihrer bisherigen Form aktiv.

Der Vorheizschalter im WebFront verwendet das native IP-Symcon-Profil `~Switch` (Standardfarben).

## Variablenstruktur ab 2.11
Betriebsart, Luefterstufe, Vorheizen und Zeitstatus werden als echte Modulvariablen direkt unter dem Heizgeblaese-Dummy gefuehrt. Nur vorhandene externe Temperatur- und Pumpenvariablen werden verlinkt.

### Betriebsart und direkte Stufenwahl (2.12)
Nur AUS, Manuell und Zeitsteuerung stehen zur Verfuegung. Ein historischer AUTO-Wert wird beim Update auf AUS gesetzt. Bei direkter Stufenwahl in AUS schaltet das Modul auf Manuell um; in Zeitsteuerung gilt eine manuelle Stufenwahl bis zum naechsten Schaltpunkt.

### Ventiloeffnung im WebFront
Je Heizgeblaese wird die originale Ventilpositionsvariable als deaktivierter Link „Ventiloeffnung“ angezeigt. Der Link dient nur zur Anzeige und ist im WebFront nicht bedienbar. Die Steuerung erfolgt ausschliesslich ueber das Modul.


## Frostschutz
Pro Geblaese: `FrostOn` (EIN unter, °C) und `FrostOff` (AUS ab, °C), wobei `FrostOff` strikt groesser als `FrostOn` sein muss. Der Schalter im WebFront schaltet die Ueberwachung scharf. Beim Einschalten startet ein Schutzlauf sofort. Der Start nach Schutzlauf-Ende erfolgt automatisch, wenn einer der vorhandenen Sensoren unter die Einschaltgrenze sinkt. Der Schutzlauf endet erst, wenn alle zugeordneten Sensoren mindestens die Abschaltgrenze erreichen. Die Luefterstufe bleibt unveraendert. Pumpen-Vorlauf/-Ruecklauf (PumpSupplyTemp/PumpReturnTemp) sind optionale Anzeigelinks.
