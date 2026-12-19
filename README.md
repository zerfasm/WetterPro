# Wetter Pro – Wettermodul für IP-Symcon

Wetter Pro führt die Daten deiner eigenen Wetterstation mit Profi-Wetterdaten für deinen Standort zusammen. Es zeigt alles in einer Kachel mit Piktogrammen. Zusätzlich legt es Variablen und Auslöser für die Hausautomation an.

## Funktionen

* **Eigene Wetterstation** auf drei Wegen:
  * vorhandene Variablen zuordnen (z. B. HomeMatic, Ecowitt-Modul, KNX)
  * WebHook für Ecowitt/Froggit oder das Wunderground-Protokoll
  * Weather Underground PWS (mit API-Key)
* **Netatmo:** eigene Netatmo-Station (OAuth) oder der Median der öffentlichen Netatmo-Stationen im Umkreis
* **Profi-Daten**, kostenlos und ohne Key:
  * Open-Meteo (DWD ICON, ECMWF u. a.)
  * Bright Sky (DWD Open Data: Messstationen, MOSMIX, Warnungen, Radar)
* **Optional mit API-Key** (alle mit kostenlosem Kontingent): meteoblue, OpenWeatherMap, Tomorrow.io, Visual Crossing, Pirate Weather. Jeder Dienst ist als Vorhersageanbieter und als Quelle je Wert wählbar.
* **Datenquelle je Wert** (Temperatur, Feuchte, Druck, Wind, Regen, Strahlung, UV, Wetterzustand): Für jeden Wert legst du eine Quelle und eine Ausweichquelle fest. Dazu kommen eine Plausibilitätsprüfung und die Erkennung veralteter Stationsdaten.
* **Kachel-Hintergrund hell, dunkel oder automatisch** (hell am Tag, dunkel nachts), umschaltbar direkt in der Kachel
* **Bildstil A:** 3D-Wetterbilder (Microsoft Fluent 3D)
* **Bildstil C/D: eigene Bildersammlung**, auf Wunsch mit Foto-Hintergrund. Lege die Bilder in `<Symcon>/media/wetterpro/icons` oder einen eigenen Ordner. Erkannt werden die üblichen Dateinamen (sunny, clear, partlycloudy, cloudy, rain, showers, tstorms, snow, foggy, nt_clear, nt_rain …) und die Weather-Channel-Nummern 0–47. Fehlt ein Bild, wird das 3D-Bild verwendet.
* **Bildstil B:** 3D-Wetterbilder plus Foto-Hintergrund je Wetterlage in der Aktuell-Karte. Die Fotos kommen aus einem Ordner, standardmäßig `<Symcon>/media/wetterpro`. Benenne sie `klar-tag`, `klar-nacht`, `wolkig-tag`, `wolkig-nacht`, `bedeckt`, `nebel`, `regen`, `gewitter` und `schnee` (.jpg, .png oder .webp, je ca. 300 KB). Nutze nur eigene Fotos oder Fotos mit passender Lizenz, z. B. von Pexels.
* **Vorhersage** für 1–16 Tage mit Piktogrammen. In der Kachel lässt sich die Zahl der Tage umschalten.
* **DWD-Unwetterwarnungen:** amtlich, mit Warnstufe und Benachrichtigung per Visualisierung, E-Mail oder Skript.
* **Zusatzfunktionen**, jede einzeln per Schalter:
  * Regenradar mit Regen-Nowcast (Beginn und Ende)
  * Pollenflug (DWD-Index oder CAMS)
  * UV-Index, Luftqualität (EAQI, PM2.5, PM10, NO₂, O₃), Saharastaub
  * Sonne & Mond (Auf- und Untergang, Dämmerung, Azimut und Höhe, Mondphase)
  * Frost & Glätte, Schneefallgrenze, Gewitterrisiko (CAPE), Blitzortung
  * Taupunkt, gefühlte Temperatur und absolute Feuchte
  * Trends: Temperatur, Luftdrucktendenz, Wetterumschwung, Min/Max mit Uhrzeit
  * Abweichung vom langjährigen Mittel (1991–2020)
  * Biowetter, Migräne-Risiko, Hitze-, Kälte- und Schwülebelastung
  * Garten: Bodentemperatur, Bodenfeuchte, Verdunstung ET₀
  * Schneehöhe und geschätzte Schneelast, Spätfrostwarnung
  * Heizgradtage (VDI 3807) und Heizempfehlung für die Gasheizung
  * Statistik: Regen pro Tag, Woche, Monat und Jahr, Monatsgrafik, Jahresrekorde
* **Darstellung & Qualität (ab v1.6)**, jede Funktion einzeln per Schalter (Formular, Abschnitt 6):
  * Stundentabelle mit Wetterbildern (ab v1.7): Tippe in der Vorhersage auf einen Tag, dann zeigt die Kachel dessen Stunden mit Bild, Temperatur, Regenwahrscheinlichkeit, Regenmenge sowie Wind und Böen. Raster: jede, jede 2. oder jede 3. Stunde. Größe der Stundenanzeige: Normal, Groß (Standard) oder Sehr groß.
  * Stundenprognose als Grafik für 24 oder 48 Stunden, 3, 5 oder 7 Tage: Temperaturkurve, Regenbalken (Deckkraft = Regenwahrscheinlichkeit), Wind und Böen, Nachtbereiche schattiert
  * Animiertes Regenradar: Schleife der letzten 2 Stunden alle 10 min plus 1 Stunde Prognose (gelb markiert). Die Animation läuft per CSS ohne Skript, also auch in der HTML-Box.
  * Mini-Kachel für Handy oder Wand-Tablet: Variable „Wetter kompakt (HTML)“. Für die Kachel-Visualisierung wählst du im Formular, ob die große oder die Mini-Kachel gezeigt wird.
  * Vorhersagegüte: Jeden Tag wird die Prognose vom Vortag (Höchst-, Tiefstwert, Regen ja/nein) mit deiner Station verglichen. Angezeigt werden der mittlere Fehler, die Regen-Trefferquote, eine Tendenz (zu warm oder zu kalt) und die Abweichung Station gegen Modell im Moment. Die Auswertung beginnt am Tag nach der Installation.
  * Ausfallwarnung: Sendet die Station länger als die einstellbare „Prüfzeit“ (Abschnitt 6, Standard 30 min, mindestens das 2–3-fache des Sendeintervalls) nichts, wird die Variable „Wetterstation erreichbar“ false, es erscheint eine Warnung im Meldungs-Log und das Ereignis-Skript bekommt `STATION_OFFLINE`. Die Meldung „sendet wieder Daten“ (`STATION_ONLINE`) ist abschaltbar. Teilpakete der Konsole ohne Außentemperatur lösen keinen Ausfall mehr aus.
* **DWD-Daten (ab v2.0)**, jede einzeln schaltbar:
  * DWD-Radarkarte: echte Radarbilder des DWD (Ebene Niederschlagsradar) über einer Karte (Standard basemap.de grau vom BKG, wahlweise farbig, CARTO, OpenStreetMap oder eigener Kachelserver). Radar-Darstellung wählbar: kompakt, Karte oder beide. Schleife: 2 h gemessen, bis 2 h Radar-Prognose des DWD (alle 15 min), danach bis 3 h Modell-Prognose (ICON über Open-Meteo, stündlich), Schleife der letzten 2 Stunden, Ausschnitt Nah / Region / Deutschland per Knopf. Das bisherige kompakte Radar bleibt wählbar. Die Bilder lädt der Browser direkt vom DWD.
  * Beide Radar-Darstellungen nutzen dieselbe Farbskala des DWD (0,1 bis 150 mm/h, 15 Stufen), damit gleiche Regenmengen gleich aussehen. Das Satellitenbild steht direkt neben dem Regenradar (auf schmalen Bildschirmen darunter).
  * Fertige DWD-Bilder, jeweils einzeln abschaltbar: Radarfilm (Animation der letzten 2 h, Region automatisch aus dem Standort oder wählbar), Wetterkarte „Wetter aktuell“ (Temperaturen und Symbole) und Unwetterkarte (Karte um den Standort mit den Warnungen der Gemeinden oder das fertige Warnbild des Bundeslands). Für jedes Bild ist der Ausschnitt wählbar (Region um den Standort, Bundesland oder Deutschland), zusätzlich kann eine eigene Bildadresse eingetragen werden. In Radarfilm und „Wetter aktuell“ lässt sich der eigene Standort als Punkt einblenden (Lage per Einrichthilfe: ins Bild tippen, Werte ins Formular übernehmen). Bundesland/Deutschland bei Radarfilm und Wetter aktuell sowie 30/100/250 km, Bundesland oder Deutschland bei der Unwetterkarte lassen sich direkt in der Kachel umschalten.
  * Die Kachel ist nach Themen gegliedert: Radar & Niederschlag, Satellit & Wetterkarte, Unwetter & Warnungen, Stationen & Messwerte, Gesundheit/Luft/Pollen sowie Sonne, Garten & Haus.
  * DWD-Stationen in der Nähe mit Abgleich zur eigenen Station
  * Biowetter vom DWD (Regionen A–K, automatisch aus der Pollenregion)
  * UV-Index-Vorhersage vom DWD für 3 Tage (nächster Messort)
  * Rückblick: das Wetter heute vor 1, 5 und 10 Jahren (DWD-Messungen über Bright Sky)
  * Satellitenbild (Meteosat, tagsüber sichtbar, nachts Infrarot) mit Standortmarker
  * DWD-MOSMIX ist als Vorhersageanbieter „Bright Sky (DWD MOSMIX)“ wählbar, der Regen-Nowcast für 2 Stunden kommt aus dem DWD-Radar.
* **Hausautomation:** Bool-Variablen für folgende Funktionen.
  * Sturmschutz
  * Beschattung je Fassade (Sonnenstand und Strahlung)
  * Bewässerungsfreigabe mit Laufzeit
  * Frostschutz
  * Glatteis an der Auffahrt
  * Regen- und Fensterwarnung
  * Lüftungsempfehlung

Alle Standardquellen sind kostenlos und brauchen keinen API-Key.

## Installation

1. Kopiere den Ordner `SymconWetterPro` in das Modulverzeichnis von IP-Symcon:
   * Linux/SymBox: `/var/lib/symcon/modules/`
   * Windows: `C:\ProgramData\Symcon\modules\`

   Alternativ legst du ihn in ein eigenes Git-Repository und fügst ihn über das **Module Control** hinzu.
2. Lade die Module über das Module Control neu oder starte IP-Symcon neu.
3. Lege unter *Instanz hinzufügen* die Instanz **WetterPro** an.
4. Setze den Standort. Bleibt er leer, wird der Standort aus der IP-Symcon *Location Control* verwendet.
5. Ordne die eigene Station zu, wähle die Datenquellen und schalte die gewünschten Funktionen ein. Mit „Verbindung testen“ prüfst du alle Dienste.

Voraussetzung ist IP-Symcon 7.0 oder neuer. Die Kachel nutzt das HTML-SDK der Kachel-Visualisierung. Für das WebFront gibt es zusätzlich die Variable „Wetter (HTML)“.

### Ecowitt / Froggit per WebHook

Stelle in der WS View App unter *Weather Services → Customized* Folgendes ein:

| Einstellung | Wert |
|---|---|
| Protokoll | Ecowitt |
| Server | IP von IP-Symcon |
| Port | 3777 |
| Pfad | `/hook/wetterpro<InstanzID>` |
| Intervall | 60 s |

Im Modul stellst du die Anbindung „Ecowitt / Froggit / WU-Protokoll per WebHook“ ein.

### Alle Stationswerte

Die Kachel „Alle Stationswerte“ zeigt jeden Wert der letzten Stationsanfrage als Liste (Bezeichnung, Typ, Wert in metrischen Einheiten), wie die Variablenansicht in Symcon. Unter 6 → „Alle Stationswerte: welche Werte anzeigen?“ ist jeder Wert einzeln schaltbar (Knöpfe Alle an / Alle aus / Standard). Taupunkt, Hitzeindex, m/s und Beleuchtungsstärke werden berechnet, wenn die Station sie nicht sendet. Zugangsdaten (ID, PASSWORD, PASSKEY) werden nie angezeigt. `WPRO_ShowStationRaw($id)` zeigt die Rohdaten der letzten Anfrage.

### Zusätzliche Stationsvariablen

Unter 3 lassen sich weitere Werte der eigenen Station als Variablen anlegen (Ident `St_…`): Luftdruck absolut, Innentemperatur, Luftfeuchte innen, gefühlte Temperatur, Taupunkt, Hitzeindex, Niederschlag Woche/Monat/Jahr, Gesamtregenmenge, max. Böe heute, Beleuchtungsstärke. Sie werden im Archiv geloggt, wenn unter 10 „Archiv“ eingeschaltet ist.

### Netatmo einrichten

1. Lege auf [dev.netatmo.com](https://dev.netatmo.com) unter *My Apps* eine App an.
2. Erzeuge im Bereich *Token generator* mit dem Scope `read_station` einen Token.
3. Trage Client-ID, Client-Secret und Refresh-Token im Modul ein. Das Modul erneuert den Token danach selbst.

## Ereignis-Skript

Ist ein Skript eingetragen, wird es bei diesen Ereignissen aufgerufen. Es erhält `$_IPS['EVENT']`:

* `DWD_WARNUNG` mit `LEVEL`, `EVENT`, `HEADLINE` und `TEXT`
* `AUTOMATION` mit `TRIGGER` (Storm, Frost, Ice, RainWarn) und `TEXT`, jeweils beim Einschalten
* `SPAETFROST` mit `TEXT`
* `STATION_OFFLINE` und `STATION_ONLINE` mit `TEXT` und `LAST` (Zeitstempel der letzten Daten)

Beispiel:

```php
<?php
if ($_IPS['EVENT'] == 'AUTOMATION' && $_IPS['TRIGGER'] == 'Storm') {
    // Markise einfahren
}
```

## Öffentliche Funktionen

`WPRO_Update($id)`, `WPRO_UpdateForecast($id)`, `WPRO_UpdateWarnings($id)`, `WPRO_UpdateStation($id)`, `WPRO_TestConnection($id)`, `WPRO_ResetStatistics($id)`

## Lizenzen der Bilder

* Fluent Emoji 3D von Microsoft, MIT-Lizenz (`icons/LICENSE-FluentEmoji.txt`)

## Hinweise

* Die Werte für Biowetter, Migräne, Heizempfehlung und Schneelast sind eigene Berechnungen aus Luftdruck, Temperatur und Feuchte. Sie sind keine amtlichen DWD-Produkte.
* Die Statistik zählt ab der Installation mit. Die Jahresrekorde beginnen jedes Jahr neu.
* Pollendaten gibt es nur in der Saison. Die DWD-Region wählst du in der Konfiguration.
* Datenquellen:
  * [Open-Meteo](https://open-meteo.com), Lizenz CC BY 4.0
  * [Bright Sky](https://brightsky.dev) mit Daten des Deutschen Wetterdienstes
  * [DWD Open Data](https://opendata.dwd.de)
