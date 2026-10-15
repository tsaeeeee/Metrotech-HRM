# Metrotech HRM — Temporary IP:PORT development preview

Never use this with real employee data, reused passwords, or financial data.
HTTP sends login and cookies without encryption. Do not allow public 0.0.0.0/0 access.

1. Identify the office/Mac public IPv4 on your Mac: curl -4 https://api.ipify.org
2. Add cloud security group inbound rule TCP 18089 only from YOUR_IP/32.
   Cloud firewall is essential: Docker published ports can bypass UFW policies.
3. Edit only the non-secret allowed-hosts/origins keys in .env.metrotech:
   METROTECH_HRM_HOSTS=43.133.134.106,localhost,127.0.0.1
   METROTECH_HRM_CSRF=http://43.133.134.106:18089,http://localhost:18089
   Keep .env.metrotech chmod 600, never push it.
4. Add metrotech/deploy/compose.http-dev.yml as the FINAL compose overlay.
5. Validate compose config, then recreate WEB ONLY with --no-deps --no-build.
6. Test http://43.133.134.106:18089/metrotech/ using dummy credentials.

Undo: remove the fourth overlay, revert allowlisted host/origin env values,
recreate web with three original compose files, revoke port 18089 cloud rule.

Do not use docker compose down -v; legacy Horilla routes remain exposed.
