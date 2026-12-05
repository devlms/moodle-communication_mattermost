#!/usr/bin/env bash
# Prepare a fresh Mattermost (mattermost-preview image, local mode on) for the tests.
# Usage: mattermost-bootstrap.sh CONTAINER TOKENFILE
# Creates an admin, the team "moodle", two users whose emails match Moodle test users, and an access token,
# written to TOKENFILE (never printed).
set -euo pipefail
c="$1"; out="$2"
m() { docker exec "$c" mmctl --local "$@"; }
for i in $(seq 1 60); do
  if docker exec "$c" mmctl --local system status >/dev/null 2>&1; then break; fi
  sleep 3
done
pw="Adm-$(head -c 12 /dev/urandom | od -An -tx1 | tr -d ' \n')-1"
m user create --email mmadmin@example.com --username mmadmin --password "$pw" --system-admin >/dev/null
m team create --name moodle --display-name "Moodle" --private >/dev/null
m team users add moodle mmadmin >/dev/null
for u in student1 teacher1; do
  m user create --email "$u@example.com" --username "$u" --password "$pw" >/dev/null
done
umask 077
m token generate mmadmin moodle-tests --json 2>/dev/null | python3 -c 'import json,sys; d=json.load(sys.stdin); d=d[0] if isinstance(d,list) else d; print(d["token"])' > "$out"
test -s "$out"
echo "Mattermost ready: team moodle, users mmadmin, student1, teacher1"
