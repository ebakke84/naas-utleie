# NaaS Utleie

Internt verktøy for MSP-en som holder oversikt over utleid NaaS-utstyr: brannmurer, switcher og WiFi-aksesspunkter. Systemet svarer til enhver tid på hvilken enhet som står hos hvilken kunde, på hvilken site, siden når, og hvor den har vært før.

- Kunder med 6-sifret kundenummer, flere siter per kunde og avtaler med bindingstid.
- Hver fysiske enhet registreres med serienummer og MAC. Antall per kunde og site telles automatisk.
- Utplassering og flytting mellom siter med full historikk. Ingenting slettes.
- Returhåndtering: retursak for alt som kommer tilbake fra kunde, kontroll, RMA hos leverandør med RMA-nummer, kassering, og bytte av enhet i én handling med kobling mellom gammel og ny.
- Levetid: hvilke enheter som har stått ute i 3, 4, 5, 6, 7 år eller valgfri grense, med eksport.
- Ett søkefelt for kundenummer, kundenavn, site, adresse, serienummer, MAC og modell.
- Lagerstatus per modell, eksport til CSV (åpnes i Excel) og import fra CSV ved oppstart.
- Innlogging med tre roller og revisjonslogg over alle endringer.
- Norsk og engelsk. Hver bruker velger språk selv; norsk er standard. Datoer, tall og priser følger språket.
- Samme design som [UniFi Spec](https://github.com/ebakke84/Unifi-spec), med lys og mørk modus. Fungerer på mobil.

Teknisk er det laget på samme måte som UniFi Spec: ren PHP med SQLite, ingen Composer, npm eller rammeverk, og ett installasjonsskript for nginx og PHP-FPM.

**Kom i gang:** `sudo apt update && sudo apt install -y nginx git`, deretter `git clone https://github.com/ebakke84/naas-utleie && cd naas-utleie && sudo ./install.sh --check && sudo ./install.sh`. Se [Installasjon](#installasjon).

---

## Innhold

| Fil / mappe | Innhold |
|---|---|
| `install.sh` | Installerer og oppdaterer alt på Ubuntu/Debian med nginx |
| `index.php` | Eneste inngang. Alle sider nås som `index.php?p=<side>` |
| `pages/` | Én fil per side (kunder, site, enhet, flytt, lager, søk, admin …) |
| `lib/core.php` | Sikkerhet, innlogging, roller, revisjonslogg, hjelpere og layout |
| `lib/db.php` | Databaseskjema og migreringer |
| `lib/devices.php` | Utplassering, flytting, historikk og levetid for utstyr |
| `lib/returns.php` | Retursaker, RMA og bytte |
| `lib/additions.php` | Nedskrivning og månedspris for tillegg i avtaleperioden |
| `lib/system.php` | Status for backup og disk, og lesing av logger |
| `lib/i18n.php`, `lang/en.php` | Språk: oppslag av tekster og engelsk oversettelse |
| `bin/i18n-check.php` | Viser tekster som mangler oversettelse |
| `config.php` | Stien til databasen (standard: `/var/lib/naasutleie/naasutleie.sqlite`) |
| `app.js`, `theme.js`, `style.css` | Frontend |
| `bin/user.php` | Oppretter bruker eller setter nytt passord fra kommandolinjen |
| `bin/backup.sh` | Sikkerhetskopi av databasen (kjøres nattlig av systemd) |
| `bin/cert.sh`, `bin/dns-hook.py` | Let's Encrypt via DNS hos Cloudflare eller Domeneshop (kjøres av systemd) |
| `deploy/` | Maler for PHP-FPM-pool, logrotate, backup-timer og sertifikat-timer. nginx-konfigen genereres av `install.sh`. |
| `docs/` | [Krav](docs/krav.md) og [datamodell](docs/datamodell.md) |

---

## Bruk

### Roller

| Rolle | Kan |
|---|---|
| Admin | Alt, inkludert modeller, brukere, import og revisjonslogg |
| Tekniker | Registrere og redigere kunder, siter, avtaler og utstyr. Utplassere, flytte, bytte og håndtere retur |
| Lesetilgang | Se, søke og eksportere |

### Vanlig arbeidsflyt

1. **Admin → Modeller:** legg inn modellene dere leier ut (f.eks. FortiGate 40F, USW-Pro-Max-24-PoE, U7-Pro-XG) med pris per måned. Det er ikke nødvendig å legge inn alt på forhånd: se punkt 3.
2. **Kunder → Ny kunde:** kundenummer foreslås automatisk (neste ledige, kan overstyres). Legg til én eller flere siter.
3. **Utstyr → Registrer utstyr:** lim inn serienumre, ett per linje, eventuelt med MAC bak. Utstyret legges på lager eller rett ut på en site. Modellfeltet foreslår kjente modeller mens du skriver. Skriver du en ny modell (f.eks. U6-Pro), velger du type og produsent, og modellen lagres automatisk så den kan velges neste gang. Det samme gjelder ved bytte og når leverandøren sender en erstatning. En modell som ikke er brukt på noen enhet kan slettes under Admin → Modeller (f.eks. en feilskrevet modell). Modeller som er i bruk kan settes som inaktive.
4. **Site → Legg til utstyr:** plukk fra lager og sett startdato. Skriv antall per modell (de som har ligget lengst på lager plukkes først), skann eller lim inn serienumrene på boksene du tar med, eller kryss av enkeltenheter. Det kan også startes fra **Lager → Plukk fra lager**.
5. **Flytte:** kryss av enheter på en site (eller åpne én enhet) og velg «Flytt valgte». Gammel plassering lukkes og ny åpnes med samme dato. Flytting kan også gå til en annen kunde.
6. **Bytte:** åpne enheten og velg «Bytt». Velg ny enhet fra lager (samme type, samme modell øverst), eller skann serienummeret på en ny boks som ikke er registrert ennå. Ny enhet settes inn på samme site og gammel går i retur. Begge enhetene viser koblingen til hverandre.
7. **Retur:** kryss av enheter på en site og velg «Retur valgte», eller bruk **Retur → Ny retur** og skann serienumrene på boksene som kom inn.

Datoen for en flytting kan ikke være før forrige plassering startet. Da holder historikken seg konsistent.

### Tillegg i avtaleperioden

Får kunden mer utstyr underveis i en avtale, regner **Kunde → Avtaler → Beregn tillegg** ut månedsprisen. Velg modell, antall, innkjøpspris og startdato, og eventuelt påslag i prosent. Innkjøpet nedskrives lineært til 0 over de hele månedene som er igjen av avtalen.

Eksempel: avtale på 36 måneder, 3 aksesspunkter à 2 400 kr etter 12 måneder. 7 200 kr over 24 måneder gir 300 kr per måned uten påslag, og 360 kr med 20 %.

Månedsprisen rundes opp til hel krone per stk. Perioden varer til avtalens sluttdato hvis den er satt, ellers til bindingstiden er ute. Tillegg som lagres vises på kundesiden med pris og restverdi i dag. De er et prisgrunnlag: selve enhetene legges ut på siten som vanlig, og «per måned (listepris)» på kundesiden påvirkes ikke.

### Returhåndtering og RMA

Alt som tas ut av drift får en retursak med årsak (defekt, byttet ut, kunden har sluttet, oppgradering …), tilstand og beskrivelse. Saken går gjennom:

```
Til kontroll ──► OK, tilbake på lager
     │      └──► Kassert
     ▼
Hos leverandør (RMA-nr, leverandør, sendt dato)
     ├──► Reparert, tilbake på lager
     ├──► Erstattet: ny enhet fra leverandøren registreres på lager og kobles til saken, gammel utrangeres
     ├──► Kreditert: gammel utrangeres
     └──► Kassert
```

Ved retur kan enheten også gå rett på lager (OK), rett til leverandør eller rett til kassering. **Retur**-fanen viser åpne saker, saker til kontroll, saker hos leverandør og lukkede saker, med filter på kunde, årsak, utfall og fritekst (serienr, RMA-nr, leverandør). Saker som har vært åpne i over 30 dager utheves. Hver sak kan skrives ut som følgeseddel, og listen kan eksporteres til CSV.

Enheter i retur kan ikke utplasseres eller flyttes før saken er avsluttet. Enhets-, site- og kundesidene viser returer og bytter.

### Levetid

**Utstyr → Levetid** (eller flisen «Utplassert over 5 år» på Oversikt) viser fordelingen per år og listen over enheter som har stått ute minst X år. Velg 1+ til 7+ år med ett klikk, eller skriv en egen grense. Tiden kan regnes på tre måter:

- **Tid hos kunden** (standard): hvor lenge enheten har stått hos samme kunde uten opphold, også om den er flyttet mellom kundens siter.
- **Tid på siten:** siden siste flytting.
- **Alder fra innkjøp:** fra innkjøpsdato, eller registreringsdato om den mangler.

Filtrer på type og kunde, kryss av og send til retur, bytt enkeltenheter direkte, skriv ut eller eksporter til CSV.

### Språk

Systemet finnes på norsk og engelsk. Hver bruker velger språk under **Profil** (ikonet øverst til høyre), og innloggingssiden har en lenke for Norsk/English. Brukere som ikke har valgt selv, får standardspråket, som admin setter under **Admin → Innstillinger** (norsk fra start).

Språket styrer alle menyer, knapper, meldinger, datoer (03.12.2026 / 3 Dec 2026), tall og priser (1 234 kr / NOK 1,234) og CSV-eksport (norsk: semikolon og desimalkomma, engelsk: komma og desimalpunktum, overskrifter på valgt språk). CSV-import godtar både norske og engelske kolonnenavn.

Det som lagres, blir stående på språket det ble skrevet på: navn og notater dere skriver selv, kommentarer i flyttehistorikken og revisjonsloggen (som alltid er på norsk).

**Oversettelser:** norsk er kildespråket i koden. `t('Kunder')` slår opp teksten i `lang/en.php`, og viser den norske teksten om oversettelsen mangler. Etter endringer i tekster, kjør:

```
php bin/i18n-check.php
```

Den lister tekster som mangler eller ikke lenger brukes, og sjekker at plassholdere (`%s`, `%d`) stemmer. Et nytt språk legges til med en ny fil `lang/<kode>.php` og en linje i `LANGS` i `lib/i18n.php`.

### Vareregister (valgfritt)

Lageret kan brukes som vareregister: registrer for eksempel 50 brannmurer på lager ved varemottak (**Lager → Registrer varer på lager**, eller CSV-import uten kundenr og site), og plukk fra listen når utstyr skal ut. Det er valgfritt per kunde. Utstyr kan like gjerne registreres rett på en site uten å gå via lager.

### Søk

Søkefeltet øverst finner kunder, siter og enheter. Eksakt kundenummer eller serienummer går rett til siden. MAC kan skrives med eller uten skilletegn (`04d590`, `04:d5:90`).

### Import ved oppstart

**Admin → Import.** Lim inn CSV fra Excel, med overskrifter på første linje. Semikolon eller komma. Trykk **Test** først; ingenting lagres før alle linjer er gyldige.

| Import | Kolonner |
|---|---|
| Kunder | `kundenr;navn;orgnr;kontaktperson;epost;telefon` |
| Siter | `kundenr;site;adresse;postnr;sted;kontaktperson;telefon` |
| Utstyr | `serienummer;modell;mac;kundenr;site;startdato` |

For utstyr matcher `modell` modellnavn, SKU eller «Produsent Modell». Uten `kundenr` og `site` legges enheten på lager. Datoer kan skrives `2025-01-31` eller `31.01.2025`.

### Systemstatus

**Admin → Backup, systemstatus og logger** viser:

- **Backup:** om nattens backup gikk bra, når den siste ble tatt, alle kopier på disk og feilede kjøringer med feilmelding. Også ledig disk, databasestørrelse og hvilken versjon som kjører. Status blir «Forsinket» når siste kopi er over 26 timer gammel.
- **Innlogginger:** vellykkede, feilede og sperrede forsøk med IP-adresse. Slettes etter 90 dager.
- **Systemfeil:** feil fra PHP-loggen, der like feil er slått sammen.

Siden leser bare filer appen selv eier. nginx-loggen (`/var/log/nginx/naasutleie.*.log`) og systemd-loggen må fortsatt leses på serveren.

### Eksport

CSV med semikolon og UTF-8, som åpnes riktig i norsk Excel: kundeliste, utstyr (alt, per kunde, per site eller filtrert), retursaker, levetid og full flyttehistorikk.

---

## Krav

- **Ubuntu 26.04** (fungerer også på 24.04 og Debian 12/13)
- **nginx installert fra apt** (`sudo apt install nginx`)
- Et **DNS-navn** for siden

Skriptet installerer selv det som mangler, med `apt --no-upgrade`: `php-fpm` (8.1+), `php-sqlite3`, `sqlite3`, `curl` og eventuelt `certbot` og `bind9-dnsutils`. Pakker som allerede er installert, oppgraderes aldri.

---

## Installasjon

Fungerer på en helt tom server. Kjør som vanlig bruker med sudo:

```bash
sudo apt update && sudo apt install -y nginx git
git clone https://github.com/ebakke84/naas-utleie ~/naas-utleie
cd ~/naas-utleie
sudo ./install.sh --check     # anbefalt først: kontroller + plan, endrer ingenting
sudo ./install.sh
```

Skriptet spør om:

- domene
- SSL: Let's Encrypt (via port 80, eller via DNS hos Cloudflare eller Domeneshop), eget sertifikat (f.eks. Cloudflare Origin Certificate) eller ingen (bak proxy)
- proxy foran serveren: ingen, Cloudflare eller annen
- IP-begrensning for nettstedet (anbefalt: kontor og VPN)
- om det skal være basic auth i nginx i tillegg til appens egen innlogging
- e-post og passord for første admin-bruker

Flere brukere legges deretter til under **Admin → Brukere**.

### Uten spørsmål

```bash
sudo ./install.sh --yes --domain naas.firma.no --tls letsencrypt --email drift@firma.no \
     --site-allow 203.0.113.0/24,10.0.0.0/8 --admin-email ola@firma.no
```

Passord som ikke oppgis, genereres og vises én gang.

### Let's Encrypt uten åpen port 80 (DNS-01)

Kan ikke serveren nås på port 80 fra internett, kan Let's Encrypt bekrefte domenet via DNS i stedet. Ingen porter må være åpne inn. Det støttes når domenet har DNS hos **Cloudflare** eller **Domeneshop**.

1. Lag en API-nøkkel:
   - **Cloudflare:** et [API-token](https://dash.cloudflare.com/profile/api-tokens) med malen «Edit zone DNS», begrenset til den ene sonen.
   - **Domeneshop:** token og secret på [API-siden](https://www.domeneshop.no/admin?view=api).
2. Kjør skriptet. Det spør om nøkkelen og tester den før noe endres:

```bash
sudo ./install.sh --domain naas.firma.no --dns-provider domeneshop     # eller cloudflare
```

Uten spørsmål legges nøkkelen i en fil, så den ikke havner i kommandohistorikken. Slett filen etterpå:

```
CLOUDFLARE_API_TOKEN=…          # Cloudflare

DOMENESHOP_TOKEN=…              # Domeneshop
DOMENESHOP_SECRET=…
```

```bash
sudo ./install.sh --yes --domain naas.firma.no --dns-provider cloudflare \
     --dns-credentials ./dns-nokkel.txt --admin-email ola@firma.no
```

Slik er nøkkelen beskyttet:

- certbot kjører som systembrukeren `naasutleie-cert`, ikke som root. Webappen kjører som en annen bruker og har ikke tilgang til nøkkelen.
- Nøkkelen ligger i `/etc/naasutleie/dns.conf`, som bare root kan lese. systemd gir sertifikattjenesten en kopi mens den kjører.
- Bare omlastingen av nginx etter fornyelse kjører som root.
- En Domeneshop-nøkkel kan endre DNS for alle domenene på kontoen. Et Cloudflare-token kan begrenses til én sone.

Fornyelse sjekkes to ganger i døgnet av `naasutleie-cert.timer`.

**Bytte metode på en server som alt er installert:** kjør `sudo ./install.sh --dns-provider domeneshop` (eller `cloudflare`). Det virker også om du i dag bruker eget sertifikat, for eksempel fra `acme.sh`. Fjern den gamle fornyelsen etterpå, så nøkkelen ikke blir liggende der (`acme.sh --uninstall`, og slett `~/.acme.sh`). `--dns-provider none` går tilbake til port 80.

### Hva skriptet gjør

- Lager systembrukeren `naasutleie` og en egen PHP-FPM-pool for den. Andre nettsteder og pooler på serveren røres ikke.
- Koden legges i `/var/www/naasutleie`, eid av root og skrivebeskyttet. Databasen ligger i `/var/lib/naasutleie`, utenfor webroot.
- nginx slipper bare gjennom `index.php`, `style.css`, `app.js` og `theme.js`. Alt annet gir 404.
- Streng Content-Security-Policy, HSTS, rate limiting og logger uten query-string.
- Nattlig sikkerhetskopi kl. 02:30 til `/var/lib/naasutleie/backup`, 14 dager tilbake.
- `nginx -t` og `php-fpm -t` kjøres før noe lastes. Feiler testen, legges forrige tilstand tilbake.

### Oppdatering

```bash
cd ~/naas-utleie && git pull && sudo ./install.sh
```

Lagrede valg brukes på nytt. Databasen migreres automatisk ved første forespørsel.

### Nyttige kommandoer

| Kommando | Hva |
|---|---|
| `sudo ./install.sh --reconfigure` | Endre domene, SSL, proxy eller tilgang |
| `sudo ./install.sh --reset-passwords --admin-email ola@firma.no` | Nytt passord for en admin |
| `sudo -u naasutleie php /var/www/naasutleie/bin/user.php --email ADRESSE --role tekniker` | Opprett bruker fra kommandolinjen |
| `systemctl list-timers naasutleie-cert.timer` | Neste sjekk av sertifikatet (DNS-01) |
| `journalctl -u naasutleie-cert` | Logg fra henting og fornyelse av sertifikatet (DNS-01) |
| `sudo systemctl start naasutleie-backup` | Ta sikkerhetskopi nå |
| `sudo ./install.sh --uninstall` | Fjern appen (database beholdes) |
| `sudo ./install.sh --uninstall --purge` | Fjern alt, også database og systembruker |

## Sikkerhetskopi

`install.sh` setter opp en systemd-timer (i stedet for cron) som tar backup hver natt kl. 02:30, med opptil 20 minutter tilfeldig forsinkelse. Var serveren av, kjøres den ved oppstart.

- `bin/backup.sh` kjører som systembrukeren `naasutleie` og bruker `sqlite3 .backup`, som er trygt mens appen er i bruk.
- Kopien sjekkes med `PRAGMA integrity_check` og pakkes med gzip. Feiler noe, slettes den halvferdige kopien og feilen vises under Admin → Systemstatus.
- Filene havner i `/var/lib/naasutleie/backup/naasutleie-ÅÅÅÅMMDD-TTMMSS.sqlite.gz` og kan bare leses av appbrukeren.
- Kopier eldre enn 14 dager slettes.

```bash
systemctl list-timers naasutleie-backup.timer   # neste kjøring
sudo systemctl start naasutleie-backup          # ta backup nå
journalctl -u naasutleie-backup                 # logg / feil
sudo cat /var/log/naasutleie/backup.log         # resultat per kjøring (vises også i Admin)
sudo ls -lh /var/lib/naasutleie/backup/
```

**Viktig:** backupen ligger på samme server. Kopier mappen jevnlig til et annet sted (NAS, annen server eller objektlagring), for eksempel med rsync.

### Gjenopprette fra sikkerhetskopi

Backupmappen kan bare leses av appbrukeren, så bruk hele stien til filen (ikke `cd`). Finn filnavnet og sett det inn i andre linje:

```bash
sudo ls -lh /var/lib/naasutleie/backup/
sudo -u naasutleie sh -c 'gunzip -c /var/lib/naasutleie/backup/naasutleie-YYYYMMDD-HHMMSS.sqlite.gz > /var/lib/naasutleie/restore.sqlite'
sudo -u naasutleie sqlite3 /var/lib/naasutleie/naasutleie.sqlite ".restore '/var/lib/naasutleie/restore.sqlite'"
sudo rm /var/lib/naasutleie/restore.sqlite
```

`.restore` erstatter innholdet trygt mens appen kjører. Andre nettsteder på serveren påvirkes ikke.

---

## Sikkerhet

| Område | Løsning |
|---|---|
| Passord | Lagres som bcrypt-hash (`password_hash`) med eget salt per bruker. Kan ikke dekrypteres. Minst 12 tegn |
| Innlogging | Sperres i 15 minutter etter 5 feil på samme konto fra samme IP, eller 20 feil totalt fra én IP eller på én konto. nginx har i tillegg rate limiting |
| Sesjon | Cookie med HttpOnly, Secure og SameSite=Strict. Ny sesjons-ID ved innlogging. Utlogging etter 8 timer uten aktivitet. Nytt passord logger ut alle andre økter |
| Skjema | CSRF-token på alle POST |
| Nettleser | Streng Content-Security-Policy (ingen inline-skript), HSTS, X-Frame-Options |
| Database | Alle spørringer med parametre. Databasen ligger utenfor webroot og kan bare leses av appbrukeren |
| Tilgang | Roller sjekkes på serveren for hver side. Alle endringer logges i revisjonsloggen |
| nginx | Bare `index.php`, `style.css`, `app.js` og `theme.js` er tilgjengelige. Alt annet gir 404 |

Begrensninger: det finnes ikke tofaktor (2FA), og database og backup er ikke kryptert på disk. Anbefalt oppsett er derfor å begrense nettstedet til kontor- og VPN-adresser med `--site-allow`. Skal siden være åpen mot internett, bør 2FA legges til først.

---

## Utvikling

```bash
NAAS_DB=/tmp/naas.sqlite php bin/user.php --email deg@firma.no --name "Ditt Navn"
NAAS_DB=/tmp/naas.sqlite php -S 127.0.0.1:8080
```

Åpne http://127.0.0.1:8080/ og logg inn.

Nye databaseendringer legges til som en ny migrering nederst i `migrations()` i `lib/db.php`. Endre aldri en migrering som allerede er tatt i bruk. Nye sider legges i `pages/`, i `PAGES` i `index.php` med minste rolle, og i `APP_FILES` i `install.sh`.
