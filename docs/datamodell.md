# Datamodell

Kjernen er at hver fysiske enhet har sin egen rad i `devices`, og at hver periode enheten har vært et sted lagres som en egen rad i `placements` med fra- og til-dato. Den åpne raden (uten til-dato) er der enheten står nå. Dermed er «hvor står den nå» og «hvor har den vært» samme spørring, og ingenting overskrives.

```
customers 1 ─── n sites 1 ─── n placements n ─── 1 devices n ─── 1 models n ─── 1 device_types
    │                                                  │
    └── n contracts                                    └── (status, site_id, since = kopi av åpen plassering)
```

## Tabeller

| Tabell | Viktige felt | Merknad |
|---|---|---|
| `customers` | `number` (6 siffer, unik), `name`, `org_nr`, `contact_name`, `email`, `phone`, `status` (aktiv/avsluttet), `notes` | Slettes aldri, bare avsluttes. Kan ikke avsluttes mens den har utstyr ute |
| `sites` | `customer_id`, `name` (unik per kunde), `address`, `postal_code`, `city`, `contact_name`, `contact_phone`, `notes`, `active` | Mange per kunde |
| `contracts` | `customer_id`, `name`, `start_date`, `months` (bindingstid), `notice_months`, `end_date`, `notes` | Avtaler med binding som utløper innen 90 dager vises på Oversikt |
| `contract_additions` | `contract_id`, `model_id`, `qty`, `unit_cost`, `markup` (%), `start_date`, `months`, `monthly_price`, `notes` | Tillegg underveis i avtalen. `months` og `monthly_price` er låst til det som gjaldt ved lagring. Slettes sammen med avtalen |
| `device_types` | `name`, `sort` | Brannmur, Switch, Aksesspunkt. Flere kan legges til |
| `models` | `type_id`, `vendor`, `name`, `sku`, `monthly_price`, `active` | Prisen brukes til listepris per kunde og i eksport |
| `devices` | `model_id`, `serial` (unik), `mac`, `asset_tag`, `status`, `site_id`, `since`, `purchased_on`, `warranty_until`, `notes` | `status`/`site_id`/`since` er en kopi av den åpne plasseringen, for raske oppslag |
| `placements` | `device_id`, `status`, `site_id`, `from_date`, `to_date`, `user_id`, `comment` | Historikken. Maks én åpen rad per enhet (unik indeks) |
| `returns` | `device_id`, `customer_id`, `site_id`, `opened_date`, `reason`, `condition`, `stage` (kontroll/leverandor/lukket), `rma_number`, `vendor`, `sent_date`, `closed_date`, `outcome`, `replaced_by`, `vendor_replacement`, `notes` | Retursak. Maks én åpen sak per enhet. `replaced_by` er enheten som ble satt inn hos kunden ved bytte, `vendor_replacement` er enheten leverandøren sendte. Databasen håndhever at lukket sak har utfall og åpen sak ikke har det |
| `users` | `name`, `email` (unik), `role` (admin/tekniker/les), `pw_hash`, `active`, `last_login`, `lang` | `lang` er brukerens språk (`nb`/`en`), tom = standardspråket fra `settings` |
| `audit` | `ts`, `user_id`, `user_name`, `action`, `entity`, `entity_id`, `summary`, `details` | Revisjonslogg. `details` er JSON med felt som endret seg (før → etter) |
| `settings` | `k`, `v` | Tittel, første kundenummer og standardspråk (`default_lang`). `dummy_hash` brukes ved innlogging med ukjent e-post |
| `login_attempts` | `ip`, `email`, `ts` | Sperre i 15 min etter 5 feil per konto fra samme IP, eller 20 totalt per IP eller per konto |
| `login_log` | `ts`, `ip`, `email`, `user_id`, `result` (ok/feil/sperret) | Vises under Admin → Systemstatus. Slettes etter 90 dager |

## Status for en enhet

| Status | Betyr | Site |
|---|---|---|
| `lager` | Ledig, kan utplasseres | Ingen |
| `utplassert` | Står hos kunde | Påkrevd |
| `kontroll` | Kommet i retur, venter på kontroll | Ingen |
| `rma` | Hos leverandør (RMA) | Ingen |
| `utrangert` | Ute av drift for godt | Ingen |

Databasen håndhever at `site_id` er satt hvis og bare hvis status er `utplassert`.

Statusene `kontroll` og `rma` settes bare via en retursak (`lib/returns.php`), som igjen bruker `device_place()`. Plasseringshistorikken får en kommentar som starter med «Retur #N:», så hvert steg i saken også står i enhetens historikk.

## Retur og bytte

- `return_open()` åpner sak og tar enheten ut av drift (fra site eller lager). Mål: kontroll, rett på lager (saken lukkes), rett til leverandør, eller kassering (saken lukkes).
- `return_step()` flytter saken videre: fra kontroll til OK/lager, leverandør eller kassering; fra leverandør til reparert, erstattet, kreditert eller kassert.
- `device_swap()` åpner retursak for gammel enhet med `replaced_by` = ny enhet, og setter ny enhet inn på samme site samme dato. Alt i én transaksjon.

## Levetid

`device_ages()` i `lib/devices.php` regner tid ute for alle utplasserte enheter. «Tid hos kunden» går bakover i `placements` så lenge radene er utplassert hos samme kunde, så flytting mellom en kundes siter ikke nullstiller tiden.

## Regler for plassering

All endring av plassering går gjennom `device_place()` i `lib/devices.php`, i én transaksjon:

1. Den åpne raden i `placements` får `to_date` = dato for endringen.
2. En ny rad åpnes med ny status/site og `from_date` = samme dato.
3. `devices.status`, `site_id` og `since` oppdateres.
4. Endringen logges i `audit`.

Datoen kan ikke være før den åpne plasseringen startet. Det går ikke an å plassere utstyr på en avsluttet site eller hos en avsluttet kunde.

## «Antall» og «startdato»

Antall lagres ikke som et tall. Det telles fra enhetene, så det kan aldri komme ut av synk. Startdato for en enhet på en site er `from_date` på plasseringen. «Kunde siden» er den tidligste plasseringen hos kunden.

## Migreringer

Migrering 2 la til status `kontroll` (tabellene `devices` og `placements` bygges om, fordi SQLite ikke kan endre en CHECK) og tabellen `returns`. Fremmednøkler slås av under migreringen og sjekkes med `foreign_key_check` før commit.

Migrering 3 la til `users.lang` for språkvalg per bruker.

Migrering 4 la til `contract_additions` for tillegg i avtaleperioden.

`PRAGMA user_version` holder styr på hvilke migreringer som er kjørt. Nye endringer legges til som et nytt nummer nederst i `migrations()` i `lib/db.php`, og kjøres automatisk ved første forespørsel etter oppdatering.
