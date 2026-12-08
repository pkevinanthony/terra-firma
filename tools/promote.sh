#!/bin/sh
# Make a beta release the stable release, so every site is offered it.
#
#   tools/promote.sh          the newest beta
#   tools/promote.sh 0.43.0   a specific version
set -e
export PATH="$HOME/.local/bin:/opt/homebrew/bin:/usr/local/bin:$PATH"
cd "$(dirname "$0")/.."

V="${1:-}"
if [ -z "$V" ]; then
	V=$(gh release list --limit 20 --json tagName,isPrerelease --jq '[.[] | select(.isPrerelease)][0].tagName' | sed 's/^v//')
	[ -n "$V" ] || { echo "No beta release to promote."; exit 1; }
fi
gh release view "v$V" --json assets --jq '.assets[].name' | grep -qx 'terra-firma.zip.sig' || { echo "v$V has no signature file; sites would refuse it. Not promoted."; exit 1; }
gh release edit "v$V" --prerelease=false --latest --title "Terra Firma $V"
echo "v$V is now the stable release. Sites pick it up within 12 hours (or with \"Check for updates\")."
