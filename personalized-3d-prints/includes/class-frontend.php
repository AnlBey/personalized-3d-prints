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
		add_shortcode( 'personalized_3d_prints', array( __CLASS__, 'cards' ) );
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

	/** [personalized_3d_prints]: cards for the published design products. */
	public static function cards() {
		$s     = P3DP_Core::settings();
		$info  = array(
			'text'       => array( __( 'Letters and Names', 'personalized-3d-prints' ), sprintf( /* translators: 1: minimum size, 2: maximum size (cm) */ __( 'Any text you like in %1$s-%2$s cm letters, in any color.', 'personalized-3d-prints' ), P3DP_Cart::num( $s['text']['min'] ), P3DP_Cart::num( $s['text']['max'] ) ) ),
			'logo'       => array( __( '3D Logo', 'personalized-3d-prints' ), __( 'Upload your logo as JPG or PNG and we turn it into a 3D relief.', 'personalized-3d-prints' ) ),
			'keychain'   => array( __( 'Keychain', 'personalized-3d-prints' ), __( 'A keychain with your logo or name, with ring and chain.', 'personalized-3d-prints' ) ),
			'clock'      => array( __( 'Photo Wall Clock', 'personalized-3d-prints' ), __( 'Upload your photo and we print the face with the 3D painting technique.', 'personalized-3d-prints' ) ),
			'deskphoto'  => array( __( 'Photo Desk Clock', 'personalized-3d-prints' ), __( 'Your photo on a 15 cm face, standing on your desk.', 'personalized-3d-prints' ) ),
			'deskdial'   => array( __( 'Teaching Desk Clock', 'personalized-3d-prints' ), __( 'A face with colored segments, numbers and minutes that teaches time.', 'personalized-3d-prints' ) ),
			'deskanimal' => array( __( 'Animal Desk Clock', 'personalized-3d-prints' ), __( 'Bear, cat, owl or dinosaur; you choose the colors and the name.', 'personalized-3d-prints' ) ),
			'desklogo'   => array( __( 'Logo Desk Clock', 'personalized-3d-prints' ), __( 'An office or gift clock with your logo.', 'personalized-3d-prints' ) ),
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
			$items .= '<a class="p3dp-card" href="' . esc_url( get_permalink( $ids[0] ) ) . '"><strong>' . esc_html( $i[0] ) . '</strong><span>' . esc_html( $i[1] ) . '</span><em>' . esc_html( self::from_price( $t, wp_strip_all_tags( wc_price( P3DP_Core::min_price( $s, $t ) ) ) ) ) . '</em><b>' . esc_html__( 'Design', 'personalized-3d-prints' ) . '</b></a>';
		}
		if ( ! $items ) {
			return '';
		}
		wp_enqueue_style( 'p3dp-cards' );
		return '<section class="p3dp-cards"><h2>' . esc_html__( 'Design it yourself, see the price instantly', 'personalized-3d-prints' ) . '</h2><p>' . esc_html__( 'Rotate your name, logo or keychain in the 3D preview; choose the size and color and see the price instantly.', 'personalized-3d-prints' ) . '</p><div class="p3dp-cards__grid">' . $items . '</div></section>';
	}

	/** "From X" price text (per letter for letters); fixed prices are shown as is. */
	private static function from_price( $type, $price ) {
		if ( P3DP_Core::is_fixed( $type ) ) {
			return $price;
		}
		/* translators: %s: price */
		return sprintf( 'text' === $type ? __( 'From %s per letter', 'personalized-3d-prints' ) : __( 'From %s', 'personalized-3d-prints' ), $price );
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
					echo wp_kses_post( self::stage_html() );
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

	/** Card styles: loaded in the head where we know the cards will appear, otherwise when they are rendered. */
	private static function cards_style() {
		wp_register_style( 'p3dp-cards', P3DP_URL . 'assets/css/cards.css', array(), P3DP_VERSION );
		$page = (int) ( P3DP_Core::settings()['cards_page'] ?? 0 );
		$post = is_singular() ? get_queried_object() : null;
		if ( ( $page && is_page( $page ) ) || ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'personalized_3d_prints' ) ) ) {
			wp_enqueue_style( 'p3dp-cards' );
		}
	}

	public static function enqueue() {
		self::cards_style();
		$type = self::current_type();
		if ( ! $type ) {
			return;
		}
		wp_enqueue_style( 'p3dp', P3DP_URL . 'assets/css/personalized-3d-prints.css', array(), P3DP_VERSION );
		$js = P3DP_Core::is_photo( $type ) ? 'clock.js' : ( P3DP_Desk::is_desk( $type ) ? 'desk.js' : 'designer.js' );
		wp_enqueue_script( 'p3dp', P3DP_URL . 'assets/js/' . $js, array( 'wp-i18n' ), P3DP_VERSION, true );
		wp_set_script_translations( 'p3dp', 'personalized-3d-prints' );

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
			'locale'      => str_replace( '_', '-', determine_locale() ),
			'trUpper'     => P3DP_Core::turkish_upper(),
			'currency'    => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( P3DP_Uploads::NONCE ),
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
			<label><?php esc_html_e( 'Font', 'personalized-3d-prints' ); ?></label>
			<input type="hidden" name="p3dp_font" value="nunito">
			<div data-p3dp-fonts></div>
		</div>
		<?php
	}

	private static function file_field( $s ) {
		?>
		<div class="p3dp__field p3dp__logo-field">
			<label for="p3dp_file"><?php esc_html_e( 'Your logo (JPG or PNG)', 'personalized-3d-prints' ); ?></label>
			<input type="file" id="p3dp_file" accept="image/png,image/jpeg">
			<small class="p3dp__hint" data-p3dp-file-info><?php echo esc_html( sprintf( /* translators: %s: size in MB */ __( 'Up to %s MB. A PNG with a transparent background or a sharp logo on a plain background works best.', 'personalized-3d-prints' ), $s['max_upload_mb'] ) ); ?></small>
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
		echo wp_kses_post( self::tabs( $type ) );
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
					<label for="p3dp_text"><?php esc_html_e( 'Text to print', 'personalized-3d-prints' ); ?></label>
					<input type="text" id="p3dp_text" name="p3dp_text" maxlength="<?php echo esc_attr( $t['max_chars'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Emma Stone', 'personalized-3d-prints' ); ?>" autocomplete="off" required>
					<small class="p3dp__hint"><?php esc_html_e( 'Letters A-Z and Ç Ğ İ Ö Ş Ü. Spaces are free.', 'personalized-3d-prints' ); ?></small>
				</div>
				<?php self::size_field( $t, __( 'Letter height', 'personalized-3d-prints' ), min( max( 5, $t['min'] ), $t['max'] ) ); ?>
				<div class="p3dp__field">
					<label><?php esc_html_e( 'Color', 'personalized-3d-prints' ); ?></label>
					<label class="p3dp__check"><input type="checkbox" id="p3dp_per_letter"> <?php esc_html_e( 'Color each letter separately', 'personalized-3d-prints' ); ?></label>
					<div data-p3dp-colors></div>
				</div>
			<?php elseif ( 'logo' === $type ) : ?>
				<?php self::file_field( $s ); ?>
				<?php self::size_field( $t, __( 'Logo size (longest side)', 'personalized-3d-prints' ), min( max( 10, $t['min'] ), $t['max'] ) ); ?>
				<div class="p3dp__field">
					<label for="p3dp_ncolors"><?php esc_html_e( 'Number of colors', 'personalized-3d-prints' ); ?></label>
					<select id="p3dp_ncolors" name="p3dp_ncolors">
						<option value="1"><?php esc_html_e( '1 color', 'personalized-3d-prints' ); ?></option>
						<option value="2" selected><?php esc_html_e( '2 colors', 'personalized-3d-prints' ); ?></option>
						<option value="3"><?php esc_html_e( '3 colors', 'personalized-3d-prints' ); ?></option>
						<option value="4"><?php esc_html_e( '4 colors', 'personalized-3d-prints' ); ?></option>
					</select>
					<small class="p3dp__hint"><?php esc_html_e( 'We detect the colors in your logo automatically. You can change each color below.', 'personalized-3d-prints' ); ?></small>
					<div data-p3dp-colors></div>
				</div>
			<?php else : ?>
				<input type="hidden" name="p3dp_plate_color" value="">
				<div class="p3dp__field p3dp__source">
					<label><?php esc_html_e( 'On the keychain', 'personalized-3d-prints' ); ?></label>
					<label class="p3dp__check"><input type="radio" name="p3dp_source" value="logo" checked> <?php esc_html_e( 'Logo', 'personalized-3d-prints' ); ?></label>
					<label class="p3dp__check"><input type="radio" name="p3dp_source" value="text"> <?php esc_html_e( 'Text / name', 'personalized-3d-prints' ); ?></label>
				</div>
				<?php self::file_field( $s ); ?>
				<div class="p3dp__field p3dp__text-field">
					<label for="p3dp_text"><?php esc_html_e( 'Text', 'personalized-3d-prints' ); ?></label>
					<input type="text" id="p3dp_text" name="p3dp_text" maxlength="20" placeholder="<?php esc_attr_e( 'e.g. Mia', 'personalized-3d-prints' ); ?>" autocomplete="off">
				</div>
				<?php self::font_field(); ?>
				<div class="p3dp__field p3dp__text-field">
					<label><?php esc_html_e( 'Orientation', 'personalized-3d-prints' ); ?></label>
					<label class="p3dp__check"><input type="radio" name="p3dp_orient" value="dikey" checked> <?php esc_html_e( 'Vertical (ring at the top, text top to bottom)', 'personalized-3d-prints' ); ?></label>
					<label class="p3dp__check"><input type="radio" name="p3dp_orient" value="yatay"> <?php esc_html_e( 'Horizontal', 'personalized-3d-prints' ); ?></label>
				</div>
				<div class="p3dp__field p3dp__logo-field">
					<label for="p3dp_ncolors"><?php esc_html_e( 'Logo colors', 'personalized-3d-prints' ); ?></label>
					<select id="p3dp_ncolors" name="p3dp_ncolors">
						<option value="1"><?php esc_html_e( '1 color', 'personalized-3d-prints' ); ?></option>
						<option value="2" selected><?php esc_html_e( '2 colors', 'personalized-3d-prints' ); ?></option>
						<option value="3"><?php esc_html_e( '3 colors', 'personalized-3d-prints' ); ?></option>
					</select>
				</div>
				<?php self::size_field( $t, __( 'Keychain length (longest side)', 'personalized-3d-prints' ), min( max( 5, $t['min'] ), $t['max'] ) ); ?>
				<div class="p3dp__field">
					<label><?php esc_html_e( 'Relief color', 'personalized-3d-prints' ); ?></label>
					<div data-p3dp-colors></div>
				</div>
				<div class="p3dp__field">
					<label><?php esc_html_e( 'Base color', 'personalized-3d-prints' ); ?></label>
					<div data-p3dp-plate-color></div>
				</div>
			<?php endif; ?>

			<div class="p3dp__error" data-p3dp-error hidden></div>

			<table class="p3dp__summary">
				<?php if ( 'text' === $type ) : ?>
					<tr><th><?php esc_html_e( 'Letters', 'personalized-3d-prints' ); ?></th><td data-p3dp-count>0</td></tr>
					<tr><th><?php esc_html_e( 'Price per letter', 'personalized-3d-prints' ); ?></th><td data-p3dp-unit>-</td></tr>
				<?php else : ?>
					<tr><th><?php esc_html_e( 'Price for this size', 'personalized-3d-prints' ); ?></th><td data-p3dp-unit>-</td></tr>
				<?php endif; ?>
				<tr><th><?php esc_html_e( 'Dimensions', 'personalized-3d-prints' ); ?></th><td data-p3dp-dims>-</td></tr>
				<tr class="p3dp__total"><th><?php esc_html_e( 'Total', 'personalized-3d-prints' ); ?></th><td data-p3dp-total>-</td></tr>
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
					<label><?php esc_html_e( '1. Animal', 'personalized-3d-prints' ); ?></label>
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
					<label for="p3dp_ncolors"><?php esc_html_e( 'Logo colors', 'personalized-3d-prints' ); ?></label>
					<select id="p3dp_ncolors">
						<option value="1"><?php esc_html_e( '1 color', 'personalized-3d-prints' ); ?></option>
						<option value="2" selected><?php esc_html_e( '2 colors', 'personalized-3d-prints' ); ?></option>
						<option value="3"><?php esc_html_e( '3 colors', 'personalized-3d-prints' ); ?></option>
					</select>
				</div>
			<?php endif; ?>
			<div class="p3dp__field">
				<label for="p3dp_text"><?php echo 'desklogo' === $type ? esc_html__( 'Slogan or company name (optional)', 'personalized-3d-prints' ) : esc_html__( 'Name (optional)', 'personalized-3d-prints' ); ?></label>
				<input type="text" id="p3dp_text" name="p3dp_text" maxlength="<?php echo esc_attr( (int) $t['max_chars'] ); ?>" placeholder="<?php echo 'desklogo' === $type ? esc_attr__( 'e.g. Studio 3D', 'personalized-3d-prints' ) : esc_attr__( 'e.g. Emma', 'personalized-3d-prints' ); ?>" autocomplete="off">
				<small class="p3dp__hint"><?php echo esc_html( sprintf( /* translators: %d: maximum characters */ __( 'Up to %d characters.', 'personalized-3d-prints' ), (int) $t['max_chars'] ) ); ?> <?php echo 'deskanimal' === $type ? esc_html__( 'The name goes on the front of the base.', 'personalized-3d-prints' ) : ( 'deskdial' === $type ? esc_html__( 'The name goes on the lower half of the face.', 'personalized-3d-prints' ) : esc_html__( 'It goes below the body.', 'personalized-3d-prints' ) ); ?></small>
			</div>
			<?php self::font_field( '' ); ?>
			<div class="p3dp__field">
				<label><?php esc_html_e( 'Colors', 'personalized-3d-prints' ); ?></label>
				<div data-p3dp-colors></div>
				<small class="p3dp__hint">
					<?php
					if ( 'deskdial' === $type ) {
						esc_html_e( 'Silent movement with one AA battery (battery not included). The clock stands on the desk with its back stand.', 'personalized-3d-prints' );
					} elseif ( 'deskanimal' === $type ) {
						esc_html_e( 'Silent movement with one AA battery (battery not included), with hands. This is a decorative product, not a toy; not suitable for children under 3.', 'personalized-3d-prints' );
					} else {
						esc_html_e( 'Silent movement with one AA battery (battery not included), with hands. The body sits in the slot of the base.', 'personalized-3d-prints' );
					}
					?>
				</small>
			</div>
			<div class="p3dp__error" data-p3dp-error hidden></div>
			<table class="p3dp__summary">
				<tr><th><?php esc_html_e( 'Dimensions', 'personalized-3d-prints' ); ?></th><td data-p3dp-dims>-</td></tr>
				<tr class="p3dp__total"><th><?php esc_html_e( 'Total', 'personalized-3d-prints' ); ?></th><td data-p3dp-total><?php echo wp_kses_post( wc_price( $t['price'] ) ); ?></td></tr>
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
				<label><?php esc_html_e( '1. Shape', 'personalized-3d-prints' ); ?></label>
				<div class="p3dp-shapes">
					<?php foreach ( P3DP_Clock::shapes( $c ) as $k => $name ) : ?>
						<button type="button" class="p3dp-shape<?php echo 'round' === $k ? ' is-active' : ''; ?>" data-p3dp-shape="<?php echo esc_attr( $k ); ?>" title="<?php echo esc_attr( $name ); ?>">
							<svg viewBox="0 0 40 40" aria-hidden="true"><?php
							echo wp_kses(
								$icons[ $k ],
								array(
									'circle' => array( 'cx' => true, 'cy' => true, 'r' => true ),
									'path'   => array( 'd' => true ),
									'rect'   => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true ),
								)
							);
							?></svg>
							<span><?php echo esc_html( $name ); ?></span>
						</button>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="p3dp__field">
				<label for="p3dp_file"><?php esc_html_e( '2. Photo (JPG or PNG)', 'personalized-3d-prints' ); ?></label>
				<input type="file" id="p3dp_file" accept="image/png,image/jpeg">
				<small class="p3dp__hint" data-p3dp-file-info><?php esc_html_e( 'Choose a sharp, well-lit photo. The face is printed in black-and-white tones, layer by layer with 4 filaments ("3D painting").', 'personalized-3d-prints' ); ?></small>
			</div>

			<div class="p3dp__field p3dp-clock-edit" data-p3dp-edit hidden>
				<label><?php esc_html_e( '3. Place the photo on the face', 'personalized-3d-prints' ); ?></label>
				<div class="p3dp-editor"><canvas data-p3dp-editor></canvas></div>
				<small class="p3dp__hint"><?php esc_html_e( 'Drag the photo to move it; zoom with the wheel or two fingers. The area inside the dashed line is printed.', 'personalized-3d-prints' ); ?></small>
				<div class="p3dp-sliders">
					<label><?php esc_html_e( 'Zoom', 'personalized-3d-prints' ); ?> <input type="range" data-p3dp-zoom min="0.2" max="4" step="0.01" value="1"></label>
					<label><?php esc_html_e( 'Rotate', 'personalized-3d-prints' ); ?> <input type="range" data-p3dp-rotate min="-180" max="180" step="1" value="0"></label>
					<label><?php esc_html_e( 'Brightness', 'personalized-3d-prints' ); ?> <input type="range" data-p3dp-bright min="-80" max="80" step="1" value="0"></label>
					<label><?php esc_html_e( 'Contrast', 'personalized-3d-prints' ); ?> <input type="range" data-p3dp-contrast min="0.5" max="2" step="0.01" value="1"></label>
				</div>
				<div class="p3dp-editor__buttons">
					<button type="button" class="button" data-p3dp-fit><?php esc_html_e( 'Fit to face', 'personalized-3d-prints' ); ?></button>
					<button type="button" class="button" data-p3dp-rot90><?php esc_html_e( 'Turn 90°', 'personalized-3d-prints' ); ?></button>
					<label class="p3dp__check"><input type="checkbox" data-p3dp-ticks checked> <?php esc_html_e( 'Hour marks', 'personalized-3d-prints' ); ?></label>
				</div>
			</div>

			<div class="p3dp__field">
				<label><?php echo $desk ? esc_html__( '4. Case color (edge, back and stand)', 'personalized-3d-prints' ) : esc_html__( '4. Case color (edge and back)', 'personalized-3d-prints' ); ?></label>
				<div data-p3dp-case-color></div>
			</div>

			<div class="p3dp__field">
				<label><?php esc_html_e( '5. Hands', 'personalized-3d-prints' ); ?></label>
				<div class="p3dp-swatches" data-p3dp-hands>
					<?php foreach ( P3DP_Clock::hands() as $i => $h ) : ?>
						<button type="button" class="p3dp-swatch<?php echo 0 === $i ? ' is-active' : ''; ?>" data-hex="<?php echo esc_attr( $h['hex'] ); ?>" title="<?php echo esc_attr( $h['name'] ); ?>" aria-label="<?php echo esc_attr( $h['name'] ); ?>" style="background:<?php echo esc_attr( $h['hex'] ); ?>"></button>
					<?php endforeach; ?>
				</div>
				<small class="p3dp__hint"><?php echo $desk ? esc_html__( 'Movement with one AA battery (battery not included). The clock leans back slightly on its stand.', 'personalized-3d-prints' ) : esc_html__( 'Silent movement with one AA battery (battery not included). The battery goes in from the back and the clock hangs from the movement\'s hook.', 'personalized-3d-prints' ); ?></small>
			</div>

			<div class="p3dp__error" data-p3dp-error hidden></div>

			<table class="p3dp__summary">
				<tr><th><?php esc_html_e( 'Dimensions', 'personalized-3d-prints' ); ?></th><td data-p3dp-dims>-</td></tr>
				<tr class="p3dp__total"><th><?php esc_html_e( 'Total', 'personalized-3d-prints' ); ?></th><td data-p3dp-total><?php echo wp_kses_post( wc_price( $c['price'] ) ); ?></td></tr>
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
		return self::from_price( $type, wc_price( $min ) );
	}

	public static function purchasable( $ok, $product ) {
		// Ayarlar kaydedilmeden (örnek fiyatlarla) satış yapılmaz.
		return P3DP_Core::is_enabled_product( $product ) ? P3DP_Core::can_sell() : $ok;
	}

	public static function loop_url( $url, $product ) {
		return P3DP_Core::is_enabled_product( $product ) ? $product->get_permalink() : $url;
	}

	public static function loop_text( $text, $product ) {
		return P3DP_Core::is_enabled_product( $product ) ? __( 'Design', 'personalized-3d-prints' ) : $text;
	}

	public static function no_ajax_add( $supports, $feature, $product ) {
		if ( 'ajax_add_to_cart' === $feature && P3DP_Core::is_enabled_product( $product ) ) {
			return false;
		}
		return $supports;
	}
}
