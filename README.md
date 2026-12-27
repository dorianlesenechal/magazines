# LS.eu Newsstand

Personal-use PDF newspaper and magazine reader.

## Requirements

- PHP 8.2+ with `pdo_mysql`, `fileinfo`, `openssl`, `mbstring`, and `gd` or `imagick`
- MariaDB 10.11 or compatible
- Composer 2
- Apache `mod_rewrite` for clean URLs
- Ghostscript is optional

## Deployment

1. Enable SSH and HTTPS for the site. Set the website document root to the
   project root so its `.htaccess` routes requests through `public/`. Use the
   canonical HTTPS site URL in setup, without `/public`.
2. SSH into the website root directory. It must be empty for the clone command:

   ```sh
   git clone --branch main https://github.com/dorianlesenechal/magazines.git .
   composer install --no-dev --optimize-autoloader --no-interaction
   ```
3. Before opening setup, create the required one-time installer token in the
   website root directory:

   ```sh
   umask 077
   php -r 'echo bin2hex(random_bytes(32));' > .install-token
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
The `storage/` directory must remain writable by PHP and is outside the public
web directory. Do not use world-writable permissions such as `777`.

## Security

- Configure the host to redirect HTTP to HTTPS and report HTTPS status to PHP
  (`HTTPS=on` or port `443`). The app rejects insecure setup and sign-in
  requests rather than issuing an absolute HTTPS redirect.
- Never commit `.env` or `.install-token`.
- Confirm the host applies the root `.htaccess` so only `public/` is web-visible.
- Keep `storage/` private and rotate `APP_KEY` only after re-encrypting
  `smtp_password_enc`.
