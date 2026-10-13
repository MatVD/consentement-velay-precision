#!/bin/sh
# Read-only audit for a freshly reinstalled, otherwise EMPTY VPS.
# Do not use this script to delete services or change firewall rules.
set -eu
printf '%s\n' '=== Système, charge et ressources ==='
uname -sr
if command -v lsb_release >/dev/null 2>&1; then lsb_release -ds; fi
uptime
if command -v free >/dev/null 2>&1; then free -h; fi
df -h /
printf '%s\n' '=== Ports HTTP, HTTPS et SSH en écoute ==='
if command -v ss >/dev/null 2>&1; then ss -ltn; fi
printf '%s\n' '=== Versions des outils ==='
for tool in docker curl openssl; do
  if command -v "$tool" >/dev/null 2>&1; then
    printf '%s : ' "$tool"
    "$tool" --version 2>&1 | head -n 1
  else
    printf '%s absent\n' "$tool"
  fi
done
if command -v docker >/dev/null 2>&1; then docker compose version 2>/dev/null || true; fi
printf '%s\n' '=== État du pare-feu (lecture seule) ==='
if command -v ufw >/dev/null 2>&1; then
  ufw status 2>/dev/null || true
fi
printf '%s\n' '=== Fin audit lecture seule ==='
