#!/usr/bin/env python3
"""Oppretter og sletter TXT-oppføringen Let's Encrypt ber om (DNS-01).

Kalles av certbot via bin/cert.sh, og av install.sh for å teste nøkkelen.
Bruker bare Pythons standardbibliotek (python3 følger med certbot) og dig.

  dns-hook.py auth            opprett oppføringen og vent til navnetjenerne svarer med den
  dns-hook.py cleanup         slett den igjen
  dns-hook.py check DOMENE    sjekk at nøkkelen virker og ser domenet (endrer ingenting)

Miljø: NAAS_DNS_PROVIDER (cloudflare | domeneshop), CERTBOT_DOMAIN, CERTBOT_VALIDATION.
Nøkkelen leses fra $CREDENTIALS_DIRECTORY/dns (systemd LoadCredential), eller stdin ved «check».
"""
import base64
import json
import os
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

TTL = 60
WAIT_MAX = 900      # sekunder vi venter på navnetjenerne før Let's Encrypt får prøve uansett
WAIT_BLIND = 120    # fast ventetid når navnetjenerne ikke kan spørres (port 53 stengt ut)
WAIT_EXTRA = 10     # litt margin etter at alle svarer riktig


class HookError(Exception):
    pass


def idna(name):
    try:
        return name.strip().rstrip(".").encode("idna").decode().lower()
    except UnicodeError:
        return name.strip().rstrip(".").lower()


def candidates(name):
    """a.b.firma.no → a.b.firma.no, b.firma.no, firma.no (mest spesifikk sone først)"""
    parts = name.split(".")
    return [".".join(parts[i:]) for i in range(len(parts) - 1)]


def request(method, url, headers, data=None):
    body = None if data is None else json.dumps(data).encode()
    req = urllib.request.Request(url, data=body, method=method, headers={
        "Accept": "application/json", "Content-Type": "application/json",
        "User-Agent": "certbot-dns-hook/1.0", **headers})
    host = urllib.parse.urlsplit(url).hostname
    try:
        with urllib.request.urlopen(req, timeout=30) as resp:
            raw = resp.read()
    except urllib.error.HTTPError as e:
        detail = e.read(500).decode("utf-8", "replace").strip()
        if e.code in (401, 403):
            raise HookError(f"{host} avviste nøkkelen (HTTP {e.code}). {detail}") from None
        raise HookError(f"{host} svarte HTTP {e.code} på {method}. {detail}") from None
    except (OSError, ValueError) as e:
        raise HookError(f"får ikke kontakt med {host}: {getattr(e, 'reason', e)}") from None
    try:
        return json.loads(raw) if raw.strip() else None
    except ValueError:
        raise HookError(f"{host} svarte med noe annet enn JSON") from None


class Cloudflare:
    api = "https://api.cloudflare.com/client/v4"

    def __init__(self, creds):
        self.headers = {"Authorization": "Bearer " + need(creds, "CLOUDFLARE_API_TOKEN")}

    def find_zone(self, name):
        for zone in candidates(name):
            res = request("GET", f"{self.api}/zones?" + urllib.parse.urlencode({"name": zone}), self.headers)
            if res and res.get("result"):
                return res["result"][0]["id"], zone
        raise HookError(f"API-tokenet har ikke tilgang til noen sone for {name} i Cloudflare")

    def add(self, zone_id, zone, name, value):
        request("POST", f"{self.api}/zones/{zone_id}/dns_records", self.headers,
                {"type": "TXT", "name": name, "content": value, "ttl": TTL})

    def remove(self, zone_id, zone, name, value):
        query = urllib.parse.urlencode({"type": "TXT", "name": name, "per_page": 100})
        res = request("GET", f"{self.api}/zones/{zone_id}/dns_records?{query}", self.headers)
        for rec in (res or {}).get("result") or []:
            if rec["content"].strip('"') == value:
                request("DELETE", f"{self.api}/zones/{zone_id}/dns_records/{rec['id']}", self.headers)


class Domeneshop:
    api = "https://api.domeneshop.no/v0"

    def __init__(self, creds):
        pair = need(creds, "DOMENESHOP_TOKEN") + ":" + need(creds, "DOMENESHOP_SECRET")
        self.headers = {"Authorization": "Basic " + base64.b64encode(pair.encode()).decode()}

    def find_zone(self, name):
        mine = {idna(d["domain"]): d["id"] for d in request("GET", f"{self.api}/domains", self.headers) or []}
        for zone in candidates(name):
            if zone in mine:
                return mine[zone], zone
        raise HookError(f"fant ikke noe domene for {name} på denne Domeneshop-kontoen")

    @staticmethod
    def host(name, zone):
        return name[:-len(zone) - 1]

    def add(self, zone_id, zone, name, value):
        request("POST", f"{self.api}/domains/{zone_id}/dns", self.headers,
                {"type": "TXT", "host": self.host(name, zone), "data": value, "ttl": TTL})

    def remove(self, zone_id, zone, name, value):
        for rec in request("GET", f"{self.api}/domains/{zone_id}/dns", self.headers) or []:
            if rec.get("type") == "TXT" and rec.get("host") == self.host(name, zone) and rec.get("data") == value:
                request("DELETE", f"{self.api}/domains/{zone_id}/dns/{rec['id']}", self.headers)


PROVIDERS = {"cloudflare": Cloudflare, "domeneshop": Domeneshop}


def need(creds, key):
    if not creds.get(key):
        raise HookError(f"{key} mangler i nøkkelfilen")
    return creds[key]


def read_creds(stdin=False):
    if stdin:
        text = sys.stdin.read()
    else:
        path = os.path.join(os.environ.get("CREDENTIALS_DIRECTORY", ""), "dns")
        try:
            with open(path, encoding="utf-8") as f:
                text = f.read()
        except OSError as e:
            raise HookError(f"kan ikke lese DNS-nøkkelen: {e.strerror}") from None
    pairs = (line.split("=", 1) for line in text.splitlines() if "=" in line and not line.startswith("#"))
    return {k.strip(): v.strip() for k, v in pairs}


def dig(*args):
    """Svarlinjer, eller None når navnetjeneren ikke svarer"""
    try:
        res = subprocess.run(["dig", "+short", "+time=3", "+tries=2", *args],
                             capture_output=True, text=True, timeout=30)
    except (OSError, subprocess.TimeoutExpired):
        return None
    if res.returncode != 0:
        return None
    return [line for line in res.stdout.splitlines() if line and not line.startswith(";")]


def wait_for_dns(zone, name, value):
    """Let's Encrypt spør sonens egne navnetjenere, så alle må ha fått oppføringen"""
    servers = dig("NS", zone) or []
    start = time.monotonic()
    while servers and time.monotonic() - start < WAIT_MAX:
        answers = [dig("TXT", name, "@" + ns) for ns in servers]
        seen = [a for a in answers if a is not None]
        if not seen:
            break
        if all(any(line.replace('"', "") == value for line in a) for a in seen):
            print(f"{len(seen)} navnetjenere svarer med oppføringen etter {time.monotonic() - start:.0f} s")
            time.sleep(WAIT_EXTRA)
            return
        time.sleep(10)
    else:
        if servers:
            print(f"navnetjenerne mangler fortsatt oppføringen etter {WAIT_MAX} s – prøver likevel", file=sys.stderr)
            return
    print(f"kan ikke spørre navnetjenerne til {zone} – venter {WAIT_BLIND} s", file=sys.stderr)
    time.sleep(WAIT_BLIND)


def main(argv):
    action = argv[1] if len(argv) > 1 else ""
    if action not in ("auth", "cleanup", "check") or (action == "check") != (len(argv) == 3):
        raise HookError("bruk: dns-hook.py auth | cleanup | check DOMENE")
    provider = os.environ.get("NAAS_DNS_PROVIDER", "")
    if provider not in PROVIDERS:
        raise HookError(f"ukjent DNS-leverandør: {provider or '(tom)'}")
    client = PROVIDERS[provider](read_creds(stdin=action == "check"))

    if action == "check":
        print(client.find_zone(idna(argv[2]))[1])
        return
    name = "_acme-challenge." + idna(os.environ["CERTBOT_DOMAIN"])
    value = os.environ["CERTBOT_VALIDATION"]
    zone_id, zone = client.find_zone(name)
    if action == "cleanup":
        client.remove(zone_id, zone, name, value)
        return
    client.add(zone_id, zone, name, value)
    wait_for_dns(zone, name, value)


if __name__ == "__main__":
    try:
        main(sys.argv)
    except HookError as err:
        sys.exit(f"DNS-01: {err}")
