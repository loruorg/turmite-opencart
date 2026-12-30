# Turmite for OpenCart

Payment extension for OpenCart 4 and 3. It sends the customer to an invoice of a Turmite server and changes the order when a signed
IPN arrives. `build.sh` makes one package for each major version.

- `src/` has the logic of both versions, without OpenCart classes. It must run on PHP 7.4. `src/Gateway.php` makes the invoice and
  handles the IPN, `src/Decision.php` decides what an IPN changes, `src/Settings.php` is the form.
- `language/` has the texts of both versions.
- `oc4/` and `oc3/upload/` have the controllers, models and templates, each in the layout of its installer.
- An IPN runs under a MySQL lock. An event is saved before the change and marked `applied` after it. A repeated IPN finishes a change
  that failed, and does not change the status two times, because OpenCart counts the stock at each change.
- A new OpenCart shop has "Pending" in its processing statuses, so that list alone does not show that an order is paid.
- OpenCart 4 takes the extension code from the file name `turmite.ocmod.zip`. Never rename it.

## Test

- `php tests/unit.php`
- `php-cs-fixer check --diff`
- End to end, on a Linux host with Docker and Node:

  ```sh
  ./build.sh
  cd tests/e2e
  npm install && npx playwright install chromium
  ./turmite-testbed up
  ./shop.sh build && ./shop.sh up
  for version in 4.1.0.4 4.0.2.3 3.0.5.1 3.0.3.9; do node run.mjs $version; done
  ./shop.sh down && ./turmite-testbed down
  ```

## Release

1. Set the version in `oc4/install.json`.
2. Push to `main` and wait for CI.
3. `git tag v1.2.3 && git push origin v1.2.3`. The release workflow attaches both packages to the GitHub release.
