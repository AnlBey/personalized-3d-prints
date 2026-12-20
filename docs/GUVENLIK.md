# Güvenlik denetimi ve test sonuçları · Security audit and test results

**Sürüm / Version:** 1.0.0 (1.1.0 ile tekrar çalıştırıldı / re-run with 1.1.0: 32/32) · **Tarih / Date:** 20 Aralık 2026
**Test ortamı / Test environment:** WordPress 7.2, WooCommerce 11.4.1, PHP 8.3, MariaDB, varsayılan blok tema, blok ödeme sayfası / default block theme, block checkout.

**Sonuç / Result: 32/32 otomatik test + 4 elle yapılan test geçti. / 32/32 automated + 4 manual tests passed.**

Testler [`tests/security-tests.py`](../tests/security-tests.py) ile tekrar çalıştırılabilir. **Sadece yerel bir test sitesine karşı çalıştırın**; sahte yüklemeler, sepetler ve kullanıcı istekleri üretir.

```sh
P3DP_BASE=http://localhost:8080 P3DP_ROOT=/özel/klasör/yolu P3DP_TEXT=11 P3DP_LOGO=12 P3DP_KEY=13 P3DP_ORDER=21 python3 tests/security-tests.py
```

## Ne denetlendi? / What was audited?

| Alan / Area | Ne kontrol edildi / What was checked |
|---|---|
| Yetki ve nonce / Capabilities & nonces | Tüm yönetici işlemleri (`admin_post_*`) `check_admin_referer` + `manage_woocommerce`; dosya indirme `edit_shop_orders` + sipariş kalemine bağlı nonce. |
| Girdi temizleme / Input sanitization | Form alanları `sanitize_text_field`, renkler `#RRGGBB` regex, boyutlar sayıya çevrilip aralık kontrolü, tipler beyaz listeden, dizi olarak gelen parametreler. |
| Çıktı kaçışı / Output escaping | Sepet, ödeme, sipariş ekranı ve ayarlar sayfasında `esc_html` / `esc_attr` / `esc_url`; JSON yapılandırma `wp_json_encode`. |
| Dosya yükleme / File uploads | Sadece `getimagesize` ile doğrulanmış JPG/PNG ve yapısı doğrulanmış binary STL; dosya adlarını sunucu verir; `is_uploaded_file` kontrolü; gzip açılmış boyut sınırı; yükleme başına toplam 40 MB. |
| Depolama / Storage | Mümkünse site kökünün dışında, değilse tahmin edilemeyen adlı klasörde; `.htaccess` + `index.php` koruması; indirme sadece `meta.json`'da kayıtlı dosyaları verir. |
| Fiyat bütünlüğü / Price integrity | Fiyat her istekte sunucuda yeniden hesaplanır; yüklenen modelin ölçüsü STL'den okunur ve seçilen boyutla karşılaştırılır; tasarımı silinen ürün sepetten çıkar. |
| Kötüye kullanım / Abuse | IP başına (IPv6'da /64 ağı başına) ve site geneli saatlik yükleme sınırı; bekleyen yüklemeler için disk kotası; 3 günde otomatik temizlik. |
| SQL | Eklenti doğrudan SQL kullanmıyor; tüm veri WordPress/WooCommerce API'leriyle. / No direct SQL. |

## Bu sürümde yapılan güvenlik düzeltmeleri / Fixes in this release

1. **Disk kotası:** Siparişe dönüşmemiş yüklemelerin toplamı ayardaki sınırı (varsayılan 1 GB) aşınca yeni yükleme kabul edilmez (disk doldurma saldırısı).
2. **IPv6 hız sınırı:** Sınır tek adres yerine /64 ağına uygulanır (tek kişi binlerce IPv6 adresine sahip olabilir).
3. **İndirme beyaz listesi:** `design:` indirmeleri sadece o tasarımın kayıtlı dosyalarını verir (`meta.json` gibi iç dosyalar verilmez); harf indirmesi sadece siparişteki harflerle sınırlı.
4. **Adres çubuğundan mesaj enjeksiyonu kapatıldı:** Yönetici bildirimleri artık URL'deki metinden değil, kullanıcıya özel geçici kayıttan gelir (sahte bildirimle oltalama önlenir).
5. **İlk kurulumda satış kilidi:** Ayarlar kaydedilmeden tasarım ürünleri satın alınamaz.
6. **`is_uploaded_file` ve taşıma kontrolleri**, dizi olarak gelen parametrelerde 500 hatası yerine düzgün hata.
7. **Kişisel veri saklama süresi:** Sipariş dosyaları için isteğe bağlı silme süresi.
8. **Kaldırma (uninstall):** Ayarlar ve geçici kayıtlar temizlenir.

## Otomatik test sonuçları / Automated test results

| # | Saldırı senaryosu / Attack scenario | Beklenen / Expected | Sonuç / Result |
|---|---|---|---|
| 1 | PHP kodunu `.png` adıyla logo olarak yükleme / PHP code uploaded as a logo | Reddedilir (400) | ✅ Geçti |
| 2 | Polyglot: gerçek PNG + sonuna PHP, `.php` adıyla / real PNG with PHP appended, named `.php` | Diskte çalıştırılabilir uzantı oluşmaz | ✅ Geçti |
| 3 | Gzip bombası (1 GB sıfır) / gzip bomb | Reddedilir, sunucu yorulmaz (0,1 sn) | ✅ Geçti |
| 4 | STL olmayan dosya / not an STL | Reddedilir | ✅ Geçti |
| 5 | Geçersiz ürün tipi (`../../x`) / invalid product type | Reddedilir | ✅ Geçti |
| 6 | Fiyat oynama: 25 cm model, 5 cm fiyatıyla / price tampering | Sepete eklenmez | ✅ Geçti |
| 7 | Logosuz yükleme ile logo ürünü / logo product without a logo | Sepete eklenmez | ✅ Geçti |
| 8-12 | Geçersiz boyut: 0, -5, 26, 1e9, abc / invalid sizes | Hepsi reddedilir | ✅ Geçti (5/5) |
| 13 | Tasarımsız `?add-to-cart=ID` / add to cart without a design | Reddedilir | ✅ Geçti |
| 14 | Store API ile tasarımsız ekleme / Store API add without a design | Reddedilir | ✅ Geçti |
| 15 | XSS: yazı, renk ve taban renginde `<img onerror>`, `<script>`, `<svg onload>` | Sepette çalıştırılabilir etiket yok | ✅ Geçti |
| 16 | Harf ürününde `<script>` yazısı / script tag as letter text | Reddedilir | ✅ Geçti |
| 17 | Girişsiz dosya indirme / download while logged out | Engellenir | ✅ Geçti |
| 18 | Müşteri hesabı ile nonce'suz indirme / customer download without nonce | Engellenir (403) | ✅ Geçti |
| 19-21 | Müşteri hesabı ile ayar kaydetme, STL yükleme, ürün oluşturma / customer runs admin actions | Engellenir (403) | ✅ Geçti (3/3) |
| 22 | Özel klasörde erişim engeli / private folder access rules | `.htaccess` var | ✅ Geçti |
| 23 | Tek yüklemede 3 × 15 MB / 45 MB in one upload | 40 MB sınırı uygulanır | ✅ Geçti |
| 24 | Doğru ölçülü logo / correctly sized logo (no false positive) | Sepete eklenir | ✅ Geçti |
| 25 | Dosyaları silinmiş tasarım / design whose files expired | Sepetten çıkarılır | ✅ Geçti |
| 26-29 | Yönetici bağlantısında yol aşımı: `../../../../wp-config.php`, `../meta.json`, `meta.json`, `letter:../../../wp-config` / path traversal | Engellenir (404) | ✅ Geçti (4/4) |
| 30 | Bir sipariş kaleminin nonce'u ile başka kalemi indirme / reusing a nonce for another item | Engellenir (403) | ✅ Geçti |
| 31 | Ayarlar sayfasına URL'den sahte bildirim / fake admin notice via URL | Gösterilmez | ✅ Geçti |
| 32 | Dizi olarak gelen parametre / array parameters | 500 hatası yok (400) | ✅ Geçti |

## Elle yapılan testler / Manual tests

| Test | Sonuç / Result |
|---|---|
| Disk kotası: 50 MB sınır + 60 MB bekleyen dosya varken yükleme / upload while quota is full | ✅ 503 "Şu anda yeni tasarım kabul edilemiyor" |
| Hız sınırı 3'e ayarlıyken 5 yükleme / 5 uploads with a limit of 3 | ✅ İlk 3'ü 200, sonrakiler 429 |
| IPv6: aynı /64 ağındaki iki adres / two addresses in the same /64 | ✅ Aynı sınıra sayılır; IPv4 adresler tek tek |
| Kaldırma / uninstall | ✅ `p3dp_settings` silindi; sipariş dosyaları korunur |

## Uçtan uca işlev testi / End-to-end functional test

8 ürün tipinin hepsi gerçek tarayıcıda (Chrome) tasarlandı ve sepete eklendi; harf, logo, duvar saati ve logolu masa saatiyle **blok ödeme sayfasından** sipariş verildi. Sipariş ekranında 24 indirme bağlantısının (ölçekli harf STL'leri, logo parçaları, sunucuda üretilen saat ön yüzü ve kasası, orijinal logo/fotoğraf, ZIP'ler) hepsi doğru dosyayı verdi. Testler sırasında PHP uyarısı ya da hatası kaydedilmedi (`WP_DEBUG_LOG`).

All 8 product types were designed in a real browser and added to the cart; an order was placed through the block checkout. All 24 download links in the order screen returned the correct files, and no PHP warnings were logged.

## Bilinen sınırlar / Known limitations

- Üyeliksiz yükleme ucunda nonce yok: sayfa önbellekleme eklentileriyle uyum için bilinçli tercih. Koruma hız sınırı, kota ve sıkı dosya doğrulamasıyla sağlanıyor. / The guest upload endpoint has no nonce (page-cache compatibility); it is protected by rate limits, quota and strict validation.
- Nginx'te `.htaccess` çalışmaz; bu yüzden dosyalar mümkünse site kökünün dışında tutulur. Yükleme klasöründe tutuluyorsa sunucuda dizin listelemenin kapalı olduğundan emin olun. / On nginx, keep directory listing disabled if files end up inside the uploads folder.
- Başka bir reverse proxy arkasındaysanız gerçek IP'yi `p3dp_client_ip` filtresiyle verin. / Behind a non-Cloudflare proxy, provide the real IP via `p3dp_client_ip`.

Bir güvenlik açığı bulursanız lütfen herkese açık issue yerine GitHub'daki "Report a vulnerability" (Security) sekmesini kullanın. / Please report vulnerabilities privately via GitHub's Security tab.
