<?php
/**
 * Ürün sayfası: solda 3D önizleme, sağda tasarım alanları.
 */

defined( 'ABSPATH' ) || exit;

class P3DP_Frontend {

	public static function init() {
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'render_fields' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp', array( __CLASS__, 'swap_gallery' ) );
		add_filter( 'render_block', array( __CLASS__, 'swap_gallery_block' ), 20, 2 );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 20, 2 );
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'purchasable' ), 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_url', array( __CLASS__, 'loop_url' ), 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( __CLASS__, 'loop_text' ), 20, 2 );
		add_filter( 'woocommerce_product_supports', array( __CLASS__, 'no_ajax_add' ), 20, 3 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_shortcode( 'kisiye_ozel_baski', array( __CLASS__, 'cards' ) );
		add_filter( 'the_content', array( __CLASS__, 'page_cards' ), 20 );
	}

	public static function current_type() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return '';
		}
		return P3DP_Core::product_type( get_queried_object_id() );
	}

	/** Ayarlarda seçilen sayfanın başına tasarım kartlarını ekler (isteğe bağlı; kısa kod da kullanılabilir). */
	public static function page_cards( $content ) {
		$page = (int) ( P3DP_Core::settings()['cards_page'] ?? 0 );
		if ( ! $page || ! is_page( $page ) || ! in_the_loop() || ! is_main_query() || false !== strpos( $content, 'p3dp-cards' ) ) {
			return $content;
		}
		return self::cards() . $content;
	}

	/** [kisiye_ozel_baski] : yayındaki tasarım ürünlerine kartlar. */
	public static function cards() {
		$s     = P3DP_Core::settings();
		$info  = array(
			'text'     => array( 'Harf ve İsim', sprintf( 'İstediğin yazıyı %s-%s cm harflerle, istediğin renkte basalım.', P3DP_Cart::num( $s['text']['min'] ), P3DP_Cart::num( $s['text']['max'] ) ), 'Harf başı ' ),
			'logo'     => array( '3D Logo', 'Logonu JPG ya da PNG olarak yükle, 3D kabartmaya çevirelim.', '' ),
			'keychain' => array( 'Anahtarlık', 'Logon ya da ismin ile, halka ve zinciriyle anahtarlık.', '' ),
			'clock'    => array( 'Fotoğraflı Duvar Saati', 'Fotoğrafını yükle, 3D boyama tekniğiyle kadranı basalım.', '' ),
			'deskphoto'  => array( 'Fotoğraflı Masa Saati', 'Fotoğrafın 15 cm\'lik kadranda, arka ayağıyla masanda.', '' ),
			'deskdial'   => array( 'Saat Öğreten Masa Saati', 'Renkli dilimler, rakamlar ve dakikalarla saati öğreten kadran.', '' ),
			'deskanimal' => array( 'Hayvan Dostu Masa Saati', 'Ayı, kedi, baykuş ya da dinozor; renkleri ve ismi senden.', '' ),
			'desklogo'   => array( 'Logolu Masa Saati', 'Logonla ofis ve hediye saati.', '' ),
		);
		$items = '';
		foreach ( $info as $t => $i ) {
			$ids = wc_get_products(
				array(
					'status'     => 'publish',
					'limit'      => 1,
					'return'     => 'ids',
					'meta_key'   => '_p3dp_type', // phpcs:ignore
					'meta_value' => $t, // phpcs:ignore
				)
			);
			if ( ! $ids ) {
				continue;
			}
			$items .= '<a class="p3dp-card" href="' . esc_url( get_permalink( $ids[0] ) ) . '"><strong>' . esc_html( $i[0] ) . '</strong><span>' . esc_html( $i[1] ) . '</span><em>' . esc_html( $i[2] ) . wp_strip_all_tags( wc_price( P3DP_Core::min_price( $s, $t ) ) ) . ( P3DP_Core::is_fixed( $t ) ? '' : '\'den başlayan fiyatlarla' ) . '</em><b>Tasarla</b></a>';
		}
		if ( ! $items ) {
			return '';
		}
		return '<style>.p3dp-cards{max-width:1040px;margin:32px auto;padding:0 16px}.p3dp-cards h2{margin:0 0 6px}.p3dp-cards>p{margin:0 0 18px}.p3dp-cards__grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.p3dp-card{display:flex;flex-direction:column;gap:8px;padding:20px;border:1px solid #ddd;border-radius:14px;text-decoration:none!important;color:inherit!important;background:#f4f4f4}.p3dp-card strong{font-size:22px}.p3dp-card em{font-style:normal;font-weight:600}.p3dp-card b{margin-top:auto;align-self:flex-start;background:#0d0d0d;color:#fff;padding:9px 18px;font-weight:600}.p3dp-card:hover{border-color:#0d0d0d}</style>'
			. '<section class="p3dp-cards"><h2>Kendin tasarla, fiyatını anında gör</h2><p>İsmini, logonu ya da anahtarlığını 3D önizlemede çevirerek incele; boyutunu ve rengini seç, fiyatı anında gör.</p><div class="p3dp-cards__grid">' . $items . '</div></section>';
	}

	public static function body_class( $c ) {
		if ( self::current_type() ) {
			$c[] = 'p3dp-product';
		}
		return $c;
	}

	public static function stage_html() {
		return '<div class="woocommerce-product-gallery p3dp-stage-wrap"><div data-p3dp-stage></div></div>';
	}

	// Klasik temalar: ürün görselleri yerine 3D sahne.
	public static function swap_gallery() {
		if ( self::current_type() && ! wp_is_block_theme() ) {
			remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20 );
			add_action(
				'woocommerce_before_single_product_summary',
				function () {
					echo self::stage_html(); // phpcs:ignore
				},
				20
			);
		}
	}

	// Blok temalar (ör. Twenty Twenty-Five): ürün galerisi bloğu yerine 3D sahne.
	public static function swap_gallery_block( $html, $block ) {
		static $done = false;
		$names = array( 'woocommerce/product-image-gallery', 'woocommerce/product-gallery' );
		if ( ! $done && in_array( $block['blockName'], $names, true ) && self::current_type() ) {
			$done = true;
			return self::stage_html();
		}
		return $html;
	}

	public static function enqueue() {
		$type = self::current_type();
		if ( ! $type ) {
			return;
		}
		wp_enqueue_style( 'p3dp', P3DP_URL . 'assets/css/personalized-3d-prints.css', array(), P3DP_VERSION );
		$js = P3DP_Core::is_photo( $type ) ? 'clock.js' : ( P3DP_Desk::is_desk( $type ) ? 'desk.js' : 'designer.js' );
		wp_enqueue_script( 'p3dp', P3DP_URL . 'assets/js/' . $js, array(), P3DP_VERSION, true );

		$s   = P3DP_Core::settings();
		$set = P3DP_Core::letter_set();
		$num = function ( $a ) {
			foreach ( $a as $k => $v ) {
				if ( is_numeric( $v ) ) {
					$a[ $k ] = (float) $v;
				}
			}
			return $a;
		};
		$cfg = array(
			'type'        => $type,
			'currency'    => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'maxUploadMb' => (float) $s['max_upload_mb'],
			'minPixels'   => (int) $s['min_pixels'],
			'palette'     => array_values( $s['palette'] ),
			'text'        => $num( $s['text'] ) + array(
				'defaultColor' => '#f72585',
				'maxChars'     => (int) $s['text']['max_chars'],
				'set'          => array(
					'name'      => $set['name'],
					'refHeight' => $set['ref_height'],
					'meshBase'  => P3DP_URL . 'assets/letters3d/' . $set['key'] . '/',
					'letters'   => $set['letters'],
				),
			),
			'logo'        => $num( $s['logo'] ) + array( 'cells' => 240 ),
			'keychain'    => $num( $s['keychain'] ) + array(
				'cells'        => 220,
				'defaultColor' => '#1c1c1c',
			),
		);
		if ( P3DP_Core::is_photo( $type ) || 'deskdial' === $type ) {
			$c      = $s[ 'deskdial' === $type ? 'deskphoto' : $type ];
			$shapes = array();
			foreach ( P3DP_Clock::shapes( $c ) as $k => $name ) {
				$shapes[ $k ] = array(
					'name' => $name,
					'half' => P3DP_Clock::outer_half( $c, $k ),
					'grid' => P3DP_Clock::face_grid( $c, $k ),
					'dims' => P3DP_Clock::dims( $c, $k ),
				);
			}
			$cfg['clock'] = $c + array(
				'shapes'      => $shapes,
				'hands'       => P3DP_Clock::hands(),
				'lut'         => P3DP_Clock::lut( $c ),
				'faceInset'   => P3DP_Clock::face_inset( $c ),
				'defaultCase' => '#1e2a5a',
			);
		}
		if ( P3DP_Desk::is_desk( $type ) ) {
			$cfg['desk']      = $num( $s[ $type ] );
			$cfg['deskparts'] = $num( P3DP_Desk::mech( $s ) );
		}
		$cfg['fonts']    = P3DP_Core::fonts();
		$cfg['fontBase'] = P3DP_URL . 'assets/fonts/';
		wp_add_inline_script( 'p3dp', 'window.P3DP = ' . wp_json_encode( $cfg ) . ';', 'before' );
		// Kendi ürün şablonunu kullanan temalar WooCommerce galerisini çağırmayabilir:
		// 3D sahneyi bulunan ilk ürün görseli alanına yerleştir. Seçici filtreyle değiştirilebilir.
		$selector = (string) apply_filters( 'p3dp_gallery_selector', '.woocommerce-product-gallery, .product .images' );
		wp_add_inline_script(
			'p3dp',
			'(function(){if(document.querySelector("[data-p3dp-stage]"))return;var t=document.querySelector(' . wp_json_encode( $selector ) . ');if(!t)return;var w=document.createElement("div");w.innerHTML=' . wp_json_encode( self::stage_html() ) . ';t.innerHTML="";t.appendChild(w.firstChild);})();',
			'before'
		);
		wp_add_inline_style( 'p3dp', '.p3dp label,.p3dp__check{color:inherit !important}' );
	}

	/** Diğer tasarım ürünlerine geçiş sekmeleri. */
	private static function tabs( $current ) {
		$links = array();
		foreach ( P3DP_Core::types() as $t => $label ) {
			$ids = wc_get_products(
				array(
					'status'     => 'publish',
					'limit'      => 1,
					'return'     => 'ids',
					'meta_key'   => '_p3dp_type', // phpcs:ignore
					'meta_value' => $t, // phpcs:ignore
				)
			);
			if ( $t === $current || $ids ) {
				$links[ $t ] = array( $label, $t === $current ? '' : get_permalink( $ids[0] ) );
			}
		}
		if ( count( $links ) < 2 ) {
			return '';
		}
		$h = '<nav class="p3dp-tabs">';
		foreach ( $links as $t => $l ) {
			$h .= $l[1] ? '<a href="' . esc_url( $l[1] ) . '">' . esc_html( $l[0] ) . '</a>' : '<span class="is-active">' . esc_html( $l[0] ) . '</span>';
		}
		return $h . '</nav>';
	}

	private static function size_field( $t, $label, $def ) {
		?>
		<div class="p3dp__field">
			<label for="p3dp_size"><?php echo esc_html( $label ); ?>: <strong><span data-p3dp-size-label><?php echo esc_html( $def ); ?></span> cm</strong></label>
			<div class="p3dp__size">
				<input type="range" id="p3dp_size_range" min="<?php echo esc_attr( $t['min'] ); ?>" max="<?php echo esc_attr( $t['max'] ); ?>" step="<?php echo esc_attr( $t['step'] ); ?>" value="<?php echo esc_attr( $def ); ?>">
				<input type="number" id="p3dp_size" name="p3dp_size" min="<?php echo esc_attr( $t['min'] ); ?>" max="<?php echo esc_attr( $t['max'] ); ?>" step="<?php echo esc_attr( $t['step'] ); ?>" value="<?php echo esc_attr( $def ); ?>">
				<span>cm</span>
			</div>
		</div>
		<?php
	}

	/** Yazı tipi seçimi (düğmeleri JS doldurur). */
	private static function font_field( $class = 'p3dp__text-field' ) {
		?>
		<div class="p3dp__field <?php echo esc_attr( $class ); ?>">
			<label>Yazı tipi</label>
			<input type="hidden" name="p3dp_font" value="nunito">
			<div data-p3dp-fonts></div>
		</div>
		<?php
	}

	private static function file_field( $s ) {
		?>
		<div class="p3dp__field p3dp__logo-field">
			<label for="p3dp_file">Logonuz (JPG veya PNG)</label>
			<input type="file" id="p3dp_file" accept="image/png,image/jpeg">
			<small class="p3dp__hint" data-p3dp-file-info>En fazla <?php echo esc_html( $s['max_upload_mb'] ); ?> MB. Saydam arka planlı PNG ya da düz arka planlı, net bir logo en iyi sonucu verir.</small>
		</div>
		<?php
	}

	public static function render_fields() {
		global $product;
		$type = P3DP_Core::product_type( $product );
		if ( ! $type ) {
			return;
		}
		$s = P3DP_Core::settings();
		$t = $s[ $type ];
		echo self::tabs( $type ); // phpcs:ignore
		if ( P3DP_Core::is_photo( $type ) ) {
			self::render_clock( $s, $type );
			return;
		}
		if ( P3DP_Desk::is_desk( $type ) ) {
			self::render_desk( $s, $type );
			return;
		}
		?>
		<div class="p3dp" data-p3dp data-type="<?php echo esc_attr( $type ); ?>">
			<input type="hidden" name="p3dp_colors" value="">
			<input type="hidden" name="p3dp_upload" value="">
			<input type="hidden" name="p3dp_dims" value="">

			<?php if ( 'text' === $type ) : ?>
				<div class="p3dp__field">
					<label for="p3dp_text">Basılacak yazı</label>
					<input type="text" id="p3dp_text" name="p3dp_text" maxlength="<?php echo esc_attr( $t['max_chars'] ); ?>" placeholder="Örn. Elif Can" autocomplete="off" required>
					<small class="p3dp__hint">Türk alfabesinin bütün harfleri (Ç Ğ İ Ö Ş Ü dahil). Boşluklar ücretsizdir.</small>
				</div>
				<?php self::size_field( $t, 'Harf yüksekliği', min( max( 5, $t['min'] ), $t['max'] ) ); ?>
				<div class="p3dp__field">
					<label>Renk</label>
					<label class="p3dp__check"><input type="checkbox" id="p3dp_per_letter"> Harfleri ayrı ayrı renklendir</label>
					<div data-p3dp-colors></div>
				</div>
			<?php elseif ( 'logo' === $type ) : ?>
				<?php self::file_field( $s ); ?>
				<?php self::size_field( $t, 'Logo boyutu (en uzun kenar)', min( max( 10, $t['min'] ), $t['max'] ) ); ?>
				<div class="p3dp__field">
					<label for="p3dp_ncolors">Renk sayısı</label>
					<select id="p3dp_ncolors" name="p3dp_ncolors">
						<option value="1">Tek renk</option>
						<option value="2" selected>2 renk</option>
						<option value="3">3 renk</option>
						<option value="4">4 renk</option>
					</select>
					<small class="p3dp__hint">Logonuzdaki renkleri otomatik buluruz. Her rengi aşağıdan değiştirebilirsiniz.</small>
					<div data-p3dp-colors></div>
				</div>
			<?php else : ?>
				<input type="hidden" name="p3dp_plate_color" value="">
				<div class="p3dp__field p3dp__source">
					<label>Anahtarlığın üzerinde</label>
					<label class="p3dp__check"><input type="radio" name="p3dp_source" value="logo" checked> Logo</label>
					<label class="p3dp__check"><input type="radio" name="p3dp_source" value="text"> Yazı / isim</label>
				</div>
				<?php self::file_field( $s ); ?>
				<div class="p3dp__field p3dp__text-field">
					<label for="p3dp_text">Yazı</label>
					<input type="text" id="p3dp_text" name="p3dp_text" maxlength="20" placeholder="Örn. Ayşe" autocomplete="off">
				</div>
				<?php self::font_field(); ?>
				<div class="p3dp__field p3dp__text-field">
					<label>Yön</label>
					<label class="p3dp__check"><input type="radio" name="p3dp_orient" value="dikey" checked> Dikey (halka üstte, yazı yukarıdan aşağı)</label>
					<label class="p3dp__check"><input type="radio" name="p3dp_orient" value="yatay"> Yatay</label>
				</div>
				<div class="p3dp__field p3dp__logo-field">
					<label for="p3dp_ncolors">Logo renk sayısı</label>
					<select id="p3dp_ncolors" name="p3dp_ncolors">
						<option value="1">Tek renk</option>
						<option value="2" selected>2 renk</option>
						<option value="3">3 renk</option>
					</select>
				</div>
				<?php self::size_field( $t, 'Anahtarlık boyu (en uzun kenar)', min( max( 5, $t['min'] ), $t['max'] ) ); ?>
				<div class="p3dp__field">
					<label>Kabartma rengi</label>
					<div data-p3dp-colors></div>
				</div>
				<div class="p3dp__field">
					<label>Taban rengi</label>
					<div data-p3dp-plate-color></div>
				</div>
			<?php endif; ?>

			<div class="p3dp__error" data-p3dp-error hidden></div>

			<table class="p3dp__summary">
				<?php if ( 'text' === $type ) : ?>
					<tr><th>Harf sayısı</th><td data-p3dp-count>0</td></tr>
					<tr><th>Harf başı fiyat</th><td data-p3dp-unit>-</td></tr>
				<?php else : ?>
					<tr><th>Boyuta göre fiyat</th><td data-p3dp-unit>-</td></tr>
				<?php endif; ?>
				<tr><th>Ölçü</th><td data-p3dp-dims>-</td></tr>
				<tr class="p3dp__total"><th>Toplam</th><td data-p3dp-total>-</td></tr>
			</table>
		</div>
		<?php
	}

	private static function render_desk( $s, $type ) {
		$t = $s[ $type ];
		?>
		<div class="p3dp p3dp--desk" data-p3dp data-type="<?php echo esc_attr( $type ); ?>">
			<input type="hidden" name="p3dp_upload" value="">
			<input type="hidden" name="p3dp_colors" value="">
			<?php if ( 'deskanimal' === $type ) : ?>
				<input type="hidden" name="p3dp_animal" value="bear">
				<div class="p3dp__field">
					<label>1. Hayvan</label>
					<div class="p3dp-shapes">
						<?php foreach ( P3DP_Desk::animals() as $k => $name ) : ?>
							<button type="button" class="p3dp-shape<?php echo 'bear' === $k ? ' is-active' : ''; ?>" data-p3dp-animal="<?php echo esc_attr( $k ); ?>"><span><?php echo esc_html( $name ); ?></span></button>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
			<?php if ( 'desklogo' === $type ) : ?>
				<?php self::file_field( $s ); ?>
				<div class="p3dp__field">
					<label for="p3dp_ncolors">Logo renk sayısı</label>
					<select id="p3dp_ncolors">
						<option value="1">Tek renk</option>
						<option value="2" selected>2 renk</option>
						<option value="3">3 renk</option>
					</select>
				</div>
			<?php endif; ?>
			<div class="p3dp__field">
				<label for="p3dp_text"><?php echo 'desklogo' === $type ? 'Slogan ya da firma adı (isteğe bağlı)' : 'İsim (isteğe bağlı)'; ?></label>
				<input type="text" id="p3dp_text" name="p3dp_text" maxlength="<?php echo esc_attr( (int) $t['max_chars'] ); ?>" placeholder="<?php echo 'desklogo' === $type ? 'Örn. Atölye 3D' : 'Örn. Elif'; ?>" autocomplete="off">
				<small class="p3dp__hint">En fazla <?php echo esc_html( (int) $t['max_chars'] ); ?> karakter.<?php echo 'deskanimal' === $type ? ' İsim tabanın önüne yazılır.' : ( 'deskdial' === $type ? ' İsim kadranın alt yarısına yazılır.' : ' Gövdenin altına yazılır.' ); ?></small>
			</div>
			<?php self::font_field( '' ); ?>
			<div class="p3dp__field">
				<label>Renkler</label>
				<div data-p3dp-colors></div>
				<small class="p3dp__hint">
					<?php
					if ( 'deskdial' === $type ) {
						echo 'Tek kalem pilli sessiz mekanizma (pil dahil değil). Saat arka ayağıyla masada durur.';
					} elseif ( 'deskanimal' === $type ) {
						echo 'Tek kalem pilli sessiz mekanizma (pil dahil değil), akrep ve yelkovanıyla. Dekoratif üründür, oyuncak değildir; 3 yaş altı çocuklar için uygun değildir.';
					} else {
						echo 'Tek kalem pilli sessiz mekanizma (pil dahil değil), akrep ve yelkovanıyla. Gövde, tabandaki yuvaya oturur.';
					}
					?>
				</small>
			</div>
			<div class="p3dp__error" data-p3dp-error hidden></div>
			<table class="p3dp__summary">
				<tr><th>Ölçü</th><td data-p3dp-dims>-</td></tr>
				<tr class="p3dp__total"><th>Toplam</th><td data-p3dp-total><?php echo wp_kses_post( wc_price( $t['price'] ) ); ?></td></tr>
			</table>
		</div>
		<?php
	}

	private static function render_clock( $s, $type = 'clock' ) {
		$c     = $s[ $type ];
		$desk  = 'deskphoto' === $type;
		$icons = array(
			'round'  => '<circle cx="20" cy="20" r="16"/>',
			'sun'    => '<path d="' . esc_attr( self::sun_path() ) . '"/>',
			'square' => '<rect x="4" y="4" width="32" height="32" rx="3"/>',
			'rect'   => '<rect x="3" y="8" width="34" height="24" rx="3"/>',
			'rectv'  => '<rect x="8" y="3" width="24" height="34" rx="3"/>',
		);
		?>
		<div class="p3dp p3dp--clock" data-p3dp data-type="<?php echo esc_attr( $type ); ?>">
			<input type="hidden" name="p3dp_upload" value="">
			<input type="hidden" name="p3dp_shape" value="round">
			<input type="hidden" name="p3dp_case_color" value="">
			<input type="hidden" name="p3dp_hand_color" value="">

			<div class="p3dp__field">
				<label>1. Şekil</label>
				<div class="p3dp-shapes">
					<?php foreach ( P3DP_Clock::shapes( $c ) as $k => $name ) : ?>
						<button type="button" class="p3dp-shape<?php echo 'round' === $k ? ' is-active' : ''; ?>" data-p3dp-shape="<?php echo esc_attr( $k ); ?>" title="<?php echo esc_attr( $name ); ?>">
							<svg viewBox="0 0 40 40" aria-hidden="true"><?php echo $icons[ $k ]; // phpcs:ignore ?></svg>
							<span><?php echo esc_html( $name ); ?></span>
						</button>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="p3dp__field">
				<label for="p3dp_file">2. Fotoğraf (JPG veya PNG)</label>
				<input type="file" id="p3dp_file" accept="image/png,image/jpeg">
				<small class="p3dp__hint" data-p3dp-file-info>Net, iyi ışıklı bir fotoğraf seçin. Kadran siyah-beyaz tonlarda, 4 filamentle katman katman "3D boyama" olarak basılır.</small>
			</div>

			<div class="p3dp__field p3dp-clock-edit" data-p3dp-edit hidden>
				<label>3. Fotoğrafı kadrana yerleştir</label>
				<div class="p3dp-editor"><canvas data-p3dp-editor></canvas></div>
				<small class="p3dp__hint">Fotoğrafı sürükleyerek kaydırın; tekerlek ya da iki parmakla büyütün. Kesikli çizginin içi basılır.</small>
				<div class="p3dp-sliders">
					<label>Yakınlaştır <input type="range" data-p3dp-zoom min="0.2" max="4" step="0.01" value="1"></label>
					<label>Döndür <input type="range" data-p3dp-rotate min="-180" max="180" step="1" value="0"></label>
					<label>Parlaklık <input type="range" data-p3dp-bright min="-80" max="80" step="1" value="0"></label>
					<label>Kontrast <input type="range" data-p3dp-contrast min="0.5" max="2" step="0.01" value="1"></label>
				</div>
				<div class="p3dp-editor__buttons">
					<button type="button" class="button" data-p3dp-fit>Kadrana sığdır</button>
					<button type="button" class="button" data-p3dp-rot90>90° çevir</button>
					<label class="p3dp__check"><input type="checkbox" data-p3dp-ticks checked> Saat çizgileri</label>
				</div>
			</div>

			<div class="p3dp__field">
				<label>4. Kasa rengi (<?php echo $desk ? 'kenar, arka ve ayak' : 'kenar ve arka'; ?>)</label>
				<div data-p3dp-case-color></div>
			</div>

			<div class="p3dp__field">
				<label>5. Akrep ve yelkovan</label>
				<div class="p3dp-swatches" data-p3dp-hands>
					<?php foreach ( P3DP_Clock::hands() as $i => $h ) : ?>
						<button type="button" class="p3dp-swatch<?php echo 0 === $i ? ' is-active' : ''; ?>" data-hex="<?php echo esc_attr( $h['hex'] ); ?>" title="<?php echo esc_attr( $h['name'] ); ?>" aria-label="<?php echo esc_attr( $h['name'] ); ?>" style="background:<?php echo esc_attr( $h['hex'] ); ?>"></button>
					<?php endforeach; ?>
				</div>
				<small class="p3dp__hint"><?php echo $desk ? 'Tek kalem pilli mini mekanizma (pil dahil değil). Saat arkadaki ayağıyla masada hafif geriye yatık durur.' : 'Tek kalem pilli sessiz mekanizma (pil dahil değil). Arkadaki yuvadan pil takılır, saat mekanizmanın askısından asılır.'; ?></small>
			</div>

			<div class="p3dp__error" data-p3dp-error hidden></div>

			<table class="p3dp__summary">
				<tr><th>Ölçü</th><td data-p3dp-dims>-</td></tr>
				<tr class="p3dp__total"><th>Toplam</th><td data-p3dp-total><?php echo wp_kses_post( wc_price( $c['price'] ) ); ?></td></tr>
			</table>
		</div>
		<?php
	}

	private static function sun_path() {
		$d = '';
		for ( $i = 0; $i <= 96; $i++ ) {
			$t  = 2 * M_PI * $i / 96;
			$r  = 15 + 2.2 * cos( 12 * $t );
			$d .= ( $i ? 'L' : 'M' ) . round( 20 + $r * cos( $t ), 2 ) . ' ' . round( 20 + $r * sin( $t ), 2 );
		}
		return $d . 'Z';
	}

	public static function price_html( $html, $product ) {
		$type = P3DP_Core::product_type( $product );
		if ( ! $type ) {
			return $html;
		}
		if ( P3DP_Core::is_fixed( $type ) ) {
			return wc_price( P3DP_Core::settings()[ $type ]['price'] );
		}
		$s   = P3DP_Core::settings();
		$min = P3DP_Core::min_price( $s, $type );
		return ( 'text' === $type ? 'Harf başı ' : '' ) . wc_price( $min ) . "'den başlayan fiyatlarla";
	}

	public static function purchasable( $ok, $product ) {
		// Ayarlar kaydedilmeden (örnek fiyatlarla) satış yapılmaz.
		return P3DP_Core::is_enabled_product( $product ) ? P3DP_Core::can_sell() : $ok;
	}

	public static function loop_url( $url, $product ) {
		return P3DP_Core::is_enabled_product( $product ) ? $product->get_permalink() : $url;
	}

	public static function loop_text( $text, $product ) {
		return P3DP_Core::is_enabled_product( $product ) ? 'Tasarla' : $text;
	}

	public static function no_ajax_add( $supports, $feature, $product ) {
		if ( 'ajax_add_to_cart' === $feature && P3DP_Core::is_enabled_product( $product ) ) {
			return false;
		}
		return $supports;
	}
}
