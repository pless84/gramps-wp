# Development stack

WordPress, MariaDB and Gramps Web loaded with the Gramps example tree (2,157 people).

```sh
cd dev
docker compose up -d
docker compose exec -T grampsweb sh /init.sh     # once: imports the example tree, creates users
docker compose --profile tools run --rm wpcli wp core install --url=http://localhost:8088 \
  --title=Dev --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
docker compose --profile tools run --rm wpcli wp plugin activate gramps-wp
docker compose --profile tools run --rm wpcli wp rewrite structure '/%postname%/'
```

- WordPress: http://localhost:8088 (admin / admin), tree at http://localhost:8088/family-tree/
- Gramps Web: http://localhost:5077, users `owner`/`owner` (Owner) and `guest`/`guest` (Guest)
- In the plugin settings use server address `http://grampsweb:5000` (the container name, as seen from WordPress),
  reading account `guest`, editing account `owner`.

## Tests

```sh
cd gramps-wp && composer install
composer test        # PHPUnit unit tests (no WordPress needed)
composer lint        # PHPCS with WordPress Coding Standards
```

End-to-end (needs the stack above and Playwright installed somewhere: `npm i playwright && npx playwright install chromium`):

```sh
cp dev/e2e.mjs <dir with node_modules/playwright>/ && node <dir>/e2e.mjs /tmp/shots
```

It checks privacy masking for a logged-out visitor, the admin view, the connection test,
and adds, edits and then deletes a test person in Gramps Web through the admin screens.
