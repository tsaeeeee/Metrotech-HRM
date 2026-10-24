# PHP2Shell runtime patch — 24 October 2026

## Advisory and scope

PHP2Shell covers CVE-2026-109618 (out-of-memory corruption) and CVE-2026-109619 (stale request state/use-after-free). PHP rates both critical, CVSS v4.0 9.2. They can permit unauthenticated remote code execution under the conditions described in the upstream advisories. Fixed upstream releases are 8.2.35, 8.3.36, 8.4.27 and 8.5.12.

HRM v1 uses the official PHP CLI Docker image and runs a web server through `php artisan serve`. The `cli` image name does not establish immunity when the binary serves HTTP requests. The previous floating `8.4-cli-bookworm` tag and a successful application build do not establish which patch version is running on the VM; a previously cached base image can persist.

This change updates the HRM v1 image. It does not verify or patch the host PHP installation, other containers, or other applications. Live VM version and compromise status have not been inspected remotely.

## Changes

- Pin `Dockerfile.v1` to official `php:8.4.27-cli-bookworm`.
- Check the actual interpreter version during image construction, CI, candidate verification and after replacing the deployed container. The guard is deliberately specific to the deployed upstream PHP 8.4 family; review it when upgrading families. It is not a detector for vendor backported packages or a general vulnerability scanner.
- Disable native session upload-progress tracking, which HRM does not use, as defense in depth. This does not disable file uploads, Laravel sessions, or attendance selfies. It does not replace the runtime patch.
- Build with `--pull`, verify the candidate, then enter maintenance, back up SQLite, recreate the app container and run migrations/cache updates. Verify the runtime again and check HTTP `/up` after leaving maintenance. If build or candidate verification fails, the old app container has not been replaced.
- Keep Composer dependencies and application feature behavior unchanged. Updating a Composer package or the host's PHP package alone would not replace PHP inside this image.

## Deploy on the HRM VM

```bash
cd /opt/metrotech-hrm-v1
git pull --ff-only origin feature/hrm-v1-foundation
bash deploy/batch34.sh
docker compose -f compose.v1.yml exec -T app php -v
docker compose -f compose.v1.yml exec -T app php /usr/local/bin/hrm-php-security-check.php
```

The deployment must print `PHP2Shell version check passed: PHP 8.4.27 (cli).` and `HTTP health check passed.` The existing SQLite backup procedure remains in place. Check login, one selfie upload and a normal leave/timesheet page after deployment. Verify the public HTTPS endpoint as well; the script's health check is local to the app container.

Do not roll back to an older unpatched PHP image. If an application rollback is needed, rebuild that application code on a patched PHP base. A successful version check confirms the stated runtime baseline; it does not prove the absence of a prior compromise. Review container/reverse-proxy logs and unexpected file changes if exposure or compromise is suspected.

## Primary sources

- [PHP Foundation announcement, 21 October 2026](https://thephp.foundation/blog/2026/10/21/todays-php-security-release-and-how-were-strengthening-php-security/)
- [PHP 8.4.27 release](https://www.php.net/releases/8_4_27.php)
- [CVE-2026-109618 / GHSA-w8hw-w9fx-j79w](https://github.com/php/php-src/security/advisories/GHSA-w8hw-w9fx-j79w)
- [CVE-2026-109619 / GHSA-6wmf-4rv5-p3rp](https://github.com/php/php-src/security/advisories/GHSA-6wmf-4rv5-p3rp)

Upstream states there is no complete generic configuration workaround: install the patched runtime and restart the serving processes.
