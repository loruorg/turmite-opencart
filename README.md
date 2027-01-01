# Turmite for OpenCart

Accept Bitcoin, Monero, USDT, USDC and other coins in OpenCart 4 and OpenCart 3 through your own [Turmite](https://turmite.com) server. Turmite is a free, open source crypto payment gateway that you host yourself.

The customer selects "Crypto" at checkout and pays on the invoice page of your server. Turmite sends signed payment updates (IPN) to the shop, and the extension changes the order status.

The extension holds no keys and no funds. It sends requests only to your Turmite server, and it has no tracking.

## Requirements

| OpenCart | PHP | Package |
|---|---|---|
| 4.0.2.0 or later | 8.0 or later | `turmite.ocmod.zip` |
| 3.0.3.x to 3.0.5.x | 7.4 or later | `turmite-oc3.ocmod.zip` |

- MySQL or MariaDB, and the curl extension of PHP
- A Turmite server, an API key and the IPN secret of a Turmite project

## Install

1. Download the package for your version from the [OpenCart Marketplace](https://www.opencart.com/index.php?route=marketplace/extension/info&extension_id=53096) or the [latest release](https://github.com/turmitehq/turmite-opencart/releases). Do not rename it.
2. In the admin, open Extensions > Installer and upload the file. In OpenCart 4, also click the install button of "Turmite crypto payments" in the list.
3. Open Extensions > Extensions, select Payments, and click the install button of "Turmite crypto payments".
4. Click the edit button and fill in the settings.

To update in OpenCart 4, uninstall the payment method in Extensions > Extensions, then uninstall and delete the extension in Extensions > Installer. Install the new package and enter the settings again. The payment history stays. In OpenCart 3, delete the old package in Extensions > Installer, then upload the new one. The settings stay.

## Settings

| Setting | Value |
|---|---|
| Turmite URL | The site URL of your Turmite server, for example `https://pay.example.com`. It can have a path |
| API key | An API key of your project. It starts with `tm_` |
| IPN secret | The IPN secret of the same project |
| Title, Description | The texts at checkout, in each language of the shop |
| Order statuses | One for each result of a payment. See below |
| Geo Zone, Status, Sort Order | The usual settings of an OpenCart payment method |

The settings page shows the IPN URL of the shop. Your Turmite server must be able to reach it.

## Order status

| Turmite status | Setting | Default |
|---|---|---|
| Order placed, no payment yet | Waiting for the payment | The default order status of the shop |
| `waiting`, `confirming`, `confirmed` | No change | |
| `partially_paid` | On hold | The default order status of the shop |
| `finished` | Order status on payment | Processing |
| `expired` | Expired | Canceled |
| `refunded` | Refunded | Refunded |

A payment that does not agree with the order (amount, currency or invoice) puts the order on hold. The Turmite tab on the order page shows each payment update.

The [documentation](https://turmite.com/docs/opencart/) has the details and help for problems.

## Test

Connect the shop to a Turmite server with `TURMITE_MODE=testnet` and pay an order with testnet coins. To run the tests of the extension, see [AGENTS.md](AGENTS.md).

## License

[MIT](LICENSE). The source of the server is in [turmitehq/turmite](https://github.com/turmitehq/turmite).
