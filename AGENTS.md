# naas-utleie

NaaS Utleie bruker PHP og SQLite. Se `lib/` for datalogikk, `pages/` for visninger og `lang/` for tekst.

## Arbeidsflyt

- Sjekk `git status` først og les relevante deler av `README.md`. Bevar andres lokale endringer.
- Hold hemmeligheter og reelle kundedata utenfor Git. Bruk lokale testdata som standard.
- Oppdater README når bruksmåten endres. Oppgi hvilke kontroller du kjørte og hva som gjenstår.

## Kontekst og sikkerhet

- Les kun filer og dokumentasjon relevante for oppgaven; unngå full repoanalyse med mindre det er nødvendig.
- Gjør små, målrettede endringer. Kjør relevante tester og utvid testdekningen ved behov.
- Unngå unødvendig kommandoutskrift og hold svar korte.
- Ikke rull ut eller endre produksjonssystemer eller nettverksutstyr uten eksplisitt godkjenning.
- Bevar enhetshistorikk, tilgangsroller, revisjonslogg og eksisterende data ved migreringer.

## Kontroll

Kjør `php -l` på endrede PHP-filer og `php bin/i18n-check.php` ved tekstendringer. Kontroller utleie og retur mot en midlertidig database.
