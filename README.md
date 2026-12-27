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
   git clone --branch main https://github.com/dorianlesenechal/magazines.git .
   composer install --no-dev --optimize-autoloader --no-interaction
   ```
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

- Configure the host to redirect HTTP to HTTPS and report HTTPS status to PHP
  (`HTTPS=on` or port `443`). The app rejects insecure setup and sign-in
  requests rather than issuing an absolute HTTPS redirect.
- Never commit `.env` or `.install-token`.
- Keep the project root outside the web root by using `public/` as the document
  root. If the host requires the project root as document root, it must apply
  the root `.htaccess` and enable `mod_rewrite`.
- Keep `storage/` private and rotate `APP_KEY` only after re-encrypting
  `smtp_password_enc` and saved share links.
