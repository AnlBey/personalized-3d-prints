=== Personalized 3D Prints ===
Contributors: anilk34
Tags: woocommerce, 3d printing, product designer, personalization, stl
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A 3D print configurator for WooCommerce: customers design letters, logos, keychains and clocks in a live 3D preview; you get print-ready STL files.

== Description ==

Personalized 3D Prints is for 3D printing shops that sell on WooCommerce. Instead of taking "print my name 10 cm, in pink" requests by message, working out a price and preparing the file by hand:

1. The customer types their text, uploads a logo or photo, and picks the size and colors on the product page.
2. The item spins in a **live 3D preview**. Moving the size slider resizes the model and updates the price instantly.
3. When the order arrives, the order screen shows a **Print info** box with a preview image, color names and codes, dimensions and **real-size STL files**. "Download all as ZIP" gives you everything in one file, with a print note.

The price is always recalculated on the server; prices sent by the browser are never trusted.

= 8 product types =

* **Letters / Name** – letters A-Z plus Ç Ğ İ Ö Ş Ü, letter height with a slider (e.g. 2-15 cm), one color or a color per letter, price per letter in size tiers. You get scaled STL files for each letter and the slicer scale.
* **Logo** – the customer uploads a JPG or PNG without an account. The logo is separated from its background, reduced to 1-4 colors and turned into a 3D relief. You get one STL part per color at real size.
* **Keychain** – with a logo or a name (10 fonts, vertical or horizontal), with ring and chain in the preview; price = design + chain fee.
* **Photo Wall Clock** – 5 shapes, a photo editor (move, zoom, rotate, brightness, contrast) and a face printed as "3D painting" (HueForge style) with 4 filaments. You get the face STL, the case STL and the filament swap heights.
* **Photo Desk Clock** – the desk version with a back stand.
* **Teaching Desk Clock** – colored segments, numbers and minutes, with a name.
* **Animal Desk Clock** – bear, cat, owl or dinosaur, with a name on the base.
* **Logo Desk Clock** – logo plus slogan or company name.

The clocks are designed around the common square quartz movement (56×56×16 mm, 1 AA battery by default); all dimensions can be changed.

= Features =

* Everything is configurable in **WooCommerce > Personalized 3D Prints**: size ranges, price tiers by size, chain fee, clock prices and dimensions, filaments for 3D painting, color palette and upload limits. The currency follows your WooCommerce settings.
* **Sales lock on first install**: design products cannot be bought until you save the settings once, so example prices never go live by accident. Administrators can still test.
* Color palette with your own filament colors, plus any custom RGB color.
* Works with block themes (including the default theme) and classic themes, the block checkout and HPOS.
* The `[personalized_3d_prints]` shortcode (or a page chosen in the settings) lists your design products as cards.
* Fully translatable through translate.wordpress.org.

= Security =

Uploads are strictly validated (real JPG/PNG and binary STL only, server-assigned file names, gzip limits), files are stored in a protected folder with an unguessable name inside the uploads folder, uploads carry a security token (nonce), download links require order-management rights and only serve files registered for that order item, and uploads are rate-limited per IP and site-wide with a disk quota. Abandoned uploads are deleted after 3 days, and order files can be deleted after a retention period you choose. The plugin was tested with 34 automated attack tests; the report and test script are on GitHub.

= No external services =

The plugin does not contact any external service. Everything (3D preview, logo processing and STL generation) runs in the customer's browser and on your own server. Fonts and the 3D library are bundled.

= Source code =

The browser bundles in `assets/js/` are built from the readable sources in `src/` (three.js, polygon-clipping) with esbuild. Build instructions and the development repository: https://github.com/AnlBey/personalized-3d-prints

== Installation ==

1. Install and activate WooCommerce.
2. Install this plugin from Plugins > Add New, or upload the zip under Plugins > Add New > Upload Plugin, and activate it.
3. Go to **WooCommerce > Personalized 3D Prints**, enter your prices and dimensions and click **Save**.
4. On the same page, click **Create product (draft)** for the product types you want, then edit and publish the products. You can also turn an existing product into a design product under Product data > General > "Personalized print design".
5. For the Letters / Name product, upload the full-resolution letter STL files (ZIP files are accepted) in the **Letter STL files** section. The bubble letter ZIPs are available on the GitHub page.
6. Place a test order and check the **Print info** box in the order screen.

The server upload limit should be at least 8 MB, and the PHP zip extension is needed for ZIP downloads.

== Frequently Asked Questions ==

= How do I set prices? =

The settings page has price tiers for each product in the form "up to X cm: price". In-between sizes fall into the next tier. Letters are priced per letter and spaces are free. Keychain = price of the design + chain fee. Clocks have a fixed price.

= The 3D preview does not appear in my theme. =

Your theme may use a different element for the product images. Pass its CSS selector with the `p3dp_gallery_selector` filter.

= My site is behind Cloudflare or another proxy. =

Cloudflare is detected automatically. For other proxies, pass the real visitor IP with the `p3dp_client_ip` filter; otherwise the upload limit applies to the proxy's IP.

= Where are the customer files stored? =

In `uploads/personalized-3d-prints/`, in a folder with an unguessable name that is protected with .htaccess. On nginx, keep directory listing disabled.

= Which filters are available? =

`p3dp_hourly_limit`, `p3dp_hourly_global_limit`, `p3dp_client_ip`, `p3dp_cloudflare_ranges` and `p3dp_gallery_selector`.

== Screenshots ==

1. Letters / Name: live 3D preview, letter height slider and price per letter.
2. Logo: the uploaded logo is separated into colors and turned into a 3D relief.
3. Keychain with ring and chain, from a logo or a name.
4. Photo wall clock with the photo editor and the "3D painting" face.
5. Teaching desk clock.
6. Animal desk clock.
7. Logo desk clock.
8. The Print info box in the order screen with STL downloads.
9. The cart shows a summary of each design.
10. Settings: prices, sizes, dimensions, filaments and colors.

== Changelog ==

= 1.1.2 =
* Customer files are now always kept inside the uploads folder. Files stored elsewhere by earlier versions are moved automatically.
* Uploads use the WordPress upload handler and are protected with a nonce (cached pages are handled).
* Memory and time limits are raised only for downloads that generate or scale STL files.
* Removed the p3dp_private_root filter.
* Card styles are loaded with wp_enqueue_style.
* Removed the old [kisiye_ozel_baski] shortcode; use [personalized_3d_prints].
* Translations now come from translate.wordpress.org instead of the plugin package.

= 1.1.1 =
* Fixed: STL parts of logos, keychains and desk clocks, and the photo, face and preview images, were still saved with Turkish file names. They now have English names (part-0-color1.stl, part-0-body.stl, face.png, preview.png).
* The print notes refer to the new file names.
* Orders placed with earlier versions keep their original file names and can still be downloaded.

= 1.1.0 =
* The interface is now in English and fully translatable; a Turkish translation is included.
* Number formats follow the store settings; Turkish uppercase rules (i → İ) are used only on Turkish sites.
* New shortcode name [personalized_3d_prints] ([kisiye_ozel_baski] still works).
* Download file names are in English (order123_face_round.stl, print-info.txt).

= 1.0.0 =
* First public release.
