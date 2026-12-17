# ViroCloset website

- `home/` is the "coming soon" page at virocloset.com.
- `site/` is the website (currently the design preview, no real payments yet).
- `.cpanel.yml` tells cPanel where to copy the site (home/ to public_html, site/ to public_html/preview).
- `deploy/update.sh` puts the latest merged version live. In cPanel Terminal run:
  `bash ~/repositories/virocloset-website/deploy/update.sh`
