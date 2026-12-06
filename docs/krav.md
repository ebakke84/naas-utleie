# Krav

Godkjent av Erik 3. desember 2026. Fullt gjennomgangsdokument: [NaaS-utleie – gjennomgang før bygging](https://claude.ai/artifact/V1z7LCFj2seXLuPETyruqf).

## Mål

Systemet skal til enhver tid svare på hvilket utleid utstyr som står hos hvilken kunde, på hvilken site, siden når, og hvor det har vært før. Det er et internt verktøy for MSP-en, ikke en kundeportal.

Utenfor omfang i første versjon: fakturering (systemet viser bare listepris og kan eksportere grunnlag), overvåkning og konfigurasjon av utstyret.

## Kjernekrav

| # | Krav | Løsning | Status |
|---|---|---|---|
| K1 | Registrere kunde med 6-sifret kundenummer | Unikt, valideres som nøyaktig 6 siffer, neste ledige foreslås | Ferdig |
| K2 | En kunde kan ha mange siter | Kunde → mange siter med adresse og kontakt | Ferdig |
| K3 | Registrere utstyr med type, antall og startdato | Hver enhet registreres med modell (og dermed type). Antall telles. Startdato settes ved utplassering | Ferdig |
| K4 | Full kontroll på hvilket utstyr som er på hvilken site | En enhet står alltid på nøyaktig én plass: site, lager, RMA eller utrangert | Ferdig |
| K5 | Flytte utstyr, f.eks. switch fra lokasjon A til B | «Flytt»-handling med dato og kommentar, også for flere enheter samtidig og til en annen kunde | Ferdig |
| K6 | Søk | Ett søkefelt på tvers av kundenummer, kundenavn, site, adresse, serienummer, MAC og modell | Ferdig |
| K7 | Web på Linux-server med nginx | PHP + SQLite bak nginx og PHP-FPM, installert med `install.sh` | Ferdig |
| K8 | Design som «unifi spec webside» | Samme designsystem som [UniFi Spec](https://github.com/ebakke84/Unifi-spec) | Ferdig |
| K9 | Dokumentert og bygget i GitHub | Dette repoet | Ferdig |

## Tilleggsfunksjoner i første versjon

| Funksjon | Status |
|---|---|
| Serienummer og MAC per enhet | Ferdig |
| Lagerstatus per modell | Ferdig |
| Nye modeller læres ved registrering (skriv inn, lagres automatisk), ubrukte modeller kan slettes | Ferdig |
| Revisjonslogg | Ferdig |
| Innlogging med roller (Admin, Tekniker, Lesetilgang) | Ferdig |
| Eksport til CSV/Excel | Ferdig |
| Import fra CSV | Ferdig |
| Avtale med bindingstid og varsel 90 dager før | Ferdig |
| Nattlig sikkerhetskopi | Ferdig (ikke i opprinnelig liste) |
| Returhåndtering: kontroll, RMA hos leverandør, kassering, med RMA-nr og historikk | Ferdig (ønsket av Erik) |
| Bytte av enhet i én handling, koblet gammel ↔ ny | Ferdig (ønsket av Erik) |
| Levetid: enheter utplassert i mer enn X år, med filter og eksport | Ferdig (ønsket av Erik) |
| Engelsk språk: språkvalg per bruker, datoer og tall etter språk, norsk standard | Ferdig (ønsket av Erik) |

## Senere

- Fakturagrunnlag per måned med del-måned ved start og stopp
- Garantivarsel (enkel variant finnes på Oversikt)
- Etikett med QR-kode
- Vedlegg per site (bilde av rack, tegning, avtale-PDF)
- Integrasjon mot UniFi og FortiManager for å hente serienummer og MAC automatisk
