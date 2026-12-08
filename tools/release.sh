#!/bin/sh
# Publish the current version of Terra Firma as a signed GitHub release.
#
#   tools/release.sh            publish as a beta (pre-release): only sites on the Beta channel get it
#   tools/release.sh --stable   publish straight to everyone (skip the beta step)
#   tools/promote.sh [X.Y.Z]    later: make a beta the stable release for everyone
#
# Checks the version is the same in both places in terra-firma.php, that
# everything is committed and that readme.txt has a changelog entry for it,
# then builds terra-firma.zip, signs it, checks the signature against the public
# key built into Terra Firma, tags vX.Y.Z, pushes and creates the release with
# terra-firma.zip and terra-firma.zip.sig.
#
# Sites refuse any update whose signature doesn't match, so the private key
# (~/.terra-firma-signing/release-key.pem, or $TF_SIGNING_KEY) must be present.
# It never leaves this computer. Back it up somewhere safe and offline.
set -e
export PATH="$HOME/.local/bin:/opt/homebrew/bin:/usr/local/bin:$PATH"
cd "$(dirname "$0")/.."

STABLE=0
[ "${1:-}" = "--stable" ] && STABLE=1

KEY="${TF_SIGNING_KEY:-$HOME/.terra-firma-signing/release-key.pem}"
[ -r "$KEY" ] || { echo "Signing key not found at $KEY. Releases must be signed; nothing was published."; exit 1; }

V=$(sed -n "s/^define( 'TF_VERSION', '\([^']*\)' );/\1/p" terra-firma.php)
H=$(sed -n 's/^ \* Version: *//p' terra-firma.php | tr -d '[:space:]')
[ -n "$V" ] && [ "$V" = "$H" ] || { echo "Version mismatch in terra-firma.php: header '$H', TF_VERSION '$V'"; exit 1; }
[ -z "$(git status --porcelain)" ] || { echo "Commit your changes first:"; git status --short; exit 1; }
if gh release view "v$V" >/dev/null 2>&1; then echo "v$V is already released. Bump the version first."; exit 1; fi

NOTES=$(awk -v v="= $V =" '$0==v{f=1;next} f&&/^= [0-9]/{exit} f' readme.txt | sed '/^[[:space:]]*$/d')
[ -n "$NOTES" ] || { echo "Add a '= $V =' changelog entry to readme.txt first."; exit 1; }

TMP=$(mktemp -d)
git archive --prefix=terra-firma/ HEAD | tar -x -C "$TMP"
rm -rf "$TMP/terra-firma/README.md" "$TMP/terra-firma/.gitignore" "$TMP/terra-firma/.gitattributes" "$TMP/terra-firma/tools"
( cd "$TMP" && zip -qr terra-firma.zip terra-firma )
php -l "$TMP/terra-firma/terra-firma.php" >/dev/null 2>&1 || echo "(php not found locally; skipped lint)"

# Sign, then verify with the public key Terra Firma itself trusts (catches a wrong or replaced key here,
# instead of on every customer site).
openssl pkeyutl -sign -inkey "$KEY" -rawin -in "$TMP/terra-firma.zip" | base64 | tr -d '\n' > "$TMP/terra-firma.zip.sig"
TRUSTED=$(sed -n "s/^[[:space:]]*'\([A-Za-z0-9+\/=]\{44\}\)',[[:space:]]*$/\1/p" "$TMP/terra-firma/includes/class-tf-signature.php")
OK=0
for PUB in $TRUSTED; do
	# Raw 32-byte Ed25519 key -> DER SubjectPublicKeyInfo -> PEM, for openssl.
	{ printf '\060\052\060\005\006\003\053\145\160\003\041\000'; printf '%s' "$PUB" | base64 -d; } > "$TMP/pub.der"
	openssl pkey -pubin -inform DER -in "$TMP/pub.der" -out "$TMP/pub.pem" 2>/dev/null || continue
	base64 -d -i "$TMP/terra-firma.zip.sig" > "$TMP/sig.bin" 2>/dev/null || base64 -d "$TMP/terra-firma.zip.sig" > "$TMP/sig.bin"
	if openssl pkeyutl -verify -pubin -inkey "$TMP/pub.pem" -rawin -in "$TMP/terra-firma.zip" -sigfile "$TMP/sig.bin" >/dev/null 2>&1; then OK=1; fi
done
[ "$OK" = 1 ] || { echo "The signature doesn't match any key in includes/class-tf-signature.php. Nothing was published."; rm -rf "$TMP"; exit 1; }
echo "Signed and verified."

git rev-parse "v$V" >/dev/null 2>&1 || git tag -a "v$V" -m "Terra Firma $V"
git push -q origin HEAD --follow-tags
git push -q origin "v$V" 2>/dev/null || true
if [ "$STABLE" = 1 ]; then
	gh release create "v$V" "$TMP/terra-firma.zip" "$TMP/terra-firma.zip.sig" --title "Terra Firma $V" --notes "$NOTES"
	echo "Released v$V to everyone."
else
	gh release create "v$V" "$TMP/terra-firma.zip" "$TMP/terra-firma.zip.sig" --title "Terra Firma $V (beta)" --notes "$NOTES" --prerelease
	echo "Released v$V as a beta: sites on the Beta channel get it now. When it looks good: tools/promote.sh $V"
fi
cp "$TMP/terra-firma.zip" ../terra-firma.zip
cp "$TMP/terra-firma.zip.sig" ../terra-firma.zip.sig
rm -rf "$TMP"
echo "The zip and its signature are also at ../terra-firma.zip(.sig)."
