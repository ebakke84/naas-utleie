#!/usr/bin/env bash
# Henter og fornyer Let's Encrypt-sertifikatet med DNS-01 (kjøres av naasutleie-cert.timer).
# Kjører som systembrukeren naasutleie-cert, ikke som root. Samme kommando henter første gang
# og fornyer senere; er sertifikatet fortsatt gyldig lenge nok, gjør den ingenting.
#
# Miljø fra /etc/naasutleie/cert.env: NAAS_DOMAIN, NAAS_EMAIL, NAAS_DNS_PROVIDER
set -euo pipefail
umask 077
DIR=${NAAS_CERT_DIR:-/var/lib/naasutleie-cert}
HOOK="$(cd "$(dirname "$0")" && pwd)/dns-hook.py"

mail=(--register-unsafely-without-email)
[[ -n ${NAAS_EMAIL:-} ]] && mail=(--email "$NAAS_EMAIL" --no-eff-email)

# reload-nginx fanges opp av naasutleie-cert.service, som laster nginx på nytt
exec certbot certonly --non-interactive --agree-tos "${mail[@]}" \
    --config-dir "$DIR/config" --work-dir "$DIR/work" --logs-dir "$DIR/logs" \
    --manual --preferred-challenges dns \
    --manual-auth-hook "/usr/bin/python3 $HOOK auth" \
    --manual-cleanup-hook "/usr/bin/python3 $HOOK cleanup" \
    --deploy-hook "touch $DIR/reload-nginx" \
    --keep-until-expiring --cert-name "$NAAS_DOMAIN" -d "$NAAS_DOMAIN"
