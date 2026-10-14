#!/usr/bin/env bash
# Import a pinned upstream source snapshot into the Metrotech fork workspace.
# Does NOT deploy containers, commit, push or touch production.
set -Eeuo pipefail
UPSTREAM_URL="https://github.com/horilla/horilla-hr.git"
PIN="b947b0813936e7f1dcb16c63ff65326e45c9f709"
ROOT="$(git rev-parse --show-toplevel)"
cd "$ROOT"
[[ "$(git branch --show-current)" == "metrotech-dev" ]] || { echo "ERROR: checkout metrotech-dev first" >&2; exit 1; }
[[ -z "$(git status --porcelain)" ]] || { echo "ERROR: worktree must be clean" >&2; exit 1; }
[[ ! -e manage.py ]] || { echo "ERROR: Horilla source already present, aborting" >&2; exit 1; }
command -v rsync >/dev/null || { echo "ERROR: install rsync first" >&2; exit 1; }
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
mkdir -p "$TMP/horilla"
git -C "$TMP/horilla" init -q
git -C "$TMP/horilla" remote add origin "$UPSTREAM_URL"
git -C "$TMP/horilla" fetch --depth 1 origin "$PIN"
ACTUAL="$(git -C "$TMP/horilla" rev-parse FETCH_HEAD)"
[[ "$ACTUAL" == "$PIN" ]] || { echo "ERROR: unexpected Horilla commit SHA" >&2; exit 1; }
git -C "$TMP/horilla" checkout --detach -q FETCH_HEAD

# Retain Metrotech landing page and exclude upstream CI until reviewed.
rsync -a --exclude='.git/' --exclude='README.md' --exclude='.github/workflows/' \
  "$TMP/horilla/" "$ROOT/"
mkdir -p docs
cp "$TMP/horilla/README.md" docs/HORILLA_UPSTREAM_README.md

# Upstream .gitignore is included; append Metrotech-sensitive patterns.
cat >> .gitignore <<'EOF'

# Metrotech HRM local secrets and employee data
.env.metrotech
.env.metrotech.*
*.pem
*.key
private_evidence/
payslip_exports/
salary_exports/
employee_data/
EOF

printf '%s\n' "$PIN" > metrotech/UPSTREAM_COMMIT
echo "Upstream source copied at pinned SHA: $PIN"
echo "Review with: git status --short; git diff --check; git diff --stat"
echo "Then stage, commit, and push metrotech-dev manually."
