<?php
/**
 * Sepet, fiyat ve siparişe baskı bilgisinin yazılması.
 * Fiyat her zaman sunucuda yeniden hesaplanır; tarayıcıdan gelen fiyata güvenilmez.
 */

defined( 'ABSPATH' ) || exit;

class P3DP_Cart {

	const FIELDS = array( 'text', 'size', 'colors', 'plate_color', 'upload', 'source', 'ncolors', 'dims', 'shape', 'case_color', 'hand_color', 'animal', 'font', 'orient' );

	public static function init() {
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate' ), 10, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'add_item_data' ), 10, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'set_prices' ), 20 );
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'drop_invalid' ) );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'drop_invalid' ) );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'show_in_cart' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'to_order_item' ), 10, 3 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'claim_uploads' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'claim_uploads' ) );
	}

	private static function posted() {
		$in = array();
		foreach ( self::FIELDS as $f ) {
			// phpcs:ignore WordPress.Security.NonceVerification
			$in[ $f ] = isset( $_POST[ 'p3dp_' . $f ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'p3dp_' . $f ] ) ) : '';
		}
		return $in;
	}

	public static function validate( $ok, $product_id, $qty ) {
		$type = P3DP_Core::product_type( $product_id );
		if ( ! $type ) {
			return $ok;
		}
		if ( ! P3DP_Core::can_sell() ) {
			wc_add_notice( 'Bu ürün henüz satışa hazır değil.', 'error' );
			return false;
		}
		$spec = P3DP_Core::build_spec( $type, self::posted() );
		if ( is_wp_error( $spec ) ) {
			wc_add_notice( $spec->get_error_message(), 'error' );
			return false;
		}
		return $ok;
	}

	public static function add_item_data( $data, $product_id ) {
		$type = P3DP_Core::product_type( $product_id );
		if ( ! $type ) {
			return $data;
		}
		$in   = self::posted();
		$spec = P3DP_Core::build_spec( $type, $in );
		if ( ! is_wp_error( $spec ) ) {
			$in['type']           = $type;
			$data['p3dp']     = $in;
			$data['p3dp_key'] = md5( wp_json_encode( $in ) );
		}
		return $data;
	}

	private static function spec_from_item( $item ) {
		if ( empty( $item['p3dp']['type'] ) ) {
			return null;
		}
		$spec = P3DP_Core::build_spec( $item['p3dp']['type'], $item['p3dp'] );
		return is_wp_error( $spec ) ? null : $spec;
	}

	/**
	 * Tasarım bilgisi geçersiz ya da dosyaları silinmiş (süresi dolmuş) özel ürünler sepetten çıkarılır.
	 * Böylece tasarımsız ürün, ürünün taban fiyatıyla satın alınamaz.
	 */
	public static function drop_invalid( $cart = null ) {
		$cart = $cart instanceof WC_Cart ? $cart : WC()->cart;
		if ( ! $cart ) {
			return;
		}
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( P3DP_Core::is_enabled_product( $item['product_id'] ) && ! self::spec_from_item( $item ) ) {
				$cart->remove_cart_item( $key );
				wc_add_notice( 'Sepetinizdeki bir özel tasarımın süresi dolduğu için çıkarıldı. Lütfen yeniden tasarlayın.', 'error' );
			}
		}
	}

	public static function set_prices( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		foreach ( $cart->get_cart() as $item ) {
			$spec = self::spec_from_item( $item );
			if ( $spec ) {
				$item['data']->set_price( $spec['total'] );
			}
		}
	}

	public static function colors_text( $spec ) {
		$names = array();
		foreach ( array_unique( $spec['colors'] ) as $c ) {
			$names[] = P3DP_Core::color_name( $c ) . ' (' . strtoupper( $c ) . ')';
		}
		return implode( ', ', $names );
	}

	public static function show_in_cart( $rows, $item ) {
		$spec = self::spec_from_item( $item );
		if ( ! $spec ) {
			return $rows;
		}
		foreach ( self::visible_meta( $spec ) as $k => $v ) {
			$rows[] = array( 'key' => $k, 'value' => esc_html( $v ) );
		}
		return $rows;
	}

	/** Müşteriye ve size görünen satır bilgileri. */
	public static function visible_meta( $spec ) {
		if ( P3DP_Desk::is_desk( $spec['type'] ) ) {
			return P3DP_Desk::visible_meta( $spec );
		}
		$m = array( 'Ürün' => $spec['type_name'] );
		if ( P3DP_Core::is_photo( $spec['type'] ) ) {
			$meta                         = P3DP_Uploads::meta( $spec['upload'] );
			$m['Şekil']                   = $spec['shape_name'];
			$m['Ölçü']                    = sprintf( '%s × %s cm', self::num( $spec['dims_mm'][0] / 10 ), self::num( $spec['dims_mm'][1] / 10 ) );
			$m['Fotoğraf']                = $meta['photo_name'] ?? 'foto';
			$m['Kasa rengi']              = P3DP_Core::color_name( $spec['case_color'] ) . ' (' . strtoupper( $spec['case_color'] ) . ')';
			$m['Akrep ve yelkovan']       = $spec['hand_name'];
			return $m;
		}
		if ( 'text' === $spec['type'] ) {
			$m['Yazı']        = $spec['text'];
			$m['Harf boyutu'] = self::num( $spec['size_cm'] ) . ' cm';
			$m['Harf sayısı'] = $spec['letter_count'] . ' × ' . self::money( $spec['unit_price'] );
		} else {
			if ( 'text' === $spec['source'] ) {
				$m['Yazı'] = $spec['text'];
				if ( ! empty( $spec['font_name'] ) ) {
					$m['Yazı tipi'] = $spec['font_name'];
				}
			} else {
				$meta              = P3DP_Uploads::meta( $spec['upload'] );
				$m['Logo dosyası'] = $meta['logo_name'] ?? 'logo';
			}
			if ( ! empty( $spec['orient'] ) ) {
				$m['Yön'] = 'dikey' === $spec['orient'] ? 'Dikey' : 'Yatay';
			}
			$m['Boyut'] = self::num( $spec['size_cm'] ) . ' cm' . ( $spec['dims_mm'] ? sprintf( ' (%s × %s cm)', self::num( $spec['dims_mm'][0] / 10 ), self::num( $spec['dims_mm'][1] / 10 ) ) : '' );
			if ( $spec['plate_color'] ) {
				$m['Taban rengi'] = P3DP_Core::color_name( $spec['plate_color'] ) . ' (' . strtoupper( $spec['plate_color'] ) . ')';
			}
		}
		$m['Renk'] = self::colors_text( $spec );
		return $m;
	}

	public static function to_order_item( $order_item, $cart_item_key, $values ) {
		$spec = self::spec_from_item( $values );
		if ( ! $spec ) {
			return;
		}
		foreach ( self::visible_meta( $spec ) as $k => $v ) {
			$order_item->add_meta_data( $k, $v, true );
		}
		if ( 'text' === $spec['type'] ) {
			$order_item->add_meta_data( 'Slicer ölçeği', self::num( $spec['scale_pct'] ) . ' %', true );
		}
		$order_item->add_meta_data( '_p3dp', $spec, true );
	}

	public static function claim_uploads( $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}
		if ( ! $order ) {
			return;
		}
		foreach ( $order->get_items() as $item ) {
			$spec = $item->get_meta( '_p3dp' );
			if ( ! empty( $spec['upload'] ) ) {
				P3DP_Uploads::claim( $spec['upload'], $order->get_id() );
			}
		}
	}

	public static function money( $n ) {
		return self::num( $n ) . ' ' . html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
	}

	public static function num( $n ) {
		return rtrim( rtrim( number_format( (float) $n, 3, ',', '' ), '0' ), ',' );
	}
}
