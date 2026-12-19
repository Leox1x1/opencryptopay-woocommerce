# OpenCryptoPay for WooCommerce

**0.1.0-alpha.1 · PHP 8.1+ (64-bit) · WordPress 6.5+ · WooCommerce · GPL-2.0-or-later**

Accept an exact USD-denominated order in crypto at an address you control. The plugin includes classic checkout and Checkout Block adapters. No private keys are required. The gateway starts disabled.

> Experimental staging build. Review [SECURITY.md](SECURITY.md) before using real funds. This project has not been tested against a live WordPress installation or audited. Do not accept customer payments during evaluation.

## Installation

1. Start with a disposable USD WooCommerce store. Use a current WooCommerce release. Run the offline checks below.
2. Upload the **plugin ZIP** under **Plugins → Add New → Upload Plugin**. A GitHub source ZIP contains extra files. To build the plugin ZIP yourself run `zip -r opencryptopay.zip opencryptopay` from this repository root. On Windows use `Compress-Archive -Path .\opencryptopay -DestinationPath .\opencryptopay.zip`.
3. Activate the plugin, then open **WooCommerce → Settings → Payments → OpenCryptoPay**. Select one network for the store. Enter up to 500 verified, fresh public receiving addresses, one per line, in the matching field. Never paste a seed phrase, secret key or wallet backup.
4. For ETH, define OCP_ETHERSCAN_KEY in your private wp-config.php. For TRON, optionally define OCP_TRONGRID_KEY. Use test credentials and mock the provider responses on staging. The defaults point to mainnet APIs. There is no testnet switch.
5. Enable the gateway only on staging. Exclude checkout and order pages from caching. Place an order and confirm that the correct order holder sees the amount, network, address and UTC deadline.
6. Check that WP-Cron runs the ocp_reconcile hook. It polls up to four outstanding orders every two minutes, subject to WP-Cron scheduling. Use a reliable scheduler and monitor provider limits. Check **WooCommerce → Status → Logs** for opencryptopay notices.

## How an order moves

```text
USD order → reserve fresh address → on hold → matching confirmed transfer
                                                ↓
                             unique transaction claim → payment_complete()
```

CoinGecko supplies the USD rate. The quote rounds up to an integer number of atomic units. The transfer must enter a block within 30 minutes. Confirmation may arrive later. The worker checks for a further 24 hours. A database uniqueness constraint prevents reassignment of an address or transaction. WooCommerce decides whether successful payment means processing or completed.

| Network | Explorer | Required |
| --- | --- | --- |
| Bitcoin | Blockstream Esplora | 2 confirmations |
| Litecoin | Litecoin Space | 6 confirmations |
| Ethereum | Etherscan V2 | Successful transfer with 12 confirmations |
| USDT TRC20 | TronGrid | Confirmed-only transfer of the pinned contract |
| Bitcoin Cash | Trezor Blockbook | 6 confirmations, prefixed CashAddr |
| Dogecoin | Trezor Blockbook | 12 confirmations |

## Operations

- Provision fresh addresses externally. Address validation checks syntax only. Remove spent addresses from the settings and add fresh ones. Existing reservations stay in the database. Depletion stops new checkout. Monitor idle carts and limit checkout attempts.
- Verify funds independently in your own wallet before correcting exceptional orders. Review expired holds and release stock manually. Cancelled orders are never automatically reopened.
- A claim made immediately before a crash can leave an order on hold. Reconcile the transaction in the ocp_invoices table with the order and wallet before resuming fulfillment. Keep this table across reinstallation and backups. Deactivating the plugin stops scheduled checks.
- This is an independent plugin with its own data model. Existing stores require a separate migration. No automated migrations, refunds or private key management are included.

## Offline checks

```sh
php tests/payments.php
php tests/checkout.php
node --check opencryptopay/blocks.js
```

The PHP tests use synthetic data and isolated stubs. Validate real WooCommerce hooks, checkout pages, cron and database behavior separately. See [contributing](CONTRIBUTING.md).
