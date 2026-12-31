<?php

class PanelRegistry
{
    private static $types = [
        'marzban' => 'Marzban',
        'marzneshin' => 'Marzneshin',
        'x-ui_single' => 'XuiSingle',
        'hiddify' => 'Hiddify',
        'Manualsale' => 'Manualsale',
        'WGDashboard' => 'WGDashboard',
        'ibsng' => 'Ibsng',
        'mikrotik' => 'Mikrotik',
        'mirza_agent' => 'MirzaAgent',
        'rebecca' => 'Rebeca',
        'nexora' => 'Nexora',
        'wg_mate' => 'WGMate',
        'ovira' => 'Ovira',
    ];

    public static function driver($type, ManagePanel $manager)
    {
        $type = (string) $type;
        if (!isset(self::$types[$type])) {
            return null;
        }
        $class = self::$types[$type] . 'PanelDriver';
        if (!class_exists($class, false)) {
            require_once __DIR__ . '/Drivers/' . self::$types[$type] . '.php';
        }
        return new $class($manager);
    }
}
