<?php
/**
 * Yönetim: ürün tipi, ayarlar, harf STL yükleme ve sipariş detayındaki baskı kutusu.
 */

defined( 'ABSPATH' ) || exit;

class P3DP_Admin {

	public static function init() {
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'product_field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_p3dp_save', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_p3dp_upload', array( __CLASS__, 'upload_stl' ) );
		add_action( 'admin_post_p3dp_product', array( __CLASS__, 'create_product' ) );
		add_action( 'admin_post_p3dp_images', array( __CLASS__, 'product_images' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hide_meta' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( P3DP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/** Para birimi simgesi (WooCommerce ayarından). */
	private static function cur() {
		return html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=personalized-3d-prints' ) ) . '">Ayarlar</a>' );
		return $links;
	}

	/** Ayarlar hiç kaydedilmediyse yöneticiye hatırlatma. */
	public static function setup_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( P3DP_Core::is_configured() || ! current_user_can( 'manage_woocommerce' ) || ( $screen && false !== strpos( (string) $screen->id, 'personalized-3d-prints' ) ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>Kişiye Özel Baskı:</strong> Tasarım ürünleri, fiyatlarınızı ayarlayıp kaydedene kadar satın alınamaz. <a href="' . esc_url( admin_url( 'admin.php?page=personalized-3d-prints' ) ) . '">Ayarlara git</a></p></div>';
	}

	/* ---------- Ürün ---------- */

	public static function product_field() {
		global $product_object;
		echo '<div class="options_group">';
		woocommerce_wp_select(
			array(
				'id'          => '_p3dp_type',
				'label'       => 'Özel baskı tasarımı',
				'value'       => $product_object ? P3DP_Core::product_type( $product_object ) : '',
				'options'     => array( '' => 'Yok (normal ürün)' ) + P3DP_Core::types(),
				'description' => 'Seçilirse ürün sayfasında 3D önizleme ve tasarım alanı açılır, fiyat otomatik hesaplanır.',
				'desc_tip'    => true,
			)
		);
		echo '</div>';
	}

	public static function save_product( $product ) {
		$t = isset( $_POST['_p3dp_type'] ) ? sanitize_key( wp_unslash( $_POST['_p3dp_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$product->update_meta_data( '_p3dp_type', isset( P3DP_Core::types()[ $t ] ) ? $t : '' );
		$product->delete_meta_data( '_p3dp_enabled' );
	}

	/* ---------- Ayarlar sayfası ---------- */

	public static function menu() {
		add_submenu_page( 'woocommerce', 'Kişiye Özel Baskı', 'Kişiye Özel Baskı', 'manage_woocommerce', 'personalized-3d-prints', array( __CLASS__, 'page' ) );
	}

	private static function bands_fields( $type, $bands ) {
		foreach ( array_pad( $bands, 6, array( 'max' => '', 'price' => '' ) ) as $i => $b ) {
			printf(
				'<p><input type="number" step="0.5" name="%1$s[bands][%2$d][max]" value="%3$s" style="width:80px"> cm\'ye kadar <input type="number" step="0.01" min="0" name="%1$s[bands][%2$d][price]" value="%4$s" style="width:90px"> %5$s</p>',
				esc_attr( $type ),
				(int) $i,
				esc_attr( $b['max'] ),
				esc_attr( $b['price'] ),
				esc_html( self::cur() )
			);
		}
	}

	private static function num_row( $type, $key, $label, $val, $step = '0.5', $desc = '' ) {
		printf(
			'<tr><th>%s</th><td><input type="number" step="%s" name="%s[%s]" value="%s">%s</td></tr>',
			esc_html( $label ),
			esc_attr( $step ),
			esc_attr( $type ),
			esc_attr( $key ),
			esc_attr( $val ),
			$desc ? '<p class="description">' . esc_html( $desc ) . '</p>' : ''
		);
	}

	private static function clock_settings( $c, $k = 'clock' ) {
		$row = function ( $key, $label, $step = '0.1', $desc = '' ) use ( $c, $k ) {
			self::num_row( $k, $key, $label, $c[ $key ], $step, $desc );
		};
		$desk = ! empty( $c['desk'] );
		echo '<h2>' . ( $desk ? 'Fotoğraflı Masa Saati' : 'Duvar Saati' ) . '</h2>';
		if ( $desk ) {
			echo '<p class="description">Kasa, mekanizma ve ayak ölçüleri "Saat Öğreten Masa Saati" için de kullanılır.</p>';
		}
		foreach ( P3DP_Clock::check( $c ) as $e ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $e ) . '</p></div>';
		}
		echo '<table class="form-table">';
		$row( 'price', 'Fiyat (' . self::cur() . ')', '0.01' );
		if ( $desk ) {
			$row( 'size', 'Boyut (cm)', '0.5', 'Yuvarlak ve güneşte çap, karede kenar. 15 cm önerilir.' );
		} else {
			$row( 'size', 'Boyut (cm)', '0.5', 'Yuvarlak ve güneşte çap, karede kenar, dikdörtgende uzun kenar. Tabla 27 cm; 25 cm önerilir.' );
			$row( 'rect_short', 'Dikdörtgen kısa kenar (cm)', '0.05', '25 cm uzun kenar için 4:3 oranı 18,75 cm.' );
		}
		$row( 'corner', 'Köşe yuvarlatma (mm)', '0.5' );
		$row( 'waves', 'Güneş: dalga sayısı', '1' );
		$row( 'wave', 'Güneş: dalga derinliği (mm)', '0.5' );
		echo '</table><h3>Kasa ve mekanizma</h3><table class="form-table">';
		$row( 'wall', 'Önden görünen çerçeve (mm)', '0.1' );
		$row( 'ledge', 'Ön yüzün oturduğu basamak (mm)', '0.1' );
		$row( 'lip', 'Cep derinliği (mm)', '0.1' );
		$row( 'clearance', 'Ön yüz boşluğu (mm)', '0.05' );
		$row( 'back', 'Arka duvar (mm)', '0.1' );
		$row( 'depth', 'İç derinlik (mm)', '0.5' );
		$row( 'mech_w', 'Mekanizma genişliği (mm)', '0.5', 'Varsayım: piyasadaki standart kare kuvars mekanizma (56 x 56 x 16 mm, 1 kalem pil). Kumpasla ölçüp girin.' . ( $desk ? ' Bu ölçüler bütün masa saatlerinde kullanılır.' : '' ) );
		$row( 'mech_h', 'Mekanizma yüksekliği (mm)', '0.5' );
		$row( 'mech_d', 'Mekanizma kalınlığı (mm)', '0.5' );
		$row( 'mech_off', 'Mil, gövde merkezinin kaç mm üstünde', '0.5' );
		$row( 'fit', 'Yuva boşluğu (mm, her kenarda)', '0.05', 'Mekanizma arkadaki yuvaya sıkı geçer. 0,3-0,5 mm önerilir; gevşekse azaltın.' );
		$row( 'sleeve', 'Yuva duvarı (mm)', '0.1' );
		$row( 'shaft', 'Mil deliği çapı (mm)', '0.1' );
		if ( $desk ) {
			echo '</table><h3>Arka ayak</h3><table class="form-table">';
			$row( 'tilt', 'Saatin geriye eğimi (derece)', '1' );
			$row( 'leg_angle', 'Ayağın açısı (derece)', '1' );
			$row( 'leg_w', 'Ayak genişliği (mm)', '0.5' );
			$row( 'leg_t', 'Ayak kalınlığı (mm)', '0.1', 'Ayak, yuvanın altındaki kanala arkadan geçer.' );
			$row( 'leg_ins', 'Kanala giren boy (mm)', '0.5' );
			$row( 'leg_gap', 'Arkadan çıkan düz kısım (mm)', '0.5' );
			$row( 'leg_fit', 'Kanal boşluğu (mm)', '0.05' );
		}
		echo '</table><h3>3D boyama (ön yüz)</h3><table class="form-table">';
		$row( 'cell', 'Çözünürlük (mm)', '0.05', '0,3-1 mm arası. 0,4 mm önerilir; küçültmek dosyayı büyütür.' );
		$row( 'layer', 'Katman yüksekliği (mm)', '0.01' );
		$row( 'top', 'En kalın yer (mm)', '0.01' );
		echo '<tr><th>Filamentler (alttan üste)</th><td><table class="widefat" style="max-width:640px"><thead><tr><th>Kafa</th><th>Ad</th><th>Renk</th><th>TD (mm)</th><th>Başlangıç (mm)</th></tr></thead><tbody>';
		foreach ( $c['filaments'] as $i => $f ) {
			printf(
				'<tr><td>%1$d</td><td><input name="%8$s[filaments][%2$d][name]" value="%3$s" style="width:110px"></td><td><input type="color" name="%8$s[filaments][%2$d][hex]" value="%4$s"></td><td><input type="number" step="0.05" name="%8$s[filaments][%2$d][td]" value="%5$s" style="width:80px"></td><td><input type="number" step="0.01" name="%8$s[filaments][%2$d][from]" value="%6$s" style="width:80px"%7$s></td></tr>',
				(int) $i + 1,
				(int) $i,
				esc_attr( $f['name'] ),
				esc_attr( $f['hex'] ),
				esc_attr( $f['td'] ),
				esc_attr( $f['from'] ),
				0 === $i ? ' readonly' : '',
				esc_attr( $k )
			);
		}
		echo '</tbody></table><p class="description">TD: filamentin alttakini tamamen örttüğü kalınlık (HueForge değeri). Başlangıç: o filamente geçilen yükseklik; katman yüksekliğinin katı olmalı. Müşterinin önizlemesi bu değerlerle hesaplanır.</p></td></tr>';
		echo '</table>';
	}

	private static function desk_settings( $s ) {
		$row = function ( $k, $key, $label, $step = '0.1', $desc = '' ) use ( $s ) {
			self::num_row( $k, $key, $label, $s[ $k ][ $key ], $step, $desc );
		};
		echo '<h2>Saat Öğreten Masa Saati</h2><table class="form-table">';
		$row( 'deskdial', 'price', 'Fiyat (' . self::cur() . ')', '0.01' );
		$row( 'deskdial', 'plate', 'Renkli dilim kalınlığı (mm)' );
		$row( 'deskdial', 'raise', 'Rakam kabartması (mm)' );
		$row( 'deskdial', 'max_chars', 'İsim en fazla (karakter)', '1' );
		echo '</table><p class="description">Kadran ölçüsü, kasa, mekanizma ve ayak Fotoğraflı Masa Saati ayarlarından gelir (yuvarlak).</p>';
		echo '<h2>Hayvan Dostu Masa Saati</h2><table class="form-table">';
		$row( 'deskanimal', 'price', 'Fiyat (' . self::cur() . ')', '0.01' );
		$row( 'deskanimal', 'height', 'Figür yüksekliği (mm)', '1' );
		$row( 'deskanimal', 'thick', 'Figür kalınlığı (mm)', '0.5', 'Mekanizma kalınlığı + kadran kalınlığından az olursa mekanizma arkadan taşar.' );
		$row( 'deskanimal', 'relief', 'Detay kabartması (mm)' );
		$row( 'deskanimal', 'max_chars', 'İsim en fazla (karakter)', '1' );
		echo '</table><h2>Logolu Masa Saati</h2><table class="form-table">';
		$row( 'desklogo', 'price', 'Fiyat (' . self::cur() . ')', '0.01' );
		$row( 'desklogo', 'width', 'Gövde genişliği (mm)', '1' );
		$row( 'desklogo', 'height', 'Gövde yüksekliği (mm)', '1' );
		$row( 'desklogo', 'thick', 'Gövde kalınlığı (mm)', '0.5' );
		$row( 'desklogo', 'relief', 'Logo kabartması (mm)' );
		$row( 'desklogo', 'max_chars', 'Yazı en fazla (karakter)', '1' );
		echo '</table><h3>Kadran ve taban (hayvan ve logolu saat)</h3>';
		foreach ( P3DP_Desk::check( $s ) as $e ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $e ) . '</p></div>';
		}
		echo '<p class="description">Mekanizma, Fotoğraflı Masa Saati ayarlarındaki ölçülerle gövdenin arkasındaki yuvaya girer; önde ayrı basılan kadran bir cebe oturur.</p><table class="form-table">';
		$row( 'deskparts', 'dial', 'Kadran çapı (mm)', '0.5' );
		$row( 'deskparts', 'dial_t', 'Kadran kalınlığı (mm)', '0.1' );
		$row( 'deskparts', 'dial_raise', 'Rakam kabartması (mm)', '0.1' );
		$row( 'deskparts', 'dial_fit', 'Kadran cebi boşluğu (mm)', '0.05' );
		$row( 'deskparts', 'wall', 'Yuva önündeki duvar (mm)', '0.1' );
		$row( 'deskparts', 'rib', 'Yuvadaki tutunma çıkıntısı (mm, 0: yok)', '0.05' );
		$row( 'deskparts', 'base_depth', 'Taban derinliği (mm)', '1' );
		$row( 'deskparts', 'base_height', 'Taban yüksekliği (mm)', '0.5' );
		$row( 'deskparts', 'slot', 'Taban yuva derinliği (mm)', '0.5' );
		$row( 'deskparts', 'slot_fit', 'Yuva boşluğu (mm)', '0.05' );
		echo '</table>';
	}

	public static function page() {
		$s   = P3DP_Core::settings();
		$msg = (string) get_transient( 'p3dp_notice_' . get_current_user_id() );
		if ( $msg ) {
			delete_transient( 'p3dp_notice_' . get_current_user_id() );
		}
		$set = P3DP_Core::letter_set();
		?>
		<div class="wrap">
			<h1>Kişiye Özel Baskı</h1>
			<?php if ( $msg ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( $msg ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! P3DP_Core::is_configured() ) : ?>
				<div class="notice notice-warning inline"><p>Aşağıdaki fiyatlar örnektir. Kendi fiyatlarınızı girip <strong>Kaydet</strong>'e basana kadar tasarım ürünleri satın alınamaz.</p></div>
			<?php endif; ?>

			<h2>Ürünler</h2>
			<table class="widefat striped" style="max-width:760px"><tbody>
			<?php foreach ( P3DP_Core::types() as $t => $label ) : ?>
				<?php
				$ids = wc_get_products(
					array(
						'status'     => array( 'publish', 'draft', 'private' ),
						'limit'      => 5,
						'return'     => 'ids',
						'meta_key'   => '_p3dp_type', // phpcs:ignore
						'meta_value' => $t, // phpcs:ignore
					)
				);
				?>
				<tr><th style="width:140px"><?php echo esc_html( $label ); ?></th><td>
				<?php foreach ( $ids as $id ) : ?>
					<a href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank"><?php echo esc_html( get_the_title( $id ) ); ?></a>
					(<?php echo esc_html( get_post_status( $id ) ); ?>, <a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>">düzenle</a>)<br>
				<?php endforeach; ?>
				<?php if ( ! $ids ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<?php wp_nonce_field( 'p3dp_product' ); ?>
						<input type="hidden" name="action" value="p3dp_product">
						<input type="hidden" name="type" value="<?php echo esc_attr( $t ); ?>">
						<button class="button">Ürün oluştur (taslak)</button>
					</form>
				<?php endif; ?>
				</td></tr>
			<?php endforeach; ?>
			</tbody></table>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:10px 0 0">
				<?php wp_nonce_field( 'p3dp_images' ); ?>
				<input type="hidden" name="action" value="p3dp_images">
				<button class="button">Görseli olmayan ürünlere hazır görsel ekle</button>
				<span class="description">Eklentiyle gelen önizleme görsellerini ürün görseli yapar (görseli olan ürünlere dokunmaz).</span>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'p3dp_save' ); ?>
				<input type="hidden" name="action" value="p3dp_save">

				<h2>Harf / İsim</h2>
				<table class="form-table">
					<?php self::num_row( 'text', 'min', 'En küçük harf (cm)', $s['text']['min'] ); ?>
					<?php self::num_row( 'text', 'max', 'En büyük harf (cm)', $s['text']['max'] ); ?>
					<?php self::num_row( 'text', 'step', 'Boyut adımı (cm)', $s['text']['step'], '0.1', '1 ise sadece tam santim seçilir. 0,5 yaparsanız 4,5 cm gibi değerler bir üst fiyat aralığına girer.' ); ?>
					<?php self::num_row( 'text', 'max_chars', 'En fazla karakter', $s['text']['max_chars'], '1' ); ?>
					<tr><th>Harf başı fiyat</th><td><?php self::bands_fields( 'text', $s['text']['bands'] ); ?></td></tr>
				</table>

				<h2>Logo</h2>
				<table class="form-table">
					<?php self::num_row( 'logo', 'min', 'En küçük (cm)', $s['logo']['min'] ); ?>
					<?php self::num_row( 'logo', 'max', 'En büyük (cm)', $s['logo']['max'] ); ?>
					<?php self::num_row( 'logo', 'step', 'Boyut adımı (cm)', $s['logo']['step'], '0.1' ); ?>
					<?php self::num_row( 'logo', 'thickness', 'Kalınlık (mm)', $s['logo']['thickness'], '0.1' ); ?>
					<tr><th>Fiyat (en uzun kenara göre)</th><td><?php self::bands_fields( 'logo', $s['logo']['bands'] ); ?></td></tr>
				</table>

				<h2>Anahtarlık</h2>
				<table class="form-table">
					<?php self::num_row( 'keychain', 'min', 'En küçük (cm)', $s['keychain']['min'] ); ?>
					<?php self::num_row( 'keychain', 'max', 'En büyük (cm)', $s['keychain']['max'] ); ?>
					<?php self::num_row( 'keychain', 'step', 'Boyut adımı (cm)', $s['keychain']['step'], '0.1' ); ?>
					<?php self::num_row( 'keychain', 'plate', 'Taban kalınlığı (mm)', $s['keychain']['plate'], '0.1' ); ?>
					<?php self::num_row( 'keychain', 'relief', 'Kabartma yüksekliği (mm)', $s['keychain']['relief'], '0.1' ); ?>
					<?php self::num_row( 'keychain', 'chain', 'Zincir ücreti (' . self::cur() . ', adet başı)', $s['keychain']['chain'], '0.5', 'Anahtarlık fiyatı = tasarımın fiyatı + zincir. Logodan yapılırsa logo tarifesi (en uzun kenar), yazıdan yapılırsa harf başı en küçük harf fiyatı uygulanır.' ); ?>
				</table>

				<?php self::clock_settings( $s['clock'] ); ?>
				<?php self::clock_settings( $s['deskphoto'], 'deskphoto' ); ?>
				<?php self::desk_settings( $s ); ?>

				<?php
				$diag_remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '-';
				$diag_cf     = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '-';
				?>
				<p class="description" id="p3dp-ipdiag">IP kontrolü (yükleme sınırı için): sunucunun gördüğü <code><?php echo esc_html( $diag_remote ); ?></code> · CF-Connecting-IP <code><?php echo esc_html( $diag_cf ); ?></code> · eklentinin kullandığı <code><?php echo esc_html( P3DP_Uploads::client_ip() ); ?></code></p>
				<p class="description" id="p3dp-storage">Dosya deposu: <?php echo 0 === strpos( P3DP_Uploads::root(), trailingslashit( wp_upload_dir()['basedir'] ) ) ? 'yükleme klasöründe, tahmin edilemeyen adlı klasör' : 'site kökünün dışında (dışarıdan erişilemez)'; ?></p>

				<h2>Renkler ve yükleme</h2>
				<table class="form-table">
					<tr><th>Tasarım kartlarının gösterileceği sayfa</th><td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'cards_page',
								'selected'          => (int) $s['cards_page'],
								'show_option_none'  => '— Yok (kısa kod kullanacağım) —',
								'option_none_value' => '0',
							)
						);
						?>
						<p class="description">Seçilen sayfanın başına yayındaki tasarım ürünlerinin kartları eklenir. İstediğiniz yere <code>[kisiye_ozel_baski]</code> kısa kodunu da koyabilirsiniz.</p>
					</td></tr>
					<tr><th>Bekleyen yüklemeler için disk sınırı (MB)</th><td><input type="number" step="1" min="50" name="quota_mb" value="<?php echo esc_attr( $s['quota_mb'] ); ?>">
						<p class="description">Siparişe dönüşmemiş tasarım dosyalarının toplamı bu sınırı aşarsa yeni yükleme kabul edilmez (disk doldurma saldırısına karşı). Bu dosyalar 3 gün sonra kendiliğinden silinir.</p></td></tr>
					<tr><th>Sipariş dosyalarını sakla (gün)</th><td><input type="number" step="1" min="0" name="order_keep_days" value="<?php echo esc_attr( $s['order_keep_days'] ); ?>">
						<p class="description">0: süresiz. Örneğin 180 girerseniz müşterinin yüklediği logo/fotoğraf ve baskı dosyaları 180 gün sonra silinir (kişisel veri saklama süresi).</p></td></tr>
					<tr><th>Renk paleti</th><td>
						<textarea name="palette" rows="10" cols="40" class="code"><?php echo esc_textarea( implode( "\n", array_map( function ( $p ) { return $p['name'] . ' ' . $p['hex']; }, $s['palette'] ) ) ); ?></textarea>
						<p class="description">Her satıra bir renk: ad ve #RRGGBB kodu. Müşteri ayrıca istediği RGB rengini de seçebilir.</p>
					</td></tr>
					<tr><th>Logo dosyası en fazla (MB)</th><td><input type="number" step="0.5" name="max_upload_mb" value="<?php echo esc_attr( $s['max_upload_mb'] ); ?>"></td></tr>
					<tr><th>Logo en az (piksel)</th><td><input type="number" step="1" name="min_pixels" value="<?php echo esc_attr( $s['min_pixels'] ); ?>"></td></tr>
				</table>
				<?php submit_button( 'Kaydet' ); ?>
			</form>

			<h2>Harf STL dosyaları (<?php echo esc_html( $set['name'] ); ?>)</h2>
			<p>Sipariş detayında harfleri sipariş boyutuna ölçeklenmiş STL olarak indirmek için yükleyin. Dosya adları: a.stl … z.stl ve c_cedilla, g_breve, i_dot, o_umlaut, s_cedilla, u_umlaut (.stl). Eklentinin GitHub sayfasındaki harf ZIP'lerini doğrudan seçebilirsiniz.</p>
			<?php
			$miss = array();
			foreach ( $set['letters'] as $l => $d ) {
				if ( ! P3DP_STL::letter_path( $set['key'], $d['s'] ) ) {
					$miss[] = $l;
				}
			}
			?>
			<p>Yüklü: <strong><?php echo esc_html( count( $set['letters'] ) - count( $miss ) ); ?>/<?php echo esc_html( count( $set['letters'] ) ); ?></strong>
			<?php if ( $miss ) : ?> · Eksik: <?php echo esc_html( implode( ' ', $miss ) ); ?><?php endif; ?></p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'p3dp_upload' ); ?>
				<input type="hidden" name="action" value="p3dp_upload">
				<input type="file" name="stl[]" accept=".stl,.zip" multiple>
				<?php submit_button( 'STL yükle', 'secondary', 'submit', false ); ?>
				<p class="description">Sunucunun yükleme sınırı: <?php echo esc_html( size_format( wp_max_upload_size() ) ); ?> (tek seferde toplam). Sınırı aşarsanız birkaç seferde yükleyin.</p>
			</form>
		</div>
		<?php
	}

	private static function clean_bands( $raw ) {
		$bands = array();
		foreach ( (array) $raw as $b ) {
			if ( '' !== ( $b['max'] ?? '' ) && '' !== ( $b['price'] ?? '' ) ) {
				$bands[] = array(
					'max'   => (float) $b['max'],
					'price' => (float) $b['price'],
				);
			}
		}
		return $bands;
	}

	public static function save_settings() {
		check_admin_referer( 'p3dp_save' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Yetkiniz yok.' );
		}
		$in  = wp_unslash( $_POST ); // Her alan aşağıda tek tek sayıya/renge çevrilir.
		$d   = P3DP_Core::defaults();
		foreach ( array_keys( $d ) as $k ) {
			if ( isset( $in[ $k ] ) && ! is_array( $in[ $k ] ) && ! in_array( $k, array( 'palette', 'max_upload_mb', 'min_pixels', 'quota_mb', 'order_keep_days', 'cards_page' ), true ) ) {
				unset( $in[ $k ] );
			}
		}
		$out = array();
		foreach ( array_keys( P3DP_Core::types() ) as $t ) {
			if ( 'clock' === $t ) {
				$out[ $t ] = P3DP_Clock::normalize( $in['clock'] ?? array(), P3DP_Clock::defaults() );
				continue;
			}
			if ( 'deskphoto' === $t ) {
				$out[ $t ] = P3DP_Clock::normalize( $in['deskphoto'] ?? array(), P3DP_Clock::desk_defaults() );
				continue;
			}
			if ( P3DP_Desk::is_desk( $t ) ) {
				$out[ $t ] = P3DP_Desk::normalize( $t, $in[ $t ] ?? array() );
				continue;
			}
			$out[ $t ] = array();
			foreach ( $d[ $t ] as $k => $v ) {
				if ( 'bands' === $k && 'keychain' === $t ) {
					$out[ $t ]['bands'] = array();
				} elseif ( 'chain' === $k ) {
					$out[ $t ]['chain'] = isset( $in[ $t ]['chain'] ) && '' !== $in[ $t ]['chain'] ? max( 0, (float) $in[ $t ]['chain'] ) : $v;
				} elseif ( 'bands' === $k ) {
					$b                   = self::clean_bands( $in[ $t ]['bands'] ?? array() );
					$out[ $t ]['bands'] = $b ? $b : $v;
				} else {
					$out[ $t ][ $k ] = isset( $in[ $t ][ $k ] ) && '' !== $in[ $t ][ $k ] ? max( 0.1, (float) $in[ $t ][ $k ] ) : $v;
				}
			}
		}
		$pal = array();
		foreach ( array_slice( preg_split( '/\r?\n/', is_string( $in['palette'] ?? '' ) ? (string) ( $in['palette'] ?? '' ) : '' ), 0, 60 ) as $line ) {
			if ( preg_match( '/^\s*(.+?)\s+(#[0-9a-fA-F]{6})\s*$/u', $line, $m ) ) {
				$pal[] = array(
					'name' => sanitize_text_field( $m[1] ),
					'hex'  => strtolower( $m[2] ),
				);
			}
		}
		$out['deskparts']     = P3DP_Desk::normalize( 'deskparts', $in['deskparts'] ?? array() );
		$out['palette']       = $pal ? $pal : $d['palette'];
		$out['max_upload_mb'] = min( 50, max( 0.5, (float) ( $in['max_upload_mb'] ?? $d['max_upload_mb'] ) ) );
		$out['min_pixels']    = max( 50, (int) ( $in['min_pixels'] ?? $d['min_pixels'] ) );
		$out['quota_mb']      = max( 50, (int) ( $in['quota_mb'] ?? $d['quota_mb'] ) );
		$out['order_keep_days'] = max( 0, (int) ( $in['order_keep_days'] ?? 0 ) );
		$page                 = absint( $in['cards_page'] ?? 0 );
		$out['cards_page']    = $page && 'page' === get_post_type( $page ) ? $page : 0;
		$out['configured']    = 1;
		update_option( P3DP_Core::OPTION, $out );
		self::back( 'Ayarlar kaydedildi.' );
	}

	public static function upload_stl() {
		check_admin_referer( 'p3dp_upload' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Yetkiniz yok.' );
		}
		$set   = P3DP_Core::letter_set();
		$slugs = wp_list_pluck( $set['letters'], 's' );
		if ( empty( $_FILES['stl'] ) || ! is_array( $_FILES['stl']['name'] ?? null ) ) {
			self::back( 'Dosya seçilmedi.' );
		}
		$dir   = P3DP_STL::letters_dir( $set['key'] );
		$files = $_FILES['stl']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- adlar aşağıda listeyle eşleştirilir, içerik STL olarak doğrulanır.
		$done  = array();
		$skip  = array();
		$max   = 30 * 1024 * 1024;
		foreach ( $files['name'] as $i => $name ) {
			$name = sanitize_file_name( (string) $name );
			$tmp  = (string) ( $files['tmp_name'][ $i ] ?? '' );
			if ( UPLOAD_ERR_OK !== ( $files['error'][ $i ] ?? -1 ) || ! is_uploaded_file( $tmp ) ) {
				$skip[] = $name;
				continue;
			}
			// ZIP: içindeki a.stl … z.stl ve Türkçe harf dosyaları alınır, gerisi yok sayılır.
			if ( preg_match( '/\.zip$/i', $name ) ) {
				if ( ! class_exists( 'ZipArchive' ) ) {
					$skip[] = $name . ' (sunucuda ZIP desteği yok)';
					continue;
				}
				$zip = new ZipArchive();
				if ( true !== $zip->open( $tmp ) ) {
					$skip[] = $name;
					continue;
				}
				for ( $z = 0; $z < min( $zip->numFiles, 200 ); $z++ ) {
					$st = $zip->statIndex( $z );
					if ( ! $st ) {
						continue;
					}
					$slug = strtolower( preg_replace( '/\.stl$/i', '', basename( (string) $st['name'] ) ) );
					if ( ! in_array( $slug, $slugs, true ) || $st['size'] > $max || $st['size'] < 134 ) {
						continue;
					}
					$data = $zip->getFromIndex( $z );
					$n    = is_string( $data ) && strlen( $data ) >= 84 ? unpack( 'V', substr( $data, 80, 4 ) )[1] : -1;
					if ( 84 + $n * 50 === strlen( (string) $data ) ) {
						file_put_contents( $dir . $slug . '.stl', $data ); // phpcs:ignore
						$done[] = $slug;
					}
				}
				$zip->close();
				continue;
			}
			$slug = strtolower( preg_replace( '/\.stl$/i', '', basename( $name ) ) );
			if ( ! in_array( $slug, $slugs, true ) || filesize( $tmp ) > $max || ! self::looks_like_stl( $tmp ) ) {
				$skip[] = $name;
				continue;
			}
			if ( @move_uploaded_file( $tmp, $dir . $slug . '.stl' ) ) { // phpcs:ignore
				$done[] = $slug;
			} else {
				$skip[] = $name;
			}
		}
		$done = array_unique( $done );
		$msg  = $done ? 'Yüklendi: ' . implode( ' ', $done ) . '.' : 'Hiç dosya yüklenmedi.';
		if ( $skip ) {
			$msg .= ' Atlanan: ' . implode( ', ', $skip ) . ' (dosya adı listedekilerden biri olmalı, binary STL olmalı ya da boyut sınırı aşıldı).';
		}
		self::back( $msg );
	}

	private static function looks_like_stl( $path ) {
		$size = filesize( $path );
		$fh   = fopen( $path, 'rb' ); // phpcs:ignore
		$head = fread( $fh, 84 ); // phpcs:ignore
		fclose( $fh ); // phpcs:ignore
		if ( strlen( $head ) < 84 ) {
			return false;
		}
		$n = unpack( 'V', substr( $head, 80, 4 ) )[1];
		return 84 + $n * 50 === $size;
	}

	public static function create_product() {
		check_admin_referer( 'p3dp_product' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Yetkiniz yok.' );
		}
		$type  = sanitize_key( wp_unslash( $_POST['type'] ?? 'text' ) );
		$names = array(
			'text'     => array( 'Kişiye Özel 3D Harf ve İsim', 'İsmini ya da istediğin yazıyı yaz, harf boyutunu ve rengini seç, 3D önizlemede çevirerek incele.' ),
			'logo'     => array( '3D Logo Baskı', 'Logonu JPG ya da PNG olarak yükle, boyutunu ve renklerini seç, fiyatını anında gör.' ),
			'keychain' => array( 'Kişiye Özel Anahtarlık', 'Logon ya da ismin ile anahtarlık: önizlemede halka ve zinciriyle gör.' ),
			'clock'    => array( 'Fotoğraflı Duvar Saati', 'Fotoğrafını yükle, şeklini ve kasa rengini seç. Kadran, 4 filamentle katman katman "3D boyama" tekniğiyle basılır.' ),
			'deskphoto'  => array( 'Fotoğraflı Masa Saati', 'Fotoğrafını yükle, şeklini ve kasa rengini seç. 15 cm\'lik kadran 4 filamentle "3D boyama" tekniğiyle basılır; arka ayağıyla masada durur.' ),
			'deskdial'   => array( 'Saat Öğreten Masa Saati', 'Renkli dilimli, rakamlı ve dakikalı kadranla çocuğa saati öğret. Renkleri seç, ismini ekle.' ),
			'deskanimal' => array( 'Hayvan Dostu Masa Saati', 'Ayı, kedi, baykuş ya da dinozor: renklerini seç, ismini tabana yazalım. Dekoratiftir, 3 yaş altı için uygun değildir.' ),
			'desklogo'   => array( 'Logolu Masa Saati', 'Logonu yükle, gövde ve taban rengini seç, sloganını ekle. Ofis ve hediye için.' ),
		);
		if ( ! isset( $names[ $type ] ) ) {
			wp_die( 'Geçersiz tip.' );
		}
		$s = P3DP_Core::settings();
		$p = new WC_Product_Simple();
		$p->set_name( $names[ $type ][0] );
		$p->set_status( 'draft' );
		$p->set_regular_price( (string) P3DP_Core::min_price( $s, $type ) );
		$p->set_short_description( $names[ $type ][1] );
		$p->update_meta_data( '_p3dp_type', $type );
		$id = $p->save();
		wp_safe_redirect( get_edit_post_link( $id, 'url' ) );
		exit;
	}

	/** Eklentiyle gelen hazır görselleri, görseli olmayan özel baskı ürünlerine ekler. */
	public static function product_images() {
		check_admin_referer( 'p3dp_images' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Yetkiniz yok.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$done = array();
		foreach ( array_keys( P3DP_Core::types() ) as $t ) {
			$src = P3DP_DIR . 'assets/products/' . $t . '.jpg';
			if ( ! file_exists( $src ) ) {
				continue;
			}
			$ids = wc_get_products(
				array(
					'status'     => array( 'publish', 'draft', 'private' ),
					'limit'      => 5,
					'return'     => 'ids',
					'meta_key'   => '_p3dp_type', // phpcs:ignore
					'meta_value' => $t, // phpcs:ignore
				)
			);
			foreach ( $ids as $pid ) {
				if ( has_post_thumbnail( $pid ) ) {
					continue;
				}
				$tmp = wp_tempnam( $t . '.jpg' );
				copy( $src, $tmp );
				$att = media_handle_sideload(
					array(
						'name'     => 'personalized-3d-prints-' . $t . '.jpg',
						'tmp_name' => $tmp,
					),
					$pid,
					get_the_title( $pid )
				);
				if ( ! is_wp_error( $att ) ) {
					set_post_thumbnail( $pid, $att );
					$done[] = get_the_title( $pid );
				} else {
					@unlink( $tmp ); // phpcs:ignore
				}
			}
		}
		self::back( $done ? 'Görsel eklendi: ' . implode( ', ', $done ) . '.' : 'Görseli olmayan ürün bulunamadı.' );
	}

	/** Mesajı kullanıcıya özel geçici kayda yazıp ayarlar sayfasına döner (adres çubuğuna metin konmaz). */
	private static function back( $msg ) {
		set_transient( 'p3dp_notice_' . get_current_user_id(), (string) $msg, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=personalized-3d-prints' ) );
		exit;
	}

	/* ---------- Sipariş detayı ---------- */

	public static function hide_meta( $keys ) {
		$keys[] = '_p3dp';
		return $keys;
	}

	public static function meta_box( $type = '', $post_or_order = null ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : ( $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : null );
		if ( ! $order ) {
			return;
		}
		$has = false;
		foreach ( $order->get_items() as $item ) {
			$has = $has || (bool) $item->get_meta( '_p3dp' );
		}
		if ( ! $has ) {
			return;
		}
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'p3dp-print', 'Baskı Bilgisi (Kişiye Özel Baskı)', array( __CLASS__, 'render_box' ), $screen, 'normal', 'high' );
	}

	private static function swatch( $hex ) {
		return '<span style="display:inline-block;width:14px;height:14px;border-radius:50%;border:1px solid #bbb;vertical-align:-2px;background:' . esc_attr( $hex ) . '"></span> ' . esc_html( P3DP_Core::color_name( $hex ) . ' ' . strtoupper( $hex ) );
	}

	public static function render_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		foreach ( $order->get_items() as $item_id => $item ) {
			$spec = $item->get_meta( '_p3dp' );
			if ( ! $spec ) {
				continue;
			}
			if ( empty( $spec['type'] ) ) {
				$spec['type']      = 'text';
				$spec['type_name'] = 'Harf / İsim';
				$spec['colors']    = array();
				$spec['upload']    = '';
			}
			$qty = $item->get_quantity();
			echo '<div style="margin-bottom:22px;padding-bottom:16px;border-bottom:1px solid #eee">';
			echo '<p style="margin:4px 0"><span style="background:#2271b1;color:#fff;border-radius:4px;padding:2px 8px">' . esc_html( $spec['type_name'] ) . '</span>';
			if ( $qty > 1 ) {
				echo ' <strong>Adet: ' . esc_html( $qty ) . '</strong>';
			}
			echo '</p>';
			echo '<div style="display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap;margin:10px 0">' . P3DP_STL::inline_preview( $spec ) . '<div>'; // phpcs:ignore

			if ( P3DP_Desk::is_desk( $spec['type'] ) ) {
				$meta = P3DP_Uploads::meta( $spec['upload'] );
				foreach ( P3DP_Desk::visible_meta( $spec ) as $k => $v ) {
					if ( 'Ürün' !== $k ) {
						echo '<p style="margin:0 0 4px">' . esc_html( $k ) . ': <strong>' . esc_html( $v ) . '</strong></p>';
					}
				}
				echo '<p>';
				$roles = P3DP_Desk::color_roles( $spec['type'] );
				foreach ( $spec['colors'] as $i => $c ) {
					echo esc_html( $roles[ $i ] ?? '' ) . ': ' . self::swatch( $c ) . '<br>'; // phpcs:ignore
				}
				echo '</p></div></div><p>';
				echo '<a class="button button-primary" href="' . esc_url( P3DP_STL::url( $item_id, 'zip' ) ) . '">Hepsini ZIP indir</a> ';
				foreach ( P3DP_STL::clock_parts( $spec ) as $part => $label ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'clock:' . $part ) ) . '">' . esc_html( ucfirst( $label ) ) . ' STL</a> ';
				}
				foreach ( (array) ( $meta['parts'] ?? array() ) as $part ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'design:' . $part ) ) . '">' . esc_html( $part ) . '</a> ';
				}
				if ( ! empty( $meta['logo'] ) ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'design:' . $meta['logo'] ) ) . '">Orijinal logo</a>';
				}
				echo '</p><p class="description">ZIP içinde baskı ve montaj notu var.</p></div>';
				continue;
			}
			if ( P3DP_Core::is_photo( $spec['type'] ) ) {
				$c    = P3DP_Clock::normalize( $spec['clock'] ?? array() );
				$meta = P3DP_Uploads::meta( $spec['upload'] );
				echo '<p style="font-size:18px;margin:0 0 6px"><strong>' . esc_html( $spec['shape_name'] ) . '</strong> · ' . esc_html( P3DP_Cart::num( $spec['dims_mm'][0] ) . ' × ' . P3DP_Cart::num( $spec['dims_mm'][1] ) . ' × ' . P3DP_Cart::num( $spec['dims_mm'][2] ) ) . ' mm</p>';
				echo '<p>Kasa: ' . self::swatch( $spec['case_color'] ) . '<br>Akrep ve yelkovan: <strong>' . esc_html( $spec['hand_name'] ) . '</strong></p>'; // phpcs:ignore
				echo '<p><strong>Ön yüz filamentleri</strong> (katman ' . esc_html( P3DP_Cart::num( $c['layer'] ) ) . ' mm, dolgu %100):<br>';
				foreach ( $c['filaments'] as $i => $f ) {
					echo 'Kafa ' . ( (int) $i + 1 ) . ': ' . self::swatch( $f['hex'] ) . ' ' . esc_html( $f['name'] ) . ' · ' . ( $i ? esc_html( P3DP_Cart::num( $f['from'] ) ) . ' mm\'den sonra' : 'başlangıç' ) . '<br>'; // phpcs:ignore
				}
				echo '</p></div></div><p>';
				echo '<a class="button button-primary" href="' . esc_url( P3DP_STL::url( $item_id, 'zip' ) ) . '">Hepsini ZIP indir</a> ';
				echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'clock:face' ) ) . '">Ön yüz STL</a> ';
				echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'clock:case' ) ) . '">Kasa STL</a> ';
				if ( ! empty( $c['leg'] ) ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'clock:leg' ) ) . '">Ayak STL</a> ';
				}
				if ( ! empty( $meta['photo'] ) ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'design:' . $meta['photo'] ) ) . '">Orijinal fotoğraf</a>';
				}
				echo '</p><p class="description">ZIP içinde baskı notu (filament geçiş yükseklikleri) var. Ön yüz STL\'si büyük (~50-70 MB); ZIP sıkıştırılmış hali ~8 MB.</p>';
				echo '</div>';
				continue;
			}
			if ( 'text' === $spec['type'] ) {
				echo '<p style="font-size:22px;letter-spacing:3px;margin:0 0 6px"><strong>' . esc_html( $spec['text'] ) . '</strong></p>';
				echo '<p>Boyut: <strong>' . esc_html( P3DP_Cart::num( $spec['size_cm'] ) ) . ' cm</strong> · Slicer ölçeği: <strong>' . esc_html( P3DP_Cart::num( $spec['scale_pct'] ) ) . ' %</strong> · Harf sayısı: <strong>' . esc_html( $spec['letter_count'] * $qty ) . '</strong></p>';
				echo '</div></div>';
				echo '<table class="widefat striped" style="max-width:860px"><thead><tr><th>Harf</th><th>Adet</th><th>Renk</th><th>Genişlik</th><th>Yükseklik</th><th>Kalınlık</th><th>STL</th></tr></thead><tbody>';
				$all = true;
				foreach ( $spec['rows'] as $row ) {
					$slug = $row['slug'] ?? strtolower( $row['letter'] );
					$has  = (bool) P3DP_STL::letter_path( $spec['set'], $slug );
					$all  = $all && $has;
					echo '<tr><td><strong>' . esc_html( $row['letter'] ) . '</strong></td><td>' . esc_html( $row['count'] * $qty ) . '</td><td>' . ( ! empty( $row['color'] ) ? self::swatch( $row['color'] ) : '-' ) . '</td>'; // phpcs:ignore
					echo '<td>' . esc_html( P3DP_Cart::num( $row['w_mm'] ) ) . ' mm</td><td>' . esc_html( P3DP_Cart::num( $row['h_mm'] ) ) . ' mm</td><td>' . esc_html( P3DP_Cart::num( $row['d_mm'] ) ) . ' mm</td>';
					echo '<td>' . ( $has ? '<a href="' . esc_url( P3DP_STL::url( $item_id, 'letter:' . $slug ) ) . '">Ölçekli STL</a>' : '<span style="color:#999">yüklenmemiş</span>' ) . '</td></tr>';
				}
				echo '</tbody></table>';
				echo '<p><a class="button button-primary" href="' . esc_url( P3DP_STL::url( $item_id, 'zip' ) ) . '">Hepsini ZIP indir</a>';
				if ( ! $all ) {
					echo ' <em>Bazı harflerin STL dosyası yüklenmemiş: <a href="' . esc_url( admin_url( 'admin.php?page=personalized-3d-prints' ) ) . '">Kişiye Özel Baskı</a> sayfasından yükleyin.</em>';
				}
				echo '</p>';
			} else {
				$meta = P3DP_Uploads::meta( $spec['upload'] );
				if ( 'text' === $spec['source'] ) {
					echo '<p style="font-size:20px;margin:0 0 6px"><strong>' . esc_html( $spec['text'] ) . '</strong></p>';
				}
				echo '<p>Boyut: <strong>' . esc_html( P3DP_Cart::num( $spec['size_cm'] ) ) . ' cm</strong>';
				if ( $spec['dims_mm'] ) {
					echo ' (' . esc_html( P3DP_Cart::num( $spec['dims_mm'][0] ) ) . ' × ' . esc_html( P3DP_Cart::num( $spec['dims_mm'][1] ) ) . ' mm, kalınlık ' . esc_html( P3DP_Cart::num( $spec['thickness'] ) ) . ' mm)';
				}
				echo '</p><p>Renkler:<br>';
				foreach ( $spec['colors'] as $i => $c ) {
					echo ( count( $spec['colors'] ) > 1 ? 'Renk ' . ( (int) $i + 1 ) . ': ' : '' ) . self::swatch( $c ) . '<br>'; // phpcs:ignore
				}
				if ( $spec['plate_color'] ) {
					echo 'Taban: ' . self::swatch( $spec['plate_color'] ) . '<br>'; // phpcs:ignore
				}
				echo '</p></div></div><p>';
				if ( ! empty( $meta['logo'] ) ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'design:' . $meta['logo'] ) ) . '">Orijinal logo (' . esc_html( $meta['logo_name'] ?? '' ) . ')</a> ';
				}
				foreach ( (array) ( $meta['parts'] ?? array() ) as $part ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'design:' . $part ) ) . '">' . esc_html( $part ) . '</a> ';
				}
				echo '<a class="button button-primary" href="' . esc_url( P3DP_STL::url( $item_id, 'zip' ) ) . '">Hepsini ZIP indir</a></p>';
				echo '<p class="description">STL parçaları müşterinin ekranda gördüğü tasarımdan, gerçek ölçüsünde (mm) üretildi. Her renk ayrı parça; çok renkli baskıda aynı konumda birleştirin. Logo dönüşümünü baskıdan önce kontrol edin.</p>';
			}
			echo '</div>';
		}
	}
}
