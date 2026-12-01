#!/usr/bin/env bash
# Signs a release manifest with the private key (used by the Release workflow).
# usage: sign.sh <update.json> <private-key.pem>   -> writes <update.json>.sig (base64 Ed25519)
set -euo pipefail
MANIFEST="${1:?usage: sign.sh <update.json> <key.pem>}"
KEY="${2:?usage: sign.sh <update.json> <key.pem>}"
openssl pkeyutl -sign -rawin -inkey "$KEY" -in "$MANIFEST" | base64 | tr -d '\n' > "$MANIFEST.sig"
# Check it straight away with the public half.
openssl pkey -in "$KEY" -pubout > "$MANIFEST.pub.pem"
base64 -d "$MANIFEST.sig" > "$MANIFEST.sig.bin"
openssl pkeyutl -verify -rawin -pubin -inkey "$MANIFEST.pub.pem" -in "$MANIFEST" -sigfile "$MANIFEST.sig.bin" >/dev/null
rm -f "$MANIFEST.pub.pem" "$MANIFEST.sig.bin"
echo "Signed $MANIFEST"
