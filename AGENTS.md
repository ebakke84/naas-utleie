# naas-utleie

NaaS Utleie bruker PHP og SQLite. Se `lib/` for datalogikk, `pages/` for visninger og `lang/` for tekst.

## Arbeidsflyt

- Les `README.md` og sjekk `git status` først. Bevar andres lokale endringer.
- Hold hemmeligheter og reelle kundedata utenfor Git. Bruk lokale testdata som standard.
- Oppdater README når bruksmåten endres. Oppgi hvilke kontroller du kjørte og hva som gjenstår.

## Kontroll

Kjør `php -l` på endrede PHP-filer og `php bin/i18n-check.php` ved tekstendringer. Kontroller utleie og retur mot en midlertidig database.
