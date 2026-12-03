<?php
// Konfigurasjon for NaaS Utleie.
return [
    // SQLite-databasen. Skal ligge UTENFOR webroot, i en mappe kun PHP-FPM-brukeren kan skrive til.
    // Kan overstyres med miljøvariabelen NAAS_DB (f.eks. ved testing).
    'db_path' => getenv('NAAS_DB') ?: '/var/lib/naasutleie/naasutleie.sqlite',
];
