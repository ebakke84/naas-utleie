<?php
// Konfigurasjon for NaaS Utleie.
$db = getenv('NAAS_DB') ?: '/var/lib/naasutleie/naasutleie.sqlite';
return [
    // SQLite-databasen. Skal ligge UTENFOR webroot, i en mappe kun PHP-FPM-brukeren kan skrive til.
    // Kan overstyres med miljøvariabelen NAAS_DB (f.eks. ved testing).
    'db_path' => $db,
    // Leses av Admin → Systemstatus. Må være tillatt i open_basedir i PHP-FPM-poolen.
    'backup_dir' => getenv('NAAS_BACKUP_DIR') ?: dirname($db) . '/backup',
    'log_dir' => getenv('NAAS_LOG_DIR') ?: '/var/log/naasutleie',
    // Brukes når date.timezone ikke er satt i php.ini (PHP bruker ellers UTC, ikke serverens tidssone)
    'timezone' => 'Europe/Oslo',
];
