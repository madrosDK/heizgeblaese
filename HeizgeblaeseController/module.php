<?php

class HeizgeblaeseController extends IPSModule
{
    // Betriebsarten: 0=AUS, 1=Manuell, 2=Zeitsteuerung.
    public function Create()
    {
        parent::Create();
        foreach (['PumpSwitch', 'WorkshopOut1', 'WorkshopOut2', 'WorkshopValve', 'WorkshopTemp',
                  'GarageOut1', 'GarageOut2', 'GarageValve', 'GarageTemp',
                  'WorkshopRoomTemp', 'GarageRoomTemp'] as $property) {
            $this->RegisterPropertyInteger($property, 0);
        }
        $this->RegisterPropertyInteger('WorkshopValveDefault', 100);
        $this->RegisterPropertyInteger('GarageValveDefault', 100);
        $this->RegisterPropertyInteger('RefreshSeconds', 10);
        $this->RegisterPropertyInteger('PumpSupplyTemp', 0);
        $this->RegisterPropertyInteger('PumpReturnTemp', 0);
        $this->RegisterPropertyBoolean('PumpWatchdog', true);
        $this->RegisterPropertyString('Fans', '[]');
        // Persistente, einmalige Vorheizauftraege je Geblaese.
        $this->RegisterAttributeString('PreheatPlans', '{}');
        $this->RegisterAttributeString('FrostActive', '{}');
        $this->RegisterTimer('Refresh', 0, 'HGC_Refresh($_IPS[\'TARGET\']);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->SetupProfiles();
        foreach ($this->GetFans() as $index => $fan) {
            $key = $fan['Key'];
            $label = $fan['Name'];
            // Eigene Steuervariablen gehoeren direkt in den jeweiligen
            // Geraetebereich. Bestehende IDs samt Archiv und Aktion erhalten.
            $group = $this->EnsureDummy('Group' . $key, $label, $this->InstanceID,
                10 + $index * 10);
            $modeExists = $this->FindManagedVariable($key . 'Mode', $group) !== false;
            $this->EnsureFanControl($group, $key . 'Mode', 'Betriebsart', 1,
                'HGC.Mode', 10, true);
            if (!$modeExists || GetValueInteger($this->ManagedVariableID($key . 'Mode')) === 3) {
                // Historischen, unimplementierten AUTO-Modus sicher auf AUS migrieren.
                SetValueInteger($this->ManagedVariableID($key . 'Mode'), 0);
            }
            $this->EnsureFanControl($group, $key . 'Stage', 'Luefterstufe', 1,
                'HGC.Stage', 20, true);
            $this->EnsureFanControl($group, $key . 'ActiveWindow', 'Aktives Zeitfenster', 3,
                '', 40, false);
            $this->MigratePreheatVariable($key);
            $this->EnsureFanControl($group, $key . 'Frost', 'Frostschutz', 0, '~Switch', 35, true);
            IPS_SetVariableCustomProfile($this->ManagedVariableID($key . 'Frost'), '~Switch');
            $this->EnsureFanControl($group, $key . 'Preheat', 'Vorheizen', 0,
                '~Switch', 30, true);
            IPS_SetVariableCustomProfile($this->ManagedVariableID($key . 'Preheat'), '~Switch');
            $plans = $this->GetPreheatPlans();
            SetValueBoolean($this->ManagedVariableID($key . 'Preheat'), isset($plans[$key]));
            $this->BuildWebfront($key, $label, $index);
        }
        // Auch die modulinternen Diagnosewerte liegen direkt in ihrem Bereich.
        $pumpGroup = $this->EnsureDummy('GroupPump', 'Gemeinsame Pumpe', $this->InstanceID, 30);
        $this->EnsurePumpControl($pumpGroup, 'PumpDiagnostic', 'Pumpendiagnose', 20);
        $this->EnsurePumpControl($pumpGroup, 'LastError', 'Letzter Fehler', 30);
        $this->BuildPumpWebfront();
        $this->CleanupRemovedFans();
        $this->CleanupLegacyObjects();
        $this->SetBuffer('LastConfiguredFans', json_encode($this->GetFans()));
        $this->DeleteLegacyChild($this->InstanceID, 'PumpRunning');
        // Betriebs-Sollwerte nicht durch Konfigurationsspeicherung zuruecksetzen.
        // Beim Speichern oder Neustart keine Relais/Aktoren schalten.
        // Der Timer uebernimmt anschliessend die zeitabhaengige Regelung.
        $this->SetTimerInterval('Refresh', max(2, min(3600, $this->ReadPropertyInteger('RefreshSeconds'))) * 1000);
    }

    // IDs aus der alten Installation bleiben erhalten; bei einer Neuinstallation
    // entstehen ohne Eintraege KEINE vorgegebenen Werkstatt/Garage-Objekte.
    private function GetFans()
    {
        $configured = json_decode($this->ReadPropertyString('Fans'), true);
        $fans = [];
        if (is_array($configured)) {
            foreach ($configured as $fan) {
                if (!is_array($fan)) { continue; }
                $key = (string) ($fan['Key'] ?? '');
                if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,30}$/', $key)) { continue; }
                if (isset($fans[$key])) { continue; }
                $fan['Key'] = $key;
                $fan['Name'] = trim((string) ($fan['Name'] ?? $key)) ?: $key;
                foreach (['Out1', 'Out2', 'Valve', 'Temp', 'ReturnTemp', 'RoomTemp', 'Valve1', 'Valve2', 'Valve3', 'PreheatStage', 'Preheat2Stage'] as $field) {
                    $fan[$field] = (int) ($fan[$field] ?? 0);
                }
                foreach ([1, 2, 3] as $stage) { $fan['Valve' . $stage] = max(0, min(100, $fan['Valve' . $stage])); }
                $fan['FrostOn'] = (float) ($fan['FrostOn'] ?? 5.0);
                $fan['FrostOff'] = (float) ($fan['FrostOff'] ?? 10.0);
                $fan['PreheatFrom'] = (string) ($fan['PreheatFrom'] ?? '06:00');
                $fan['PreheatTo'] = (string) ($fan['PreheatTo'] ?? '08:00');
                $fan['PreheatStage'] = max(1, min(3, (int) ($fan['PreheatStage'] ?: 1)));
                // Zweite Phase beginnt nahtlos am Ende der ersten Phase.
                $fan['Preheat2To'] = (string) ($fan['Preheat2To'] ?? '18:00');
                $fan['Preheat2Stage'] = max(1, min(3, (int) ($fan['Preheat2Stage'] ?: 1)));
                $fans[$key] = $fan;
            }
        }
        // Einmalige Migrationsansicht fuer bestehende v2.1 Installationen.
        // Nach Speichern der Liste ist ausschliesslich Fans massgeblich.
        if (count($fans) === 0 && $this->ReadPropertyString('Fans') === '[]') {
            foreach (['Workshop' => 'Werkstatt', 'Garage' => 'Garage'] as $key => $name) {
                $oldGroup = @IPS_GetObjectIDByIdent('Group' . $key, $this->InstanceID);
                if ($oldGroup === false) { continue; }
                $fan = ['Key' => $key, 'Name' => $name];
                foreach (['Out1','Out2','Valve','Temp','RoomTemp'] as $field) {
                    $fan[$field] = $this->ReadPropertyInteger($key . $field);
                }
                foreach ([1,2,3] as $stage) {
                    $old = @IPS_GetObjectIDByIdent($key . 'Preset' . $stage . 'Valve', $this->InstanceID);
                    $fan['Valve' . $stage] = $old === false ? 100 : GetValueInteger($old);
                }
                $fans[$key] = $fan;
            }
        }
        return array_values($fans);
    }

    public function GetConfigurationForm()
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        $form['elements'][1]['values'] = $this->GetFans();
        return json_encode($form);
    }

    private function Fan($key)
    {
        foreach ($this->GetFans() as $fan) { if ($fan['Key'] === $key) { return $fan; } }
        throw new Exception('Heizgeblaese nicht konfiguriert: ' . $key);
    }

    private function FanProperty($key, $field)
    {
        $fan = $this->Fan($key);
        return (int) ($fan[$field] ?? 0);
    }

    // Entfernte Geraete nur aus den vom Modul verwalteten Objekten bereinigen.
    // Unbekannte eigene Kinder der Benutzer bleiben bestehen.
    private function CleanupRemovedFans()
    {
        $previous = json_decode($this->GetBuffer('LastConfiguredFans'), true);
        if (!is_array($previous)) { return; }
        $active = array_column($this->GetFans(), 'Key');
        foreach ($previous as $fan) {
            $key = (string) ($fan['Key'] ?? '');
            if ($key === '' || in_array($key, $active, true)) { continue; }
            $group = @IPS_GetObjectIDByIdent('Group' . $key, $this->InstanceID);
            // Sicherheitsorientiert: bei bereits aktivem Geblaese nicht automatisch
            // dessen Ausgaenge trennen oder den Plan loeschen. Fehler anzeigen.
            if ((int) ($fan['Out1'] ?? 0) > 0 && (int) ($fan['Out2'] ?? 0) > 0) {
                try {
                    if (GetValueBoolean((int) $fan['Out1']) || GetValueBoolean((int) $fan['Out2'])) {
                        $this->Error('Heizgeblaese ' . $key . ' noch aktiv: bitte vor Entfernen ausschalten.');
                        continue;
                    }
                } catch (Throwable $e) { continue; }
            }
            if ($group !== false) {
                $schedule = @IPS_GetObjectIDByIdent('Group' . $key . 'Schedule', $group);
                if ($schedule !== false) {
                    $this->DeleteLegacyChild($schedule, 'Weekplan');
                    $this->DeleteLegacyChild($group, 'Group' . $key . 'Schedule');
                }
                foreach (['Mode','Stage','ActiveWindow','Preheat','Frost','ValvePosition','TemperatureFloat','ReturnTemperature','RoomTemperature'] as $suffix) {
                    $this->DeleteLegacyChild($group, 'L_' . $key . $suffix);
                }
                foreach (['Mode','Stage','ActiveWindow','Preheat','Frost'] as $suffix) {
                    $this->DeleteLegacyChild($group, $key . $suffix);
                }
                $this->DeleteLegacyChild($this->InstanceID, 'Group' . $key);
            }
            foreach (['Mode','Stage','ActiveWindow','Preheat','Frost'] as $suffix) {
                $this->DeleteLegacyChild($this->InstanceID, $key . $suffix);
            }
            $this->SetBuffer($key . 'DemandStage', '0');
            $this->SetBuffer($key . 'ScheduleOverride', '');
            $states = $this->FrostStates();
            unset($states[$key]);
            $this->SaveFrostStates($states);
            $plans = $this->GetPreheatPlans();
            if (isset($plans[$key])) { unset($plans[$key]); $this->SavePreheatPlans($plans); }
        }
    }

    // Einmalige Migration des bisherigen Integer-Schalters in eine Boolean-Variable.
    // Der eigentliche Vorheizauftrag liegt separat im Attribut PreheatPlans und bleibt erhalten.
    private function MigratePreheatVariable($key)
    {
        $ident = $key . 'Preheat';
        $old = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        if ($old === false) { return; }
        if (IPS_GetVariable($old)['VariableType'] === 0) { return; }
        // Nur den eigenen WebFront-Link entfernen; keine anderen Objekte anfassen.
        $group = @IPS_GetObjectIDByIdent('Group' . $key, $this->InstanceID);
        if ($group !== false) {
            $link = @IPS_GetObjectIDByIdent('L_' . $ident, $group);
            if ($link !== false && IPS_GetObject($link)['ObjectType'] === 6) {
                IPS_DeleteLink($link);
            }
        }
        // Andere Verweise auf die alte Variable werden bewusst nicht geloescht.
        // Bei vorhandenen externen Links muss zuerst die Migration geklaert werden.
        foreach (IPS_GetLinkList() as $linkID) {
            if (IPS_GetLink($linkID)['TargetID'] === $old) {
                throw new Exception('Vorheizen: externe Verknuepfung auf alte Variable ' . $old
                    . ' vorhanden. Bitte Link vor der Umstellung pruefen: ' . $linkID);
            }
        }
        IPS_DeleteVariable($old);
    }

    private function SetupProfiles()
    {
        if (!IPS_VariableProfileExists('HGC.Stage')) {
            IPS_CreateVariableProfile('HGC.Stage', 1);
        }
        IPS_SetVariableProfileValues('HGC.Stage', 0, 3, 1);
        foreach ([0 => ['AUS', 0x888888], 1 => ['Stufe 1', 0x70B8FF],
                  2 => ['Stufe 2', 0x4CDE9B], 3 => ['Stufe 3', 0xFF9D47]] as $index => $entry) {
            IPS_SetVariableProfileAssociation('HGC.Stage', $index, $entry[0], '', $entry[1]);
        }
        if (!IPS_VariableProfileExists('HGC.Mode')) {
            IPS_CreateVariableProfile('HGC.Mode', 1);
        }
        IPS_SetVariableProfileValues('HGC.Mode', 0, 2, 1);
        // AUTO-Assoziation nur dann entfernen, wenn sie im bestehenden Profil
        // tatsaechlich vorhanden ist. IP-Symcon meldet sonst eine Warnung und
        // bricht ApplyChanges bei Fehlerbehandlung ab.
        $modeProfile = IPS_GetVariableProfile('HGC.Mode');
        foreach ($modeProfile['Associations'] as $association) {
            if ((int) $association['Value'] === 3) {
                IPS_SetVariableProfileAssociation('HGC.Mode', 3, '', '', -1);
                break;
            }
        }
        foreach ([0 => 'AUS', 1 => 'Manuell', 2 => 'Zeitsteuerung'] as $index => $caption) {
            IPS_SetVariableProfileAssociation('HGC.Mode', $index, $caption, '', 0);
        }
        if (!IPS_VariableProfileExists('HGC.ValvePercent')) {
            IPS_CreateVariableProfile('HGC.ValvePercent', 1);
        }
        IPS_SetVariableProfileValues('HGC.ValvePercent', 0, 100, 5);
        IPS_SetVariableProfileText('HGC.ValvePercent', '', ' %');
    }

    public function RequestAction($Ident, $Value)
    {
        foreach ($this->GetFans() as $fan) {
            $key = $fan['Key'];
            if ($Ident === $key . 'Mode') { $this->SetMode($key, (int) $Value); return; }
            if ($Ident === $key . 'Stage') { $this->SetStage($key, (int) $Value); return; }
            if ($Ident === $key . 'Preheat') { $this->SetPreheat($key, (bool) $Value); return; }
            if ($Ident === $key . 'Frost') { $this->SetFrost($key, (bool) $Value); return; }
        }
        throw new Exception('Unbekannte Aktion: ' . $Ident);
    }

    private function CheckKey($key)
    {
        $this->Fan($key);
    }

    private function VariableID($property)
    {
        // Nur PumpSwitch ist eine eigenstaendige Instanzeigenschaft.
        // Geraetespezifische IDs liegen seit v2.2 ausschliesslich in Fans.
        // ReadPropertyInteger() auf z.B. WorkshopOut1 waere bei neuen
        // Geraetekennungen nicht gueltig und erzeugt PHP-Warnungen.
        if ($property === 'PumpSwitch') {
            $id = $this->ReadPropertyInteger('PumpSwitch');
        } else {
            $id = 0;
            foreach ($this->GetFans() as $fan) {
                foreach (['Out1', 'Out2', 'Valve'] as $field) {
                    if ($property === $fan['Key'] . $field) {
                        $id = (int) $fan[$field];
                        break 2;
                    }
                }
            }
        }
        if ($id <= 0 || !IPS_VariableExists($id)) {
            throw new Exception('Variable nicht konfiguriert: ' . $property);
        }
        return $id;
    }

    private function ReadBool($property)
    {
        $id = $this->VariableID($property);
        if (IPS_GetVariable($id)['VariableType'] !== 0) {
            throw new Exception($property . ' muss Boolean sein.');
        }
        return GetValueBoolean($id);
    }

    private function ReadValve($key)
    {
        $id = $this->VariableID($key . 'Valve');
        return (int) round((float) GetValue($id));
    }

    private function Write($property, $value)
    {
        $id = $this->VariableID($property);
        $type = IPS_GetVariable($id)['VariableType'];
        if ($type === 0) {
            $value = (bool) $value;
        } elseif ($type === 1) {
            $value = (int) $value;
        } elseif ($type === 2) {
            $value = (float) $value;
        } else {
            throw new Exception('Ungeeigneter Variablentyp: ' . $property);
        }
        $result = RequestAction($id, $value);
        if ($result === false) {
            throw new Exception('Schaltaktion fehlgeschlagen: ' . $property . ' (ID ' . $id . ')');
        }
    }

    private function WriteIfDifferent($property, $value)
    {
        $id = $this->VariableID($property);
        $current = GetValue($id);
        if (is_bool($value) ? ((bool) $current === $value) : (abs((float) $current - (float) $value) < 0.01)) {
            return;
        }
        $this->Write($property, $value);
    }

    private function CurrentStage($key)
    {
        return ($this->ReadBool($key . 'Out1') ? 1 : 0) + ($this->ReadBool($key . 'Out2') ? 2 : 0);
    }

    private function GetMode($key)
    {
        return GetValueInteger($this->ManagedVariableID($key . 'Mode'));
    }

    private function GetPreheatPlans()
    {
        $plans = json_decode($this->ReadAttributeString('PreheatPlans'), true);
        return is_array($plans) ? $plans : [];
    }

    private function SavePreheatPlans($plans)
    {
        $this->WriteAttributeString('PreheatPlans', json_encode($plans));
    }

    private function ParsePreheatTime($value)
    {
        if (!preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/', $value, $match)) {
            throw new Exception('Vorheizzeit muss HH:MM sein (00:00 bis 23:59).');
        }
        return (int) $match[1] * 3600 + (int) $match[2] * 60;
    }

    // Einmalig fuer morgen planen, ohne den regulaeren Wochenplan zu veraendern.
    public function SetPreheat($key, $enabled)
    {
        $fan = $this->Fan($key);
        $plans = $this->GetPreheatPlans();
        if (!$enabled) {
            if (isset($plans[$key])) {
                // Bei Abbruch einer bereits laufenden Vorheizung zum aktuellen Modus zurueck.
                $old = $plans[$key];
                unset($plans[$key]);
                $this->SavePreheatPlans($plans);
                SetValueBoolean($this->ManagedVariableID($key . 'Preheat'), false);
                if (!empty($old['started'])) {
                    $this->RestoreAfterPreheat($key, $old);
                }
            }
            return;
        }
        $from = $this->ParsePreheatTime($fan['PreheatFrom']);
        $switch = $this->ParsePreheatTime($fan['PreheatTo']);
        $to = $this->ParsePreheatTime($fan['Preheat2To']);
        // Zwei aufeinanderfolgende Phasen am selben Kalendertag.
        // Keine stillschweigende Uebernacht-Verlaengerung.
        if (!($from < $switch && $switch < $to)) {
            throw new Exception('Vorheizen: Beginn Phase 1 < Wechsel zu Phase 2 < Ende Phase 2 erforderlich.');
        }
        $date = date('Y-m-d', strtotime('tomorrow'));
        $midnight = strtotime($date . ' 00:00:00');
        $plans[$key] = [
            'start' => $midnight + $from,
            'switch' => $midnight + $switch,
            'end' => $midnight + $to,
            'stage' => (int) $fan['PreheatStage'],
            'stage2' => (int) $fan['Preheat2Stage'],
            'date' => $date, 'started' => false, 'restoreStage' => 0
        ];
        $this->SavePreheatPlans($plans);
        SetValueBoolean($this->ManagedVariableID($key . 'Preheat'), true);
    }

    private function RestoreAfterPreheat($key, $plan)
    {
        $mode = $this->GetMode($key);
        if ($mode === 1) {
            $stage = max(0, min(3, (int) ($plan['restoreStage'] ?? 0)));
            $this->ApplyOutput($key, $stage, $stage > 0 ? $this->FanProperty($key, 'Valve' . $stage) : 0);
        } elseif ($mode === 2) {
            // Bestehende Zeitsteuerung sofort wieder uebernehmen.
            $this->EvaluateSchedules();
        } else {
            $this->ApplyOutput($key, 0, 0);
        }
    }

    // Diese Routine wird auch bei Modus AUS und Manuell aufgerufen.
    // Nur im vorher geplanten einmaligen Zeitfenster uebersteuert sie den Modus.
    private function EvaluatePreheat()
    {
        $plans = $this->GetPreheatPlans();
        $now = time();
        $changed = false;
        foreach ($this->GetFans() as $fan) {
            $key = $fan['Key'];
            if (!isset($plans[$key])) { continue; }
            $plan = $plans[$key];
            if ($now >= (int) $plan['end']) {
                unset($plans[$key]);
                $changed = true;
                SetValueBoolean($this->ManagedVariableID($key . 'Preheat'), false);
                try {
                    if (!empty($plan['started'])) { $this->RestoreAfterPreheat($key, $plan); }
                } catch (Throwable $e) { $this->Error('Vorheizen ' . $key . ': ' . $e->getMessage()); }
                continue;
            }
            if ($now < (int) $plan['start']) { continue; }
            try {
                if (empty($plan['started'])) {
                    $plan['restoreStage'] = $this->GetMode($key) === 1 ? $this->CurrentStage($key) : 0;
                    $plan['started'] = true;
                    $plans[$key] = $plan;
                    $changed = true;
                    // Vor Schaltbefehlen sichern, damit ein Neustart nicht neu plant.
                    $this->SavePreheatPlans($plans);
                }
                // Alte bereits geplante v2.7-Auftraege ohne zweite Phase
                // bleiben bis zu ihrem Ende unveraendert gueltig.
                $stage = isset($plan['switch'], $plan['stage2']) && $now >= (int) $plan['switch']
                    ? max(1, min(3, (int) $plan['stage2']))
                    : max(1, min(3, (int) $plan['stage']));
                $valve = $this->FanProperty($key, 'Valve' . $stage);
                if ($this->CurrentStage($key) !== $stage || $this->ReadValve($key) !== $valve) {
                    $this->ApplyOutput($key, $stage, $valve);
                }
            } catch (Throwable $e) {
                $this->Error('Vorheizen ' . $key . ': ' . $e->getMessage());
            }
        }
        if ($changed) { $this->SavePreheatPlans($plans); }
    }

    private function PreheatIsActive($key)
    {
        $plans = $this->GetPreheatPlans();
        if (!isset($plans[$key])) { return false; }
        $now = time();
        return $now >= (int) $plans[$key]['start'] && $now < (int) $plans[$key]['end'];
    }

    public function SetMode($key, $mode)
    {
        $this->CheckKey($key);
        if ($mode < 0 || $mode > 2) {
            throw new Exception('Betriebsmodus ausserhalb 0..2.');
        }
        $id = $this->ManagedVariableID($key . 'Mode');
        if (GetValueInteger($id) === $mode) {
            return;
        }
        try {
            // Umschalten aus Manuell/Zeit: aus Sicherheitsgruenden erst abschalten.
            if (!$this->PreheatIsActive($key)) { $this->ApplyOutput($key, 0, 0); }
            SetValueInteger($id, $mode);
            $this->SetBuffer($key . 'ScheduleOverride', '');
            if ($mode === 2 && !$this->PreheatIsActive($key)) {
                $this->EvaluateSchedules();
            } else {
                SetValueString($this->ManagedVariableID($key . 'ActiveWindow'), '');
            }
            $this->UpdateScheduleVisibility($key);
            $this->RefreshStatus();
            $this->ClearError();
        } catch (Throwable $e) {
            $this->Error($e->getMessage());
            throw $e;
        }
    }

    public function SetStage($key, $stage)
    {
        $this->CheckKey($key);
        if ($stage < 0 || $stage > 3) {
            throw new Exception('Ungueltige Geblaesestufe.');
        }
        $mode = $this->GetMode($key);
        // Auch aus AUS direkt eine Stufe waehlen koennen: dabei auf Manuell wechseln.
        // In Zeitsteuerung bleibt die temporaere Uebersteuerung bis zum naechsten
        // Schaltpunkt erhalten. Vorheizauftraege werden nicht veraendert.
        if ($mode !== 1 && $mode !== 2) {
            $this->SetMode($key, 1);
            $mode = 1;
        }
        try {
            $target = $stage > 0 ? $this->FanProperty($key, 'Valve' . $stage) : 0;
            if ($mode === 2) {
                // Nur bis zum naechsten tatsaechlichen Schaltpunkt des Wochenplans.
                $state = $this->FindWindow($key, time());
                $signature = $state === null ? 'none' : $state['Signature'];
                $this->SetBuffer($key . 'ScheduleOverride', json_encode([
                    'Signature' => $signature, 'Stage' => $stage, 'Valve' => $target
                ]));
            }
            $this->ApplyOutput($key, $stage, $stage > 0 ? $target : 0);
            $this->ClearError();
        } catch (Throwable $e) {
            $this->Error($e->getMessage());
            throw $e;
        }
    }

    private function ApplyOutput($key, $stage, $valve)
    {
        $this->CheckKey($key);
        $stage = max(0, min(3, (int) $stage));
        $valve = $stage > 0 ? max(0, min(100, (int) $valve)) : 0;
        $old = $this->CurrentStage($key);
        // Gewuenschte Stufe puffern: MQTT-Rueckmeldungen koennen verzoegert eintreffen.
        if ($stage > 0) {
            $this->SetBuffer($key . 'DemandStage', (string) $stage);
        }
        if ($stage > 0) {
            // Vor jedem Relais-EIN Pumpe anfordern, Ventil auf Ziel bringen.
            $this->WriteIfDifferent('PumpSwitch', true);
            // Nachweisbare Pumpenrueckmeldung kann bei MQTT asynchron eintreffen.
            // Hier ist nur die erfolgreiche Schaltanforderung sichergestellt.
            $this->WriteIfDifferent($key . 'Valve', $this->IsFrostActive($key) ? 100 : $valve);
        }
        // Erst abfallende Ausgaenge, dann anziehende (kein Zwischenzustand Stufe 3 bei 1->2).
        foreach ([1, 2] as $output) {
            $bit = $output === 1 ? 1 : 2;
            if (($old & $bit) && !($stage & $bit)) {
                $this->Write($key . 'Out' . $output, false);
            }
        }
        foreach ([1, 2] as $output) {
            $bit = $output === 1 ? 1 : 2;
            if (!($old & $bit) && ($stage & $bit)) {
                $this->Write($key . 'Out' . $output, true);
            }
        }
        if ($stage === 0) {
            if (!$this->IsFrostActive($key)) { $this->WriteIfDifferent($key . 'Valve', 0); }
        }
        if ($stage === 0) {
            $this->SetBuffer($key . 'DemandStage', '0');
        }
        // Auch bei bereits ausgeschalteten Geblaesen Pumpenstatus zyklisch pruefen.
        $this->ReconcilePump();
        SetValueInteger($this->ManagedVariableID($key . 'Stage'), $this->CurrentStage($key));
        $this->RefreshStatus();
    }

    // IP-Symcon-Wochenplan ist die alleinige Quelle der Zeitsteuerung.
    // Aktionen 1..3 verwenden die jeweiligen Ventil-Sollwerte.
    // Aktion 0 ist AUS. Ohne Schaltpunkt gilt AUS; bei Tageswechsel wird der
    // letzte Schaltpunkt der Vortage beruecksichtigt (ueber Mitternacht).
    private function FindWindow($key, $now)
    {
        $group = @IPS_GetObjectIDByIdent('Group' . $key, $this->InstanceID);
        if ($group === false) { return null; }
        $scheduleGroup = @IPS_GetObjectIDByIdent('Group' . $key . 'Schedule', $group);
        if ($scheduleGroup === false) { return null; }
        $id = @IPS_GetObjectIDByIdent('Weekplan', $scheduleGroup);
        if ($id === false || !IPS_EventExists($id)) {
            return null;
        }
        $schedule = IPS_GetEvent($id);
        if (empty($schedule['EventActive'])) {
            return null;
        }
        $groups = $schedule['ScheduleGroups'] ?? [];
        // Bis zu 7 Tage zurueck, damit Schaltpunkte ueber Mitternacht wirken.
        for ($back = 0; $back < 7; $back++) {
            $date = strtotime('-' . $back . ' day', strtotime(date('Y-m-d', $now)));
            $daymask = 1 << ((int) date('N', $date) - 1);
            $limit = $back === 0 ? ((int) date('G', $now) * 3600 + (int) date('i', $now) * 60 + (int) date('s', $now)) : 86400;
            $bestTime = -1;
            $action = null;
            $bestPoint = -1;
            foreach ($groups as $group) {
                if (((int) ($group['Days'] ?? 0) & $daymask) === 0) {
                    continue;
                }
                foreach (($group['Points'] ?? []) as $point) {
                    $t = (int) ($point['Start']['Hour'] ?? 0) * 3600
                        + (int) ($point['Start']['Minute'] ?? 0) * 60
                        + (int) ($point['Start']['Second'] ?? 0);
                    if ($t <= $limit && $t >= $bestTime) {
                        $bestTime = $t;
                        $action = (int) ($point['ActionID'] ?? 0);
                        $bestPoint = (int) ($point['ID'] ?? $point['PointID'] ?? 0);
                    }
                }
            }
            if ($action !== null) {
                // Signatur wechselt bei jedem Zeit-Schaltpunkt, auch AUS -> AUS.
                $signature = date('Y-m-d', $date) . ':' . $bestTime . ':' . $action . ':' . $bestPoint;
                if ($action < 1 || $action > 3) {
                    return ['Stage' => 0, 'Valve' => 0, 'Text' => 'AUS (Wochenplan)', 'Signature' => $signature];
                }
                $stage = $action;
                $valve = $this->FanProperty($key, 'Valve' . $action);
                return ['Stage' => $stage, 'Valve' => $valve,
                    'Text' => 'Stufe ' . $action . ' (Wochenplan)', 'Signature' => $signature];
            }
        }
        return null;
    }

    private function EnsureWeekplan($key, $parent)
    {
        $id = @IPS_GetObjectIDByIdent('Weekplan', $parent);
        $fresh = $id === false;
        if ($fresh) {
            $id = IPS_CreateEvent(2);
            IPS_SetParent($id, $parent);
            IPS_SetIdent($id, 'Weekplan');
            IPS_SetName($id, 'Wochenplan');
            IPS_SetPosition($id, 10);
            for ($day = 1; $day <= 7; $day++) {
                IPS_SetEventScheduleGroup($id, $day, 1 << ($day - 1));
            }
        }

        // Aktuelle IP-Symcon-Versionen erlauben neue Aktionen nur mit ID > 0.
        // Bestehende Stufen behalten die IDs 1 bis 3. AUS bekommt ID 4,
        // damit es im grafischen Wochenplan als letzte Aktion erscheint.
        foreach ([1 => 0x2879C8, 2 => 0x39A672, 3 => 0xE6A23C] as $index => $color) {
            IPS_SetEventScheduleAction($id, $index, 'Stufe ' . $index, $color,
                'HGC_Refresh(' . $this->InstanceID . ');');
        }
        IPS_SetEventScheduleAction($id, 4, 'AUS', 0x777777,
            'HGC_Refresh(' . $this->InstanceID . ');');

        // Migration nur der frueheren AUS-Schaltpunkte (ID 0):
        // Gruppen, Zeiten und alle Stufe-1/2/3-Schaltpunkte bleiben erhalten.
        // Ein Fehlschlag muss sichtbar sein, um nicht unbemerkt Heizzeiten
        // zu veraendern. Eine erneute Konfigurationsanwendung ist sicher.
        $event = IPS_GetEvent($id);
        foreach (($event['ScheduleGroups'] ?? []) as $group) {
            $groupID = (int) ($group['ID'] ?? -1);
            foreach (($group['Points'] ?? []) as $point) {
                if ((int) ($point['ActionID'] ?? -1) !== 0) {
                    continue;
                }
                $pointID = (int) ($point['ID'] ?? $point['PointID'] ?? -1);
                if ($groupID < 0 || $pointID < 0) {
                    throw new Exception('Wochenplan: alter AUS-Schaltpunkt konnte nicht eindeutig zugeordnet werden.');
                }
                $start = $point['Start'] ?? [];
                $ok = IPS_SetEventScheduleGroupPoint($id, $groupID, $pointID,
                    (int) ($start['Hour'] ?? 0), (int) ($start['Minute'] ?? 0),
                    (int) ($start['Second'] ?? 0), 4);
                if (!$ok) {
                    throw new Exception('Wochenplan: AUS-Schaltpunkt ' . $pointID . ' konnte nicht migriert werden.');
                }
            }
        }

        // Vorhandene Alt-Aktion 0 nur loeschen, wenn sie wirklich existiert.
        // Keine neuen Aktionen mit ID 0 anlegen; keine Stufen verschieben.
        if (!$this->ScheduleUsesAction($id, 0)) {
            $event = IPS_GetEvent($id);
            foreach (($event['ScheduleActions'] ?? []) as $action) {
                if ((int) ($action['ID'] ?? -1) === 0) {
                    IPS_SetEventScheduleAction($id, 0, '', 0, '');
                    break;
                }
            }
        }
        if ($fresh) {
            IPS_SetEventActive($id, true);
        }
        return $id;
    }

    public function EvaluateSchedules()
    {
        foreach ($this->GetFans() as $fan) {
            $key = $fan['Key'];
            if ($this->GetMode($key) !== 2 || $this->PreheatIsActive($key)) {
                continue;
            }
            try {
                $window = $this->FindWindow($key, time());
                $signature = $window === null ? 'none' : $window['Signature'];
                $stage = $window === null ? 0 : $window['Stage'];
                $valve = $window === null ? 0 : $window['Valve'];
                $text = $window === null ? 'AUS (kein Schaltpunkt)' : $window['Text'];
                $override = json_decode($this->GetBuffer($key . 'ScheduleOverride'), true);
                if (is_array($override)) {
                    if (($override['Signature'] ?? null) === $signature) {
                        $stage = max(0, min(3, (int) ($override['Stage'] ?? 0)));
                        $valve = $stage > 0 ? max(0, min(100, (int) ($override['Valve'] ?? 0))) : 0;
                        $text = 'Manuelle Uebersteuerung bis zum naechsten Schaltpunkt';
                    } else {
                        $this->SetBuffer($key . 'ScheduleOverride', '');
                    }
                }
                $actual = $this->CurrentStage($key);
                $needChange = $actual !== $stage;
                if (!$needChange && $this->FanProperty($key, 'Valve') > 0) {
                    $needChange = $this->ReadValve($key) !== ($this->IsFrostActive($key) ? 100 : $valve);
                }
                if ($needChange) {
                    $this->ApplyOutput($key, $stage, $valve);
                }
                        SetValueString($this->ManagedVariableID($key . 'ActiveWindow'), $text);
                $this->ClearError();
            } catch (Throwable $e) {
                try {
                    $this->ApplyOutput($key, 0, 0);
                } catch (Throwable $inner) {
                    $this->Error($key . ': Sicherheitsabschaltung fehlgeschlagen: ' . $inner->getMessage());
                }
                $this->Error($key . ': ' . $e->getMessage());
            }
        }
    }

    private function ClearError()
    {
        SetValueString($this->ManagedVariableID('LastError'), '');
    }

    private function Error($message)
    {
        $this->SendDebug('Fehler', $message, 0);
        SetValueString($this->ManagedVariableID('LastError'), $message);
    }

    private function RefreshStatus()
    {
        foreach ($this->GetFans() as $fan) {
            $key = $fan['Key'];
            try {
                $stage = $this->CurrentStage($key);
                SetValueInteger($this->ManagedVariableID($key . 'Stage'), $stage);
            } catch (Throwable $e) {
            }
        }
        $this->ReconcilePump();
    }

    // Modulvariablen bleiben direkt unter dem Controller, damit EnableAction/RequestAction
    // wie zuvor funktionieren. Sichtbare Links werden in Dummy-Modulen gruppiert.
    // Bestehende Modulvariablen nur verschieben, niemals duplizieren.
    // Vorhandene Variablen-IDs, Archive und native Modul-Aktionen bleiben erhalten.
    private function FindManagedVariable($ident, $group)
    {
        $id = @IPS_GetObjectIDByIdent($ident, $group);
        if ($id !== false && IPS_GetObject($id)['ObjectType'] === 2) { return $id; }
        $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        if ($id !== false && IPS_GetObject($id)['ObjectType'] === 2) { return $id; }
        return false;
    }

    private function ManagedVariableID($ident)
    {
        $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        if ($id !== false && IPS_GetObject($id)['ObjectType'] === 2) { return $id; }
        foreach ($this->GetFans() as $fan) {
            $group = @IPS_GetObjectIDByIdent('Group' . $fan['Key'], $this->InstanceID);
            if ($group === false) { continue; }
            $id = @IPS_GetObjectIDByIdent($ident, $group);
            if ($id !== false && IPS_GetObject($id)['ObjectType'] === 2) { return $id; }
        }
        $pump = @IPS_GetObjectIDByIdent('GroupPump', $this->InstanceID);
        if ($pump !== false) {
            $id = @IPS_GetObjectIDByIdent($ident, $pump);
            if ($id !== false && IPS_GetObject($id)['ObjectType'] === 2) { return $id; }
        }
        throw new Exception('Modulvariable fehlt: ' . $ident);
    }

    private function EnsureFanControl($group, $ident, $name, $type, $profile, $position, $action)
    {
        $id = $this->FindManagedVariable($ident, $group);
        if ($id === false) {
            if ($type === 0) { $this->RegisterVariableBoolean($ident, $name, $profile, $position); }
            elseif ($type === 1) { $this->RegisterVariableInteger($ident, $name, $profile, $position); }
            elseif ($type === 3) { $this->RegisterVariableString($ident, $name, $profile, $position); }
            else { throw new Exception('Unbekannter Variablentyp: ' . $type); }
            if ($action) { $this->EnableAction($ident); }
            $id = $this->GetIDForIdent($ident);
        }
        if (IPS_GetVariable($id)['VariableType'] !== $type) {
            throw new Exception('Unerwarteter Typ bei ' . $ident . ', ID ' . $id);
        }
        IPS_SetParent($id, $group);
        IPS_SetName($id, $name);
        IPS_SetPosition($id, $position);
        IPS_SetHidden($id, false);
    }

    private function EnsurePumpControl($group, $ident, $name, $position)
    {
        $id = $this->FindManagedVariable($ident, $group);
        if ($id === false) {
            $this->RegisterVariableString($ident, $name, '', $position);
            $id = $this->GetIDForIdent($ident);
        }
        IPS_SetParent($id, $group);
        IPS_SetName($id, $name);
        IPS_SetPosition($id, $position);
        IPS_SetHidden($id, false);
    }

    private function EnsureDummy($ident, $name, $parentID, $position)
    {
        $id = @IPS_GetObjectIDByIdent($ident, $parentID);
        if ($id === false) {
            $id = IPS_CreateInstance('{485D0419-BE97-4548-AA9C-C083EB82E61E}');
            IPS_SetParent($id, $parentID);
            IPS_SetIdent($id, $ident);
            IPS_ApplyChanges($id);
        }
        IPS_SetName($id, $name);
        IPS_SetPosition($id, $position);
        return $id;
    }

    private function EnsureLink($parent, $ident, $name, $target, $position)
    {
        $id = @IPS_GetObjectIDByIdent($ident, $parent);
        if ($id === false) {
            $id = IPS_CreateLink();
            IPS_SetParent($id, $parent);
            IPS_SetIdent($id, $ident);
        }
        IPS_SetName($id, $name);
        IPS_SetPosition($id, $position);
        IPS_SetLinkTargetID($id, $target);
    }

    // Nur vorhandene, passende Originalvariablen werden verlinkt.
    // Kein Duplikat, kein zwischengespeicherter Messwert und keine neue Archivserie.
    private function LinkOriginal($parent, $ident, $name, $property, $position, $allowedTypes)
    {
        $linkIdent = 'L_' . $ident;
        $old = @IPS_GetObjectIDByIdent($linkIdent, $parent);
        $target = 0;
        foreach ($this->GetFans() as $fan) {
            if (strpos($property, $fan['Key']) === 0) {
                $target = (int) ($fan[substr($property, strlen($fan['Key']))] ?? 0);
                break;
            }
        }
        if (in_array($property, ['PumpSwitch', 'PumpSupplyTemp', 'PumpReturnTemp'], true)) {
            $target = $this->ReadPropertyInteger($property);
        }
        if ($target > 0 && IPS_VariableExists($target)
            && in_array(IPS_GetVariable($target)['VariableType'], $allowedTypes, true)) {
            if ($old !== false && IPS_GetObject($old)['ObjectType'] !== 6) {
                $this->SendDebug('Link', 'Ident bereits durch anderes Objekt belegt: ' . $linkIdent, 0);
                return;
            }
            $this->EnsureLink($parent, $linkIdent, $name, $target, $position);
            IPS_SetHidden($this->GetIDForLink($parent, $linkIdent), false);
        } elseif ($old !== false) {
            // Bei nicht mehr zugeordneter Variable keinen veralteten Link anzeigen.
            IPS_SetHidden($old, true);
        }
    }

    private function GetIDForLink($parent, $ident)
    {
        return IPS_GetObjectIDByIdent($ident, $parent);
    }

    private function BuildWebfront($key, $label, $index)
    {
        $dummy = $this->EnsureDummy('Group' . $key, $label, $this->InstanceID,
            10 + $index * 10);
        // Bestehende alte Links zu den eigenen Variablen entfernen.
        // Die Originalvariablen stehen jetzt direkt in diesem Dummy-Modul.
        foreach (['Mode', 'Stage', 'Preheat', 'ActiveWindow'] as $suffix) {
            $this->DeleteLegacyChild($dummy, 'L_' . $key . $suffix);
        }
        // Die Ventil-Istposition wird nicht mehr im WebFront angezeigt.
        // Vorhandenen Link aus frueheren Versionen entfernen, niemals
        // die Originalvariable (sie bleibt fuer die Ventilsteuerung erhalten).
        $this->DeleteLegacyChild($dummy, 'L_' . $key . 'ValvePosition');
        // Der aktive interne Sollwert wird fuer die Regelung weiter benoetigt,
        // soll jedoch nicht als dritte Ventilanzeige im WebFront erscheinen.
        $oldActiveValveLink = @IPS_GetObjectIDByIdent('L_' . $key . 'ActiveValve', $dummy);
        if ($oldActiveValveLink !== false && IPS_GetObject($oldActiveValveLink)['ObjectType'] === 6) {
            IPS_DeleteLink($oldActiveValveLink);
        }
        // Originale Ventilposition nur zur Visualisierung verlinken.
        // Der Link selbst ist im WebFront deaktiviert, die Originalvariable
        // und die steuernde RequestAction bleiben unveraendert.
        $this->LinkOriginal($dummy, $key . 'ValveDisplay', 'Ventiloeffnung',
            $key . 'Valve', 60, [1, 2]);
        $valveDisplayLink = @IPS_GetObjectIDByIdent('L_' . $key . 'ValveDisplay', $dummy);
        if ($valveDisplayLink !== false && IPS_GetObject($valveDisplayLink)['ObjectType'] === 6) {
            IPS_SetDisabled($valveDisplayLink, true);
        }
        $this->LinkOriginal($dummy, $key . 'TemperatureFloat', 'Vorlauftemperatur',
            $key . 'Temp', 70, [2]);
        $this->LinkOriginal($dummy, $key . 'ReturnTemperature', 'Ruecklauftemperatur',
            $key . 'ReturnTemp', 75, [2]);
        $this->LinkOriginal($dummy, $key . 'RoomTemperature', 'Raumtemperatur',
            $key . 'RoomTemp', 80, [2]);

        // Alte Links auf kopierte Temperaturen duerfen nicht mehr sichtbar sein.
        foreach (['L_' . $key . 'Temperature', 'L_' . $key . 'TemperatureFloat',
                  'L_' . $key . 'RoomTemperature'] as $legacyLink) {
            // TemperatureFloat/RoomTemperature werden jetzt oben auf Originale umgestellt.
            if ($legacyLink === 'L_' . $key . 'TemperatureFloat'
                || $legacyLink === 'L_' . $key . 'RoomTemperature') { continue; }
            $id = @IPS_GetObjectIDByIdent($legacyLink, $dummy);
            if ($id !== false) { IPS_SetHidden($id, true); }
        }

        $scheduleDummy = $this->EnsureDummy('Group' . $key . 'Schedule', 'Zeitsteuerung', $dummy, 100);
        $this->EnsureWeekplan($key, $scheduleDummy);
        $this->UpdateScheduleVisibility($key);
    }

    private function UpdateScheduleVisibility($key)
    {
        $dummy = @IPS_GetObjectIDByIdent('Group' . $key . 'Schedule',
            $this->GetIDForIdent('Group' . $key));
        if ($dummy !== false) {
            IPS_SetHidden($dummy, $this->GetMode($key) !== 2);
        }
        $window = @IPS_GetObjectIDByIdent($key . 'ActiveWindow',
            $this->GetIDForIdent('Group' . $key));
        if ($window !== false) {
            IPS_SetHidden($window, $this->GetMode($key) !== 2);
        }
    }

    // Nur eindeutig identifizierte, vom Modul erzeugte Altobjekte entfernen.
    // Wochenplaene, aktuelle Ventilwerte und sonstige Nutzerdaten nicht loeschen.
    private function DeleteLegacyChild($parent, $ident)
    {
        if ($parent === false) { return; }
        $id = @IPS_GetObjectIDByIdent($ident, $parent);
        if ($id === false) { return; }
        if (count(IPS_GetChildrenIDs($id)) > 0) {
            $this->SendDebug('Bereinigung', 'Nicht leer, uebersprungen: ' . $ident, 0);
            return;
        }
        $type = IPS_GetObject($id)['ObjectType'];
        try {
            if ($type === 2) { IPS_DeleteVariable($id); }
            elseif ($type === 6) { IPS_DeleteLink($id); }
            elseif ($type === 1) { IPS_DeleteInstance($id); }
            elseif ($type === 4) { IPS_DeleteEvent($id); }
        } catch (Throwable $e) {
            $this->SendDebug('Bereinigung', $ident . ': ' . $e->getMessage(), 0);
        }
    }

    private function ScheduleUsesAction($eventID, $actionID)
    {
        $event = IPS_GetEvent($eventID);
        foreach (($event['ScheduleGroups'] ?? []) as $group) {
            foreach (($group['Points'] ?? []) as $point) {
                if ((int) ($point['ActionID'] ?? -1) === $actionID) { return true; }
            }
        }
        return false;
    }

    private function CleanupLegacyObjects()
    {
        foreach (array_unique(array_merge(['Workshop', 'Garage'], array_column($this->GetFans(), 'Key'))) as $key) {
            $group = @IPS_GetObjectIDByIdent('Group' . $key, $this->InstanceID);
            $schedule = $group === false ? false : @IPS_GetObjectIDByIdent('Group' . $key . 'Schedule', $group);
            $presets = $schedule === false ? false : @IPS_GetObjectIDByIdent('Group' . $key . 'Presets', $schedule);
            // Links zuerst, anschliessend die veralteten Variablen.
            for ($n = 1; $n <= 4; $n++) {
                $oldGroup = $schedule === false ? false : @IPS_GetObjectIDByIdent('Group' . $key . 'Window' . $n, $schedule);
                foreach (['Enabled', 'Days', 'Start', 'End', 'Stage', 'Valve'] as $field) {
                    $ident = $key . 'Window' . $n . $field;
                    $this->DeleteLegacyChild($oldGroup, 'L_' . $ident);
                    $this->DeleteLegacyChild($this->InstanceID, $ident);
                }
                $this->DeleteLegacyChild($schedule, 'Group' . $key . 'Window' . $n);
            }
            foreach ([1, 2, 3, 4] as $n) {
                $this->DeleteLegacyChild($presets, 'L_' . $key . 'Preset' . $n . 'Stage');
            }
            $this->DeleteLegacyChild($presets, 'L_' . $key . 'Preset4Valve');
            foreach ([1, 2, 3, 4] as $n) {
                $this->DeleteLegacyChild($this->InstanceID, $key . 'Preset' . $n . 'Stage');
            }
            $this->DeleteLegacyChild($this->InstanceID, $key . 'Preset4Valve');
            foreach (['ValveTarget', 'ActiveValve'] as $obsolete) {
                $this->DeleteLegacyChild($group, 'L_' . $key . $obsolete);
                $this->DeleteLegacyChild($this->InstanceID, $key . $obsolete);
            }
            if ($this->ReadPropertyString('Fans') !== '[]') {
            for ($stage = 1; $stage <= 3; $stage++) {
                $this->DeleteLegacyChild($presets, 'L_' . $key . 'Preset' . $stage . 'Valve');
                $this->DeleteLegacyChild($this->InstanceID, $key . 'Preset' . $stage . 'Valve');
            }
            $this->DeleteLegacyChild($schedule, 'Group' . $key . 'Presets');
            }
            // Alte Ganzzahl-Temperaturen wurden bereits durch Float ersetzt.
            $this->DeleteLegacyChild($group, 'L_' . $key . 'Temperature');
            $this->DeleteLegacyChild($this->InstanceID, $key . 'Temperature');
            $this->DeleteLegacyChild($this->InstanceID, $key . 'RoomTemperatureLegacy');
            // Diese Werte waren Kopien ohne die Original-Archivhistorie.
            // Links im WebFront zeigen inzwischen auf die Originalvariablen.
            $this->DeleteLegacyChild($this->InstanceID, $key . 'TemperatureFloat');
            $this->DeleteLegacyChild($this->InstanceID, $key . 'RoomTemperature');
        }
    }

    private function BuildPumpWebfront()
    {
        $dummy = $this->EnsureDummy('GroupPump', 'Gemeinsame Pumpe', $this->InstanceID, 30);
        $this->LinkOriginal($dummy, 'PumpRunning', 'Pumpenstatus', 'PumpSwitch', 10, [0]);
        $this->LinkOriginal($dummy, 'PumpSupply', 'Vorlauftemperatur', 'PumpSupplyTemp', 12, [2]);
        $this->LinkOriginal($dummy, 'PumpReturn', 'Ruecklauftemperatur', 'PumpReturnTemp', 14, [2]);
        $this->DeleteLegacyChild($dummy, 'L_PumpDiagnostic');
        $this->DeleteLegacyChild($dummy, 'L_LastError');
    }

    // Wesentlicher Fix gegen Dauerlauf: auch wenn beide Luefter schon AUS sind,
    // im zyklischen Refresh pumpenschaltzustand erneut pruefen und AUS anfordern.
    private function FrostStates()
    {
        $states = json_decode($this->ReadAttributeString('FrostActive'), true);
        return is_array($states) ? $states : [];
    }

    private function SaveFrostStates($states)
    {
        $this->WriteAttributeString('FrostActive', json_encode($states));
    }

    private function IsFrostActive($key)
    {
        return !empty($this->FrostStates()[$key]);
    }

    // Frostschutz hat Vorrang vor allen Betriebsarten, aber schaltet selbst
    // KEINEN Geblaeseausgang: nur Ventil und gemeinsame Pumpe.
    public function SetFrost($key, $enabled)
    {
        $fan = $this->Fan($key);
        if ($enabled) {
            $this->FrostTemperatures($fan); // Sensorbelegung vor Aktivierung pruefen.
            if ((float) $fan['FrostOff'] <= (float) $fan['FrostOn']) {
                throw new Exception('Frostschutz: Ausschalttemperatur muss hoeher als Einschalttemperatur sein.');
            }
        }
        $states = $this->FrostStates();
        if ($enabled) {
            // Auf AN unmittelbar Schutzfahrt starten; bis zur oberen
            // Temperaturgrenze halten. Danach nur bei Unterschreitung reaktivieren.
            $states[$key] = true;
            $this->SaveFrostStates($states);
            SetValueBoolean($this->ManagedVariableID($key . 'Frost'), true);
            $this->WriteIfDifferent('PumpSwitch', true);
            $this->WriteIfDifferent($key . 'Valve', 100);
        } else {
            unset($states[$key]);
            $this->SaveFrostStates($states);
            SetValueBoolean($this->ManagedVariableID($key . 'Frost'), false);
            $this->RestoreFrostValve($key);
            $this->ReconcilePump();
        }
    }

    private function FrostTemperatures($fan)
    {
        $temperatures = [];
        foreach (['Temp', 'ReturnTemp'] as $field) {
            $id = (int) ($fan[$field] ?? 0);
            if ($id <= 0) { continue; }
            if (!IPS_VariableExists($id) || IPS_GetVariable($id)['VariableType'] !== 2) {
                throw new Exception('Frostschutz: ungueltige Temperaturvariable ' . $field . ' bei ' . $fan['Name']);
            }
            $temperature = (float) GetValueFloat($id);
            if (!is_finite($temperature)) {
                throw new Exception('Frostschutz: ungueltiger Temperaturwert bei ' . $fan['Name']);
            }
            $temperatures[] = $temperature;
        }
        if (count($temperatures) === 0) {
            throw new Exception('Frostschutz: Vor- oder Ruecklauftemperatur zuordnen bei ' . $fan['Name']);
        }
        return $temperatures;
    }

    private function RestoreFrostValve($key)
    {
        // Bestehende Geblaesestufe und ggf. Vorheizphase bleibt bestehen.
        $stage = $this->CurrentStage($key);
        $target = $stage > 0 ? $this->FanProperty($key, 'Valve' . $stage) : 0;
        $this->WriteIfDifferent($key . 'Valve', $target);
    }

    private function EvaluateFrost()
    {
        $states = $this->FrostStates();
        foreach ($this->GetFans() as $fan) {
            $key = $fan['Key'];
            try {
                $armed = GetValueBoolean($this->ManagedVariableID($key . 'Frost'));
                $active = !empty($states[$key]);
                if (!$armed) {
                    if ($active) {
                        unset($states[$key]);
                        $this->SaveFrostStates($states);
                        $this->RestoreFrostValve($key);
                    }
                    continue;
                }
                $on = (float) $fan['FrostOn'];
                $off = (float) $fan['FrostOff'];
                if ($off <= $on) { throw new Exception('Frostschutz: Ausschaltgrenze muss groesser als Einschaltgrenze sein.'); }
                $temps = $this->FrostTemperatures($fan);
                // Aktiv bis BEIDE Sensoren >= Ausschaltwert, sofern vorhanden.
                if ($active && min($temps) >= $off) {
                    unset($states[$key]);
                    $this->SaveFrostStates($states);
                    $active = false;
                    $this->RestoreFrostValve($key);
                } elseif (!$active && min($temps) < $on) {
                    $states[$key] = true;
                    $this->SaveFrostStates($states);
                    $active = true;
                }
                if ($active) {
                    $this->WriteIfDifferent('PumpSwitch', true);
                    $this->WriteIfDifferent($key . 'Valve', 100);
                }
            } catch (Throwable $e) {
                // Fehler bei Sensoren: laufenden Frostschutz nicht ausschalten.
                $this->Error($fan['Name'] . ': ' . $e->getMessage());
                if (!empty($states[$key])) {
                    try {
                        $this->WriteIfDifferent('PumpSwitch', true);
                        $this->WriteIfDifferent($key . 'Valve', 100);
                    } catch (Throwable $inner) { $this->Error('Frostschutz-Schaltfehler: ' . $inner->getMessage()); }
                }
            }
        }
    }

    private function ReconcilePump()
    {
        $demand = false;
        foreach ($this->GetFans() as $fan) {
            $key = $fan['Key'];
            try {
                if ($this->IsFrostActive($key) || $this->CurrentStage($key) > 0 || (int) $this->GetBuffer($key . 'DemandStage') > 0) {
                    $demand = true;
                }
            } catch (Throwable $e) {
                SetValueString($this->ManagedVariableID('PumpDiagnostic'),
                    'Pumpe bleibt eingeschaltet: Rueckmeldung unklar (' . $key . ': ' . $e->getMessage() . ')');
                return;
            }
        }
        try {
            $pump = $this->ReadBool('PumpSwitch');
            if (!$demand && $pump) {
                $this->Write('PumpSwitch', false);
                SetValueString($this->ManagedVariableID('PumpDiagnostic'), 'AUS angefordert: alle Geblaese AUS');
            } elseif ($demand && !$pump && $this->ReadPropertyBoolean('PumpWatchdog')) {
                $this->Write('PumpSwitch', true);
                SetValueString($this->ManagedVariableID('PumpDiagnostic'), 'EIN angefordert: Geblaese aktiv');
            } else {
                SetValueString($this->ManagedVariableID('PumpDiagnostic'), $demand ? 'Pumpe erforderlich' : 'Pumpe AUS / kein Bedarf');
            }
        } catch (Throwable $e) {
            $this->Error('Pumpensteuerung: ' . $e->getMessage());
            SetValueString($this->ManagedVariableID('PumpDiagnostic'), 'FEHLER: ' . $e->getMessage());
        }
    }

    public function Refresh()
    {
        $this->EvaluatePreheat();
        $this->EvaluateSchedules();
        $this->EvaluateFrost();
        $this->RefreshStatus();
    }
}
