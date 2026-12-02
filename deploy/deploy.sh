#!/usr/bin/env bash
# Deploys the latest main on the server. Run it from anywhere: ./deploy/deploy.sh
# First time only: see "Production deploy" in README.md (web/.env must exist).
set -euo pipefail

cd "$(dirname "$0")/.."
git pull --ff-only

cd web
docker compose -f compose.prod.yaml build
# Recreates app, worker and scheduler with the new image. On start the app container
# runs the migrations and caches config, routes, views and events (AUTORUN_*).
docker compose -f compose.prod.yaml up -d --remove-orphans
docker image prune -f
