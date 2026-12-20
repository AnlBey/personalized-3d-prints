# Kişiye Özel Baskı · Personalized 3D Prints

**WooCommerce için ücretsiz, açık kaynak 3D baskı tasarım eklentisi.**
Müşterin ürün sayfasında kendi tasarımını yapar, 3D önizlemede çevirip inceler, fiyatı anında görür. Sipariş geldiğinde sana baskıya hazır STL dosyaları gelir.

*A free, open-source 3D print designer for WooCommerce. [English below ↓](#english)*

![Harf / İsim tasarımı](docs/screenshots/1-harf-isim.jpg)

[**⬇ Eklentiyi indir (zip)**](dist/personalized-3d-prints-1.0.0.zip) · [Harf dosyaları](#harf-dosyaları) · [Kurulum](#kurulum) · [SSS](#sss)

---

## Türkçe

### Ne işe yarar?

3D baskı yapıp kendi WooCommerce mağazası olan herkes için. Müşteriden "ismimi 10 cm, pembe bas" mesajını DM'den almak, fiyat hesaplamak, dosyayı hazırlamak yerine:

1. Müşteri ürün sayfasında yazısını yazar, logosunu ya da fotoğrafını yükler, boyutu ve renkleri seçer.
2. Ürün **canlı 3D önizlemede** döner; boyut çubuğu çekildikçe model büyüyüp küçülür, fiyat anında değişir.
3. Sipariş geldiğinde sipariş ekranında **"Baskı Bilgisi"** kutusu çıkar: önizleme resmi, renkler (ad ve #RRGGBB), ölçüler ve **gerçek ölçüsünde STL dosyaları**. "Hepsini ZIP indir" ile hepsi tek dosyada, baskı notuyla birlikte iner.

Fiyat her zaman sunucuda yeniden hesaplanır; tarayıcıdan gelen fiyata güvenilmez.

### 8 ürün tipi

| | Ürün | Müşteri ne yapar | Sana ne gelir |
|---|---|---|---|
| 🔤 | **Harf / İsim** | Yazıyı yazar (Türk alfabesinin 29 harfi: Ç Ğ İ Ö Ş Ü dahil), harf yüksekliğini (ör. 2-15 cm) ve rengi seçer; istersen her harfe ayrı renk. | Harf/renk/adet tablosu, slicer ölçeği, sipariş boyutuna ölçeklenmiş harf STL'leri |
| ⭐ | **Logo** | JPG/PNG logosunu **üye olmadan** yükler. Logo arka plandan ayrılır, 1-4 renge indirgenir, 3D kabartmaya çevrilir; her rengi değiştirebilir. | Orijinal logo + her renk için ayrı STL parçası (aynı konumda birleşir) |
| 🔑 | **Anahtarlık** | Logo ya da yazı (10 yazı tipi, dikey/yatay) ile; taban ve kabartma rengi ayrı. Halka ve zincir önizlemede görünür. | Taban + kabartma STL'leri |
| 🕰️ | **Fotoğraflı Duvar Saati** | Fotoğrafını yükler, şekli seçer (yuvarlak, güneş, kare, dikdörtgen), fotoğrafı kadrana yerleştirir (kaydır, yakınlaştır, döndür, parlaklık/kontrast). | Ön yüz ("3D boyama" / HueForge tarzı, 4 filament geçiş yükseklikleriyle), kasa STL'si |
| 🖼️ | **Fotoğraflı Masa Saati** | Duvar saatinin masa versiyonu, arka ayaklı. | Ön yüz, kasa, ayak STL'leri |
| 🧒 | **Saat Öğreten Masa Saati** | Renkli dilimli, rakamlı, dakikalı kadran; dilim renkleri ve isim. | Kadran parçaları, kasa ve ayak |
| 🐻 | **Hayvan Dostu Masa Saati** | Ayı, kedi, baykuş ya da dinozor; renkler ve tabana isim. | Gövde, detay, kadran, taban parçaları + montaj notu |
| 🏢 | **Logolu Masa Saati** | Logo + slogan/firma adı; gövde ve taban rengi. | Gövde, kadran, logo renkleri, taban + montaj notu |

Saatler piyasadaki standart kare kuvars mekanizmaya (varsayılan 56×56×16 mm, 1 kalem pil) göre tasarlanır; ölçüler ayarlardan değişir.

### Ekran görüntüleri

| Logo | Anahtarlık |
|---|---|
| ![Logo](docs/screenshots/2-logo.jpg) | ![Anahtarlık](docs/screenshots/3-anahtarlik.jpg) |
| **Fotoğraflı duvar saati** | **Saat öğreten masa saati** |
| ![Duvar saati](docs/screenshots/4-duvar-saati.jpg) | ![Saat öğreten](docs/screenshots/5-saat-ogreten.jpg) |
| **Hayvan dostu masa saati** | **Logolu masa saati** |
| ![Hayvan saat](docs/screenshots/6-hayvan-saat.jpg) | ![Logolu saat](docs/screenshots/7-logolu-saat.jpg) |
| **Sepet** | **Ayarlar** |
| ![Sepet](docs/screenshots/9-sepet.jpg) | ![Ayarlar](docs/screenshots/10-ayarlar.jpg) |

**Sipariş ekranındaki "Baskı Bilgisi" kutusu:**

![Baskı bilgisi](docs/screenshots/8-siparis-baski-bilgisi.jpg)

### Diğer özellikler

- **Her şey ayarlardan:** boyut aralıkları, boyuta göre fiyat kademeleri, zincir ücreti, saat fiyatları ve ölçüleri, kasa/mekanizma ölçüleri, 3D boyama filamentleri, renk paleti, logo dosya sınırları. Para birimi WooCommerce ayarından gelir.
- **İlk kurulumda satış kilidi:** Ayarları bir kez kaydedene kadar tasarım ürünleri satın alınamaz (örnek fiyatlarla yanlışlıkla satış olmasın diye). Yönetici bu sırada deneme yapabilir.
- **Renk paleti + özel RGB:** Kendi filament renklerini palete yazarsın; müşteri isterse istediği RGB rengini de seçer.
- **Blok temalar ve klasik temalar:** Blok temalarda (WordPress'in varsayılan teması dahil) ve klasik temalarda ürün görseli yerine 3D sahne açılır.
- **Tasarım kartları:** `[kisiye_ozel_baski]` kısa kodu (ya da ayarlardan seçilen sayfa) yayındaki tasarım ürünlerini kartlar halinde listeler.
- **Hazır ürün görselleri:** Tek tıkla görseli olmayan tasarım ürünlerine örnek görsel eklenir.
- **WooCommerce HPOS** (yeni sipariş tabloları) ve blok ödeme sayfası ile uyumlu.
- **Mobil uyumlu:** iki parmakla döndürme/yakınlaştırma.

### Güvenlik

- Fiyat sunucuda hesaplanır; yüklenen modelin gerçek ölçüsü STL'den okunur ve seçilen boyutla karşılaştırılır (küçük boyut fiyatına büyük model sipariş edilemez).
- Üyeliksiz yüklemeler: sadece gerçek JPG/PNG ve binary STL kabul edilir, dosya adları sunucuda verilir, çalıştırılabilir uzantı oluşmaz, gzip bombasına karşı açılmış boyut sınırlıdır.
- Dosyalar mümkünse site kökünün **dışında**, değilse tahmin edilemeyen adlı bir klasörde tutulur (nginx'te `.htaccess` çalışmadığı için).
- Kötüye kullanıma karşı: IP başına (IPv6'da /64 ağı başına) saatlik yükleme sınırı, site geneli saatlik sınır ve bekleyen dosyalar için **disk kotası**.
- Siparişe dönüşmeyen yüklemeler 3 gün sonra silinir; istersen sipariş dosyaları için de saklama süresi verebilirsin (kişisel veri).
- Yönetici işlemleri nonce + yetki kontrollü; indirme bağlantıları sipariş kalemine bağlı ve sadece kayıtlı dosyaları verir.
- `tests/security-tests.py`: yerel bir test sitesine karşı 30+ saldırı senaryosu (PHP dosyası yükleme, polyglot, gzip bombası, fiyat oynama, XSS, yol aşımı, yetkisiz indirme...). **Canlı siteye karşı çalıştırmayın.**

### Kurulum

1. [personalized-3d-prints-1.0.0.zip](dist/personalized-3d-prints-1.0.0.zip) dosyasını indir.
2. WordPress: **Eklentiler > Yeni Ekle > Eklenti Yükle** > zip'i seç > **Şimdi Yükle** > **Etkinleştir**. (WooCommerce kurulu olmalı.)
3. **WooCommerce > Kişiye Özel Baskı**: fiyatlarını ve ölçüleri gir, **Kaydet**.
4. Aynı sayfada istediğin ürün tipleri için **"Ürün oluştur (taslak)"** de, ürünü düzenleyip yayınla. Var olan bir ürünü de tasarım ürünü yapabilirsin: Ürünü düzenle > Genel > "Özel baskı tasarımı".
5. Harf / İsim ürünü için aşağıdaki harf ZIP'lerini yükle.
6. Bir test siparişi ver, **Siparişler**'de "Baskı Bilgisi" kutusuna bak.

Gereksinimler: WordPress 6.0+, PHP 7.4+, WooCommerce. Sunucuda dosya yükleme sınırı en az 8 MB olmalı; ZIP indirme için PHP `zip` eklentisi gerekir.

### Harf dosyaları

Önizleme için hafif harf modelleri eklentinin içindedir. Siparişte **tam çözünürlüklü** STL'leri indirebilmen için bunları bir kez yükle (eklenti zip'ini küçük tutmak için ayrı verildi):

- [balon-harfler-1-a-m.zip](dist/balon-harfler-1-a-m.zip)
- [balon-harfler-2-n-z.zip](dist/balon-harfler-2-n-z.zip)
- [balon-harfler-3-turkce.zip](dist/balon-harfler-3-turkce.zip) (Ç Ğ İ Ö Ş Ü)

**WooCommerce > Kişiye Özel Baskı > Harf STL dosyaları** bölümünden ZIP'leri doğrudan seçip yükleyebilirsin. Sayfa "Yüklü: 32/32" göstermeli.

### SSS

**Fiyatları nasıl ayarlarım?** Ayarlar sayfasında her ürün için "X cm'ye kadar Y" şeklinde kademeler var. Ara değerler bir üst kademeye girer. Harf/İsim'de fiyat harf başınadır, boşluklar ücretsizdir. Anahtarlık = tasarımın fiyatı + zincir ücreti.

**Arayüz İngilizce olabilir mi?** Şu an arayüz Türkçe. Çeviri katkılarına açığız.

**Temamda 3D önizleme görünmüyor.** Temanın ürün görseli alanı farklı bir sınıf kullanıyor olabilir. `p3dp_gallery_selector` filtresiyle o alanın CSS seçicisini verebilirsin.

**Cloudflare / başka proxy arkasındayım.** Cloudflare otomatik tanınır. Başka bir proxy için gerçek ziyaretçi IP'sini `p3dp_client_ip` filtresiyle ver; aksi halde yükleme sınırı proxy'nin IP'sine uygulanır.

**Geliştirici filtreleri:** `p3dp_hourly_limit`, `p3dp_hourly_global_limit`, `p3dp_client_ip`, `p3dp_cloudflare_ranges`, `p3dp_private_root`, `p3dp_gallery_selector`.

### Geliştirme

Tarayıcı kodu `personalized-3d-prints/src/` altında (three.js). Paketlemek için:

```sh
npm install
npm run build     # assets/js/*.js üretir
npm run package   # dist/ altına eklenti zip'i
```

### Lisans

[GPL-2.0-or-later](LICENSE). Ücretsizdir; dilediğin gibi kullanabilir, değiştirebilir, paylaşabilirsin. Üçüncü taraf bileşenler ve lisansları: [THIRD-PARTY.md](personalized-3d-prints/licenses/THIRD-PARTY.md).

Hata ya da öneri için [Issues](../../issues) bölümünü kullanabilirsin. Kullanırsan mağazanı paylaş, görmek isteriz! 🙌

---

## English

**Personalized 3D Prints** is a free, open-source WooCommerce plugin for 3D printing shops. Customers design their own item on the product page with a **live 3D preview and instant price**, and you receive **print-ready STL files** in the order screen.

> The storefront and admin interface are currently in **Turkish**. Translations are welcome.

### Features

- **8 product types:** letters/names (all 29 Turkish letters), logo (upload JPG/PNG without an account, auto color separation into 1-4 colors), keychain (logo or text, 10 fonts, ring and chain in the preview), photo wall clock and photo desk clock ("3D painting" / HueForge-style face with 4-filament swap heights), teaching desk clock, animal desk clock (bear, cat, owl, dinosaur) and logo desk clock.
- **Live 3D preview** (three.js): rotate, zoom, centimeter grid, size slider resizes the model in real time.
- **Server-side pricing:** size-based price tiers per product, per-letter pricing, chain fee, fixed clock prices; everything configurable in WooCommerce > Kişiye Özel Baskı. Currency follows WooCommerce.
- **Order screen "Print info" box:** preview image, color names and hex codes, dimensions, per-color STL parts at real size (mm), scaled letter STLs, server-generated clock face/case/stand STLs, and a one-click ZIP with print and assembly notes.
- **Sales lock until configured:** design products cannot be bought until you save the settings once (so example prices never go live). Admins can still test.
- Works with **block themes** (including the WordPress default theme) and classic themes, **block checkout**, and **HPOS**.
- Shortcode `[kisiye_ozel_baski]` lists your published design products as cards.

### Security

Server-side price and size verification (the real model size is read from the STL), strict upload validation (real JPG/PNG and binary STL only, server-assigned filenames, gzip-bomb limits), private storage outside the web root when possible, per-IP (IPv6 /64) and site-wide hourly rate limits, a disk quota for pending uploads, automatic cleanup of abandoned uploads (3 days) and optional retention for order files, nonce + capability checks on every admin action, and order-item-bound download links that only serve registered files. `tests/security-tests.py` runs 30+ attack scenarios against a **local test site** (never run it against a live shop).

### Installation

1. Download [personalized-3d-prints-1.0.0.zip](dist/personalized-3d-prints-1.0.0.zip).
2. WordPress: **Plugins > Add New > Upload Plugin**, choose the zip, install and activate (WooCommerce required).
3. **WooCommerce > Kişiye Özel Baskı**: enter your prices and sizes, click **Kaydet** (Save).
4. Click **"Ürün oluştur (taslak)"** (create draft product) for the types you want, then publish them.
5. For the letters product, upload the three letter ZIPs from the [Harf dosyaları](#harf-dosyaları) section in the "Harf STL dosyaları" box.
6. Place a test order and check the "Baskı Bilgisi" box in the order screen.

Requirements: WordPress 6.0+, PHP 7.4+, WooCommerce, upload limit ≥ 8 MB, PHP `zip` extension for ZIP downloads.

Developer filters: `p3dp_hourly_limit`, `p3dp_hourly_global_limit`, `p3dp_client_ip`, `p3dp_cloudflare_ranges`, `p3dp_private_root`, `p3dp_gallery_selector`. Build: `npm install && npm run build`.

### License

[GPL-2.0-or-later](LICENSE). Third-party components: [THIRD-PARTY.md](personalized-3d-prints/licenses/THIRD-PARTY.md) (three.js MIT, polygon-clipping MIT, fonts under SIL OFL 1.1, sample cat photo CC0). The bubble letter models are released under the same GPL license as the plugin.
