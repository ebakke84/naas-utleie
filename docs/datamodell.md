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
| `device_types` | `name`, `sort` | Brannmur, Switch, Aksesspunkt. Flere kan legges til |
| `models` | `type_id`, `vendor`, `name`, `sku`, `monthly_price`, `active` | Prisen brukes til listepris per kunde og i eksport |
| `devices` | `model_id`, `serial` (unik), `mac`, `asset_tag`, `status`, `site_id`, `since`, `purchased_on`, `warranty_until`, `notes` | `status`/`site_id`/`since` er en kopi av den åpne plasseringen, for raske oppslag |
| `placements` | `device_id`, `status`, `site_id`, `from_date`, `to_date`, `user_id`, `comment` | Historikken. Maks én åpen rad per enhet (unik indeks) |
| `users` | `name`, `email` (unik), `role` (admin/tekniker/les), `pw_hash`, `active`, `last_login` | |
| `audit` | `ts`, `user_id`, `user_name`, `action`, `entity`, `entity_id`, `summary`, `details` | Revisjonslogg. `details` er JSON med felt som endret seg (før → etter) |
| `settings` | `k`, `v` | Tittel og første kundenummer |
| `login_attempts` | `ip`, `ts` | Sperre etter 5 feil per IP per 15 min |

## Status for en enhet

| Status | Betyr | Site |
|---|---|---|
| `lager` | Ledig, kan utplasseres | Ingen |
| `utplassert` | Står hos kunde | Påkrevd |
| `rma` | Til reparasjon/bytte hos leverandør | Ingen |
| `utrangert` | Ute av drift for godt | Ingen |

Databasen håndhever at `site_id` er satt hvis og bare hvis status er `utplassert`.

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

`PRAGMA user_version` holder styr på hvilke migreringer som er kjørt. Nye endringer legges til som et nytt nummer nederst i `migrations()` i `lib/db.php`, og kjøres automatisk ved første forespørsel etter oppdatering.
