# Personalized 3D Prints · Kişiye Özel Baskı

🇬🇧 **English** · 🇹🇷 [Türkçe](README.tr.md)

**A free, open-source 3D print configurator plugin for WooCommerce.**
Your customer designs their own item on the product page, rotates it in a live 3D preview and sees the price instantly. When the order comes in, you get print-ready STL files.

**🔴 Live demo:** https://curio-3d.com/urun-kategori/ozel-baski-urunleri/

![Demo: type a name, change the size, rotate the model, the price updates instantly](docs/demo.gif)

[**⬇ Download the plugin (zip)**](dist/personalized-3d-prints-1.1.1.zip) · [Letter files](#letter-files) · [Installation](#installation) · [Security report](docs/GUVENLIK.md) · [FAQ](#faq)

> The interface is in **English** and fully translatable. A **Turkish** translation is included and is used automatically on Turkish sites. The screenshots below show the Turkish interface.

---

## What does it do?

It is for anyone who runs a 3D printing business with their own WooCommerce store. Instead of getting "print my name 10 cm, in pink" in your DMs, working out a price and preparing the file by hand:

1. The customer types their text, uploads a logo or photo, and picks the size and colors on the product page.
2. The item spins in a **live 3D preview**; dragging the size slider resizes the model and updates the price in real time.
3. When the order arrives, the order screen shows a **"Print info" (Baskı Bilgisi)** box: preview image, colors (name and #RRGGBB), dimensions and **real-size STL files**. "Download all as ZIP" gives you everything in one file, with a print note.

The price is always recalculated on the server; prices sent by the browser are never trusted.

## 8 product types

| | Product | What the customer does | What you receive |
|---|---|---|---|
| 🔤 | **Letters / Name** | Types the text (A-Z plus the Turkish letters Ç Ğ İ Ö Ş Ü), picks the letter height (e.g. 2-15 cm) and the color; optionally a different color per letter. | Letter/color/quantity table, slicer scale, letter STLs scaled to the ordered size |
| ⭐ | **Logo** | Uploads a JPG/PNG logo **without an account**. The logo is separated from the background, reduced to 1-4 colors and turned into a 3D relief; each color can be changed. | Original logo + a separate STL part per color (they line up in place) |
| 🔑 | **Keychain** | With a logo or text (10 fonts, vertical/horizontal); separate base and relief colors. Ring and chain are shown in the preview. | Base + relief STLs |
| 🕰️ | **Photo Wall Clock** | Uploads a photo, picks a shape (round, sun, square, rectangle) and places the photo on the face (pan, zoom, rotate, brightness/contrast). | Face ("3D painting" / HueForge style, with 4-filament swap heights) and case STLs |
| 🖼️ | **Photo Desk Clock** | Desk version of the wall clock, with a back stand. | Face, case and stand STLs |
| 🧒 | **Teaching Desk Clock** | Face with colored segments, hour numbers and minutes; segment colors and a name. | Face parts, case and stand |
| 🐻 | **Animal Desk Clock** | Bear, cat, owl or dinosaur; colors and a name on the base. | Body, detail, face and base parts + assembly note |
| 🏢 | **Logo Desk Clock** | Logo + slogan/company name; body and base color. | Body, face, logo colors, base + assembly note |

The clocks are designed around the standard square quartz movement sold everywhere (default 56×56×16 mm, 1 AA battery); dimensions can be changed in the settings.

## Products and features (with screenshots)

Each product page has the **3D preview** on the left (it spins on its own; drag to rotate, scroll or pinch to zoom, with a centimeter grid on the floor and a size label in the corner), the design fields on the right and a **live price summary** below. Tabs at the top switch between the design products.

### 🔤 Letters / Name
![Letters / Name](docs/screenshots/1-harf-isim.jpg)
- Letters **A-Z** plus the Turkish letters **Ç Ğ İ Ö Ş Ü**; lowercase input is uppercased (with Turkish rules, i → İ, on Turkish sites).
- **Letter height** with a slider (default 2-15 cm, configurable step); the model grows live in the preview.
- **Color:** from the palette or any RGB value; "Color each letter separately" gives every letter its own color.
- **Price:** per letter, in size tiers (e.g. 2-4 cm / 5-9 cm / 10-15 cm); spaces are free; maximum number of characters is configurable.
- **In the order:** letter / quantity / color / width-height-depth table, **slicer scale (%)** and a **scaled STL** for each letter at the ordered size.

### ⭐ Logo
![Logo](docs/screenshots/2-logo.jpg)
- The customer uploads a JPG/PNG **without an account** (file size and minimum pixel limits are configurable).
- In the browser, the logo is **separated from its background**, its colors are detected (**1-4 colors**) and it is turned into a **3D relief**; each color can be changed from the palette or RGB.
- Size by the longest side (default 2-25 cm), adjustable thickness; price by size tier.
- **In the order:** the original logo file + **a separate STL part per color** (real size in mm, aligned in place: ready for multi-color printing).

### 🔑 Keychain
![Keychain](docs/screenshots/3-anahtarlik.jpg)
- With a **logo** or **text/name**; text has **10 fonts** (Nunito, Montserrat, Poppins, Bebas Neue, Comfortaa, Baloo, Righteous, Lobster, Pacifico, Dancing Script) and **vertical/horizontal** layout.
- The preview shows the base plate, the hole tab, a **metal ring and chain**; relief and base colors are chosen separately.
- Length 3-8 cm; price = price of the design (logo tier or per-letter price) + **chain fee**.

### 🕰️ Photo Wall Clock
![Photo wall clock](docs/screenshots/4-duvar-saati.jpg)
- **5 shapes:** round, sun (wavy), square, landscape and portrait rectangle.
- **Photo editor:** drag to pan, zoom, rotate, 90° turns, brightness, contrast, "fit to face" and hour marks.
- The face is printed as **"3D painting"** (HueForge style) layer by layer with 4 filaments; the preview is computed realistically from the filament TD values.
- Case color and hand color are selectable.
- **In the order:** a **face STL** generated on the server, a **case STL** with the movement pocket, the original photo and a print note with the **filament swap heights**.

### 🖼️ Photo Desk Clock
The 15 cm desk version of the wall clock; an extra **back stand** (slides into a slot) so it leans back, plus the stand STL.

### 🧒 Teaching Desk Clock
![Teaching desk clock](docs/screenshots/5-saat-ogreten.jpg)
- Colored segments, hour numbers and **minutes**; 3 segment colors, number color, case color and a **name** on the face.
- **In the order:** face parts per color, case and stand STLs.

### 🐻 Animal Desk Clock
![Animal desk clock](docs/screenshots/6-hayvan-saat.jpg)
- **Bear, cat, owl, dinosaur**; body, light detail, dark detail and base colors; a **name** on the base (10 fonts).
- **In the order:** body (movement pocket at the back, grip ribs, face pocket), detail parts, a separately printed face, the base and an **assembly note**.

### 🏢 Logo Desk Clock
![Logo desk clock](docs/screenshots/7-logolu-saat.jpg)
- Logo upload (1-3 colors) + **slogan / company name**; body and base color. Great for offices and corporate gifts.

All clocks are designed around the **standard square quartz movement** (default 56×56×16 mm, 1 AA battery, configurable shaft hole).

### 🛒 Cart and order
![Cart](docs/screenshots/9-sepet.jpg)

The cart and order show a summary of the design (text, size, color names and codes, font, logo file name). The **"Print info" (Baskı Bilgisi)** box in the order screen:

![Print info](docs/screenshots/8-siparis-baski-bilgisi.jpg)

### ⚙️ Settings (WooCommerce > Kişiye Özel Baskı)
![Settings](docs/screenshots/10-ayarlar.jpg)

Create-product buttons, ready-made product images, size and price tiers for every product, clock/case/movement/stand dimensions, 3D painting filaments (name, color, TD, swap height), color palette, logo file limits, disk quota, file retention, design cards page and letter STL upload (ZIP supported).

## More features

- **Everything is configurable:** size ranges, size-based price tiers, chain fee, clock prices and dimensions, case/movement dimensions, 3D painting filaments, color palette, logo file limits. Currency comes from your WooCommerce settings.
- **Sales lock on first install:** design products cannot be bought until you save the settings once (so example prices never go live by accident). Admins can test in the meantime.
- **Color palette + custom RGB:** list your own filament colors; customers can also pick any RGB color.
- **Block themes and classic themes:** the 3D scene replaces the product image in block themes (including the WordPress default theme) and classic themes.
- **Design cards:** the `[personalized_3d_prints]` shortcode (or a page chosen in the settings) lists your published design products as cards.
- **Ready-made product images:** one click adds sample images to design products that have none.
- Compatible with **WooCommerce HPOS** (new order tables) and the **block checkout**.
- **Mobile friendly:** two-finger rotate and zoom.

## Security and test results

Because the plugin will be installed on many different stores, it was audited end to end and tested against attack scenarios. **Result: 34/34 automated tests + 4 manual tests passed.** Full report: **[docs/GUVENLIK.md](docs/GUVENLIK.md)**

| Attack scenario | Result |
|---|---|
| Uploading PHP code as a logo, PNG+PHP polyglot file | ✅ Rejected, no executable file created |
| Gzip bomb (1 GB), fake STL, 45 MB in one request | ✅ Rejected (0.1 s) |
| Price tampering: 25 cm model at the 5 cm price, logo order without a logo | ✅ Not added to cart |
| Invalid sizes (0, -5, 26, 1e9, abc), `?add-to-cart` without a design, adding via the Store API | ✅ Rejected |
| XSS: `<script>`, `<img onerror>`, `<svg onload>` in text and color fields | ✅ No executable tags in cart or order |
| File downloads and admin actions while logged out / as a customer | ✅ Blocked (403) |
| Path traversal: `../../wp-config.php`, internal files, another item's nonce | ✅ Blocked (403/404) |
| Disk filling, rapid uploads from one IP / IPv6 network | ✅ Quota (503) and rate limit (429) kicked in |
| Fake admin notice via URL, array parameters | ✅ Blocked, no 500 errors |

How it is protected:

- **Prices are calculated on the server.** Prices from the browser are never trusted; the real size of the uploaded model is read from the STL and compared with the selected size.
- **Strict file validation:** only real JPG/PNG and binary STL; file names are assigned by the server; decompressed gzip size is limited.
- **Private storage:** files are stored in a protected folder with an unguessable name inside the uploads folder; downloads only serve registered files.
- **Abuse limits:** hourly limits per IP (per /64 network for IPv6) and site-wide, a disk quota for pending files, abandoned uploads are deleted after 3 days.
- **Capabilities and nonces:** on every admin action; download links are bound to the order item.
- **Personal data:** optional retention period for order files.

To run the tests yourself: [`tests/security-tests.py`](tests/security-tests.py) (**against a local test site only**, never a live store).

## Installation

1. Download [personalized-3d-prints-1.1.1.zip](dist/personalized-3d-prints-1.1.1.zip).
2. WordPress: **Plugins > Add New > Upload Plugin** > choose the zip > **Install Now** > **Activate**. (WooCommerce must be installed.)
3. **WooCommerce > Personalized 3D Prints**: enter your prices and dimensions, click **Save**.
4. On the same page, click **"Create product (draft)"** for the product types you want, then edit and publish the product. You can also turn an existing product into a design product: Edit product > General > "Personalized print design".
5. For the Letters / Name product, upload the letter ZIPs below.
6. Place a test order and look at the "Print info" box under **Orders**.

Requirements: WordPress 6.0+, PHP 7.4+, WooCommerce. The server upload limit should be at least 8 MB; ZIP downloads need the PHP `zip` extension.

## Letter files

Lightweight letter models for the preview ship inside the plugin. To download **full-resolution** STLs with orders, upload these once (they are separate to keep the plugin zip small):

- [balon-harfler-1-a-m.zip](dist/balon-harfler-1-a-m.zip)
- [balon-harfler-2-n-z.zip](dist/balon-harfler-2-n-z.zip)
- [balon-harfler-3-turkce.zip](dist/balon-harfler-3-turkce.zip) (Ç Ğ İ Ö Ş Ü)

Upload the ZIPs directly in **WooCommerce > Personalized 3D Prints > Letter STL files**. The page should show "Installed: 34/34".

## FAQ

**How do I set prices?** The settings page has tiers for each product in the form "up to X cm: Y". In-between values fall into the next tier. Letters / Name are priced per letter, spaces are free. Keychain = price of the design + chain fee.

**Which languages are included?** English is the base language; the Turkish translation is in [`translations/`](translations/) (copy the files to `wp-content/languages/plugins/`). Translations for other languages are welcome: use the `languages/personalized-3d-prints.pot` template, or translate.wordpress.org once the plugin is listed there.

**The 3D preview does not show up in my theme.** Your theme's product image area may use a different class. Give its CSS selector with the `p3dp_gallery_selector` filter.

**I am behind Cloudflare / another proxy.** Cloudflare is detected automatically. For another proxy, pass the real visitor IP with the `p3dp_client_ip` filter; otherwise the upload limit applies to the proxy's IP.

**Developer filters:** `p3dp_hourly_limit`, `p3dp_hourly_global_limit`, `p3dp_client_ip`, `p3dp_cloudflare_ranges`, `p3dp_private_root`, `p3dp_gallery_selector`.

## Development

Browser code lives in `personalized-3d-prints/src/` (three.js). To build:

```sh
npm install
npm run build     # builds assets/js/*.js
npm run package   # plugin zip in dist/
```

## License

[GPL-2.0-or-later](LICENSE). It is free; use, modify and share it as you like. Third-party components and their licenses: [THIRD-PARTY.md](personalized-3d-prints/licenses/THIRD-PARTY.md) (three.js MIT, polygon-clipping MIT, fonts under SIL OFL 1.1, sample cat photo CC0). The bubble letter models are released under the same GPL license as the plugin.

Use [Issues](../../issues) for bugs and ideas. If you use it, share your store, we'd love to see it! 🙌
