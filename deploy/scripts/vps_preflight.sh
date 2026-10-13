#!/bin/sh
# Read-only preflight for the existing MatBlock VPS. No changes and no secrets.
set -eu
printf '%s\n' '=== Version OS et ressources ==='
uname -sr
if command -v lsb_release >/dev/null 2>&1; then lsb_release -ds; fi
uptime
if command -v free >/dev/null 2>&1; then free -h; fi
df -h /
printf '%s\n' '=== Services existants (ne pas les arrêter) ==='
for service in nginx kudora-node etpos-assistant; do
  if command -v systemctl >/dev/null 2>&1; then
    printf '%s : ' "$service"
    systemctl is-active "$service" 2>/dev/null || true
  fi
done
printf '%s\n' '=== Listeners TCP publics/locaux ==='
if command -v ss >/dev/null 2>&1; then ss -ltn; fi
printf '%s\n' '=== Outils requis ==='
for tool in nginx docker certbot rsync; do
  if command -v "$tool" >/dev/null 2>&1; then
    printf '%s disponible\n' "$tool"
  else
    printf '%s absent\n' "$tool"
  fi
done
if command -v docker >/dev/null 2>&1; then
  docker --version
  docker compose version 2>/dev/null || true
fi
if command -v nginx >/dev/null 2>&1; then nginx -v 2>&1; fi
printf '%s\n' '=== Fin de l audit lecture seule ==='
