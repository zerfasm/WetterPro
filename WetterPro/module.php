<?php

declare(strict_types=1);

/**
 * WetterPro – Wettermodul für IP-Symcon
 *
 * Quellen: eigene Wetterstation (Variablen, WebHook im Ecowitt-/WU-Protokoll, Weather Underground PWS),
 * Open-Meteo (Vorhersage, Luftqualität, Pollen, Klima), Bright Sky (DWD: Messstationen, MOSMIX, Warnungen, Radar),
 * DWD Pollenflug-Gefahrenindex, optional OpenWeatherMap.
 */
class WetterPro extends IPSModule
{
    private const WEBHOOK_GUID = '{015A6EB8-D6E5-4B93-B496-0D3F77AE9FE1}';
    private const ARCHIVE_GUID = '{43192F0B-135B-4CE7-A0A7-1475603F3060}';
    private const LOCATION_GUID = '{45E97A63-F870-408A-B259-2933F7EABF74}';

    private const VALUE_KEYS = ['Temperature', 'Humidity', 'Pressure', 'Wind', 'Rain', 'Radiation', 'UV', 'Condition'];
    private const DEFAULT_SOURCES = [
        'Temperature' => ['station', 'dwd'],
        'Humidity'    => ['station', 'model'],
        'Pressure'    => ['station', 'dwd'],
        'Wind'        => ['station', 'model'],
        'Rain'        => ['station', 'model'],
        'Radiation'   => ['station', 'model'],
        'UV'          => ['model', 'station'],
        'Condition'   => ['model', 'dwd'],
    ];

    /** Stationswerte für die Kachel „Alle Stationswerte“: id => [Bezeichnung, Gruppe, Standard an, Typ, Nachkommastellen, Einheit, Rohfelder, Umrechnung, Feld in ReadStation] */
    private const SV_FIELDS = [
        'inTemp'   => ['Innentemperatur', 'Temperatur', true, 'Float', 1, ' °C', ['tempinf', 'indoortempf'], 'f2c', 'inTemp'],
        'temp'     => ['Außentemperatur', 'Temperatur', true, 'Float', 1, ' °C', ['tempf'], 'f2c', 'temp'],
        'feels'    => ['gefühlte Temperatur', 'Temperatur', true, 'Float', 1, ' °C', ['windchillf', 'feelslikef'], 'f2c', 'feels'],
        'dew'      => ['Taupunkt', 'Temperatur', true, 'Float', 1, ' °C', ['dewptf'], 'f2c', ''],
        'heat'     => ['Hitzeindex', 'Temperatur', true, 'Float', 1, ' °C', ['heatindexf'], 'f2c', ''],
        'inHum'    => ['Luftfeuchtigkeit innen', 'Feuchte', true, 'Float', 0, ' %', ['humidityin', 'indoorhumidity'], '', 'inHum'],
        'hum'      => ['Luftfeuchtigkeit außen', 'Feuchte', true, 'Float', 0, ' %', ['humidity'], '', 'hum'],
        'wind'     => ['Windgeschwindigkeit', 'Wind', true, 'Float', 1, ' km/h', ['windspeedmph'], 'mph', 'wind'],
        'windMs'   => ['Windgeschwindigkeit', 'Wind', true, 'Float', 2, ' m/s', ['windspeedmph'], 'mph_ms', ''],
        'gust'     => ['Windböe', 'Wind', true, 'Float', 1, ' km/h', ['windgustmph'], 'mph', 'gust'],
        'gustMs'   => ['Windböe', 'Wind', true, 'Float', 2, ' m/s', ['windgustmph'], 'mph_ms', ''],
        'dir'      => ['Windrichtung', 'Wind', true, 'Integer', 0, '°', ['winddir'], 'dir', 'dir'],
        'windAvg'  => ['Wind Mittel 2 min', 'Wind', true, 'Float', 1, ' km/h', ['windspdmph_avg2m', 'windspdmph_avg10m'], 'mph', ''],
        'dirAvg'   => ['Windrichtung Mittel', 'Wind', true, 'Integer', 0, '°', ['winddir_avg2m', 'winddir_avg10m'], 'dir', ''],
        'gust10'   => ['Böe 10 min', 'Wind', true, 'Float', 1, ' km/h', ['windgustmph_10m'], 'mph', ''],
        'gustMax'  => ['Max. Böe heute', 'Wind', true, 'Float', 1, ' km/h', ['maxdailygust'], 'mph', ''],
        'pressAbs' => ['Luftdruck absolut', 'Luftdruck', true, 'Float', 1, ' hPa', ['baromabsin', 'absbaromin'], 'inhg', 'pressAbs'],
        'press'    => ['Luftdruck relativ', 'Luftdruck', true, 'Float', 1, ' hPa', ['baromrelin', 'baromin'], 'inhg', 'press'],
        'rainNow'  => ['Niederschlag', 'Regen', true, 'Float', 1, ' mm', ['rainin'], 'in', ''],
        'rainRate' => ['Regenrate', 'Regen', true, 'Float', 1, ' mm/h', ['rainratein'], 'in', 'rainRate'],
        'rainEvent' => ['Niederschlag Ereignis', 'Regen', true, 'Float', 1, ' mm', ['eventrainin'], 'in', ''],
        'rainHour' => ['Niederschlag stündlich', 'Regen', true, 'Float', 1, ' mm', ['hourlyrainin'], 'in', ''],
        'rainDay'  => ['Niederschlag täglich', 'Regen', true, 'Float', 1, ' mm', ['dailyrainin'], 'in', 'rainDay'],
        'rainWeek' => ['Niederschlag wöchentlich', 'Regen', true, 'Float', 1, ' mm', ['weeklyrainin'], 'in', 'rainWeek'],
        'rainMonth' => ['Niederschlag monatlich', 'Regen', true, 'Float', 1, ' mm', ['monthlyrainin'], 'in', 'rainMonth'],
        'rainYear' => ['Niederschlag Jahr', 'Regen', true, 'Float', 1, ' mm', ['yearlyrainin'], 'in', 'rainYear'],
        'rainTotal' => ['Gesamtregenmenge', 'Regen', true, 'Float', 1, ' mm', ['totalrainin'], 'in', ''],
        'rad'      => ['Sonneneinstrahlung', 'Strahlung & UV', true, 'Float', 1, ' W/m²', ['solarradiation'], '', 'rad'],
        'uv'       => ['UV', 'Strahlung & UV', true, 'Integer', 0, '', ['uv', 'UV'], '', 'uv'],
        'lux'      => ['Beleuchtungsstärke', 'Strahlung & UV', true, 'Float', 0, ' lx', ['lux', 'light'], '', 'lux'],
        'lDist'    => ['Blitz Entfernung', 'Blitz', true, 'Float', 0, ' km', ['lightning'], '', 'lDist'],
        'lCount'   => ['Blitze', 'Blitz', true, 'Integer', 0, '', ['lightning_num'], '', 'lCount'],
        'lTime'    => ['letzter Blitz', 'Blitz', true, 'String', 0, '', ['lightning_time'], 'unix', ''],
        'date'     => ['Datum', 'Technik', false, 'String', 0, '', ['dateutc'], 'date', ''],
        'soft'     => ['Software Typ', 'Technik', false, 'String', 0, '', ['softwaretype', 'stationtype'], 'str', ''],
        'model'    => ['Modell', 'Technik', false, 'String', 0, '', ['model'], 'str', ''],
        'action'   => ['Aktion', 'Technik', false, 'String', 0, '', ['action'], 'str', ''],
        'realtime' => ['Zeit real', 'Technik', false, 'Integer', 0, '', ['realtime'], 'str', ''],
        'freq'     => ['Frequenz', 'Technik', false, 'Integer', 0, '', ['rtfreq', 'interval'], 'str', ''],
        'radio'    => ['Funkfrequenz', 'Technik', false, 'String', 0, '', ['freq'], 'str', ''],
    ];
    /** Sammelschalter für Felder ohne festen Eintrag */
    private const SV_EXTRA = ['extra' => ['Zusatzsensoren (Kanäle, Boden, Blattnässe, Feinstaub, CO₂, Leckage)', true], 'batt' => ['Batteriezustände', true],
        'unknown' => ['unbekannte Felder (mit Rohnamen)', true], 'types' => ['Spalte „Typ“ (Float / Integer / String) anzeigen', true]];
    /** Felder, die nie angezeigt werden (Zugangsdaten) */
    private const SV_SECRET = ['id', 'password', 'passkey', 'key', 'wpro_action', 'value'];
    /** Zusätzliche Variablen aus der eigenen Station: Ident => [Name, Profil, Wert-ID aus SV_FIELDS, Standard an] */
    private const ST_VARS = [
        'St_PressAbs'  => ['Luftdruck absolut (Station)', 'WPRO.Pressure', 'pressAbs', true],
        'St_InTemp'    => ['Innentemperatur (Station)', 'WPRO.Temperature', 'inTemp', true],
        'St_InHum'     => ['Luftfeuchte innen (Station)', 'WPRO.Humidity', 'inHum', true],
        'St_Feels'     => ['Gefühlte Temperatur (Station)', 'WPRO.Temperature', 'feels', true],
        'St_DewPoint'  => ['Taupunkt (Station)', 'WPRO.Temperature', 'dew', true],
        'St_HeatIndex' => ['Hitzeindex (Station)', 'WPRO.Temperature', 'heat', true],
        'St_RainWeek'  => ['Niederschlag Woche (Station)', 'WPRO.Rain', 'rainWeek', true],
        'St_RainMonth' => ['Niederschlag Monat (Station)', 'WPRO.Rain', 'rainMonth', true],
        'St_RainYear'  => ['Niederschlag Jahr (Station)', 'WPRO.Rain', 'rainYear', true],
        'St_RainTotal' => ['Gesamtregenmenge (Station)', 'WPRO.Rain', 'rainTotal', true],
        'St_GustMax'   => ['Max. Böe heute (Station)', 'WPRO.Wind', 'gustMax', false],
        'St_Lux'       => ['Beleuchtungsstärke (Station)', 'WPRO.Lux', 'lux', false],
    ];
    /** Variablen zu Sonne & Mond: Ident => [Name, Typ, Profil, Standard an] */
    private const SM_VARS = [
        'Sunrise'          => ['Sonnenaufgang', 3, '', true],
        'Sunset'           => ['Sonnenuntergang', 3, '', true],
        'SunriseTime'      => ['Sonnenaufgang (Zeitpunkt)', 1, '~UnixTimestampTime', true],
        'SunsetTime'       => ['Sonnenuntergang (Zeitpunkt)', 1, '~UnixTimestampTime', true],
        'DawnTime'         => ['Dämmerung Beginn (bürgerlich)', 1, '~UnixTimestampTime', true],
        'DuskTime'         => ['Dämmerung Ende (bürgerlich)', 1, '~UnixTimestampTime', true],
        'IsDay'            => ['Tag / Nacht', 0, 'WPRO.DayNight', true],
        'DayLength'        => ['Tageslänge', 3, '', true],
        'DayLengthMinutes' => ['Tageslänge (Minuten)', 1, 'WPRO.Minutes', false],
        'SunAzimuth'       => ['Sonnenazimut', 2, 'WPRO.Degree', true],
        'SunElevation'     => ['Sonnenhöhe', 2, 'WPRO.Degree', true],
        'MoonPhase'        => ['Mondphase', 3, '', true],
        'MoonIllumination' => ['Mondbeleuchtung', 1, 'WPRO.Percent', true],
        'NextFullMoon'     => ['Nächster Vollmond', 1, '~UnixTimestampDate', true],
        'NextNewMoon'      => ['Nächster Neumond', 1, '~UnixTimestampDate', true],
    ];
    private const FEATURES = [
        'F_Radar' => true, 'F_Nowcast' => true, 'F_Pollen' => true, 'F_UV' => true, 'F_AirQuality' => true, 'F_Dust' => true,
        'F_SunMoon' => true, 'F_Frost' => true, 'F_Thunder' => true, 'F_Lightning' => false, 'F_Dewpoint' => true, 'F_Trend' => true,
        'F_Climate' => true, 'F_Bio' => true, 'F_Migraine' => true, 'F_HeatCold' => true, 'F_Garden' => true, 'F_Snow' => true,
        'F_LateFrost' => true, 'F_Heating' => true, 'F_Statistics' => true,
        // v1.6 Darstellung & Qualität
        'F_HourlyChart' => true, 'F_RadarLoop' => true, 'F_MiniTile' => true, 'F_Accuracy' => true, 'F_StationWatch' => true, 'F_HourlyTable' => true,
        // v2.0 weitere DWD-Daten
        'F_DwdStations' => true, 'F_DwdBio' => true, 'F_DwdUV' => true, 'F_History' => true, 'F_Satellite' => true,
        // v2.4 fertige DWD-Bilder
        'F_DwdFilm' => true, 'F_DwdWxMap' => true, 'F_DwdWarnMap' => true,
        'F_StationAll' => true,
    ];
    private const POLLEN = ['Hasel', 'Erle', 'Esche', 'Birke', 'Graeser', 'Roggen', 'Beifuss', 'Ambrosia'];
    private const POLLEN_NAMES = ['Hasel' => 'Hasel', 'Erle' => 'Erle', 'Esche' => 'Esche', 'Birke' => 'Birke', 'Graeser' => 'Gräser', 'Roggen' => 'Roggen', 'Beifuss' => 'Beifuß', 'Ambrosia' => 'Ambrosia'];
    private const POLLEN_OM = ['Erle' => 'alder_pollen', 'Birke' => 'birch_pollen', 'Graeser' => 'grass_pollen', 'Beifuss' => 'mugwort_pollen', 'Ambrosia' => 'ragweed_pollen'];
    private const RISK_TEXT = ['keine', 'gering', 'mäßig', 'hoch', 'sehr hoch'];
    private $lightTheme = false;
    private const WARN_COLORS = [0 => '#3fb950', 1 => '#ffeb3b', 2 => '#fb8c00', 3 => '#e53935', 4 => '#880e4f'];

    // ------------------------------------------------------------------ Lifecycle

    public function Create()
    {
        parent::Create();

        $this->RegisterPropertyString('Location', '{"latitude":0,"longitude":0}');
        $this->RegisterPropertyString('PlaceName', '');
        $this->RegisterPropertyInteger('Elevation', 0);

        $this->RegisterPropertyString('ForecastProvider', 'openmeteo');
        $this->RegisterPropertyString('Model', 'best_match');
        $this->RegisterPropertyString('FallbackProvider', 'brightsky');
        $this->RegisterPropertyString('OWMKey', '');
        $this->RegisterPropertyString('WUKey', '');
        $this->RegisterPropertyString('MeteoblueKey', '');
        $this->RegisterPropertyString('TomorrowKey', '');
        $this->RegisterPropertyString('PirateKey', '');
        $this->RegisterPropertyString('VisualCrossingKey', '');
        $this->RegisterPropertyString('NetatmoClientID', '');
        $this->RegisterPropertyString('NetatmoClientSecret', '');
        $this->RegisterPropertyString('NetatmoRefreshToken', '');
        $this->RegisterPropertyInteger('NetatmoRadius', 5);

        $this->RegisterPropertyString('StationMode', 'variables');
        $this->RegisterPropertyInteger('StaleMinutes', 15);
        $this->RegisterPropertyInteger('StationWatchMinutes', 30);
        $this->RegisterPropertyBoolean('StationWatchOnlineMsg', true);
        $this->RegisterPropertyString('WUStationID', '');
        $this->RegisterPropertyString('HookKey', '');
        $this->RegisterPropertyBoolean('HookLocalOnly', true);
        $this->RegisterPropertyBoolean('PressFromAbs', false);
        foreach (['Temperature', 'Humidity', 'Pressure', 'WindSpeed', 'WindGust', 'WindDir', 'RainRate', 'RainDay', 'Radiation', 'UV',
            'LightningDist', 'LightningCount', 'IndoorTemp', 'IndoorHumidity'] as $v) {
            $this->RegisterPropertyInteger('Var_' . $v, 0);
        }
        $this->RegisterPropertyBoolean('PressureIsAbsolute', false);
        $this->RegisterPropertyString('WindUnit', 'kmh');

        foreach (self::VALUE_KEYS as $k) {
            $this->RegisterPropertyString('Src_' . $k, self::DEFAULT_SOURCES[$k][0]);
            $this->RegisterPropertyString('Fb_' . $k, self::DEFAULT_SOURCES[$k][1]);
        }
        $this->RegisterPropertyBoolean('CheckPlausibility', true);

        $this->RegisterPropertyInteger('ForecastDays', 7);
        $this->RegisterPropertyBoolean('CreateDayVariables', true);
        $this->RegisterPropertyString('Theme', 'dark');
        $this->RegisterPropertyString('ImageStyle', 'a'); // a = 3D-Bilder, b = 3D-Bilder + Foto-Hintergrund
        $this->RegisterPropertyString('PhotoFolder', '');
        $this->RegisterPropertyString('IconFolder', '');

        $this->RegisterPropertyBoolean('Warnings', true);
        $this->RegisterPropertyString('WarnCellID', '');
        $this->RegisterPropertyInteger('WarnMinLevel', 2);
        $this->RegisterPropertyInteger('NotifyVisuID', 0);
        $this->RegisterPropertyInteger('NotifySMTPID', 0);
        $this->RegisterPropertyInteger('EventScriptID', 0);

        foreach (self::SV_FIELDS as $k => $def) {
            $this->RegisterPropertyBoolean('SV_' . $k, $def[2]);
        }
        foreach (self::ST_VARS as $k => $def) {
            $this->RegisterPropertyBoolean($k, $def[3]);
        }
        foreach (self::SM_VARS as $k => $def) {
            $this->RegisterPropertyBoolean('SMV_' . $k, $def[3]);
        }
        foreach (self::SV_EXTRA as $k => $def) {
            $this->RegisterPropertyBoolean('SV_' . $k, $def[1]);
        }
        foreach (self::FEATURES as $f => $def) {
            $this->RegisterPropertyBoolean($f, $def);
        }
        $this->RegisterPropertyString('PollenSource', 'dwd');
        $this->RegisterPropertyInteger('PollenRegion', 92);
        foreach (self::POLLEN as $p) {
            $this->RegisterPropertyBoolean('P_' . $p, true);
        }

        $this->RegisterPropertyBoolean('A_Storm', true);
        $this->RegisterPropertyInteger('A_StormGust', 50);
        $this->RegisterPropertyBoolean('A_Shading', true);
        $this->RegisterPropertyInteger('A_ShadingRadiation', 300);
        $this->RegisterPropertyInteger('A_ShadingMinTemp', 0);
        $this->RegisterPropertyString('Facades', '[{"Name":"Süd","AzFrom":135,"AzTo":225,"MinEl":10}]');
        $this->RegisterPropertyBoolean('A_Irrigation', true);
        $this->RegisterPropertyFloat('A_IrrigationDeficit', 3.0);
        $this->RegisterPropertyInteger('A_IrrigationMinPerMm', 3);
        $this->RegisterPropertyBoolean('A_Frost', true);
        $this->RegisterPropertyFloat('A_FrostTemp', 1.0);
        $this->RegisterPropertyBoolean('A_Ice', true);
        $this->RegisterPropertyBoolean('A_RainWarn', true);
        $this->RegisterPropertyInteger('A_RainWarnMinutes', 15);
        $this->RegisterPropertyBoolean('A_Ventilation', true);
        $this->RegisterPropertyFloat('HeatingIndoor', 20.0);
        $this->RegisterPropertyFloat('HeatingLimit', 15.0);

        $this->RegisterPropertyInteger('IntervalStation', 60);
        $this->RegisterPropertyInteger('IntervalForecast', 30);
        $this->RegisterPropertyInteger('IntervalWarnings', 5);
        $this->RegisterPropertyBoolean('Archive', true);
        $this->RegisterPropertyInteger('ChartHours', 48);
        $this->RegisterPropertyString('TileLayout', 'full');
        $this->RegisterPropertyInteger('AccuracyDays', 30);
        $this->RegisterPropertyInteger('HourStep', 1);
        $this->RegisterPropertyString('HourSize', 'large');
        $this->RegisterPropertyString('RadarStyle', 'dwdmap');
        $this->RegisterPropertyInteger('RadarZoomDefault', 1);
        $this->RegisterPropertyString('MapTileURL', '');
        $this->RegisterPropertyString('MapSource', 'basemapde_grau');
        $this->RegisterPropertyInteger('RadarForecastHours', 5);
        $this->RegisterPropertyInteger('DwdStationCount', 3);
        $this->RegisterPropertyInteger('DwdStationRadius', 30);
        $this->RegisterPropertyString('DwdStationFixed', '');
        $this->RegisterPropertyBoolean('DwdFill', true);
        $this->RegisterPropertyInteger('DwdFillKm', 20);
        $this->RegisterPropertyString('DwdFillStation', '');
        $this->RegisterPropertyString('BioZone', 'auto');
        $this->RegisterPropertyString('UVCity', '');
        $this->RegisterPropertyInteger('SatelliteArea', 2);
        $this->RegisterPropertyString('SatelliteLayer', '');
        $this->RegisterPropertyString('DwdImgRegion', 'auto');
        $this->RegisterPropertyString('DwdFilmURL', '');
        $this->RegisterPropertyString('DwdWxRegion', 'auto');
        $this->RegisterPropertyString('WarnMapRegion', 'auto');
        $this->RegisterPropertyFloat('FilmMarkX', 0);
        $this->RegisterPropertyFloat('FilmMarkY', 0);
        $this->RegisterPropertyFloat('WxMarkX', 0);
        $this->RegisterPropertyFloat('WxMarkY', 0);
        $this->RegisterPropertyBoolean('MarkHelper', false);
        $this->RegisterPropertyFloat('FilmDeMarkX', 0);
        $this->RegisterPropertyFloat('FilmDeMarkY', 0);
        $this->RegisterPropertyFloat('WxDeMarkX', 0);
        $this->RegisterPropertyFloat('WxDeMarkY', 0);
        $this->RegisterPropertyString('DwdWxURL', '');
        $this->RegisterPropertyString('WarnMapMode', 'wms');
        $this->RegisterPropertyInteger('WarnMapKm', 250);
        $this->RegisterPropertyString('WarnMapBase', 'farbe');
        $this->RegisterPropertyString('WarnDisplay', 'both');
        $this->RegisterPropertyInteger('WarnMapOpacity', 80);
        $this->RegisterPropertyString('WarnMapURL', '');

        $this->RegisterAttributeString('Climate', '');
        $this->RegisterAttributeInteger('ClimateTry', 0);
        $this->RegisterAttributeString('Stats', '{}');
        $this->RegisterAttributeString('History', '[]');
        $this->RegisterAttributeString('Hook', '{}');
        $this->RegisterAttributeString('AlertIds', '[]');
        $this->RegisterAttributeString('Edges', '{}');
        $this->RegisterAttributeInteger('DisplayDays', 0);
        $this->RegisterAttributeString('HourDay', '');
        $this->RegisterAttributeInteger('RadarZoom', -1);
        $this->RegisterAttributeInteger('FilmView', -1);
        $this->RegisterAttributeInteger('WxView', -1);
        $this->RegisterAttributeInteger('WarnView', -1);
        $this->RegisterAttributeInteger('SatView', -1);
        $this->RegisterAttributeInteger('WarnBase', -1);
        $this->RegisterAttributeString('HookLog', '[]');
        $this->RegisterAttributeString('HookRaw', '');
        $this->RegisterAttributeString('HookSeenKey', '');
        $this->RegisterAttributeString('HookLastCfg', '');
        $this->RegisterAttributeString('LastTheme', '');
        $this->RegisterAttributeString('NetatmoToken', '{}');
        $this->RegisterAttributeString('FcLog', '{}');
        $this->RegisterAttributeString('AccLog', '[]');
        $this->RegisterAttributeInteger('StationState', -1);

        $this->RegisterTimer('StationTimer', 0, 'WPRO_UpdateStation($_IPS[\'TARGET\']);');
        $this->RegisterTimer('ForecastTimer', 0, 'WPRO_UpdateForecast($_IPS[\'TARGET\']);');
        $this->RegisterTimer('WarnTimer', 0, 'WPRO_UpdateWarnings($_IPS[\'TARGET\']);');
        $this->RegisterTimer('KickTimer', 0, 'WPRO_DelayedUpdate($_IPS[\'TARGET\']);');

        if (method_exists($this, 'SetVisualizationType')) {
            $this->SetVisualizationType(1);
        }
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->RegisterMessage(0, IPS_KERNELMESSAGE);

        $this->CreateProfiles();
        $this->MaintainAllVariables();
        $this->EnableAction('Design');
        // Geänderte Voreinstellung im Formular übernehmen, sonst gilt die Auswahl aus der Visualisierung
        $theme = $this->ReadPropertyString('Theme');
        if ($this->ReadAttributeString('LastTheme') !== $theme) {
            $this->SetValue('Design', ['dark' => 0, 'light' => 1, 'auto' => 2][$theme] ?? 0);
            $this->WriteAttributeString('LastTheme', $theme);
        }

        // Änderungen am Stationsempfang im Empfangs-Log vermerken, damit alte Einträge nicht verwirren
        $cfg = $this->ReadPropertyString('StationMode') . '|' . (trim($this->ReadPropertyString('HookKey')) !== '' ? 'Schlüssel gesetzt' : 'kein Schlüssel') . '|' . ($this->ReadPropertyBoolean('HookLocalOnly') ? 'nur Heimnetz' : 'alle');
        if ($this->ReadAttributeString('HookLastCfg') !== $cfg) {
            $this->WriteAttributeString('HookLastCfg', $cfg);
            $this->HookLog('', '— Einstellungen übernommen: ' . str_replace('|', ', ', $cfg) . ' (Einträge darunter sind älter) —');
        }

        // WebHook immer registrieren: Station (Ecowitt/WU) und Bedienknöpfe im HTML-Box-Modus
        $this->RegisterWebHook('/hook/wetterpro' . $this->InstanceID);

        if ($this->GetLatLon() === null) {
            $this->SetStatus(201);
            $this->SetTimerInterval('StationTimer', 0);
            $this->SetTimerInterval('ForecastTimer', 0);
            $this->SetTimerInterval('WarnTimer', 0);
            return;
        }
        $this->SetStatus(102);
        $this->SetTimerInterval('StationTimer', max(10, $this->ReadPropertyInteger('IntervalStation')) * 1000);
        $this->SetTimerInterval('ForecastTimer', max(10, $this->ReadPropertyInteger('IntervalForecast')) * 60000);
        $this->SetTimerInterval('WarnTimer', max(5, $this->ReadPropertyInteger('IntervalWarnings')) * 60000);

        if (IPS_GetKernelRunlevel() == KR_READY) {
            // Kachel sofort mit den neuen Schaltern neu aufbauen (aus vorhandenen Daten), danach frisch abrufen
            if ($this->GetBuffer('OM') !== '') {
                $this->Refresh(false);
            }
            // Abruf gleich danach im Hintergrund, damit „Änderungen übernehmen“ nicht auf alle Dienste wartet
            $this->SetTimerInterval('KickTimer', 2000);
        }
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($Message == IPS_KERNELMESSAGE && $Data[0] == KR_READY && $this->GetLatLon() !== null) {
            $this->SetTimerInterval('KickTimer', 5000);
        }
    }

    public function GetConfigurationForm()
    {
        $form = json_decode(str_replace('<InstanzID>', (string) $this->InstanceID, file_get_contents(__DIR__ . '/form.json')), true);
        $opts = ['DwdStationFixed' => $this->DwdStationOptions('automatisch (die nächsten)'), 'DwdFillStation' => $this->DwdStationOptions('automatisch (Entfernung + Höhe)')];
        $walk = function (array &$items) use (&$walk, $opts) {
            foreach ($items as &$it) {
                if (isset($it['name'], $opts[$it['name']])) {
                    $o = $opts[$it['name']];
                    $cur = $this->ReadPropertyString($it['name']);
                    if ($cur !== '' && !in_array($cur, array_column($o, 'value'), true)) {
                        $o[] = ['caption' => 'Station ' . $cur, 'value' => $cur];
                    }
                    $it['options'] = $o;
                }
                if (isset($it['items']) && is_array($it['items'])) {
                    $walk($it['items']);
                }
            }
        };
        $walk($form['elements']);
        return json_encode($form);
    }

    public function RequestAction($Ident, $Value)
    {
        switch ($Ident) {
            case 'DisplayDays':
                $this->WriteAttributeInteger('DisplayDays', max(1, min(16, (int) $Value)));
                $this->Refresh(false);
                break;
            case 'Design':
                $this->SetValue('Design', max(0, min(2, (int) $Value)));
                $this->Refresh(false);
                break;
            case 'RadarZoom':
                $this->WriteAttributeInteger('RadarZoom', max(0, min(2, (int) $Value)));
                $this->FetchModelGrid();
                $this->Refresh(false);
                break;
            case 'FilmView':
            case 'WxView':
                $this->WriteAttributeInteger($Ident, max(0, min(1, (int) $Value)));
                $this->Refresh(false);
                break;
            case 'SatView':
                $this->WriteAttributeInteger('SatView', max(0, min(3, (int) $Value)));
                $this->Refresh(false);
                break;
            case 'WarnBase':
                $this->WriteAttributeInteger('WarnBase', max(0, min(1, (int) $Value)));
                $this->Refresh(false);
                break;
            case 'WarnView':
                $this->WriteAttributeInteger('WarnView', max(0, min(4, (int) $Value)));
                $this->Refresh(false);
                break;
            case 'HourDay':
                // Tag für die Stundentabelle: 0 = heute, 1 = morgen …
                $this->WriteAttributeString('HourDay', date('Y-m-d', strtotime('today +' . max(0, min(15, (int) $Value)) . ' days')));
                $this->Refresh(false);
                break;
            case 'Update':
                $this->Update();
                break;
            default:
                throw new Exception('Ungültiger Ident: ' . $Ident);
        }
    }

    public function GetVisualizationTile()
    {
        // die Kachel liegt in den Variablen „Wetter (HTML)“ / „Wetter kompakt“ – nicht im Puffer (Puffer sind auf 256 kB begrenzt)
        $ident = $this->ReadPropertyString('TileLayout') == 'mini' && $this->Feat('F_MiniTile') ? 'TileMini' : 'Tile';
        $id = @$this->GetIDForIdent($ident);
        $html = $id ? (string) GetValue($id) : '';
        if ($html === '') {
            $html = '<div style="padding:20px;font-family:sans-serif">Wetterdaten werden geladen …</div>';
        }
        return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
            . '<body style="margin:0;background:transparent"><div id="wpro">' . $html . '</div><script>'
            . 'function handleMessage(d){var h=d;try{var o=JSON.parse(d);if(o&&o.html!==undefined){h=o.html;}}catch(e){}document.getElementById("wpro").innerHTML=h;}'
            . '</script></body></html>';
    }

    // ------------------------------------------------------------------ Öffentliche Funktionen

    /** Einmaliger Abruf kurz nach dem Übernehmen der Einstellungen bzw. dem Start von Symcon */
    public function DelayedUpdate()
    {
        $this->SetTimerInterval('KickTimer', 0);
        $this->Update();
    }

    public function Update()
    {
        $this->UpdateForecast();
        $this->UpdateWarnings();
        $this->UpdateStation();
    }

    public function UpdateStation()
    {
        $ll = $this->GetLatLon();
        if ($ll === null) {
            return;
        }
        $last = (int) $this->GetBuffer('DWDCurTime');
        if (time() - $last > 600 && $this->NeedsDwdCurrent()) {
            $j = $this->HttpGetJson('https://api.brightsky.dev/current_weather?lat=' . $ll[0] . '&lon=' . $ll[1] . '&tz=' . urlencode(date_default_timezone_get()));
            if (isset($j['weather'])) {
                $this->SetBuffer('DWDCur', json_encode(['w' => $j['weather'], 's' => $j['sources'][0] ?? null]));
                $this->SetBuffer('DWDCurTime', (string) time());
            }
        }
        if ($this->ReadPropertyString('StationMode') == 'wu') {
            $this->FetchWUStation();
        }
        $this->FetchNetatmo($ll[0], $ll[1]);
        $this->FetchDwdStations();
        $this->Refresh(true);
    }

    public function UpdateForecast()
    {
        $ll = $this->GetLatLon();
        if ($ll === null) {
            return;
        }
        [$lat, $lon] = $ll;
        $ok = true;

        $om = $this->FetchOpenMeteo($lat, $lon);
        if ($om !== null) {
            $this->SetBuffer('OM', json_encode($om));
        } else {
            $ok = false;
        }

        $days = $this->FetchDaily($this->ReadPropertyString('ForecastProvider'), $lat, $lon, $om);
        $used = $this->ReadPropertyString('ForecastProvider');
        if ($days === null && $this->ReadPropertyString('FallbackProvider') != 'none') {
            $used = $this->ReadPropertyString('FallbackProvider');
            $days = $this->FetchDaily($used, $lat, $lon, $om);
        }
        if ($days !== null) {
            $this->SetBuffer('FC', json_encode(['provider' => $used, 'days' => $days]));
        }
        foreach (array_intersect($this->NeededSources(), self::KEY_PROVIDERS) as $p) {
            $this->FetchProvider($p, $lat, $lon);
        }

        if ($this->Feat('F_AirQuality') || $this->Feat('F_Dust') || ($this->Feat('F_Pollen') && $this->ReadPropertyString('PollenSource') == 'openmeteo')) {
            $aq = $this->HttpGetJson('https://air-quality-api.open-meteo.com/v1/air-quality?latitude=' . $lat . '&longitude=' . $lon
                . '&timezone=auto&forecast_days=4&current=european_aqi,pm10,pm2_5,nitrogen_dioxide,ozone,dust,uv_index'
                . '&hourly=dust,european_aqi,' . implode(',', self::POLLEN_OM));
            if ($aq !== null) {
                $this->SetBuffer('AQ', json_encode($aq));
            }
        }
        if ($this->Feat('F_Pollen') && $this->ReadPropertyString('PollenSource') == 'dwd') {
            $this->FetchDwdPollen();
        }
        if ($this->Feat('F_Climate')) {
            $this->FetchClimate($lat, $lon);
        }
        $this->FetchDwdExtras($lat, $lon);
        $this->FetchModelGrid();
        if (!$ok && $days === null) {
            $this->SetStatus(202);
        } elseif ($this->GetStatus() == 202) {
            $this->SetStatus(102);
        }
        $this->Refresh(false);
    }

    public function UpdateWarnings()
    {
        $ll = $this->GetLatLon();
        if ($ll === null) {
            return;
        }
        [$lat, $lon] = $ll;
        $tz = urlencode(date_default_timezone_get());
        if ($this->ReadPropertyBoolean('Warnings')) {
            $cell = trim($this->ReadPropertyString('WarnCellID'));
            $url = 'https://api.brightsky.dev/alerts?tz=' . $tz . ($cell !== '' ? '&warn_cell_id=' . urlencode($cell) : '&lat=' . $lat . '&lon=' . $lon);
            $j = $this->HttpGetJson($url);
            if (isset($j['alerts'])) {
                $this->SetBuffer('Alerts', json_encode(['alerts' => $j['alerts'], 'location' => $j['location'] ?? null]));
                $this->ProcessAlerts($j['alerts']);
            }
        }
        if ($this->Feat('F_Radar') || $this->Feat('F_Nowcast')) {
            $from = $this->Feat('F_RadarLoop') ? '&date=' . urlencode(date('c', time() - 2 * 3600 - 300)) . '&last_date=' . urlencode(date('c', time() + 2 * 3600)) : '';
            $j = $this->HttpGetJson('https://api.brightsky.dev/radar?lat=' . $lat . '&lon=' . $lon . '&distance=25000&format=plain&tz=' . $tz . $from, 25);
            if (isset($j['radar'])) {
                $this->SetBuffer('Radar', json_encode($this->SummarizeRadar($j)));
            }
        }
        $this->Refresh(false);
    }

    public function TestConnection(): string
    {
        $ll = $this->GetLatLon();
        if ($ll === null) {
            return 'Kein Standort gesetzt.';
        }
        [$lat, $lon] = $ll;
        $out = [];
        $tests = [
            'Open-Meteo Vorhersage' => 'https://api.open-meteo.com/v1/forecast?latitude=' . $lat . '&longitude=' . $lon . '&current=temperature_2m',
            'Open-Meteo Luftqualität' => 'https://air-quality-api.open-meteo.com/v1/air-quality?latitude=' . $lat . '&longitude=' . $lon . '&current=european_aqi',
            'Bright Sky (DWD)' => 'https://api.brightsky.dev/current_weather?lat=' . $lat . '&lon=' . $lon,
            'DWD Pollenflug' => 'https://opendata.dwd.de/climate_environment/health/alerts/s31fg.json',
            'DWD Biowetter' => 'https://opendata.dwd.de/climate_environment/health/alerts/biowetter.json',
            'DWD UV-Index' => 'https://opendata.dwd.de/climate_environment/health/alerts/uvi.json',
        ];
        foreach ($tests as $name => $url) {
            $out[] = $name . ': ' . ($this->HttpGetJson($url) !== null ? 'OK' : 'FEHLER');
        }
        if ($this->ReadPropertyString('OWMKey') !== '') {
            $out[] = 'OpenWeatherMap: ' . ($this->HttpGetJson('https://api.openweathermap.org/data/3.0/onecall?lat=' . $lat . '&lon=' . $lon . '&exclude=minutely,hourly,daily&appid=' . urlencode($this->ReadPropertyString('OWMKey'))) !== null ? 'OK' : 'FEHLER');
        }
        $st = $this->ReadStation();
        if (!$this->StationActive()) {
            $out[] = 'Eigene Station: keine eingerichtet (' . ($this->ReadPropertyString('StationMode') == 'wu' ? 'API-Key oder Station-ID fehlt' : 'keine Variable zugeordnet') . ') – Werte kommen aus DWD/Modell';
        } else {
            $age = $st['ts'] > 0 ? intdiv(time() - (int) $st['ts'], 60) : -1;
            $out[] = 'Eigene Station: ' . ($st['temp'] !== null && empty($st['stale']) ? 'OK (' . $this->Fmt($st['temp'], 1) . ' °C, vor ' . max(0, $age) . ' min)'
                : ($st['temp'] === null ? 'keine Temperatur (Variable zuordnen bzw. Station prüfen)' : 'veraltet, letzter Wert vor ' . $age . ' min (Grenze ' . $this->ReadPropertyInteger('StaleMinutes') . ' min)'));
        }
        return implode("\n", $out);
    }

    public function ResetStatistics()
    {
        $this->WriteAttributeString('Stats', '{}');
        $this->Refresh(false);
    }

    // ------------------------------------------------------------------ WebHook

    /** Empfangs-Log des Stations-WebHooks (letzte 15 Anfragen) */
    private function HookLog(string $ip, string $text)
    {
        $log = json_decode($this->ReadAttributeString('HookLog'), true) ?: [];
        // laufende Meldungen „OK“ derselben Station zusammenfassen, damit Fehler im Log nicht verdrängt werden
        if (isset($log[0]) && strpos($text, 'OK:') === 0 && strpos((string) $log[0][2], 'OK:') === 0 && $log[0][1] === $ip && time() - (int) ($log[0][3] ?? $log[0][0]) < 3600) {
            $log[0] = [time(), $ip, $text, (int) ($log[0][3] ?? $log[0][0]), (int) ($log[0][4] ?? 1) + 1];
        } else {
            array_unshift($log, [time(), $ip, $text]);
        }
        $this->WriteAttributeString('HookLog', json_encode(array_slice($log, 0, 15)));
    }

    /** Übernimmt den zuletzt von der Station gesendeten Schlüssel ins Formular */
    public function AdoptHookKey(): string
    {
        $k = $this->ReadAttributeString('HookSeenKey');
        if ($k === '') {
            return 'Die Station hat noch keinen Schlüssel gesendet. Erst Daten senden lassen (Empfangs-Log prüfen), dann erneut drücken.';
        }
        IPS_SetProperty($this->InstanceID, 'HookKey', $k);
        IPS_ApplyChanges($this->InstanceID);
        return 'Schlüssel der Station übernommen (' . substr($k, 0, 6) . '…). Ab jetzt werden nur noch Daten mit diesem Schlüssel angenommen.';
    }

    /** Schalter der Stationswerte im Formular setzen: mode all / none / default (übernommen wird erst mit „Änderungen übernehmen“) */
    public function StationValuesSelect(string $mode): void
    {
        foreach (self::SV_FIELDS as $k => $def) {
            $this->UpdateFormField('SV_' . $k, 'value', $mode == 'all' ? true : ($mode == 'none' ? false : $def[2]));
        }
        foreach (['extra', 'batt', 'unknown'] as $k) {
            $this->UpdateFormField('SV_' . $k, 'value', $mode != 'none');
        }
    }

    /** Rohdaten der letzten Stationsanfrage (ohne Zugangsdaten) */
    public function ShowStationRaw(): string
    {
        $raw = json_decode($this->ReadAttributeString('HookRaw'), true);
        if (!is_array($raw) || empty($raw['f'])) {
            return 'Noch keine Daten von der Station empfangen.';
        }
        $out = ['Letzte Anfrage: ' . date('d.m.Y H:i:s', (int) $raw['ts']), ''];
        foreach ($raw['f'] as $k => $val) {
            $out[] = str_pad($k, 22) . $val;
        }
        return implode("\n", $out);
    }

    public function ClearHookLog(): string
    {
        $this->WriteAttributeString('HookLog', '[]');
        return 'Empfangs-Log geleert.';
    }

    public function ShowHookLog(): string
    {
        $out = ['Adresse für die Station: http://<IP des Symcon-Servers>:3777/hook/wetterpro' . $this->InstanceID,
            'Anbindung unter 3: ' . $this->ReadPropertyString('StationMode') . ($this->ReadPropertyString('StationMode') == 'webhook' ? '' : '  <-- muss „Ecowitt / Froggit / WU-Protokoll per WebHook“ sein'),
            'Nur Heimnetz: ' . ($this->ReadPropertyBoolean('HookLocalOnly') ? 'ja' : 'nein') . ' · Schlüssel: ' . (trim($this->ReadPropertyString('HookKey')) !== '' ? 'gesetzt' : 'keiner'), ''];
        $log = json_decode($this->ReadAttributeString('HookLog'), true) ?: [];
        if (count($log) == 0) {
            $out[] = 'Noch keine Anfrage angekommen. Die Station erreicht den Symcon-Server nicht: IP, Port 3777, Pfad und „HTTP“ (nicht HTTPS) in der App prüfen.';
        }
        foreach ($log as $e) {
            [$t, $ip, $txt] = $e;
            $out[] = date('d.m. H:i:s', (int) $t) . '  ' . ($ip !== '' ? $ip . '  ' : '') . $txt . (isset($e[4]) ? '  (' . $e[4] . ' Sendungen seit ' . date('H:i', (int) $e[3]) . ')' : '');
        }
        return implode("\n", $out);
    }

    /** Private Adressbereiche (Heimnetz) */
    private function IsLocalIp(string $ip): bool
    {
        // IPv4 in IPv6-Schreibweise (::ffff:203.0.113.5) wie IPv4 prüfen, sonst gälte sie als „reserviert“ und damit lokal
        if (stripos($ip, '::ffff:') === 0 && filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ip = substr($ip, 7);
        }
        if ($ip === '127.0.0.1' || $ip === '::1') {
            return true;
        }
        return filter_var($ip, FILTER_VALIDATE_IP) !== false
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    protected function ProcessHookData()
    {
        $p = array_merge($_GET, $_POST);
        // Bedienknöpfe der HTML-Box (WebFront / Kachel ohne HTML-SDK)
        if (isset($p['wpro_action'])) {
            $action = (string) $p['wpro_action'];
            if (in_array($action, ['Design', 'DisplayDays', 'HourDay', 'RadarZoom', 'FilmView', 'WxView', 'WarnView', 'SatView', 'WarnBase']) && isset($p['value']) && is_numeric($p['value'])) {
                $this->RequestAction($action, (int) $p['value']);
                echo 'OK';
            } else {
                echo 'Ungültige Aktion';
            }
            return;
        }
        // Ecowitt sendet per POST; falls $_POST leer bleibt, den Rohinhalt auswerten
        if (count($_POST) == 0) {
            $raw = (string) @file_get_contents('php://input');
            if ($raw !== '' && strlen($raw) < 8192) {
                parse_str($raw, $body);
                if (is_array($body)) {
                    $p = array_merge($p, $body);
                }
            }
        }
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $seen = (string) ($p['PASSKEY'] ?? ($p['PASSWORD'] ?? ($p['ID'] ?? '')));
        if ($seen !== '' && strlen($seen) <= 64 && $this->ReadAttributeString('HookSeenKey') !== $seen) {
            $this->WriteAttributeString('HookSeenKey', $seen);
        }
        if (count($p) == 0) {
            $this->HookLog($ip, 'leere Anfrage (Aufruf im Browser?)');
            echo 'WetterPro WebHook';
            return;
        }
        if ($this->ReadPropertyString('StationMode') != 'webhook') {
            $this->HookLog($ip, 'ignoriert: unter 3 steht die Anbindung nicht auf „WebHook“ (' . count($p) . ' Werte empfangen)');
            echo 'WetterPro WebHook';
            return;
        }
        // Absicherung des Stationsempfangs: nur aus dem Heimnetz und/oder nur mit Schlüssel
        if ($this->ReadPropertyBoolean('HookLocalOnly') && $ip !== '' && !$this->IsLocalIp($ip)) {
            $this->SendDebug('WebHook', 'abgelehnt (nicht aus dem Heimnetz): ' . $ip, 0);
            $this->HookLog($ip, 'abgelehnt: Absender nicht im Heimnetz (Schalter „nur aus dem Heimnetz“ unter 3)');
            @http_response_code(403);
            echo 'forbidden';
            return;
        }
        $key = trim($this->ReadPropertyString('HookKey'));
        if ($key !== '') {
            $sent = [(string) ($p['PASSKEY'] ?? ''), (string) ($p['ID'] ?? ''), (string) ($p['PASSWORD'] ?? ''), (string) ($p['key'] ?? '')];
            $ok = false;
            foreach ($sent as $x) {
                if ($x !== '' && hash_equals($key, $x)) {
                    $ok = true;
                }
            }
            if (!$ok) {
                $this->HookLog($ip, 'abgelehnt: Schlüssel passt nicht. Station sendet ' . (isset($p['PASSKEY']) ? 'PASSKEY ' . substr((string) $p['PASSKEY'], 0, 64) : 'ID ' . substr((string) ($p['ID'] ?? '–'), 0, 64))
                    . ' · eingetragen ist ' . substr($key, 0, 4) . '… (' . strlen($key) . ' Zeichen). Knopf „Schlüssel der Station übernehmen“ nutzen oder Feld leeren.');
                $this->SendDebug('WebHook', 'abgelehnt (falscher Schlüssel) von ' . $ip . ' · gesendet PASSKEY=' . substr((string) ($p['PASSKEY'] ?? ''), 0, 40) . ' ID=' . substr((string) ($p['ID'] ?? ''), 0, 40), 0);
                @http_response_code(403);
                echo 'forbidden';
                return;
            }
        }
        $f = function ($k) use ($p) {
            return isset($p[$k]) && is_scalar($p[$k]) && strlen((string) $p[$k]) <= 16 && is_numeric($p[$k]) ? (float) $p[$k] : null;
        };
        $fToC = function ($v) {
            return $v === null ? null : ($v - 32) * 5 / 9;
        };
        $mph = function ($v) {
            return $v === null ? null : $v * 1.609344;
        };
        $inch = function ($v) {
            return $v === null ? null : $v * 25.4;
        };
        $inHg = function ($v) {
            return $v === null ? null : $v * 33.8639;
        };
        $d = [
            'ts'    => time(),
            'temp'  => $fToC($f('tempf')),
            'hum'   => $f('humidity'),
            'press' => $inHg($f('baromrelin') ?? $f('baromin')),
            'pressAbs' => $inHg($f('baromabsin') ?? $f('absbaromin')),
            'rainWeek' => $inch($f('weeklyrainin')),
            'rainMonth' => $inch($f('monthlyrainin')),
            'rainYear' => $inch($f('yearlyrainin')),
            'lux' => $f('lux') ?? $f('light'),
            'wind'  => $mph($f('windspeedmph')),
            'gust'  => $mph($f('windgustmph')),
            'dir'   => $f('winddir'),
            'rainRate' => $inch($f('rainratein') ?? $f('rainin')),
            'rainDay'  => $inch($f('dailyrainin')),
            'rad'   => $f('solarradiation'),
            'uv'    => $f('uv') ?? $f('UV'),
            'inTemp' => $fToC($f('tempinf') ?? $f('indoortempf')),
            'feels' => $fToC($f('windchillf')),
            'inHum' => $f('humidityin') ?? $f('indoorhumidity'),
            'lDist' => $f('lightning'),
            'lCount' => $f('lightning_num'),
        ];
        // Luftdruck aus dem Absolutwert der Station und der Standorthöhe berechnen (der Relativwert der Konsole ist oft falsch kalibriert)
        if ($this->ReadPropertyBoolean('PressFromAbs') && $d['pressAbs'] !== null && $d['pressAbs'] > 500) {
            $d['press'] = round($this->ReducePressure($d['pressAbs'], $d['temp'] ?? 10.0), 1);
        }
        // unplausible Werte verwerfen (Schutz vor Fehlmessungen und untergeschobenen Daten)
        $lim = ['temp' => [-60, 60], 'hum' => [0, 100], 'press' => [850, 1100], 'pressAbs' => [500, 1100], 'rainWeek' => [0, 3000], 'rainMonth' => [0, 5000], 'rainYear' => [0, 10000], 'lux' => [0, 200000], 'wind' => [0, 300], 'gust' => [0, 350], 'dir' => [0, 360], 'rainRate' => [0, 500],
            'rainDay' => [0, 1000], 'rad' => [0, 2000], 'uv' => [0, 20], 'inTemp' => [-40, 70], 'inHum' => [0, 100], 'lDist' => [0, 100], 'lCount' => [0, 100000]];
        foreach ($lim as $k => [$lo, $hi]) {
            if ($d[$k] !== null && ($d[$k] < $lo || $d[$k] > $hi)) {
                $d[$k] = null;
            }
        }
        // ohne einen einzigen erkannten Messwert nichts überschreiben (Fehlaufruf, fremdes Gerät)
        if (count(array_filter($d, function ($x, $k) {
            return $k !== 'ts' && $x !== null;
        }, ARRAY_FILTER_USE_BOTH)) == 0) {
            $this->HookLog($ip, 'empfangen, aber keine Messwerte erkannt – nichts übernommen (Felder: ' . substr(implode(', ', array_keys($p)), 0, 160) . ')');
            echo 'no data';
            return;
        }
        // Rohfelder der Anfrage für die Kachel „Alle Stationswerte“ merken (ohne Zugangsdaten, begrenzt)
        $rawf = [];
        foreach ($p as $rk => $rv) {
            if (count($rawf) >= 120 || !is_scalar($rv) || !preg_match('/^[A-Za-z0-9_.\-]{1,40}$/', (string) $rk) || in_array(strtolower((string) $rk), self::SV_SECRET)) {
                continue;
            }
            $rawf[(string) $rk] = mb_substr(trim((string) $rv), 0, 64);
        }
        // Manche Konsolen senden zwischendurch Teilpakete (z. B. ohne Außentemperatur): fehlende Werte aus dem letzten Paket behalten,
        // damit die Station nicht kurz als „ausgefallen“ gilt
        $old = json_decode($this->ReadAttributeString('Hook'), true) ?: [];
        $keep = max(5, $this->ReadPropertyInteger('StationWatchMinutes')) * 60;
        if (isset($old['ts']) && time() - (int) ($old['tsTemp'] ?? $old['ts']) < $keep) {
            foreach ($d as $k => $x) {
                if ($x === null && isset($old[$k])) {
                    $d[$k] = $old[$k];
                }
            }
        }
        $d['tsTemp'] = ($d['temp'] !== null && $f('tempf') !== null) ? time() : (int) ($old['tsTemp'] ?? 0);
        $this->WriteAttributeString('HookRaw', json_encode(['ts' => time(), 'f' => $rawf]));
        $this->WriteAttributeString('Hook', json_encode($d));
        $this->SendDebug('WebHook', json_encode($d), 0);
        $this->HookLog($ip, $d['temp'] === null ? 'empfangen, aber keine Temperatur erkannt (Felder: ' . substr(implode(', ', array_keys($p)), 0, 160) . ')'
            : 'OK: ' . $this->Fmt($d['temp'], 1) . ' °C, ' . $this->Fmt($d['hum'], 0) . ' %, ' . $this->Fmt($d['press'], 0) . ' hPa');
        echo 'success';
        $this->Refresh(true);
    }

    private function RegisterWebHook(string $hook)
    {
        $ids = IPS_GetInstanceListByModuleID(self::WEBHOOK_GUID);
        if (count($ids) == 0) {
            return;
        }
        $hooks = json_decode(IPS_GetProperty($ids[0], 'Hooks'), true) ?: [];
        foreach ($hooks as $h) {
            if ($h['Hook'] == $hook) {
                if ($h['TargetID'] == $this->InstanceID) {
                    return;
                }
            }
        }
        $hooks = array_values(array_filter($hooks, function ($h) use ($hook) {
            return $h['Hook'] != $hook;
        }));
        $hooks[] = ['Hook' => $hook, 'TargetID' => $this->InstanceID];
        IPS_SetProperty($ids[0], 'Hooks', json_encode($hooks));
        IPS_ApplyChanges($ids[0]);
    }

    // ------------------------------------------------------------------ Datenabruf

    /** Dienst nach Verbindungsfehler 10 Minuten nicht erneut anfragen (verhindert lange Wartezeiten bei Ausfall) */
    private function HostDown(string $url, ?bool $set = null): bool
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $map = json_decode($this->GetBuffer('HostDown'), true) ?: [];
        if ($set === true) {
            $map[$host] = time();
            $this->SetBuffer('HostDown', json_encode($map));
            $this->SendDebug('HTTP', $host . ' nicht erreichbar – 10 Minuten Pause', 0);
            return true;
        }
        if ($set === false) {
            if (isset($map[$host])) {
                unset($map[$host]);
                $this->SetBuffer('HostDown', json_encode($map));
            }
            return false;
        }
        return isset($map[$host]) && time() - $map[$host] < 600;
    }

    protected function HttpGetJson(string $url, int $timeout = 15, array $headers = [], ?array $post = null): ?array
    {
        if ($this->HostDown($url)) {
            return null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_ENCODING       => '',
            CURLOPT_USERAGENT      => 'IP-Symcon WetterPro/1.1',
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $this->HostDown($url, $code == 0 ? true : false);
        $safeUrl = preg_replace(['/(appid|apikey|key)=[^&]+/i', '#/forecast/[^/]+/#'], ['$1=***', '/forecast/***/'], $url);
        if ($res === false || $code >= 400) {
            $this->SendDebug('HTTP-Fehler', $code . ' ' . $err . ' ' . $safeUrl, 0);
            return null;
        }
        $this->SendDebug('HTTP', $code . ' ' . $safeUrl . ' (' . strlen((string) $res) . ' Bytes)', 0);
        $j = json_decode((string) $res, true);
        return is_array($j) ? $j : null;
    }

    private function FetchOpenMeteo(float $lat, float $lon): ?array
    {
        $url = 'https://api.open-meteo.com/v1/forecast?latitude=' . $lat . '&longitude=' . $lon . '&timezone=auto&past_days=1&forecast_days=16'
            . '&models=' . urlencode($this->ReadPropertyString('Model'))
            . '&current=temperature_2m,relative_humidity_2m,apparent_temperature,is_day,precipitation,weather_code,cloud_cover,pressure_msl,wind_speed_10m,wind_direction_10m,wind_gusts_10m,shortwave_radiation'
            . '&hourly=temperature_2m,relative_humidity_2m,dew_point_2m,apparent_temperature,precipitation_probability,precipitation,weather_code,pressure_msl,cloud_cover,visibility,wind_speed_10m,wind_gusts_10m,shortwave_radiation,uv_index,cape,freezing_level_height,snow_depth,soil_temperature_0cm,soil_moisture_0_to_1cm'
            . '&daily=weather_code,temperature_2m_max,temperature_2m_min,apparent_temperature_max,apparent_temperature_min,sunrise,sunset,daylight_duration,sunshine_duration,uv_index_max,precipitation_sum,precipitation_probability_max,snowfall_sum,wind_speed_10m_max,wind_gusts_10m_max,wind_direction_10m_dominant,et0_fao_evapotranspiration';
        if ($this->ReadPropertyInteger('Elevation') > 0) {
            $url .= '&elevation=' . $this->ReadPropertyInteger('Elevation');
        }
        $j = $this->HttpGetJson($url, 20);
        return isset($j['daily']['time']) ? $j : null;
    }

    private function FetchDaily(string $provider, float $lat, float $lon, ?array $om): ?array
    {
        switch ($provider) {
            case 'openmeteo':
                return $om !== null ? $this->NormalizeOpenMeteoDaily($om) : null;
            case 'brightsky':
                return $this->FetchBrightSkyDaily($lat, $lon);
        }
        if (in_array($provider, self::KEY_PROVIDERS)) {
            $r = $this->FetchProvider($provider, $lat, $lon);
            if (!isset($r['days'])) {
                return null;
            }
            $today = date('Y-m-d');
            return array_values(array_filter($r['days'], function ($d) use ($today) {
                return $d['date'] >= $today && $d['tmax'] !== null;
            }));
        }
        return null;
    }

    // ------------------------------------------------------------------ Weitere Anbieter (API-Key)

    private const KEY_PROVIDERS = ['owm', 'meteoblue', 'tomorrow', 'pirate', 'visualcrossing'];

    /** Welche Anbieter werden für Vorhersage oder als Quelle je Wert gebraucht? */
    private function NeededSources(): array
    {
        $need = [$this->ReadPropertyString('ForecastProvider'), $this->ReadPropertyString('FallbackProvider')];
        foreach (self::VALUE_KEYS as $k) {
            $need[] = $this->ReadPropertyString('Src_' . $k);
            $need[] = $this->ReadPropertyString('Fb_' . $k);
        }
        if (in_array('max', $need)) {
            $need = array_merge($need, self::KEY_PROVIDERS, ['netatmo_public']);
        }
        return array_values(array_unique($need));
    }

    private function ProviderKey(string $p): string
    {
        $prop = ['owm' => 'OWMKey', 'meteoblue' => 'MeteoblueKey', 'tomorrow' => 'TomorrowKey', 'pirate' => 'PirateKey', 'visualcrossing' => 'VisualCrossingKey'][$p] ?? '';
        return $prop !== '' ? trim($this->ReadPropertyString($prop)) : '';
    }

    /** Ruft einen Anbieter mit API-Key ab und speichert aktuelle Werte + Tagesvorhersage. */
    private function FetchProvider(string $p, float $lat, float $lon): ?array
    {
        $cached = json_decode($this->GetBuffer('PV_' . $p), true);
        if (is_array($cached) && time() - $cached['ts'] < 120) {
            return $cached;
        }
        $key = $this->ProviderKey($p);
        if ($key === '') {
            return null;
        }
        $r = null;
        switch ($p) {
            case 'owm':
                $r = $this->FetchOwm($lat, $lon, $key);
                break;
            case 'meteoblue':
                $r = $this->FetchMeteoblue($lat, $lon, $key);
                break;
            case 'tomorrow':
                $r = $this->FetchTomorrow($lat, $lon, $key);
                break;
            case 'pirate':
                $r = $this->FetchPirate($lat, $lon, $key);
                break;
            case 'visualcrossing':
                $r = $this->FetchVisualCrossing($lat, $lon, $key);
                break;
        }
        if ($r !== null) {
            $r['ts'] = time();
            $this->SetBuffer('PV_' . $p, json_encode($r));
        }
        return $r;
    }

    private function ReadProviderCurrent(string $p): array
    {
        $j = json_decode($this->GetBuffer('PV_' . $p), true);
        if (!isset($j['current'])) {
            return [];
        }
        $c = $j['current'];
        if (time() - $j['ts'] > 3 * max(10, $this->ReadPropertyInteger('IntervalForecast')) * 60) {
            $c['stale'] = true;
        }
        return $c;
    }

    private function Day(string $date, $code, $tmax, $tmin, $rain, $prob, $wind, $gust, $dir, $uv, $snow = null): array
    {
        return ['date' => $date, 'code' => (int) $code, 'tmax' => $tmax === null ? null : round((float) $tmax, 1), 'tmin' => $tmin === null ? null : round((float) $tmin, 1),
            'rain' => $rain === null ? null : round((float) $rain, 1), 'prob' => $prob === null ? null : (int) round((float) $prob),
            'wind' => $wind === null ? null : round((float) $wind), 'gust' => $gust === null ? null : round((float) $gust),
            'dir' => $dir, 'uv' => $uv, 'snow' => $snow, 'et0' => null, 'sun' => null];
    }

    private function FetchOwm(float $lat, float $lon, string $key): ?array
    {
        $j = $this->HttpGetJson('https://api.openweathermap.org/data/3.0/onecall?lat=' . $lat . '&lon=' . $lon . '&units=metric&lang=de&exclude=minutely,hourly,alerts&appid=' . urlencode($key));
        if (!isset($j['daily'])) {
            return null;
        }
        $days = [];
        foreach ($j['daily'] as $d) {
            $days[] = $this->Day(date('Y-m-d', (int) $d['dt']), $this->OwmToWmo((int) ($d['weather'][0]['id'] ?? 803)), $d['temp']['max'], $d['temp']['min'],
                (float) ($d['rain'] ?? 0) + (float) ($d['snow'] ?? 0), ($d['pop'] ?? 0) * 100, $d['wind_speed'] * 3.6, ($d['wind_gust'] ?? $d['wind_speed']) * 3.6,
                $d['wind_deg'] ?? null, $d['uvi'] ?? null, $d['snow'] ?? null);
        }
        $c = $j['current'] ?? [];
        $cur = [
            'ts' => (int) ($c['dt'] ?? time()), 'temp' => $c['temp'] ?? null, 'hum' => $c['humidity'] ?? null, 'press' => $c['pressure'] ?? null,
            'wind' => isset($c['wind_speed']) ? $c['wind_speed'] * 3.6 : null, 'gust' => isset($c['wind_gust']) ? $c['wind_gust'] * 3.6 : null, 'dir' => $c['wind_deg'] ?? null,
            'rainRate' => (float) ($c['rain']['1h'] ?? 0), 'rainDay' => null, 'rad' => null, 'uv' => $c['uvi'] ?? null,
            'code' => isset($c['weather'][0]['id']) ? $this->OwmToWmo((int) $c['weather'][0]['id']) : null,
        ];
        return ['current' => $cur, 'days' => $days];
    }

    private function FetchMeteoblue(float $lat, float $lon, string $key): ?array
    {
        $url = 'https://my.meteoblue.com/packages/basic-1h_basic-day?apikey=' . urlencode($key) . '&lat=' . $lat . '&lon=' . $lon
            . '&format=json&windspeed=kmh&tz=' . urlencode(date_default_timezone_get());
        if ($this->ReadPropertyInteger('Elevation') > 0) {
            $url .= '&asl=' . $this->ReadPropertyInteger('Elevation');
        }
        $j = $this->HttpGetJson($url, 20);
        if (!isset($j['data_day']['time'])) {
            return null;
        }
        $d = $j['data_day'];
        $days = [];
        foreach ($d['time'] as $i => $date) {
            $days[] = $this->Day(substr($date, 0, 10), $this->MeteoblueDayToWmo((int) $d['pictocode'][$i]), $d['temperature_max'][$i], $d['temperature_min'][$i],
                $d['precipitation'][$i], $d['precipitation_probability'][$i] ?? null, $d['windspeed_max'][$i] ?? null, null, $d['winddirection'][$i] ?? null, $d['uvindex'][$i] ?? null);
        }
        $cur = [];
        $h = $j['data_1h'] ?? null;
        if ($h !== null) {
            $key = date('Y-m-d H:00');
            $i = array_search($key, $h['time']);
            if ($i !== false) {
                $cur = [
                    'ts' => time(), 'temp' => $h['temperature'][$i], 'hum' => $h['relativehumidity'][$i] ?? null, 'press' => $h['sealevelpressure'][$i] ?? null,
                    'wind' => $h['windspeed'][$i] ?? null, 'gust' => null, 'dir' => $h['winddirection'][$i] ?? null, 'rainRate' => $h['precipitation'][$i] ?? null,
                    'rainDay' => null, 'rad' => null, 'uv' => $h['uvindex'][$i] ?? null, 'code' => isset($h['pictocode'][$i]) ? $this->MeteoblueHourToWmo((int) $h['pictocode'][$i]) : null,
                ];
            }
        }
        return ['current' => $cur, 'days' => $days];
    }

    private function MeteoblueDayToWmo(int $p): int
    {
        return [1 => 0, 2 => 1, 3 => 2, 4 => 3, 5 => 45, 6 => 63, 7 => 80, 8 => 95, 9 => 73, 10 => 85, 11 => 68, 12 => 61, 13 => 71, 14 => 63, 15 => 73, 16 => 61, 17 => 71][$p] ?? 3;
    }

    private function MeteoblueHourToWmo(int $p): int
    {
        if ($p <= 3) {
            return 0;
        }
        if ($p <= 6) {
            return 1;
        }
        if ($p <= 9) {
            return 2;
        }
        if ($p <= 12) {
            return 3;
        }
        if ($p <= 18) {
            return 45;
        }
        return [19 => 3, 20 => 3, 21 => 3, 22 => 3, 23 => 63, 24 => 73, 25 => 65, 26 => 75, 27 => 95, 28 => 95, 29 => 75, 30 => 95, 31 => 80, 32 => 85, 33 => 61, 34 => 71, 35 => 68][$p] ?? 3;
    }

    private function FetchTomorrow(float $lat, float $lon, string $key): ?array
    {
        $loc = $lat . ',' . $lon;
        $j = $this->HttpGetJson('https://api.tomorrow.io/v4/weather/forecast?location=' . $loc . '&timesteps=1d&units=metric&apikey=' . urlencode($key), 20);
        if (!isset($j['timelines']['daily'])) {
            return null;
        }
        $days = [];
        foreach ($j['timelines']['daily'] as $d) {
            $v = $d['values'];
            $days[] = $this->Day(date('Y-m-d', strtotime($d['time'])), $this->TomorrowToWmo((int) ($v['weatherCodeMax'] ?? 1001)), $v['temperatureMax'] ?? null, $v['temperatureMin'] ?? null,
                (float) ($v['rainAccumulationSum'] ?? 0) + (float) ($v['snowAccumulationSum'] ?? 0) / 10, $v['precipitationProbabilityMax'] ?? ($v['precipitationProbabilityAvg'] ?? null),
                isset($v['windSpeedMax']) ? $v['windSpeedMax'] * 3.6 : null, isset($v['windGustMax']) ? $v['windGustMax'] * 3.6 : null, $v['windDirectionAvg'] ?? null, $v['uvIndexMax'] ?? null,
                $v['snowAccumulationSum'] ?? null);
        }
        $cur = [];
        $r = $this->HttpGetJson('https://api.tomorrow.io/v4/weather/realtime?location=' . $loc . '&units=metric&apikey=' . urlencode($key));
        if (isset($r['data']['values'])) {
            $v = $r['data']['values'];
            $cur = [
                'ts' => isset($r['data']['time']) ? strtotime($r['data']['time']) : time(), 'temp' => $v['temperature'] ?? null, 'hum' => $v['humidity'] ?? null,
                'press' => $v['pressureSeaLevel'] ?? ($v['pressureSurfaceLevel'] ?? null), 'wind' => isset($v['windSpeed']) ? $v['windSpeed'] * 3.6 : null,
                'gust' => isset($v['windGust']) ? $v['windGust'] * 3.6 : null, 'dir' => $v['windDirection'] ?? null, 'rainRate' => $v['precipitationIntensity'] ?? ($v['rainIntensity'] ?? null),
                'rainDay' => null, 'rad' => null, 'uv' => $v['uvIndex'] ?? null, 'code' => isset($v['weatherCode']) ? $this->TomorrowToWmo((int) $v['weatherCode']) : null,
            ];
        }
        return ['current' => $cur, 'days' => $days];
    }

    private function TomorrowToWmo(int $c): int
    {
        return [1000 => 0, 1100 => 1, 1101 => 2, 1102 => 3, 1001 => 3, 2000 => 45, 2100 => 45, 4000 => 53, 4001 => 63, 4200 => 61, 4201 => 65,
            5000 => 73, 5001 => 71, 5100 => 71, 5101 => 75, 6000 => 56, 6001 => 66, 6200 => 66, 6201 => 67, 7000 => 68, 7101 => 68, 7102 => 68, 8000 => 95][$c] ?? 3;
    }

    private function FetchPirate(float $lat, float $lon, string $key): ?array
    {
        $j = $this->HttpGetJson('https://api.pirateweather.net/forecast/' . rawurlencode($key) . '/' . $lat . ',' . $lon . '?units=si&exclude=minutely,hourly,alerts', 20);
        if (!isset($j['daily']['data'])) {
            return null;
        }
        $days = [];
        foreach ($j['daily']['data'] as $d) {
            // precipIntensity in mm/h (Tagesmittel) -> Tagessumme; precipAccumulation ist in cm
            $rain = isset($d['liquidAccumulation']) ? (float) $d['liquidAccumulation'] * 10 : (isset($d['precipIntensity']) ? (float) $d['precipIntensity'] * 24 : null);
            $days[] = $this->Day(date('Y-m-d', (int) $d['time']), $this->IconToWmo($d['icon'] ?? 'cloudy', (float) $rain), $d['temperatureHigh'] ?? ($d['temperatureMax'] ?? null),
                $d['temperatureLow'] ?? ($d['temperatureMin'] ?? null), $rain, isset($d['precipProbability']) ? $d['precipProbability'] * 100 : null,
                isset($d['windSpeed']) ? $d['windSpeed'] * 3.6 : null, isset($d['windGust']) ? $d['windGust'] * 3.6 : null, $d['windBearing'] ?? null, $d['uvIndex'] ?? null,
                isset($d['snowAccumulation']) ? $d['snowAccumulation'] : null);
        }
        $c = $j['currently'] ?? [];
        $cur = [
            'ts' => (int) ($c['time'] ?? time()), 'temp' => $c['temperature'] ?? null, 'hum' => isset($c['humidity']) ? $c['humidity'] * 100 : null, 'press' => $c['pressure'] ?? null,
            'wind' => isset($c['windSpeed']) ? $c['windSpeed'] * 3.6 : null, 'gust' => isset($c['windGust']) ? $c['windGust'] * 3.6 : null, 'dir' => $c['windBearing'] ?? null,
            'rainRate' => $c['precipIntensity'] ?? null, 'rainDay' => null, 'rad' => null, 'uv' => $c['uvIndex'] ?? null,
            'code' => isset($c['icon']) ? $this->IconToWmo($c['icon'], (float) ($c['precipIntensity'] ?? 0) * 24) : null,
        ];
        return ['current' => $cur, 'days' => $days];
    }

    private function FetchVisualCrossing(float $lat, float $lon, string $key): ?array
    {
        $j = $this->HttpGetJson('https://weather.visualcrossing.com/VisualCrossingWebServices/rest/services/timeline/' . $lat . ',' . $lon
            . '?unitGroup=metric&include=days,current&iconSet=icons2&lang=de&contentType=json&key=' . urlencode($key), 20);
        if (!isset($j['days'])) {
            return null;
        }
        $days = [];
        foreach ($j['days'] as $d) {
            $days[] = $this->Day($d['datetime'], $this->IconToWmo($d['icon'] ?? 'cloudy', (float) ($d['precip'] ?? 0)), $d['tempmax'] ?? null, $d['tempmin'] ?? null,
                $d['precip'] ?? null, $d['precipprob'] ?? null, $d['windspeed'] ?? null, $d['windgust'] ?? null, $d['winddir'] ?? null, $d['uvindex'] ?? null, $d['snow'] ?? null);
        }
        $c = $j['currentConditions'] ?? [];
        $cur = [
            'ts' => (int) ($c['datetimeEpoch'] ?? time()), 'temp' => $c['temp'] ?? null, 'hum' => $c['humidity'] ?? null, 'press' => $c['pressure'] ?? null,
            'wind' => $c['windspeed'] ?? null, 'gust' => $c['windgust'] ?? null, 'dir' => $c['winddir'] ?? null, 'rainRate' => $c['precip'] ?? null,
            'rainDay' => $j['days'][0]['precip'] ?? null, 'rad' => $c['solarradiation'] ?? null, 'uv' => $c['uvindex'] ?? null,
            'code' => isset($c['icon']) ? $this->IconToWmo($c['icon'], (float) ($c['precip'] ?? 0)) : null,
        ];
        return ['current' => $cur, 'days' => $days];
    }

    /** Icon-Namen im Dark-Sky-Stil (Pirate Weather, Visual Crossing) */
    private function IconToWmo(string $icon, float $rain = 0): int
    {
        if (strpos($icon, 'thunder') !== false) {
            return 95;
        }
        if (strpos($icon, 'snow-showers') !== false) {
            return 85;
        }
        if (strpos($icon, 'showers') !== false) {
            return 81;
        }
        return $this->BrightSkyIconToWmo($icon, $rain, 50);
    }

    // ------------------------------------------------------------------ Netatmo

    private function NetatmoToken(): ?string
    {
        $cid = trim($this->ReadPropertyString('NetatmoClientID'));
        $sec = trim($this->ReadPropertyString('NetatmoClientSecret'));
        if ($cid === '' || $sec === '') {
            return null;
        }
        $t = json_decode($this->ReadAttributeString('NetatmoToken'), true) ?: [];
        $propRT = trim($this->ReadPropertyString('NetatmoRefreshToken'));
        if ($propRT !== '' && ($t['seed'] ?? '') !== $propRT) {
            // neuer Refresh-Token im Formular eingetragen
            $t = ['seed' => $propRT, 'refresh' => $propRT, 'access' => '', 'expires' => 0];
        }
        if (($t['access'] ?? '') !== '' && $t['expires'] > time() + 60) {
            return $t['access'];
        }
        if (($t['refresh'] ?? '') === '') {
            return null;
        }
        $r = $this->HttpGetJson('https://api.netatmo.com/oauth2/token', 15, [], [
            'grant_type' => 'refresh_token', 'refresh_token' => $t['refresh'], 'client_id' => $cid, 'client_secret' => $sec,
        ]);
        if (!isset($r['access_token'])) {
            $this->SendDebug('Netatmo', 'Token-Erneuerung fehlgeschlagen', 0);
            return null;
        }
        $t['access'] = $r['access_token'];
        $t['refresh'] = $r['refresh_token'] ?? $t['refresh'];
        $t['expires'] = time() + (int) ($r['expires_in'] ?? 10800);
        $this->WriteAttributeString('NetatmoToken', json_encode($t));
        return $t['access'];
    }

    private function FetchNetatmo(float $lat, float $lon)
    {
        if (time() - (int) $this->GetBuffer('NetatmoTime') < 300) {
            return;
        }
        $own = $this->ReadPropertyString('StationMode') == 'netatmo';
        $pub = in_array('netatmo_public', $this->NeededSources());
        if (!$own && !$pub) {
            return;
        }
        $token = $this->NetatmoToken();
        if ($token === null) {
            return;
        }
        $hdr = ['Authorization: Bearer ' . $token];
        $this->SetBuffer('NetatmoTime', (string) time());
        if ($own) {
            $j = $this->HttpGetJson('https://api.netatmo.com/api/getstationsdata', 15, $hdr);
            $dev = $j['body']['devices'][0] ?? null;
            if ($dev !== null) {
                $d = ['ts' => (int) ($dev['dashboard_data']['time_utc'] ?? time()), 'press' => $dev['dashboard_data']['Pressure'] ?? null,
                    'inTemp' => $dev['dashboard_data']['Temperature'] ?? null, 'inHum' => $dev['dashboard_data']['Humidity'] ?? null];
                foreach ($dev['modules'] ?? [] as $m) {
                    $dd = $m['dashboard_data'] ?? [];
                    switch ($m['type'] ?? '') {
                        case 'NAModule1':
                            $d['temp'] = $dd['Temperature'] ?? null;
                            $d['hum'] = $dd['Humidity'] ?? null;
                            $d['ts'] = (int) ($dd['time_utc'] ?? $d['ts']);
                            break;
                        case 'NAModule2':
                            $d['wind'] = $dd['WindStrength'] ?? null;
                            $d['gust'] = $dd['GustStrength'] ?? null;
                            $d['dir'] = $dd['WindAngle'] ?? null;
                            break;
                        case 'NAModule3':
                            $d['rainRate'] = $dd['sum_rain_1'] ?? null;
                            $d['rainDay'] = $dd['sum_rain_24'] ?? null;
                            break;
                    }
                }
                $this->SetBuffer('NetatmoOwn', json_encode($d));
            }
        }
        if ($pub) {
            $km = max(1, $this->ReadPropertyInteger('NetatmoRadius'));
            $dLat = $km / 111.0;
            $dLon = $km / (111.0 * max(0.2, cos(deg2rad($lat))));
            $j = $this->HttpGetJson('https://api.netatmo.com/api/getpublicdata?lat_ne=' . ($lat + $dLat) . '&lon_ne=' . ($lon + $dLon)
                . '&lat_sw=' . ($lat - $dLat) . '&lon_sw=' . ($lon - $dLon) . '&filter=true', 20, $hdr);
            if (isset($j['body'])) {
                $this->SetBuffer('NetatmoPublic', json_encode($this->AggregateNetatmoPublic($j['body'])));
            }
        }
    }

    private function AggregateNetatmoPublic(array $body): array
    {
        $vals = ['temp' => [], 'hum' => [], 'press' => [], 'wind' => [], 'gust' => [], 'dir' => [], 'rainRate' => [], 'rainDay' => []];
        foreach ($body as $st) {
            foreach ($st['measures'] ?? [] as $m) {
                if (isset($m['res'], $m['type'])) {
                    $last = end($m['res']);
                    foreach ($m['type'] as $i => $t) {
                        $map = ['temperature' => 'temp', 'humidity' => 'hum', 'pressure' => 'press'][$t] ?? null;
                        if ($map !== null && isset($last[$i]) && is_numeric($last[$i])) {
                            $vals[$map][] = (float) $last[$i];
                        }
                    }
                }
                if (isset($m['rain_60min'])) {
                    $vals['rainRate'][] = (float) $m['rain_60min'];
                    $vals['rainDay'][] = (float) ($m['rain_24h'] ?? 0);
                }
                $ws = $m['wind_strength'] ?? ($m['wind_strengh'] ?? null);
                if ($ws !== null) {
                    $vals['wind'][] = (float) $ws;
                    $vals['gust'][] = (float) ($m['gust_strength'] ?? ($m['gust_strenght'] ?? $ws));
                    $vals['dir'][] = (float) ($m['wind_angle'] ?? 0);
                }
            }
        }
        $median = function (array $a) {
            if (count($a) == 0) {
                return null;
            }
            sort($a);
            $n = count($a);
            return $n % 2 ? $a[intdiv($n, 2)] : ($a[$n / 2 - 1] + $a[$n / 2]) / 2;
        };
        $out = ['ts' => time(), 'stations' => count($body)];
        foreach ($vals as $k => $a) {
            $out[$k] = $median($a);
        }
        return $out;
    }


    private function NormalizeOpenMeteoDaily(array $om): array
    {
        $d = $om['daily'];
        $today = date('Y-m-d');
        $out = [];
        foreach ($d['time'] as $i => $date) {
            if ($date < $today || $d['temperature_2m_max'][$i] === null) {
                continue;
            }
            $out[] = [
                'date' => $date, 'code' => (int) $d['weather_code'][$i],
                'tmax' => $d['temperature_2m_max'][$i], 'tmin' => $d['temperature_2m_min'][$i],
                'rain' => $d['precipitation_sum'][$i], 'prob' => $d['precipitation_probability_max'][$i],
                'wind' => $d['wind_speed_10m_max'][$i], 'gust' => $d['wind_gusts_10m_max'][$i], 'dir' => $d['wind_direction_10m_dominant'][$i],
                'uv' => $d['uv_index_max'][$i], 'snow' => $d['snowfall_sum'][$i], 'et0' => $d['et0_fao_evapotranspiration'][$i],
                'sun' => isset($d['sunshine_duration'][$i]) ? round($d['sunshine_duration'][$i] / 3600, 1) : null,
            ];
        }
        return $out;
    }

    private function FetchBrightSkyDaily(float $lat, float $lon): ?array
    {
        $n = $this->ReadPropertyInteger('ForecastDays');
        $url = 'https://api.brightsky.dev/weather?lat=' . $lat . '&lon=' . $lon . '&date=' . date('Y-m-d') . '&last_date=' . date('Y-m-d', strtotime('+' . min(10, $n) . ' days'))
            . '&tz=' . urlencode(date_default_timezone_get());
        $j = $this->HttpGetJson($url, 20);
        if (!isset($j['weather']) || count($j['weather']) == 0) {
            return null;
        }
        $prio = ['thunderstorm' => 9, 'hail' => 8, 'snow' => 7, 'sleet' => 6, 'rain' => 5, 'fog' => 4, 'wind' => 3, 'cloudy' => 3, 'partly-cloudy-day' => 2, 'partly-cloudy-night' => 2, 'clear-day' => 1, 'clear-night' => 1];
        $days = [];
        foreach ($j['weather'] as $w) {
            $date = substr($w['timestamp'], 0, 10);
            $hour = (int) substr($w['timestamp'], 11, 2);
            if (!isset($days[$date])) {
                $days[$date] = ['date' => $date, 'tmax' => null, 'tmin' => null, 'rain' => 0.0, 'prob' => 0, 'wind' => 0, 'gust' => 0, 'dir' => null, 'uv' => null, 'snow' => null, 'et0' => null, 'sun' => 0.0, 'icon' => 'clear-day', 'ip' => 0, 'cl' => []];
            }
            $x = &$days[$date];
            if (($w['temperature'] ?? null) !== null) {
                $x['tmax'] = $x['tmax'] === null ? $w['temperature'] : max($x['tmax'], $w['temperature']);
                $x['tmin'] = $x['tmin'] === null ? $w['temperature'] : min($x['tmin'], $w['temperature']);
            }
            $x['rain'] += (float) ($w['precipitation'] ?? 0);
            $x['prob'] = max($x['prob'], (int) ($w['precipitation_probability'] ?? 0));
            $x['wind'] = max($x['wind'], (float) ($w['wind_speed'] ?? 0));
            $x['gust'] = max($x['gust'], (float) ($w['wind_gust_speed'] ?? 0));
            $x['sun'] += (float) ($w['sunshine'] ?? 0) / 60;
            if ($hour >= 7 && $hour <= 19 && isset($w['icon'])) {
                $p = $prio[$w['icon']] ?? 0;
                if ($p > $x['ip']) {
                    $x['ip'] = $p;
                    $x['icon'] = $w['icon'];
                }
                $x['cl'][] = (float) ($w['cloud_cover'] ?? 0);
            }
            unset($x);
        }
        $out = [];
        foreach ($days as $x) {
            if ($x['tmax'] === null) {
                continue;
            }
            $cl = count($x['cl']) ? array_sum($x['cl']) / count($x['cl']) : 50;
            $x['code'] = $this->BrightSkyIconToWmo($x['icon'], $x['rain'], $cl);
            $x['rain'] = round($x['rain'], 1);
            $x['sun'] = round($x['sun'], 1);
            unset($x['icon'], $x['ip'], $x['cl']);
            $out[] = $x;
        }
        return $out;
    }

    private function BrightSkyIconToWmo(?string $icon, float $rain = 0, float $cloud = 50): int
    {
        switch ($icon) {
            case 'clear-day':
            case 'clear-night':
                return 0;
            case 'partly-cloudy-day':
            case 'partly-cloudy-night':
                return $cloud > 60 ? 3 : 2;
            case 'cloudy':
            case 'wind':
                return 3;
            case 'fog':
                return 45;
            case 'rain':
                return $rain > 10 ? 65 : ($rain > 3 ? 63 : 61);
            case 'sleet':
                return 68;
            case 'snow':
                return $rain > 5 ? 75 : 71;
            case 'hail':
                return 89;
            case 'thunderstorm':
                return 95;
        }
        return 3;
    }

    private function OwmToWmo(int $id): int
    {
        if ($id >= 200 && $id < 300) {
            return 95;
        }
        if ($id >= 300 && $id < 400) {
            return 53;
        }
        if ($id == 511) {
            return 66;
        }
        if ($id >= 520 && $id < 600) {
            return 81;
        }
        if ($id >= 500 && $id < 600) {
            return $id == 500 ? 61 : ($id == 501 ? 63 : 65);
        }
        if ($id >= 611 && $id <= 616) {
            return 68;
        }
        if ($id >= 620 && $id < 700) {
            return 85;
        }
        if ($id >= 600 && $id < 700) {
            return $id == 600 ? 71 : ($id == 601 ? 73 : 75);
        }
        if ($id >= 700 && $id < 800) {
            return 45;
        }
        return [800 => 0, 801 => 1, 802 => 2][$id] ?? 3;
    }

    private function FetchWUStation()
    {
        $key = $this->ReadPropertyString('WUKey');
        $sid = $this->ReadPropertyString('WUStationID');
        if ($key === '' || $sid === '') {
            return;
        }
        $j = $this->HttpGetJson('https://api.weather.com/v2/pws/observations/current?stationId=' . urlencode($sid) . '&format=json&units=m&numericPrecision=decimal&apiKey=' . urlencode($key));
        $o = $j['observations'][0] ?? null;
        if ($o === null) {
            return;
        }
        $m = $o['metric'] ?? [];
        $this->SetBuffer('WU', json_encode([
            'ts' => (int) ($o['epoch'] ?? time()), 'temp' => $m['temp'] ?? null, 'hum' => $o['humidity'] ?? null, 'press' => $m['pressure'] ?? null,
            'wind' => $m['windSpeed'] ?? null, 'gust' => $m['windGust'] ?? null, 'dir' => $o['winddir'] ?? null,
            'rainRate' => $m['precipRate'] ?? null, 'rainDay' => $m['precipTotal'] ?? null, 'rad' => $o['solarRadiation'] ?? null, 'uv' => $o['uv'] ?? null,
        ]));
    }

    private function FetchDwdPollen()
    {
        $last = (int) $this->GetBuffer('PollenTime');
        if (time() - $last < 3 * 3600 && $this->GetBuffer('Pollen') !== '') {
            return;
        }
        $j = $this->HttpGetJson('https://opendata.dwd.de/climate_environment/health/alerts/s31fg.json');
        if (!isset($j['content'])) {
            return;
        }
        $region = $this->ReadPropertyInteger('PollenRegion');
        $hit = null;
        foreach ($j['content'] as $c) {
            if ((int) $c['partregion_id'] == $region || ((int) $c['partregion_id'] == -1 && (int) $c['region_id'] == $region)) {
                $hit = $c;
                break;
            }
        }
        if ($hit === null) {
            $this->SendDebug('Pollen', 'Region ' . $region . ' nicht gefunden', 0);
            return;
        }
        $this->SetBuffer('Pollen', json_encode(['name' => $hit['partregion_name'] ?: $hit['region_name'], 'pollen' => $hit['Pollen']]));
        $this->SetBuffer('PollenTime', (string) time());
    }

    private function FetchClimate(float $lat, float $lon)
    {
        if ($this->ReadAttributeString('Climate') !== '' || time() - $this->ReadAttributeInteger('ClimateTry') < 86400) {
            return;
        }
        $this->WriteAttributeInteger('ClimateTry', time());
        $j = $this->HttpGetJson('https://archive-api.open-meteo.com/v1/archive?latitude=' . $lat . '&longitude=' . $lon
            . '&start_date=1991-01-01&end_date=2020-12-31&daily=temperature_2m_mean&timezone=auto', 60);
        if (!isset($j['daily']['time'])) {
            return;
        }
        $sum = [];
        $cnt = [];
        foreach ($j['daily']['time'] as $i => $date) {
            $t = $j['daily']['temperature_2m_mean'][$i];
            if ($t === null) {
                continue;
            }
            $doy = min(365, (int) date('z', strtotime($date)));
            $sum[$doy] = ($sum[$doy] ?? 0) + $t;
            $cnt[$doy] = ($cnt[$doy] ?? 0) + 1;
        }
        $clim = [];
        for ($d = 0; $d <= 365; $d++) {
            $s = 0;
            $c = 0;
            for ($k = -7; $k <= 7; $k++) {
                $x = ($d + $k + 366) % 366;
                if (isset($sum[$x])) {
                    $s += $sum[$x];
                    $c += $cnt[$x];
                }
            }
            $clim[$d] = $c ? round($s / $c, 1) : null;
        }
        $this->WriteAttributeString('Climate', json_encode($clim));
    }

    private const DWD_THR = [0.1, 0.2, 0.4, 1, 2, 3, 5, 7.5, 10, 15, 30, 45, 75, 100, 150];
    private const DWD_COL = ['#00ffff', '#00cc99', '#009933', '#4db300', '#99cc00', '#cce600', '#ffff00', '#ffc400', '#ff8900', '#ff4500', '#fe0000', '#e5004c', '#cc0098', '#6600cb', '#0000fe'];

    private function SummarizeRadar(array $j): array
    {
        $frames = $j['radar'];
        $pos = $j['latlon_position'] ?? null;
        $now = time();
        $cur = 0;
        $series = [];
        foreach ($frames as $i => $f) {
            $grid = $f['precipitation_5'];
            $h = count($grid);
            $w = $h ? count($grid[0]) : 0;
            $px = $pos !== null ? (int) round($pos['x']) : intdiv($w, 2);
            $py = $pos !== null ? (int) round($pos['y']) : intdiv($h, 2);
            $mx = 0;
            for ($y = $py - 1; $y <= $py + 1; $y++) {
                for ($x = $px - 1; $x <= $px + 1; $x++) {
                    if (isset($grid[$y][$x])) {
                        $mx = max($mx, (int) $grid[$y][$x]);
                    }
                }
            }
            $ts = strtotime($f['timestamp']);
            $series[] = [$ts, round($mx * 0.12, 2)]; // 0,01 mm/5 min -> mm/h
            if ($ts <= $now) {
                $cur = $i;
            }
        }
        $grid = $frames[$cur]['precipitation_5'] ?? [];
        $lv = [];
        foreach ($grid as $row) {
            $s = '';
            foreach ($row as $v) {
                $s .= dechex($this->RadarLevel($v * 0.12));
            }
            $lv[] = $s;
        }
        $h = count($grid);
        $w = $h ? count($grid[0]) : 0;
        // Bildfolge für die Animation: letzte 2 h alle 10 min, danach Prognose bis +60 min alle 15 min
        $loop = [];
        $lastTs = 0;
        foreach ($frames as $i => $f) {
            $ts = strtotime($f['timestamp']);
            $past = $i <= $cur;
            if ($ts < $now - 2 * 3600 - 300 || $ts > $now + 3600) {
                continue;
            }
            if ($i != $cur && $lastTs > 0 && $ts - $lastTs < ($past ? 600 : 900)) {
                continue;
            }
            if ($past && $i != $cur && (($cur - $i) % 2) != 0) {
                continue;
            }
            $rows = [];
            foreach ($f['precipitation_5'] as $row) {
                $s = '';
                foreach ($row as $val) {
                    $s .= dechex($this->RadarLevel($val * 0.12));
                }
                $rows[] = $s;
            }
            $loop[] = ['ts' => $ts, 'fc' => !$past, 'grid' => $rows];
            $lastTs = $ts;
        }
        return [
            'loop' => $loop,
            'ts' => isset($frames[$cur]) ? strtotime($frames[$cur]['timestamp']) : $now,
            'grid' => $lv, 'w' => $w, 'h' => $h,
            'px' => $pos !== null ? $pos['x'] : $w / 2, 'py' => $pos !== null ? $pos['y'] : $h / 2,
            'series' => $series,
        ];
    }

    /** Stufe 0–15 nach der Farbskala der DWD-Radarkarte (gleiche Schwellen wie dort) */
    private function RadarLevel(float $mmh): int
    {
        $l = 0;
        foreach (self::DWD_THR as $i => $t) {
            if ($mmh >= $t) {
                $l = $i + 1;
            }
        }
        return $l;
    }

    private function ProcessAlerts(array $alerts)
    {
        $min = $this->ReadPropertyInteger('WarnMinLevel');
        $known = json_decode($this->ReadAttributeString('AlertIds'), true) ?: [];
        $current = [];
        foreach ($alerts as $a) {
            if (($a['status'] ?? 'actual') != 'actual') {
                continue;
            }
            $id = (string) ($a['alert_id'] ?? $a['id']);
            $current[] = $id;
            $lvl = $this->SeverityLevel($a['severity'] ?? null);
            if (!in_array($id, $known) && $lvl >= $min) {
                $title = 'DWD: ' . ($a['event_de'] ?? 'Warnung');
                $text = trim(($a['headline_de'] ?? '') . "\n" . ($a['description_de'] ?? ''));
                $this->Notify($title, $text, $lvl);
                $this->RunEventScript('DWD_WARNUNG', ['LEVEL' => $lvl, 'EVENT' => $a['event_de'] ?? '', 'HEADLINE' => $a['headline_de'] ?? '', 'TEXT' => $a['description_de'] ?? '']);
            }
        }
        $this->WriteAttributeString('AlertIds', json_encode($current));
    }

    private function SeverityLevel(?string $s): int
    {
        return ['minor' => 1, 'moderate' => 2, 'severe' => 3, 'extreme' => 4][$s ?? ''] ?? 1;
    }

    private function Notify(string $title, string $text, int $level)
    {
        $visu = $this->ReadPropertyInteger('NotifyVisuID');
        if ($visu > 1 && IPS_InstanceExists($visu)) {
            $short = mb_substr(str_replace("\n", ' ', $text), 0, 250);
            try {
                if (function_exists('VISU_PostNotification')) {
                    @VISU_PostNotification($visu, $title, $short, 'Warning', $this->InstanceID);
                } elseif (function_exists('WFC_PushNotification')) {
                    @WFC_PushNotification($visu, mb_substr($title, 0, 32), mb_substr($short, 0, 256), 'alarm', $this->InstanceID);
                }
            } catch (Throwable $e) {
                $this->SendDebug('Notify', $e->getMessage(), 0);
            }
        }
        $smtp = $this->ReadPropertyInteger('NotifySMTPID');
        if ($smtp > 1 && IPS_InstanceExists($smtp) && function_exists('SMTP_SendMail')) {
            @SMTP_SendMail($smtp, $title, $text);
        }
    }

    private function RunEventScript(string $event, array $data)
    {
        $sid = $this->ReadPropertyInteger('EventScriptID');
        if ($sid > 1 && IPS_ScriptExists($sid)) {
            $params = ['EVENT' => $event, 'INSTANCE' => $this->InstanceID];
            foreach ($data as $k => $v) {
                $params[$k] = is_scalar($v) ? (string) $v : json_encode($v);
            }
            IPS_RunScriptEx($sid, $params);
        }
    }

    // ------------------------------------------------------------------ Quellen & aktuelle Werte

    private function NeedsDwdCurrent(): bool
    {
        foreach (self::VALUE_KEYS as $k) {
            if (in_array($this->ReadPropertyString('Src_' . $k), ['dwd', 'max']) || in_array($this->ReadPropertyString('Fb_' . $k), ['dwd', 'max'])) {
                return true;
            }
        }
        return false;
    }

    private function VarValue(string $prop): ?float
    {
        $id = $this->ReadPropertyInteger($prop);
        if ($id <= 1 || !IPS_VariableExists($id)) {
            return null;
        }
        $v = GetValue($id);
        return is_numeric($v) ? (float) $v : null;
    }

    private const STATION_VARS = ['Temperature', 'Humidity', 'Pressure', 'WindSpeed', 'WindGust', 'WindDir', 'RainRate', 'RainDay', 'Radiation', 'UV'];

    /** Ist überhaupt eine eigene Station eingerichtet? Ohne Zuordnung bzw. ohne Zugangsdaten keine Ausfallmeldung */
    private function StationActive(): bool
    {
        switch ($this->ReadPropertyString('StationMode')) {
            case 'none':
                return false;
            case 'variables':
                foreach (self::STATION_VARS as $sv) {
                    $vid = $this->ReadPropertyInteger('Var_' . $sv);
                    if ($vid > 1 && IPS_VariableExists($vid)) {
                        return true;
                    }
                }
                return false;
            case 'wu':
                return trim($this->ReadPropertyString('WUKey')) !== '' && trim($this->ReadPropertyString('WUStationID')) !== '';
            default:
                return true;
        }
    }

    private function ReadStation(): array
    {
        $empty = ['ts' => 0, 'temp' => null, 'hum' => null, 'press' => null, 'wind' => null, 'gust' => null, 'dir' => null, 'rainRate' => null,
            'rainDay' => null, 'rad' => null, 'uv' => null, 'code' => null, 'inTemp' => null, 'inHum' => null, 'lDist' => null, 'lCount' => null];
        $mode = $this->ReadPropertyString('StationMode');
        $d = $empty;
        if ($mode == 'variables') {
            $d['temp'] = $this->VarValue('Var_Temperature');
            $d['hum'] = $this->VarValue('Var_Humidity');
            $d['press'] = $this->VarValue('Var_Pressure');
            $f = $this->ReadPropertyString('WindUnit') == 'ms' ? 3.6 : 1.0;
            $w = $this->VarValue('Var_WindSpeed');
            $g = $this->VarValue('Var_WindGust');
            $d['wind'] = $w === null ? null : $w * $f;
            $d['gust'] = $g === null ? null : $g * $f;
            $d['dir'] = $this->VarValue('Var_WindDir');
            $d['rainRate'] = $this->VarValue('Var_RainRate');
            $d['rainDay'] = $this->VarValue('Var_RainDay');
            $d['rad'] = $this->VarValue('Var_Radiation');
            $d['uv'] = $this->VarValue('Var_UV');
            $d['lDist'] = $this->VarValue('Var_LightningDist');
            $d['lCount'] = $this->VarValue('Var_LightningCount');
            // letzte Aktualisierung irgendeiner zugeordneten Außen-Variable (manche Stationen schreiben nur bei Änderung)
            $d['ts'] = 0;
            foreach (self::STATION_VARS as $sv) {
                $vid = $this->ReadPropertyInteger('Var_' . $sv);
                if ($vid > 1 && IPS_VariableExists($vid)) {
                    $d['ts'] = max($d['ts'], IPS_GetVariable($vid)['VariableUpdated']);
                }
            }
            if ($d['press'] !== null && $this->ReadPropertyBoolean('PressureIsAbsolute')) {
                $d['press'] = $this->ReducePressure($d['press'], $d['temp'] ?? 10.0);
            }
        } elseif ($mode == 'webhook') {
            $h = json_decode($this->ReadAttributeString('Hook'), true) ?: [];
            $d = array_merge($empty, $h);
        } elseif ($mode == 'wu') {
            $h = json_decode($this->GetBuffer('WU'), true) ?: [];
            $d = array_merge($empty, $h);
        } elseif ($mode == 'netatmo') {
            $h = json_decode($this->GetBuffer('NetatmoOwn'), true) ?: [];
            $d = array_merge($empty, $h);
        }
        if ($d['inTemp'] === null) {
            $d['inTemp'] = $this->VarValue('Var_IndoorTemp');
        }
        if ($d['inHum'] === null) {
            $d['inHum'] = $this->VarValue('Var_IndoorHumidity');
        }
        if ($this->StationActive() && $d['ts'] > 0 && time() - $d['ts'] > $this->ReadPropertyInteger('StaleMinutes') * 60) {
            $d['stale'] = true;
        }
        return $d;
    }

    private function ReducePressure(float $p, float $t): float
    {
        $h = $this->GetElevation();
        return $p * pow(1 - (0.0065 * $h) / ($t + 0.0065 * $h + 273.15), -5.257);
    }

    private function GetElevation(): float
    {
        if ($this->ReadPropertyInteger('Elevation') > 0) {
            return (float) $this->ReadPropertyInteger('Elevation');
        }
        $om = json_decode($this->GetBuffer('OM'), true);
        return (float) ($om['elevation'] ?? 0);
    }

    private function ReadDwdCurrent(): array
    {
        $j = json_decode($this->GetBuffer('DWDCur'), true);
        $w = $j['w'] ?? null;
        if ($w === null) {
            return [];
        }
        return [
            'ts' => strtotime($w['timestamp']), 'temp' => $w['temperature'], 'hum' => $w['relative_humidity'], 'press' => $w['pressure_msl'],
            'wind' => $w['wind_speed_10'], 'gust' => $w['wind_gust_speed_10'], 'dir' => $w['wind_direction_10'],
            'rainRate' => $w['precipitation_60'], 'rainDay' => null,
            'rad' => $w['solar_60'] !== null ? $w['solar_60'] * 1000 : null, 'uv' => null,
            'code' => isset($w['icon']) ? $this->BrightSkyIconToWmo($w['icon'], (float) ($w['precipitation_60'] ?? 0), (float) ($w['cloud_cover'] ?? 50)) : null,
            'station' => $j['s']['station_name'] ?? '',
        ];
    }

    private function ReadModelCurrent(?array $om): array
    {
        if (!isset($om['current'])) {
            return [];
        }
        $c = $om['current'];
        $h = $this->HourIndex($om);
        $today = date('Y-m-d');
        $rainDay = 0.0;
        foreach ($om['hourly']['time'] as $i => $t) {
            if (substr($t, 0, 10) == $today && $i <= $h) {
                $rainDay += (float) $om['hourly']['precipitation'][$i];
            }
        }
        return [
            'ts' => time(), 'temp' => $c['temperature_2m'], 'hum' => $c['relative_humidity_2m'], 'press' => $c['pressure_msl'],
            'wind' => $c['wind_speed_10m'], 'gust' => $c['wind_gusts_10m'], 'dir' => $c['wind_direction_10m'],
            'rainRate' => $c['precipitation'] * 4, 'rainDay' => round($rainDay, 1), 'rad' => $c['shortwave_radiation'] ?? null,
            'uv' => $h !== null ? $om['hourly']['uv_index'][$h] : null, 'code' => $c['weather_code'], 'cloud' => $c['cloud_cover'],
            'feels' => $c['apparent_temperature'], 'isDay' => $c['is_day'],
            'vis' => $h !== null ? $om['hourly']['visibility'][$h] : null,
        ];
    }

    private function HourIndex(?array $om): ?int
    {
        if (!isset($om['hourly']['time'])) {
            return null;
        }
        $key = date('Y-m-d\TH:00');
        $i = array_search($key, $om['hourly']['time']);
        return $i === false ? null : (int) $i;
    }

    private function Resolve(string $key, array $src, ?float $modelTemp): array
    {
        $fields = [
            'Temperature' => ['temp'], 'Humidity' => ['hum'], 'Pressure' => ['press'], 'Wind' => ['wind', 'gust', 'dir'],
            'Rain' => ['rainRate', 'rainDay'], 'Radiation' => ['rad'], 'UV' => ['uv'], 'Condition' => ['code'],
        ][$key];
        foreach ([$this->ReadPropertyString('Src_' . $key), $this->ReadPropertyString('Fb_' . $key)] as $s) {
            if ($s == 'none') {
                continue;
            }
            if ($s == 'max') {
                $res = [];
                foreach ($fields as $f) {
                    $vals = [];
                    foreach (array_merge(['station', 'dwd', 'model', 'netatmo_public'], self::KEY_PROVIDERS) as $x) {
                        if (isset($src[$x][$f]) && $src[$x][$f] !== null && empty($src[$x]['stale'])) {
                            $vals[] = (float) $src[$x][$f];
                        }
                    }
                    $res[$f] = count($vals) ? ($f == 'dir' ? $vals[0] : max($vals)) : null;
                }
                if ($res[$fields[0]] !== null) {
                    return [$res, 'max'];
                }
                continue;
            }
            $d = $src[$s] ?? [];
            if (!isset($d[$fields[0]]) || $d[$fields[0]] === null || !empty($d['stale'])) {
                continue;
            }
            if ($this->ReadPropertyBoolean('CheckPlausibility') && !$this->Plausible($key, $d, $modelTemp)) {
                $this->SendDebug('Plausibilität', $key . ' aus ' . $s . ' verworfen', 0);
                continue;
            }
            $res = [];
            foreach ($fields as $f) {
                $res[$f] = $d[$f] ?? null;
            }
            // Fehlende Teilwerte (z. B. Tagessumme) aus dem Modell ergänzen
            foreach ($fields as $f) {
                if ($res[$f] === null && isset($src['model'][$f])) {
                    $res[$f] = $src['model'][$f];
                }
            }
            return [$res, $s];
        }
        // letzte Rückfallebene: eigene Station, dann Modell, dann DWD – Hauptsache ein Wert (z. B. UV 0 nachts)
        foreach (['station', 'model', 'dwd'] as $s) {
            $d = $src[$s] ?? [];
            if (isset($d[$fields[0]]) && $d[$fields[0]] !== null && empty($d['stale'])) {
                $res = [];
                foreach ($fields as $f) {
                    $res[$f] = $d[$f] ?? null;
                }
                return [$res, $s];
            }
        }
        $res = [];
        foreach ($fields as $f) {
            $res[$f] = null;
        }
        return [$res, ''];
    }

    private function Plausible(string $key, array $d, ?float $modelTemp): bool
    {
        switch ($key) {
            case 'Temperature':
                return $d['temp'] > -45 && $d['temp'] < 55 && ($modelTemp === null || abs($d['temp'] - $modelTemp) <= 8);
            case 'Humidity':
                return $d['hum'] >= 1 && $d['hum'] <= 100;
            case 'Pressure':
                return $d['press'] >= 900 && $d['press'] <= 1085;
            case 'Wind':
                return $d['wind'] >= 0 && $d['wind'] < 250;
            case 'Rain':
                return $d['rainRate'] >= 0 && $d['rainRate'] < 300;
            case 'Radiation':
                return $d['rad'] >= 0 && $d['rad'] < 1500;
            case 'UV':
                return $d['uv'] >= 0 && $d['uv'] < 17;
        }
        return true;
    }

    // ------------------------------------------------------------------ Auswertung

    private function Refresh(bool $fromStation)
    {
        // Timer laufen parallel: nur ein Aufbau der Kachel gleichzeitig (Statistik/Verlauf sonst doppelt geschrieben)
        $lock = 'WPRO_Refresh_' . $this->InstanceID;
        if (function_exists('IPS_SemaphoreEnter') && !IPS_SemaphoreEnter($lock, 15000)) {
            $this->SendDebug('Refresh', 'übersprungen – läuft bereits', 0);
            return;
        }
        try {
            $this->RefreshInner($fromStation);
        } finally {
            if (function_exists('IPS_SemaphoreLeave')) {
                IPS_SemaphoreLeave($lock);
            }
        }
    }

    private function RefreshInner(bool $fromStation)
    {
        $ll = $this->GetLatLon();
        if ($ll === null) {
            return;
        }
        [$lat, $lon] = $ll;
        $om = json_decode($this->GetBuffer('OM'), true);
        $station = $this->ReadStation();
        $src = ['station' => $station, 'dwd' => $this->ReadDwdCurrent(), 'model' => $this->ReadModelCurrent($om)];
        foreach (self::KEY_PROVIDERS as $p) {
            $src[$p] = $this->ReadProviderCurrent($p);
        }
        $np = json_decode($this->GetBuffer('NetatmoPublic'), true) ?: [];
        if (isset($np['ts']) && time() - $np['ts'] > 1800) {
            $np['stale'] = true;
        }
        $src['netatmo_public'] = $np;
        $modelTemp = $src['model']['temp'] ?? null;
        if ($this->StationActive() && ($station['temp'] === null || !empty($station['stale']))) {
            if ($this->GetStatus() == 102) {
                $this->SetStatus(203);
            }
        } elseif ($this->GetStatus() == 203) {
            $this->SetStatus(102);
        }

        $c = [];
        $used = [];
        foreach (self::VALUE_KEYS as $k) {
            [$vals, $s] = $this->Resolve($k, $src, $modelTemp);
            $c = array_merge($c, $vals);
            $used[$k] = $s;
        }
        $c['used'] = $used;
        $c['cloud'] = $src['model']['cloud'] ?? null;
        $c['vis'] = $src['model']['vis'] ?? null;
        $c['isDay'] = $src['model']['isDay'] ?? 1;
        $c['dwdStation'] = $src['dwd']['station'] ?? '';
        if ($c['temp'] !== null && $c['hum'] !== null) {
            $c['dew'] = $this->DewPoint($c['temp'], $c['hum']);
            $c['absHum'] = $this->AbsHumidity($c['temp'], $c['hum']);
        } else {
            $c['dew'] = null;
            $c['absHum'] = null;
        }
        $c['feels'] = $c['temp'] !== null ? $this->FeelsLike($c['temp'], (float) ($c['hum'] ?? 50), (float) ($c['wind'] ?? 0)) : null;
        $c['inTemp'] = $station['inTemp'];
        $c['inHum'] = $station['inHum'];
        $c['lDist'] = $station['lDist'];
        $c['lCount'] = $station['lCount'];

        $fc = json_decode($this->GetBuffer('FC'), true);
        $days = $fc['days'] ?? [];
        $v = ['c' => $c, 'days' => $days, 'provider' => $fc['provider'] ?? ''];

        // Trends, Min/Max, Statistik
        $this->UpdateHistory($c, $fromStation);
        $v['trend'] = $this->Trends();
        $v['stats'] = $this->UpdateStats($c, $om, $fromStation);

        $v['sun'] = $this->SunMoon($lat, $lon, $om);
        $v['alerts'] = $this->AlertView();
        $v['radar'] = json_decode($this->GetBuffer('Radar'), true);
        $v['nowcast'] = $this->Nowcast($v['radar']);
        $v['pollen'] = $this->PollenView();
        $v['air'] = $this->AirView();
        $v['wx'] = $this->DerivedWeather($om, $c, $days);
        $v['clim'] = $this->ClimateDeviation($om);
        $v['heat'] = $this->HeatingView($om, $c, $v['stats']);
        $v['auto'] = $this->Automation($om, $c, $v);
        $v['watch'] = $this->StationWatch($station);
        $v['acc'] = $this->Accuracy($om, $c, $days, $v['stats'], $fromStation);
        $v['chart'] = $this->ChartData($om);
        $v['hours'] = $this->HoursByDay($om);
        $v['dwd'] = $this->DwdView();

        $this->WriteVariables($v);
        $this->Render($v);
    }

    // ------------------------------------------------------------------ v1.6: Stationsüberwachung, Vorhersagegüte, Stundengrafik

    private function StationWatch(array $station): array
    {
        $mode = $this->ReadPropertyString('StationMode');
        $w = ['active' => false, 'online' => true, 'last' => (int) $station['ts'], 'minutes' => 0];
        if (!$this->Feat('F_StationWatch') || !$this->StationActive()) {
            return $w;
        }
        $w['active'] = true;
        // Prüfzeit: erst wenn so lange nichts kam, gilt die Station als ausgefallen (eigene Einstellung, unabhängig von „Daten veraltet nach“)
        $limit = max(5, $this->ReadPropertyInteger('StationWatchMinutes')) * 60;
        $age = $station['ts'] > 0 ? time() - (int) $station['ts'] : PHP_INT_MAX;
        $w['minutes'] = $station['ts'] > 0 ? intdiv($age, 60) : -1;
        $prev = $this->ReadAttributeInteger('StationState');
        $w['online'] = $station['ts'] > 0 && $age <= $limit && $station['temp'] !== null;
        $state = $w['online'] ? 1 : 0;
        if ($prev != $state) {
            $this->WriteAttributeInteger('StationState', $state);
            if ($prev != -1) {
                $text = $w['online'] ? 'Wetterstation sendet wieder Daten'
                    : 'Wetterstation sendet keine Daten mehr' . ($w['minutes'] > 0 ? ' (seit ' . $w['minutes'] . ' min)' : '');
                $notify = $w['online'] ? $this->ReadPropertyBoolean('StationWatchOnlineMsg') : true;
                if ($notify) {
                    $this->LogMessage($text, $w['online'] ? KL_NOTIFY : KL_WARNING);
                    $this->RunEventScript($w['online'] ? 'STATION_ONLINE' : 'STATION_OFFLINE', ['TEXT' => $text, 'LAST' => $w['last']]);
                }
            }
        }
        return $w;
    }

    /**
     * Vergleicht die Vortagesprognose (Max, Min, Regen) mit den Messwerten der eigenen Station.
     * Gemerkt wird jeweils die letzte Prognose für „morgen“ vor Mitternacht.
     */
    private function Accuracy(?array $om, array $c, array $days, array $stats, bool $fromStation): array
    {
        $r = ['active' => $this->Feat('F_Accuracy'), 'n' => 0, 'tmax' => null, 'tmin' => null, 'bias' => null, 'rainHit' => null,
            'last' => null, 'list' => [], 'now' => null, 'model' => null];
        if (!$r['active']) {
            return $r;
        }
        $log = json_decode($this->ReadAttributeString('FcLog'), true) ?: [];
        $acc = json_decode($this->ReadAttributeString('AccLog'), true) ?: [];
        // Prognose für morgen merken
        $tomorrow = date('Y-m-d', strtotime('tomorrow'));
        foreach ($days as $d) {
            if (($d['date'] ?? '') == $tomorrow && $d['tmax'] !== null) {
                $log[$tomorrow] = ['tmax' => round((float) $d['tmax'], 1), 'tmin' => round((float) $d['tmin'], 1), 'rain' => round((float) ($d['rain'] ?? 0), 1)];
            }
        }
        // abgeschlossenen Tag auswerten
        $cl = $stats['closed'] ?? null;
        if ($cl !== null && isset($log[$cl['date']]) && $this->StationActive() && !in_array($cl['date'], array_column($acc, 0), true)) {
            $f = $log[$cl['date']];
            $acc[] = [$cl['date'], $f['tmax'], round($cl['tmax'], 1), $f['tmin'], round($cl['tmin'], 1), $f['rain'], round($cl['rain'], 1)];
        }
        $keep = max(7, min(365, $this->ReadPropertyInteger('AccuracyDays')));
        $acc = array_slice($acc, -$keep);
        $log = array_filter($log, function ($k) {
            return $k >= date('Y-m-d', strtotime('-3 days'));
        }, ARRAY_FILTER_USE_KEY);
        $this->WriteAttributeString('FcLog', json_encode($log));
        $this->WriteAttributeString('AccLog', json_encode(array_values($acc)));

        $n = count($acc);
        $r['n'] = $n;
        if ($n > 0) {
            $eMax = $eMin = $bias = 0.0;
            $hit = 0;
            foreach ($acc as $a) {
                $eMax += abs($a[1] - $a[2]);
                $eMin += abs($a[3] - $a[4]);
                $bias += (($a[1] - $a[2]) + ($a[3] - $a[4])) / 2;
                $hit += (($a[5] >= 0.5) == ($a[6] >= 0.5)) ? 1 : 0;
            }
            $r['tmax'] = round($eMax / $n, 1);
            $r['tmin'] = round($eMin / $n, 1);
            $r['bias'] = round($bias / $n, 1);
            $r['rainHit'] = (int) round($hit / $n * 100);
            $r['last'] = end($acc);
            $r['list'] = array_slice($acc, -14);
        }
        // Momentane Abweichung Station gegen Modell
        $i = $this->HourIndex($om);
        if ($fromStation || $c['used']['Temperature'] == 'station') {
            $st = $this->ReadStation();
            if ($i !== null && $st['temp'] !== null && empty($st['stale'])) {
                $r['model'] = (float) $om['hourly']['temperature_2m'][$i];
                $r['now'] = round($st['temp'] - $r['model'], 1);
            }
        }
        return $r;
    }

    private function ChartData(?array $om): array
    {
        if (!$this->Feat('F_HourlyChart') || !isset($om['hourly']['time'])) {
            return [];
        }
        $i0 = $this->HourIndex($om);
        if ($i0 === null) {
            return [];
        }
        $hours = max(12, min(168, $this->ReadPropertyInteger('ChartHours')));
        $h = $om['hourly'];
        $ll = $this->GetLatLon() ?? [50.0, 10.0];
        $sun = [];
        $out = [];
        for ($i = $i0; $i < min(count($h['time']), $i0 + $hours + 1); $i++) {
            $ts = strtotime($h['time'][$i]);
            $dk = date('Y-m-d', $ts);
            if (!isset($sun[$dk])) {
                $si = date_sun_info(strtotime($dk . ' 12:00'), $ll[0], $ll[1]);
                $sun[$dk] = [is_int($si['sunrise']) ? $si['sunrise'] : 0, is_int($si['sunset']) ? $si['sunset'] : 0];
            }
            $out[] = [
                'ts'   => $ts,
                'night' => $ts + 1800 < $sun[$dk][0] || $ts + 1800 > $sun[$dk][1],
                't'    => $h['temperature_2m'][$i] ?? null,
                'r'    => (float) ($h['precipitation'][$i] ?? 0),
                'p'    => $h['precipitation_probability'][$i] ?? null,
                'w'    => $h['wind_speed_10m'][$i] ?? null,
                'g'    => $h['wind_gusts_10m'][$i] ?? null,
                'code' => $h['weather_code'][$i] ?? null,
            ];
        }
        return $out;
    }

    private function DewPoint(float $t, float $rh): float
    {
        $a = $t >= 0 ? 7.5 : 7.6;
        $b = $t >= 0 ? 237.3 : 240.7;
        $sdd = 6.1078 * pow(10, ($a * $t) / ($b + $t));
        $dd = max(0.01, $rh / 100 * $sdd);
        $vv = log10($dd / 6.1078);
        return round($b * $vv / ($a - $vv), 1);
    }

    private function AbsHumidity(float $t, float $rh): float
    {
        $sdd = 6.1078 * pow(10, (7.5 * $t) / (237.3 + $t));
        return round(216.7 * ($rh / 100 * $sdd) / (273.15 + $t), 1);
    }

    private function FeelsLike(float $t, float $rh, float $wind): float
    {
        if ($t <= 10 && $wind > 4.8) {
            return round(13.12 + 0.6215 * $t - 11.37 * pow($wind, 0.16) + 0.3965 * $t * pow($wind, 0.16), 1);
        }
        if ($t >= 27 && $rh >= 40) {
            $tf = $t * 9 / 5 + 32;
            $hi = -42.379 + 2.04901523 * $tf + 10.14333127 * $rh - 0.22475541 * $tf * $rh - 0.00683783 * $tf * $tf
                - 0.05481717 * $rh * $rh + 0.00122874 * $tf * $tf * $rh + 0.00085282 * $tf * $rh * $rh - 0.00000199 * $tf * $tf * $rh * $rh;
            return round(($hi - 32) * 5 / 9, 1);
        }
        return round($t, 1);
    }

    private function UpdateHistory(array $c, bool $fromStation)
    {
        if (!$fromStation || $c['temp'] === null) {
            return;
        }
        $h = json_decode($this->ReadAttributeString('History'), true) ?: [];
        $now = time();
        $last = end($h);
        if ($last === false || $now - $last[0] >= 300) {
            $h[] = [$now, round($c['temp'], 2), $c['press'] !== null ? round($c['press'], 1) : null];
        }
        $h = array_values(array_filter($h, function ($e) use ($now) {
            return $now - $e[0] <= 25 * 3600;
        }));
        $this->WriteAttributeString('History', json_encode($h));
    }

    private function HistoryAt(array $h, int $ago, int $idx): ?float
    {
        $target = time() - $ago;
        $best = null;
        $bd = PHP_INT_MAX;
        foreach ($h as $e) {
            $d = abs($e[0] - $target);
            if ($d < $bd && $e[$idx] !== null) {
                $bd = $d;
                $best = $e;
            }
        }
        return ($best !== null && $bd <= max(1200, $ago / 4)) ? (float) $best[$idx] : null;
    }

    private function Trends(): array
    {
        $h = json_decode($this->ReadAttributeString('History'), true) ?: [];
        $last = end($h);
        $t = ['temp' => null, 'press3' => null, 'press24' => null, 'text' => ''];
        if ($last === false) {
            return $t;
        }
        $t1 = $this->HistoryAt($h, 3600, 1);
        if ($t1 !== null) {
            $t['temp'] = round($last[1] - $t1, 1);
        }
        $p3 = $this->HistoryAt($h, 3 * 3600, 2);
        if ($p3 !== null && $last[2] !== null) {
            $t['press3'] = round($last[2] - $p3, 1);
        }
        $p24 = $this->HistoryAt($h, 24 * 3600, 2);
        if ($p24 !== null && $last[2] !== null) {
            $t['press24'] = round($last[2] - $p24, 1);
        }
        $p = $t['press3'];
        if ($p !== null) {
            if ($p <= -3) {
                $t['text'] = 'Wetterverschlechterung (Druck fällt schnell)';
            } elseif ($p <= -1) {
                $t['text'] = 'Druck fällt, Wetter wird unbeständiger';
            } elseif ($p >= 3) {
                $t['text'] = 'Wetterbesserung (Druck steigt schnell)';
            } elseif ($p >= 1) {
                $t['text'] = 'Druck steigt, Wetter beruhigt sich';
            } else {
                $t['text'] = 'Wetterlage stabil';
            }
        }
        return $t;
    }

    private function UpdateStats(array $c, ?array $om, bool $fromStation): array
    {
        $s = json_decode($this->ReadAttributeString('Stats'), true) ?: [];
        $today = date('Y-m-d');
        $s += ['day' => $today, 'rainDay' => 0.0, 'tSum' => 0.0, 'tCnt' => 0, 'min' => null, 'minT' => '', 'max' => null, 'maxT' => '',
            'gustMax' => 0.0, 'periods' => [], 'months' => [], 'rec' => [], 'hdd' => []];

        $closed = null;
        if ($s['day'] != $today) {
            // Vortag abschließen
            $prev = strtotime($s['day']);
            if ($s['tCnt'] > 0 && $s['min'] !== null) {
                $closed = ['date' => $s['day'], 'tmin' => (float) $s['min'], 'tmax' => (float) $s['max'], 'rain' => (float) $s['rainDay']];
            }
            $rain = (float) $s['rainDay'];
            foreach (['W' => date('o-W', $prev), 'M' => date('Y-m', $prev), 'Y' => date('Y', $prev)] as $p => $key) {
                if (($s['periods'][$p]['key'] ?? '') != $key) {
                    $s['periods'][$p] = ['key' => $key, 'sum' => 0.0];
                }
                $s['periods'][$p]['sum'] += $rain;
            }
            $mk = date('Y-m', $prev);
            $s['months'][$mk] = round(($s['months'][$mk] ?? 0) + $rain, 1);
            $s['months'] = array_slice($s['months'], -24, null, true);
            $year = date('Y', $prev);
            if (($s['rec']['year'] ?? '') != $year) {
                $s['rec'] = ['year' => $year];
            }
            if ($rain > ($s['rec']['rain'][0] ?? -1)) {
                $s['rec']['rain'] = [$rain, date('d.m.', $prev)];
            }
            if ($s['tCnt'] > 0) {
                $mean = $s['tSum'] / $s['tCnt'];
                $hdd = $this->DegreeDays($mean);
                foreach (['M' => date('Y-m', $prev), 'Y' => date('Y', $prev)] as $p => $key) {
                    if (($s['hdd'][$p]['key'] ?? '') != $key) {
                        $s['hdd'][$p] = ['key' => $key, 'sum' => 0.0];
                    }
                    $s['hdd'][$p]['sum'] += $hdd;
                }
            }
            $s['day'] = $today;
            $s['rainDay'] = 0.0;
            $s['tSum'] = 0.0;
            $s['tCnt'] = 0;
            $s['min'] = null;
            $s['max'] = null;
            $s['gustMax'] = 0.0;
        }

        if ($fromStation && $c['temp'] !== null) {
            $t = (float) $c['temp'];
            $s['tSum'] += $t;
            $s['tCnt']++;
            if ($s['min'] === null || $t < $s['min']) {
                $s['min'] = $t;
                $s['minT'] = date('H:i');
            }
            if ($s['max'] === null || $t > $s['max']) {
                $s['max'] = $t;
                $s['maxT'] = date('H:i');
            }
            $year = date('Y');
            if (($s['rec']['year'] ?? '') != $year) {
                $s['rec'] = ['year' => $year];
            }
            if ($t > ($s['rec']['tmax'][0] ?? -99)) {
                $s['rec']['tmax'] = [$t, date('d.m.')];
            }
            if ($t < ($s['rec']['tmin'][0] ?? 99)) {
                $s['rec']['tmin'] = [$t, date('d.m.')];
            }
            if ($c['gust'] !== null) {
                $s['gustMax'] = max($s['gustMax'], (float) $c['gust']);
                if ($c['gust'] > ($s['rec']['gust'][0] ?? -1)) {
                    $s['rec']['gust'] = [round((float) $c['gust']), date('d.m.')];
                }
            }
        }
        if ($c['rainDay'] !== null) {
            $s['rainDay'] = (float) $c['rainDay'];
        }
        $this->WriteAttributeString('Stats', json_encode($s));

        $rd = (float) $s['rainDay'];
        $sum = function ($p, $key) use ($s, $rd) {
            return round((($s['periods'][$p]['key'] ?? '') == $key ? $s['periods'][$p]['sum'] : 0) + $rd, 1);
        };
        // Zähler der Station (Woche/Monat/Jahr) bevorzugen, wenn sie welche sendet
        $stn = $this->ReadStation();
        $own = empty($stn['stale']) ? $stn : [];
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $k = date('Y-m', strtotime(date('Y-m-01') . ' -' . $i . ' months'));
            $months[$k] = ($s['months'][$k] ?? 0) + ($i == 0 ? $rd : 0);
        }
        return [
            'rainDay' => $rd, 'rainWeek' => $own['rainWeek'] ?? $sum('W', date('o-W')), 'rainMonth' => $own['rainMonth'] ?? $sum('M', date('Y-m')),
            'rainYear' => (isset($own['rainYear']) && $own['rainYear'] > 0) ? $own['rainYear'] : $sum('Y', date('Y')),
            'min' => $s['min'], 'minT' => $s['minT'], 'max' => $s['max'], 'maxT' => $s['maxT'], 'rec' => $s['rec'], 'months' => $months,
            'hddM' => ($s['hdd']['M']['key'] ?? '') == date('Y-m') ? $s['hdd']['M']['sum'] : 0.0,
            'hddY' => ($s['hdd']['Y']['key'] ?? '') == date('Y') ? $s['hdd']['Y']['sum'] : 0.0,
            'tMean' => $s['tCnt'] ? $s['tSum'] / $s['tCnt'] : null,
            'closed' => $closed,
        ];
    }

    private function DegreeDays(float $mean): float
    {
        $limit = $this->ReadPropertyFloat('HeatingLimit');
        $indoor = $this->ReadPropertyFloat('HeatingIndoor');
        return $mean < $limit ? round($indoor - $mean, 1) : 0.0;
    }

    private function HourlySlice(?array $om, string $field, int $fromH, int $toH): array
    {
        $out = [];
        $h = $this->HourIndex($om);
        if ($h === null || !isset($om['hourly'][$field])) {
            return $out;
        }
        for ($i = $h + $fromH; $i <= $h + $toH; $i++) {
            if (isset($om['hourly'][$field][$i]) && $om['hourly'][$field][$i] !== null) {
                $out[$i] = (float) $om['hourly'][$field][$i];
            }
        }
        return $out;
    }

    private function DayMean(?array $om, string $date, string $field = 'temperature_2m'): ?float
    {
        if (!isset($om['hourly']['time'])) {
            return null;
        }
        $vals = [];
        foreach ($om['hourly']['time'] as $i => $t) {
            if (substr($t, 0, 10) == $date && $om['hourly'][$field][$i] !== null) {
                $vals[] = $om['hourly'][$field][$i];
            }
        }
        return count($vals) ? array_sum($vals) / count($vals) : null;
    }

    private function DerivedWeather(?array $om, array $c, array $days): array
    {
        $w = [];
        // Frost & Glätte
        $soil = $this->HourlySlice($om, 'soil_temperature_0cm', 0, 18);
        $t2 = $this->HourlySlice($om, 'temperature_2m', 0, 18);
        $minSoil = count($soil) ? min($soil) : null;
        $minT = count($t2) ? min($t2) : null;
        $w['frostMin'] = $minT;
        if ($minSoil !== null && $minSoil < 0) {
            $w['groundFrost'] = 3;
        } elseif (($minSoil !== null && $minSoil < 1) || ($minT !== null && $minT < 3)) {
            $w['groundFrost'] = 2;
        } else {
            $w['groundFrost'] = 0;
        }
        $iceAt = null;
        $soil12 = $this->HourlySlice($om, 'soil_temperature_0cm', 0, 12);
        $pr12 = $this->HourlySlice($om, 'precipitation', 0, 12);
        $dew12 = $this->HourlySlice($om, 'dew_point_2m', 0, 12);
        $rh12 = $this->HourlySlice($om, 'relative_humidity_2m', 0, 12);
        foreach ($soil12 as $i => $st) {
            $wet = ($pr12[$i] ?? 0) > 0.05 || (($dew12[$i] ?? -99) >= $st && ($rh12[$i] ?? 0) >= 90);
            if ($st <= 0.5 && $wet) {
                $iceAt = $om['hourly']['time'][$i];
                break;
            }
        }
        $w['iceAt'] = $iceAt;
        $w['iceRisk'] = $iceAt !== null ? (($pr12[array_search($iceAt, $om['hourly']['time'])] ?? 0) > 0.05 ? 3 : 2) : (($minSoil !== null && $minSoil < 1) ? 1 : 0);
        $fl = $this->HourlySlice($om, 'freezing_level_height', 0, 24);
        $w['snowLine'] = count($fl) ? max(0, (int) (round((min($fl) - 300) / 50) * 50)) : null;

        // Gewitter
        $cape = $this->HourlySlice($om, 'cape', 0, 12);
        $codes = $this->HourlySlice($om, 'weather_code', 0, 12);
        $mc = count($cape) ? max($cape) : 0;
        $risk = $mc < 300 ? 1 : ($mc < 1000 ? 2 : ($mc < 2000 ? 3 : 4));
        foreach ($codes as $cd) {
            if ($cd >= 95) {
                $risk = max($risk, 3);
            }
        }
        $w['cape'] = $mc;
        $w['thunder'] = $risk;

        // Schnee
        $sd = $this->HourlySlice($om, 'snow_depth', 0, 72);
        $w['snowNow'] = count($sd) ? round(reset($sd) * 100) : null;
        $w['snowMax'] = count($sd) ? round(max($sd) * 100) : null;
        $w['snowLoad'] = $w['snowMax'] !== null ? round($w['snowMax'] / 100 * 150) : null; // ca. 150 kg/m³ gesetzter Neuschnee
        $w['snowToday'] = $days[0]['snow'] ?? null;

        // Garten
        $w['soilTemp'] = count($soil) ? reset($soil) : null;
        $sm = $this->HourlySlice($om, 'soil_moisture_0_to_1cm', 0, 0);
        $w['soilMoist'] = count($sm) ? round(reset($sm) * 100) : null;
        $w['et0'] = $days[0]['et0'] ?? null;

        // Biowetter, Migräne, Belastung
        $pf = $this->HourlySlice($om, 'pressure_msl', -24, 24);
        $h = $this->HourIndex($om);
        $pNow = $pf[$h] ?? null;
        $dpNext = ($pNow !== null && isset($pf[$h + 24])) ? $pf[$h + 24] - $pNow : 0;
        $dpPast = ($pNow !== null && isset($pf[$h - 24])) ? $pNow - $pf[$h - 24] : 0;
        $trend = $this->Trends();
        $dp3 = $trend['press3'] ?? 0;
        $dpMax = max(abs($dpNext), abs($dpPast));
        $t0 = $this->DayMean($om, date('Y-m-d'));
        $t1 = $this->DayMean($om, date('Y-m-d', strtotime('+1 day')));
        $dT = ($t0 !== null && $t1 !== null) ? abs($t1 - $t0) : 0;
        $score = ($dpMax >= 10 ? 3 : ($dpMax >= 6 ? 2 : ($dpMax >= 3 ? 1 : 0))) + ($dT >= 8 ? 2 : ($dT >= 5 ? 1 : 0)) + (($c['dew'] ?? 0) >= 18 ? 1 : 0);
        $w['bio'] = min(4, $score);
        $fall = min($dpNext, $dpPast, 0);
        $w['migraine'] = ($fall <= -8 || $dp3 <= -3) ? 3 : (($fall <= -4 || $dp3 <= -1.5) ? 2 : 1);
        $am = $days[0]['tmax'] ?? null;
        $omd = $om['daily'] ?? null;
        $ti = $omd !== null ? array_search(date('Y-m-d'), $omd['time']) : false;
        $appMax = $ti !== false ? $omd['apparent_temperature_max'][$ti] : $am;
        $appMin = $ti !== false ? $omd['apparent_temperature_min'][$ti] : null;
        $w['heat'] = $appMax === null ? 0 : ($appMax >= 38 ? 4 : ($appMax >= 32 ? 3 : ($appMax >= 26 ? 2 : 0)));
        $w['cold'] = $appMin === null ? 0 : ($appMin <= -26 ? 4 : ($appMin <= -13 ? 3 : ($appMin <= -5 ? 2 : ($appMin <= 0 ? 1 : 0))));
        $w['appMax'] = $appMax;
        $w['appMin'] = $appMin;
        $dewMax = $this->HourlySlice($om, 'dew_point_2m', 0, 12);
        $dm = count($dewMax) ? max($dewMax) : ($c['dew'] ?? null);
        $w['sultry'] = $dm === null ? 0 : ($dm >= 20 ? 3 : ($dm >= 16 ? 2 : 0));
        // Spätfrost
        $late = false;
        if (in_array((int) date('n'), [3, 4, 5])) {
            foreach (array_slice($days, 0, 3) as $d) {
                if ($d['tmin'] !== null && $d['tmin'] < 0) {
                    $late = true;
                }
            }
        }
        $w['lateFrost'] = $late;
        $w['lateFrostSeason'] = in_array((int) date('n'), [3, 4, 5]);
        return $w;
    }

    private function ClimateDeviation(?array $om): ?array
    {
        $clim = json_decode($this->ReadAttributeString('Climate'), true);
        if (!is_array($clim)) {
            return null;
        }
        $doy = (int) date('z');
        $ref = $clim[$doy] ?? null;
        $mean = $this->DayMean($om, date('Y-m-d'));
        if ($ref === null || $mean === null) {
            return null;
        }
        return ['ref' => $ref, 'mean' => round($mean, 1), 'dev' => round($mean - $ref, 1)];
    }

    private function HeatingView(?array $om, array $c, array $stats): array
    {
        $today = $this->DayMean($om, date('Y-m-d')) ?? $stats['tMean'];
        $tomorrow = $this->DayMean($om, date('Y-m-d', strtotime('+1 day')));
        $next3 = [];
        for ($i = 1; $i <= 3; $i++) {
            $m = $this->DayMean($om, date('Y-m-d', strtotime('+' . $i . ' day')));
            if ($m !== null) {
                $next3[] = $m;
            }
        }
        $hddToday = $today !== null ? $this->DegreeDays($today) : null;
        // Heizempfehlung: Vorlaufkorrektur in Kelvin (positiv = mehr heizen)
        $k = 0;
        $why = [];
        $cur = $c['temp'];
        if ($cur !== null && $tomorrow !== null) {
            $diff = $tomorrow - $cur;
            if ($diff <= -5) {
                $k += 2;
                $why[] = 'deutlich kälter';
            } elseif ($diff <= -3) {
                $k += 1;
                $why[] = 'kälter';
            } elseif ($diff >= 5) {
                $k -= 2;
                $why[] = 'deutlich wärmer';
            } elseif ($diff >= 3) {
                $k -= 1;
                $why[] = 'wärmer';
            }
        }
        if (($c['gust'] ?? 0) >= 40 && ($cur ?? 20) < 10) {
            $k += 1;
            $why[] = 'Wind';
        }
        $sun = $this->HourlySlice($om, 'shortwave_radiation', 0, 8);
        if (count($sun) && max($sun) >= 400 && ($cur ?? 20) < 15) {
            $k -= 1;
            $why[] = 'Sonne';
        }
        $k = max(-3, min(3, $k));
        if ($today !== null && $today >= $this->ReadPropertyFloat('HeatingLimit')) {
            $text = 'Heizgrenze erreicht, Heizung kann pausieren';
        } elseif ($k == 0) {
            $text = 'Heizkurve passt';
        } else {
            $text = 'Vorlauf ' . ($k > 0 ? '+' : '') . $k . ' K (' . implode(', ', $why) . ')';
        }
        return [
            'hddToday' => $hddToday, 'hddMonth' => round($stats['hddM'] + ($hddToday ?? 0), 1), 'hddYear' => round($stats['hddY'] + ($hddToday ?? 0), 1),
            'k' => $k, 'text' => $text, 'tomorrow' => $tomorrow, 'next3' => count($next3) ? array_sum($next3) / count($next3) : null,
        ];
    }

    private function SunMoon(float $lat, float $lon, ?array $om): array
    {
        $now = time();
        $info = date_sun_info($now, $lat, $lon);
        [$az, $el] = $this->SunPosition($lat, $lon, $now);
        $syn = 29.530588853;
        $age = fmod(($now - 947182440) / 86400, $syn);
        if ($age < 0) {
            $age += $syn;
        }
        $illum = (1 - cos(2 * M_PI * $age / $syn)) / 2;
        $names = [[1.85, 'Neumond'], [5.54, 'Zunehmende Sichel'], [9.23, 'Erstes Viertel'], [12.92, 'Zunehmender Mond'], [16.61, 'Vollmond'],
            [20.30, 'Abnehmender Mond'], [23.99, 'Letztes Viertel'], [27.68, 'Abnehmende Sichel'], [99, 'Neumond']];
        $phase = 'Neumond';
        foreach ($names as $n) {
            if ($age < $n[0]) {
                $phase = $n[1];
                break;
            }
        }
        $toFull = fmod($syn / 2 - $age + $syn, $syn);
        $toNew = $syn - $age;
        $rise = is_int($info['sunrise']) ? $info['sunrise'] : null;
        $set = is_int($info['sunset']) ? $info['sunset'] : null;
        $iy = date_sun_info($now - 86400, $lat, $lon);
        $lenY = (is_int($iy['sunrise']) && is_int($iy['sunset'])) ? $iy['sunset'] - $iy['sunrise'] : null;
        return [
            'rise' => $rise, 'set' => $set, 'dawn' => is_int($info['civil_twilight_begin']) ? $info['civil_twilight_begin'] : null,
            'dusk' => is_int($info['civil_twilight_end']) ? $info['civil_twilight_end'] : null,
            'len' => ($rise && $set) ? $set - $rise : null, 'lenDiff' => ($rise && $set && $lenY) ? ($set - $rise) - $lenY : null,
            'noon' => is_int($info['transit']) ? $info['transit'] : null, 'polar' => $info['sunrise'] === true ? 'day' : ($info['sunrise'] === false ? 'night' : ''), 'az' => round($az, 1), 'el' => round($el, 1),
            'age' => $age, 'illum' => (int) round($illum * 100), 'phase' => $phase,
            'nextFull' => $now + (int) ($toFull * 86400), 'nextNew' => $now + (int) ($toNew * 86400),
        ];
    }

    private function SunPosition(float $lat, float $lon, int $ts): array
    {
        $d = $ts / 86400.0 - 10957.5; // Tage seit J2000
        $g = deg2rad(fmod(357.529 + 0.98560028 * $d, 360));
        $q = fmod(280.459 + 0.98564736 * $d, 360);
        $L = deg2rad(fmod($q + 1.915 * sin($g) + 0.020 * sin(2 * $g), 360));
        $e = deg2rad(23.439 - 0.00000036 * $d);
        $ra = atan2(cos($e) * sin($L), cos($L));
        $dec = asin(sin($e) * sin($L));
        $gmst = fmod(18.697374558 + 24.06570982441908 * $d, 24);
        $ha = deg2rad(fmod($gmst * 15 + $lon, 360)) - $ra;
        $la = deg2rad($lat);
        $el = asin(sin($la) * sin($dec) + cos($la) * cos($dec) * cos($ha));
        $az = atan2(-sin($ha), tan($dec) * cos($la) - sin($la) * cos($ha));
        return [fmod(rad2deg($az) + 360, 360), rad2deg($el)];
    }

    private function AlertView(): array
    {
        $j = json_decode($this->GetBuffer('Alerts'), true);
        $list = [];
        foreach ($j['alerts'] ?? [] as $a) {
            if (($a['status'] ?? 'actual') != 'actual') {
                continue;
            }
            $list[] = [
                'level' => $this->SeverityLevel($a['severity'] ?? null), 'event' => $a['event_de'] ?? '', 'headline' => $a['headline_de'] ?? '',
                'text' => $a['description_de'] ?? '', 'instr' => $a['instruction_de'] ?? '',
                'onset' => isset($a['onset']) ? strtotime($a['onset']) : null, 'expires' => isset($a['expires']) ? strtotime($a['expires']) : null,
            ];
        }
        usort($list, function ($a, $b) {
            return $b['level'] <=> $a['level'];
        });
        return ['list' => $list, 'max' => count($list) ? $list[0]['level'] : 0, 'area' => $j['location']['name'] ?? ''];
    }

    private function Nowcast(?array $r): array
    {
        $n = ['now' => 0.0, 'start' => -1, 'end' => -1, 'text' => 'Keine Radardaten'];
        if (!isset($r['series'])) {
            return $n;
        }
        $now = time();
        $curVal = 0.0;
        foreach ($r['series'] as $p) {
            if ($p[0] <= $now) {
                $curVal = $p[1];
            }
        }
        $n['now'] = $curVal;
        foreach ($r['series'] as $p) {
            if ($p[0] <= $now) {
                continue;
            }
            $m = (int) round(($p[0] - $now) / 60);
            if ($curVal < 0.1 && $p[1] >= 0.1 && $n['start'] < 0) {
                $n['start'] = $m;
            }
            if ($curVal >= 0.1 && $p[1] < 0.1 && $n['end'] < 0) {
                $n['end'] = $m;
            }
        }
        if ($curVal >= 0.1) {
            $n['text'] = 'Es regnet (' . $this->Fmt($curVal, 1) . ' mm/h)' . ($n['end'] >= 0 ? ' · Ende in ca. ' . $n['end'] . ' min' : ' · hält an');
        } else {
            $n['text'] = $n['start'] >= 0 ? 'Regen beginnt in ca. ' . $n['start'] . ' min' : 'Kein Regen in den nächsten 2 Stunden';
        }
        return $n;
    }

    private function PollenView(): array
    {
        $out = ['source' => '', 'items' => []];
        if (!$this->Feat('F_Pollen')) {
            return $out;
        }
        $map = ['0' => 0, '0-1' => 1, '1' => 2, '1-2' => 3, '2' => 4, '2-3' => 5, '3' => 6];
        $txt = ['keine', 'keine bis gering', 'gering', 'gering bis mittel', 'mittel', 'mittel bis hoch', 'hoch'];
        if ($this->ReadPropertyString('PollenSource') == 'dwd') {
            $j = json_decode($this->GetBuffer('Pollen'), true);
            if (!$j) {
                return $out;
            }
            $out['source'] = 'DWD · ' . $j['name'];
            foreach (self::POLLEN as $p) {
                if (!$this->ReadPropertyBoolean('P_' . $p) || !isset($j['pollen'][$p])) {
                    continue;
                }
                $v = $map[$j['pollen'][$p]['today'] ?? '0'] ?? 0;
                $tm = $map[$j['pollen'][$p]['tomorrow'] ?? '0'] ?? 0;
                $out['items'][$p] = ['name' => self::POLLEN_NAMES[$p], 'v' => $v, 'tomorrow' => $tm, 'text' => $txt[$v]];
            }
        } else {
            $j = json_decode($this->GetBuffer('AQ'), true);
            if (!isset($j['hourly'])) {
                return $out;
            }
            $out['source'] = 'Open-Meteo CAMS';
            $today = date('Y-m-d');
            foreach (self::POLLEN_OM as $p => $field) {
                if (!$this->ReadPropertyBoolean('P_' . $p)) {
                    continue;
                }
                $mx = 0.0;
                foreach ($j['hourly']['time'] as $i => $t) {
                    if (substr($t, 0, 10) == $today) {
                        $mx = max($mx, (float) ($j['hourly'][$field][$i] ?? 0));
                    }
                }
                $hi = $p == 'Birke' ? 100 : 50;
                $v = $mx < 1 ? 0 : ($mx < 10 ? 2 : ($mx < $hi ? 4 : 6));
                $out['items'][$p] = ['name' => self::POLLEN_NAMES[$p], 'v' => $v, 'tomorrow' => null, 'text' => $txt[$v] . ' (' . round($mx) . '/m³)'];
            }
        }
        return $out;
    }

    private function AirView(): array
    {
        $j = json_decode($this->GetBuffer('AQ'), true);
        $c = $j['current'] ?? [];
        $dust = 0.0;
        $now = date('Y-m-d\TH:00');
        $lim = date('Y-m-d\TH:00', strtotime('+24 hours'));
        foreach ($j['hourly']['time'] ?? [] as $i => $t) {
            if ($t >= $now && $t <= $lim) {
                $dust = max($dust, (float) ($j['hourly']['dust'][$i] ?? 0));
            }
        }
        $aqi = $c['european_aqi'] ?? null;
        $aqiText = $aqi === null ? '–' : ($aqi <= 20 ? 'sehr gut' : ($aqi <= 40 ? 'gut' : ($aqi <= 60 ? 'mäßig' : ($aqi <= 80 ? 'schlecht' : ($aqi <= 100 ? 'sehr schlecht' : 'extrem schlecht')))));
        return [
            'aqi' => $aqi, 'aqiText' => $aqiText, 'pm25' => $c['pm2_5'] ?? null, 'pm10' => $c['pm10'] ?? null, 'no2' => $c['nitrogen_dioxide'] ?? null,
            'o3' => $c['ozone'] ?? null, 'dustMax' => $dust, 'dust' => $dust < 20 ? 0 : ($dust < 50 ? 1 : ($dust < 100 ? 2 : 3)), 'uv' => $c['uv_index'] ?? null,
        ];
    }

    private function Automation(?array $om, array $c, array $v): array
    {
        $a = [];
        $edges = json_decode($this->ReadAttributeString('Edges'), true) ?: [];
        $prev = function ($k) use ($edges) {
            return !empty($edges[$k]);
        };

        if ($this->ReadPropertyBoolean('A_Storm')) {
            $thr = $this->ReadPropertyInteger('A_StormGust');
            $gNext = $this->HourlySlice($om, 'wind_gusts_10m', 0, 1);
            $gust = max((float) ($c['gust'] ?? 0), count($gNext) ? max($gNext) : 0);
            $alert = false;
            foreach ($v['alerts']['list'] as $al) {
                if ($al['level'] >= 2 && preg_match('/STURM|ORKAN|WIND|BÖEN|GEWITTER/iu', $al['event'])) {
                    $alert = true;
                }
            }
            $on = $prev('storm') ? ($gust >= $thr * 0.7 || $alert) : ($gust >= $thr || $alert);
            $a['Storm'] = [$on, $on ? ($alert ? 'aktiv · DWD-Warnung' : 'aktiv · Böen ' . round($gust) . ' km/h') : 'aus'];
        }
        if ($this->ReadPropertyBoolean('A_Shading')) {
            $thr = $this->ReadPropertyInteger('A_ShadingRadiation');
            $minT = $this->ReadPropertyInteger('A_ShadingMinTemp');
            $rad = (float) ($c['rad'] ?? 0);
            foreach ($this->Facades() as $i => $f) {
                $key = 'shade' . $i;
                $azOk = $f['AzFrom'] <= $f['AzTo'] ? ($v['sun']['az'] >= $f['AzFrom'] && $v['sun']['az'] <= $f['AzTo'])
                    : ($v['sun']['az'] >= $f['AzFrom'] || $v['sun']['az'] <= $f['AzTo']);
                $sunOk = $azOk && $v['sun']['el'] >= $f['MinEl'];
                $radOk = $prev($key) ? $rad >= $thr * 0.6 : $rad >= $thr;
                $tOk = $minT == 0 || ($c['temp'] ?? 0) >= $minT;
                $on = $sunOk && $radOk && $tOk && empty($a['Storm'][0]);
                $a['Shade' . $i] = [$on, $on ? 'aktiv' : ($sunOk ? 'aus · zu wenig Sonne' : 'aus · keine Sonne auf Fassade'), $f['Name']];
            }
        }
        if ($this->ReadPropertyBoolean('A_Irrigation')) {
            $omd = $om['daily'] ?? null;
            $deficit = null;
            $mins = 0;
            if ($omd !== null) {
                $ti = array_search(date('Y-m-d'), $omd['time']);
                if ($ti !== false && $ti > 0) {
                    $et = (float) $omd['et0_fao_evapotranspiration'][$ti - 1] + (float) $omd['et0_fao_evapotranspiration'][$ti];
                    $rainPast = (float) $omd['precipitation_sum'][$ti - 1] + (float) ($c['rainDay'] ?? 0);
                    $rp = $this->HourlySlice($om, 'precipitation', 1, 24);
                    $pp = $this->HourlySlice($om, 'precipitation_probability', 1, 24);
                    $rainNext = 0.0;
                    foreach ($rp as $i => $r) {
                        $rainNext += $r * (($pp[$i] ?? 100) / 100);
                    }
                    $deficit = round($et - $rainPast - $rainNext, 1);
                }
            }
            $on = $deficit !== null && $deficit >= $this->ReadPropertyFloat('A_IrrigationDeficit') && ($c['rainRate'] ?? 0) < 0.1 && ($c['temp'] ?? 10) > 3;
            $mins = $on ? (int) round($deficit * $this->ReadPropertyInteger('A_IrrigationMinPerMm')) : 0;
            $a['Irrigation'] = [$on, $on ? 'frei · ' . $mins . ' min' : ($deficit === null ? 'keine Daten' : 'gesperrt · Defizit ' . $this->Fmt($deficit, 1) . ' mm'), $mins, $deficit];
        }
        if ($this->ReadPropertyBoolean('A_Frost')) {
            $thr = $this->ReadPropertyFloat('A_FrostTemp');
            $on = ($c['temp'] !== null && $c['temp'] <= $thr) || ($v['wx']['frostMin'] !== null && $v['wx']['frostMin'] <= $thr - 1);
            $a['Frost'] = [$on, $on ? 'aktiv' : 'bereit ab ' . $this->Fmt($thr, 0) . '°'];
        }
        if ($this->ReadPropertyBoolean('A_Ice')) {
            $on = $v['wx']['iceAt'] !== null;
            $a['Ice'] = [$on, $on ? 'Glätte ab ' . substr($v['wx']['iceAt'], 11, 5) . ' Uhr' : 'keine Glätte erwartet'];
        }
        if ($this->ReadPropertyBoolean('A_RainWarn')) {
            $mins = $this->ReadPropertyInteger('A_RainWarnMinutes');
            $nc = $v['nowcast'];
            $on = ($c['rainRate'] ?? 0) >= 0.1 || $nc['now'] >= 0.1 || ($nc['start'] >= 0 && $nc['start'] <= $mins);
            $a['RainWarn'] = [$on, $on ? ($nc['start'] >= 0 ? 'Regen in ' . $nc['start'] . ' min' : 'es regnet') : 'trocken'];
        }
        if ($this->ReadPropertyBoolean('A_Ventilation')) {
            $in = ($c['inTemp'] !== null && $c['inHum'] !== null) ? $this->AbsHumidity($c['inTemp'], $c['inHum']) : null;
            $out = $c['absHum'];
            if ($in === null || $out === null) {
                $a['Ventilate'] = [false, 'Innenwerte fehlen'];
            } else {
                $on = $out < $in - 1.0 && ($c['rainRate'] ?? 0) < 0.1 && ($c['temp'] ?? 10) > -10;
                $reason = ($c['rainRate'] ?? 0) >= 0.1 ? 'es regnet' : ($out >= $in - 1.0 ? 'außen zu feucht' : 'zu kalt');
                $a['Ventilate'] = [$on, $on ? 'lüften sinnvoll (' . $this->Fmt($out, 1) . ' < ' . $this->Fmt($in, 1) . ' g/m³)' : 'nicht lüften (' . $reason . ')'];
            }
        }
        // Flanken -> Ereignis-Skript
        $newEdges = [];
        foreach ($a as $k => $x) {
            $ek = $k == 'Storm' ? 'storm' : (strpos($k, 'Shade') === 0 ? 'shade' . substr($k, 5) : strtolower($k));
            $newEdges[$ek] = (bool) $x[0];
            if ($x[0] && !$prev($ek) && in_array($k, ['Storm', 'Frost', 'Ice', 'RainWarn'])) {
                $this->RunEventScript('AUTOMATION', ['TRIGGER' => $k, 'TEXT' => $x[1]]);
            }
        }
        if ($this->Feat('F_LateFrost') && $v['wx']['lateFrost'] && empty($edges['latefrost'])) {
            $this->RunEventScript('SPAETFROST', ['TEXT' => 'Spätfrost in den nächsten 3 Tagen']);
        }
        $newEdges['latefrost'] = (bool) $v['wx']['lateFrost'];
        $this->WriteAttributeString('Edges', json_encode($newEdges));
        return $a;
    }

    private function Facades(): array
    {
        $f = json_decode($this->ReadPropertyString('Facades'), true);
        return is_array($f) ? array_values($f) : [];
    }

    // ------------------------------------------------------------------ Variablen

    /** Schalter aus Abschnitt 8 gelten auch für die passenden DWD-Kacheln aus Abschnitt 6 */
    private const FEAT_PARENT = ['F_DwdUV' => 'F_UV', 'F_DwdBio' => 'F_Bio', 'F_DwdFilm' => 'F_Radar', 'F_RadarLoop' => 'F_Radar'];

    private function Feat(string $f): bool
    {
        if (!$this->ReadPropertyBoolean($f)) {
            return false;
        }
        return !isset(self::FEAT_PARENT[$f]) || $this->ReadPropertyBoolean(self::FEAT_PARENT[$f]);
    }

    private function VariableDefs(): array
    {
        $d = [];
        $add = function ($ident, $name, $type, $profile, $cond = true, $archive = false) use (&$d) {
            $d[] = [$ident, $name, $type, $profile, $cond, $archive];
        };
        $add('Tile', 'Wetter (HTML)', 3, '~HTMLBox');
        $add('TileMini', 'Wetter kompakt (HTML)', 3, '~HTMLBox', $this->Feat('F_MiniTile'));
        $sw = $this->Feat('F_StationWatch') && $this->StationActive();
        $add('StationOnline', 'Wetterstation erreichbar', 0, 'WPRO.Online', $sw);
        $add('StationLastSeen', 'Wetterstation letzte Daten', 1, '~UnixTimestamp', $sw);
        $ac = $this->Feat('F_Accuracy');
        $add('AccTmax', 'Prognosefehler Höchstwert (Ø)', 2, 'WPRO.Kelvin', $ac);
        $add('AccTmin', 'Prognosefehler Tiefstwert (Ø)', 2, 'WPRO.Kelvin', $ac);
        $add('AccRainHit', 'Regen-Trefferquote', 1, 'WPRO.Percent', $ac);
        $add('AccDays', 'Ausgewertete Tage', 1, '', $ac);
        $add('AccNow', 'Abweichung Station/Modell jetzt', 2, 'WPRO.Kelvin', $ac);
        $add('Design', 'Kachel-Hintergrund', 1, 'WPRO.Theme');
        $add('Temperature', 'Temperatur', 2, 'WPRO.Temperature', true, true);
        $add('FeelsLike', 'Gefühlte Temperatur', 2, 'WPRO.Temperature', $this->Feat('F_Dewpoint'), true);
        $add('Humidity', 'Luftfeuchte', 2, 'WPRO.Humidity', true, true);
        $add('DewPoint', 'Taupunkt', 2, 'WPRO.Temperature', $this->Feat('F_Dewpoint'), true);
        $add('AbsHumidity', 'Absolute Feuchte', 2, 'WPRO.AbsHumidity', $this->Feat('F_Dewpoint'));
        $add('Pressure', 'Luftdruck', 2, 'WPRO.Pressure', true, true);
        $stOn = $this->StationActive();
        foreach (self::ST_VARS as $k => [$nm, $prof]) {
            $add($k, $nm, 2, $prof, $stOn && $this->ReadPropertyBoolean($k), true);
        }
        $add('PressureTrend', 'Luftdrucktendenz 3 h', 2, 'WPRO.PressureTrend', $this->Feat('F_Trend'));
        $add('TempTrend', 'Temperaturtrend', 2, 'WPRO.TempTrend', $this->Feat('F_Trend'));
        $add('WeatherChange', 'Wetterumschwung', 3, '', $this->Feat('F_Trend'));
        $add('TodayMin', 'Tiefstwert heute', 2, 'WPRO.Temperature', $this->Feat('F_Trend'));
        $add('TodayMax', 'Höchstwert heute', 2, 'WPRO.Temperature', $this->Feat('F_Trend'));
        $add('ClimateDeviation', 'Abweichung vom Mittel 1991–2020', 2, 'WPRO.Kelvin', $this->Feat('F_Climate'));
        $add('WindSpeed', 'Wind', 2, 'WPRO.Wind', true, true);
        $add('WindGust', 'Böen', 2, 'WPRO.Wind', true, true);
        $add('WindDirection', 'Windrichtung', 2, 'WPRO.WindDirection');
        $add('WindDirectionText', 'Windrichtung (Text)', 3, '');
        $add('Beaufort', 'Windstärke', 1, 'WPRO.Beaufort');
        $add('RainRate', 'Regenrate', 2, 'WPRO.RainRate', true, true);
        $add('RainToday', 'Niederschlag heute', 2, 'WPRO.Rain', true, true);
        $add('Radiation', 'Globalstrahlung', 2, 'WPRO.Radiation', true, true);
        $add('UVIndex', 'UV-Index', 2, 'WPRO.UV', $this->Feat('F_UV'), true);
        $add('CloudCover', 'Bewölkung', 1, 'WPRO.Percent');
        $add('Visibility', 'Sichtweite', 2, 'WPRO.Km');
        $add('Condition', 'Wetterzustand', 1, 'WPRO.WeatherCode');
        $add('ConditionText', 'Wetterzustand (Text)', 3, '');
        $add('DataSources', 'Verwendete Datenquellen', 3, '');

        $nDays = $this->ReadPropertyBoolean('CreateDayVariables') ? $this->ReadPropertyInteger('ForecastDays') : 0;
        for ($i = 0; $i < 16; $i++) {
            $on = $i < $nDays;
            $lbl = $i == 0 ? 'Heute' : ($i == 1 ? 'Morgen' : 'Tag +' . $i);
            $add('D' . $i . '_Condition', 'Prognose ' . $lbl . ' Wetter', 1, 'WPRO.WeatherCode', $on);
            $add('D' . $i . '_Max', 'Prognose ' . $lbl . ' Max', 2, 'WPRO.Temperature', $on);
            $add('D' . $i . '_Min', 'Prognose ' . $lbl . ' Min', 2, 'WPRO.Temperature', $on);
            $add('D' . $i . '_Rain', 'Prognose ' . $lbl . ' Niederschlag', 2, 'WPRO.Rain', $on);
            $add('D' . $i . '_RainProb', 'Prognose ' . $lbl . ' Regenwahrscheinlichkeit', 1, 'WPRO.Percent', $on);
            $add('D' . $i . '_Gust', 'Prognose ' . $lbl . ' Böen', 2, 'WPRO.Wind', $on);
        }

        $w = $this->ReadPropertyBoolean('Warnings');
        $add('WarnLevel', 'DWD Warnstufe', 1, 'WPRO.WarnLevel', $w, true);
        $add('WarnCount', 'DWD Anzahl Warnungen', 1, '', $w);
        $add('WarnHeadline', 'DWD Warnung', 3, '', $w);
        $add('WarnText', 'DWD Warntext', 3, '~TextBox', $w);

        $n = $this->Feat('F_Nowcast');
        $add('RainNowcast', 'Regen-Nowcast', 3, '', $n);
        $add('RainStartMinutes', 'Regen beginnt in', 1, 'WPRO.Minutes', $n);
        $add('RainEndMinutes', 'Regen endet in', 1, 'WPRO.Minutes', $n);

        foreach (self::POLLEN as $p) {
            $add('Pollen_' . $p, 'Pollen ' . self::POLLEN_NAMES[$p], 1, 'WPRO.Pollen', $this->Feat('F_Pollen') && $this->ReadPropertyBoolean('P_' . $p));
        }
        $aq = $this->Feat('F_AirQuality');
        $add('AQI', 'Luftqualität (EAQI)', 1, 'WPRO.AQI', $aq, true);
        $add('PM25', 'Feinstaub PM2.5', 2, 'WPRO.ugm3', $aq);
        $add('PM10', 'Feinstaub PM10', 2, 'WPRO.ugm3', $aq);
        $add('NO2', 'Stickstoffdioxid', 2, 'WPRO.ugm3', $aq);
        $add('O3', 'Ozon', 2, 'WPRO.ugm3', $aq);
        $add('SaharaDust', 'Saharastaub', 1, 'WPRO.Risk', $this->Feat('F_Dust'));

        $sm = $this->Feat('F_SunMoon');
        foreach (self::SM_VARS as $k => [$nm, $ty, $prof]) {
            $on = $sm && $this->ReadPropertyBoolean('SMV_' . $k);
            if (in_array($k, ['SunAzimuth', 'SunElevation'])) {
                $on = $on || $this->ReadPropertyBoolean('A_Shading');
            }
            $add($k, $nm, $ty, $prof, $on);
        }

        $fr = $this->Feat('F_Frost');
        $add('GroundFrost', 'Bodenfrost', 1, 'WPRO.Risk', $fr);
        $add('IceRisk', 'Glättegefahr', 1, 'WPRO.Risk', $fr);
        $add('SnowLine', 'Schneefallgrenze', 1, 'WPRO.Meter', $fr);
        $add('ThunderRisk', 'Gewitterrisiko', 1, 'WPRO.Risk', $this->Feat('F_Thunder'));
        $add('LightningDistance', 'Blitz Entfernung', 2, 'WPRO.Km', $this->Feat('F_Lightning'));
        $add('LightningCount', 'Blitz Anzahl', 1, '', $this->Feat('F_Lightning'));

        $add('BioWeather', 'Biowetter / Wetterfühligkeit', 1, 'WPRO.Risk', $this->Feat('F_Bio'));
        $add('Migraine', 'Migräne-Risiko', 1, 'WPRO.Risk', $this->Feat('F_Migraine'));
        $hc = $this->Feat('F_HeatCold');
        $add('HeatLoad', 'Hitzebelastung', 1, 'WPRO.Risk', $hc);
        $add('ColdLoad', 'Kältebelastung', 1, 'WPRO.Risk', $hc);
        $add('Sultriness', 'Schwüle', 1, 'WPRO.Risk', $hc);

        $g = $this->Feat('F_Garden');
        $add('SoilTemperature', 'Bodentemperatur', 2, 'WPRO.Temperature', $g);
        $add('SoilMoisture', 'Bodenfeuchte', 1, 'WPRO.Percent', $g);
        $add('ET0', 'Verdunstung ET₀ heute', 2, 'WPRO.Rain', $g);
        $s = $this->Feat('F_Snow');
        $add('SnowDepth', 'Schneehöhe', 1, 'WPRO.Cm', $s);
        $add('SnowLoad', 'Schneelast (geschätzt)', 1, 'WPRO.SnowLoad', $s);
        $add('LateFrost', 'Spätfrostwarnung', 0, '~Alert', $this->Feat('F_LateFrost'));

        $h = $this->Feat('F_Heating');
        $add('HDDToday', 'Heizgradtage heute', 2, 'WPRO.Kd', $h);
        $add('HDDMonth', 'Heizgradtage Monat', 2, 'WPRO.Kd', $h);
        $add('HDDYear', 'Heizgradtage Jahr', 2, 'WPRO.Kd', $h);
        $add('HeatingAdvice', 'Heizempfehlung Vorlauf', 1, 'WPRO.KelvinInt', $h);
        $add('HeatingAdviceText', 'Heizempfehlung', 3, '', $h);

        $st = $this->Feat('F_Statistics');
        $add('RainWeek', 'Niederschlag Woche', 2, 'WPRO.Rain', $st);
        $add('RainMonth', 'Niederschlag Monat', 2, 'WPRO.Rain', $st);
        $add('RainYear', 'Niederschlag Jahr', 2, 'WPRO.Rain', $st);
        $add('RecordText', 'Jahresrekorde', 3, '~TextBox', $st);

        $add('A_Storm', 'Sturmschutz aktiv', 0, '~Alert', $this->ReadPropertyBoolean('A_Storm'));
        $fac = $this->ReadPropertyBoolean('A_Shading') ? $this->Facades() : [];
        for ($i = 0; $i < 8; $i++) {
            $add('A_Shade' . $i, 'Beschattung ' . ($fac[$i]['Name'] ?? ('Fassade ' . ($i + 1))), 0, '~Switch', $i < count($fac));
        }
        $add('A_Irrigation', 'Bewässerung freigegeben', 0, '~Switch', $this->ReadPropertyBoolean('A_Irrigation'));
        $add('A_IrrigationMinutes', 'Bewässerungsdauer', 1, 'WPRO.Minutes', $this->ReadPropertyBoolean('A_Irrigation'));
        $add('A_Frost', 'Frostschutz aktiv', 0, '~Switch', $this->ReadPropertyBoolean('A_Frost'));
        $add('A_Ice', 'Glatteiswarnung Auffahrt', 0, '~Alert', $this->ReadPropertyBoolean('A_Ice'));
        $add('A_RainWarn', 'Regenwarnung', 0, '~Alert', $this->ReadPropertyBoolean('A_RainWarn'));
        $add('A_Ventilate', 'Lüftungsempfehlung', 0, '~Switch', $this->ReadPropertyBoolean('A_Ventilation'));
        return $d;
    }

    private function MaintainAllVariables()
    {
        $archive = $this->ReadPropertyBoolean('Archive');
        $acIds = IPS_GetInstanceListByModuleID(self::ARCHIVE_GUID);
        $ac = count($acIds) ? $acIds[0] : 0;
        foreach ($this->VariableDefs() as $pos => [$ident, $name, $type, $profile, $cond, $log]) {
            $this->MaintainVariable($ident, $name, $type, $profile, $pos + 1, $cond);
            if ($cond && $log && $ac > 0 && function_exists('AC_SetLoggingStatus')) {
                $id = @$this->GetIDForIdent($ident);
                if ($id && AC_GetLoggingStatus($ac, $id) != $archive) {
                    AC_SetLoggingStatus($ac, $id, $archive);
                    IPS_ApplyChanges($ac);
                }
            }
        }
    }

    private function SetIf(string $ident, $value)
    {
        $id = @$this->GetIDForIdent($ident);
        if (!$id || $value === null) {
            return;
        }
        $type = IPS_GetVariable($id)['VariableType'];
        switch ($type) {
            case 0:
                $value = (bool) $value;
                break;
            case 1:
                $value = (int) round((float) $value);
                break;
            case 2:
                $value = (float) $value;
                break;
            default:
                $value = (string) $value;
        }
        if (GetValue($id) !== $value) {
            $this->SetValue($ident, $value);
        }
    }

    private function WriteVariables(array $v)
    {
        $c = $v['c'];
        $this->SetIf('Temperature', $c['temp'] !== null ? round($c['temp'], 1) : null);
        $this->SetIf('FeelsLike', $c['feels']);
        $this->SetIf('Humidity', $c['hum']);
        $this->SetIf('DewPoint', $c['dew']);
        $this->SetIf('AbsHumidity', $c['absHum']);
        $this->SetIf('Pressure', $c['press'] !== null ? round($c['press'], 1) : null);
        $this->SetIf('PressureTrend', $v['trend']['press3']);
        if ($this->StationActive()) {
            $rows = $this->StationRows()[0];
            foreach (self::ST_VARS as $k => [$nm, $prof, $sv]) {
                $x = $rows[$sv][2] ?? null;
                if ($x !== null && !is_string($x)) {
                    $this->SetIf($k, round((float) $x, $sv == 'lux' ? 0 : 1));
                }
            }
        }
        $this->SetIf('TempTrend', $v['trend']['temp']);
        $this->SetIf('WeatherChange', $v['trend']['text']);
        $this->SetIf('TodayMin', $v['stats']['min']);
        $this->SetIf('TodayMax', $v['stats']['max']);
        $this->SetIf('ClimateDeviation', $v['clim']['dev'] ?? null);
        $this->SetIf('WindSpeed', $c['wind'] !== null ? round($c['wind'], 1) : null);
        $this->SetIf('WindGust', $c['gust'] !== null ? round($c['gust'], 1) : null);
        $this->SetIf('WindDirection', $c['dir']);
        $this->SetIf('WindDirectionText', $c['dir'] !== null ? $this->DirText((float) $c['dir']) : null);
        $this->SetIf('Beaufort', $c['wind'] !== null ? $this->Beaufort((float) $c['wind']) : null);
        $this->SetIf('RainRate', $c['rainRate']);
        $this->SetIf('RainToday', $c['rainDay']);
        $this->SetIf('Radiation', $c['rad']);
        $this->SetIf('UVIndex', $c['uv']);
        $this->SetIf('CloudCover', $c['cloud']);
        $this->SetIf('Visibility', $c['vis'] !== null ? round($c['vis'] / 1000, 1) : null);
        $this->SetIf('Condition', $c['code']);
        $this->SetIf('ConditionText', $c['code'] !== null ? $this->CodeText((int) $c['code']) : null);
        $names = ['station' => 'Station', 'dwd' => 'DWD', 'model' => 'Modell', 'owm' => 'OpenWeatherMap', 'meteoblue' => 'meteoblue', 'tomorrow' => 'Tomorrow.io', 'pirate' => 'Pirate Weather', 'visualcrossing' => 'Visual Crossing', 'netatmo_public' => 'Netatmo-Nachbarn', 'max' => 'Max', '' => '–'];
        $parts = [];
        foreach ($c['used'] as $k => $s) {
            $parts[] = $k . ': ' . ($names[$s] ?? $s);
        }
        $this->SetIf('DataSources', implode(', ', $parts));

        foreach ($v['days'] as $i => $d) {
            if ($i >= 16) {
                break;
            }
            $this->SetIf('D' . $i . '_Condition', $d['code']);
            $this->SetIf('D' . $i . '_Max', $d['tmax']);
            $this->SetIf('D' . $i . '_Min', $d['tmin']);
            $this->SetIf('D' . $i . '_Rain', $d['rain']);
            $this->SetIf('D' . $i . '_RainProb', $d['prob']);
            $this->SetIf('D' . $i . '_Gust', $d['gust']);
        }

        $al = $v['alerts'];
        $this->SetIf('WarnLevel', $al['max']);
        $this->SetIf('WarnCount', count($al['list']));
        $this->SetIf('WarnHeadline', count($al['list']) ? $al['list'][0]['headline'] : 'Keine Warnungen');
        $txt = [];
        foreach ($al['list'] as $a) {
            $txt[] = $a['headline'] . "\n" . $a['text'];
        }
        $this->SetIf('WarnText', implode("\n\n", $txt));

        $this->SetIf('RainNowcast', $v['nowcast']['text']);
        $this->SetIf('RainStartMinutes', $v['nowcast']['start']);
        $this->SetIf('RainEndMinutes', $v['nowcast']['end']);

        foreach ($v['pollen']['items'] as $p => $x) {
            $this->SetIf('Pollen_' . $p, $x['v']);
        }
        $air = $v['air'];
        $this->SetIf('AQI', $air['aqi']);
        $this->SetIf('PM25', $air['pm25']);
        $this->SetIf('PM10', $air['pm10']);
        $this->SetIf('NO2', $air['no2']);
        $this->SetIf('O3', $air['o3']);
        $this->SetIf('SaharaDust', $air['dust']);

        $s = $v['sun'];
        $this->SetIf('Sunrise', $s['rise'] ? date('H:i', $s['rise']) : '–');
        $this->SetIf('Sunset', $s['set'] ? date('H:i', $s['set']) : '–');
        $this->SetIf('DayLength', $s['len'] ? sprintf('%d h %02d min', intdiv($s['len'], 3600), intdiv($s['len'] % 3600, 60)) : '–');
        $this->SetIf('SunAzimuth', $s['az']);
        $this->SetIf('SunElevation', $s['el']);
        $this->SetIf('MoonPhase', $s['phase']);
        $this->SetIf('MoonIllumination', $s['illum']);
        $this->SetIf('SunriseTime', $s['rise']);
        $this->SetIf('SunsetTime', $s['set']);
        $this->SetIf('DawnTime', $s['dawn']);
        $this->SetIf('DuskTime', $s['dusk']);
        $this->SetIf('IsDay', $s['el'] > -0.833);
        $this->SetIf('DayLengthMinutes', $s['len'] !== null ? intdiv($s['len'], 60) : null);
        $this->SetIf('NextFullMoon', $s['nextFull']);
        $this->SetIf('NextNewMoon', $s['nextNew']);

        $w = $v['wx'];
        $this->SetIf('GroundFrost', $w['groundFrost']);
        $this->SetIf('IceRisk', $w['iceRisk']);
        $this->SetIf('SnowLine', $w['snowLine']);
        $this->SetIf('ThunderRisk', $w['thunder']);
        $this->SetIf('LightningDistance', $c['lDist']);
        $this->SetIf('LightningCount', $c['lCount']);
        $this->SetIf('BioWeather', $w['bio']);
        $this->SetIf('Migraine', $w['migraine']);
        $this->SetIf('HeatLoad', $w['heat']);
        $this->SetIf('ColdLoad', $w['cold']);
        $this->SetIf('Sultriness', $w['sultry']);
        $this->SetIf('SoilTemperature', $w['soilTemp']);
        $this->SetIf('SoilMoisture', $w['soilMoist']);
        $this->SetIf('ET0', $w['et0']);
        $this->SetIf('SnowDepth', $w['snowNow']);
        $this->SetIf('SnowLoad', $w['snowLoad']);
        $this->SetIf('LateFrost', $w['lateFrost']);

        $h = $v['heat'];
        $this->SetIf('HDDToday', $h['hddToday']);
        $this->SetIf('HDDMonth', $h['hddMonth']);
        $this->SetIf('HDDYear', $h['hddYear']);
        $this->SetIf('HeatingAdvice', $h['k']);
        $this->SetIf('HeatingAdviceText', $h['text']);

        $st = $v['stats'];
        $this->SetIf('RainWeek', $st['rainWeek']);
        $this->SetIf('RainMonth', $st['rainMonth']);
        $this->SetIf('RainYear', $st['rainYear']);
        $this->SetIf('RecordText', $this->RecordLines($st['rec']));
        if ($v['watch']['active']) {
            $this->SetIf('StationOnline', $v['watch']['online']);
            if ($v['watch']['last'] > 0) {
                $this->SetIf('StationLastSeen', $v['watch']['last']);
            }
        }
        $a = $v['acc'];
        if ($a['active']) {
            $this->SetIf('AccTmax', $a['tmax']);
            $this->SetIf('AccTmin', $a['tmin']);
            $this->SetIf('AccRainHit', $a['rainHit']);
            $this->SetIf('AccDays', $a['n']);
            $this->SetIf('AccNow', $a['now']);
        }

        foreach ($v['auto'] as $k => $x) {
            $this->SetIf('A_' . $k, $x[0]);
        }
        if (isset($v['auto']['Irrigation'])) {
            $this->SetIf('A_IrrigationMinutes', $v['auto']['Irrigation'][2]);
        }
    }

    private function RecordLines(array $r): string
    {
        $l = [];
        if (isset($r['tmax'])) {
            $l[] = 'Höchste Temperatur: ' . $this->Fmt($r['tmax'][0], 1) . ' °C am ' . $r['tmax'][1];
        }
        if (isset($r['tmin'])) {
            $l[] = 'Tiefste Temperatur: ' . $this->Fmt($r['tmin'][0], 1) . ' °C am ' . $r['tmin'][1];
        }
        if (isset($r['gust'])) {
            $l[] = 'Stärkste Böe: ' . $r['gust'][0] . ' km/h am ' . $r['gust'][1];
        }
        if (isset($r['rain'])) {
            $l[] = 'Höchste Tagesregenmenge: ' . $this->Fmt($r['rain'][0], 1) . ' mm am ' . $r['rain'][1];
        }
        return implode("\n", $l);
    }

    private function CreateProfiles()
    {
        $this->Profile('WPRO.Temperature', 2, '', ' °C', 1);
        $this->Profile('WPRO.Humidity', 2, '', ' %', 0);
        $this->Profile('WPRO.AbsHumidity', 2, '', ' g/m³', 1);
        $this->Profile('WPRO.Pressure', 2, '', ' hPa', 1);
        $this->Profile('WPRO.PressureTrend', 2, '', ' hPa/3h', 1);
        $this->Profile('WPRO.TempTrend', 2, '', ' °C/h', 1);
        $this->Profile('WPRO.Kelvin', 2, '', ' K', 1);
        $this->Profile('WPRO.KelvinInt', 1, '', ' K', 0);
        $this->Profile('WPRO.Wind', 2, '', ' km/h', 0);
        $this->Profile('WPRO.WindDirection', 2, '', ' °', 0);
        $this->Profile('WPRO.Beaufort', 1, '', ' Bft', 0);
        $this->Profile('WPRO.RainRate', 2, '', ' mm/h', 1);
        $this->Profile('WPRO.Rain', 2, '', ' mm', 1);
        $this->Profile('WPRO.Radiation', 2, '', ' W/m²', 0);
        $this->Profile('WPRO.Lux', 2, '', ' lx', 0);
        $this->Profile('WPRO.DayNight', 0, '', '', 0, [[0, 'Nacht', 0x1D2733], [1, 'Tag', 0xF5B700]]);
        $this->Profile('WPRO.UV', 2, '', '', 1);
        $this->Profile('WPRO.Percent', 1, '', ' %', 0);
        $this->Profile('WPRO.Km', 2, '', ' km', 1);
        $this->Profile('WPRO.Cm', 1, '', ' cm', 0);
        $this->Profile('WPRO.Meter', 1, '', ' m', 0);
        $this->Profile('WPRO.Degree', 2, '', ' °', 1);
        $this->Profile('WPRO.Minutes', 1, '', ' min', 0);
        $this->Profile('WPRO.ugm3', 2, '', ' µg/m³', 0);
        $this->Profile('WPRO.SnowLoad', 1, '', ' kg/m²', 0);
        $this->Profile('WPRO.Kd', 2, '', ' Kd', 1);
        $this->Profile('WPRO.AQI', 1, '', '', 0);
        $this->Profile('WPRO.Online', 0, '', '', 0, [[0, 'keine Daten', 0xE53935], [1, 'online', 0x3FB950]]);
        $this->Profile('WPRO.Theme', 1, '', '', 0, [[0, 'Dunkel', 0x151F2B], [1, 'Hell', 0xFFFFFF], [2, 'Automatisch (Tag/Nacht)', -1]]);
        $this->Profile('WPRO.WarnLevel', 1, '', '', 0, [
            [0, 'Keine Warnung', 0x3FB950], [1, 'Wetterwarnung', 0xFFEB3B], [2, 'Markantes Wetter', 0xFB8C00], [3, 'Unwetter', 0xE53935], [4, 'Extremes Unwetter', 0x880E4F]]);
        $this->Profile('WPRO.Risk', 1, '', '', 0, [
            [0, 'keine', 0x3FB950], [1, 'gering', 0x8BC34A], [2, 'mäßig', 0xFFC107], [3, 'hoch', 0xFB8C00], [4, 'sehr hoch', 0xE53935]]);
        $this->Profile('WPRO.Pollen', 1, '', '', 0, [
            [0, 'keine', 0x3FB950], [1, 'keine bis gering', 0x8BC34A], [2, 'gering', 0xCDDC39], [3, 'gering bis mittel', 0xFFEB3B],
            [4, 'mittel', 0xFFC107], [5, 'mittel bis hoch', 0xFB8C00], [6, 'hoch', 0xE53935]]);
        $assoc = [];
        foreach ([0, 1, 2, 3, 45, 48, 51, 53, 55, 56, 57, 61, 63, 65, 66, 67, 68, 71, 73, 75, 77, 80, 81, 82, 85, 86, 89, 95, 96, 99] as $code) {
            $assoc[] = [$code, $this->CodeText($code), -1];
        }
        $this->Profile('WPRO.WeatherCode', 1, '', '', 0, $assoc);
    }

    private function Profile(string $name, int $type, string $prefix, string $suffix, int $digits, array $assoc = [])
    {
        if (!IPS_VariableProfileExists($name)) {
            IPS_CreateVariableProfile($name, $type);
        }
        IPS_SetVariableProfileText($name, $prefix, $suffix);
        if ($type == 2) {
            IPS_SetVariableProfileDigits($name, $digits);
        }
        foreach ($assoc as $a) {
            IPS_SetVariableProfileAssociation($name, $a[0], $a[1], '', $a[2]);
        }
    }

    // ------------------------------------------------------------------ Hilfen

    private function GetLatLon(): ?array
    {
        $loc = json_decode($this->ReadPropertyString('Location'), true);
        $lat = (float) ($loc['latitude'] ?? 0);
        $lon = (float) ($loc['longitude'] ?? 0);
        if ($lat == 0 && $lon == 0) {
            $ids = IPS_GetInstanceListByModuleID(self::LOCATION_GUID);
            if (count($ids)) {
                $l = json_decode(IPS_GetProperty($ids[0], 'Location'), true);
                $lat = (float) ($l['latitude'] ?? 0);
                $lon = (float) ($l['longitude'] ?? 0);
            }
        }
        if ($lat == 0 && $lon == 0) {
            return null;
        }
        return [round($lat, 4), round($lon, 4)];
    }

    private function Fmt($v, int $digits = 1): string
    {
        if ($v === null) {
            return '–';
        }
        return number_format((float) $v, $digits, ',', '.');
    }

    private function DirText(float $deg): string
    {
        $d = ['N', 'NNO', 'NO', 'ONO', 'O', 'OSO', 'SO', 'SSO', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];
        return $d[(int) round(fmod($deg + 360, 360) / 22.5) % 16];
    }

    private function Beaufort(float $kmh): int
    {
        foreach ([1, 6, 12, 20, 29, 39, 50, 62, 75, 89, 103, 118] as $i => $lim) {
            if ($kmh < $lim) {
                return $i;
            }
        }
        return 12;
    }

    private function CodeText(int $c): string
    {
        $t = [0 => 'Klar', 1 => 'Überwiegend klar', 2 => 'Teilweise bewölkt', 3 => 'Bedeckt', 45 => 'Nebel', 48 => 'Nebel mit Reif',
            51 => 'Leichter Nieselregen', 53 => 'Nieselregen', 55 => 'Starker Nieselregen', 56 => 'Gefrierender Nieselregen', 57 => 'Starker gefrierender Nieselregen',
            61 => 'Leichter Regen', 63 => 'Regen', 65 => 'Starker Regen', 66 => 'Gefrierender Regen', 67 => 'Starker gefrierender Regen', 68 => 'Schneeregen',
            71 => 'Leichter Schneefall', 73 => 'Schneefall', 75 => 'Starker Schneefall', 77 => 'Schneegriesel', 80 => 'Leichte Regenschauer',
            81 => 'Regenschauer', 82 => 'Heftige Regenschauer', 85 => 'Schneeschauer', 86 => 'Starke Schneeschauer', 89 => 'Hagel',
            95 => 'Gewitter', 96 => 'Gewitter mit Hagel', 99 => 'Schweres Gewitter mit Hagel'];
        return $t[$c] ?? 'Unbekannt';
    }

    // ------------------------------------------------------------------ Darstellung

    private $iconCache = [];

    private function Icon(int $code, bool $day = true, int $size = 48): string
    {
        if (in_array($this->ReadPropertyString('ImageStyle'), ['c', 'd'])) {
            $own = $this->CustomIcon($code, $day, $size);
            if ($own !== '') {
                return $own;
            }
        }
        $svg = $this->IconSetSvg('fluent3d', $code, $day, $size);
        if ($svg !== '') {
            return $svg;
        }
        // Ersatz, falls die Bilddateien fehlen: einfache Linien-Piktogramme
        $style = 'color';
        $line = $style == 'line';
        $lt = $this->lightTheme;
        $sun = $line ? 'currentColor' : ($lt ? '#f0a000' : '#ffc94d');
        $moon = $line ? 'currentColor' : ($lt ? '#7d8fa3' : '#c9d6e3');
        $cloud = $line ? 'currentColor' : ($lt ? '#8496ab' : '#b8c7d6');
        $rain = $line ? 'currentColor' : ($lt ? '#1f6fd1' : '#5fb0ff');
        $snow = $line ? 'currentColor' : ($lt ? '#6b8299' : '#e8eef5');
        $bolt = $line ? 'currentColor' : ($lt ? '#e0a100' : '#ffd84d');
        $g = '';
        $sunFull = '<circle cx="32" cy="32" r="11" stroke="' . $sun . '"/><path stroke="' . $sun . '" d="M32 10v5M32 49v5M10 32h5M49 32h5M16 16l4 4M44 44l4 4M48 16l-4 4M20 44l-4 4"/>';
        $moonFull = '<path stroke="' . $moon . '" d="M40 14a17 17 0 1 0 10 26 13 13 0 0 1-10-26z"/>';
        $sunSmall = '<circle cx="24" cy="22" r="9" stroke="' . $sun . '"/><path stroke="' . $sun . '" d="M24 6v4M10 22H6M13 11l3 3M35 11l-3 3"/>';
        $moonSmall = '<path stroke="' . $moon . '" d="M28 8a12 12 0 1 0 8 19 9 9 0 0 1-8-19z"/>';
        $cl = '<path stroke="' . $cloud . '" fill="var(--wp-card,#151f2b)" d="M20 46h26a9 9 0 0 0 0-18 12 12 0 0 0-23 3 7.5 7.5 0 0 0-3 15z"/>';
        $drops = function ($n) use ($rain) {
            $p = ['M26 52l-2 5', 'M34 52l-2 5', 'M42 52l-2 5'];
            return '<path stroke="' . $rain . '" d="' . implode(' ', array_slice($p, 0, $n)) . '"/>';
        };
        $flakes = '<path stroke="' . $snow . '" stroke-width="4" d="M26 53h.01M34 56h.01M42 53h.01M30 60h.01M38 60h.01"/>';
        $hail = '<circle cx="27" cy="56" r="2" fill="' . $snow . '" stroke="none"/><circle cx="41" cy="56" r="2" fill="' . $snow . '" stroke="none"/>';
        $bl = '<path stroke="' . $bolt . '" d="M34 46l-5 8h6l-4 8"/>';
        $fog = '<path stroke="' . $cloud . '" d="M14 30h36M10 38h44M14 46h36"/>';
        $small = $day ? $sunSmall : $moonSmall;
        if ($code == 0) {
            $g = $day ? $sunFull : $moonFull;
        } elseif ($code == 1 || $code == 2) {
            $g = $small . $cl;
        } elseif ($code == 3) {
            $g = $cl;
        } elseif ($code == 45 || $code == 48) {
            $g = $fog;
        } elseif ($code >= 51 && $code <= 55) {
            $g = $cl . $drops(2);
        } elseif (in_array($code, [56, 57, 66, 67, 68])) {
            $g = $cl . $drops(1) . '<path stroke="' . $snow . '" stroke-width="4" d="M42 55h.01M34 59h.01"/>';
        } elseif ($code >= 61 && $code <= 65) {
            $g = $cl . $drops($code == 61 ? 2 : 3);
        } elseif ($code >= 71 && $code <= 77) {
            $g = $cl . $flakes;
        } elseif ($code >= 80 && $code <= 82) {
            $g = $small . $cl . $drops($code == 80 ? 2 : 3);
        } elseif ($code == 85 || $code == 86) {
            $g = $small . $cl . $flakes;
        } elseif ($code == 89) {
            $g = $cl . $hail;
        } elseif ($code >= 95) {
            $g = $cl . $bl . ($code >= 96 ? $hail : '');
        } else {
            $g = $cl;
        }
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 64 64" fill="none" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="'
            . htmlspecialchars($this->CodeText($code)) . '">' . $g . '</svg>';
    }

    private function IconSetSvg(string $style, int $code, bool $day, int $size): string
    {
        $dn = $day ? 'day' : 'night';
        if ($style == 'fluent3d') {
            if ($code == 0) {
                $n = 'clear-' . $dn;
            } elseif ($code == 1 || $code == 2) {
                $n = $day ? ($code == 1 ? 'partly-cloudy-day' : 'mostly-cloudy-day') : 'partly-cloudy-night';
            } elseif ($code == 3) {
                $n = 'overcast';
            } elseif ($code == 45 || $code == 48) {
                $n = 'fog';
            } elseif ($code >= 51 && $code <= 65) {
                $n = 'rain';
            } elseif (in_array($code, [66, 67, 68]) || ($code >= 71 && $code <= 77) || $code == 85 || $code == 86) {
                $n = 'snow';
            } elseif ($code >= 80 && $code <= 82) {
                $n = 'showers-' . $dn;
            } elseif ($code == 89 || $code >= 95) {
                $n = 'thunder';
            } else {
                $n = 'overcast';
            }
            $key = 'fluent3d/' . $n;
            if (!isset($this->iconCache[$key])) {
                $file = __DIR__ . '/icons/' . $key . '.png';
                $this->iconCache[$key] = file_exists($file) ? $this->CompactImage(file_get_contents($file), 'png', 128) : '';
            }
            if ($this->iconCache[$key] === '') {
                return '';
            }
            return '<img class="wp3d" src="' . $this->iconCache[$key] . '" width="' . $size . '" height="' . $size . '" alt="' . htmlspecialchars($this->CodeText($code)) . '" style="filter:drop-shadow(0 4px 6px rgba(0,0,0,.25))">';
        }
        if ($style == 'weathericons') {
            if ($code == 0) {
                $f = $day ? 'f00d' : 'f02e';
            } elseif ($code <= 2) {
                $f = $day ? 'f002' : 'f086';
            } elseif ($code == 3) {
                $f = 'f013';
            } elseif ($code == 45 || $code == 48) {
                $f = 'f014';
            } elseif ($code >= 51 && $code <= 55) {
                $f = 'f01c';
            } elseif (in_array($code, [56, 57, 66, 67, 68])) {
                $f = 'f0b5';
            } elseif ($code >= 61 && $code <= 65) {
                $f = 'f019';
            } elseif ($code >= 71 && $code <= 77) {
                $f = 'f01b';
            } elseif ($code >= 80 && $code <= 82) {
                $f = $day ? 'f009' : 'f029';
            } elseif ($code == 85 || $code == 86) {
                $f = $day ? 'f00a' : 'f02a';
            } elseif ($code == 89) {
                $f = 'f015';
            } elseif ($code >= 95) {
                $f = 'f01e';
            } else {
                $f = 'f013';
            }
            $file = __DIR__ . '/icons/wi/' . $f . '.svg';
            if (!file_exists($file)) {
                return '';
            }
            $svg = file_get_contents($file);
            return str_replace('<svg ', '<svg width="' . $size . '" height="' . $size . '" role="img" aria-label="' . htmlspecialchars($this->CodeText($code)) . '" ', $svg);
        }
        if ($code == 0) {
            $n = 'clear-' . $dn;
        } elseif ($code <= 2) {
            $n = 'partly-cloudy-' . $dn;
        } elseif ($code == 3) {
            $n = 'overcast';
        } elseif ($code == 45 || $code == 48) {
            $n = 'fog';
        } elseif ($code >= 51 && $code <= 55) {
            $n = 'drizzle';
        } elseif (in_array($code, [56, 57, 66, 67, 68])) {
            $n = 'sleet';
        } elseif ($code >= 61 && $code <= 65) {
            $n = 'rain';
        } elseif ($code >= 71 && $code <= 77) {
            $n = 'snow';
        } elseif ($code >= 80 && $code <= 82) {
            $n = 'partly-cloudy-' . $dn . '-rain';
        } elseif ($code == 85 || $code == 86) {
            $n = 'partly-cloudy-' . $dn . '-snow';
        } elseif ($code == 89) {
            $n = 'hail';
        } elseif ($code >= 95) {
            $n = 'thunderstorms-' . $dn . '-rain';
        } else {
            $n = 'overcast';
        }
        $dir = $style == 'meteocons_fill' ? 'fill' : 'line';
        $key = $dir . '/' . $n;
        if (!isset($this->iconCache[$key])) {
            $file = __DIR__ . '/icons/' . $key . '.svg';
            $this->iconCache[$key] = file_exists($file) ? base64_encode(file_get_contents($file)) : '';
        }
        if ($this->iconCache[$key] === '') {
            return '';
        }
        // Als Bild eingebunden, damit sich die Farbverläufe mehrerer Piktogramme nicht gegenseitig stören
        // Meteocons haben viel Innenabstand: größer zeichnen, Platzbedarf bleibt gleich
        $big = (int) round($size * 1.5);
        $m = (int) round(($big - $size) / 2);
        return '<img class="wpi" src="data:image/svg+xml;base64,' . $this->iconCache[$key] . '" width="' . $big . '" height="' . $big . '" style="margin:-' . $m . 'px" alt="' . htmlspecialchars($this->CodeText($code)) . '">';
    }

    /**
     * Eigene Bildersammlung aus einem Ordner. Erkennt die üblichen Dateinamen
     * (z. B. sunny, partlycloudy, nt_rain oder die Nummern 0–47 der Weather-Channel-Symbole).
     */
    private function CustomIcon(int $code, bool $day, int $size): string
    {
        $dir = rtrim($this->ReadPropertyString('IconFolder'), '/\\');
        if ($dir === '') {
            $dir = rtrim(IPS_GetKernelDir(), '/\\') . DIRECTORY_SEPARATOR . 'media' . DIRECTORY_SEPARATOR . 'wetterpro' . DIRECTORY_SEPARATOR . 'icons';
        }
        if ($code == 0) {
            $c = $day ? ['clear', 'sunny', '32', '36'] : ['nt_clear', '31', 'clear_night', 'clear'];
        } elseif ($code == 1) {
            $c = $day ? ['34', 'mostly_sunny', 'partlycloudy', 'partly_cloudy'] : ['33', 'nt_partlycloudy', 'nt_clear'];
        } elseif ($code == 2) {
            $c = $day ? ['partlycloudy', 'partly_cloudy', '30', 'mostlycloudy'] : ['nt_partlycloudy', '29', '27'];
        } elseif ($code == 3) {
            $c = ['cloudy', '26', 'mostly_cloudy', 'mostlycloudy'];
        } elseif ($code == 45 || $code == 48) {
            $c = $day ? ['foggy', 'fog', '20', 'mist'] : ['nt_fog', 'foggy', 'fog', '20'];
        } elseif ($code >= 51 && $code <= 55) {
            $c = $day ? ['11', 'showers', 'chance_of_rain', 'rain'] : ['nt_showers', '45', 'showers', 'rain'];
        } elseif ($code == 56 || $code == 57 || $code == 66 || $code == 67) {
            $c = ['10', '8', 'icy', 'sleet', 'rain'];
        } elseif ($code == 68) {
            $c = ['5', '18', 'sleet', 'snow'];
        } elseif ($code >= 61 && $code <= 65) {
            $c = $day ? ($code == 65 ? ['12', 'rain'] : ['rain', '12']) : ['nt_rain', 'rain', '12'];
        } elseif ($code == 71 || $code == 73) {
            $c = ['14', '16', 'snow', 'flurries'];
        } elseif ($code == 75) {
            $c = ['41', '42', '16', 'snow'];
        } elseif ($code == 77) {
            $c = ['13', 'flurries', 'snow'];
        } elseif ($code >= 80 && $code <= 82) {
            $c = $day ? ['showers', 'chance_of_rain', 'rain'] : ['nt_showers', '45', 'showers'];
        } elseif ($code == 85 || $code == 86) {
            $c = $day ? ['chance_of_snow', 'snow', '14'] : ['46', 'snow', '14'];
        } elseif ($code == 89) {
            $c = ['17', '35', 'sleet', 'icy'];
        } elseif ($code >= 95) {
            $c = $day ? ($code >= 96 ? ['3', '4', 'tstorms', 'thunderstorm'] : ['tstorms', 'thunderstorm', '4', 'chance_of_tstorm'])
                : ['nt_tstorms', 'nt_thunderstorm', '47', 'tstorms', 'thunderstorm'];
        } else {
            $c = ['cloudy', '26'];
        }
        foreach ($c as $name) {
            foreach (['png' => 'png', 'gif' => 'gif', 'webp' => 'webp', 'svg' => 'svg+xml', 'jpg' => 'jpeg'] as $ext => $mime) {
                $f = $dir . DIRECTORY_SEPARATOR . $name . '.' . $ext;
                if (is_file($f)) {
                    $key = 'own:' . $f . filemtime($f);
                    if (!isset($this->iconCache[$key])) {
                        $this->iconCache[$key] = $this->CompactImage(file_get_contents($f), $mime, 160);
                    }
                    $big = (int) round($size * 1.3);
                    $m = (int) round(($big - $size) / 2);
                    return '<img class="wpi" src="' . $this->iconCache[$key] . '" width="' . $big . '" height="' . $big . '" style="object-fit:contain;margin:-' . $m . 'px" alt="'
                        . htmlspecialchars($this->CodeText($code)) . '">';
                }
            }
        }
        return '';
    }

    /** Foto je Wetterlage aus dem eingestellten Ordner (Dateiname = Wetterlage, jpg/png/webp) */
    private function PhotoFor(int $code, bool $day): string
    {
        if (!in_array($this->ReadPropertyString('ImageStyle'), ['b', 'd'])) {
            return '';
        }
        $dir = rtrim($this->ReadPropertyString('PhotoFolder'), '/\\');
        if ($dir === '') {
            $dir = rtrim(IPS_GetKernelDir(), '/\\') . DIRECTORY_SEPARATOR . 'media' . DIRECTORY_SEPARATOR . 'wetterpro';
        }
        if ($code == 0) {
            $names = [$day ? 'klar-tag' : 'klar-nacht', 'klar'];
        } elseif ($code <= 2) {
            $names = [$day ? 'wolkig-tag' : 'wolkig-nacht', 'wolkig'];
        } elseif ($code == 3) {
            $names = ['bedeckt', 'wolkig'];
        } elseif ($code == 45 || $code == 48) {
            $names = ['nebel', 'bedeckt'];
        } elseif ($code >= 95 || $code == 89) {
            $names = ['gewitter', 'regen'];
        } elseif (($code >= 71 && $code <= 77) || $code == 85 || $code == 86 || $code == 68) {
            $names = ['schnee', 'bedeckt'];
        } else {
            $names = ['regen', 'bedeckt'];
        }
        if (!$day) {
            $names[] = 'nacht';
        }
        foreach ($names as $n) {
            foreach (['jpg' => 'jpeg', 'jpeg' => 'jpeg', 'png' => 'png', 'webp' => 'webp'] as $ext => $mime) {
                $f = $dir . DIRECTORY_SEPARATOR . $n . '.' . $ext;
                if (is_file($f)) {
                    $key = 'photo:' . $f . filemtime($f);
                    if (!isset($this->iconCache[$key])) {
                        $this->iconCache[$key] = $this->CompactImage(file_get_contents($f), $mime, 1280, 70);
                    }
                    return $this->iconCache[$key];
                }
            }
        }
        return '';
    }

    private function MoonSvg(float $age, int $size = 36): string
    {
        $syn = 29.530588853;
        $r = 15;
        $cx = 18;
        $phi = 2 * M_PI * $age / $syn;
        $rx = round(abs(cos($phi)) * $r, 2);
        $waxing = $age < $syn / 2;
        $illum = (1 - cos($phi)) / 2;
        if ($waxing) {
            $path = 'M18 3A15 15 0 0 1 18 33A' . $rx . ' 15 0 0 ' . ($illum < 0.5 ? 0 : 1) . ' 18 3z';
        } else {
            $path = 'M18 3A15 15 0 0 0 18 33A' . $rx . ' 15 0 0 ' . ($illum < 0.5 ? 1 : 0) . ' 18 3z';
        }
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 36 36" aria-hidden="true"><circle cx="' . $cx . '" cy="18" r="' . $r . '" fill="#2d3f55"/><path d="' . $path . '" fill="#e8eef5"/></svg>';
    }

    private function RadarSvg(array $r): string
    {
        $w = (int) $r['w'];
        $h = (int) $r['h'];
        if ($w == 0 || $h == 0) {
            return '';
        }
        $colors = array_combine(range(1, 15), self::DWD_COL);
        $rects = '';
        foreach ($r['grid'] as $y => $row) {
            $len = strlen($row);
            $x = 0;
            while ($x < $len) {
                $l = hexdec($row[$x]);
                $s = $x;
                while ($x < $len && hexdec($row[$x]) == $l) {
                    $x++;
                }
                if ($l > 0) {
                    $rects .= '<rect x="' . $s . '" y="' . $y . '" width="' . ($x - $s) . '" height="1" fill="' . $colors[$l] . '"/>';
                }
            }
        }
        $px = round((float) $r['px'], 1);
        $py = round((float) $r['py'], 1);
        $k = max($w, $h) / 60;
        return '<svg viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="xMidYMid meet" style="width:100%;height:auto;max-height:460px;display:block;border-radius:8px" role="img" aria-label="Regenradar">'
            . '<rect width="' . $w . '" height="' . $h . '" fill="var(--wp-radar,#1f2c22)"/>' . $rects
            . '<circle cx="' . $px . '" cy="' . $py . '" r="10" fill="none" stroke="#9fb0c2" stroke-width=".3" stroke-dasharray="1 1"/>'
            . '<circle cx="' . $px . '" cy="' . $py . '" r="20" fill="none" stroke="#9fb0c2" stroke-width=".3" stroke-dasharray="1 1"/>'
            . '<circle cx="' . $px . '" cy="' . $py . '" r="' . round(1.1 * $k, 2) . '" fill="#fff"/><text x="' . round(.8 * $k, 2) . '" y="' . round(3 * $k, 2) . '" font-size="' . round(2.1 * $k, 2) . '" fill="#9fb0c2">N ↑ · Ringe 10/20 km</text></svg>' . $this->RadarLegendSmall();
    }

    private function Render(array $v)
    {
        $c = $v['c'];
        $mode = (int) $this->GetValue('Design');
        $dark = $mode == 2 ? !(($v['sun']['el'] ?? -1) > -6) : $mode == 0;
        $this->lightTheme = !$dark;
        $vars = $dark
            ? '--wp-bg:#0b1118;--wp-card:#151f2b;--wp-card2:#1b2836;--wp-line:#223042;--wp-text:#e8eef5;--wp-mut:#9fb0c2;--wp-radar:#1a2430'
            : '--wp-bg:#eef1f5;--wp-card:#ffffff;--wp-card2:#f4f6f9;--wp-line:#dfe4ea;--wp-text:#1d2733;--wp-mut:#5d6a79;--wp-radar:#dde3ea';
        $css = '<style>.wp{' . $vars . ';background:var(--wp-bg);color:var(--wp-text);font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,sans-serif;padding:16px;display:flex;flex-direction:column;gap:14px;box-sizing:border-box}'
            . '.wp *{box-sizing:border-box}.wp .card{background:var(--wp-card);border:1px solid var(--wp-line);border-radius:14px;padding:14px;display:flex;flex-direction:column;gap:9px;min-width:0}'
            . '.wp .lbl{font-size:11px;color:var(--wp-mut);text-transform:uppercase;letter-spacing:.06em;font-weight:600}'
            . '.wp .src{font-size:10px;color:var(--wp-mut);background:var(--wp-card2);border-radius:999px;padding:2px 8px;white-space:nowrap}'
            . '.wp .hd{display:flex;justify-content:space-between;align-items:center;gap:8px}.wp .row{display:flex;justify-content:space-between;gap:8px;font-size:13px}'
            . '.wp .mut{color:var(--wp-mut)}.wp .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:14px}'
            . '.wp .kv{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:12px}.wp .kv b{display:block;font-size:19px;font-weight:600}'
            . '.wp .fc{display:grid;grid-template-columns:repeat(auto-fit,minmax(86px,1fr));gap:8px}'
            . '.wp .day{background:var(--wp-card2);border-radius:10px;padding:10px 6px;display:flex;flex-direction:column;align-items:center;gap:4px;text-align:center;border:2px solid transparent}'
            . '.wp .dst{display:grid;grid-template-columns:minmax(0,1.5fr) 52px minmax(0,1fr) minmax(0,1fr);gap:6px;align-items:center;font-size:12px;line-height:1.25;padding:4px 0;border-top:1px solid var(--wp-line)}.wp .dst.own{border-top:0;background:var(--wp-card2);border-radius:8px;padding:6px 8px}.wp .dst>b{text-align:right}'
            . '.wp .hist{display:grid;grid-template-columns:40px minmax(0,1fr) auto auto;gap:10px;align-items:center;font-size:13px;padding:4px 0;border-top:1px solid var(--wp-line)}.wp .hist img,.wp .hist svg{width:34px!important;height:34px!important;margin:0!important}'
            . '.wp .bio{display:grid;gap:6px 10px;font-size:13px;align-items:baseline}'
            . '.wp .grid>.full{grid-column:1/-1}.wp .svl{column-width:430px;column-gap:28px;font-size:13px}.wp .svr{display:grid;grid-template-columns:1fr 70px minmax(90px,auto);gap:10px;align-items:center;padding:6px 10px;border-radius:6px;break-inside:avoid}.wp .svl.nt .svr{grid-template-columns:1fr auto}.wp .svr:nth-child(odd){background:var(--wp-card2)}.wp .svr b{font-weight:600;text-align:right;white-space:nowrap}.wp .svt{font-size:11px}'
            . '.wp .grid>.rcard{grid-column:1/-1}.wp .sec{display:flex;flex-direction:column;gap:8px;min-width:0}.wp .sech{font-size:13px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:var(--wp-mut);display:flex;align-items:center;gap:10px;margin-top:6px}.wp .sech:after{content:"";flex:1;height:1px;background:var(--wp-line)}'
            . '.wp .pair{display:grid;grid-template-columns:minmax(0,1fr);gap:14px}@media (min-width:1400px){.wp .pair{grid-template-columns:minmax(0,var(--p1)) minmax(0,var(--p2))}.wp .pair>.sec>.grid{grid-template-columns:none;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr)}.wp .sec.wide>.grid{grid-template-columns:minmax(0,2.8fr) minmax(0,1.2fr)}.wp .sec.wide>.grid>.rcard{grid-column:auto}.wp .sec.wide>.grid>.rcard.w2{grid-column:span 2}.wp .sec.wide>.grid>.w2{grid-column:span 2}}'
            . '.wp .rsat{display:grid;grid-template-columns:minmax(0,1fr);gap:14px}.wp .rsat.tri{grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr))}.wp .dimg{position:relative;border-radius:12px;overflow:hidden;background:var(--wp-card2);display:flex;align-items:center;justify-content:center;aspect-ratio:5/4}.wp .dwrap{position:relative;height:100%;max-width:100%;display:flex}.wp .dwrap img{height:100%;width:auto;max-width:100%;object-fit:contain;display:block}.wp .dimg.nat{aspect-ratio:auto;min-height:120px}.wp .dimg.nat .dwrap{height:auto;width:100%}.wp .dimg.nat img{width:100%;height:auto}.wp .dimg .fail{position:absolute;inset:0;display:none;align-items:center;justify-content:center;text-align:center;color:#9fb0c2;font-size:12px;padding:16px}'
            . '.wp .wlg{display:flex;flex-wrap:wrap;gap:4px 10px;font-size:11px}.wp .foot{margin-top:auto;display:flex;flex-direction:column;gap:7px}.wp .seg{display:flex;gap:5px;flex-wrap:wrap}.wp .seg button{font-size:11px;padding:3px 10px;min-height:26px}.wp .pair>.sec>.grid{flex:1;align-content:stretch}.wp .wlg i{display:inline-block;width:12px;height:12px;border-radius:3px;margin-right:4px;vertical-align:-2px}.wp .rsat.one>.card{max-width:1100px;width:100%;justify-self:center}'
            . '@media (min-width:900px){.wp .rsat.eq{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}}'
            . '@media (min-width:1400px){.wp .rsat.map{grid-template-columns:minmax(0,2fr) minmax(0,1fr)}.wp .rsat.map .rgrid{grid-template-columns:minmax(0,1.6fr) minmax(220px,1fr)}}'
            . '.wp .rlgs{display:grid;grid-template-columns:repeat(15,minmax(0,1fr));gap:2px}.wp .rlgs span{display:flex;flex-direction:column;gap:3px;font-size:11px;font-weight:600;white-space:nowrap}.wp .rlgs i{display:block;height:12px;border-radius:2px}@media (min-width:1400px){.wp .grid>.w2{grid-column:span 2}}'
            . '.wp .day.tap{cursor:pointer}.wp .day.tap:hover{border-color:var(--wp-line)}.wp .day.sel{border-color:#2f7fd8}'
            . '.wp button{border:1px solid var(--wp-line);background:var(--wp-card);color:var(--wp-text);border-radius:999px;padding:6px 12px;font-family:inherit;font-weight:600;font-size:12px;cursor:pointer;min-height:32px}'
            . '.wp button.on{background:#2f7fd8;border-color:#2f7fd8;color:#fff}.wp .bar{height:7px;background:var(--wp-line);border-radius:6px;overflow:hidden}.wp .bar i{display:block;height:7px;border-radius:6px}.wp .photo .mut,.wp .photo .src,.wp .photo b[style*=color],.wp .photo div[style*=color]{color:#f1f5f9!important}.wp .photo .src{background:rgba(0,0,0,.35)}'
            . ($dark ? '' : '.wp img.wpi{filter:drop-shadow(0 0 1px rgba(29,39,51,.55)) drop-shadow(0 1px 2px rgba(29,39,51,.25))}') . '</style>';

        $place = $this->ReadPropertyString('PlaceName');
        $html = $css . '<div class="wp">';
        // Kopf
        $srcNames = ['station' => 'Eigene Station', 'dwd' => 'DWD ' . $c['dwdStation'], 'model' => 'Open-Meteo', 'owm' => 'OpenWeatherMap', 'meteoblue' => 'meteoblue', 'tomorrow' => 'Tomorrow.io', 'pirate' => 'Pirate Weather', 'visualcrossing' => 'Visual Crossing', 'netatmo_public' => 'Netatmo-Nachbarn', 'max' => 'Max', '' => ''];
        $chips = '';
        foreach (array_unique(array_values($c['used'])) as $s) {
            if ($s !== '') {
                $chips .= '<span class="src">' . htmlspecialchars(trim($srcNames[$s] ?? $s)) . '</span>';
            }
        }
        $html .= '<div class="hd"><div><div style="font-size:20px;font-weight:700">Wetter' . ($place !== '' ? ' · ' . htmlspecialchars($place) : '') . '</div>'
            . '<div class="mut" style="font-size:12px">' . $this->DateDe(time()) . ' · aktualisiert ' . date('H:i') . ' Uhr</div></div><div style="display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end;align-items:center">' . $chips
            . '<button class="' . ($mode == 0 ? 'on' : '') . '" onclick="' . $this->ClickJs('Design', 0) . '" aria-label="Dunkler Hintergrund">Dunkel</button>'
            . '<button class="' . ($mode == 1 ? 'on' : '') . '" onclick="' . $this->ClickJs('Design', 1) . '" aria-label="Heller Hintergrund">Hell</button>'
            . '<button class="' . ($mode == 2 ? 'on' : '') . '" onclick="' . $this->ClickJs('Design', 2) . '" aria-label="Automatisch nach Tag und Nacht">Auto</button></div></div>';

        // Stationsausfall
        $sw = $v['watch'];
        if ($sw['active'] && !$sw['online']) {
            $since = $sw['minutes'] < 0 ? 'noch keine Daten empfangen' : 'seit ' . $this->Duration($sw['minutes']) . ' keine Daten (zuletzt ' . date('d.m. H:i', $sw['last']) . ' Uhr)';
            $html .= '<div style="background:var(--wp-card);border:1px solid #e53935;border-left:5px solid #e53935;border-radius:12px;padding:10px 14px;display:flex;flex-direction:column;gap:2px">'
                . '<b style="font-size:14px;color:#ff8a8a">Eigene Wetterstation sendet keine Daten</b><span class="mut" style="font-size:12px">' . htmlspecialchars($since)
                . ' · Werte kommen solange aus den Ausweichquellen.</span></div>';
        }

        // Warnungen als Band oben (Kachel im Bereich Unwetter & Warnungen siehe WarnListCard)
        if ($this->ReadPropertyBoolean('Warnings') && $this->ReadPropertyString('WarnDisplay') != 'card') {
            foreach (array_slice($v['alerts']['list'], 0, 3) as $a) {
                $col = self::WARN_COLORS[$a['level']];
                $fg = $a['level'] == 1 ? '#1d2733' : '#fff';
                $html .= '<div style="background:' . $col . ';color:' . $fg . ';border-radius:12px;padding:10px 14px;display:flex;flex-direction:column;gap:2px">'
                    . '<b style="font-size:14px">' . htmlspecialchars($a['headline']) . '</b><span style="font-size:12px;opacity:.9">DWD · Stufe ' . $a['level']
                    . ($a['onset'] ? ' · ' . $this->WeekdayDe($a['onset']) . ' ' . date('H:i', $a['onset']) : '') . ($a['expires'] ? ' bis ' . $this->WeekdayDe($a['expires']) . ' ' . date('H:i', $a['expires']) : '') . '</span></div>';
            }
        }

        // Aktuell
        $st = $v['stats'];
        $tr = $v['trend'];
        $trendHtml = '';
        if ($this->Feat('F_Trend') && $tr['temp'] !== null) {
            $arrow = $tr['temp'] > 0.2 ? '↗ steigend' : ($tr['temp'] < -0.2 ? '↘ fallend' : '→ gleichbleibend');
            $trendHtml = '<div style="font-size:12px;font-weight:600;color:' . ($tr['temp'] < -0.2 ? '#5fb0ff' : ($tr['temp'] > 0.2 ? '#ff9b7a' : 'var(--wp-mut)')) . '">' . $arrow . ' ' . ($tr['temp'] > 0 ? '+' : '') . $this->Fmt($tr['temp'], 1) . ' °C/h</div>';
        }
        $mm = '';
        if ($this->Feat('F_Trend') && $st['max'] !== null) {
            $mm .= '<span>max <b>' . $this->Fmt($st['max'], 1) . '°</b> ' . $st['maxT'] . '</span><span>min <b>' . $this->Fmt($st['min'], 1) . '°</b> ' . $st['minT'] . '</span>';
        } elseif (isset($v['days'][0])) {
            $mm .= '<span>max <b>' . $this->Fmt($v['days'][0]['tmax'], 0) . '°</b></span><span>min <b>' . $this->Fmt($v['days'][0]['tmin'], 0) . '°</b></span>';
        }
        if ($this->Feat('F_Climate') && $v['clim'] !== null) {
            $dv = $v['clim']['dev'];
            $mm .= '<span>Mittel <b style="color:' . ($dv >= 0 ? '#ffb36b' : '#5fb0ff') . '">' . ($dv >= 0 ? '+' : '') . $this->Fmt($dv, 1) . ' K</b></span>';
        }
        $code = $c['code'] ?? 3;
        $photo = $this->PhotoFor((int) $code, (bool) $c['isDay']);
        $photoStyle = $photo !== '' ? ' style="background:linear-gradient(180deg,rgba(0,0,0,.15),rgba(0,0,0,.6)),url(' . $photo . ') center/cover;color:#fff;border:0;text-shadow:0 1px 3px rgba(0,0,0,.6)"' : '';
        $html .= '<div class="grid"><div class="card' . ($photo !== '' ? ' photo' : '') . '"' . $photoStyle . '><div class="hd"><span class="lbl"' . ($photo !== '' ? ' style="color:#fff"' : '') . '>Aktuell</span><span class="src">' . htmlspecialchars(trim($srcNames[$c['used']['Temperature']] ?? '')) . '</span></div>'
            . '<div style="display:flex;align-items:center;gap:14px">' . $this->Icon((int) $code, (bool) $c['isDay'], 84)
            . '<div><div style="font-size:52px;font-weight:700;line-height:1">' . $this->Fmt($c['temp'], 1) . '°</div>'
            . '<div class="mut" style="font-size:13px;margin-top:4px">' . htmlspecialchars($this->CodeText((int) $code)) . ($this->Feat('F_Dewpoint') ? ' · gefühlt ' . $this->Fmt($c['feels'], 1) . '°' : '') . '</div>' . $trendHtml . '</div></div>'
            . '<div style="display:flex;gap:14px;flex-wrap:wrap;font-size:12px">' . $mm . '</div></div>';

        $ptxt = '';
        if ($this->Feat('F_Trend') && $tr['press3'] !== null) {
            $ptxt = ($tr['press3'] > 0 ? '+' : '') . $this->Fmt($tr['press3'], 1) . ' hPa/3 h';
        }
        $kv = [
            ['Wind / Böen', $this->Fmt($c['wind'], 0) . ' / ' . $this->Fmt($c['gust'], 0) . ' km/h', ($c['dir'] !== null ? $this->DirText((float) $c['dir']) . ' · ' : '') . ($c['wind'] !== null ? $this->Beaufort((float) $c['wind']) . ' Bft' : '')],
            ['Luftfeuchte', $this->Fmt($c['hum'], 0) . ' %', $c['inHum'] !== null ? 'innen ' . $this->Fmt($c['inHum'], 0) . ' %' : ''],
            ['Luftdruck', $this->Fmt($c['press'], 0) . ' hPa', $ptxt],
            ['Niederschlag', $this->Fmt($c['rainDay'], 1) . ' mm', 'Rate ' . $this->Fmt($c['rainRate'], 1) . ' mm/h'],
            ['Globalstrahlung', $this->Fmt($c['rad'], 0) . ' W/m²', $c['cloud'] !== null ? 'Wolken ' . $c['cloud'] . ' %' : ''],
        ];
        if ($this->Feat('F_Dewpoint')) {
            $kv[] = ['Taupunkt', $this->Fmt($c['dew'], 1) . '°', $c['absHum'] !== null ? $this->Fmt($c['absHum'], 1) . ' g/m³' : ''];
        }
        if ($this->Feat('F_UV')) {
            $kv[] = ['UV-Index', $this->Fmt($c['uv'], 1), isset($v['days'][0]['uv']) ? 'heute max ' . $this->Fmt($v['days'][0]['uv'], 1) : ''];
        }
        $kv[] = ['Sichtweite', $c['vis'] !== null ? $this->Fmt($c['vis'] / 1000, 1) . ' km' : '–', ''];
        $html .= '<div class="card" style="grid-column:span 2"><div class="kv">';
        foreach ($kv as $k) {
            $html .= '<div><span class="lbl">' . $k[0] . '</span><b>' . $k[1] . '</b><span class="mut" style="font-size:11px">' . htmlspecialchars($k[2]) . '</span></div>';
        }
        $html .= '</div>' . ($this->Feat('F_Trend') && $tr['text'] !== '' ? '<div class="mut" style="font-size:12px">' . htmlspecialchars($tr['text']) . '</div>' : '') . '</div></div>';

        // Vorhersage
        $n = $this->ReadAttributeInteger('DisplayDays') ?: $this->ReadPropertyInteger('ForecastDays');
        $n = min($n, count($v['days']));
        $btn = '';
        foreach ([3, 5, 7, 10, 14] as $o) {
            if ($o <= count($v['days'])) {
                $btn .= '<button class="' . ($o == $n ? 'on' : '') . '" onclick="' . $this->ClickJs('DisplayDays', $o) . '">' . $o . '</button>';
            }
        }
        $html .= '<div class="card"><div class="hd"><span class="lbl">Vorhersage · ' . $n . ' Tage · ' . htmlspecialchars($this->ProviderName($v['provider'])) . '</span><div style="display:flex;gap:4px">' . $btn . '</div></div><div class="fc">';
        $hDay = $this->SelectedHourDay($v['hours']);
        foreach (array_slice($v['days'], 0, $n) as $i => $d) {
            $ts = strtotime($d['date']);
            $click = $this->Feat('F_HourlyTable') && isset($v['hours'][$d['date']]);
            $sel = $click && $d['date'] == $hDay;
            $off = (int) round((strtotime($d['date']) - strtotime('today')) / 86400);
            $html .= '<div class="day' . ($click ? ' tap' : '') . ($sel ? ' sel' : '') . '"' . ($click ? ' role="button" title="Stunden anzeigen" onclick="' . $this->ClickJs('HourDay', $off) . '"' : '') . '><b style="font-size:13px">' . ($i == 0 ? 'Heute' : $this->WeekdayDe($ts)) . '</b><span class="mut" style="font-size:11px">' . date('d.m.', $ts) . '</span>'
                . $this->Icon((int) $d['code'], true, 44)
                . '<b style="font-size:14px">' . $this->Fmt($d['tmax'], 0) . '° <span class="mut" style="font-weight:500">' . $this->Fmt($d['tmin'], 0) . '°</span></b>'
                . '<span style="font-size:11px;color:#5fb0ff">' . ($d['prob'] !== null ? (int) $d['prob'] . ' % · ' : '') . $this->Fmt($d['rain'], 1) . ' mm</span>'
                . '<span class="mut" style="font-size:11px">' . $this->Fmt($d['gust'], 0) . ' km/h</span></div>';
        }
        $html .= '</div></div>';
        if ($this->Feat('F_HourlyTable') && $hDay !== '') {
            $hrs = $v['hours'][$hDay];
            // spät am Abend: heute nur noch wenige Stunden – mit dem Morgen auffüllen, damit die Tabelle aussagekräftig bleibt
            $stepH = max(1, min(3, $this->ReadPropertyInteger('HourStep')));
            $next = date('Y-m-d', strtotime($hDay . ' +1 day'));
            if ($hDay == date('Y-m-d') && count($hrs) < 8 * $stepH && isset($v['hours'][$next])) {
                $hrs = array_merge($hrs, array_slice($v['hours'][$next], 0, 8 * $stepH - count($hrs)));
            }
            $html .= $this->HourlyTable($hrs, $hDay);
        }
        if ($this->Feat('F_HourlyChart') && count($v['chart']) > 2) {
            $html .= $this->HourlyChart($v['chart']);
        }
        // Regenradar mit Satellitenbild direkt daneben
        $style = $this->ReadPropertyString('RadarStyle');
        $hasRadar = $this->Feat('F_Radar');
        $sat = $this->Feat('F_Satellite') ? $this->SatelliteCard() : '';
        $compact = '';
        if (($style != 'dwdmap' || !$hasRadar) && ($hasRadar || $this->Feat('F_Nowcast'))) {
            $compact = '<div class="card"><div class="hd"><span class="lbl">' . ($hasRadar ? 'Regenradar' : 'Regen in den nächsten 2 Stunden') . '</span><span class="src">DWD RADOLAN' . (isset($v['radar']['ts']) ? ' · ' . date('H:i', $v['radar']['ts']) : '') . '</span></div>';
            if ($hasRadar && $v['radar']) {
                $compact .= ($this->Feat('F_RadarLoop') && count($v['radar']['loop'] ?? []) > 1) ? $this->RadarLoopSvg($v['radar']) : $this->RadarSvg($v['radar']);
                $compact .= $this->RadarTimeline($v['radar']['series'] ?? []);
            }
            $compact .= '<div style="font-size:13px;font-weight:600">' . htmlspecialchars($v['nowcast']['text']) . '</div></div>';
        }
        // Karten und Bilder nach Themen sammeln, dann gruppiert ausgeben
        $bk = ['radar' => [], 'sat' => [], 'warn' => [], 'stations' => [], 'stationAll' => [], 'health' => [], 'home' => []];
        if ($hasRadar && in_array($style, ['dwdmap', 'both'])) {
            $bk['radar'][] = str_replace('<div class="card"><div class="hd"><span class="lbl">Regenradar · DWD', '<div class="card rcard' . ($this->Feat('F_DwdFilm') ? '' : ' w2') . '"><div class="hd"><span class="lbl">Regenradar · DWD', $this->RadarDwdCard($v));
        }
        if ($this->Feat('F_DwdFilm')) {
            $bk['radar'][] = $this->DwdFilmCard();
        }
        if ($compact !== '') {
            $bk['radar'][] = str_replace('<div class="card">', '<div class="card w2">', $compact);
        }
        if ($sat !== '') {
            $bk['sat'][] = $sat;
        }
        if ($this->Feat('F_DwdWxMap')) {
            $bk['sat'][] = $this->DwdWxCard();
        }
        if ($this->Feat('F_DwdWarnMap')) {
            $bk['warn'][] = $this->WarnMapCard($v);
        }
        if ($this->ReadPropertyBoolean('Warnings') && $this->ReadPropertyString('WarnDisplay') != 'banner') {
            $bk['warn'][] = $this->WarnListCard($v['alerts']);
        }
        $dc = $this->DwdCards($v);
        foreach (['stations' => 'stations', 'history' => 'stations', 'bio' => 'health', 'uv' => 'health'] as $k => $g) {
            if (($dc[$k] ?? '') !== '') {
                $bk[$g][] = $dc[$k];
            }
        }
        if ($this->Feat('F_StationAll') && $this->StationActive()) {
            $bk['stationAll'][] = $this->StationAllCard();
        }
        $cut = function (string $key, int $from) use (&$html, &$bk) {
            if (strlen($html) > $from) {
                $bk[$key][] = substr($html, $from);
                $html = substr($html, 0, $from);
            }
        };
        // Pollen
        $cp = strlen($html);
        if ($this->Feat('F_Pollen')) {
            $html .= '<div class="card"><div class="hd"><span class="lbl">Pollenflug</span><span class="src">' . htmlspecialchars($v['pollen']['source'] ?: '–') . '</span></div>';
            $pc = ['#3fb950', '#8bc34a', '#cddc39', '#ffeb3b', '#ffc107', '#fb8c00', '#e53935'];
            foreach ($v['pollen']['items'] as $p) {
                $html .= '<div style="display:grid;grid-template-columns:80px 1fr 110px;gap:8px;align-items:center;font-size:13px"><span>' . $p['name'] . '</span>'
                    . '<div class="bar"><i style="width:' . round($p['v'] / 6 * 100) . '%;background:' . $pc[$p['v']] . '"></i></div><span class="mut" style="font-size:11px">' . htmlspecialchars($p['text']) . '</span></div>';
            }
            if (count($v['pollen']['items']) == 0) {
                $html .= '<span class="mut" style="font-size:12px">Keine Pollendaten (außerhalb der Saison oder Quelle nicht erreichbar)</span>';
            }
            $html .= '</div>';
        }
        $cut('health', $cp);
        // Sonne & Mond
        $cp = strlen($html);
        if ($this->Feat('F_SunMoon')) {
            $s = $v['sun'];
            $html .= $this->SunMoonCard($v['sun']);
        }
        $cut('home', $cp);
        // Luft & UV
        $cp = strlen($html);
        if ($this->Feat('F_AirQuality') || $this->Feat('F_Dust')) {
            $a = $v['air'];
            $html .= '<div class="card"><div class="hd"><span class="lbl">' . ($this->Feat('F_AirQuality') ? 'Luftqualität' : 'Saharastaub') . '</span><span class="src">Open-Meteo CAMS</span></div>';
            if ($this->Feat('F_AirQuality')) {
                $html .= '<div style="display:flex;align-items:baseline;gap:8px"><span style="font-size:30px;font-weight:700">' . $this->Fmt($a['aqi'], 0) . '</span><b style="font-size:13px">EAQI · ' . $a['aqiText'] . '</b></div>'
                    . '<div class="kv" style="grid-template-columns:repeat(4,minmax(0,1fr))"><div><span class="lbl">PM2.5</span><b>' . $this->Fmt($a['pm25'], 0) . '</b></div><div><span class="lbl">PM10</span><b>' . $this->Fmt($a['pm10'], 0) . '</b></div>'
                    . '<div><span class="lbl">NO₂</span><b>' . $this->Fmt($a['no2'], 0) . '</b></div><div><span class="lbl">O₃</span><b>' . $this->Fmt($a['o3'], 0) . '</b></div></div>';
            }
            if ($this->Feat('F_Dust')) {
                $html .= '<div class="row"><span>Saharastaub (24 h)</span><b>' . ['nicht erwartet', 'gering', 'mäßig', 'stark'][$a['dust']] . ' · ' . $this->Fmt($a['dustMax'], 0) . ' µg/m³</b></div>';
            }
            $html .= '</div>';
        }
        $cut('health', $cp);
        // Gesundheit
        $cp = strlen($html);
        $w = $v['wx'];
        if ($this->Feat('F_Bio') || $this->Feat('F_Migraine') || $this->Feat('F_HeatCold')) {
            $html .= '<div class="card"><div class="hd"><span class="lbl">Gesundheit &amp; Biowetter</span><span class="src">berechnet</span></div>';
            if ($this->Feat('F_Bio')) {
                $html .= $this->RiskRow('Wetterfühligkeit', $w['bio']);
            }
            if ($this->Feat('F_Migraine')) {
                $html .= $this->RiskRow('Kopfschmerz / Migräne', $w['migraine']);
            }
            if ($this->Feat('F_HeatCold')) {
                $html .= $this->RiskRow('Hitzebelastung (gefühlt ' . $this->Fmt($w['appMax'], 0) . '°)', $w['heat'])
                    . $this->RiskRow('Kältebelastung (gefühlt ' . $this->Fmt($w['appMin'], 0) . '°)', $w['cold'])
                    . $this->RiskRow('Schwüle', $w['sultry']);
            }
            $html .= '</div>';
        }
        $cut('health', $cp);
        // Frost / Gewitter
        $cp = strlen($html);
        if ($this->Feat('F_Frost') || $this->Feat('F_Thunder') || $this->Feat('F_Lightning')) {
            $html .= '<div class="card"><div class="hd"><span class="lbl">Frost · Glätte · Gewitter</span><span class="src">Modell + Station</span></div>';
            if ($this->Feat('F_Frost')) {
                $html .= $this->RiskRow('Bodenfrost (18 h)', $w['groundFrost'])
                    . $this->RiskRow('Glättegefahr' . ($w['iceAt'] ? ' ab ' . substr($w['iceAt'], 11, 5) : ''), $w['iceRisk'])
                    . '<div class="row"><span>Schneefallgrenze</span><b>' . ($w['snowLine'] !== null ? $w['snowLine'] . ' m' : '–') . '</b></div>';
            }
            if ($this->Feat('F_Thunder')) {
                $html .= $this->RiskRow('Gewitterrisiko (CAPE ' . round($w['cape']) . ')', $w['thunder']);
            }
            if ($this->Feat('F_Lightning')) {
                $html .= '<div class="row"><span>Blitze (eigene Station)</span><b>' . ($c['lCount'] !== null ? (int) $c['lCount'] . ' · ' . $this->Fmt($c['lDist'], 0) . ' km' : '–') . '</b></div>';
            }
            $html .= '</div>';
        }
        $cut('warn', $cp);
        // Garten & Haus
        $cp = strlen($html);
        if ($this->Feat('F_Garden') || $this->Feat('F_Snow') || $this->Feat('F_LateFrost')) {
            $html .= '<div class="card"><div class="hd"><span class="lbl">Garten &amp; Haus</span><span class="src">Modell</span></div>';
            if ($this->Feat('F_Garden')) {
                $html .= '<div class="row"><span>Bodenfeuchte (0–1 cm)</span><b>' . $this->Fmt($w['soilMoist'], 0) . ' %</b></div>'
                    . '<div class="row"><span>Bodentemperatur</span><b>' . $this->Fmt($w['soilTemp'], 1) . '°</b></div>'
                    . '<div class="row"><span>Verdunstung ET₀ heute</span><b>' . $this->Fmt($w['et0'], 1) . ' mm</b></div>';
            }
            if ($this->Feat('F_Snow')) {
                $html .= '<div class="row"><span>Schneehöhe / max. 3 Tage</span><b>' . $this->Fmt($w['snowNow'], 0) . ' / ' . $this->Fmt($w['snowMax'], 0) . ' cm</b></div>'
                    . '<div class="row"><span>Schneelast Dach (geschätzt)</span><b>' . $this->Fmt($w['snowLoad'], 0) . ' kg/m²</b></div>';
            }
            if ($this->Feat('F_LateFrost')) {
                $html .= '<div class="row"><span>Spätfrostwarnung</span><b style="color:' . ($w['lateFrost'] ? '#ff8a5c' : 'var(--wp-mut)') . '">'
                    . ($w['lateFrost'] ? 'Frost in den nächsten 3 Tagen' : ($w['lateFrostSeason'] ? 'kein Frost erwartet' : 'saisonal aus (März–Mai)')) . '</b></div>';
            }
            $html .= '</div>';
        }
        $cut('home', $cp);
        // Heizung
        $cp = strlen($html);
        if ($this->Feat('F_Heating')) {
            $h = $v['heat'];
            $html .= '<div class="card"><div class="hd"><span class="lbl">Heizung (Gas)</span><span class="src">Gradtagzahl ' . $this->Fmt($this->ReadPropertyFloat('HeatingIndoor'), 0) . '/' . $this->Fmt($this->ReadPropertyFloat('HeatingLimit'), 0) . '</span></div>'
                . '<div style="display:flex;align-items:baseline;gap:8px"><span style="font-size:30px;font-weight:700">' . $this->Fmt($h['hddToday'], 1) . '</span><span class="mut" style="font-size:12px">Kd heute · Monat ' . $this->Fmt($h['hddMonth'], 0) . ' · Jahr ' . $this->Fmt($h['hddYear'], 0) . '</span></div>'
                . '<div class="row"><span>Heizempfehlung</span><b style="color:' . ($h['k'] > 0 ? '#ffb36b' : ($h['k'] < 0 ? '#5fb0ff' : 'inherit')) . '">' . htmlspecialchars($h['text']) . '</b></div>'
                . '<div class="row"><span>Tagesmittel morgen / 3 Tage</span><b>' . $this->Fmt($h['tomorrow'], 1) . '° / ' . $this->Fmt($h['next3'], 1) . '°</b></div></div>';
        }
        $cut('home', $cp);
        // Vorhersagegüte
        $cp = strlen($html);
        if ($v['acc']['active']) {
            $html .= $this->AccuracyCard($v['acc'], $v['provider']);
        }
        $cut('stations', $cp);
        // Hausautomation
        $cp = strlen($html);
        if (count($v['auto'])) {
            $labels = ['Storm' => 'Sturmschutz Markise / Raffstore', 'Irrigation' => 'Bewässerung', 'Frost' => 'Frostschutz', 'Ice' => 'Glatteis Auffahrt',
                'RainWarn' => 'Regen-/Fensterwarnung', 'Ventilate' => 'Lüftung (Taupunkt innen/außen)'];
            $html .= '<div class="card"><div class="hd"><span class="lbl">Hausautomation</span><span class="src">Auslöser</span></div>';
            foreach ($v['auto'] as $k => $x) {
                $name = $labels[$k] ?? ('Beschattung ' . ($x[2] ?? ''));
                $col = $x[0] ? '#ff8a5c' : 'var(--wp-mut)';
                if ($x[0] && in_array($k, ['Irrigation', 'Ventilate']) || ($x[0] && strpos($k, 'Shade') === 0)) {
                    $col = '#3fb950';
                }
                $html .= '<div style="display:flex;align-items:center;gap:8px;font-size:13px"><span style="width:9px;height:9px;border-radius:50%;background:' . $col . ';flex:none"></span><span style="flex:1">'
                    . htmlspecialchars($name) . '</span><b style="font-size:12px;color:' . $col . '">' . htmlspecialchars($x[1]) . '</b></div>';
            }
            $html .= '</div>';
        }
        $cut('home', $cp);
        $sec = function (string $title, array $cards, string $cls = '') {
            return count($cards) ? '<div class="sec' . $cls . '">' . ($title !== '' ? '<div class="sech">' . $title . '</div>' : '') . '<div class="grid">' . implode('', $cards) . '</div></div>' : '';
        };
        $html .= $sec('Radar &amp; Niederschlag', $bk['radar'], ' wide');
        $pair = $sec('Satellit &amp; Wetterkarte', $bk['sat']) . $sec('Unwetter &amp; Warnungen', $bk['warn']);
        // Breite der beiden Gruppen nach Anzahl der Kacheln, damit alle Kacheln gleich breit sind
        $n1 = count($bk['sat']);
        $n2 = count($bk['warn']);
        if ($n1 > 0 && $n2 > 0) {
            $html .= '<div class="pair" style="--p1:' . $n1 . 'fr;--p2:' . $n2 . 'fr">' . $pair . '</div>';
        } else {
            $html .= $pair;
        }
        $html .= $sec('Stationen &amp; Messwerte', $bk['stations']);
        $html .= $sec(count($bk['stations']) ? '' : 'Eigene Station', $bk['stationAll']);
        $html .= $sec('Gesundheit, Luft &amp; Pollen', $bk['health']);
        $html .= $sec('Sonne, Garten &amp; Haus', $bk['home']);
        // Statistik
        if ($this->Feat('F_Statistics')) {
            $mx = max(1, max($st['months']));
            $bars = '';
            foreach ($st['months'] as $k => $val) {
                $bars .= '<div style="flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;gap:3px;height:100%"><span class="mut" style="font-size:9px">' . round($val) . '</span>'
                    . '<div style="width:100%;height:' . max(2, round($val / $mx * 80)) . 'px;background:' . ($k == date('Y-m') ? '#2f7fd8' : '#3b5a7a') . ';border-radius:3px 3px 0 0"></div>'
                    . '<span class="mut" style="font-size:9px">' . ['J', 'F', 'M', 'A', 'M', 'J', 'J', 'A', 'S', 'O', 'N', 'D'][(int) substr($k, 5, 2) - 1] . '</span></div>';
            }
            $r = $st['rec'];
            $rec = function ($lbl, $x, $unit, $d = 1) {
                return '<div><span class="lbl">' . $lbl . '</span><b style="font-size:15px">' . ($x ? $this->Fmt($x[0], $d) . $unit . ' · ' . $x[1] : '–') . '</b></div>';
            };
            $html .= '<div class="card"><div class="hd"><span class="lbl">Statistik · Niederschlag &amp; Rekorde ' . date('Y') . '</span><span class="src">eigene Aufzeichnung</span></div>'
                . '<div class="grid"><div style="display:flex;gap:4px;align-items:flex-end;height:110px">' . $bars . '</div><div class="kv">'
                . '<div><span class="lbl">Heute</span><b>' . $this->Fmt($st['rainDay'], 1) . ' mm</b></div><div><span class="lbl">Woche</span><b>' . $this->Fmt($st['rainWeek'], 1) . ' mm</b></div>'
                . '<div><span class="lbl">Monat</span><b>' . $this->Fmt($st['rainMonth'], 1) . ' mm</b></div><div><span class="lbl">Jahr</span><b>' . $this->Fmt($st['rainYear'], 0) . ' mm</b></div>'
                . $rec('Max. Temp.', $r['tmax'] ?? null, '°') . $rec('Min. Temp.', $r['tmin'] ?? null, '°') . $rec('Stärkste Böe', $r['gust'] ?? null, ' km/h', 0) . $rec('Max. Regen/Tag', $r['rain'] ?? null, ' mm')
                . '</div></div></div>';
        }
        $html .= '</div>';

        $html = $this->DedupeImages($this->Contrast($html, $dark));
        $this->SetBuffer('HTML', '');
        $this->SetBuffer('HTMLSize', (string) strlen($html));
        $this->SetIf('Tile', $html);

        $mini = '';
        if ($this->Feat('F_MiniTile')) {
            $mini = $this->DedupeImages($this->Contrast($this->RenderMini($v, $css, $mode), $dark));
            $this->SetIf('TileMini', $mini);
        }
        if (method_exists($this, 'UpdateVisualizationValue')) {
            $useMini = $this->ReadPropertyString('TileLayout') == 'mini' && $mini !== '';
            @$this->UpdateVisualizationValue(json_encode(['html' => $useMini ? $mini : $html]));
        }
    }

    /** Bild verkleinern und als WebP einbetten (spart Platz in der Kachel); Ergebnis wird im Temp-Ordner zwischengespeichert */
    private function CompactImage(string $bytes, string $mime, int $maxPx, int $quality = 82): string
    {
        $plain = 'data:image/' . $mime . ';base64,' . base64_encode($bytes);
        if ($mime == 'svg+xml' || $mime == 'gif' || !function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
            return $plain;
        }
        $cf = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'wpro_' . md5($bytes . '|' . $maxPx . '|' . $quality) . '.txt';
        if (is_file($cf)) {
            return (string) file_get_contents($cf);
        }
        $im = @imagecreatefromstring($bytes);
        if (!$im) {
            return $plain;
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $f = min(1, $maxPx / max($w, $h));
        $nw = max(1, (int) round($w * $f));
        $nh = max(1, (int) round($h * $f));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagewebp($dst, null, $quality);
        $webp = (string) ob_get_clean();
        imagedestroy($im);
        imagedestroy($dst);
        $out = ($webp !== '' && strlen($webp) < strlen($bytes)) ? 'data:image/webp;base64,' . base64_encode($webp) : $plain;
        @file_put_contents($cf, $out);
        return $out;
    }

    /** Gleiche eingebettete Bilder nur einmal übertragen: jedes Bild einmal als CSS-Variable, <img src="data:…"> wird zu <i> mit Hintergrund */
    private function DedupeImages(string $html): string
    {
        if (!preg_match_all('/data:image\/[a-z+]+;base64,[A-Za-z0-9+\/=]+/', $html, $m)) {
            return $html;
        }
        $ids = [];
        $vars = '';
        foreach (array_unique($m[0]) as $uri) {
            $n = '--wq' . count($ids);
            $ids[$uri] = $n;
            $vars .= $n . ':url(' . $uri . ');';
        }
        $html = preg_replace_callback('/<img\b([^>]*)>/', function ($t) use ($ids) {
            $a = $t[1];
            if (!preg_match('/\bsrc="(data:image\/[^"]+)"/', $a, $src) || !isset($ids[$src[1]])) {
                return $t[0];
            }
            $get = function ($name) use ($a) {
                return preg_match('/\b' . $name . '="([^"]*)"/', $a, $x) ? $x[1] : '';
            };
            $w = $get('width');
            $h = $get('height');
            $size = ($w !== '' ? 'width:' . $w . (is_numeric($w) ? 'px' : '') . ';' : '') . ($h !== '' ? 'height:' . $h . (is_numeric($h) ? 'px' : '') . ';' : '');
            return '<i class="' . $get('class') . '" role="img" aria-label="' . $get('alt') . '" style="display:inline-block;flex:none;background-image:var(' . $ids[$src[1]] . ');background-position:center;background-size:contain;background-repeat:no-repeat;'
                . $size . $get('style') . '"></i>';
        }, $html);
        // übrige Vorkommen (CSS-Hintergründe) auf die Variable umstellen
        $html = preg_replace_callback('/url\(\s*["\']?(data:image\/[a-z+]+;base64,[A-Za-z0-9+\/=]+)["\']?\s*\)/', function ($t) use ($ids) {
            return isset($ids[$t[1]]) ? 'var(' . $ids[$t[1]] . ')' : $t[0];
        }, $html);
        return '<style>#wpro,.wp{' . $vars . '}</style>' . $html;
    }

    private function Contrast(string $html, bool $dark): string
    {
        if ($dark) {
            return $html;
        }
        // Textfarben für hellen Hintergrund abdunkeln (Kontrast)
        $map = ['#ffb36b' => '#b45309', '#5fb0ff' => '#1f6fd1', '#ff8a5c' => '#c2410c', '#ff9b7a' => '#c2410c', '#6fdc8c' => '#15803d', '#ff8a8a' => '#b91c1c',
            '#3fb950' => '#15803d', '#8bc34a' => '#4d7c0f', '#ffc107' => '#a16207', '#fb8c00' => '#c2410c', '#e53935' => '#b91c1c'];
        return preg_replace_callback('/(?<![-\w])color:(#[0-9a-f]{6})/i', function ($m) use ($map) {
            return 'color:' . ($map[strtolower($m[1])] ?? $m[1]);
        }, $html);
    }

    private function Duration(int $min): string
    {
        if ($min < 120) {
            return $min . ' min';
        }
        if ($min < 48 * 60) {
            return intdiv($min, 60) . ' h';
        }
        return intdiv($min, 1440) . ' Tagen';
    }

    /** Stundenwerte je Datum aus Open-Meteo (für die Stundentabelle) */
    private function HoursByDay(?array $om): array
    {
        if (!$this->Feat('F_HourlyTable') || !isset($om['hourly']['time'])) {
            return [];
        }
        $h = $om['hourly'];
        $ll = $this->GetLatLon() ?? [50.0, 10.0];
        $now = strtotime(date('Y-m-d H:00'));
        $out = [];
        $sun = [];
        foreach ($h['time'] as $i => $t) {
            $ts = strtotime($t);
            if ($ts < $now) {
                continue;
            }
            $dk = date('Y-m-d', $ts);
            if (!isset($sun[$dk])) {
                $si = date_sun_info(strtotime($dk . ' 12:00'), $ll[0], $ll[1]);
                $sun[$dk] = [is_int($si['sunrise']) ? $si['sunrise'] : 0, is_int($si['sunset']) ? $si['sunset'] : 0];
            }
            $out[$dk][] = [
                'ts' => $ts, 'code' => (int) ($h['weather_code'][$i] ?? 3), 'day' => $ts + 1800 >= $sun[$dk][0] && $ts + 1800 <= $sun[$dk][1],
                't' => $h['temperature_2m'][$i] ?? null, 'f' => $h['apparent_temperature'][$i] ?? null,
                'r' => (float) ($h['precipitation'][$i] ?? 0), 'p' => $h['precipitation_probability'][$i] ?? null,
                'w' => $h['wind_speed_10m'][$i] ?? null, 'g' => $h['wind_gusts_10m'][$i] ?? null, 'uv' => $h['uv_index'][$i] ?? null,
            ];
        }
        return $out;
    }

    private function HourScale(): float
    {
        return ['normal' => 1.0, 'large' => 1.2, 'xlarge' => 1.45][$this->ReadPropertyString('HourSize')] ?? 1.35;
    }

    private function SelectedHourDay(array $hours): string
    {
        if (count($hours) == 0) {
            return '';
        }
        $d = $this->ReadAttributeString('HourDay');
        return isset($hours[$d]) ? $d : (string) array_key_first($hours);
    }

    /** Stundentabelle mit Wetterbildern für einen Tag; gleiche Bilder werden nur einmal eingebettet */
    private function HourlyTable(array $hrs, string $date): string
    {
        $stepH = max(1, min(3, $this->ReadPropertyInteger('HourStep')));
        $k = $this->HourScale();
        $px = function ($v) use ($k) {
            return round($v * $k) . 'px';
        };
        $ts0 = strtotime($date);
        $last = end($hrs);
        $title = $date == date('Y-m-d') ? (($last && date('Y-m-d', $last['ts']) != $date) ? 'Heute &amp; Morgen' : 'Heute') : ($date == date('Y-m-d', strtotime('tomorrow')) ? 'Morgen' : $this->WeekdayDe($ts0) . ' ' . date('d.m.', $ts0));
        $css = '';
        $known = [];
        $cells = '';
        foreach ($hrs as $i => $h) {
            if ((int) date('G', $h['ts']) % $stepH != 0 && $i != 0) {
                continue;
            }
            $img = $this->Icon($h['code'], $h['day'], 40);
            if (preg_match('/<img[^>]*src="([^"]+)"/', $img, $m)) {
                $key = 'k' . substr(md5($m[1]), 0, 8);
                if (!isset($known[$key])) {
                    $known[$key] = true;
                    $css .= '.wp .wh.' . $key . '{background-image:url(' . $m[1] . ')}';
                }
                $img = '<i class="wh ' . $key . '" role="img" aria-label="' . htmlspecialchars($this->CodeText($h['code'])) . '"></i>';
            }
            $rain = $h['r'] >= 0.05 ? $this->Fmt($h['r'], 1) . ' mm' : '–';
            $cells .= '<div class="hc' . ($h['day'] ? '' : ' nt') . '" title="' . htmlspecialchars($this->CodeText($h['code'])) . ($h['f'] !== null ? ' · gefühlt ' . $this->Fmt($h['f'], 0) . '°' : '') . '">'
                . '<span class="mut" style="font-size:' . $px(12) . ';font-weight:600">' . ($i == 0 && $date == date('Y-m-d') ? 'Jetzt' : (date('Y-m-d', $h['ts']) != $date && date('G', $h['ts']) < $stepH ? $this->WeekdayDe($h['ts']) . ' ' : '') . date('H', $h['ts']) . ' Uhr') . '</span>' . $img
                . '<b style="font-size:' . $px(16) . '">' . $this->Fmt($h['t'], 0) . '°</b>'
                . '<span style="font-size:' . $px(12) . ';color:#5fb0ff;font-weight:600">' . ($h['p'] !== null ? (int) $h['p'] . ' %' : '') . '</span>'
                . '<span style="font-size:' . $px(11) . ';color:#5fb0ff">' . $rain . '</span>'
                . '<span class="mut" style="font-size:' . $px(11) . ';white-space:nowrap" title="Wind / Böen">' . $this->Fmt($h['w'], 0) . '/' . $this->Fmt($h['g'], 0) . '<small style="font-size:.85em"> km/h</small></span></div>';
        }
        return '<style>.wp .hs{display:flex;gap:6px;overflow-x:auto;padding-bottom:4px;scrollbar-width:thin}.wp .hc{flex:1 0 ' . $px(64) . ';background:var(--wp-card2);border-radius:' . $px(10) . ';padding:' . $px(9) . ' 4px;display:flex;flex-direction:column;align-items:center;gap:' . $px(4) . ';text-align:center}'
            . '.wp .hc.nt{background:linear-gradient(180deg,rgba(47,127,216,.10),transparent),var(--wp-card2)}.wp .wh{display:block;width:clamp(' . $px(46) . ',60%,' . $px(84) . ');aspect-ratio:1/1;background:center/contain no-repeat}' . $css . '</style>'
            . '<div class="card"><div class="hd"><span class="lbl" style="font-size:' . $px(11) . '">Stunden · ' . $title . '</span><span class="mut" style="font-size:' . $px(11) . '">Tag oben antippen zum Wechseln · unten Wind/Böen</span></div>'
            . '<div class="hs">' . $cells . '</div></div>';
    }

    /**
     * Meteogramm: Temperatur (Linie), Niederschlag (Balken), Wind und Böen (Linien).
     * Die Grafik dehnt sich auf die Kachelbreite, die Beschriftung ist HTML mit fester Schriftgröße,
     * damit sie auf breiten Kacheln nicht mitwächst.
     */
    private function HourlyChart(array $pts): string
    {
        $k = $this->HourScale();
        $n = count($pts);
        $W = 1000;
        $H = 230;
        $P = 8;
        $x = function ($i) use ($n, $W, $P) {
            return round($P + $i * ($W - 2 * $P) / ($n - 1), 2);
        };
        $pct = function ($v, $max) {
            return round($v / $max * 100, 3) . '%';
        };
        $bw = ($W - 2 * $P) / ($n - 1);
        $tv = array_filter(array_column($pts, 't'), function ($a) {
            return $a !== null;
        });
        $tmin = floor(min($tv)) - 1;
        $tmax = ceil(max($tv)) + 1;
        if ($tmax - $tmin < 6) {
            $tmax += 3;
            $tmin -= 3;
        }
        // Bereiche (SVG-Einheiten): Temperatur 14–100, Regen 112–160, Wind 172–222
        $yT = function ($t) use ($tmin, $tmax) {
            return round(100 - ($t - $tmin) / ($tmax - $tmin) * 86, 2);
        };
        $rmax = max(2.0, max(array_column($pts, 'r')));
        $wv = array_merge(array_filter(array_column($pts, 'g'), 'is_numeric'), array_filter(array_column($pts, 'w'), 'is_numeric'), [30]);
        $wmax = ceil(max($wv) / 10) * 10;
        $yW = function ($w) use ($wmax) {
            return round(222 - $w / $wmax * 50, 2);
        };
        $svg = '';
        $lab = '';   // Beschriftung in der Grafik
        $axis = '';  // linke Achse
        $top = '';   // Tageszeile
        $bot = '';   // Stundenzeile
        $span = function ($xx, $y, $cls, $txt, $tr = '-50%,-50%') use ($pct, $W, $H) {
            return '<span class="' . $cls . '" style="left:' . $pct($xx, $W) . ';top:' . $pct($y, $H) . ';transform:translate(' . $tr . ')">' . $txt . '</span>';
        };
        // Nacht
        $start = null;
        foreach ($pts as $i => $p) {
            if ($p['night'] && $start === null) {
                $start = $i;
            }
            if ((!$p['night'] || $i == $n - 1) && $start !== null) {
                $end = $p['night'] ? $i : $i - 1;
                $x0 = max(0, $x($start) - $bw / 2);
                $x1 = min($W, $x($end) + $bw / 2);
                $svg .= '<rect x="' . $x0 . '" y="0" width="' . round($x1 - $x0, 2) . '" height="' . $H . '" class="nt"/>';
                $start = null;
            }
        }
        // Raster und Achse
        $step = $tmax - $tmin > 16 ? 5 : 2;
        for ($t = ceil($tmin / $step) * $step; $t <= $tmax; $t += $step) {
            $svg .= '<line x1="0" x2="' . $W . '" y1="' . $yT($t) . '" y2="' . $yT($t) . '" class="gl"/>';
            $axis .= '<span style="top:' . $pct($yT($t), $H) . '">' . $t . '°</span>';
        }
        if ($tmin < 0 && $tmax > 0) {
            $svg .= '<line x1="0" x2="' . $W . '" y1="' . $yT(0) . '" y2="' . $yT(0) . '" stroke="#5fb0ff" stroke-width="1" stroke-dasharray="4 3" opacity=".7" vector-effect="non-scaling-stroke"/>';
        }
        $axis .= '<span style="top:' . $pct(136, $H) . '">mm</span><span style="top:' . $pct($yW($wmax), $H) . '">' . $wmax . '</span><span style="top:' . $pct(212, $H) . '">km/h</span>';
        $svg .= '<line x1="0" x2="' . $W . '" y1="160" y2="160" class="gl"/><line x1="0" x2="' . $W . '" y1="222" y2="222" class="gl"/>';
        $hStep = $n > 121 ? 12 : ($n > 73 ? 6 : 3);
        foreach ($pts as $i => $p) {
            $hr = (int) date('G', $p['ts']);
            if ($hr == 0 && $i > 0) {
                $svg .= '<line x1="' . $x($i) . '" x2="' . $x($i) . '" y1="0" y2="' . $H . '" class="dl"/>';
            }
            if ($hr == 0 || ($i == 0 && $hr < 18)) {
                $lbl = $i == 0 ? 'Heute' : (date('Y-m-d', $p['ts']) == date('Y-m-d', strtotime('tomorrow')) ? 'Morgen' : $this->WeekdayDe($p['ts']) . ' ' . date('d.m.', $p['ts']));
                $top .= '<span style="left:' . $pct($x($i), $W) . '">' . $lbl . '</span>';
            }
            if ($hr % $hStep == 0) {
                $bot .= '<span class="' . ($hr % ($hStep * 2) != 0 ? 'odd' : '') . '" style="left:' . $pct($x($i), $W) . '">' . sprintf('%02d', $hr) . '</span>';
            }
        }
        // Regenbalken (Deckkraft = Wahrscheinlichkeit)
        foreach ($pts as $i => $p) {
            if ($p['r'] >= 0.05) {
                $hgt = max(1.5, round($p['r'] / $rmax * 46, 2));
                $op = $p['p'] !== null ? max(.35, min(1, $p['p'] / 100)) : 1;
                $svg .= '<rect x="' . round($x($i) - $bw * .4, 2) . '" y="' . (160 - $hgt) . '" width="' . round($bw * .8, 2) . '" height="' . $hgt . '" fill="#3b8ee8" opacity="' . round($op, 2) . '"><title>'
                    . date('H:i', $p['ts']) . ' · ' . $this->Fmt($p['r'], 1) . ' mm' . ($p['p'] !== null ? ' · ' . (int) $p['p'] . ' %' : '') . '</title></rect>';
            }
        }
        // größter Regenwert je Tag beschriften
        $rDay = [];
        foreach ($pts as $i => $p) {
            $dk = date('Y-m-d', $p['ts']);
            if ($p['r'] >= 0.3 && (!isset($rDay[$dk]) || $p['r'] > $pts[$rDay[$dk]]['r'])) {
                $rDay[$dk] = $i;
            }
        }
        foreach ($rDay as $i) {
            $hgt = max(1.5, $pts[$i]['r'] / $rmax * 46);
            $lab .= $span($x($i), 160 - $hgt - 2, 'rv', $this->Fmt($pts[$i]['r'], 1), '-50%,-100%');
        }
        // Wind und Böen
        $wl = $gl = '';
        foreach ($pts as $i => $p) {
            if ($p['w'] !== null) {
                $wl .= ($wl === '' ? 'M' : 'L') . $x($i) . ' ' . $yW((float) $p['w']);
            }
            if ($p['g'] !== null) {
                $gl .= ($gl === '' ? 'M' : 'L') . $x($i) . ' ' . $yW((float) $p['g']);
            }
        }
        $svg .= '<path d="' . $gl . '" fill="none" stroke="#9fb0c2" stroke-width="1.5" stroke-dasharray="4 3" vector-effect="non-scaling-stroke"/><path d="' . $wl . '" fill="none" stroke="#2bb3a3" stroke-width="2" vector-effect="non-scaling-stroke"/>';
        // Temperatur mit Fläche
        $line = '';
        $first = $last = null;
        foreach ($pts as $i => $p) {
            if ($p['t'] === null) {
                continue;
            }
            $line .= ($line === '' ? 'M' : 'L') . $x($i) . ' ' . $yT((float) $p['t']);
            $first = $first ?? $i;
            $last = $i;
        }
        $svg .= '<defs><linearGradient id="wptg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff9b6b" stop-opacity=".35"/><stop offset="1" stop-color="#ff9b6b" stop-opacity="0"/></linearGradient></defs>'
            . '<path d="' . $line . 'L' . $x($last) . ' 100L' . $x($first) . ' 100Z" fill="url(#wptg)"/><path d="' . $line . '" fill="none" stroke="#ff9b6b" stroke-width="2.5" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>';
        // Tageshöchst- und Tiefstwerte beschriften
        $ext = [];
        foreach ($pts as $i => $p) {
            if ($p['t'] === null) {
                continue;
            }
            $dk = date('Y-m-d', $p['ts']);
            if (!isset($ext[$dk][0]) || $p['t'] > $pts[$ext[$dk][0]]['t']) {
                $ext[$dk][0] = $i;
            }
            if (!isset($ext[$dk][1]) || $p['t'] < $pts[$ext[$dk][1]]['t']) {
                $ext[$dk][1] = $i;
            }
        }
        foreach ($ext as $dk => $e) {
            foreach ([0, 1] as $j) {
                $i = $e[$j];
                // Randwerte eines angeschnittenen Tages nur, wenn sie echte Extremwerte sind
                if (($i <= 1 || $i >= $n - 2) && count(array_filter($pts, function ($p) use ($dk) {
                    return date('Y-m-d', $p['ts']) == $dk;
                })) < 12) {
                    continue;
                }
                $y = $yT((float) $pts[$i]['t']);
                $lab .= $span($x($i), $y, 'dot', '') . $span($x($i), $j == 0 ? $y - 5 : $y + 5, 'tv', $this->Fmt($pts[$i]['t'], 0) . '°', $j == 0 ? '-50%,-100%' : '-50%,0');
            }
        }
        $sumR = array_sum(array_column($pts, 'r'));
        $legend = '<span style="display:flex;gap:10px;flex-wrap:wrap;font-size:11px" class="mut"><span><i style="display:inline-block;width:12px;height:3px;background:#ff9b6b;vertical-align:middle;border-radius:2px"></i> Temperatur</span>'
            . '<span><i style="display:inline-block;width:8px;height:10px;background:#3b8ee8;vertical-align:middle;border-radius:2px"></i> Regen (' . $this->Fmt($sumR, 1) . ' mm)</span>'
            . '<span><i style="display:inline-block;width:12px;height:3px;background:#2bb3a3;vertical-align:middle"></i> Wind</span><span><i style="display:inline-block;width:12px;border-top:2px dashed #9fb0c2;vertical-align:middle"></i> Böen</span></span>';
        $fs = function ($v) use ($k) {
            return round($v * $k) . 'px';
        };
        $css = '<style>.wp .cxw{display:grid;grid-template-columns:' . $fs(36) . ' 1fr;row-gap:4px}.wp .cxw .ax,.wp .cxw .pl,.wp .cxw .tr,.wp .cxw .br{position:relative}'
            . '.wp .cxw .pl{height:' . $fs(220) . '}.wp .cxw svg{position:absolute;inset:0;width:100%;height:100%;display:block}'
            . '.wp .cxw .ax span{position:absolute;right:6px;transform:translateY(-50%);font-size:' . $fs(11) . ';color:var(--wp-mut);white-space:nowrap}'
            . '.wp .cxw .tr{height:' . $fs(18) . '}.wp .cxw .tr span{position:absolute;top:0;padding-left:5px;font-size:' . $fs(12) . ';font-weight:600;white-space:nowrap}'
            . '.wp .cxw .br{height:' . $fs(14) . '}.wp .cxw .br span{position:absolute;top:0;transform:translateX(-50%);font-size:' . $fs(11) . ';color:var(--wp-mut)}'
            . '.wp .cxw .pl>span{position:absolute;white-space:nowrap;line-height:1}.wp .cxw .tv{font-size:' . $fs(12) . ';font-weight:700}.wp .cxw .rv{font-size:' . $fs(10) . ';color:#5fb0ff}'
            . '.wp .cxw .dot{width:6px;height:6px;border-radius:50%;background:#ff9b6b}'
            . '.wp .cxw .gl{stroke:var(--wp-line);stroke-width:1;vector-effect:non-scaling-stroke}.wp .cxw .dl{stroke:var(--wp-mut);stroke-width:1;opacity:.45;vector-effect:non-scaling-stroke}.wp .cxw .nt{fill:var(--wp-text);opacity:.045}'
            . '@media (max-width:700px){.wp .cxw .br .odd{display:none}.wp .cxw .rv{display:none}}</style>';
        return '<div class="card"><div class="hd"><span class="lbl">Stundenprognose · ' . (($n - 1) % 24 == 0 && $n > 49 ? (($n - 1) / 24) . ' Tage' : ($n - 1) . ' h') . '</span>' . $legend . '<span class="src">Open-Meteo</span></div>'
            . $css . '<div class="cxw" role="img" aria-label="Stundenprognose"><div></div><div class="tr">' . $top . '</div>'
            . '<div class="ax">' . $axis . '</div><div class="pl"><svg viewBox="0 0 ' . $W . ' ' . $H . '" preserveAspectRatio="none">' . $svg . '</svg>' . $lab . '</div>'
            . '<div></div><div class="br">' . $bot . '</div></div></div>';
    }

    // ------------------------------------------------------------------ v2.0: DWD-Radarkarte

    /**
     * Radarkarte mit den Bildern des DWD-Kartendienstes (Ebene Niederschlagsradar) über einer Straßenkarte.
     * Die Bilder lädt der Browser direkt; die Animation läuft per CSS ohne Skript.
     */
    private function RadarDwdCard(array $v): string
    {
        $ll = $this->GetLatLon() ?? [51.16, 10.45];
        [$lat, $lon] = $ll;
        $zoomSel = $this->ReadAttributeInteger('RadarZoom');
        if ($zoomSel < 0 || $zoomSel > 2) {
            $zoomSel = (int) $this->ReadPropertyInteger('RadarZoomDefault');
        }
        $VW = 1000;
        $VH = 625;
        $R = 6378137.0;
        $mx = function ($lo) use ($R) {
            return $R * deg2rad($lo);
        };
        $my = function ($la) use ($R) {
            return $R * log(tan(M_PI / 4 + deg2rad($la) / 2));
        };
        $scale = 1 / cos(deg2rad($lat));                 // Mercator-Verzerrung
        $kmWide = [0 => 60, 1 => 220, 2 => 950][$zoomSel];
        if ($zoomSel == 2) {
            $cx = $mx(10.45);
            $cy = $my(51.2);
            $scale = 1 / cos(deg2rad(51.2));
        } else {
            $cx = $mx($lon);
            $cy = $my($lat);
        }
        $res = $kmWide * 1000 * $scale / $VW;            // Meter (Mercator) je Pixel
        $bbox = [$cx - $VW / 2 * $res, $cy - $VH / 2 * $res, $cx + $VW / 2 * $res, $cy + $VH / 2 * $res];
        $px = function ($x, $y) use ($bbox, $res, $VH) {
            return [round(($x - $bbox[0]) / $res, 1), round($VH - ($y - $bbox[1]) / $res, 1)];
        };
        [$hx, $hy] = $px($mx($lon), $my($lat));

        // Grundkarte: basemap.de (BKG, als ein Bild per WMS), CARTO, OpenStreetMap oder eigener Kachelserver
        $dark = !$this->lightTheme;
        $src = $this->ReadPropertyString('MapSource');
        $bb = implode(',', array_map(function ($b) {
            return round($b);
        }, $bbox));
        $baseFilter = $dark;
        $attrib = '© GeoBasis-DE / BKG (basemap.de)';
        $tpl = '';
        if ($src == 'carto') {
            $tpl = 'https://{s}.basemaps.cartocdn.com/' . ($dark ? 'dark_all' : 'light_all') . '/{z}/{x}/{y}.png';
            $baseFilter = false;
            $attrib = '© OpenStreetMap-Mitwirkende, © CARTO';
        } elseif ($src == 'osm') {
            $tpl = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
            $attrib = '© OpenStreetMap-Mitwirkende';
        } elseif ($src == 'custom') {
            $tpl = trim($this->ReadPropertyString('MapTileURL'));
            $attrib = 'eigene Karte';
        }
        $z = (int) max(3, min(16, round(log(2 * M_PI * $R / 256 / $res, 2))));
        $tres = 2 * M_PI * $R / 256 / (2 ** $z);
        $tsz = round(256 * $tres / $res, 2);
        $tx0 = (int) floor(($bbox[0] + M_PI * $R) / (2 * M_PI * $R) * 2 ** $z);
        $tx1 = (int) floor(($bbox[2] + M_PI * $R) / (2 * M_PI * $R) * 2 ** $z);
        $ty0 = (int) floor((M_PI * $R - $bbox[3]) / (2 * M_PI * $R) * 2 ** $z);
        $ty1 = (int) floor((M_PI * $R - $bbox[1]) / (2 * M_PI * $R) * 2 ** $z);
        $tiles = '';
        if ($tpl === '') {
            // basemap.de als WMS-Bild; fällt die graue Ebene aus, wird die farbige genommen
            $layer = $src == 'basemapde_farbe' ? 'de_basemapde_web_raster_farbe' : 'de_basemapde_web_raster_grau';
            $wmsBase = 'https://sgx.geodatenzentrum.de/wms_basemapde?SERVICE=WMS&amp;VERSION=1.3.0&amp;REQUEST=GetMap&amp;STYLES=&amp;FORMAT=image/png&amp;CRS=EPSG:3857&amp;BBOX=' . $bb
                . '&amp;WIDTH=' . $VW . '&amp;HEIGHT=' . $VH . '&amp;LAYERS=';
            $tiles = '<image href="' . $wmsBase . $layer . '" data-alt="' . $wmsBase . 'de_basemapde_web_raster_farbe" onerror="if(!this.dataset.r){this.dataset.r=1;this.setAttribute(\'href\',this.dataset.alt);}" x="0" y="0" width="' . $VW . '" height="' . $VH . '" preserveAspectRatio="none"/>';
            $tx1 = $tx0 - 1; // keine Kacheln
        }
        for ($tx = $tx0; $tx <= $tx1; $tx++) {
            for ($ty = $ty0; $ty <= $ty1; $ty++) {
                $x = ($tx * $tres * 256 - M_PI * $R - $bbox[0]) / $res;
                $y = ($bbox[3] - (M_PI * $R - $ty * $tres * 256)) / $res;
                $url = str_replace(['{z}', '{x}', '{y}', '{s}'], [$z, $tx, $ty, 'abc'[($tx + $ty) % 3]], $tpl);
                $tiles .= '<image href="' . htmlspecialchars($url) . '" x="' . round($x, 1) . '" y="' . round($y, 1) . '" width="' . ($tsz + .6) . '" height="' . ($tsz + .6) . '" preserveAspectRatio="none"/>';
            }
        }

        // Bildfolge: letzte 2 h (Radar, alle 10 min), Radar-Prognose bis +2 h (alle 15 min), danach Modell-Prognose stündlich
        $last = intdiv(time(), 300) * 300 - 600;
        $fcH = max(0, min(5, $this->ReadPropertyInteger('RadarForecastHours')));
        $wms = 'https://maps.dwd.de/geoserver/dwd/wms?service=WMS&amp;version=1.3.0&amp;request=GetMap&amp;layers=dwd:Niederschlagsradar&amp;styles=&amp;format=image/png&amp;transparent=true'
            . '&amp;crs=EPSG:3857&amp;bbox=' . implode(',', array_map(function ($b) {
                return round($b);
            }, $bbox)) . '&amp;width=' . $VW . '&amp;height=' . $VH . '&amp;time=';
        $list = [];
        for ($i = 12; $i >= 0; $i--) {
            $list[] = ['ts' => $last - $i * 600, 'k' => 'past'];
        }
        for ($m = 15; $m <= min(120, $fcH * 60); $m += 15) {
            $list[] = ['ts' => $last + $m * 60, 'k' => 'radar'];
        }
        $mg = json_decode($this->GetBuffer('ModelGrid'), true);
        if ($fcH > 2 && is_array($mg) && ($mg['zoom'] ?? -1) == $zoomSel) {
            for ($h = 3; $h <= $fcH; $h++) {
                $t = intdiv(time() + $h * 3600, 3600) * 3600;
                $idx = array_search(date('Y-m-d\TH:00', $t), $mg['times']);
                if ($idx !== false) {
                    $list[] = ['ts' => $t, 'k' => 'model', 'idx' => (int) $idx];
                }
            }
        }
        $n = count($list);
        $step = 0.7;
        $holdIdx = 12; // „zuletzt“ gemessen
        $total = $n * $step + 1.6 + 1.6;
        $kf = '';
        $labels = '';
        $frames = '';
        $ticks = '';
        $t0 = 0.0;
        $tc = ['past' => ['#2f4a66', '#2f7fd8'], 'radar' => ['rgba(246,195,67,.28)', '#f6c343'], 'model' => ['rgba(240,140,46,.28)', '#f08c2e']];
        foreach ($list as $i => $f) {
            $ts = $f['ts'];
            $dur = $step + ($i == $holdIdx || $i == $n - 1 ? 1.6 : 0);
            $a = round($t0 / $total * 100, 3);
            $b = round(($t0 + $dur) / $total * 100, 3);
            $kf .= '@keyframes wpdf' . $i . '{0%{opacity:0}' . ($a > 0 ? $a . '%{opacity:0}' . ($a + 0.001) . '%{opacity:1}' : '0%{opacity:1}') . $b . '%{opacity:1}' . ($b < 100 ? ($b + 0.001) . '%{opacity:0}100%{opacity:0}' : '') . '}';
            $an = 'style="opacity:0;animation:wpdf' . $i . ' ' . round($total, 2) . 's linear infinite"';
            if ($f['k'] == 'model') {
                $frames .= '<g ' . $an . '><g filter="url(#wpmb)" opacity=".75">' . $this->ModelGridSvg($mg, $f['idx'], $VW, $VH) . '</g></g>';
                $labels .= '<span class="rtl fm" ' . $an . '>ca. ' . date('H:i', $ts) . ' <small>Modell-Prognose</small></span>';
            } else {
                $iso = gmdate('Y-m-d\TH:i:s\Z', $ts);
                $alt = gmdate('Y-m-d\TH:i:s\Z', $ts - 300);
                // Fehlt ein Bild noch, wird das 5 min ältere genommen
                $frames .= '<g ' . $an . '><image href="' . $wms . $iso . '" data-alt="' . $wms . $alt . '" onerror="if(!this.dataset.r){this.dataset.r=1;this.setAttribute(\'href\',this.dataset.alt);}" x="0" y="0" width="' . $VW . '" height="' . $VH . '" preserveAspectRatio="none"/></g>';
                $labels .= '<span class="rtl' . ($f['k'] == 'radar' ? ' fr' : '') . '" ' . $an . '>' . date('H:i', $ts)
                    . ($i == $holdIdx ? ' <small>zuletzt gemessen</small>' : ($f['k'] == 'radar' ? ' <small>Radar-Prognose</small>' : '')) . '</span>';
            }
            [$c0, $c1] = $tc[$f['k']];
            $ticks .= '<i class="' . $f['k'] . '" style="animation:wpdt' . $i . ' ' . round($total, 2) . 's linear infinite"></i>';
            $kf .= '@keyframes wpdt' . $i . '{0%{background:' . $c0 . '}' . ($a > 0 ? $a . '%{background:' . $c0 . '}' . ($a + 0.001) . '%{background:' . $c1 . '}' : '0%{background:' . $c1 . '}') . $b . '%{background:' . $c1 . '}' . ($b < 100 ? ($b + 0.001) . '%{background:' . $c0 . '}100%{background:' . $c0 . '}' : '') . '}';
            $t0 += $dur;
        }
        $nRadar = count(array_filter($list, function ($f) {
            return $f['k'] == 'radar';
        }));
        $nModel = $n - 13 - $nRadar;
        $tlText = '2 h gemessen' . ($nRadar ? ' · ' . ($nRadar * 15 >= 60 ? $this->Fmt($nRadar * 15 / 60, $nRadar * 15 % 60 ? 1 : 0) . ' h' : ($nRadar * 15) . ' min') . ' Radar-Prognose' : '') . ($nModel ? ' · ' . $nModel . ' h Modell-Prognose' : '');
        $tlEnd = $list[$n - 1]['ts'];

        // Ringe und Standort
        $pxkm = $VW / $kmWide;
        $rings = '';
        $rc = $this->lightTheme ? ['#1d2733', '#fff'] : ['#e8eef5', '#0b1118'];
        foreach ($zoomSel == 0 ? [10, 25] : ($zoomSel == 1 ? [25, 50] : []) as $rk) {
            $r = round($rk * $pxkm, 1);
            $rings .= '<circle cx="' . $hx . '" cy="' . $hy . '" r="' . $r . '" fill="none" stroke="' . $rc[0] . '" stroke-opacity=".6" stroke-width="2" stroke-dasharray="8 6" vector-effect="non-scaling-stroke"/>';
            $labels .= '<span class="rrl" style="left:' . round(($hx + $r * .71) / $VW * 100, 2) . '%;top:' . round(($hy - $r * .71) / $VH * 100, 2) . '%;color:' . $rc[0] . ';text-shadow:0 0 3px ' . $rc[1] . ',0 0 3px ' . $rc[1] . '">' . $rk . ' km</span>';
        }
        $svg = '<svg viewBox="0 0 ' . $VW . ' ' . $VH . '" style="width:100%;height:100%;display:block" role="img" aria-label="Regenradar des DWD">'
            . '<rect width="' . $VW . '" height="' . $VH . '" fill="' . ($dark && !$baseFilter ? '#262626' : '#e8e4dc') . '"/><defs><filter id="wpmb" x="-5%" y="-5%" width="110%" height="110%"><feGaussianBlur stdDeviation="' . round($VW / 30) . '"/></filter></defs><g' . ($baseFilter ? ' style="filter:invert(1) hue-rotate(180deg) brightness(.85) contrast(.9)"' : '') . '>' . $tiles . '</g>'
            . $frames . $rings
            . '<circle cx="' . $hx . '" cy="' . $hy . '" r="22" fill="none" stroke="#e53935" stroke-width="2" opacity=".55"/><circle cx="' . $hx . '" cy="' . $hy . '" r="11" fill="#e53935" stroke="#fff" stroke-width="4"/></svg>';

        // Seitenleiste: Regen am Standort
        $nc = $v['nowcast'];
        $series = $v['radar']['series'] ?? [];
        $now = time();
        $spark = '';
        $mxr = 2.0;
        foreach ($series as $p) {
            $mxr = max($mxr, $p[1]);
        }
        foreach ($series as $p) {
            if ($p[0] < $now - 900) {
                continue;
            }
            $h = $p[1] > 0 ? max(3, round($p[1] / $mxr * 54)) : 2;
            $spark .= '<i title="' . date('H:i', $p[0]) . ' · ' . $this->Fmt($p[1], 1) . ' mm/h" style="height:' . $h . 'px;background:' . ($p[0] <= $now ? '#3b5a7a' : '#4fb7ff') . '"></i>';
        }
        $zb = '';
        foreach ([0 => 'Nah', 1 => 'Region', 2 => 'Deutschland'] as $zi => $zl) {
            $zb .= '<button class="' . ($zi == $zoomSel ? 'on' : '') . '" onclick="' . $this->ClickJs('RadarZoom', $zi) . '">' . $zl . '</button>';
        }
        // Legende der DWD-Ebene Niederschlagsradar als HTML (mm/h)
        $lgc = ['#00ffff', '#00cc99', '#009933', '#4db300', '#99cc00', '#cce600', '#ffff00', '#ffc400', '#ff8900', '#ff4500', '#fe0000', '#e5004c', '#cc0098', '#6600cb', '#0000fe'];
        $lgl = ['0,1', '0,2', '0,4', '1', '2', '3', '5', '7,5', '10', '15', '30', '45', '75', '100', '150'];
        $legend = '<div class="rlg">';
        foreach ($lgc as $i => $col) {
            $legend .= '<div><i style="background:' . $col . '"></i><span>' . $lgl[$i] . '</span></div>';
        }
        $legend .= '</div><div class="mut" style="font-size:11px;margin-top:2px">Niederschlag in mm/h (ab Wert)</div>';
        $side = '<div class="rside"><div><span class="lbl">Bei dir</span><div style="font-size:21px;font-weight:700;margin-top:4px;line-height:1.25">' . htmlspecialchars($nc['text']) . '</div></div>'
            . ($spark !== '' ? '<div><div class="row mut" style="font-size:11px"><span>Regen am Standort</span><span>mm/h</span></div><div class="rsp">' . $spark . '</div>'
                . '<div class="row mut" style="font-size:11px"><span>jetzt</span><span>+1 h</span><span>+2 h</span></div></div>' : '')
            . '<div><span class="lbl">Ausschnitt</span><div style="display:flex;gap:6px;margin-top:6px;flex-wrap:wrap">' . $zb . '</div></div>'
            . '<div><span class="lbl">Legende</span>' . $legend . '</div></div>';

        $css = '<style>' . $kf . '.wp .rgrid{display:grid;grid-template-columns:minmax(0,1.45fr) minmax(240px,1fr);gap:18px}'
            . '.wp .rmap{position:relative;border-radius:12px;overflow:hidden;aspect-ratio:16/10;background:#e8e4dc}'
            . '.wp .rtl{position:absolute;top:10px;left:10px;background:rgba(11,17,24,.78);color:#fff;border-radius:8px;padding:4px 10px;font-size:16px;font-weight:700}.wp .rtl small{font-size:12px;font-weight:500;opacity:.8}'
            . '.wp .rrl{position:absolute;transform:translate(4px,-50%);font-size:13px;font-weight:700;white-space:nowrap}'
            . '.wp .rside{display:flex;flex-direction:column;gap:16px}.wp .rsp{display:flex;gap:2px;align-items:flex-end;height:56px;margin:4px 0 2px}.wp .rsp i{flex:1;border-radius:2px 2px 0 0}'
            . '.wp .rtk{display:flex;gap:3px}.wp .rtk i{flex:1;height:10px;border-radius:3px;background:#2f4a66}.wp .rtk i.radar{border:1.5px dashed #f6c343}.wp .rtk i.model{border:1.5px dotted #f08c2e}'
            . '.wp .rtl.fr{color:#f6c343}.wp .rtl.fm{color:#f08c2e}'
            . '.wp .rlg{margin-top:8px;display:grid;grid-template-columns:repeat(15,minmax(0,1fr));gap:2px}.wp .rlg div{display:flex;flex-direction:column;gap:4px;align-items:center}'
            . '.wp .rlg i{display:block;width:100%;height:18px;border-radius:3px}.wp .rlg span{font-size:12px;font-weight:600;white-space:nowrap}'
            . '@media (max-width:480px){.wp .rlg span{font-size:10px}.wp .rlg div:nth-child(even) span{visibility:hidden}}'
            . '@media (max-width:900px){.wp .rgrid{grid-template-columns:minmax(0,1fr)}}</style>';
        return $css . '<div class="card"><div class="hd"><span class="lbl">Regenradar · DWD</span><span class="src">Niederschlagsradar' . ($fcH > 0 ? ' · 2 h zurück, ' . $fcH . ' h Prognose' : ' · Schleife 2 h') . '</span></div>'
            . '<div class="rgrid"><div style="display:flex;flex-direction:column;gap:8px;min-width:0"><div class="rmap">' . $svg . $labels . '</div>'
            . '<div class="rtk">' . $ticks . '</div><div class="row mut" style="font-size:11px"><span>' . date('H:i', $last - 7200) . '</span><span>' . $tlText . '</span><span>' . date('H:i', $tlEnd) . '</span></div></div>'
            . $side . '</div><div class="mut" style="font-size:10px">Radar © Deutscher Wetterdienst (GeoNutzV) · Karte ' . $attrib . '</div></div>';
    }

    // ------------------------------------------------------------------ v2.0: weitere DWD-Daten

    private const BIO_ZONES = ['A' => 'Schleswig-Holstein, Hamburg, nördl. Niedersachsen, Bremen', 'B' => 'Mecklenburg-Vorpommern',
        'C' => 'Südwestl. Niedersachsen, Nordrhein-Westfalen', 'D' => 'Östl. und südl. Niedersachsen', 'E' => 'Berlin, Brandenburg, nördl. Sachsen-Anhalt',
        'F' => 'Hessen, Rheinland-Pfalz, Saarland', 'G' => 'Südl. Sachsen-Anhalt, Thüringen, Sachsen', 'H' => 'Baden',
        'I' => 'Württemberg, Franken (ohne östl. Oberfranken)', 'J' => 'Niederbayern, Oberpfalz, östl. Oberfranken', 'K' => 'Schwaben, Oberbayern'];

    // grobe Koordinaten der DWD-UV-Messorte (Auswahl des nächsten Orts)
    private const UV_CITIES = ['Berlin' => [52.52, 13.40], 'Hamburg' => [53.55, 9.99], 'München' => [48.14, 11.58], 'Köln' => [50.94, 6.96],
        'Frankfurt' => [50.11, 8.68], 'Stuttgart' => [48.78, 9.18], 'Düsseldorf' => [51.23, 6.78], 'Dortmund' => [51.51, 7.47], 'Essen' => [51.46, 7.01],
        'Leipzig' => [51.34, 12.37], 'Dresden' => [51.05, 13.74], 'Hannover' => [52.37, 9.73], 'Nürnberg' => [49.45, 11.08], 'Bremen' => [53.08, 8.80],
        'Rostock' => [54.09, 12.10], 'Kiel' => [54.32, 10.12], 'Magdeburg' => [52.13, 11.62], 'Erfurt' => [50.98, 11.03], 'Freiburg' => [47.99, 7.85],
        'Saarbrücken' => [49.24, 6.99], 'Konstanz' => [47.66, 9.18], 'Würzburg' => [49.79, 9.95], 'Regensburg' => [49.01, 12.10], 'Kassel' => [51.31, 9.48],
        'Mannheim' => [49.49, 8.47], 'Osnabrück' => [52.28, 8.05], 'Potsdam' => [52.39, 13.06], 'Schwerin' => [53.63, 11.41], 'Mainz' => [50.00, 8.27],
        'Wiesbaden' => [50.08, 8.24], 'Karlsruhe' => [49.01, 8.40], 'Augsburg' => [48.37, 10.90], 'Garmisch' => [47.49, 11.10], 'Zugspitze' => [47.42, 10.99],
        'Norderney' => [53.71, 7.15], 'Sankt Peter-Ording' => [54.31, 8.64], 'Westerland' => [54.91, 8.31], 'Arkona' => [54.68, 13.43],
        'Kahler Asten' => [51.18, 8.49], 'Wernigerode' => [51.84, 10.79], 'Feldberg' => [47.87, 8.00], 'Fichtelberg' => [50.43, 12.95],
        'Großer Arber' => [49.11, 13.13], 'Hohenpeißenberg' => [47.80, 11.01], 'Offenbach' => [50.10, 8.76], 'Lindenberg' => [52.21, 14.12],
        'Chemnitz' => [50.83, 12.92], 'Göttingen' => [51.54, 9.93], 'Trier' => [49.75, 6.64], 'Koblenz' => [50.36, 7.59], 'Bayreuth' => [49.95, 11.58]];

    private function BioZone(): string
    {
        $z = $this->ReadPropertyString('BioZone');
        if ($z !== '' && $z !== 'auto') {
            return $z;
        }
        $r = $this->ReadPropertyInteger('PollenRegion');
        $map = [11 => 'A', 12 => 'A', 20 => 'B', 31 => 'C', 32 => 'D', 41 => 'C', 42 => 'C', 43 => 'C', 50 => 'E', 61 => 'E', 62 => 'G',
            71 => 'G', 72 => 'G', 81 => 'G', 82 => 'G', 91 => 'F', 92 => 'F', 101 => 'F', 102 => 'F', 103 => 'F', 111 => 'H', 112 => 'I', 113 => 'H',
            121 => 'K', 122 => 'J', 123 => 'J', 124 => 'I'];
        return $map[$r] ?? 'F';
    }

    /** Langsame DWD-Daten (Biowetter, UV, Stationsliste, Rückblick); intern zwischengespeichert */
    private function FetchDwdExtras(float $lat, float $lon)
    {
        $base = 'https://opendata.dwd.de/climate_environment/health/alerts/';
        $due = function ($buf, $sec) {
            $j = json_decode($this->GetBuffer($buf), true);
            return !is_array($j) || time() - ($j['_ts'] ?? 0) > $sec;
        };
        if ($this->Feat('F_DwdBio') && $due('DwdBio', 3 * 3600)) {
            $j = $this->HttpGetJson($base . 'biowetter.json');
            if (isset($j['zone'])) {
                $j['_ts'] = time();
                $this->SetBuffer('DwdBio', json_encode($j));
            }
        }
        if ($this->Feat('F_DwdUV') && $due('DwdUV', 3 * 3600)) {
            $j = $this->HttpGetJson($base . 'uvi.json');
            if (isset($j['content'])) {
                $j['_ts'] = time();
                $this->SetBuffer('DwdUV', json_encode($j));
            }
        }
        if ($this->Feat('F_DwdStations')) {
            $src = json_decode($this->GetBuffer('DwdSources'), true);
            // neu suchen nach 24 h oder sobald Umkreis / Anzahl / feste Station geändert wurden
            if (!is_array($src) || time() - ($src['_ts'] ?? 0) > 86400 || ($src['cfg'] ?? '') !== $this->DwdStationCfg() || count($src['list'] ?? []) == 0) {
                $list = $this->DwdCandidates($lat, $lon);
                if (count($list)) {
                    $this->SetBuffer('DwdSources', json_encode(['_ts' => time(), 'cfg' => $this->DwdStationCfg(), 'list' => $list]));
                    $this->SetBuffer('DwdStations', '');
                }
            }
        }
        if ($this->Feat('F_History') && $due('DwdHistory', 6 * 3600)) {
            $out = ['_ts' => time(), 'years' => []];
            foreach ([1, 5, 10] as $y) {
                $d = date('Y-m-d', strtotime('-' . $y . ' years'));
                $j = $this->HttpGetJson('https://api.brightsky.dev/weather?lat=' . $lat . '&lon=' . $lon . '&date=' . $d . 'T00:00&last_date=' . $d . 'T23:59&tz=' . urlencode(date_default_timezone_get()));
                if (!isset($j['weather']) || count($j['weather']) == 0) {
                    continue;
                }
                $t = array_filter(array_column($j['weather'], 'temperature'), 'is_numeric');
                $r = array_filter(array_column($j['weather'], 'precipitation'), 'is_numeric');
                $sun = array_filter(array_column($j['weather'], 'sunshine'), 'is_numeric');
                $g = array_filter(array_column($j['weather'], 'wind_gust_speed'), 'is_numeric');
                $icons = array_count_values(array_filter(array_column($j['weather'], 'icon')));
                arsort($icons);
                $out['years'][$y] = ['date' => $d, 'tmax' => count($t) ? max($t) : null, 'tmin' => count($t) ? min($t) : null,
                    'rain' => count($r) ? round(array_sum($r), 1) : null, 'sun' => count($sun) ? round(array_sum($sun) / 60, 1) : null,
                    'gust' => count($g) ? max($g) : null, 'icon' => (string) array_key_first($icons), 'station' => $j['sources'][0]['station_name'] ?? ''];
            }
            if (count($out['years'])) {
                $this->SetBuffer('DwdHistory', json_encode($out));
            }
        }
    }

    /**
     * Fehlende Werte einer DWD-Station aus einer Nachbarstation ergänzen.
     * Automatisch: Rang = Entfernung + Höhenunterschied (100 m zählen wie 10 km); beim Luftdruck (auf Meereshöhe) zählt nur die Entfernung.
     * Oder fest gewählte Nachbarstation (DwdFillStation).
     */
    private function FillFromNeighbours(array $s, array $all, array $missing, array &$w, callable $get): array
    {
        $fillKm = max(5, min(50, $this->ReadPropertyInteger('DwdFillKm')));
        $fixed = trim($this->ReadPropertyString('DwdFillStation'));
        $lbl = ['relative_humidity' => 'Feuchte', 'pressure_msl' => 'Druck', 'wind_speed_10' => 'Wind', 'wind_gust_speed_10' => 'Böen', 'precipitation_60' => 'Regen'];
        $groups = [['pressure_msl'], ['wind_speed_10', 'wind_gust_speed_10'], ['relative_humidity'], ['precipitation_60']];
        $cand = [];
        foreach ($all as $c) {
            if ((string) $c['id'] === (string) $s['id'] || ($c['lat'] ?? null) === null || ($s['lat'] ?? null) === null) {
                continue;
            }
            $d = $this->Distance((float) $s['lat'], (float) $s['lon'], (float) $c['lat'], (float) $c['lon']);
            $dh = ($s['h'] !== null && $c['h'] !== null) ? abs((float) $c['h'] - (float) $s['h']) : 0;
            $cand[] = $c + ['nd' => $d, 'dh' => $dh];
        }
        $fill = [];
        $tries = 0;
        foreach ($groups as $g) {
            $need = array_values(array_intersect($g, $missing));
            if (count($need) == 0) {
                continue;
            }
            if ($fixed !== '') {
                $list = array_values(array_filter($cand, function ($c) use ($fixed) {
                    return ltrim((string) $c['id'], '0') === ltrim($fixed, '0');
                }));
            } else {
                $press = $g[0] == 'pressure_msl';
                $list = array_values(array_filter($cand, function ($c) use ($fillKm) {
                    return $c['nd'] <= $fillKm;
                }));
                usort($list, function ($a, $b) use ($press) {
                    $ra = $a['nd'] + ($press ? 0 : $a['dh'] / 10);
                    $rb = $b['nd'] + ($press ? 0 : $b['dh'] / 10);
                    return $ra <=> $rb;
                });
            }
            foreach ($list as $c) {
                if ($tries >= 10) {
                    break 2;
                }
                $j = $get((string) $c['id']);
                $tries++;
                $cw = $j['weather'] ?? [];
                $dm = ['relative_humidity' => 'hum', 'pressure_msl' => 'press', 'wind_speed_10' => 'wind', 'wind_gust_speed_10' => 'gust', 'precipitation_60' => 'rain'];
                foreach ($need as $k) {
                    if (($cw[$k] ?? null) === null || isset($cw['fallback_source_ids'][$k])) {
                        $o = $this->Dwd10Min((string) $c['id'], $c['h'] ?? null);
                        foreach ($need as $k2) {
                            if ((($cw[$k2] ?? null) === null || isset($cw['fallback_source_ids'][$k2])) && ($o[$dm[$k2]] ?? null) !== null) {
                                $cw[$k2] = $o[$dm[$k2]];
                                unset($cw['fallback_source_ids'][$k2]);
                            }
                        }
                        break;
                    }
                }
                $got = [];
                foreach ($need as $k) {
                    // nur echte Messwerte dieser Station, keine von Bright Sky selbst ergänzten
                    if (($cw[$k] ?? null) !== null && !isset($cw['fallback_source_ids'][$k])) {
                        $w[$k] = $cw[$k];
                        $got[] = $lbl[$k];
                    }
                }
                if (count($got)) {
                    $name = mb_convert_case(mb_strtolower((string) $c['name']), MB_CASE_TITLE, 'UTF-8');
                    $key = $name . ' · ' . $this->Fmt($c['nd'], 0) . ' km' . ($c['h'] !== null ? ' · ' . (int) $c['h'] . ' m' : '');
                    $fill[$key] = array_merge($fill[$key] ?? [], $got);
                    break;
                }
            }
        }
        return $fill;
    }

    /** Auswahl der DWD-Stationen für das Formular (aus der zuletzt gesuchten Liste) */
    private function DwdStationOptions(string $first): array
    {
        $opt = [['caption' => $first, 'value' => '']];
        $src = json_decode($this->GetBuffer('DwdSources'), true);
        foreach ($src['list'] ?? [] as $c) {
            if (!empty($c['fixed']) && ($c['dist'] ?? null) === null) {
                continue;
            }
            $opt[] = ['caption' => $c['name'] . ' · ' . ($c['dist'] !== null ? $this->Fmt($c['dist'], 0) . ' km' : '?') . ($c['h'] !== null ? ' · ' . (int) $c['h'] . ' m' : '') . ' (' . $c['id'] . ')', 'value' => (string) $c['id']];
        }
        return $opt;
    }

    /** Hinweis, welche Werte von welcher Nachbarstation stammen */
    private function FillNote(array $fill): string
    {
        $parts = [];
        foreach ($fill as $from => $what) {
            if (is_array($what)) {
                $parts[] = implode('/', $what) . ' von ' . htmlspecialchars((string) $from);
            }
        }
        return count($parts) ? '<br>' . implode('<br>', $parts) : '';
    }

    private function DwdStationCfg(): string
    {
        return $this->ReadPropertyInteger('DwdStationRadius') . '|' . $this->ReadPropertyInteger('DwdStationCount') . '|' . trim($this->ReadPropertyString('DwdStationFixed')) . '|' . (int) $this->ReadPropertyBoolean('DwdFill') . '|' . $this->ReadPropertyInteger('DwdFillKm') . '|' . $this->ReadPropertyString('DwdFillStation') . '|v2';
    }

    /** Alle aktiven DWD-Stationen im Umkreis, nach Entfernung: Bright Sky /sources plus Stationsliste des DWD (Open Data) */
    private function DwdCandidates(float $lat, float $lon): array
    {
        $show = max(5, min(150, $this->ReadPropertyInteger('DwdStationRadius')));
        $km = $show + 50; // weiter suchen, damit es Nachbarstationen zum Ergänzen gibt
        $fixed = trim($this->ReadPropertyString('DwdStationFixed'));
        if ($fixed !== '' && ctype_digit($fixed)) {
            $fixed = str_pad($fixed, 5, '0', STR_PAD_LEFT);
        }
        $all = [];
        $j = $this->HttpGetJson('https://api.brightsky.dev/sources?lat=' . $lat . '&lon=' . $lon . '&max_dist=' . ($km * 1000));
        $diag = ['Bright Sky /sources: ' . (isset($j['sources']) ? count($j['sources']) . ' Einträge' : 'keine Antwort')];
        foreach ($j['sources'] ?? [] as $s) {
            $id = $s['dwd_station_id'] ?? null;
            if ($id === null || $id === '') {
                continue;
            }
            $recent = in_array($s['observation_type'] ?? '', ['synop', 'current'])
                || (isset($s['last_record']) && strtotime((string) $s['last_record']) > time() - 3 * 86400);
            if (!$recent || isset($all[$id])) {
                continue;
            }
            $all[$id] = ['id' => (string) $id, 'name' => $s['station_name'] ?? $id, 'dist' => round(($s['distance'] ?? 0) / 1000, 1), 'h' => $s['height'] ?? null,
                'lat' => $s['lat'] ?? null, 'lon' => $s['lon'] ?? null];
        }
        // Stationsliste des DWD (10-Minuten-Werte, aktuell betrieben) – liefert alle Stationen, auch wenn /sources nur wenige nennt
        $txt = $this->HttpGetText('https://opendata.dwd.de/climate_environment/CDC/observations_germany/climate/10_minutes/air_temperature/now/zehn_now_tu_Beschreibung_Stationen.txt');
        if ($txt !== '') {
            if (!mb_check_encoding($txt, 'UTF-8')) {
                $txt = mb_convert_encoding($txt, 'UTF-8', 'ISO-8859-1');
            }
            $minDate = date('Ymd', time() - 60 * 86400);
            foreach (preg_split('/\r?\n/', $txt) as $line) {
                if (!preg_match('/^\s*(\d{5})\s+(\d{8})\s+(\d{8})\s+(-?\d+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s+(.+?)\s{2,}/', $line, $m)) {
                    continue;
                }
                if ($m[3] < $minDate) {
                    continue;
                }
                if (isset($all[$m[1]])) {
                    $all[$m[1]]['lat'] = $all[$m[1]]['lat'] ?? (float) $m[5];
                    $all[$m[1]]['lon'] = $all[$m[1]]['lon'] ?? (float) $m[6];
                    continue;
                }
                $d = $this->Distance($lat, $lon, (float) $m[5], (float) $m[6]);
                if ($d <= $km || $m[1] === $fixed) {
                    $all[$m[1]] = ['id' => $m[1], 'name' => trim($m[7]), 'dist' => round($d, 1), 'h' => (int) $m[4], 'lat' => (float) $m[5], 'lon' => (float) $m[6]];
                }
            }
        }
        $diag[] = 'DWD-Stationsliste: ' . ($txt !== '' ? 'geladen' : 'nicht erreichbar');
        $list = array_values($all);
        usort($list, function ($a, $b) {
            return $a['dist'] <=> $b['dist'];
        });
        $diag[] = count($list) . ' aktive Stationen bis ' . $km . ' km, davon ' . count(array_filter($list, function ($x) use ($show) {
            return $x['dist'] !== null && $x['dist'] <= $show;
        })) . ' im Umkreis von ' . $show . ' km';
        $this->SetBuffer('DwdDiagSearch', json_encode(['ts' => time(), 'lines' => $diag]));
        if ($fixed !== '') {
            $f = array_values(array_filter($list, function ($x) use ($fixed) {
                return $x['id'] === $fixed;
            }));
            $list = array_values(array_filter($list, function ($x) use ($fixed) {
                return $x['id'] !== $fixed;
            }));
            array_unshift($list, ($f[0] ?? ['id' => $fixed, 'name' => 'Station ' . $fixed, 'dist' => null, 'h' => null]) + ['fixed' => true]);
        }
        foreach ($list as &$x) {
            $x['near'] = !empty($x['fixed']) || ($x['dist'] !== null && $x['dist'] <= $show);
        }
        unset($x);
        return array_slice($list, 0, 150);
    }

    private function Distance(float $la1, float $lo1, float $la2, float $lo2): float
    {
        $r = M_PI / 180;
        $a = sin(($la2 - $la1) * $r / 2) ** 2 + cos($la1 * $r) * cos($la2 * $r) * sin(($lo2 - $lo1) * $r / 2) ** 2;
        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    protected function HttpGetText(string $url, int $timeout = 15): string
    {
        if ($this->HostDown($url)) {
            return '';
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_ENCODING => '', CURLOPT_USERAGENT => 'IP-Symcon WetterPro/1.1']);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $this->HostDown($url, $code == 0 ? true : false);
        if ($res === false || $code >= 400) {
            $this->SendDebug('HTTP-Fehler', $code . ' ' . $url, 0);
            return '';
        }
        return (string) $res;
    }

    /** Formular: DWD-Stationen im Umkreis auflisten (Name, Entfernung, Höhe, ID) */
    public function ShowDwdStations(): string
    {
        $ll = $this->GetLatLon();
        if ($ll === null) {
            return 'Kein Standort gesetzt.';
        }
        $list = $this->DwdCandidates($ll[0], $ll[1]);
        $this->SetBuffer('DwdSources', json_encode(['_ts' => time(), 'cfg' => $this->DwdStationCfg(), 'list' => $list]));
        $this->SetBuffer('DwdStations', '');
        if (count($list) == 0) {
            return 'Keine DWD-Station gefunden (Umkreis ' . $this->ReadPropertyInteger('DwdStationRadius') . ' km). Ist dwd.de / brightsky.dev vom Symcon-Server erreichbar?';
        }
        $out = ['DWD-Stationen im Umkreis von ' . $this->ReadPropertyInteger('DwdStationRadius') . ' km (angezeigt werden die ersten ' . $this->ReadPropertyInteger('DwdStationCount') . ' mit aktuellen Messwerten):', ''];
        foreach ($list as $s) {
            if (empty($s['near'])) {
                continue;
            }
            $out[] = str_pad($s['id'], 7) . str_pad(mb_strimwidth($s['name'], 0, 32, '…'), 34 + strlen($s['name']) - mb_strlen($s['name']))
                . ($s['dist'] !== null ? str_pad($this->Fmt($s['dist'], 1) . ' km', 10, ' ', STR_PAD_LEFT) : '          ') . ($s['h'] !== null ? '   ' . $s['h'] . ' m' : '') . (!empty($s['fixed']) ? '   (feste Station)' : '');
        }
        $out[] = '';
        $this->FetchDwdStations();
        $out[] = '';
        $out[] = $this->DiagnoseDwdStations();
        return implode("\n", $out);
    }

    /** Aktuelle Messwerte der DWD-Stationen in der Nähe (alle 10 min) */
    private function FetchDwdStations()
    {
        if (!$this->Feat('F_DwdStations')) {
            return;
        }
        $src = json_decode($this->GetBuffer('DwdSources'), true);
        $cur = json_decode($this->GetBuffer('DwdStations'), true) ?: [];
        if (!isset($src['list']) || time() - ($cur['_ts'] ?? 0) < 600) {
            return;
        }
        $want = max(1, min(5, $this->ReadPropertyInteger('DwdStationCount')));
        $out = ['_ts' => time(), 'list' => []];
        $diag = [];
        $tries = 0;
        $cw = [];
        $get = function (string $id) use (&$cw) {
            if (!array_key_exists($id, $cw)) {
                $cw[$id] = $this->HttpGetJson('https://api.brightsky.dev/current_weather?dwd_station_id=' . urlencode($id) . '&tz=' . urlencode(date_default_timezone_get()));
            }
            return $cw[$id];
        };
        foreach ($src['list'] as $s) {
            if (isset($s['near']) && !$s['near']) {
                continue;
            }
            if (count($out['list']) >= $want) {
                break;
            }
            if ($tries++ >= $want + 12) {
                $diag[] = 'Abbruch nach ' . ($tries - 1) . ' abgefragten Stationen';
                break;
            }
            $j = $get((string) $s['id']);
            $w = $j['weather'] ?? [];
            $how = [];
            if (($w['temperature'] ?? null) !== null) {
                $how[] = 'Bright Sky';
            }
            // Messwerte direkt vom DWD (10-Minuten-Werte): liefert auch Stationen, die Bright Sky nicht aktuell führt
            $o = $this->Dwd10Min((string) $s['id'], $s['h'] ?? null);
            $map = ['temperature' => 'temp', 'relative_humidity' => 'hum', 'pressure_msl' => 'press', 'wind_speed_10' => 'wind', 'wind_gust_speed_10' => 'gust', 'precipitation_60' => 'rain'];
            $add = [];
            foreach ($map as $bk => $ok) {
                if (($w[$bk] ?? null) === null && ($o[$ok] ?? null) !== null) {
                    $w[$bk] = $o[$ok];
                    $add[] = $ok;
                }
            }
            if (count($add)) {
                $how[] = 'DWD 10-min (' . implode(',', $add) . ')';
                if (!isset($w['timestamp']) && isset($o['ts'])) {
                    $w['timestamp'] = date('c', $o['ts']);
                }
            }
            if (($w['temperature'] ?? null) === null) {
                $diag[] = $s['name'] . ' (' . $s['id'] . '): verworfen – weder Bright Sky noch DWD liefern aktuelle Werte';
                $this->SendDebug('DWD-Station', 'keine aktuellen Werte: ' . $s['id'] . ' ' . $s['name'], 0);
                continue;
            }
            $diag[] = $s['name'] . ' (' . $s['id'] . '): ok über ' . implode(' + ', $how);
            // Viele kleine DWD-Stationen messen nur Temperatur und Niederschlag: fehlende Werte aus den nächstgelegenen Stationen ergänzen
            $fill = [];
            $keys = ['relative_humidity', 'pressure_msl', 'wind_speed_10', 'wind_gust_speed_10', 'precipitation_60'];
            $missing = array_filter($keys, function ($k) use ($w) {
                return ($w[$k] ?? null) === null;
            });
            if ($this->ReadPropertyBoolean('DwdFill') && count($missing)) {
                $fill = $this->FillFromNeighbours($s, $src['list'], $missing, $w, $get);
            }
            $out['list'][] = $s + ['fill' => $fill, 'ts' => strtotime($w['timestamp'] ?? 'now'), 'temp' => $w['temperature'] ?? null, 'hum' => $w['relative_humidity'] ?? null,
                'press' => $w['pressure_msl'] ?? null, 'wind' => $w['wind_speed_10'] ?? null, 'gust' => $w['wind_gust_speed_10'] ?? null,
                'rain' => $w['precipitation_60'] ?? null, 'icon' => $w['icon'] ?? null, 'cloud' => $w['cloud_cover'] ?? null];
        }
        $this->SetBuffer('DwdStations', json_encode($out));
        $this->SetBuffer('DwdDiagFetch', json_encode(['ts' => time(), 'want' => $want, 'shown' => count($out['list']), 'lines' => $diag]));
    }

    /** Letzte 10-Minuten-Messwerte einer DWD-Station aus Open Data (Temperatur/Feuchte/Druck, Wind, Böen, Niederschlag) */
    private function Dwd10Min(string $id, $height): array
    {
        if (!class_exists('ZipArchive') || !preg_match('/^\d{5}$/', $id)) {
            return [];
        }
        $cache = json_decode($this->GetBuffer('Dwd10_' . $id), true);
        if (is_array($cache) && time() - ($cache['_ts'] ?? 0) < 600) {
            return $cache;
        }
        $base = 'https://opendata.dwd.de/climate_environment/CDC/observations_germany/climate/10_minutes/';
        $files = ['air_temperature/now/10minutenwerte_TU_' . $id . '_now.zip', 'wind/now/10minutenwerte_wind_' . $id . '_now.zip',
            'extreme_wind/now/10minutenwerte_extrema_wind_' . $id . '_now.zip', 'precipitation/now/10minutenwerte_nieder_' . $id . '_now.zip'];
        $o = ['_ts' => time()];
        $rows = [];
        foreach ($files as $f) {
            $bin = $this->HttpGetText($base . $f, 8);
            if ($bin === '' || substr($bin, 0, 2) !== 'PK') {
                continue;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'wpro');
            file_put_contents($tmp, $bin);
            $zip = new ZipArchive();
            if ($zip->open($tmp) === true) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $n = $zip->getNameIndex($i);
                    if (stripos($n, 'produkt') === 0) {
                        $rows[] = (string) $zip->getFromIndex($i);
                    }
                }
                $zip->close();
            }
            @unlink($tmp);
        }
        $last = function (string $csv, array $cols) {
            $lines = preg_split('/\r?\n/', trim($csv));
            $head = array_map('trim', explode(';', array_shift($lines)));
            $res = [];
            $rain = [];
            for ($i = count($lines) - 1; $i >= 0 && $i >= count($lines) - 12; $i--) {
                $v = array_map('trim', explode(';', $lines[$i]));
                $r = @array_combine($head, array_slice(array_pad($v, count($head), ''), 0, count($head)));
                if (!$r) {
                    continue;
                }
                if (isset($r['RWS_10']) && count($rain) < 6 && (float) $r['RWS_10'] > -999) {
                    $rain[] = (float) $r['RWS_10'];
                }
                foreach ($cols as $c) {
                    if (!isset($res[$c]) && isset($r[$c]) && is_numeric($r[$c]) && (float) $r[$c] > -999) {
                        $res[$c] = (float) $r[$c];
                        $res['_ts_' . $c] = DateTime::createFromFormat('YmdHi', $r['MESS_DATUM'], new DateTimeZone('UTC'));
                    }
                }
            }
            if (count($rain)) {
                $res['RAIN60'] = array_sum($rain);
            }
            return $res;
        };
        foreach ($rows as $csv) {
            $v = $last($csv, ['TT_10', 'RF_10', 'PP_10', 'FF_10', 'FX_10']);
            if (isset($v['TT_10'])) {
                $o['temp'] = $v['TT_10'];
                $o['ts'] = $v['_ts_TT_10'] ? $v['_ts_TT_10']->getTimestamp() : null;
            }
            if (isset($v['RF_10'])) {
                $o['hum'] = $v['RF_10'];
            }
            if (isset($v['PP_10']) && $v['PP_10'] > 500) {
                $h = (float) ($height ?? 0);
                $t = (float) ($v['TT_10'] ?? 10);
                $o['press'] = round($v['PP_10'] * pow(1 - (0.0065 * $h) / ($t + 0.0065 * $h + 273.15), -5.257), 1);
            }
            if (isset($v['FF_10'])) {
                $o['wind'] = round($v['FF_10'] * 3.6, 1);
            }
            if (isset($v['FX_10'])) {
                $o['gust'] = round($v['FX_10'] * 3.6, 1);
            }
            if (isset($v['RAIN60'])) {
                $o['rain'] = round($v['RAIN60'], 1);
            }
        }
        // zu alte Werte (Station ausgefallen) nicht verwenden
        if (isset($o['ts']) && time() - $o['ts'] > 3 * 3600) {
            $o = ['_ts' => time()];
        }
        $this->SetBuffer('Dwd10_' . $id, json_encode($o));
        return $o;
    }

    /** Diagnose: wie viele DWD-Stationen gefunden, abgefragt, verworfen – und warum */
    public function DiagnoseDwdStations(): string
    {
        $a = json_decode($this->GetBuffer('DwdDiagSearch'), true);
        $b = json_decode($this->GetBuffer('DwdDiagFetch'), true);
        $out = ['Einstellung: Anzahl ' . $this->ReadPropertyInteger('DwdStationCount') . ', Umkreis ' . $this->ReadPropertyInteger('DwdStationRadius') . ' km', ''];
        $out[] = 'Suche' . (isset($a['ts']) ? ' (' . date('d.m. H:i', $a['ts']) . ')' : ' – noch nicht gelaufen (Knopf „Stationen im Umkreis anzeigen“)') . ':';
        foreach ($a['lines'] ?? [] as $l) {
            $out[] = '  ' . $l;
        }
        $out[] = '';
        $out[] = 'Abruf der Messwerte' . (isset($b['ts']) ? ' (' . date('d.m. H:i', $b['ts']) . '): ' . $b['shown'] . ' von ' . $b['want'] . ' angezeigt' : ' – noch nicht gelaufen (alle 10 Minuten)') . ':';
        foreach ($b['lines'] ?? [] as $l) {
            $out[] = '  ' . $l;
        }
        return implode("\n", $out);
    }

    private function DwdView(): array
    {
        $v = ['bio' => null, 'uv' => null, 'stations' => [], 'history' => []];
        if ($this->Feat('F_DwdBio')) {
            $j = json_decode($this->GetBuffer('DwdBio'), true);
            $zid = $this->BioZone();
            foreach ($j['zone'] ?? [] as $z) {
                if (($z['id'] ?? '') == $zid) {
                    $v['bio'] = ['name' => $z['name'] ?? (self::BIO_ZONES[$zid] ?? $zid), 'periods' => []];
                    foreach (['today_afternoon', 'tomorrow_morning', 'tomorrow_afternoon', 'dayafter_to_morning', 'dayafter_to_afternoon'] as $k) {
                        if (isset($z[$k])) {
                            $v['bio']['periods'][] = $z[$k];
                        }
                    }
                }
            }
        }
        if ($this->Feat('F_DwdUV')) {
            $j = json_decode($this->GetBuffer('DwdUV'), true);
            $ll = $this->GetLatLon() ?? [51, 10];
            $want = trim($this->ReadPropertyString('UVCity'));
            $best = null;
            $bd = 1e9;
            foreach ($j['content'] ?? [] as $c) {
                $city = (string) ($c['city'] ?? '');
                if ($want !== '') {
                    if (mb_stripos($city, $want) !== false) {
                        $best = $c;
                        break;
                    }
                    continue;
                }
                foreach (self::UV_CITIES as $n => $co) {
                    if (mb_stripos($city, $n) !== false) {
                        $d = ($co[0] - $ll[0]) ** 2 + (($co[1] - $ll[1]) * cos(deg2rad($ll[0]))) ** 2;
                        if ($d < $bd) {
                            $bd = $d;
                            $best = $c;
                        }
                    }
                }
            }
            if ($best !== null) {
                $v['uv'] = ['city' => $best['city'], 'day' => $j['forecast_day'] ?? date('Y-m-d'), 'f' => $best['forecast'] ?? []];
            }
        }
        $s = json_decode($this->GetBuffer('DwdStations'), true);
        $v['stations'] = $s['list'] ?? [];
        $h = json_decode($this->GetBuffer('DwdHistory'), true);
        $v['history'] = $h['years'] ?? [];
        return $v;
    }

    private function DwdCards(array $v): array
    {
        $d = $v['dwd'];
        $c = $v['c'];
        $html = '';
        $out = [];
        // Stationen in der Nähe
        if ($this->Feat('F_DwdStations')) {
            $html .= '<div class="card"><div class="hd"><span class="lbl">DWD-Stationen in der Nähe</span><span class="src">Messwerte</span></div>';
            if (count($d['stations']) == 0) {
                $html .= '<span class="mut" style="font-size:12px">Noch keine Daten (Abruf alle 10 Minuten).</span>';
            }
            $own = $this->ReadStation();
            if ($own['temp'] !== null && empty($own['stale'])) {
                $html .= '<div class="dst own"><span><b>Eigene Station</b></span><b>' . $this->Fmt($own['temp'], 1) . '°</b><span>' . $this->Fmt($own['wind'], 0) . ' km/h</span><span>' . $this->Fmt($own['press'], 0) . ' hPa</span></div>';
            }
            foreach ($d['stations'] as $s) {
                $diff = ($own['temp'] !== null && $s['temp'] !== null && empty($own['stale'])) ? $own['temp'] - $s['temp'] : null;
                $html .= '<div class="dst"><span><b>' . htmlspecialchars((string) $s['name']) . '</b><br><span class="mut" style="font-size:11px">' . (!empty($s['fixed']) ? 'feste Station · ' : '') . ($s['dist'] !== null ? $this->Fmt($s['dist'], 0) . ' km' : '') . ($s['h'] !== null ? ' · ' . (int) $s['h'] . ' m' : '') . ' · ' . date('H:i', (int) $s['ts']) . $this->FillNote($s['fill'] ?? []) . '</span></span>'
                    . '<b>' . $this->Fmt($s['temp'], 1) . '°' . ($diff !== null ? '<br><small style="color:' . (abs($diff) >= 2 ? '#ffb36b' : '#9fb0c2') . '">' . ($diff > 0 ? '+' : '') . $this->Fmt($diff, 1) . ' K</small>' : '') . '</b>'
                    . '<span>' . $this->Fmt($s['wind'], 0) . ' km/h<br><span class="mut" style="font-size:11px">Böen ' . $this->Fmt($s['gust'], 0) . ' km/h</span></span><span>' . $this->Fmt($s['press'], 0) . ' hPa<br><span class="mut" style="font-size:11px">' . ($s['hum'] !== null ? $this->Fmt($s['hum'], 0) . ' % · ' : '') . $this->Fmt($s['rain'], 1) . ' mm/h</span></span></div>';
            }
            $html .= '</div>';
        }
        $out['stations'] = $html;
        $html = '';
        // Biowetter DWD
        if ($this->Feat('F_DwdBio')) {
            $html .= '<div class="card w2"><div class="hd"><span class="lbl">Biowetter · DWD</span><span class="src">' . htmlspecialchars(self::BIO_ZONES[$this->BioZone()] ?? '') . '</span></div>';
            if ($d['bio'] === null || count($d['bio']['periods']) == 0) {
                $html .= '<span class="mut" style="font-size:12px">Noch keine Daten vom DWD.</span>';
            } else {
                // Tabelle: Wirkungen je Zeile, Tageshälften je Spalte
                $per = array_slice($d['bio']['periods'], 0, 3);
                $names = [];
                foreach ($per as $p) {
                    foreach ($p['effect'] ?? [] as $e) {
                        $names[(string) ($e['name'] ?? '')] = true;
                    }
                }
                $html .= '<div class="bio" style="grid-template-columns:minmax(0,1.6fr) repeat(' . count($per) . ',minmax(0,1fr))"><span></span>';
                foreach ($per as $p) {
                    $html .= '<span class="mut" style="font-size:11px;font-weight:600">' . htmlspecialchars(str_replace(['Nachmittag', 'Vormittag'], ['Nachm.', 'Vorm.'], (string) ($p['name'] ?? ''))) . '</span>';
                }
                foreach (array_keys($names) as $nm) {
                    $html .= '<span>' . htmlspecialchars($this->BioShort($nm)) . '</span>';
                    foreach ($per as $p) {
                        $val = '';
                        foreach ($p['effect'] ?? [] as $e) {
                            if (($e['name'] ?? '') == $nm) {
                                $val = (string) ($e['value'] ?? '');
                            }
                        }
                        $lv = mb_strtolower($val);
                        $none = $lv === '' || strpos($lv, 'kein') !== false || $lv == 'gering';
                        $col = $none ? '#3fb950' : (strpos($lv, 'hoch') !== false || strpos($lv, 'stark') !== false ? '#fb8c00' : '#ffc107');
                        $html .= '<b style="color:' . $col . ';font-size:12px">' . htmlspecialchars(str_replace(['Gefährdung', 'Einfluss'], ['', ''], $val) ?: '–') . '</b>';
                    }
                }
                $html .= '</div>';
                $rec = $d['bio']['periods'][0]['recomms'] ?? [];
                if (is_array($rec) && count($rec)) {
                    $r0 = is_array($rec[0]) ? ($rec[0]['value'] ?? ($rec[0]['name'] ?? '')) : $rec[0];
                    $html .= '<div class="mut" style="font-size:12px;border-top:1px solid var(--wp-line);padding-top:6px">' . htmlspecialchars((string) $r0) . '</div>';
                }
            }
            $html .= '</div>';
        }
        $out['bio'] = $html;
        $html = '';
        // UV DWD
        if ($this->Feat('F_DwdUV')) {
            $html .= '<div class="card"><div class="hd"><span class="lbl">UV-Index · DWD</span><span class="src">' . htmlspecialchars($d['uv']['city'] ?? '–') . '</span></div>';
            if ($d['uv'] === null) {
                $html .= '<span class="mut" style="font-size:12px">Noch keine Daten vom DWD (Messort im Formular angeben, falls keiner in der Nähe gefunden wird).</span>';
            } else {
                $base = strtotime($d['uv']['day']);
                $html .= '<div class="kv" style="grid-template-columns:repeat(3,minmax(0,1fr))">';
                foreach (['today' => 0, 'tomorrow' => 1, 'dayafter_to' => 2] as $k => $o) {
                    $u = $d['uv']['f'][$k] ?? null;
                    $col = $u === null ? 'inherit' : ($u <= 2 ? '#3fb950' : ($u <= 5 ? '#ffc107' : ($u <= 7 ? '#fb8c00' : '#e53935')));
                    $html .= '<div><span class="lbl">' . ($o == 0 ? 'Heute' : ($o == 1 ? 'Morgen' : $this->WeekdayDe($base + 2 * 86400))) . '</span><b style="font-size:26px;color:' . $col . '">' . ($u === null ? '–' : (int) $u) . '</b>'
                        . '<span class="mut" style="font-size:11px">' . ($u === null ? '' : ($u <= 2 ? 'niedrig' : ($u <= 5 ? 'mäßig' : ($u <= 7 ? 'hoch' : 'sehr hoch')))) . '</span></div>';
                }
                $html .= '</div><div class="mut" style="font-size:11px">Tageshöchstwert bei wolkenlosem Himmel, ab UV 3 Sonnenschutz.</div>';
            }
            $html .= '</div>';
        }
        $out['uv'] = $html;
        $html = '';
        // Rückblick
        if ($this->Feat('F_History')) {
            $html .= '<div class="card"><div class="hd"><span class="lbl">Heute vor … Jahren</span><span class="src">DWD-Messungen</span></div>';
            if (count($d['history']) == 0) {
                $html .= '<span class="mut" style="font-size:12px">Noch keine Daten vom DWD.</span>';
            }
            $tToday = $v['days'][0]['tmax'] ?? null;
            foreach ($d['history'] as $y => $h) {
                $code = $this->BrightSkyIconToWmo($h['icon'] !== '' ? $h['icon'] : null, (float) ($h['rain'] ?? 0));
                $html .= '<div class="hist">' . $this->Icon($code, true, 34) . '<span><b>vor ' . $y . ' Jahr' . ($y > 1 ? 'en' : '') . '</b><br><span class="mut" style="font-size:11px">' . date('d.m.Y', strtotime($h['date'])) . '</span></span>'
                    . '<span><b>' . $this->Fmt($h['tmax'], 0) . '°</b> <span class="mut">' . $this->Fmt($h['tmin'], 0) . '°</span>'
                    . ($tToday !== null && $h['tmax'] !== null ? '<br><small style="color:' . ($tToday - $h['tmax'] >= 0 ? '#ffb36b' : '#5fb0ff') . '">heute ' . ($tToday - $h['tmax'] >= 0 ? '+' : '') . $this->Fmt($tToday - $h['tmax'], 0) . ' K</small>' : '') . '</span>'
                    . '<span style="font-size:12px;text-align:right">' . $this->Fmt($h['rain'], 1) . ' mm<br><span class="mut">' . ($h['sun'] !== null ? $this->Fmt($h['sun'], 1) . ' h Sonne' : '') . '</span></span></div>';
            }
            $html .= '</div>';
        }
        $out['history'] = $html;
        return $out;
    }

    /** Lange DWD-Bezeichnungen der Biowetter-Wirkungen kürzen */
    private function BioShort(string $n): string
    {
        $n = trim(preg_replace('/^(Wettereinfluss|Einfluss|Wetterbedingte[rn]?|Gefährdung)\s+(auf|für)\s+(das|die|den|der)?\s*/iu', '', $n));
        $map = ['allgemeine Befinden' => 'Befinden', 'allgemeines Befinden' => 'Befinden', 'Allgemeine Befindlichkeit' => 'Befinden',
            'Herz und Kreislauf' => 'Herz/Kreislauf', 'Herz-Kreislauf-System' => 'Herz/Kreislauf', 'Thermische Belastung' => 'Wärmebelastung'];
        foreach ($map as $k => $r) {
            if (mb_strtolower($n) == mb_strtolower($k)) {
                return $r;
            }
        }
        return mb_strtoupper(mb_substr($n, 0, 1)) . mb_substr($n, 1);
    }

    private const DWD_REGIONS = ['brd' => 'Deutschland', 'baw' => 'Baden-Württemberg', 'bay' => 'Bayern', 'bbb' => 'Berlin, Brandenburg', 'hes' => 'Hessen',
        'mvp' => 'Mecklenburg-Vorpommern', 'nib' => 'Niedersachsen, Bremen', 'nrw' => 'Nordrhein-Westfalen', 'rps' => 'Rheinland-Pfalz, Saarland',
        'sac' => 'Sachsen', 'saa' => 'Sachsen-Anhalt', 'shh' => 'Schleswig-Holstein, Hamburg', 'thu' => 'Thüringen'];

    private const DWD_SHORT = ['brd' => 'Deutschland', 'baw' => 'BW', 'bay' => 'Bayern', 'bbb' => 'BE/BB', 'hes' => 'Hessen', 'mvp' => 'MV', 'nib' => 'NI/HB',
        'nrw' => 'NRW', 'rps' => 'RP/SL', 'sac' => 'Sachsen', 'saa' => 'ST', 'shh' => 'SH/HH', 'thu' => 'Thüringen'];

    /** Bundesland-Kürzel der DWD-Bilder: aus dem Formular oder grob aus dem Standort (nächster Bezugspunkt) */
    private function DwdRegion(string $prop = 'DwdImgRegion'): string
    {
        $r = $prop == '__auto' ? 'auto' : $this->ReadPropertyString($prop);
        if ($r !== '' && $r != 'auto' && isset(self::DWD_REGIONS[$r])) {
            return $r;
        }
        $ll = $this->GetLatLon();
        if ($ll === null) {
            return 'brd';
        }
        $pts = ['baw' => [[48.78, 9.18], [48.0, 7.85], [47.75, 9.6], [49.4, 8.7], [49.1, 9.9]], 'bay' => [[48.14, 11.58], [49.45, 11.08], [49.79, 9.95], [48.4, 10.9], [49.0, 12.1], [48.57, 13.43], [50.3, 11.9]],
            'bbb' => [[52.52, 13.4], [52.4, 13.06], [51.76, 14.33], [52.9, 13.8], [53.0, 12.3]], 'hes' => [[50.11, 8.68], [51.31, 9.48], [50.58, 8.67], [50.55, 9.68], [49.87, 8.65], [50.08, 8.24]],
            'mvp' => [[54.09, 12.13], [53.63, 11.4], [53.56, 13.26], [54.3, 13.1]], 'nib' => [[52.37, 9.73], [53.08, 8.8], [53.14, 8.21], [52.27, 8.05], [51.54, 9.93], [52.27, 10.52], [53.25, 10.4]],
            'nrw' => [[51.23, 6.78], [51.51, 7.47], [50.94, 6.96], [51.96, 7.63], [52.02, 8.53], [50.73, 7.1], [51.2, 8.3]], 'rps' => [[50.0, 8.27], [49.75, 6.64], [50.36, 7.6], [49.44, 7.77], [49.24, 6.99], [49.0, 8.1]],
            'sac' => [[51.05, 13.74], [51.34, 12.37], [50.83, 12.92], [51.18, 14.42]], 'saa' => [[52.13, 11.62], [51.48, 11.97], [51.84, 12.24], [52.6, 11.85]],
            'shh' => [[53.55, 9.99], [54.32, 10.12], [54.78, 9.44], [53.87, 10.69]], 'thu' => [[50.98, 11.03], [50.93, 11.59], [50.6, 10.7], [51.35, 10.5]]];
        $best = 'brd';
        $bd = 1e9;
        foreach ($pts as $k => $list) {
            foreach ($list as $p) {
                $d = ($p[0] - $ll[0]) ** 2 + (($p[1] - $ll[1]) * cos(deg2rad($ll[0]))) ** 2;
                if ($d < $bd) {
                    $bd = $d;
                    $best = $k;
                }
            }
        }
        return $best;
    }

    /** Bild vom DWD mit Ersatzbild und Hinweis, falls beides nicht lädt */
    /** Lage der fertigen DWD-Bilder, aus Stadtpositionen eingemessen: Prozent = Polynom in (Länge-10, Breite-50) */
    private const IMG_CAL = [
        'rps' => [[89.2334, 21.6766, 0.9558], [60.1826, 0.6211, -35.8244]],
        'brd' => [[45.404, 10.3655, 0.1396, -0.0087, 0.0051, -0.24], [65.2325, 0.2097, -12.6997, -0.0639, 0.0067, -0.0508]],
    ];

    private function ImgCalPos(string $region): ?array
    {
        $ll = $this->GetLatLon();
        if ($ll === null || !isset(self::IMG_CAL[$region])) {
            return null;
        }
        $x = $ll[1] - 10;
        $y = $ll[0] - 50;
        $f = [1, $x, $y, $x * $x, $y * $y, $x * $y];
        $r = [];
        foreach (self::IMG_CAL[$region] as $c) {
            $v = 0;
            foreach ($c as $i => $k) {
                $v += $k * $f[$i];
            }
            $r[] = $v;
        }
        return ($r[0] > 1 && $r[0] < 99 && $r[1] > 1 && $r[1] < 99) ? $r : null;
    }

    private function DwdImg(string $url, string $alt, string $fallback, string $title, string $mark = '', bool $natural = false, string $region = ''): string
    {
        // Standortpunkt auf dem fertigen Bild: Lage in % aus dem Formular (der DWD veröffentlicht die Kartenausdehnung nicht)
        $mx = $mark !== '' ? $this->ReadPropertyFloat($mark . 'MarkX') : 0;
        $my = $mark !== '' ? $this->ReadPropertyFloat($mark . 'MarkY') : 0;
        if ($mark !== '' && ($mx <= 0 || $my <= 0) && $region !== '' && ($cal = $this->ImgCalPos($region)) !== null) {
            // nichts eingetragen: eingemessene Lage verwenden (bisher für Rheinland-Pfalz/Saarland und Deutschland)
            [$mx, $my] = $cal;
        }
        $dot = ($mx > 0 && $my > 0) ? '<span style="position:absolute;left:' . round($mx, 2) . '%;top:' . round($my, 2) . '%;width:14px;height:14px;margin:-7px;border-radius:50%;background:#e53935;border:3px solid #fff;box-shadow:0 0 0 1px #1d2733;pointer-events:none"></span>' : '';
        $help = '';
        $click = '';
        if ($mark !== '' && $this->ReadPropertyBoolean('MarkHelper')) {
            // Einrichthilfe: Klick ins Bild zeigt die Werte für das Formular
            $click = ' style="cursor:crosshair" onclick="var r=this.getBoundingClientRect(),x=((event.clientX-r.left)/r.width*100).toFixed(1),y=((event.clientY-r.top)/r.height*100).toFixed(1);var h=this.parentNode.querySelector(\'.mh\');h.textContent=\'X \'+x.replace(\'.\',\',\')+\' % · Y \'+y.replace(\'.\',\',\')+\' % → ins Formular eintragen\';"';
            $help = '<span class="mh" style="position:absolute;left:8px;top:8px;background:rgba(0,0,0,.7);color:#fff;font-size:12px;padding:3px 8px;border-radius:6px;pointer-events:none">Einrichthilfe: auf deinen Standort tippen</span>';
        }
        $t = intdiv(time(), 300);
        $url .= (strpos($url, '?') === false ? '?' : '&amp;') . 't=' . $t;
        $fb = $fallback !== '' ? $fallback . (strpos($fallback, '?') === false ? '?' : '&amp;') . 't=' . $t : '';
        return '<div class="dimg' . ($natural ? ' nat' : '') . '"><div class="dwrap"><img src="' . $url . '" alt="' . htmlspecialchars($title) . '" loading="lazy"' . $click . ($fb !== '' ? ' data-alt="' . $fb . '"' : '')
            . ' onerror="if(this.dataset.alt&amp;&amp;!this.dataset.r){this.dataset.r=1;this.src=this.dataset.alt;}else{this.style.display=\'none\';this.parentNode.nextSibling.style.display=\'flex\';}">'
            . $dot . $help . '</div><span class="fail">' . htmlspecialchars($alt) . '</span></div>';
    }

    /** Knöpfe zum Umschalten direkt in der Kachel */
    private function ViewButtons(string $action, array $opts, int $sel): string
    {
        $b = '';
        foreach ($opts as $k => $l) {
            [$txt, $tip] = is_array($l) ? $l : [$l, ''];
            $b .= '<button class="' . ($k == $sel ? 'on' : '') . '"' . ($tip !== '' ? ' title="' . $tip . '"' : '') . ' onclick="' . $this->ClickJs($action, $k) . '">' . $txt . '</button>';
        }
        return '<div class="seg">' . $b . '</div>';
    }

    /** Fuß einer Bildkachel: Knöpfe und Quelle immer unten bündig */
    private function CardFoot(string $inner): string
    {
        return '<div class="foot">' . $inner . '</div>';
    }

    private function RegBtn(string $reg): array
    {
        return [htmlspecialchars(self::DWD_SHORT[$reg] ?? $reg), htmlspecialchars(self::DWD_REGIONS[$reg] ?? $reg)];
    }

    /** Ansicht 0 = Bundesland (aus Formular bzw. Standort), 1 = Deutschland; liefert [Region, Ansicht] */
    private function ImgView(string $attr, string $prop): array
    {
        $cfg = $this->DwdRegion($prop);
        $view = $attr === '' ? 0 : $this->ReadAttributeInteger($attr);
        if ($attr !== '' && $view < 0) {
            $view = $cfg == 'brd' ? 1 : 0;
        }
        if ($view == 1) {
            return ['brd', 1];
        }
        if ($cfg == 'brd') {
            // Formular steht auf Deutschland: Bundesland aus dem Standort
            $cfg = $this->DwdRegion('__auto');
        }
        return [$cfg, 0];
    }

    /** Radarfilm des DWD (fertige Animation als GIF, läuft ohne Skript) */
    private function DwdFilmCard(): string
    {
        [$reg, $view] = $this->ImgView('FilmView', 'DwdImgRegion');
        $own = $view == 0 ? trim($this->ReadPropertyString('DwdFilmURL')) : '';
        $url = $own !== '' ? htmlspecialchars($own) : 'https://www.dwd.de/DWD/wetter/radar/radfilm_' . $reg . '_akt.gif';
        $fb = 'https://www.dwd.de/DWD/wetter/radar/rad_' . $reg . '_akt.jpg';
        return '<div class="card"><div class="hd"><span class="lbl">Radarfilm · DWD</span><span class="src">' . htmlspecialchars(self::DWD_REGIONS[$reg] ?? $reg) . ' · letzte 2 h</span></div>'
            . $this->DwdImg($url, 'Radarfilm vom DWD nicht erreichbar. Im Formular eine andere Region oder eine eigene Bildadresse eintragen.', $fb, 'DWD-Radarfilm', $view == 1 ? 'FilmDe' : 'Film', true, $own === '' ? $reg : '')
            . $this->CardFoot($this->ViewButtons('FilmView', [0 => $this->RegBtn($view == 0 ? $reg : $this->ImgView('', 'DwdImgRegion')[0]), 1 => 'Deutschland'], $view)
            . '<div class="mut" style="font-size:10px">Quelle: Deutscher Wetterdienst</div>') . '</div>';
    }

    /** Wetterkarte "aktuelles Wetter" des DWD (Temperaturen, Wetter, Warnsymbole) */
    private function DwdWxCard(): string
    {
        [$reg, $view] = $this->ImgView('WxView', 'DwdWxRegion');
        $own = $view == 0 ? trim($this->ReadPropertyString('DwdWxURL')) : '';
        $url = $own !== '' ? htmlspecialchars($own) : 'https://www.dwd.de/DWD/wetter/aktuell/deutschland/bilder/wx_' . $reg . '_akt.jpg';
        $fb = $reg != 'brd' && $own === '' ? 'https://www.dwd.de/DWD/wetter/aktuell/deutschland/bilder/wx_brd_akt.jpg' : '';
        return '<div class="card"><div class="hd"><span class="lbl">Wetter aktuell · DWD</span><span class="src">' . htmlspecialchars(self::DWD_REGIONS[$reg] ?? $reg) . ' · Temperaturen</span></div>'
            . $this->DwdImg($url, 'Wetterkarte vom DWD nicht erreichbar.', $fb, 'DWD-Wetterkarte', $view == 1 ? 'WxDe' : 'Wx', false, $own === '' ? $reg : '')
            . $this->CardFoot($this->ViewButtons('WxView', [0 => $this->RegBtn($view == 0 ? $reg : $this->ImgView('', 'DwdWxRegion')[0]), 1 => 'Deutschland'], $view)
            . '<div class="mut" style="font-size:10px">Quelle: Deutscher Wetterdienst</div>') . '</div>';
    }

    /** Alle Werte, die die eigene Station liefert (nicht gelieferte werden ausgeblendet) */
    /** Wert eines Rohfelds in metrische Einheit umrechnen */
    private function SvConvert(string $conv, string $raw)
    {
        if (in_array($conv, ['str', 'date', 'unix'])) {
            if ($conv == 'date') {
                $t = strtotime(str_replace('+', ' ', urldecode($raw)) . ' UTC');
                return ($t !== false && $raw != 'now') ? date('d.m.Y H:i:s', $t) : ($raw == 'now' ? date('d.m.Y H:i:s') : $raw);
            }
            if ($conv == 'unix') {
                return is_numeric($raw) && (int) $raw > 0 ? date('d.m.Y H:i', (int) $raw) : '–';
            }
            return $raw;
        }
        if (!is_numeric($raw)) {
            return null;
        }
        $v = (float) $raw;
        switch ($conv) {
            case 'f2c':
                return ($v - 32) * 5 / 9;
            case 'mph':
                return $v * 1.609344;
            case 'mph_ms':
                return $v * 0.44704;
            case 'in':
                return $v * 25.4;
            case 'inhg':
                return $v * 33.8639;
        }
        return $v;
    }

    /** Felder ohne festen Eintrag: Kanäle, Boden, Feinstaub usw. → [Bezeichnung, Typ, Wert, Gruppe] */
    private function SvPattern(string $k, string $raw): array
    {
        $num = is_numeric($raw);
        $f2c = function ($x) {
            return $this->Fmt(((float) $x - 32) * 5 / 9, 1) . ' °C';
        };
        $rules = [
            ['/^temp(\d+)f$/i', 'Temperatur Kanal %s', 'f'], ['/^humidity(\d+)$/i', 'Luftfeuchtigkeit Kanal %s', '%'],
            ['/^(?:soiltemp|tf_ch)(\d+)f?$/i', 'Bodentemperatur %s', 'f'], ['/^soilmoisture(\d+)$/i', 'Bodenfeuchte %s', '%'],
            ['/^leafwetness_ch(\d+)$/i', 'Blattnässe %s', '%'], ['/^pm25_avg_24h_ch(\d+)$/i', 'Feinstaub PM2,5 24 h Kanal %s', 'ug'],
            ['/^pm25_ch(\d+)$/i', 'Feinstaub PM2,5 Kanal %s', 'ug'], ['/^pm10(?:_co2)?$/i', 'Feinstaub PM10', 'ug'], ['/^pm25(?:_co2)?$/i', 'Feinstaub PM2,5', 'ug'],
            ['/^co2(?:in)?$/i', 'CO₂', 'ppm'], ['/^leak_?ch(\d+)$/i', 'Leckage %s', 'yn'], ['/^tf_co2$/i', 'Temperatur CO₂-Sensor', 'f'], ['/^humi_co2$/i', 'Luftfeuchte CO₂-Sensor', '%'],
        ];
        foreach ($rules as [$re, $lbl, $u]) {
            if (preg_match($re, $k, $m)) {
                $label = sprintf($lbl, $m[1] ?? '');
                if (!$num) {
                    return [$label, 'String', htmlspecialchars($raw), 'extra'];
                }
                $val = $u == 'f' ? $f2c($raw) : ($u == '%' ? $this->Fmt((float) $raw, 0) . ' %' : ($u == 'ug' ? $this->Fmt((float) $raw, 1) . ' µg/m³' : ($u == 'ppm' ? $this->Fmt((float) $raw, 0) . ' ppm' : ((float) $raw > 0 ? 'ja' : 'nein'))));
                return [$label, $u == 'ppm' || $u == 'yn' ? 'Integer' : 'Float', $val, 'extra'];
            }
        }
        if (preg_match('/batt/i', $k)) {
            if (preg_match('/^(wh(25|26|65|68|80)batt|batt\d+|leakbatt\d+)$/i', $k) && in_array($raw, ['0', '1'], true)) {
                return ['Batterie ' . preg_replace('/batt(ery)?/i', '', $k), 'Integer', $raw === '0' ? 'OK' : 'schwach', 'batt'];
            }
            return ['Batterie ' . preg_replace('/batt(ery)?/i', '', $k), $num && strpos($raw, '.') === false ? 'Integer' : ($num ? 'Float' : 'String'),
                htmlspecialchars($raw) . ($num && strpos($raw, '.') !== false ? ' V' : ''), 'batt'];
        }
        return [$k, $num ? (strpos($raw, '.') !== false ? 'Float' : 'Integer') : 'String', htmlspecialchars($raw), 'unknown'];
    }

    /** Werte der Station aufbereitet: [rows, rohfelder, benutzte felder, ts, station] */
    private function StationRows(): array
    {
        $st = $this->ReadStation();
        $raw = json_decode($this->ReadAttributeString('HookRaw'), true);
        $useRaw = $this->ReadPropertyString('StationMode') == 'webhook' && is_array($raw) && !empty($raw['f']);
        $f = $useRaw ? $raw['f'] : [];
        $rows = [];
        $used = [];
        $num = [];
        foreach (self::SV_FIELDS as $id => [$label, $grp, $def, $type, $dec, $unit, $keys, $conv, $stKey]) {
            $val = null;
            if ($useRaw) {
                foreach ($keys as $k) {
                    if (isset($f[$k]) && $f[$k] !== '') {
                        $val = $this->SvConvert($conv, (string) $f[$k]);
                        $used[$k] = true;
                        break;
                    }
                }
            } elseif ($stKey !== '' && isset($st[$stKey]) && $st[$stKey] !== null) {
                $val = (float) $st[$stKey];
            }
            if ($val !== null && !is_string($val)) {
                $num[$id] = $val;
            }
            $rows[$id] = [$label, $type, $val, $dec, $unit, false];
        }
        // fehlende Werte aus vorhandenen berechnen
        $t = $num['temp'] ?? null;
        $rh = $num['hum'] ?? null;
        if ($rows['dew'][2] === null && $t !== null && $rh !== null && $rh > 0) {
            $g = log($rh / 100) + 17.62 * $t / (243.12 + $t);
            $rows['dew'][2] = 243.12 * $g / (17.62 - $g);
            $rows['dew'][5] = true;
        }
        if ($rows['heat'][2] === null && $t !== null && $rh !== null) {
            $tf = $t * 9 / 5 + 32;
            $hi = 0.5 * ($tf + 61 + ($tf - 68) * 1.2 + $rh * 0.094);
            if (($hi + $tf) / 2 >= 80) {
                $hi = -42.379 + 2.04901523 * $tf + 10.14333127 * $rh - 0.22475541 * $tf * $rh - 0.00683783 * $tf * $tf - 0.05481717 * $rh * $rh
                    + 0.00122874 * $tf * $tf * $rh + 0.00085282 * $tf * $rh * $rh - 0.00000199 * $tf * $tf * $rh * $rh;
            }
            $rows['heat'][2] = ($hi - 32) * 5 / 9;
            $rows['heat'][5] = true;
        }
        foreach (['windMs' => 'wind', 'gustMs' => 'gust'] as $ms => $kmh) {
            if ($rows[$ms][2] === null && ($num[$kmh] ?? null) !== null) {
                $rows[$ms][2] = $num[$kmh] / 3.6;
                $rows[$ms][5] = true;
            }
        }
        if ($rows['lux'][2] === null && ($num['rad'] ?? null) !== null) {
            $rows['lux'][2] = $num['rad'] * 126.7;
            $rows['lux'][5] = true;
        }
        return [$rows, $f, $used, $useRaw ? (int) $raw['ts'] : (int) ($st['ts'] ?? 0), $st];
    }

    /** Kachel Sonne & Mond: Zeiten, Tagesbogen, Mondphase */
    private function SunMoonCard(array $s): string
    {
        $t = function ($ts) {
            return $ts ? date('H:i', $ts) : '–';
        };
        $len = $s['len'] !== null ? sprintf('%d h %02d min', intdiv($s['len'], 3600), intdiv($s['len'] % 3600, 60)) : ($s['polar'] == 'day' ? 'Polartag' : ($s['polar'] == 'night' ? 'Polarnacht' : '–'));
        $diff = '';
        if (($s['lenDiff'] ?? null) !== null) {
            $m = (int) round($s['lenDiff'] / 60);
            $diff = '<span class="mut" style="font-size:11px">' . ($m == 0 ? 'wie gestern' : (($m > 0 ? '+' : '−') . abs($m) . ' min zu gestern')) . '</span>';
        }
        // Tagesbogen: Nacht – Dämmerung – Tag – Dämmerung – Nacht über 24 h, Strich = jetzt
        $bar = '';
        $d0 = strtotime('today');
        $pc = function ($ts) use ($d0) {
            return max(0, min(100, round(($ts - $d0) / 864, 2)));
        };
        if ($s['rise'] && $s['set']) {
            $dw = $s['dawn'] ?: $s['rise'];
            $dk = $s['dusk'] ?: $s['set'];
            $grad = 'linear-gradient(90deg,#1d2a44 0%,#1d2a44 ' . $pc($dw) . '%,#e9a35b ' . $pc($s['rise']) . '%,#ffd54f ' . min(100, $pc($s['rise']) + 4) . '%,#ffd54f ' . max(0, $pc($s['set']) - 4) . '%,#e9a35b ' . $pc($s['set']) . '%,#1d2a44 ' . $pc($dk) . '%,#1d2a44 100%)';
            $bar = '<div style="position:relative;height:10px;border-radius:5px;background:' . $grad . '"><span title="jetzt ' . date('H:i') . '" style="position:absolute;left:' . $pc(time()) . '%;top:-4px;bottom:-4px;width:3px;margin-left:-1px;border-radius:2px;background:var(--wp-text)"></span></div>'
                . '<div class="mut" style="display:flex;justify-content:space-between;font-size:10px;margin-top:-2px"><span>0 Uhr</span><span>12</span><span>24 Uhr</span></div>';
        }
        $cell = function ($lbl, $val, $sub = '') {
            return '<div style="display:flex;flex-direction:column;gap:1px"><span class="lbl">' . $lbl . '</span><b style="font-size:17px">' . $val . '</b>' . $sub . '</div>';
        };
        return '<div class="card"><div class="hd"><span class="lbl">Sonne &amp; Mond</span><span class="src">berechnet</span></div>'
            . '<div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px 14px">'
            . $cell('Aufgang', $t($s['rise'])) . $cell('Untergang', $t($s['set'])) . $cell('Tageslänge', $len, $diff)
            . $cell('Dämmerung früh', $t($s['dawn'])) . $cell('Dämmerung abends', $t($s['dusk']))
            . $cell('Höchststand', $t($s['noon'] ?? null), '<span class="mut" style="font-size:11px">' . ($s['el'] > 0 ? 'Sonne jetzt ' . $this->Fmt($s['el'], 0) . '° hoch' : 'Sonne unter dem Horizont') . '</span>')
            . '</div>' . $bar
            . '<div style="display:flex;gap:12px;align-items:center;border-top:1px solid var(--wp-line);padding-top:10px">' . $this->MoonSvg($s['age'], 44)
            . '<div style="font-size:13px;display:flex;flex-direction:column;gap:2px"><span><b style="font-size:15px">' . $s['phase'] . '</b> · ' . $s['illum'] . ' % beleuchtet</span>'
            . '<span class="mut">Vollmond ' . $this->WeekdayDe($s['nextFull']) . ' ' . date('d.m.', $s['nextFull']) . ' · Neumond ' . $this->WeekdayDe($s['nextNew']) . ' ' . date('d.m.', $s['nextNew']) . '</span></div></div>'
            . $this->CardFoot('<div class="mut" style="font-size:10px">Berechnet aus Standort und Zeitzone · Dämmerung bürgerlich (Sonne 6° unter dem Horizont)</div>') . '</div>';
    }

    /** Alle Stationswerte als Liste (wie die Variablenansicht in Symcon) */
    private function StationAllCard(): string
    {
        [$rows, $f, $used, $ts, $st] = $this->StationRows();
        $showType = $this->ReadPropertyBoolean('SV_types');
        $html = '';
        $add = function (string $label, string $type, string $val, bool $calc) use (&$html, $showType) {
            $html .= '<div class="svr"><span>' . $label . ($calc ? ' <i class="mut" style="font-size:10px;font-style:normal">berechnet</i>' : '') . '</span>'
                . ($showType ? '<span class="mut svt">' . $type . '</span>' : '') . '<b>' . $val . '</b></div>';
        };
        foreach ($rows as $id => [$label, $type, $val, $dec, $unit, $calc]) {
            if ($val === null || !$this->ReadPropertyBoolean('SV_' . $id)) {
                continue;
            }
            if (is_string($val)) {
                $add($label, $type, htmlspecialchars($val), $calc);
                continue;
            }
            $txt = $this->Fmt($val, $dec) . $unit;
            if (in_array($id, ['dir', 'dirAvg'])) {
                $txt .= ' (' . $this->DirText($val) . ')';
            }
            $add($label, $type, $txt, $calc);
        }
        foreach ($f as $k => $v) {
            if (isset($used[$k]) || $v === '') {
                continue;
            }
            [$label, $type, $val, $grp] = $this->SvPattern((string) $k, (string) $v);
            if ($this->ReadPropertyBoolean('SV_' . $grp)) {
                $add(htmlspecialchars($label), $type, $val, false);
            }
        }
        $age = $ts > 0 ? intdiv(time() - $ts, 60) : -1;
        $src = $age < 0 ? 'noch keine Daten' : ('Stand ' . date('H:i:s', $ts) . ($age > 0 ? ' · vor ' . $age . ' min' : ''));
        return '<div class="card full"><div class="hd"><span class="lbl">Alle Stationswerte</span><span class="src">' . $src . '</span></div>'
            . ($html !== '' ? '<div class="svl' . ($showType ? '' : ' nt') . '">' . $html . '</div>' : '<span class="mut" style="font-size:12px">Die Station hat noch keine Werte geliefert (oder alle Werte sind im Formular ausgeschaltet).</span>')
            . (!empty($st['stale']) ? '<div style="font-size:12px;color:#e53935">Daten veraltet – Station sendet nicht mehr.</div>' : '') . '</div>';
    }

    /** Aktuelle amtliche Warnungen für den Standort als Kachel */
    private function WarnListCard(array $al): string
    {
        $list = $al['list'] ?? [];
        $html = '<div class="card"><div class="hd"><span class="lbl">Aktuelle Warnungen · DWD</span><span class="src">' . htmlspecialchars($al['area'] ?? '' ?: 'dein Standort') . '</span></div>';
        if (count($list) == 0) {
            $html .= '<div style="flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;text-align:center;padding:20px 0">'
                . '<span style="width:46px;height:46px;border-radius:50%;background:#3fb950;color:#fff;display:flex;align-items:center;justify-content:center;font-size:26px;font-weight:700">✓</span>'
                . '<b style="font-size:16px">Keine Warnung für dich</b><span class="mut" style="font-size:12px">Der DWD meldet derzeit keine amtliche Warnung für deinen Standort.</span></div>';
        }
        $names = [1 => 'Wetterwarnung', 2 => 'markantes Wetter', 3 => 'Unwetter', 4 => 'extremes Unwetter'];
        foreach (array_slice($list, 0, 5) as $a) {
            $lv = max(1, min(4, (int) $a['level']));
            $col = self::WARN_COLORS[$lv];
            $when = ($a['onset'] ? $this->WeekdayDe($a['onset']) . ' ' . date('H:i', $a['onset']) : 'jetzt') . ($a['expires'] ? ' bis ' . $this->WeekdayDe($a['expires']) . ' ' . date('H:i', $a['expires']) : '');
            $txt = trim(preg_replace('/\s+/', ' ', (string) $a['text']));
            if (mb_strlen($txt) > 220) {
                $txt = mb_substr($txt, 0, 217) . ' …';
            }
            $html .= '<div style="border-left:5px solid ' . $col . ';background:var(--wp-card2);border-radius:8px;padding:8px 10px;display:flex;flex-direction:column;gap:3px">'
                . '<div class="row" style="align-items:baseline"><b style="font-size:13px">' . htmlspecialchars($a['event'] !== '' ? mb_convert_case($a['event'], MB_CASE_TITLE, 'UTF-8') : $a['headline']) . '</b>'
                . '<span style="font-size:10px;font-weight:700;background:' . $col . ';color:' . ($lv == 1 ? '#1d2733' : '#fff') . ';border-radius:999px;padding:1px 8px;white-space:nowrap">Stufe ' . $lv . ' · ' . $names[$lv] . '</span></div>'
                . '<span class="mut" style="font-size:11px">' . htmlspecialchars($when) . '</span>'
                . ($txt !== '' ? '<span style="font-size:12px">' . htmlspecialchars($txt) . '</span>' : '')
                . ($a['instr'] !== '' ? '<span class="mut" style="font-size:11px">' . htmlspecialchars(mb_strimwidth(trim((string) $a['instr']), 0, 160, ' …')) . '</span>' : '')
                . '</div>';
        }
        if (count($list) > 5) {
            $html .= '<span class="mut" style="font-size:11px">+ ' . (count($list) - 5) . ' weitere Warnungen</span>';
        }
        return $html . $this->CardFoot('<div class="mut" style="font-size:10px">Quelle: Deutscher Wetterdienst (amtliche Warnungen)</div>') . '</div>';
    }

    /** Unwetter-Warnkarte: eigene Region als Karte (DWD-WMS über basemap.de) oder fertiges DWD-Bild */
    private function WarnMapCard(array $v): string
    {
        $mode = $this->ReadPropertyString('WarnMapMode');
        $reg = $this->DwdRegion('WarnMapRegion');
        $own = trim($this->ReadPropertyString('WarnMapURL'));
        $kmForm = max(10, min(900, $this->ReadPropertyInteger('WarnMapKm')));
        // Ansicht in der Kachel: 0/1/2 = Karte 30/100/250 km, 3 = Bild Bundesland, 4 = Bild Deutschland, -1 = wie im Formular
        $view = $this->ReadAttributeInteger('WarnView');
        $stages = [0 => 30, 1 => 100, 2 => 250];
        if ($view >= 0) {
            $own = '';
            $mode = $view >= 3 ? 'png' : 'wms';
            $kmForm = $stages[$view] ?? $kmForm;
            if ($view == 4) {
                $reg = 'brd';
            } elseif ($view == 3 && $reg == 'brd') {
                $reg = $this->DwdRegion('__auto');
            }
            $sel = $view;
        } else {
            $sel = ($own !== '' || $mode == 'png') ? ($reg == 'brd' ? 4 : 3) : (int) (array_search($kmForm, $stages) === false ? -1 : array_search($kmForm, $stages));
        }
        $btn = $this->ViewButtons('WarnView', [0 => '30 km', 1 => '100 km', 2 => '250 km', 3 => $this->RegBtn($reg != 'brd' ? $reg : $this->DwdRegion('__auto')), 4 => 'Deutschland'], $sel);
        $n = count($v['alerts']['list'] ?? []);
        $head = '<div class="card"><div class="hd"><span class="lbl">Unwetterkarte · DWD</span><span class="src">' . ($n > 0 ? $n . ' Warnung' . ($n > 1 ? 'en' : '') . ' für dich' : 'keine Warnung für dich') . '</span></div>';
        $legend = '<div class="wlg"><span><i style="background:#ffff00"></i>Wetterwarnung</span><span><i style="background:#ff9900"></i>markantes Wetter</span><span><i style="background:#ff0000"></i>Unwetter</span><span><i style="background:#ad0000"></i>extremes Unwetter</span><span><i style="background:#cc99ff"></i>Hitze</span></div>';
        if ($own !== '' || $mode == 'png') {
            $code = $reg == 'brd' ? 'de' : $reg;
            $url = $own !== '' ? htmlspecialchars($own) : 'https://www.dwd.de/DWD/warnungen/warnapp_gemeinden/json/warnungen_gemeinde_map_' . $code . '.png';
            return $head . $this->DwdImg($url, 'Warnkarte vom DWD nicht erreichbar.', $code != 'de' ? 'https://www.dwd.de/DWD/warnungen/warnapp_gemeinden/json/warnungen_gemeinde_map_de.png' : '', 'DWD-Warnkarte')
                . $this->CardFoot($legend . $btn . '<div class="mut" style="font-size:10px">Quelle: Deutscher Wetterdienst</div>') . '</div>';
        }
        // Karte um den Standort: Warnungen der Gemeinden (Ersatz: Landkreise) über basemap.de grau
        $ll = $this->GetLatLon() ?? [51.16, 10.45];
        $R = 6378137.0;
        $W = 1000;
        $H = 800;
        $km = $kmForm;
        $res = $km * 1000 / cos(deg2rad($ll[0])) / $W;
        $cx = $R * deg2rad($ll[1]);
        $cy = $R * log(tan(M_PI / 4 + deg2rad($ll[0]) / 2));
        $bb = implode(',', [round($cx - $W / 2 * $res), round($cy - $H / 2 * $res), round($cx + $W / 2 * $res), round($cy + $H / 2 * $res)]);
        $base = 'https://sgx.geodatenzentrum.de/wms_basemapde?SERVICE=WMS&amp;VERSION=1.3.0&amp;REQUEST=GetMap&amp;STYLES=&amp;FORMAT=image/png&amp;CRS=EPSG:3857&amp;BBOX=' . $bb . '&amp;WIDTH=' . $W . '&amp;HEIGHT=' . $H . '&amp;LAYERS=';
        $wms = 'https://maps.dwd.de/geoserver/dwd/wms?service=WMS&amp;version=1.3.0&amp;request=GetMap&amp;styles=&amp;format=image/png&amp;transparent=true&amp;crs=EPSG:3857&amp;bbox=' . $bb . '&amp;width=' . $W . '&amp;height=' . $H . '&amp;t=' . intdiv(time(), 300) . '&amp;layers=';
        $dark = !$this->lightTheme;
        // Kartenhintergrund: 0 = grau, 1 = farbig (Knopf in der Kachel, sonst Formular)
        $wb = $this->ReadAttributeInteger('WarnBase');
        $color = $wb >= 0 ? $wb == 1 : $this->ReadPropertyString('WarnMapBase') == 'farbe';
        $op = max(30, min(100, $this->ReadPropertyInteger('WarnMapOpacity'))) / 100;
        $baseBtn = '<div style="position:absolute;right:8px;top:8px">' . $this->ViewButtons('WarnBase', [0 => 'Grau', 1 => 'Farbig'], $color ? 1 : 0) . '</div>';
        return $head . '<div style="position:relative;border-radius:12px;overflow:hidden;aspect-ratio:5/4;background:#e8e4dc">'
            . '<img src="' . $base . ($color ? 'de_basemapde_web_raster_farbe' : 'de_basemapde_web_raster_grau') . '" data-alt="' . $base . 'de_basemapde_web_raster_farbe" onerror="if(!this.dataset.r){this.dataset.r=1;this.src=this.dataset.alt;}" alt="" style="position:absolute;inset:0;width:100%;height:100%;' . ($dark && !$color ? 'filter:invert(1) hue-rotate(180deg) brightness(.85)' : ($dark ? 'filter:brightness(.8)' : '')) . '">'
            . '<img src="' . $wms . 'dwd:Warnungen_Gemeinden" data-alt="' . $wms . 'dwd:Warnungen_Landkreise" onerror="if(!this.dataset.r){this.dataset.r=1;this.src=this.dataset.alt;}else{this.style.display=\'none\';}" alt="Warnungen" style="position:absolute;inset:0;width:100%;height:100%;opacity:' . $op . '">'
            . '<img src="' . $wms . 'dwd:Warngebiete_Kreise" onerror="this.style.display=\'none\'" alt="" style="position:absolute;inset:0;width:100%;height:100%;opacity:.5">'
            . '<span style="position:absolute;left:50%;top:50%;width:14px;height:14px;margin:-7px;border-radius:50%;background:#2f7fd8;border:3px solid #fff;box-shadow:0 0 0 1px #1d2733"></span>'
            . $baseBtn
            . '<span style="position:absolute;left:8px;bottom:8px;background:rgba(0,0,0,.6);color:#fff;font-size:11px;padding:2px 8px;border-radius:6px">' . $km . ' km Ausschnitt · ' . date('H:i') . '</span></div>'
            . $this->CardFoot($legend . $btn . '<div class="mut" style="font-size:10px">Warnungen © Deutscher Wetterdienst · Karte © GeoBasis-DE / BKG (basemap.de)</div>') . '</div>';
    }

    /** Satellitenbild des DWD (Meteosat, Tag sichtbar / Nacht Infrarot) mit Ländergrenzen */
    private function SatelliteCard(): string
    {
        $ll = $this->GetLatLon() ?? [51.16, 10.45];
        $R = 6378137.0;
        // 0 = Umgebung 900 km, 1 = Mitteleuropa, 2 = Region 350 km, 3 = Deutschland
        // Knöpfe in der Kachel: 0 = Region, 1 = 900 km, 2 = Deutschland, 3 = Europa (Formularwerte 2, 0, 3, 1)
        $map = [0 => 2, 1 => 0, 2 => 3, 3 => 1];
        $sv = $this->ReadAttributeInteger('SatView');
        $area = $sv >= 0 ? $map[$sv] : $this->ReadPropertyInteger('SatelliteArea');
        $selBtn = (int) array_search($area, $map);
        $fixed = in_array($area, [1, 3]);
        $clat = $fixed ? ($area == 1 ? 50.5 : 51.2) : $ll[0];
        $clon = $fixed ? 10.0 : $ll[1];
        $km = [0 => 900, 1 => 2600, 2 => 350, 3 => 1000][$area] ?? 900;
        $W = 1000;
        $H = 800;
        $res = $km * 1000 / cos(deg2rad($clat)) / $W;
        $cx = $R * deg2rad($clon);
        $cy = $R * log(tan(M_PI / 4 + deg2rad($clat) / 2));
        $bbox = [round($cx - $W / 2 * $res), round($cy - $H / 2 * $res), round($cx + $W / 2 * $res), round($cy + $H / 2 * $res)];
        $hx = round(($R * deg2rad($ll[1]) - $bbox[0]) / $res / $W * 100, 2);
        $hy = round(100 - ($R * log(tan(M_PI / 4 + deg2rad($ll[0]) / 2)) - $bbox[1]) / $res / $H * 100, 2);
        $url = 'https://maps.dwd.de/geoserver/dwd/wms?service=WMS&amp;version=1.3.0&amp;request=GetMap&amp;styles=&amp;format=image/jpeg'
            . '&amp;layers=' . urlencode($this->ReadPropertyString('SatelliteLayer') ?: 'dwd:Satellite_meteosat_1km_euat_rgb_day_hrv_and_night_ir108_3h') . ',dwd:Laender'
            . '&amp;crs=EPSG:3857&amp;bbox=' . implode(',', $bbox) . '&amp;width=' . $W . '&amp;height=' . $H . '&amp;t=' . intdiv(time(), 900);
        return '<div class="card sat"><div class="hd"><span class="lbl">Satellitenbild · DWD</span><span class="src">Meteosat · tagsüber sichtbar, nachts Infrarot</span></div>'
            . '<div style="position:relative;border-radius:12px;overflow:hidden;aspect-ratio:5/4;background:#0b1118"><img src="' . $url . '" alt="Satellitenbild" loading="lazy" style="width:100%;height:100%;object-fit:cover;display:block">'
            . '<span style="position:absolute;left:' . $hx . '%;top:' . $hy . '%;width:14px;height:14px;margin:-7px;border-radius:50%;background:#e53935;border:3px solid #fff"></span></div>'
            . $this->CardFoot($this->ViewButtons('SatView', [0 => 'Region', 1 => '900 km', 2 => 'Deutschland', 3 => 'Europa'], $selBtn)
            . '<div class="mut" style="font-size:10px">© Deutscher Wetterdienst, EUMETSAT</div>') . '</div>';
    }

    /** Kartenausschnitt der Radarkarte in Web-Mercator: [bbox, Meter je Pixel, km Breite] */
    private function RadarExtent(int $zoomSel, int $VW = 1000, int $VH = 625): array
    {
        [$lat, $lon] = $this->GetLatLon() ?? [51.16, 10.45];
        $R = 6378137.0;
        $kmWide = [0 => 60, 1 => 220, 2 => 950][$zoomSel] ?? 220;
        if ($zoomSel == 2) {
            $lat = 51.2;
            $lon = 10.45;
        }
        $res = $kmWide * 1000 / cos(deg2rad($lat)) / $VW;
        $cx = $R * deg2rad($lon);
        $cy = $R * log(tan(M_PI / 4 + deg2rad($lat) / 2));
        return [[$cx - $VW / 2 * $res, $cy - $VH / 2 * $res, $cx + $VW / 2 * $res, $cy + $VH / 2 * $res], $res, $kmWide];
    }

    /** Niederschlags-Modellprognose (ICON-D2 über Open-Meteo) als Raster für die Stunden nach der Radar-Prognose */
    private function FetchModelGrid()
    {
        if (!$this->Feat('F_Radar') || !in_array($this->ReadPropertyString('RadarStyle'), ['dwdmap', 'both']) || $this->ReadPropertyInteger('RadarForecastHours') <= 2) {
            return;
        }
        $zoomSel = $this->ReadAttributeInteger('RadarZoom');
        if ($zoomSel < 0 || $zoomSel > 2) {
            $zoomSel = $this->ReadPropertyInteger('RadarZoomDefault');
        }
        $old = json_decode($this->GetBuffer('ModelGrid'), true);
        if (is_array($old) && ($old['zoom'] ?? -1) == $zoomSel && time() - ($old['_ts'] ?? 0) < 3600) {
            return;
        }
        [$bbox] = $this->RadarExtent($zoomSel);
        $R = 6378137.0;
        $nx = 12;
        $ny = 8;
        $lats = [];
        $lons = [];
        for ($j = 0; $j < $ny; $j++) {
            for ($i = 0; $i < $nx; $i++) {
                $x = $bbox[0] + ($i + .5) / $nx * ($bbox[2] - $bbox[0]);
                $y = $bbox[3] - ($j + .5) / $ny * ($bbox[3] - $bbox[1]);
                $lons[] = round(rad2deg($x / $R), 3);
                $lats[] = round(rad2deg(2 * atan(exp($y / $R)) - M_PI / 2), 3);
            }
        }
        $j = $this->HttpGetJson('https://api.open-meteo.com/v1/forecast?latitude=' . implode(',', $lats) . '&longitude=' . implode(',', $lons)
            . '&hourly=precipitation&models=icon_seamless&forecast_hours=8&timezone=' . urlencode(date_default_timezone_get()), 25);
        if (!is_array($j)) {
            return;
        }
        if (isset($j['hourly'])) {
            $j = [$j];
        }
        if (count($j) != $nx * $ny || !isset($j[0]['hourly']['time'])) {
            return;
        }
        $vals = [];
        foreach ($j[0]['hourly']['time'] as $t => $_) {
            $row = [];
            foreach ($j as $k => $p) {
                $row[] = round((float) ($p['hourly']['precipitation'][$t] ?? 0), 1);
            }
            $vals[] = $row;
        }
        $this->SetBuffer('ModelGrid', json_encode(['_ts' => time(), 'zoom' => $zoomSel, 'nx' => $nx, 'ny' => $ny, 'times' => $j[0]['hourly']['time'], 'vals' => $vals]));
    }

    private function ModelGridSvg(array $mg, int $idx, int $VW, int $VH): string
    {
        $thr = [0.1, 0.2, 0.4, 1, 2, 3, 5, 7.5, 10, 15, 30, 45, 75, 100, 150];
        $col = ['#00ffff', '#00cc99', '#009933', '#4db300', '#99cc00', '#cce600', '#ffff00', '#ffc400', '#ff8900', '#ff4500', '#fe0000', '#e5004c', '#cc0098', '#6600cb', '#0000fe'];
        $nx = (int) $mg['nx'];
        $ny = (int) $mg['ny'];
        $cw = $VW / $nx;
        $ch = $VH / $ny;
        $out = '';
        foreach ($mg['vals'][$idx] ?? [] as $k => $v) {
            if ($v < 0.1) {
                continue;
            }
            $c = 0;
            foreach ($thr as $ti => $tv) {
                if ($v >= $tv) {
                    $c = $ti;
                }
            }
            $i = $k % $nx;
            $j = intdiv($k, $nx);
            $out .= '<rect x="' . round($i * $cw - 2, 1) . '" y="' . round($j * $ch - 2, 1) . '" width="' . round($cw + 4, 1) . '" height="' . round($ch + 4, 1) . '" fill="' . $col[$c] . '"/>';
        }
        return $out;
    }

    /** Legende in der DWD-Farbskala (mm/h) für das kompakte Radar */
    private function RadarLegendSmall(): string
    {
        $html = '<div class="rlgs">';
        foreach (self::DWD_COL as $i => $c) {
            $t = self::DWD_THR[$i];
            $html .= '<span><i style="background:' . $c . '"></i>' . (in_array($i, [0, 3, 6, 9, 12, 14]) ? str_replace('.', ',', (string) $t) : '&nbsp;') . '</span>';
        }
        return $html . '</div><div class="mut" style="font-size:10px;text-align:right">mm/h · gleiche Farben wie die DWD-Karte</div>';
    }

    /** Radarschleife der letzten 2 Stunden (plus Kurzfrist-Prognose), läuft per CSS ohne Skript */
    private function RadarLoopSvg(array $r): string
    {
        $w = (int) $r['w'];
        $h = (int) $r['h'];
        $frames = $r['loop'];
        $n = count($frames);
        if ($w == 0 || $h == 0 || $n < 2) {
            return $this->RadarSvg($r);
        }
        $colors = array_combine(range(1, 15), self::DWD_COL);
        $k = max($w, $h) / 60; // Beschriftung im Verhältnis zur Rastergröße
        $step = 0.7;
        $hold = 2.1; // aktuelles Bild länger zeigen
        $total = $n * $step + $hold;
        $curIdx = 0;
        foreach ($frames as $i => $f) {
            if (!$f['fc']) {
                $curIdx = $i;
            }
        }
        $groups = '';
        $t0 = 0.0;
        $kf = '';
        foreach ($frames as $i => $f) {
            $dur = $step + ($i == $curIdx ? $hold : 0);
            $a = round($t0 / $total * 100, 3);
            $b = round(($t0 + $dur) / $total * 100, 3);
            $kf .= '@keyframes wprf' . $i . '{0%{opacity:0}' . ($a > 0 ? $a . '%{opacity:0}' : '') . ($a > 0 ? ($a + 0.001) : 0) . '%{opacity:1}' . $b . '%{opacity:1}' . ($b < 100 ? ($b + 0.001) . '%{opacity:0}100%{opacity:0}' : '') . '}';
            $paths = [];
            foreach ($f['grid'] as $y => $row) {
                $len = strlen($row);
                $xx = 0;
                while ($xx < $len) {
                    $l = hexdec($row[$xx]);
                    $s0 = $xx;
                    while ($xx < $len && hexdec($row[$xx]) == $l) {
                        $xx++;
                    }
                    if ($l > 0) {
                        $paths[$l] = ($paths[$l] ?? '') . 'M' . $s0 . ' ' . $y . 'h' . ($xx - $s0) . 'v1h-' . ($xx - $s0) . 'z';
                    }
                }
            }
            $g = '';
            foreach ($paths as $l => $d) {
                $g .= '<path d="' . $d . '" fill="' . $colors[$l] . '"/>';
            }
            $label = date('H:i', $f['ts']) . ($f['fc'] ? ' Prognose' : ($i == $curIdx ? ' jetzt' : ''));
            $px = round($i / max(1, $n - 1) * ($w - 2) + 1, 2);
            $g .= '<rect x="0" y="' . round($h - 1.2 * $k, 2) . '" width="' . $px . '" height="' . round(1.2 * $k, 2) . '" fill="' . ($f['fc'] ? '#f6c343' : '#2f7fd8') . '"/>'
                . '<rect x="' . round($w - ($f['fc'] ? 16 : 12) * $k, 2) . '" y="' . round(0.6 * $k, 2) . '" width="' . round(($f['fc'] ? 15.4 : 11.4) * $k, 2) . '" height="' . round(3.2 * $k, 2) . '" rx="' . round(0.7 * $k, 2) . '" fill="rgba(0,0,0,.55)"/><text x="' . round($w - 1.1 * $k, 2) . '" y="' . round(3 * $k, 2) . '" font-size="' . round(2.1 * $k, 2) . '" text-anchor="end" fill="' . ($f['fc'] ? '#f6c343' : '#fff') . '">' . $label . '</text>';
            $groups .= '<g style="opacity:0;animation:wprf' . $i . ' ' . round($total, 2) . 's linear infinite">' . $g . '</g>';
            $t0 += $dur;
        }
        $px = round((float) $r['px'], 1);
        $py = round((float) $r['py'], 1);
        return '<style>' . $kf . '</style><svg viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="xMidYMid meet" style="width:100%;height:auto;max-height:460px;display:block;border-radius:8px" role="img" aria-label="Regenradar Animation">'
            . '<rect width="' . $w . '" height="' . $h . '" style="fill:var(--wp-radar,#1f2c22)"/>' . $groups
            . '<circle cx="' . $px . '" cy="' . $py . '" r="10" fill="none" stroke="#9fb0c2" stroke-width=".3" stroke-dasharray="1 1"/>'
            . '<circle cx="' . $px . '" cy="' . $py . '" r="20" fill="none" stroke="#9fb0c2" stroke-width=".3" stroke-dasharray="1 1"/>'
            . '<circle cx="' . $px . '" cy="' . $py . '" r="' . round(1.1 * $k, 2) . '" fill="#fff" stroke="#1d2733" stroke-width="' . round(.3 * $k, 2) . '"/><text x="' . round(.8 * $k, 2) . '" y="' . round(3 * $k, 2) . '" font-size="' . round(2.1 * $k, 2) . '" fill="#9fb0c2">N ↑ · 10/20 km</text></svg>'
            . '<div class="mut" style="font-size:11px">letzte 2 h + 1 h Prognose</div>' . $this->RadarLegendSmall();
    }

    private function AccuracyCard(array $a, string $provider): string
    {
        $html = '<div class="card"><div class="hd"><span class="lbl">Vorhersagegüte</span><span class="src">' . htmlspecialchars($this->ProviderName($provider)) . ' vs. Station</span></div>';
        if (!$this->StationActive()) {
            return $html . '<span class="mut" style="font-size:12px">Braucht eine eigene Wetterstation.</span></div>';
        }
        if ($a['now'] !== null) {
            $html .= '<div class="row"><span>Jetzt: Station gegen Modell</span><b style="color:' . (abs($a['now']) >= 2 ? '#ffb36b' : '#3fb950') . '">' . ($a['now'] > 0 ? '+' : '') . $this->Fmt($a['now'], 1) . ' K</b></div>';
        }
        if ($a['n'] == 0) {
            return $html . '<span class="mut" style="font-size:12px">Die Auswertung startet morgen: Jeden Tag wird die Vortagesprognose (Höchst-, Tiefstwert, Regen) mit deiner Station verglichen.</span></div>';
        }
        $q = function ($e) {
            return $e <= 1.0 ? ['sehr gut', '#3fb950'] : ($e <= 2.0 ? ['gut', '#8bc34a'] : ($e <= 3.0 ? ['mäßig', '#ffc107'] : ['schwach', '#fb8c00']));
        };
        [$tq, $tc] = $q(($a['tmax'] + $a['tmin']) / 2);
        $html .= '<div style="display:flex;align-items:baseline;gap:8px"><span style="font-size:30px;font-weight:700;color:' . $tc . '">' . $tq . '</span><span class="mut" style="font-size:12px">' . $a['n'] . ' Tage ausgewertet</span></div>'
            . '<div class="kv" style="grid-template-columns:repeat(3,minmax(0,1fr))"><div><span class="lbl">Höchstwert</span><b>± ' . $this->Fmt($a['tmax'], 1) . ' K</b></div>'
            . '<div><span class="lbl">Tiefstwert</span><b>± ' . $this->Fmt($a['tmin'], 1) . ' K</b></div><div><span class="lbl">Regen ja/nein</span><b>' . $a['rainHit'] . ' %</b></div></div>';
        if ($a['bias'] !== null && abs($a['bias']) >= 0.5) {
            $html .= '<div class="mut" style="font-size:12px">Die Prognose ist bei dir im Mittel ' . $this->Fmt(abs($a['bias']), 1) . ' K zu ' . ($a['bias'] > 0 ? 'warm' : 'kalt') . '.</div>';
        }
        // Fehler Höchstwert der letzten 14 Tage
        $bars = '';
        foreach ($a['list'] as $e) {
            $d = $e[1] - $e[2];
            $hgt = max(2, min(30, round(abs($d) * 10)));
            $bars .= '<div title="' . date('d.m.', strtotime($e[0])) . ': Prognose ' . $this->Fmt($e[1], 1) . '° · gemessen ' . $this->Fmt($e[2], 1) . '°" style="flex:1;display:flex;flex-direction:column;justify-content:' . ($d >= 0 ? 'flex-end' : 'flex-start') . ';height:60px">'
                . '<div style="height:30px;display:flex;align-items:flex-end">' . ($d >= 0 ? '<i style="display:block;width:100%;height:' . $hgt . 'px;background:#ff9b6b;border-radius:2px 2px 0 0"></i>' : '') . '</div>'
                . '<div style="height:30px;display:flex;align-items:flex-start">' . ($d < 0 ? '<i style="display:block;width:100%;height:' . $hgt . 'px;background:#5fb0ff;border-radius:0 0 2px 2px"></i>' : '') . '</div></div>';
        }
        $html .= '<div><div class="mut" style="font-size:11px;margin-bottom:3px">Fehler Höchstwert je Tag (oben zu warm, unten zu kalt)</div><div style="display:flex;gap:3px;background:linear-gradient(var(--wp-line),var(--wp-line)) 0 50%/100% 1px no-repeat">' . $bars . '</div></div>';
        $l = $a['last'];
        $html .= '<div class="row" style="font-size:12px;border-top:1px solid var(--wp-line);padding-top:7px"><span class="mut">' . date('d.m.', strtotime($l[0])) . ' Prognose / gemessen</span><b>'
            . $this->Fmt($l[1], 0) . '° / ' . $this->Fmt($l[2], 1) . '° · ' . $this->Fmt($l[3], 0) . '° / ' . $this->Fmt($l[4], 1) . '° · ' . $this->Fmt($l[5], 1) . ' / ' . $this->Fmt($l[6], 1) . ' mm</b></div>';
        return $html . '</div>';
    }

    /** Kompakte Kachel für Handy oder Wand-Tablet */
    private function RenderMini(array $v, string $css, int $mode): string
    {
        $c = $v['c'];
        $code = (int) ($c['code'] ?? 3);
        $place = $this->ReadPropertyString('PlaceName');
        $st = $v['stats'];
        $mx = $st['max'] ?? ($v['days'][0]['tmax'] ?? null);
        $mn = $st['min'] ?? ($v['days'][0]['tmin'] ?? null);
        $photo = $this->PhotoFor($code, (bool) $c['isDay']);
        $html = $css . '<style>.wp.mini{padding:12px;gap:10px;max-width:520px}.wp.mini .md{display:grid;grid-template-columns:repeat(4,1fr);gap:6px}.wp.mini .day{padding:7px 4px}</style><div class="wp mini">';
        $html .= '<div class="hd"><b style="font-size:15px">' . ($place !== '' ? htmlspecialchars($place) : 'Wetter') . '</b><span class="mut" style="font-size:11px">' . $this->WeekdayDe(time()) . ' ' . date('H:i') . '</span></div>';
        $sw = $v['watch'];
        if ($sw['active'] && !$sw['online']) {
            $html .= '<div style="font-size:12px;font-weight:600;color:#ff8a8a">⚠ Station sendet keine Daten</div>';
        }
        if ($this->ReadPropertyBoolean('Warnings') && count($v['alerts']['list'])) {
            $al = $v['alerts']['list'][0];
            $html .= '<div style="background:' . self::WARN_COLORS[$al['level']] . ';color:' . ($al['level'] == 1 ? '#1d2733' : '#fff') . ';border-radius:10px;padding:7px 10px;font-size:12px;font-weight:600">'
                . htmlspecialchars($al['event'] !== '' ? 'DWD: ' . mb_convert_case($al['event'], MB_CASE_TITLE, 'UTF-8') : $al['headline']) . (count($v['alerts']['list']) > 1 ? ' (+' . (count($v['alerts']['list']) - 1) . ')' : '') . '</div>';
        }
        $ps = $photo !== '' ? ' style="background:linear-gradient(180deg,rgba(0,0,0,.15),rgba(0,0,0,.6)),url(' . $photo . ') center/cover;color:#fff;border:0;text-shadow:0 1px 3px rgba(0,0,0,.6)"' : '';
        $html .= '<div class="card' . ($photo !== '' ? ' photo' : '') . '"' . $ps . '><div style="display:flex;align-items:center;gap:10px">' . $this->Icon($code, (bool) $c['isDay'], 64)
            . '<div style="flex:1;min-width:0"><div style="font-size:40px;font-weight:700;line-height:1">' . $this->Fmt($c['temp'], 1) . '°</div>'
            . '<div class="mut" style="font-size:12px;margin-top:3px">' . htmlspecialchars($this->CodeText($code)) . ($c['feels'] !== null ? ' · gefühlt ' . $this->Fmt($c['feels'], 0) . '°' : '') . '</div></div>'
            . '<div style="display:flex;flex-direction:column;gap:3px;font-size:12px;text-align:right;white-space:nowrap"><span>↑ <b>' . $this->Fmt($mx, 0) . '°</b> ↓ <b>' . $this->Fmt($mn, 0) . '°</b></span>'
            . '<span class="mut">' . $this->Fmt($c['wind'], 0) . ' km/h ' . ($c['dir'] !== null ? $this->DirText((float) $c['dir']) : '') . '</span><span class="mut">' . $this->Fmt($c['rainDay'], 1) . ' mm</span></div></div>';
        if ($this->Feat('F_Nowcast') && isset($v['nowcast']['text']) && $v['radar']) {
            $html .= '<div style="font-size:12px;font-weight:600;color:#5fb0ff">☂ ' . htmlspecialchars($v['nowcast']['text']) . '</div>';
        }
        $html .= '</div><div class="md">';
        foreach (array_slice($v['days'], 0, 4) as $i => $d) {
            $ts = strtotime($d['date']);
            $html .= '<div class="day"><b style="font-size:12px">' . ($i == 0 ? 'Heute' : $this->WeekdayDe($ts)) . '</b>' . $this->Icon((int) $d['code'], true, 34)
                . '<b style="font-size:13px">' . $this->Fmt($d['tmax'], 0) . '° <span class="mut" style="font-weight:500">' . $this->Fmt($d['tmin'], 0) . '°</span></b>'
                . '<span style="font-size:10px;color:#5fb0ff">' . ($d['prob'] !== null ? (int) $d['prob'] . ' %' : $this->Fmt($d['rain'], 1) . ' mm') . '</span></div>';
        }
        $html .= '</div></div>';
        return $html;
    }

    private function RadarTimeline(array $series): string
    {
        if (count($series) == 0) {
            return '';
        }
        $now = time();
        $mx = 2.0;
        foreach ($series as $p) {
            $mx = max($mx, $p[1]);
        }
        $b = '';
        foreach ($series as $p) {
            $hgt = $p[1] > 0 ? max(2, round($p[1] / $mx * 26)) : 1;
            $b .= '<div title="' . date('H:i', $p[0]) . ' · ' . $this->Fmt($p[1], 1) . ' mm/h" style="flex:1;height:' . $hgt . 'px;background:' . ($p[0] <= $now ? '#3b5a7a' : '#5fb0ff') . ';border-radius:2px 2px 0 0"></div>';
        }
        return '<div style="display:flex;gap:1px;align-items:flex-end;height:28px">' . $b . '</div><div class="row mut" style="font-size:10px"><span>' . date('H:i', $series[0][0]) . '</span><span>jetzt</span><span>' . date('H:i', end($series)[0]) . '</span></div>';
    }

    /**
     * Klick-Code für Knöpfe. Läuft ohne eigene Script-Blöcke, damit er auch in der HTML-Box funktioniert:
     * In der Kachel-Visualisierung über requestAction, sonst über den WebHook des Moduls.
     */
    private function ClickJs(string $ident, int $value): string
    {
        $url = '/hook/wetterpro' . $this->InstanceID . '?wpro_action=' . $ident . '&value=' . $value;
        return "this.disabled=true;this.style.opacity=.5;"
            . "if(typeof requestAction==='function'){requestAction('" . $ident . "'," . $value . ");}"
            . "else{var u='" . $url . "';try{if(window.location.protocol.indexOf('http')!==0&&window.parent&&window.parent.location){u=window.parent.location.origin+u;}}catch(e){}"
            . "fetch(u,{credentials:'include'}).catch(function(){var i=new Image();i.src=u;});}";
    }

    private function RiskRow(string $label, int $level): string
    {
        $col = ['#3fb950', '#8bc34a', '#ffc107', '#fb8c00', '#e53935'][max(0, min(4, $level))];
        return '<div class="row"><span>' . htmlspecialchars($label) . '</span><b style="color:' . $col . '">' . self::RISK_TEXT[max(0, min(4, $level))] . '</b></div>';
    }

    private function ProviderName(string $p): string
    {
        return ['openmeteo' => 'Open-Meteo', 'brightsky' => 'DWD MOSMIX', 'owm' => 'OpenWeatherMap', 'meteoblue' => 'meteoblue', 'tomorrow' => 'Tomorrow.io',
            'pirate' => 'Pirate Weather', 'visualcrossing' => 'Visual Crossing'][$p] ?? $p;
    }

    private function WeekdayDe(int $ts): string
    {
        return ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][(int) date('w', $ts)];
    }

    private function DateDe(int $ts): string
    {
        $days = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
        $months = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
        return $days[(int) date('w', $ts)] . ', ' . date('j', $ts) . '. ' . $months[(int) date('n', $ts) - 1];
    }
}
