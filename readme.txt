=== Transfer Proof for WooCommerce – Bank Transfer Receipt Upload ===
Contributors: witiworld
Tags: woocommerce, bank transfer, payment receipt, proof of payment, bacs
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Customers upload their bank transfer receipt, and you confirm every payment from one screen.

== Description ==

Do your customers pay by bank transfer, then send screenshots to your WhatsApp? **Transfer Proof** puts each receipt next to its order, so you always know who has paid for what.

It works with WooCommerce's own **Direct bank transfer** option. There is no new payment method to set up.

= For your customers =

* A simple box after checkout: the amount, the reference to use, and a button to send the receipt.
* A photo, screenshot or PDF is accepted.
* Large phone photos are made smaller before sending, so they go through on slow mobile data.
* They can also send it later, from the order email or their account page.
* They always see where things stand: checking, confirmed, or please send another.

= For you =

* **One screen for every transfer.** WooCommerce → Bank transfers shows each receipt with its amount, order and customer.
* **Money received.** One press marks the order as paid, and WooCommerce tells the customer.
* **Ask for another proof.** Pick a ready-made reason or write your own. The customer gets it by email with a link.
* **Reused receipt warning.** If the same file was sent for another order, you see a clear warning.
* An email whenever a receipt arrives, and a Transfer column in your order list.

= Safe by design =

* Receipts are kept in a private folder with random names. Only staff who can manage orders can open them.
* Every file is checked before it is saved.
* Works with WooCommerce's personal data export and erase tools.
* No data is sent to anyone else, and there is no tracking.

**Always check your bank account before you confirm.** This plugin organises receipts. It doesn't connect to your bank, and a receipt picture can be edited.

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. Go to WooCommerce → Bank transfers. If your bank details are missing, press **Add your bank details**.
3. That's all. Customers who choose Direct bank transfer will see the box after checkout.

== Frequently Asked Questions ==

= Does it confirm payments automatically? =

No. You check your bank account and press Money received. The plugin doesn't connect to your bank.

= Which files can customers send? =

JPG, PNG, WebP and PDF, up to 5 MB, or less if your server has a lower limit.

= Can guests send a receipt? =

Yes. They can use the page they see after checkout or the link in their order email.

= Does it work with the new checkout and order storage? =

Yes. It supports the block checkout and High-Performance Order Storage, as well as the classic versions.

= What happens to receipts if I delete the plugin? =

They stay with your orders, because they are payment records. When you permanently delete an order, its receipts are deleted too.

= My site uses Nginx. Are receipts private? =

File and folder names are long and random, so they can't be guessed. For extra protection, ask your host to block web access to the `transfer-proof-` folder in your uploads.

== Changelog ==

= 1.1.0 =
* Fixed: guests who came back later to send a receipt were asked to confirm their email again instead of seeing that it had arrived.
* Added connection points for add-ons, such as Transfer Proof Pro.

= 1.0.0 =
* First version.
