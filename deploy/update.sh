#!/bin/bash
# Puts the latest merged version of the website live.
# Run in cPanel Terminal:  bash ~/repositories/virocloset-website/deploy/update.sh
set -e
cd "$HOME/repositories/virocloset-website"
echo "Getting the latest version from GitHub..."
git pull --ff-only
DEST="$HOME/public_html/preview"
mkdir -p "$DEST"
cp -R site/. "$DEST/"
cp -R home/. "$HOME/public_html/"
echo "Done. Refresh your website to see the changes."
