#!/bin/bash
# Puts the latest merged version of the website live.
# Run in cPanel Terminal:  bash ~/repositories/virocloset-website/deploy/update.sh
set -e
cd "$HOME/repositories/virocloset-website"
echo "Getting the latest version from GitHub..."
git pull --ff-only
mkdir -p "$HOME/virocloset-app" "$HOME/public_html/uploads"
cp -R app/. "$HOME/virocloset-app/"
cp -R public/. "$HOME/public_html/"
rm -f "$HOME/public_html/index.html"
echo "Done. Refresh your website to see the changes."
