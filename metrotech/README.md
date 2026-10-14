# Metrotech HRM development workspace

This folder is **Metrotech-owned custom code**, kept separate from Horilla upstream modules wherever possible.

## Current status

- GitHub `main`: safety landing page.
- GitHub `metrotech-dev`: POC scaffold.
- Horilla upstream source is **not bundled in this initial commit**. Run the import script on your development VM, inspect the changes, then push the source to `metrotech-dev`.
- Selfie/GPS backend enforcement, weekly approvals, UI redesign, private evidence storage and SMTP wiring **are not yet implemented**. The crypto and geofence files are isolated tested/inspectable helpers, not enabled routes.

## Import Horilla source on development VM

```bash
sudo mkdir -p /opt/metrotech-hrm
sudo chown "$USER:$(id -gn)" /opt/metrotech-hrm
git clone --branch metrotech-dev git@github.com:tsaeeeee/Metrotech-HRM.git /opt/metrotech-hrm
cd /opt/metrotech-hrm
bash metrotech/scripts/import_upstream.sh

# review the entire diff, LICENSE, and Docker configuration
git status --short
git diff --stat
git diff --check

# when reviewed:
git add -A
git commit -m "chore: import pinned Horilla 2.0 baseline"
git push -u origin metrotech-dev
```

To test pure helper code without deploying Horilla:

```bash
python3 -m unittest discover -s metrotech/tests -v
# crypto test extras: python3 -m pip install -r metrotech/requirements-test.txt
```

## Development VM deployment (only after source import and review)
Install Docker Compose v2.24+ and set a fresh secret file (never commit the real file):

```bash
bash metrotech/scripts/generate_dev_env.sh
docker compose --env-file .env.metrotech -p metrotech-hrm-dev \
  -f docker-compose.yml -f metrotech/deploy/compose.dev.yml config --services

docker compose --env-file .env.metrotech -p metrotech-hrm-dev \
  -f docker-compose.yml -f metrotech/deploy/compose.dev.yml \
  up -d --build web scheduler db redis
```

Web listens only on 127.0.0.1:18089 by default. Do **not** expose it over plain HTTP to the internet. For actual mobile camera/GPS testing, configure dedicated HTTPS through a reviewed reverse proxy.

Do not run `docker compose down -v`: that destroys persisted database and evidence volumes. Do not use real employee photos, passwords or salary values in this POC.

See `metrotech/docs/REQUIREMENTS.md` for product scope and outstanding blockers.
