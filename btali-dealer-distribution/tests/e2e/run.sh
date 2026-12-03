#!/usr/bin/env bash
# Staging-only end-to-end tests. They CHANGE settings, stock, orders and dealers on the target site.
# Prerequisites (see README.md): staging site with the plugin active, test mode ON, pilot data seeded,
# a classic checkout page at /classic-checkout/, users "admin" and "darbar".
set -euo pipefail
cd "$(dirname "$0")"
: "${BTALI_E2E_URL:?set BTALI_E2E_URL, e.g. https://staging.example.com}"
: "${BTALI_E2E_ADMIN_PASS:?}" "${BTALI_E2E_DEALER_PASS:?}"
printf '%s' '%PDF-1.4
1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj
2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj
3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj
trailer<</Root 1 0 R>>
%%EOF
' > inv.pdf
printf '%s' '<?php echo 1; ?> not a pdf' > fake.pdf
fail=0
for t in e2e.py e2e2.py e2e3.py e2e4.py e2e5.py e2e6.py e2e7.py e2e8.py e2e10.py e2e11.py; do
  echo "== $t"; python3 "$t" | tee "/tmp/btali-e2e-$t.log" | grep -v '^PASS' || true
  grep -q '^FAIL' "/tmp/btali-e2e-$t.log" && fail=1
done
exit $fail
