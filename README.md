# ViroCloset website

- `public/` goes into `public_html` (the shop at virocloset.com and the admin at virocloset.com/admin/login).
- `app/` goes into `~/virocloset-app`, outside public_html, so nobody can open it in a browser.
- The database password is saved by the setup page in `~/virocloset-config.php`. It is never in GitHub.
- `.cpanel.yml` tells cPanel's "Deploy HEAD Commit" button where to copy things.

First time only: open virocloset.com/admin/setup/ and follow the page.

Google: IDs for Analytics, Ads and Merchant Center are pasted in admin > Google. Merchant Center reads the product list from virocloset.com/google-feed.xml.
