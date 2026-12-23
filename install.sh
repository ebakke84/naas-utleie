#!/usr/bin/env bash
# NaaS Utleie – installasjon og oppdatering
# For Ubuntu (laget for 26.04) / Debian med nginx installert fra apt.
# Laget for å kunne kjøres på en server med andre nettsteder og PHP-apper:
# skriptet sjekker konflikter først, viser en plan og endrer ingenting før du bekrefter.
#
#   sudo ./install.sh --check        # kun kontroller + plan, endrer ingenting
#   sudo ./install.sh                # installer (spør om det som trengs)
#   sudo ./install.sh                # senere: oppdater med lagrede valg
#   sudo ./install.sh --help
set -Eeuo pipefail
umask 022

# ---------- Faste navn og stier ----------
readonly MARKER="Administreres av NaaS Utleie install.sh"
readonly APP_USER=naasutleie
readonly APP_DIR=/var/www/naasutleie
readonly DATA_DIR=/var/lib/naasutleie
readonly LOG_DIR=/var/log/naasutleie
readonly ACME_DIR=/var/www/letsencrypt
readonly CONF_DIR=/etc/naasutleie
readonly CONF_FILE=$CONF_DIR/install.conf
readonly HTPASSWD=/etc/nginx/naasutleie.htpasswd
readonly NGINX_SITE=/etc/nginx/sites-available/naasutleie
readonly NGINX_LINK=/etc/nginx/sites-enabled/naasutleie
readonly LOGROTATE=/etc/logrotate.d/naasutleie
readonly FPM_SOCK=/run/php/naasutleie.sock
readonly DB=$DATA_DIR/naasutleie.sqlite
SRC_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
readonly SRC_DIR
readonly APP_FILES=(index.php config.php app.js theme.js style.css lib/core.php lib/db.php lib/devices.php lib/returns.php lib/additions.php lib/system.php lib/i18n.php lang/en.php
    pages/admin.php pages/avtale_rediger.php pages/brukere.php pages/eksport.php pages/enhet.php pages/enhet_ny.php
    pages/enhet_rediger.php pages/flytt.php pages/import.php pages/kunde.php pages/kunde_rediger.php pages/kunder.php
    pages/lager.php pages/logg.php pages/login.php pages/logout.php pages/modeller.php pages/oversikt.php pages/profil.php
    pages/site.php pages/site_rediger.php pages/sok.php pages/system.php pages/tillegg.php pages/utplasser.php pages/utstyr.php
    pages/bytte.php pages/levetid.php pages/retur.php pages/retur_ny.php pages/retur_sak.php bin/user.php bin/backup.sh bin/cert.sh bin/dns-hook.py bin/i18n-check.php)
readonly DEPLOY_FILES=(deploy/php-fpm-naasutleie.conf deploy/logrotate-naasutleie deploy/naasutleie-backup.service deploy/naasutleie-backup.timer
    deploy/naasutleie-cert.service deploy/naasutleie-cert.timer)
readonly BACKUP_UNIT=/etc/systemd/system/naasutleie-backup.service
readonly BACKUP_TIMER=/etc/systemd/system/naasutleie-backup.timer
# Let's Encrypt med DNS-01: egen bruker uten root, egen certbot-mappe
readonly CERT_USER=naasutleie-cert
readonly CERT_DIR=/var/lib/naasutleie-cert
readonly CERT_UNIT=/etc/systemd/system/naasutleie-cert.service
readonly CERT_TIMER=/etc/systemd/system/naasutleie-cert.timer
readonly CERT_ENV=$CONF_DIR/cert.env
readonly DNS_CONF=$CONF_DIR/dns.conf
# Navn vi bruker i nginx sin felles http-kontekst – må ikke finnes fra før
readonly NGINX_NAMES='naasutleie_(post_key|post|app|ssl|noquery|from_proxy|https)'

# Reserveliste hvis Cloudflare sine IP-lister ikke kan hentes (https://www.cloudflare.com/ips/)
readonly CF_FALLBACK="173.245.48.0/20,103.21.244.0/22,103.22.200.0/22,103.31.4.0/22,141.101.64.0/18,108.162.192.0/18,190.93.240.0/20,188.114.96.0/20,197.234.240.0/22,198.41.128.0/17,162.158.0.0/15,104.16.0.0/13,104.24.0.0/14,172.64.0.0/13,131.0.72.0/22,2400:cb00::/32,2606:4700::/32,2803:f800::/32,2405:b500::/32,2405:8100::/32,2a06:98c0::/29,2c0f:f248::/32"

# ---------- Valg (flagg, spørsmål eller lagret i $CONF_FILE) ----------
DOMAIN=""
TLS=""                 # letsencrypt | custom | none
EMAIL=""
DNS_PROVIDER=none      # none (HTTP på port 80) | cloudflare | domeneshop – kun for letsencrypt
CERT="" KEY=""
PROXY=""               # none | cloudflare | other
TRUSTED_PROXIES=""     # for PROXY=other
ORIGIN_LOCK=yes        # bak proxy: avvis trafikk som ikke kommer fra proxyen
SITE_ALLOW=""
BASIC_AUTH=no
BASIC_USER=naas
ADMIN_EMAIL=""
INSECURE_HTTP=no
PHPV=""

CHECK_ONLY=no RECONFIGURE=no RESET_PASSWORDS=no ASSUME_YES=no UNINSTALL=no PURGE=no
INSTALLED=no
declare -A SET=()      # hvilke valg som er gitt som flagg (vinner over lagrede)
PLAN=() PKGS=() GENERATED=() WARNINGS=()
PROXY_CIDRS=""
HAVE_IPV6=yes
SSL_CERT="" SSL_KEY=""
DNS_CREDS_FILE=""      # --dns-credentials
DNS_CREDS=""           # innholdet i $DNS_CONF
DNS_CREDS_NEW=no

# ---------- Utskrift ----------
if [[ -t 1 ]]; then B=$'\e[1m' G=$'\e[32m' Y=$'\e[33m' R=$'\e[31m' N=$'\e[0m'; else B= G= Y= R= N=; fi
step() { echo; echo "${B}==> $*${N}"; }
ok()   { echo "  ${G}✓${N} $*"; }
warn() { echo "  ${Y}!${N} $*"; WARNINGS+=("$*"); }
info() { echo "    $*"; }
die()  { echo; echo "${R}STOPP:${N} $*" >&2; exit 1; }
trap 'echo "${R}Uventet feil på linje $LINENO:${N} $BASH_COMMAND" >&2; exit 1' ERR
interactive() { [[ -t 0 ]]; }

usage() {
cat <<EOF
Bruk: sudo $0 [valg]

Generelt
  --check                  Kjør alle kontroller og vis plan – endrer ingenting
  -y, --yes                Ikke spør om bekreftelse (for automatisering)
  --reconfigure            Spør om innstillinger på nytt (ellers brukes lagrede)
  --reset-passwords        Sett nytt basic auth-passord (og admin-passord med --admin-email)
  --uninstall [--purge]    Fjern appen (--purge: også database, logger, systembruker)

Domene og SSL
  --domain NAVN            Domenet siden skal ligge på
  --tls letsencrypt        Sertifikat fra Let's Encrypt (standard)
  --tls custom --cert F --key F
                           Eget sertifikat, f.eks. Cloudflare Origin Certificate eller wildcard
  --tls none               Ingen SSL på serveren (kun port 80) – for bruk bak Cloudflare/proxy
  --email ADRESSE          E-post til Let's Encrypt
  --dns-provider cloudflare|domeneshop
                           Let's Encrypt via DNS (DNS-01): port 80 trenger ikke være åpen
                           fra internett. «none» går tilbake til HTTP på port 80.
  --dns-credentials FIL    Fil med API-nøkkelen (ellers spør skriptet). Innhold:
                             Cloudflare:  CLOUDFLARE_API_TOKEN=…
                             Domeneshop:  DOMENESHOP_TOKEN=…  og  DOMENESHOP_SECRET=…

Proxy foran serveren
  --proxy none             Ingen proxy (standard)
  --proxy cloudflare       Cloudflare-proxy: henter ekte klient-IP fra CF-Connecting-IP
  --proxy other --trusted-proxies LISTE
                           Annen reverse proxy / load balancer (X-Forwarded-For)
  --no-origin-lock         Tillat også trafikk direkte til serveren utenom proxyen (frarådes)

Tilgang
  --site-allow LISTE       Begrens nettstedet til IP-nett, kommaseparert (anbefalt: kontor/VPN)
  --basic-auth             Ekstra passord i nginx foran hele nettstedet (i tillegg til appens innlogging)
  --no-basic-auth          Ingen basic auth (standard – appen har egen innlogging)
  --basic-auth-user NAVN   Brukernavn for basic auth (standard: naas)
  --admin-email ADRESSE    E-post for første admin-bruker i appen
  --insecure-http          Tillat HTTP uten SSL og uten proxy (kun for test)

Lagrede valg: $CONF_FILE
EOF
}

parse_args() {
    while [[ $# -gt 0 ]]; do
        case "$1" in
            --check)            CHECK_ONLY=yes ;;
            -y|--yes)           ASSUME_YES=yes ;;
            --reconfigure)      RECONFIGURE=yes ;;
            --reset-passwords)  RESET_PASSWORDS=yes ;;
            --uninstall)        UNINSTALL=yes ;;
            --purge)            PURGE=yes ;;
            --domain)           DOMAIN=${2:?}; SET[DOMAIN]=1; shift ;;
            --tls)              TLS=${2:?}; SET[TLS]=1; shift ;;
            --email)            EMAIL=${2:?}; SET[EMAIL]=1; shift ;;
            --dns-provider)     DNS_PROVIDER=${2:?}; SET[DNS_PROVIDER]=1; shift ;;
            --dns-credentials)  DNS_CREDS_FILE=${2:?}; shift ;;
            --cert)             CERT=${2:?}; SET[CERT]=1; shift ;;
            --key)              KEY=${2:?}; SET[KEY]=1; shift ;;
            --proxy)            PROXY=${2:?}; SET[PROXY]=1; shift ;;
            --trusted-proxies)  TRUSTED_PROXIES=${2:?}; SET[TRUSTED_PROXIES]=1; shift ;;
            --no-origin-lock)   ORIGIN_LOCK=no; SET[ORIGIN_LOCK]=1 ;;
            --site-allow)       SITE_ALLOW=${2-}; SET[SITE_ALLOW]=1; shift ;;
            --basic-auth)       BASIC_AUTH=yes; SET[BASIC_AUTH]=1 ;;
            --no-basic-auth)    BASIC_AUTH=no; SET[BASIC_AUTH]=1 ;;
            --basic-auth-user)  BASIC_USER=${2:?}; SET[BASIC_USER]=1; shift ;;
            --admin-email)      ADMIN_EMAIL=${2:?}; SET[ADMIN_EMAIL]=1; shift ;;
            --insecure-http)    INSECURE_HTTP=yes; SET[INSECURE_HTTP]=1 ;;
            -h|--help)          usage; exit 0 ;;
            *) die "ukjent valg: $1 (se --help)" ;;
        esac
        shift
    done
    if [[ -n $CERT && -z $TLS ]]; then TLS=custom; SET[TLS]=1; fi
    if [[ $DNS_PROVIDER != none && -z $TLS ]]; then TLS=letsencrypt; SET[TLS]=1; fi
    return 0
}

# ---------- Små hjelpere ----------
gen_pw()       { local s; s=$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9'); printf '%s' "${s:0:20}"; }
pkg_installed(){ local st; st=$(dpkg-query -W -f='${Status}' "$1" 2>/dev/null || true); [[ $st == *'install ok installed'* ]]; }
has_marker()   { [[ -f $1 ]] && grep -q "$MARKER" "$1"; }
nginx_version(){ local v; v=$(nginx -v 2>&1 || true); [[ $v =~ ([0-9]+\.[0-9]+\.[0-9]+) ]] && echo "${BASH_REMATCH[1]}"; return 0; }
version_ge()   { local x; x=$(printf '%s\n' "$2" "$1" | sort -V); [[ ${x%%$'\n'*} == "$2" ]]; }
plan()         { PLAN+=("$*"); }
csv_items()    { local IFS=','; local -a a; read -ra a <<<"$1"; local x; for x in "${a[@]}"; do x=${x// /}; [[ -n $x ]] && echo "$x"; done; return 0; }

valid_domain() { [[ $1 =~ ^([A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z]{2,63}$ ]]; }
valid_cidr()   {
    local ip=${1%/*} pfx=""; [[ $1 == */* ]] && pfx=${1#*/}
    if [[ $ip =~ ^([0-9]{1,3})\.([0-9]{1,3})\.([0-9]{1,3})\.([0-9]{1,3})$ ]]; then
        local o; for o in "${BASH_REMATCH[@]:1}"; do (( 10#$o <= 255 )) || return 1; done
        [[ -z $pfx ]] || { [[ $pfx =~ ^[0-9]{1,2}$ ]] && (( 10#$pfx <= 32 )); }
    elif [[ $ip =~ ^[0-9A-Fa-f:]+$ && $ip == *:* ]]; then
        [[ -z $pfx ]] || { [[ $pfx =~ ^[0-9]{1,3}$ ]] && (( 10#$pfx <= 128 )); }
    else return 1; fi
}
valid_cidr_list() { local x; while read -r x; do [[ -z $x ]] || valid_cidr "$x" || return 1; done < <(csv_items "$1"); return 0; }

ask() { # ask VAR "Spørsmål" [standard]
    local __v=$1 __q=$2 __def=${3-} __ans=""
    if ! interactive; then printf -v "$__v" '%s' "$__def"; return 0; fi
    read -rp "  $__q${__def:+ [$__def]}: " __ans || true
    printf -v "$__v" '%s' "${__ans:-$__def}"
}
ask_choice() { # ask_choice VAR "Spørsmål" standard valg1 valg2 ...
    local __cv=$1 q=$2 def=$3; shift 3; local reply="" c
    while true; do
        ask reply "$q ($(IFS=/; echo "$*"))" "$def"
        for c in "$@"; do [[ $reply == "$c" ]] && { printf -v "$__cv" '%s' "$c"; return 0; }; done
        interactive || die "ugyldig svar: $reply"
        echo "    Svar en av: $*"
    done
}
ask_yn() { local yn=""; ask yn "$1 (j/n)" "$2"; [[ $yn =~ ^[jJyY] ]]; }
ask_secret() { # resultat i $SECRET
    local label=$1 a b
    if ! interactive; then SECRET=$(gen_pw); remember_generated "$label"; return 0; fi
    while true; do
        read -rsp "  $label (minst 12 tegn, tom = generer): " a; echo
        if [[ -z $a ]]; then SECRET=$(gen_pw); remember_generated "$label"; return 0; fi
        (( ${#a} >= 12 )) || { echo "    For kort."; continue; }
        read -rsp "  Gjenta: " b; echo
        [[ $a == "$b" ]] && { SECRET=$a; return 0; }
        echo "    Passordene er ikke like."
    done
}
remember_generated() {
    GENERATED+=("$1: $SECRET")
    echo "  ${Y}Generert${N} $1: ${B}$SECRET${N}  ← lagre i passordhvelvet nå"
}
confirm() {
    [[ $ASSUME_YES == yes ]] && return 0
    interactive || die "ikke-interaktiv kjøring krever --yes (kjør gjerne --check først)"
    local ans=""; read -rp "  $1 (j/N): " ans || true
    [[ $ans =~ ^[jJyY] ]]
}

# ---------- Lagrede valg ----------
readonly SAVED_VARS=(DOMAIN TLS EMAIL DNS_PROVIDER CERT KEY PROXY TRUSTED_PROXIES ORIGIN_LOCK SITE_ALLOW BASIC_AUTH BASIC_USER INSECURE_HTTP PHPV)
load_conf() {
    [[ -f $CONF_FILE ]] || return 0
    INSTALLED=yes
    local line k v
    # Leses som data (ikke 'source'), kun kjente nøkler
    while IFS= read -r line; do
        [[ $line =~ ^([A-Z_]+)=(.*)$ ]] || continue
        k=${BASH_REMATCH[1]}; v=${BASH_REMATCH[2]}
        [[ " ${SAVED_VARS[*]} " == *" $k "* ]] || continue
        [[ -n ${SET[$k]+x} ]] && continue                     # flagg vinner
        if [[ $RECONFIGURE == yes && $k != PHPV ]]; then      # brukes som forslag ved spørsmål
            v=${v#\'}; v=${v%\'}; printf -v "$k" '%s' "$v"; continue
        fi
        v=${v#\'}; v=${v%\'}
        printf -v "$k" '%s' "$v"
    done <"$CONF_FILE"
    return 0
}
save_conf() {
    install -d -o root -g root -m 700 "$CONF_DIR"
    local tmp v; tmp=$(mktemp "$CONF_DIR/.install.conf.XXXXXX")
    {
        echo "# $MARKER – $(date -Is)"
        for v in "${SAVED_VARS[@]}"; do printf "%s='%s'\n" "$v" "${!v//\'/}"; done
    } >"$tmp"
    chmod 600 "$tmp"; mv "$tmp" "$CONF_FILE"
}

# ============================================================
#  1. KONTROLLER (endrer ingenting)
# ============================================================
check_system() {
    step "System"
    local id="" pretty=""
    if [[ -r /etc/os-release ]]; then id=$(. /etc/os-release; echo "${ID:-}"); pretty=$(. /etc/os-release; echo "${PRETTY_NAME:-}"); fi
    case $id in
        ubuntu|debian) ok "$pretty" ;;
        *) die "laget for Ubuntu/Debian – fant ${pretty:-ukjent OS}" ;;
    esac
    command -v systemctl >/dev/null || die "systemd mangler"
    local f cmd
    for f in "${APP_FILES[@]}" "${DEPLOY_FILES[@]}"; do
        [[ -f $SRC_DIR/$f ]] || die "finner ikke $f – kjør skriptet fra en klon av repoet"
    done
    for cmd in openssl ss dpkg-query runuser gzip; do command -v "$cmd" >/dev/null || die "mangler kommando: $cmd"; done
    [[ -f /proc/net/if_inet6 ]] || { HAVE_IPV6=no; warn "IPv6 er av på serveren – lytter kun på IPv4"; }
    ok "nødvendige verktøy finnes"
}

check_nginx() {
    step "nginx"
    command -v nginx >/dev/null || die "nginx er ikke installert. Installer først: sudo apt install nginx"
    local p found=no
    for p in nginx nginx-core nginx-full nginx-light nginx-extras; do pkg_installed "$p" && found=yes; done
    [[ $found == yes ]] || die "nginx ser ikke ut til å være installert fra apt"
    ok "nginx $(nginx_version) fra apt"
    [[ -f /etc/nginx/snippets/fastcgi-php.conf ]] || die "mangler /etc/nginx/snippets/fastcgi-php.conf"
    [[ -d /etc/nginx/sites-available && -d /etc/nginx/sites-enabled ]] || die "mangler /etc/nginx/sites-available eller sites-enabled"

    # Eksisterende oppsett må være gyldig FØR vi rører noe
    if ! nginx -t >/dev/null 2>&1; then
        nginx -t 2>&1 | sed 's/^/    /' || true
        die "nåværende nginx-oppsett feiler 'nginx -t'. Rett dette først – skriptet endrer ikke et ødelagt oppsett."
    fi
    ok "eksisterende nginx-oppsett er gyldig (nginx -t)"

    local dump others hits clash
    dump=$(nginx -T 2>/dev/null)
    grep -qE '^\s*include\s+/etc/nginx/sites-enabled/\*' <<<"$dump" \
        || die "nginx.conf inkluderer ikke /etc/nginx/sites-enabled/* – tilpasset oppsett, installer manuelt"

    # Alt fra andre filer enn vår egen
    others=$(awk -v a="$NGINX_SITE" -v b="$NGINX_LINK" '
        /^# configuration file /{ f=$4; sub(/:$/,"",f); skip=(f==a||f==b); next }
        !skip' <<<"$dump")

    # Samme server_name i et annet nettsted?
    hits=$(awk -v a="$NGINX_SITE" -v b="$NGINX_LINK" -v d="$DOMAIN" '
        /^# configuration file /{ f=$4; sub(/:$/,"",f); next }
        f!=a && f!=b { sub(/#.*/, ""); buf[f] = buf[f] " " $0 }      # uten kommentarer, hele filen samlet
        END {
            for (f in buf) {
                t = buf[f]; gsub(/[{}]/, ";", t)                     # også én-linjes server { … }
                n = split(t, st, ";")
                for (j = 1; j <= n; j++) {
                    m = split(st[j], w, /[ \t\r\n]+/); k = 1; while (k <= m && w[k] == "") k++
                    if (w[k] != "server_name") continue
                    for (i = k + 1; i <= m; i++) if (tolower(w[i]) == tolower(d)) { print f; break }
                }
            }
        }' <<<"$dump" | sort -u)
    [[ -z $hits ]] || die "domenet $DOMAIN brukes allerede av et annet nettsted i nginx:
$(sed 's/^/      /' <<<"$hits")"
    ok "ingen andre nettsteder bruker $DOMAIN"

    # Navnekollisjoner i den felles http-konteksten
    clash=$(grep -oE "\b${NGINX_NAMES}\b" <<<"$others" | sort -u | tr '\n' ' ' || true)
    [[ -z $clash ]] || die "nginx-navn som skriptet bruker finnes allerede i annen konfig: $clash"
    ok "ingen kollisjon med zone-/variabelnavn i andre nettsteder"

    # Våre egne filer – finnes de uten å være laget av oss?
    if [[ -e $NGINX_SITE ]] && ! has_marker "$NGINX_SITE"; then die "$NGINX_SITE finnes og er ikke laget av dette skriptet"; fi
    if [[ -L $NGINX_LINK && $(readlink -f "$NGINX_LINK") != "$NGINX_SITE" ]]; then die "$NGINX_LINK peker et annet sted"; fi
    if [[ -e $NGINX_LINK && ! -L $NGINX_LINK ]]; then die "$NGINX_LINK finnes og er ikke en symlink fra dette skriptet"; fi
    if [[ -e $HTPASSWD && $INSTALLED == no ]]; then die "$HTPASSWD finnes allerede (ikke fra dette skriptet)"; fi
    ok "nginx-filene til NaaS Utleie er ledige eller våre egne"

    # Uten kommentarer: default-siten til Ubuntu har «# listen 443 ssl default_server;»
    if [[ $TLS != none ]] && ! grep -qE 'listen[^;]*443[^;]*default_server' <<<"$(sed 's/#.*//' <<<"$others")"; then
        warn "ingen annen server er default_server på 443 – HTTPS-forespørsler med ukjent vertsnavn kan havne på NaaS Utleie (ufarlig hvis dette er eneste nettsted)"
    fi
    return 0
}

check_ports() {
    step "Porter"
    local p line bad="" ports="80"
    [[ $TLS != none ]] && ports="80 443"
    for p in $ports; do
        while IFS= read -r line || [[ -n $line ]]; do
            [[ -z $line || $line == *'"nginx"'* ]] && continue
            bad+="      port $p: $line"$'\n'
        done < <(ss -H -ltnp "sport = :$p" 2>/dev/null || true)
    done
    [[ -z $bad ]] || die "andre programmer enn nginx lytter på web-portene:
$bad      Stopp/flytt dem først (f.eks. apache2)."
    ok "port ${ports// //} er ledig eller brukt av nginx"
}

check_php() {
    step "PHP"
    local -a fpmv=() cand=()
    local d v f clash="" cli
    for d in /etc/php/*/fpm; do [[ -d $d ]] && fpmv+=("$(basename "$(dirname "$d")")"); done
    if (( ${#fpmv[@]} )); then
        mapfile -t fpmv < <(printf '%s\n' "${fpmv[@]}" | sort -V)
        ok "PHP-FPM finnes fra før: ${fpmv[*]} (andre pooler og php.ini endres ikke)"
    fi

    if [[ -n $PHPV && -d /etc/php/$PHPV/fpm ]]; then
        ok "bruker PHP $PHPV (fra forrige installasjon)"
    elif (( ${#fpmv[@]} )); then
        for v in "${fpmv[@]}"; do version_ge "$v" 8.1 && cand+=("$v"); done
        (( ${#cand[@]} )) || die "installert PHP-FPM (${fpmv[*]}) er eldre enn 8.1. Installer php8.1-fpm eller nyere ved siden av."
        cli=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || true)
        PHPV=${cand[-1]}
        for v in "${cand[@]}"; do [[ $v == "$cli" ]] && PHPV=$v; done
        ok "bruker eksisterende PHP $PHPV med egen pool"
    else
        PHPV=""
        PKGS+=(php-fpm php-sqlite3 php-mbstring)
        plan "installere php-fpm, php-sqlite3 og php-mbstring (distribusjonens standardversjon)"
    fi

    if [[ -n $PHPV ]]; then
        pkg_installed "php$PHPV-fpm" || die "php$PHPV-fpm er ikke installert fra apt (fant /etc/php/$PHPV/fpm)"
        if ! pkg_installed "php$PHPV-sqlite3"; then
            PKGS+=("php$PHPV-sqlite3")
            plan "installere php$PHPV-sqlite3 (blir tilgjengelig for alle PHP $PHPV-pooler, endrer ikke oppførselen deres)"
        fi
        if ! pkg_installed "php$PHPV-mbstring"; then
            PKGS+=("php$PHPV-mbstring")
            plan "installere php$PHPV-mbstring (blir tilgjengelig for alle PHP $PHPV-pooler, endrer ikke oppførselen deres)"
        fi
        [[ -x /usr/bin/php$PHPV ]] || { PKGS+=("php$PHPV-cli"); plan "installere php$PHPV-cli (trengs for å sette admin-passord)"; }
        if ! "php-fpm$PHPV" -t >/dev/null 2>&1; then
            "php-fpm$PHPV" -t 2>&1 | sed 's/^/    /' || true
            die "nåværende PHP $PHPV-FPM-oppsett feiler 'php-fpm$PHPV -t'. Rett dette først."
        fi
        ok "eksisterende PHP $PHPV-FPM-oppsett er gyldig"
    fi

    # Pool-navn / socket brukt av noen andre?
    for f in /etc/php/*/fpm/pool.d/*.conf /etc/php/*/fpm/php-fpm.conf; do
        [[ -f $f ]] || continue
        if [[ $(basename "$f") == naasutleie.conf ]]; then
            has_marker "$f" || die "$f finnes og er ikke laget av dette skriptet"
            continue
        fi
        if grep -qE '^\s*\[naasutleie\]|naasutleie\.sock' "$f"; then clash+=" $f"; fi
    done
    [[ -z $clash ]] || die "PHP-FPM-pool 'naasutleie' eller $FPM_SOCK brukes allerede i:$clash"
    ok "pool-navn og socket er ledige eller våre egne"
}

check_paths() {
    step "Filer, mapper og bruker"
    local p
    if [[ $INSTALLED == yes ]]; then
        ok "eksisterende NaaS Utleie-installasjon – oppdateres"
        id "$APP_USER" >/dev/null 2>&1 || plan "opprette systembruker $APP_USER (forrige kjøring ble avbrutt før den ble laget)"
        if [[ -e $LOGROTATE ]] && ! has_marker "$LOGROTATE"; then die "$LOGROTATE er ikke laget av dette skriptet"; fi
        return 0
    fi
    for p in "$APP_DIR" "$APP_DIR.new" "$DATA_DIR" "$LOG_DIR" "$CONF_DIR" "$LOGROTATE" "$BACKUP_UNIT" "$BACKUP_TIMER" \
             "$CERT_DIR" "$CERT_UNIT" "$CERT_TIMER"; do
        [[ -e $p ]] && die "$p finnes allerede, men ingen NaaS Utleie-installasjon er registrert. Flytt/fjern den først."
    done
    id "$APP_USER" >/dev/null 2>&1 && die "systembrukeren $APP_USER finnes allerede (ikke laget av dette skriptet)"
    getent group "$APP_USER" >/dev/null && die "gruppen $APP_USER finnes allerede"
    id www-data >/dev/null 2>&1 || die "brukeren www-data mangler (nginx fra apt forventes)"
    ok "ingen eksisterende filer, mapper eller brukere med samme navn"
}

check_tools() {
    pkg_installed sqlite3 || { PKGS+=(sqlite3); plan "installere sqlite3 (sikkerhetskopi)"; }
    command -v curl >/dev/null || { PKGS+=(curl); plan "installere curl"; }
    if [[ $TLS == letsencrypt ]] && ! command -v certbot >/dev/null; then
        PKGS+=(certbot); plan "installere certbot"
    fi
    if uses_dns01 && ! command -v dig >/dev/null; then
        PKGS+=(bind9-dnsutils); plan "installere bind9-dnsutils (dig, for å se når DNS er oppdatert)"
    fi
    return 0
}

# ---------- Innstillinger ----------
configure() {
    step "Innstillinger"
    if [[ $INSTALLED == yes && $RECONFIGURE == no ]]; then
        ok "bruker lagrede innstillinger (endre med --reconfigure)"; return 0
    fi
    if interactive; then
        while [[ -z ${SET[DOMAIN]+x} ]]; do
            ask DOMAIN "Domene (f.eks. naas.firma.no)" "$DOMAIN"
            valid_domain "$DOMAIN" && break; echo "    Ugyldig domene."
        done

        if [[ -z ${SET[TLS]+x} ]]; then
            if ask_yn "Skal serveren ha eget SSL-sertifikat? (n = Cloudflare/proxy tar seg av SSL)" "$([[ $TLS == none ]] && echo n || echo j)"; then
                ask_choice TLS "Type sertifikat" "$([[ $TLS == custom ]] && echo custom || echo letsencrypt)" letsencrypt custom
            else
                TLS=none
            fi
        fi
        if [[ $TLS == custom && -z ${SET[CERT]+x} ]]; then
            ask CERT "Sti til sertifikat (fullchain, PEM)" "$CERT"
            ask KEY  "Sti til privat nøkkel (PEM)" "$KEY"
        fi
        if [[ $TLS == letsencrypt && -z ${SET[DNS_PROVIDER]+x} ]]; then
            echo "  Let's Encrypt må bekrefte at du eier domenet:"
            echo "    http       – port 80 må være åpen fra internett"
            echo "    cloudflare – via DNS hos Cloudflare, ingen åpne porter kreves"
            echo "    domeneshop – via DNS hos Domeneshop, ingen åpne porter kreves"
            ask_choice DNS_PROVIDER "Bekreft via" "${DNS_PROVIDER/none/http}" http cloudflare domeneshop
            DNS_PROVIDER=${DNS_PROVIDER/http/none}
        fi
        if [[ $TLS == letsencrypt && -z ${SET[EMAIL]+x} ]]; then ask EMAIL "E-post til Let's Encrypt (tom = ingen)" "$EMAIL"; fi

        if [[ -z ${SET[PROXY]+x} ]]; then
            ask_choice PROXY "Står det en proxy foran serveren" "${PROXY:-$([[ $TLS == none ]] && echo cloudflare || echo none)}" none cloudflare other
        fi
        if [[ $PROXY == other && -z ${SET[TRUSTED_PROXIES]+x} ]]; then
            ask TRUSTED_PROXIES "IP-nett til proxyen (kommaseparert)" "$TRUSTED_PROXIES"
        fi
        if [[ $TLS == none && $PROXY == none && $INSECURE_HTTP != yes ]]; then
            warn "uten SSL og uten proxy går passord og data ukryptert over nettet"
            if ask_yn "Fortsette med ren HTTP (kun for test)?" n; then INSECURE_HTTP=yes; else die "avbrutt – velg SSL eller proxy"; fi
        fi

        echo
        echo "  Tilgang – IP-nett kommaseparert, f.eks. 10.0.0.0/8,192.168.1.0/24 (tom = ingen begrensning)"
        [[ -n ${SET[SITE_ALLOW]+x} ]]  || ask SITE_ALLOW  "Begrens nettstedet til (anbefalt: kontor/VPN)" "$SITE_ALLOW"
        if [[ -z ${SET[BASIC_AUTH]+x} ]]; then
            if ask_yn "Basic auth (ekstra passord i nginx) foran hele nettstedet?" "$([[ $BASIC_AUTH == yes ]] && echo j || echo n)"; then BASIC_AUTH=yes; else BASIC_AUTH=no; fi
        fi
        if [[ $BASIC_AUTH == yes && -z ${SET[BASIC_USER]+x} ]]; then ask BASIC_USER "Brukernavn for basic auth" "$BASIC_USER"; fi
    fi
    TLS=${TLS:-letsencrypt}
    PROXY=${PROXY:-none}
    ok "valg registrert"
}

validate() {
    [[ -n $DOMAIN ]]                 || die "domene mangler (--domain)"
    valid_domain "$DOMAIN"           || die "ugyldig domene: $DOMAIN"
    [[ $TLS =~ ^(letsencrypt|custom|none)$ ]]   || die "--tls må være letsencrypt, custom eller none"
    [[ $DNS_PROVIDER =~ ^(none|cloudflare|domeneshop)$ ]] || die "--dns-provider må være none, cloudflare eller domeneshop"
    if [[ $TLS != letsencrypt ]]; then
        [[ -z ${SET[DNS_PROVIDER]+x} || $DNS_PROVIDER == none ]] || die "--dns-provider gjelder bare --tls letsencrypt"
        DNS_PROVIDER=none
    fi
    [[ -z $DNS_CREDS_FILE || $DNS_PROVIDER != none ]] || die "--dns-credentials krever --dns-provider cloudflare eller domeneshop"
    [[ $PROXY =~ ^(none|cloudflare|other)$ ]]   || die "--proxy må være none, cloudflare eller other"
    valid_cidr_list "$SITE_ALLOW"      || die "ugyldig IP-liste (site-allow): $SITE_ALLOW"
    valid_cidr_list "$TRUSTED_PROXIES" || die "ugyldig IP-liste (trusted-proxies): $TRUSTED_PROXIES"
    [[ $BASIC_USER =~ ^[A-Za-z0-9._-]{1,32}$ ]] || die "ugyldig brukernavn for basic auth"
    if [[ -n $EMAIL && ! $EMAIL =~ ^[^[:space:]@]+@[^[:space:]@]+\.[^[:space:]@]+$ ]]; then die "ugyldig e-post: $EMAIL"; fi

    if [[ $TLS == custom ]]; then
        [[ -r $CERT && -r $KEY ]] || die "finner ikke sertifikat/nøkkel: '$CERT' / '$KEY'"
        openssl x509 -in "$CERT" -noout 2>/dev/null || die "$CERT er ikke et gyldig PEM-sertifikat"
        openssl pkey -in "$KEY" -noout 2>/dev/null  || die "$KEY er ikke en gyldig PEM-nøkkel"
        [[ $(openssl x509 -in "$CERT" -noout -pubkey | openssl sha256) == "$(openssl pkey -in "$KEY" -pubout | openssl sha256)" ]] \
            || die "sertifikat og nøkkel hører ikke sammen"
        openssl x509 -in "$CERT" -noout -checkend 0 >/dev/null || die "sertifikatet $CERT er utløpt"
        [[ $(openssl x509 -in "$CERT" -noout -checkhost "$DOMAIN" 2>/dev/null || true) == *'does match'* ]] \
            || warn "sertifikatet ser ikke ut til å gjelde $DOMAIN"
        openssl x509 -in "$CERT" -noout -checkend $((30*86400)) >/dev/null || warn "sertifikatet utløper innen 30 dager"
        [[ $CERT == /etc/* || $CERT == /usr/* ]] || warn "sertifikatet ligger i $(dirname "$CERT") – flytt gjerne til /etc/ssl/ så det ikke slettes ved et uhell"
    fi
    if [[ $PROXY == other && -z $TRUSTED_PROXIES ]]; then die "--proxy other krever --trusted-proxies"; fi
    if [[ $TLS == none && $PROXY == none && $INSECURE_HTTP != yes ]]; then
        die "--tls none uten proxy betyr ukryptert trafikk. Bruk --proxy cloudflare/other, eller --insecure-http for test."
    fi
    if [[ $BASIC_AUTH == no && -z $SITE_ALLOW ]]; then
        warn "innloggingssiden er åpen mot hele internett (appen har egen innlogging og sperre etter 5 feil). Vurder --site-allow eller --basic-auth."
    fi
    if [[ -n $ADMIN_EMAIL && ! $ADMIN_EMAIL =~ ^[^[:space:]@]+@[^[:space:]@]+\.[^[:space:]@]+$ ]]; then die "ugyldig e-post: $ADMIN_EMAIL"; fi
    if [[ $PROXY == cloudflare && $TLS == letsencrypt && $DNS_PROVIDER == none ]]; then
        warn "Let's Encrypt bak Cloudflare kan feile («Always Use HTTPS»). Anbefalt: --dns-provider cloudflare, eller Cloudflare Origin Certificate med --tls custom, og SSL-modus Full (strict)."
    fi
    if [[ $PROXY == cloudflare && $TLS == none ]]; then
        warn "trafikken mellom Cloudflare og serveren blir ukryptert (Cloudflare «Flexible»). Tryggere: Origin Certificate med --tls custom."
    fi
    if [[ $PROXY != none && $ORIGIN_LOCK == no ]]; then
        warn "uten origin-lås kan serveren nås direkte utenom proxyen"
    fi
    return 0
}

# ---------- DNS-01 ----------
uses_dns01() { [[ $TLS == letsencrypt && $DNS_PROVIDER != none ]]; }
dns_keys() {
    case $DNS_PROVIDER in
        cloudflare) echo CLOUDFLARE_API_TOKEN ;;
        domeneshop) echo DOMENESHOP_TOKEN DOMENESHOP_SECRET ;;
    esac
}
dns_creds_from() { # leser nøklene til valgt leverandør fra en fil → $DNS_CREDS. Leses som data, ikke 'source'
    local key line v out=""
    for key in $(dns_keys); do
        v=""
        while IFS= read -r line || [[ -n $line ]]; do
            line=${line%$'\r'}
            [[ $line =~ ^[[:space:]]*$key[[:space:]]*=[[:space:]]*(.*[^[:space:]])[[:space:]]*$ ]] && v=${BASH_REMATCH[1]}
        done <"$1"
        v=${v#[\"\']}; v=${v%[\"\']}
        [[ $v =~ ^[[:graph:]]+$ ]] || return 1
        out+="$key=$v"$'\n'
    done
    DNS_CREDS=$out
}
dns_credentials() { # endrer ingenting – nøkkelen lagres først når planen er bekreftet
    uses_dns01 || return 0
    step "DNS-nøkkel ($DNS_PROVIDER)"
    local saved=no key v
    if [[ -n $DNS_CREDS_FILE ]]; then
        [[ -r $DNS_CREDS_FILE ]] || die "finner ikke $DNS_CREDS_FILE"
        dns_creds_from "$DNS_CREDS_FILE" || die "$DNS_CREDS_FILE må inneholde: $(dns_keys) (én per linje, NAVN=verdi)"
        DNS_CREDS_NEW=yes
    else
        [[ -f $DNS_CONF ]] && dns_creds_from "$DNS_CONF" && saved=yes
        if [[ $saved == no || $RECONFIGURE == yes ]] && interactive; then
            case $DNS_PROVIDER in
                cloudflare)
                    info "Lag et API-token på https://dash.cloudflare.com/profile/api-tokens"
                    info "med malen «Edit zone DNS», og begrens det til sonen domenet ligger i." ;;
                domeneshop)
                    info "Lag token og secret på https://www.domeneshop.no/admin?view=api"
                    info "Nøkkelen kan endre DNS for alle domenene på kontoen, så del den ikke." ;;
            esac
            local out="" keep=""
            [[ $saved == yes ]] && keep=" (tom = behold lagret)"
            for key in $(dns_keys); do
                while true; do
                    read -rsp "  $key$keep: " v || die "avbrutt"; echo
                    [[ -z $v && $saved == yes && -z $out ]] && break 2      # behold lagret nøkkel
                    [[ $v =~ ^[[:graph:]]+$ ]] && break
                    echo "    Må fylles ut, uten mellomrom."
                done
                out+="$key=$v"$'\n'; keep=""
            done
            if [[ -n $v ]]; then DNS_CREDS=$out; DNS_CREDS_NEW=yes; fi
        elif [[ $saved == no ]]; then
            die "API-nøkkel for $DNS_PROVIDER mangler – oppgi --dns-credentials FIL"
        fi
    fi

    # Test mot API-et (kun lesing). Hoppes over ved vanlig oppdatering, så den ikke er avhengig av API-et.
    if [[ $DNS_CREDS_NEW == no && -f $CERT_DIR/config/live/$DOMAIN/fullchain.pem ]]; then ok "bruker lagret nøkkel"; return 0; fi
    if ! command -v python3 >/dev/null; then info "nøkkelen testes når sertifikatet hentes (python3 er ikke installert ennå)"; return 0; fi
    local zone
    if zone=$(NAAS_DNS_PROVIDER=$DNS_PROVIDER python3 "$SRC_DIR/bin/dns-hook.py" check "$DOMAIN" 2>&1 <<<"$DNS_CREDS"); then
        ok "nøkkelen virker og har tilgang til $zone"
    else
        die "$zone
      Ingenting er endret. Rett nøkkelen eller tilgangen og kjør på nytt$([[ $DNS_CREDS_NEW == no ]] && echo " med --reconfigure")."
    fi
}

resolve_proxy_ips() {
    PROXY_CIDRS=""
    case $PROXY in
        cloudflare)
            local list="" x all_ok=yes n=0
            if command -v curl >/dev/null; then
                list=$( { curl -fsS --max-time 10 https://www.cloudflare.com/ips-v4 && echo && curl -fsS --max-time 10 https://www.cloudflare.com/ips-v6; } 2>/dev/null | tr -s '\n' ',' ) || list=""
            fi
            list=${list%,}
            while read -r x; do [[ -z $x ]] && continue; n=$((n+1)); valid_cidr "$x" || all_ok=no; done < <(csv_items "$list")
            if [[ $all_ok == yes ]] && (( n >= 10 )); then
                PROXY_CIDRS=$list; ok "hentet Cloudflare sine IP-nett ($n stk)"
            else
                PROXY_CIDRS=$CF_FALLBACK; warn "kunne ikke hente Cloudflare sine IP-nett – bruker innebygd liste"
            fi ;;
        other) PROXY_CIDRS=$TRUSTED_PROXIES ;;
    esac
    return 0
}

show_plan() {
    step "Plan"
    case $TLS in
        letsencrypt) info "SSL        : Let's Encrypt via $([[ $DNS_PROVIDER == none ]] && echo "HTTP på port 80" || echo "DNS hos $DNS_PROVIDER") (fornyes automatisk)" ;;
        custom)      info "SSL        : eget sertifikat $CERT" ;;
        none)        info "SSL        : ingen på serveren (kun port 80)" ;;
    esac
    case $PROXY in
        none)        info "Proxy      : ingen" ;;
        cloudflare)  info "Proxy      : Cloudflare – ekte klient-IP fra CF-Connecting-IP$([[ $ORIGIN_LOCK == yes ]] && echo ", kun trafikk via Cloudflare slippes inn")" ;;
        other)       info "Proxy      : $TRUSTED_PROXIES – X-Forwarded-For$([[ $ORIGIN_LOCK == yes ]] && echo ", kun trafikk via proxyen slippes inn")" ;;
    esac
    info "Domene     : $DOMAIN"
    local acc=("appens innlogging")
    [[ $BASIC_AUTH == yes ]] && acc+=("basic auth ($BASIC_USER)")
    [[ -n $SITE_ALLOW ]] && acc+=("kun fra $SITE_ALLOW")
    local joined="" a; for a in "${acc[@]}"; do joined+="${joined:+ + }$a"; done
    info "Tilgang    : $joined"
    echo
    if [[ $INSTALLED == no ]]; then
        plan "opprette systembruker $APP_USER (ingen innlogging)"
        plan "opprette $APP_DIR (kode, root-eid, skrivebeskyttet), $DATA_DIR og $LOG_DIR"
    else
        plan "oppdatere koden i $APP_DIR (database og passord beholdes)"
    fi
    plan "skrive PHP-FPM-pool for PHP ${PHPV:-(ny)} og gjøre graceful reload (andre pooler kjører videre)"
    if uses_dns01; then
        id "$CERT_USER" >/dev/null 2>&1 || plan "opprette systembruker $CERT_USER (ingen innlogging, henter og fornyer sertifikatet uten root)"
        [[ $DNS_CREDS_NEW == yes ]] && plan "lagre DNS-nøkkelen i $DNS_CONF (kun lesbar for root)"
        [[ -f $CERT_DIR/config/live/$DOMAIN/fullchain.pem ]] || plan "hente Let's Encrypt-sertifikat for $DOMAIN via DNS (midlertidig TXT-oppføring _acme-challenge.$DOMAIN)"
        plan "skrive $CERT_TIMER (sjekker fornyelse to ganger i døgnet)"
    elif [[ $TLS == letsencrypt && ! -f /etc/letsencrypt/live/$DOMAIN/fullchain.pem ]]; then
        plan "hente Let's Encrypt-sertifikat for $DOMAIN (certbot --webroot, rører ikke andre sertifikater)"
    fi
    plan "skrive $NGINX_SITE, teste med nginx -t og gjøre graceful reload (rulles tilbake ved feil)"
    plan "skrive $LOGROTATE og nattlig sikkerhetskopi ($BACKUP_TIMER, 14 dager i $DATA_DIR/backup)"
    local p; for p in "${PLAN[@]}"; do info "• $p"; done
    echo
    info "Endres IKKE: nginx.conf, php.ini, andre nettsteder/pooler, default-site, brannmur, andre sertifikater."
    info "Ingen eksisterende pakker oppgraderes (apt --no-upgrade)."
}

# ============================================================
#  2. INSTALLASJON
# ============================================================
install_packages() {
    step "Pakker"
    if (( ${#PKGS[@]} == 0 )); then ok "alt som trengs er installert"; return 0; fi
    # needrestart (Ubuntu) kan ellers restarte andre tjenester etter apt – kun list, ikke restart
    export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=l NEEDRESTART_SUSPEND=1
    apt-get update -qq
    apt-get install -y -qq --no-upgrade --no-install-recommends "${PKGS[@]}" >/dev/null
    if [[ -z $PHPV ]]; then
        local d; for d in /etc/php/*/fpm; do [[ -d $d ]] && PHPV=$(basename "$(dirname "$d")"); done
        [[ -n $PHPV ]] || die "fant ikke PHP-FPM etter installasjon"
        version_ge "$PHPV" 8.1 || die "PHP $PHPV er for gammel (krever 8.1+)"
    fi
    local extra=()
    [[ -x /usr/bin/php$PHPV ]] || extra+=("php$PHPV-cli")
    pkg_installed "php$PHPV-sqlite3" || extra+=("php$PHPV-sqlite3")
    pkg_installed "php$PHPV-mbstring" || extra+=("php$PHPV-mbstring")
    if (( ${#extra[@]} )); then
        apt-get install -y -qq --no-upgrade --no-install-recommends "${extra[@]}" >/dev/null
        PKGS+=("${extra[@]}")
    fi
    ok "installert: ${PKGS[*]}"
}

verify_php_modules() {
    compgen -G "/etc/php/$PHPV/fpm/conf.d/*pdo_sqlite*" >/dev/null || die "pdo_sqlite er ikke aktivert for PHP $PHPV-FPM"
    [[ -x /usr/bin/php$PHPV ]] || die "/usr/bin/php$PHPV mangler etter installasjon (php$PHPV-cli)"
    local mods; mods=$("/usr/bin/php$PHPV" -m 2>/dev/null || true)
    grep -qix 'pdo_sqlite' <<<"$mods" || die "pdo_sqlite mangler for php$PHPV-cli"
    compgen -G "/etc/php/$PHPV/fpm/conf.d/*mbstring*" >/dev/null || die "mbstring er ikke aktivert for PHP $PHPV-FPM"
    ok "PHP $PHPV med pdo_sqlite og mbstring"
}

create_user_dirs() {
    step "Bruker og mapper"
    if ! id "$APP_USER" >/dev/null 2>&1; then
        useradd --system --user-group --no-create-home --home-dir /nonexistent --shell /usr/sbin/nologin "$APP_USER"
        ok "systembruker $APP_USER"
    fi
    install -d -o "$APP_USER" -g "$APP_USER" -m 750 "$DATA_DIR" "$DATA_DIR/sessions" "$DATA_DIR/backup" "$LOG_DIR"
    find "$DATA_DIR" "$LOG_DIR" -mindepth 1 \( ! -user "$APP_USER" -o ! -group "$APP_USER" \) -exec chown "$APP_USER:$APP_USER" {} +
    [[ -d $ACME_DIR ]] || install -d -o root -g root -m 755 "$ACME_DIR"
    ok "$DATA_DIR og $LOG_DIR (750, $APP_USER)"
}

deploy_code() {
    step "Kode → $APP_DIR"
    local new=$APP_DIR.new old=$APP_DIR.old f
    rm -rf "$new" "$old"
    install -d -o root -g root -m 755 "$new" "$new/bin" "$new/lib" "$new/lang" "$new/pages"
    for f in "${APP_FILES[@]}"; do install -o root -g root -m 644 "$SRC_DIR/$f" "$new/$f"; done
    chmod 755 "$new/bin/backup.sh" "$new/bin/cert.sh"
    # Vises under Admin → Systemstatus
    if [[ -d $SRC_DIR/.git ]] && command -v git >/dev/null; then
        git -C "$SRC_DIR" log -1 --format='%h %cs' >"$new/VERSION" 2>/dev/null || rm -f "$new/VERSION"
        [[ -f $new/VERSION ]] && chmod 644 "$new/VERSION"
    fi
    [[ -d $APP_DIR ]] && mv "$APP_DIR" "$old"
    mv "$new" "$APP_DIR"
    rm -rf "$old"
    ok "${#APP_FILES[@]} appfiler, root-eid og skrivebeskyttet"
    if [[ -d $SRC_DIR/.git ]] && command -v git >/dev/null; then ok "versjon $(git -C "$SRC_DIR" rev-parse --short HEAD 2>/dev/null || echo ?)"; fi
    return 0
}

fpm_reload() { # graceful – andre pooler avbrytes ikke
    local svc="php$1-fpm"
    if systemctl is-active --quiet "$svc"; then systemctl reload "$svc"; else systemctl enable --quiet --now "$svc"; fi
}

setup_php_fpm() {
    step "PHP-FPM-pool (PHP $PHPV)"
    local pool=/etc/php/$PHPV/fpm/pool.d/naasutleie.conf f v backup="" i
    # Ved bytte av PHP-versjon: fjern vår pool fra gammel versjon
    for f in /etc/php/*/fpm/pool.d/naasutleie.conf; do
        [[ -f $f && $f != "$pool" ]] && has_marker "$f" || continue
        v=${f#/etc/php/}; v=${v%%/*}
        rm -f "$f"; fpm_reload "$v" || true; ok "fjernet gammel pool for PHP $v"
    done
    [[ -f $pool ]] && { backup=$(mktemp); cp -a "$pool" "$backup"; }
    install -o root -g root -m 644 "$SRC_DIR/deploy/php-fpm-naasutleie.conf" "$pool"
    if ! "php-fpm$PHPV" -t >/dev/null 2>&1; then
        "php-fpm$PHPV" -t 2>&1 | sed 's/^/    /' || true
        if [[ -n $backup ]]; then mv "$backup" "$pool"; else rm -f "$pool"; fi
        die "PHP-FPM-testen feilet med den nye poolen – fjernet igjen, ingenting er lastet"
    fi
    [[ -n $backup ]] && rm -f "$backup"
    fpm_reload "$PHPV"
    for i in {1..40}; do [[ -S $FPM_SOCK ]] && break; sleep 0.25; done
    [[ -S $FPM_SOCK ]] || die "$FPM_SOCK ble ikke opprettet – se: journalctl -u php$PHPV-fpm"
    install -o root -g root -m 644 "$SRC_DIR/deploy/logrotate-naasutleie" "$LOGROTATE"
    ok "pool lastet med graceful reload"
}

# ---------- nginx-konfig ----------
listen_lines() { # listen_lines PORT [ssl]
    local port=$1 ssl=${2-}
    echo "    listen $port${ssl:+ ssl};"
    [[ $HAVE_IPV6 == yes ]] && echo "    listen [::]:$port${ssl:+ ssl};"
    return 0
}
allow_lines() { local x; while read -r x; do echo "$2allow $x;"; done < <(csv_items "$1"); echo "$2deny  all;"; }

app_server_body() {
    local https_param="" x
    [[ $TLS == none && $PROXY != none ]] && https_param="        fastcgi_param HTTPS \$naasutleie_https if_not_empty;"
    if [[ $PROXY != none ]]; then
        echo "    # Ekte klient-IP fra proxyen"
        while read -r x; do echo "    set_real_ip_from $x;"; done < <(csv_items "$PROXY_CIDRS")
        if [[ $PROXY == cloudflare ]]; then
            echo "    real_ip_header CF-Connecting-IP;"
        else
            echo "    real_ip_header X-Forwarded-For;"
            echo "    real_ip_recursive on;"
        fi
        if [[ $ORIGIN_LOCK == yes ]]; then
            echo "    # Origin-lås: kun trafikk som kommer via proxyen (og localhost)"
            echo "    if (\$naasutleie_from_proxy = 0) { return 444; }"
        fi
        echo
    fi
    echo "    root $APP_DIR;"
    echo "    server_tokens off;"
    echo "    client_max_body_size 2m;   # CSV-import limes inn i et tekstfelt"
    echo
    [[ $TLS != none ]] && echo '    add_header Strict-Transport-Security "max-age=31536000" always;'
    echo '    add_header X-Content-Type-Options "nosniff" always;'
    echo '    add_header X-Frame-Options "DENY" always;'
    echo '    add_header Referrer-Policy "same-origin" always;'
    echo
    echo "    # Logg uten query-string (søk og kundenavn havner ikke i loggen)"
    echo "    access_log /var/log/nginx/naasutleie.access.log naasutleie_noquery;"
    echo "    error_log  /var/log/nginx/naasutleie.error.log;"
    echo
    echo "    # Tilgang til hele nettstedet"
    if [[ -n $SITE_ALLOW ]]; then allow_lines "$SITE_ALLOW" "    "; else echo "    # (åpent)"; fi
    echo
    echo "    # Kun disse filene er tilgjengelige – alt annet gir 404"
    echo "    location = / {"
    echo "        rewrite ^ /index.php last;"
    echo "    }"
    echo
    if [[ $BASIC_AUTH == yes ]]; then
        echo "    auth_basic \"NaaS Utleie\";"
        echo "    auth_basic_user_file $HTPASSWD;"
        echo
    fi
    echo "    # Hele appen går gjennom index.php (sidene i pages/ og lib/ kan ikke nås direkte)"
    echo "    location = /index.php {"
    echo "        limit_req zone=naasutleie_app  burst=120 nodelay;"
    echo "        limit_req zone=naasutleie_post burst=30 nodelay;"
    echo "        limit_req_status 429;"
    echo
    echo "        include snippets/fastcgi-php.conf;"
    [[ -n $https_param ]] && echo "$https_param"
    echo "        fastcgi_pass unix:$FPM_SOCK;"
    echo "    }"
    echo
    echo "    location = /style.css { expires 1h; }"
    echo "    location = /app.js    { expires 1h; }"
    echo "    location = /theme.js  { expires 1h; }"
    echo
    echo "    location / {"
    echo "        return 404;"
    echo "    }"
}

render_nginx() { # render_nginx full|bootstrap
    local mode=$1 x
    cat <<EOF
# $MARKER
# Ikke rediger – filen skrives på nytt ved neste kjøring. Endre med: sudo ./install.sh --reconfigure
# Domene: $DOMAIN · SSL: $TLS · Proxy: $PROXY

map \$request_method \$naasutleie_post_key {
    POST    \$binary_remote_addr;
    default "";
}
limit_req_zone \$naasutleie_post_key  zone=naasutleie_post:10m rate=60r/m;
limit_req_zone \$binary_remote_addr zone=naasutleie_app:10m  rate=300r/m;

log_format naasutleie_noquery '\$remote_addr - \$remote_user [\$time_local] '
                             '"\$request_method \$uri \$server_protocol" \$status \$body_bytes_sent '
                             '"\$http_user_agent"';
EOF
    if [[ $PROXY != none ]]; then
        echo
        echo "# Kommer forespørselen fra proxyen? (brukes til origin-lås)"
        echo "geo \$realip_remote_addr \$naasutleie_from_proxy {"
        echo "    default 0;"
        echo "    127.0.0.1 1;"
        echo "    ::1 1;"
        while read -r x; do echo "    $x 1;"; done < <(csv_items "$PROXY_CIDRS")
        echo "}"
        if [[ $TLS == none ]]; then
            echo
            echo "# Proxyen terminerer SSL – fortell PHP om den opprinnelige forespørselen var HTTPS"
            echo "map \$http_x_forwarded_proto \$naasutleie_https {"
            echo "    default \"\";"
            echo "    https   on;"
            echo "}"
        fi
    fi
    echo

    if [[ $TLS == none ]]; then
        echo "server {"
        listen_lines 80
        echo "    server_name $DOMAIN;"
        echo
        app_server_body
        echo "}"
        return 0
    fi

    echo "server {"
    listen_lines 80
    echo "    server_name $DOMAIN;"
    echo "    server_tokens off;"
    echo
    echo "    location ^~ /.well-known/acme-challenge/ {"
    echo "        root $ACME_DIR;"
    echo "        default_type text/plain;"
    echo "    }"
    echo "    location / {"
    echo "        return 301 https://\$host\$request_uri;"
    echo "    }"
    echo "}"
    [[ $mode == bootstrap ]] && return 0

    echo
    echo "server {"
    listen_lines 443 ssl
    version_ge "$(nginx_version)" 1.25.1 && echo "    http2 on;"
    echo "    server_name $DOMAIN;"
    echo
    echo "    ssl_certificate     $SSL_CERT;"
    echo "    ssl_certificate_key $SSL_KEY;"
    echo "    ssl_protocols TLSv1.2 TLSv1.3;"
    echo "    ssl_prefer_server_ciphers off;"
    echo "    ssl_session_cache shared:naasutleie_ssl:10m;"
    echo "    ssl_session_tickets off;"
    echo
    app_server_body
    echo "}"
}

write_nginx() { # write_nginx full|bootstrap
    local mode=$1 backup="" had_link=no tmp
    [[ -f $NGINX_SITE ]] && { backup=$(mktemp); cp -a "$NGINX_SITE" "$backup"; }
    [[ -L $NGINX_LINK ]] && had_link=yes
    tmp=$(mktemp /etc/nginx/sites-available/.naasutleie.XXXXXX)
    render_nginx "$mode" >"$tmp"; chmod 644 "$tmp"; mv "$tmp" "$NGINX_SITE"
    ln -sfn "$NGINX_SITE" "$NGINX_LINK"
    if ! nginx -t >/dev/null 2>&1; then
        nginx -t 2>&1 | sed 's/^/    /' || true
        if [[ -n $backup ]]; then mv "$backup" "$NGINX_SITE"; else rm -f "$NGINX_SITE"; fi
        [[ $had_link == no ]] && rm -f "$NGINX_LINK"
        die "nginx -t feilet med ny konfig – forrige tilstand er lagt tilbake, nginx er ikke lastet på nytt"
    fi
    [[ -n $backup ]] && rm -f "$backup"
    if systemctl is-active --quiet nginx; then systemctl reload nginx; else systemctl enable --quiet --now nginx; fi
    return 0
}

write_root_file() { # write_root_file FIL – innhold fra stdin, 600 root
    local tmp; tmp=$(mktemp "$CONF_DIR/.tmp.XXXXXX")
    cat >"$tmp"; chmod 600 "$tmp"; mv "$tmp" "$1"
}

setup_dns01() {
    local since
    SSL_CERT=$CERT_DIR/config/live/$DOMAIN/fullchain.pem
    SSL_KEY=$CERT_DIR/config/live/$DOMAIN/privkey.pem
    if ! id "$CERT_USER" >/dev/null 2>&1; then
        useradd --system --user-group --no-create-home --home-dir "$CERT_DIR" --shell /usr/sbin/nologin "$CERT_USER"
        ok "systembruker $CERT_USER"
    fi
    printf '%s\n' "NAAS_DOMAIN=$DOMAIN" "NAAS_EMAIL=$EMAIL" "NAAS_DNS_PROVIDER=$DNS_PROVIDER" | write_root_file "$CERT_ENV"
    install -o root -g root -m 644 "$SRC_DIR/deploy/naasutleie-cert.service" "$CERT_UNIT"
    install -o root -g root -m 644 "$SRC_DIR/deploy/naasutleie-cert.timer" "$CERT_TIMER"
    systemctl daemon-reload

    # Første henting går gjennom samme tjeneste som fornyelsen, så den er prøvd fra dag én
    [[ -f $SSL_CERT ]] || info "henter sertifikat for $DOMAIN via $DNS_PROVIDER (tar normalt noen minutter, DNS må oppdateres)…"
    since=$(date '+%Y-%m-%d %H:%M:%S')
    if ! systemctl start naasutleie-cert.service; then
        journalctl -u naasutleie-cert.service --since "$since" --no-pager -o cat 2>/dev/null | tail -n 30 | sed 's/^/    /' || true
        if [[ -f $SSL_CERT ]]; then
            warn "kunne ikke sjekke fornyelse av sertifikatet nå – det gamle brukes videre. Se: journalctl -u naasutleie-cert"
        else
            die "fikk ikke hentet sertifikat for $DOMAIN via $DNS_PROVIDER. Rett feilen over og kjør skriptet på nytt."
        fi
    fi
    [[ -f $SSL_CERT ]] || die "certbot fullførte, men $SSL_CERT finnes ikke"
    systemctl enable --quiet --now naasutleie-cert.timer
    ok "sertifikat fra Let's Encrypt, gyldig til $(date -d "$(openssl x509 -in "$SSL_CERT" -noout -enddate | cut -d= -f2)" +%F) (fornyes automatisk)"
    if [[ -d /etc/letsencrypt/live/$DOMAIN ]]; then
        info "Det gamle sertifikatet fra HTTP-metoden kan fjernes: sudo certbot delete --cert-name $DOMAIN"
    fi
}

remove_dns01() { # fjerner timer og DNS-nøkkel når metoden ikke lenger brukes
    if has_marker "$CERT_TIMER"; then
        systemctl disable --quiet --now naasutleie-cert.timer 2>/dev/null || true
        rm -f "$CERT_TIMER" "$CERT_UNIT"; systemctl daemon-reload
        ok "sertifikat-timer fjernet"
    fi
    rm -f "$DNS_CONF" "$CERT_ENV"
}

setup_tls() {
    step "SSL"
    case $TLS in
        none)
            ok "ingen sertifikat på serveren – $([[ $PROXY == none ]] && echo "ren HTTP (--insecure-http)" || echo "proxyen terminerer SSL")"; return 0 ;;
        custom)
            SSL_CERT=$CERT SSL_KEY=$KEY; ok "eget sertifikat $CERT"; return 0 ;;
    esac
    if uses_dns01; then setup_dns01; return 0; fi
    SSL_CERT=/etc/letsencrypt/live/$DOMAIN/fullchain.pem
    SSL_KEY=/etc/letsencrypt/live/$DOMAIN/privkey.pem
    if [[ -f $SSL_CERT ]]; then ok "Let's Encrypt-sertifikat finnes for $DOMAIN"; return 0; fi
    local before=""; [[ -f $NGINX_SITE ]] && { before=$(mktemp); cp -a "$NGINX_SITE" "$before"; }
    write_nginx bootstrap
    local mail=(--register-unsafely-without-email); [[ -n $EMAIL ]] && mail=(--email "$EMAIL")
    info "henter sertifikat for $DOMAIN (DNS må peke hit og port 80 være åpen inn)…"
    if ! certbot certonly --webroot -w "$ACME_DIR" -d "$DOMAIN" --cert-name "$DOMAIN" "${mail[@]}" \
            --agree-tos --non-interactive --keep-until-expiring --deploy-hook "systemctl reload nginx"; then
        # Legg tilbake siden slik den var (eller fjern den ved første installasjon)
        if [[ -n $before ]]; then mv "$before" "$NGINX_SITE"; else rm -f "$NGINX_LINK" "$NGINX_SITE"; fi
        nginx -t >/dev/null 2>&1 && systemctl reload nginx || true
        die "certbot feilet. Sjekk DNS for $DOMAIN og at port 80 er åpen inn. (Uten port 80: --dns-provider cloudflare eller domeneshop)"
    fi
    [[ -n $before ]] && rm -f "$before"
    [[ -f $SSL_CERT ]] || die "certbot fullførte, men $SSL_CERT finnes ikke"
    ok "sertifikat hentet (fornyes automatisk av certbot)"
}

setup_basic_auth() {
    if [[ $BASIC_AUTH == no ]]; then rm -f "$HTPASSWD"; return 0; fi
    step "Basic auth for nettstedet"
    if [[ -s $HTPASSWD && $RESET_PASSWORDS == no ]] && grep -q "^$BASIC_USER:" "$HTPASSWD"; then
        ok "beholder eksisterende passord for '$BASIC_USER'"; return 0
    fi
    ask_secret "Basic auth-passord for '$BASIC_USER'"
    local hash tmp
    hash=$(openssl passwd -6 -stdin <<<"$SECRET")
    tmp=$(mktemp /etc/nginx/.naasutleie.htpasswd.XXXXXX)
    printf '%s:%s\n' "$BASIC_USER" "$hash" >"$tmp"
    chown root:www-data "$tmp"; chmod 640 "$tmp"; mv "$tmp" "$HTPASSWD"
    ok "$HTPASSWD (SHA-512, root:www-data 640)"
}

setup_first_admin() {
    step "Første admin-bruker i appen"
    local has=0
    has=$(runuser -u "$APP_USER" -- "/usr/bin/php$PHPV" "$APP_DIR/bin/user.php" --has-admin 2>/dev/null || echo 0)
    chmod 640 "$DB" 2>/dev/null || true
    if [[ $has != 0 && ( $RESET_PASSWORDS == no || -z $ADMIN_EMAIL ) ]]; then
        ok "admin finnes (flere brukere legges til under Admin → Brukere)"
        [[ $RESET_PASSWORDS == yes ]] && info "nytt passord for en bestemt admin: sudo ./install.sh --reset-passwords --admin-email ADRESSE"
        return 0
    fi
    while [[ -z $ADMIN_EMAIL ]]; do
        interactive || die "ingen admin-bruker finnes – oppgi --admin-email ADRESSE"
        ask ADMIN_EMAIL "E-post for admin-brukeren"
        [[ $ADMIN_EMAIL =~ ^[^[:space:]@]+@[^[:space:]@]+\.[^[:space:]@]+$ ]] || { echo "    Ugyldig e-post."; ADMIN_EMAIL=""; }
    done
    ask_secret "Passord for $ADMIN_EMAIL"
    printf '%s\n%s\n' "$SECRET" "$SECRET" | runuser -u "$APP_USER" -- "/usr/bin/php$PHPV" "$APP_DIR/bin/user.php" --email "$ADMIN_EMAIL" --role admin >/dev/null
    chmod 640 "$DB"
    ok "$ADMIN_EMAIL er admin"
}

setup_backup() {
    step "Sikkerhetskopi"
    install -o root -g root -m 644 "$SRC_DIR/deploy/naasutleie-backup.service" "$BACKUP_UNIT"
    install -o root -g root -m 644 "$SRC_DIR/deploy/naasutleie-backup.timer" "$BACKUP_TIMER"
    systemctl daemon-reload
    systemctl enable --quiet --now naasutleie-backup.timer
    ok "nattlig kopi kl. 02:30 til $DATA_DIR/backup (14 dager)"
}

verify() {
    step "Kontroll"
    local scheme=https port=443 code f bad=0
    local -a k=()
    [[ $TLS == none ]] && { scheme=http; port=80; }
    [[ $TLS == custom ]] && k=(-k)
    local base="$scheme://$DOMAIN"
    _get() { curl -s "${k[@]}" --resolve "$DOMAIN:$port:127.0.0.1" -o /dev/null -w '%{http_code}' --max-time 10 "$base/$1" 2>/dev/null || true; }
    for f in lib/core.php lib/db.php config.php pages/oversikt.php bin/user.php bin/backup.sh .git/config README.md install.sh deploy/php-fpm-naasutleie.conf; do
        code=$(_get "$f"); if [[ $code == 200 ]]; then warn "/$f svarer 200 – skal ikke være tilgjengelig!"; bad=1; fi
    done
    (( bad == 0 )) && ok "interne filer er ikke tilgjengelige"
    code=$(_get "index.php?p=login")
    case $code in
        200) ok "innloggingssiden svarer (200)" ;;
        401) ok "basic auth er aktiv (401)" ;;
        403) ok "403 fra localhost (forventet med IP-begrensning)" ;;
        *)   warn "innloggingssiden svarte '${code:-ingen svar}' fra localhost" ;;
    esac
    code=$(_get "index.php?p=oversikt")
    case $code in
        302|401|403) ok "sidene krever innlogging ($code)" ;;
        *)           warn "oversikten svarte '${code:-ingen svar}' uten innlogging" ;;
    esac
    local ufw_st=""; command -v ufw >/dev/null && ufw_st=$(ufw status 2>/dev/null || true)
    if [[ $ufw_st == *"Status: active"* ]]; then
        grep -qE "(^| )($port|Nginx)" <<<"$ufw_st" || warn "ufw er aktiv uten åpning for port $port – f.eks.: sudo ufw allow 'Nginx Full'"
    fi
    return 0
}

summary() {
    step "Ferdig"
    local scheme=https g w
    [[ $TLS == none && $PROXY == none ]] && scheme=http
    info "Adresse   : $scheme://$DOMAIN/"
    [[ $BASIC_AUTH == yes ]] && info "            først basic auth ('$BASIC_USER'), deretter appens egen innlogging"
    info "Brukere   : legges til under Admin → Brukere"
    info "Backup    : $DATA_DIR/backup (kjør nå: sudo systemctl start naasutleie-backup)"
    if [[ $PROXY == cloudflare ]]; then
        info "Cloudflare: DNS-oppføringen må være «proxied» (oransje sky)."
        [[ $TLS != none ]] && info "            SSL/TLS-modus i Cloudflare: Full (strict)."
        info "            Kjør skriptet av og til for å oppdatere Cloudflare sine IP-nett."
    fi
    info "Valg      : $CONF_FILE (endre med --reconfigure)"
    info "Oppdater  : cd $SRC_DIR && git pull && sudo ./install.sh"
    if (( ${#GENERATED[@]} )); then
        echo; echo "  ${Y}Genererte passord – vises ikke igjen:${N}"
        for g in "${GENERATED[@]}"; do info "$g"; done
    fi
    if (( ${#WARNINGS[@]} )); then
        echo; echo "  ${Y}Advarsler underveis:${N}"
        for w in "${WARNINGS[@]}"; do info "! $w"; done
    fi
    return 0
}

# ============================================================
#  3. AVINSTALLERING
# ============================================================
uninstall() {
    step "Avinstallerer NaaS Utleie"
    [[ -f $CONF_FILE ]] || die "ingen NaaS Utleie-installasjon er registrert ($CONF_FILE mangler)"
    load_conf
    info "Fjerner nginx-site, PHP-FPM-pool, kode og logrotate$([[ $PURGE == yes ]] && echo ", database, logger og systembruker")."
    info "Pakker (php-fpm, certbot …) og andre nettsteder røres ikke."
    confirm "Fortsette?" || die "avbrutt"
    local f v
    if has_marker "$NGINX_SITE"; then
        rm -f "$NGINX_LINK" "$NGINX_SITE" "$HTPASSWD"
        if nginx -t >/dev/null 2>&1; then systemctl reload nginx; else warn "nginx -t feiler etter fjerning – sjekk manuelt"; fi
        ok "nginx-site fjernet"
    fi
    for f in /etc/php/*/fpm/pool.d/naasutleie.conf; do
        has_marker "$f" || continue
        v=${f#/etc/php/}; v=${v%%/*}
        rm -f "$f"; fpm_reload "$v" || true
        ok "PHP $v-pool fjernet (graceful reload)"
    done
    if has_marker "$LOGROTATE"; then rm -f "$LOGROTATE"; fi
    if has_marker "$BACKUP_TIMER"; then
        systemctl disable --quiet --now naasutleie-backup.timer 2>/dev/null || true
        rm -f "$BACKUP_TIMER" "$BACKUP_UNIT"; systemctl daemon-reload
        ok "backup-timer fjernet"
    fi
    remove_dns01
    rm -rf "$APP_DIR" "$CONF_DIR"
    ok "kode og lagrede valg fjernet"
    if [[ $PURGE == yes ]]; then
        rm -rf "$DATA_DIR" "$LOG_DIR" "$CERT_DIR"
        userdel "$APP_USER" 2>/dev/null || true
        userdel "$CERT_USER" 2>/dev/null || true
        ok "database, logger og systembruker slettet"
    else
        ok "database beholdt i $DATA_DIR (slett med --uninstall --purge)"
    fi
    if uses_dns01; then
        [[ $PURGE == yes ]] || info "Let's Encrypt-sertifikatet er beholdt i $CERT_DIR."
        info "DNS-nøkkelen er slettet fra serveren. Slett den også hos $DNS_PROVIDER hvis den ikke brukes andre steder."
    elif [[ $TLS == letsencrypt ]]; then
        info "Let's Encrypt-sertifikatet er beholdt. Fjern med: sudo certbot delete --cert-name $DOMAIN"
    fi
    return 0
}

# ============================================================
main() {
    parse_args "$@"
    [[ $EUID -eq 0 ]] || die "må kjøres som root (sudo $0)"
    if [[ $UNINSTALL == yes ]]; then uninstall; exit 0; fi

    # 1. Kontroller – endrer ingenting
    load_conf
    check_system
    configure
    validate
    check_nginx
    check_ports
    check_php
    check_paths
    check_tools
    dns_credentials
    resolve_proxy_ips
    show_plan

    if [[ $CHECK_ONLY == yes ]]; then
        step "Kun kontroll (--check)"; ok "alle kontroller bestått – ingenting er endret"; exit 0
    fi
    echo
    confirm "Utføre planen?" || die "avbrutt – ingenting er endret"
    save_conf   # registrer installasjonen før første endring, så en ny kjøring kan fullføre etter en feil
    if uses_dns01; then write_root_file "$DNS_CONF" <<<"# $MARKER"$'\n'"$DNS_CREDS"; fi

    # 2. Endringer
    install_packages
    verify_php_modules
    create_user_dirs
    deploy_code
    setup_php_fpm
    setup_tls
    setup_basic_auth
    step "nginx"
    write_nginx full
    ok "$NGINX_SITE skrevet, testet og lastet (graceful reload)"
    uses_dns01 || remove_dns01
    setup_first_admin
    setup_backup
    save_conf
    verify
    summary
}

if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then main "$@"; fi
