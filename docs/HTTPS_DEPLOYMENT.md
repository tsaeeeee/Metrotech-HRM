# HTTPS rollout: hrm.metrotech.tech

**Target**: public https://hrm.metrotech.tech, auto-renewing Caddy TLS, PHP app reachable only from host localhost and Docker Compose private network.

**Scope**: isolated HRM dev stack; does not change Attendly, EMS, WMS or production Metrotech DNS except the one subdomain A record requested.

## Mandatory prerequisites

1. Verify VM public IP. Prior HRM VM was reported as 43.133.134.106. If current IP has changed, update the DNS A target accordingly.
2. In the **authoritative DNS provider** for metrotech.tech, set **A** record \`hrm\` -> \`43.133.134.106\`; TTL Auto/300. No conflicting AAAA, CNAME, wildcard destination for this host. If using Cloudflare, choose DNS-only for first issuance.
3. Confirm inbound Tencent Cloud security-group TCP **80 and 443** allowed to this VM and the VM firewall also allows them. Do not blindly reset UFW/iptables.
4. On VM, verify that no other existing proxy/service is listening on 0.0.0.0:80 or :443. This compose is ONLY for a VM where those ports are unused.
5. Leave the existing \`APP_KEY\` untouched. Do not paste it, SMTP credentials or SSH keys into chat.

## Safe preflight (READ ONLY)

Run these checks on the deployed version. For an application update from `main`, follow the [VM update guide](../README.md#updating-a-running-v1-development-vm) separately.

\`\`\`bash
cd /opt/metrotech-hrm-v1
git status --short
git rev-parse HEAD
bash deploy/https/preflight.sh
\`\`\`

Check \`getent ahostsv4 hrm.metrotech.tech\` resolves to the VM's public IP. Check \`ss\` and \`docker ps\` outputs; if 80/443 are in use, STOP and integrate the site into the existing reverse proxy instead.

## DNS + host ports free: activate HTTPS

Work from \`/opt/metrotech-hrm-v1\`, with backup first. Adjust the locally modified compose file to publish the *app* on loopback only:

\`\`\`bash
cd /opt/metrotech-hrm-v1 || exit 1
cp compose.v1.yml "compose.v1.yml.backup-https-$(date +%Y%m%d-%H%M%S)"
cp .env ".env.backup-https-$(date +%Y%m%d-%H%M%S)"
chmod 600 .env.backup-https-*

python3 - <<'PY'
from pathlib import Path
compose = Path('compose.v1.yml')
data = compose.read_text()
data = data.replace('0.0.0.0:18091:8000', '127.0.0.1:18091:8000')
if '127.0.0.1:18091:8000' not in data:
    raise SystemExit('Cannot confirm backend binding; inspect compose.v1.yml manually.')
compose.write_text(data)

file = Path('.env')
if not file.exists():
    raise SystemExit('.env missing')
lines = file.read_text().splitlines()
settings = {
    'APP_URL':'https://hrm.metrotech.tech',
    'SESSION_SECURE_COOKIE':'true',
    'HRM_TRUST_PROXY':'true',
}
for k,v in settings.items():
    found = False
    for i,line in enumerate(lines):
        if line.startswith(k+'='):
            lines[i] = k+'='+v
            found = True
    if not found: lines.append(k+'='+v)
file.write_text('\n'.join(lines)+'\n')
file.chmod(0o600)
print('HTTPS application URL and secure-cookie/proxy settings applied; APP_KEY preserved.')
PY

docker compose -f compose.v1.yml -f compose.https.yml config --quiet

# Rebuild for Laravel's conditional trusted reverse proxy setting.
docker compose -f compose.v1.yml -f compose.https.yml build app

# No DB migration required for HTTPS. This does not enable attendance.
docker compose -f compose.v1.yml -f compose.https.yml up -d --no-build
docker compose -f compose.v1.yml -f compose.https.yml ps
\`\`\`

The first Caddy start provisions a certificate via public ACME. Wait ~20-60 seconds, then:

\`\`\`bash
curl -I --max-time 15 https://hrm.metrotech.tech/login
docker compose -f compose.v1.yml -f compose.https.yml logs --tail=80 caddy
docker compose -f compose.v1.yml -f compose.https.yml ps
sudo ss -ltnp | grep -E ':(80|443|18091)\b'
\`\`\`

A successful result has a trusted HTTPS response, Caddy listening on TCP 80/443 and only \`127.0.0.1:18091\` for the backend (no \`0.0.0.0:18091\`). Check that login, redirects, CSS and secure session cookies all work.

## If 80/443 are ALREADY in use

Do NOT start \`compose.https.yml\`; do NOT kill/restart existing proxy. Identify whether Nginx, Apache, Caddy, Traefik, or another Docker container owns those ports. Integrate the hostname with the existing proxy and forward to \`http://127.0.0.1:18091\` (or \`app:8000\` when proxy shares the private Docker network). Use the existing system's SSL provisioning. Send only port/service inventory, not secrets, for exact instructions.

## Security caveats

- Public HTTP port 18091 MUST be closed: it permits bypassing TLS and allows potential proxy-header forgery if trusted proxies are enabled.
- \`HRM_TRUST_PROXY=true\` trusts reverse-proxy headers; never set it while the app backend is public.
- \`SESSION_SECURE_COOKIE=true\` means browser sessions are HTTPS-only. Normal for this deployment.
- Preserve the Caddy named Docker volume \`hrm_caddy_data\`; it stores certificates and ACME account data. Do not run \`docker compose down -v\`.
- Caddy itself serves HTTPS, but the Laravel \`artisan serve\` runtime remains DEVELOPMENT-only. No real employee attendance photos, precise GPS data, or payroll data before final production hardening and explicit evidence retention controls.
