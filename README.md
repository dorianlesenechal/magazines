# LS.eu Newsstand

[AI GENERATED]

Personal-use PDF newspaper and magazine reader.

## Requirements

- PHP 8.2+ with `pdo_mysql`, `fileinfo`, `openssl`, `mbstring`, and `gd` or `imagick`
- PHP `curl` and `zip` extensions for in-app GitHub updates
- MariaDB 10.11 or compatible
- Composer 2
- Apache `mod_rewrite` for clean URLs
- Ghostscript is optional

## Deployment

1. Enable SSH and HTTPS for the site. Set the website document root to the
   project's `public/` directory, not the project root. The domain root then
   serves `public/` directly, so `/public` does not appear in URLs. Use the
   canonical HTTPS site URL in setup.
2. SSH into the website root directory. It must be empty for the clone command:

   ```sh
   # Clone the tag of the latest published release (GitHub's "latest release",
   # the same source of truth the in-app updater uses).
   git clone --branch "$(curl -fsSL https://api.github.com/repos/dorianlesenechal/magazines/releases/latest \
     | sed -n 's/.*"tag_name":[[:space:]]*"\([^"]*\)".*/\1/p')" \
     https://github.com/dorianlesenechal/magazines.git .
   composer install --no-dev --optimize-autoloader --no-interaction
   ```

   If the API call fails (for example a rate limit), the clone reports an
   invalid branch name; re-run it, or clone an explicit release tag from
   https://github.com/dorianlesenechal/magazines/releases instead.
3. Before opening setup, create the required one-time installer token in the
   website root directory:

   ```sh
   (umask 077; php -r 'echo bin2hex(random_bytes(32));' > .install-token)
   chmod 600 .install-token
   cat .install-token
   ```

   Keep the displayed token private and enter it on the setup page. The PHP
   process must be able to read it. Do not commit the token.
4. Open the HTTPS site and follow the first-time setup screen. It collects the
   database connection, canonical site URL, and first administrator details;
   installs the schema, creates `.env`, and removes the one-time token. If the
   database account cannot create a database, create the database and user in
   the hosting control panel first.

During setup, PHP needs permission to write `.env` in the project directory.
The web server must be able to read files in `public/` and traverse its
directories (typically files `644`, directories `755`). Keep `.env` and
`.install-token` private, and keep `storage/` writable by PHP outside the public
web directory. Do not use world-writable permissions such as `777`.

When upgrading an installation created before issue sharing was added, apply
the new table migration once from the project root:

```sh
mariadb -u USER -p DATABASE < database/migrations/20261227_issue_shares.sql
```

Fresh installations already create this table from `database/schema.sql`.

## Updating

Administrators can check for and install the latest published stable GitHub
release from **Settings → Application updates**. The updater keeps a private
backup under `storage/updates/` and never replaces `.env`, `vendor/`, or
`storage/`. It refuses releases that change `composer.json`, `composer.lock`,
or the initial database schema; those changes require the documented manual
deployment workflow. PHP must have the `curl` and `zip` extensions enabled.

## Security

- The bundled `.htaccess` files 308-redirect plain HTTP to HTTPS, skipping
  localhost development hosts, ACME challenge paths, and requests a reverse
  proxy already marked with `X-Forwarded-Proto: https`. On nginx or hosts
  without `mod_rewrite`, configure the equivalent in the server config, e.g.
  `return 308 https://$host$request_uri;` in the port-80 server block. PHP
  must also see the site as HTTPS (`HTTPS=on` or port `443`); the app still
  rejects insecure setup and sign-in requests itself as a second layer.
- PDF.js 6.5.438 is vendored in `public/assets/pdfjs/` and loaded from this
  origin, so no third-party CDN is trusted at runtime. The vendored files
  were verified byte-identical between the cdnjs and jsDelivr builds of the
  release (SHA-384: `pdf.min.mjs`
  `e8c4c6e95ca70d531f1f38a3babd1529cf4176b03a1da5c765dfa92ba8865a1d9a7038f70a26d1d024701e2ccca32d4d`,
  `pdf.worker.min.mjs`
  `ffeafdaaa5c58fff1a649d1ddb28ae7fab2a011f53d54c8de8d759a08f1c32fcdc72271d50dc7adb00d2f09b0f79d71e`).
  When upgrading, replace both files together at the same version and
  re-verify the checksums (`shasum -a 384 public/assets/pdfjs/*.mjs`).
- Never commit `.env` or `.install-token`.
- Keep the project root outside the web root by using `public/` as the document
  root. If the host requires the project root as document root, it must apply
  the root `.htaccess` and enable `mod_rewrite`.
- Keep `storage/` private and rotate `APP_KEY` only after re-encrypting
  `smtp_password_enc` and saved share links.
