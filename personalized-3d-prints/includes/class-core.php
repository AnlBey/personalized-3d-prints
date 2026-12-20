<?php
/**
 * Ortak hesaplar: ürün tipleri, harf seti, ayarlar, renkler, fiyat ve sipariş bilgisinin hesaplanması.
 */

defined( 'ABSPATH' ) || exit;

class P3DP_Core {

	const OPTION = 'p3dp_settings';

	public static function types() {
		return array(
			'text'       => __( 'Letters / Name', 'personalized-3d-prints' ),
			'logo'       => __( 'Logo', 'personalized-3d-prints' ),
			'keychain'   => __( 'Keychain', 'personalized-3d-prints' ),
			'clock'      => __( 'Wall Clock', 'personalized-3d-prints' ),
			'deskphoto'  => __( 'Photo Desk Clock', 'personalized-3d-prints' ),
			'deskdial'   => __( 'Teaching Desk Clock', 'personalized-3d-prints' ),
			'deskanimal' => __( 'Animal Desk Clock', 'personalized-3d-prints' ),
			'desklogo'   => __( 'Logo Desk Clock', 'personalized-3d-prints' ),
		);
	}

	/** Yazı tipleri (assets/fonts/{anahtar}.woff2). İlk sıradaki varsayılan. */
	public static function fonts() {
		return array(
			'nunito'     => __( 'Rounded (Nunito)', 'personalized-3d-prints' ),
			'montserrat' => 'Montserrat',
			'poppins'    => 'Poppins',
			'bebas'      => 'Bebas Neue',
			'comfortaa'  => 'Comfortaa',
			'baloo'      => 'Baloo',
			'righteous'  => 'Righteous',
			'lobster'    => 'Lobster',
			'pacifico'   => 'Pacifico',
			'dancing'    => 'Dancing Script',
		);
	}

	/** Formdan gelen yazı tipi; listede yoksa varsayılan. */
	public static function font( $in ) {
		$f = (string) ( $in['font'] ?? '' );
		return isset( self::fonts()[ $f ] ) ? $f : 'nunito';
	}

	/** Fotoğraftan 3D boyamalı kadranı olan saatler (duvar ve masa). */
	public static function is_photo( $type ) {
		return 'clock' === $type || 'deskphoto' === $type;
	}

	/** Sabit fiyatlı ürünler (saatler). */
	public static function is_fixed( $type ) {
		return self::is_photo( $type ) || P3DP_Desk::is_desk( $type );
	}

	/**
	 * Harf seti. Ölçüler mm (STL'den). y0: harfin taban çizgisine göre alt noktası (Ç ve Ş'nin çengeli aşağı iner).
	 * ref_height: setteki en uzun büyük harf; seçilen boyut bu yüksekliğe karşılık gelir.
	 * Ç Ğ İ Ö Ş Ü, aynı setin C G I O S U harflerine işaret eklenerek üretildi.
	 */
	public static function letter_set() {
		return array(
			'key'        => 'bubble',
			'name'       => __( 'Bubble Letters', 'personalized-3d-prints' ),
			'ref_height' => 255.8,
			'letters'    => array(
					'A' => array( 's' => 'a', 'w' => 256.6, 'h' => 252.2, 'd' => 119.3, 'y0' => 0.0 ),
					'B' => array( 's' => 'b', 'w' => 197.8, 'h' => 255.3, 'd' => 112.7, 'y0' => 0.0 ),
					'C' => array( 's' => 'c', 'w' => 195.5, 'h' => 241.3, 'd' => 117.9, 'y0' => 0.0 ),
					'D' => array( 's' => 'd', 'w' => 199.4, 'h' => 243.5, 'd' => 124.9, 'y0' => 0.0 ),
					'E' => array( 's' => 'e', 'w' => 172.7, 'h' => 242.2, 'd' => 108.7, 'y0' => 0.0 ),
					'F' => array( 's' => 'f', 'w' => 159.5, 'h' => 247.4, 'd' => 109.2, 'y0' => 0.0 ),
					'G' => array( 's' => 'g', 'w' => 232.6, 'h' => 242.9, 'd' => 118.0, 'y0' => 0.0 ),
					'H' => array( 's' => 'h', 'w' => 199.2, 'h' => 243.6, 'd' => 121.5, 'y0' => 0.0 ),
					'I' => array( 's' => 'i', 'w' => 111.6, 'h' => 227.8, 'd' => 109.0, 'y0' => 0.0 ),
					'J' => array( 's' => 'j', 'w' => 232.2, 'h' => 235.4, 'd' => 113.6, 'y0' => 0.0 ),
					'K' => array( 's' => 'k', 'w' => 207.6, 'h' => 244.9, 'd' => 117.5, 'y0' => 0.0 ),
					'L' => array( 's' => 'l', 'w' => 194.2, 'h' => 234.1, 'd' => 110.8, 'y0' => 0.0 ),
					'M' => array( 's' => 'm', 'w' => 235.9, 'h' => 247.8, 'd' => 121.6, 'y0' => 0.0 ),
					'N' => array( 's' => 'n', 'w' => 209.1, 'h' => 243.7, 'd' => 130.1, 'y0' => 0.0 ),
					'O' => array( 's' => 'o', 'w' => 228.3, 'h' => 246.5, 'd' => 131.6, 'y0' => 0.0 ),
					'P' => array( 's' => 'p', 'w' => 194.1, 'h' => 255.8, 'd' => 128.2, 'y0' => 0.0 ),
					'Q' => array( 's' => 'q', 'w' => 246.2, 'h' => 226.2, 'd' => 130.2, 'y0' => 0.0 ),
					'R' => array( 's' => 'r', 'w' => 192.9, 'h' => 242.9, 'd' => 121.8, 'y0' => 0.0 ),
					'S' => array( 's' => 's', 'w' => 181.2, 'h' => 240.2, 'd' => 111.9, 'y0' => 0.0 ),
					'T' => array( 's' => 't', 'w' => 233.6, 'h' => 233.7, 'd' => 119.8, 'y0' => 0.0 ),
					'U' => array( 's' => 'u', 'w' => 256.6, 'h' => 234.4, 'd' => 113.0, 'y0' => 0.0 ),
					'V' => array( 's' => 'v', 'w' => 238.1, 'h' => 212.9, 'd' => 106.6, 'y0' => 0.0 ),
					'W' => array( 's' => 'w', 'w' => 226.0, 'h' => 225.0, 'd' => 112.5, 'y0' => 0.0 ),
					'X' => array( 's' => 'x', 'w' => 209.4, 'h' => 211.0, 'd' => 100.3, 'y0' => 0.0 ),
					'Y' => array( 's' => 'y', 'w' => 203.3, 'h' => 232.3, 'd' => 109.3, 'y0' => 0.0 ),
					'Z' => array( 's' => 'z', 'w' => 209.6, 'h' => 229.2, 'd' => 110.6, 'y0' => 0.0 ),
					'Ç' => array( 's' => 'c_cedilla', 'w' => 195.5, 'h' => 312.7, 'd' => 117.9, 'y0' => -71.4 ),
					'Ş' => array( 's' => 's_cedilla', 'w' => 181.2, 'h' => 311.6, 'd' => 111.9, 'y0' => -71.4 ),
					'Ğ' => array( 's' => 'g_breve', 'w' => 232.6, 'h' => 323.1, 'd' => 118.0, 'y0' => 0.0 ),
					'İ' => array( 's' => 'i_dot', 'w' => 111.6, 'h' => 333.8, 'd' => 109.0, 'y0' => 0.0 ),
					'Ö' => array( 's' => 'o_umlaut', 'w' => 228.3, 'h' => 340.5, 'd' => 131.6, 'y0' => 0.0 ),
					'Ü' => array( 's' => 'u_umlaut', 'w' => 256.6, 'h' => 328.4, 'd' => 113.0, 'y0' => 0.0 ),
			),
		);
	}

	public static function default_palette() {
		return array(
			array( 'name' => __( 'White', 'personalized-3d-prints' ), 'hex' => '#ffffff' ),
			array( 'name' => __( 'Black', 'personalized-3d-prints' ), 'hex' => '#1c1c1c' ),
			array( 'name' => __( 'Gray', 'personalized-3d-prints' ), 'hex' => '#8a8d91' ),
			array( 'name' => __( 'Red', 'personalized-3d-prints' ), 'hex' => '#d7263d' ),
			array( 'name' => __( 'Orange', 'personalized-3d-prints' ), 'hex' => '#f46036' ),
			array( 'name' => __( 'Yellow', 'personalized-3d-prints' ), 'hex' => '#ffd23f' ),
			array( 'name' => __( 'Green', 'personalized-3d-prints' ), 'hex' => '#3bb273' ),
			array( 'name' => __( 'Light Blue', 'personalized-3d-prints' ), 'hex' => '#4cc9f0' ),
			array( 'name' => __( 'Blue', 'personalized-3d-prints' ), 'hex' => '#1d4ed8' ),
			array( 'name' => __( 'Navy', 'personalized-3d-prints' ), 'hex' => '#1e2a5a' ),
			array( 'name' => __( 'Purple', 'personalized-3d-prints' ), 'hex' => '#7b2cbf' ),
			array( 'name' => __( 'Pink', 'personalized-3d-prints' ), 'hex' => '#f72585' ),
			array( 'name' => __( 'Brown', 'personalized-3d-prints' ), 'hex' => '#8b5e3c' ),
			array( 'name' => __( 'Gold', 'personalized-3d-prints' ), 'hex' => '#d4af37' ),
			array( 'name' => __( 'Silver', 'personalized-3d-prints' ), 'hex' => '#c0c0c0' ),
		);
	}

	public static function defaults() {
		return array(
			'text'          => array(
				'min'       => 2,
				'max'       => 15,
				'step'      => 1,
				'max_chars' => 40,
				'bands'     => array(
					array( 'max' => 4, 'price' => 20 ),
					array( 'max' => 9, 'price' => 30 ),
					array( 'max' => 15, 'price' => 45 ),
				),
			),
			'logo'          => array(
				'min'       => 2,
				'max'       => 25,
				'step'      => 1,
				'thickness' => 4,
				'bands'     => array(
					array( 'max' => 5, 'price' => 75 ),
					array( 'max' => 10, 'price' => 150 ),
					array( 'max' => 15, 'price' => 200 ),
					array( 'max' => 25, 'price' => 300 ),
				),
			),
			'keychain'      => array(
				'min'    => 3,
				'max'    => 8,
				'step'   => 0.5,
				'plate'  => 3,
				'relief' => 1.5,
				// Fiyat: tasarımın kendi fiyatı + adet başı zincir ücreti.
				// Logodan: logo tarifesi (en uzun kenar). Yazıdan: harf başı en küçük harf fiyatı.
				'chain'  => 5,
				'bands'  => array(),
			),
			'clock'         => P3DP_Clock::defaults(),
			'deskphoto'     => P3DP_Clock::desk_defaults(),
			'deskdial'      => P3DP_Desk::defaults( 'deskdial' ),
			'deskanimal'    => P3DP_Desk::defaults( 'deskanimal' ),
			'desklogo'      => P3DP_Desk::defaults( 'desklogo' ),
			'deskparts'     => P3DP_Desk::defaults( 'deskparts' ),
			'palette'       => self::default_palette(),
			'max_upload_mb' => 5,
			'min_pixels'    => 300,
			'quota_mb'      => 1024,
			'order_keep_days' => 0,
			'cards_page'    => 0,
		);
	}

	/**
	 * Mağaza sahibi ayarları en az bir kez kaydetti mi? Kaydedilmeden tasarım ürünleri satın alınamaz;
	 * böylece örnek fiyatlarla yanlışlıkla satış yapılmaz.
	 */
	public static function is_configured() {
		$s = get_option( self::OPTION, array() );
		return is_array( $s ) && ! empty( $s['configured'] );
	}

	/** Satışa açık mı? Ayarlar kaydedilmediyse sadece mağaza yöneticisi deneme yapabilir. */
	public static function can_sell() {
		return self::is_configured() || current_user_can( 'manage_woocommerce' );
	}

	public static function settings() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		$d   = self::defaults();
		$out = array();
		foreach ( $d as $k => $v ) {
			if ( 'clock' === $k ) {
				$out[ $k ] = P3DP_Clock::normalize( $s[ $k ] ?? array(), P3DP_Clock::defaults() );
			} elseif ( 'deskphoto' === $k ) {
				$out[ $k ] = P3DP_Clock::normalize( $s[ $k ] ?? array(), P3DP_Clock::desk_defaults() );
			} elseif ( in_array( $k, array( 'deskdial', 'deskanimal', 'desklogo', 'deskparts' ), true ) ) {
				$out[ $k ] = P3DP_Desk::normalize( $k, $s[ $k ] ?? array() );
			} elseif ( is_array( $v ) && isset( $v['bands'] ) ) {
				$out[ $k ] = wp_parse_args( isset( $s[ $k ] ) && is_array( $s[ $k ] ) ? $s[ $k ] : array(), $v );
				if ( empty( $out[ $k ]['bands'] ) || 'keychain' === $k ) {
					$out[ $k ]['bands'] = $v['bands'];
				}
				usort(
					$out[ $k ]['bands'],
					function ( $a, $b ) {
						return $a['max'] <=> $b['max'];
					}
				);
			} else {
				$out[ $k ] = isset( $s[ $k ] ) && '' !== $s[ $k ] && array() !== $s[ $k ] ? $s[ $k ] : $v;
			}
		}
		$cache = $out;
		return $out;
	}

	/** Boyuta göre fiyat. Ara değerler bir üst aralığa girer (ör. 4,5 cm → 5-9 cm). */
	public static function band_price( $bands, $size ) {
		foreach ( $bands as $band ) {
			if ( $size <= (float) $band['max'] + 0.0001 ) {
				return (float) $band['price'];
			}
		}
		$last = end( $bands );
		return (float) $last['price'];
	}

	/** Ürünün en düşük fiyatı ("...'den başlayan" ve taslak ürün fiyatı için). */
	public static function min_price( $s, $type ) {
		if ( self::is_fixed( $type ) ) {
			return (float) $s[ $type ]['price'];
		}
		if ( 'keychain' === $type ) {
			return self::band_price( $s['text']['bands'], (float) $s['text']['min'] ) + (float) $s['keychain']['chain'];
		}
		return (float) min( wp_list_pluck( $s[ $type ]['bands'], 'price' ) );
	}

	/** Anahtarlık fiyatı: logo ya da harf tarifesi + zincir. */
	public static function keychain_price( $s, $source, $size, $text = '' ) {
		$chain = (float) ( $s['keychain']['chain'] ?? 5 );
		if ( 'text' === $source ) {
			$n = mb_strlen( preg_replace( '/\s+/u', '', (string) $text ), 'UTF-8' );
			return $n * self::band_price( $s['text']['bands'], (float) $s['text']['min'] ) + $chain;
		}
		return self::band_price( $s['logo']['bands'], $size ) + $chain;
	}

	public static function product_type( $product ) {
		if ( is_numeric( $product ) ) {
			$product = wc_get_product( $product );
		}
		if ( ! $product ) {
			return '';
		}
		$t = $product->get_meta( '_p3dp_type' );
		if ( ! $t && 'yes' === $product->get_meta( '_p3dp_enabled' ) ) {
			$t = 'text';
		}
		return isset( self::types()[ $t ] ) ? $t : '';
	}

	public static function is_enabled_product( $product ) {
		return '' !== self::product_type( $product );
	}

	/** Turkish and Azerbaijani sites use Turkish uppercase rules (i → İ, ı → I). */
	public static function turkish_upper() {
		return (bool) preg_match( '/^(tr|az)(_|$)/', get_locale() );
	}

	/** Uppercases the text the same way as the browser (Turkish rules on Turkish sites). */
	public static function tr_upper( $s ) {
		if ( self::turkish_upper() ) {
			$s = str_replace( array( 'i', 'ı' ), array( 'İ', 'I' ), $s );
		}
		return mb_strtoupper( $s, 'UTF-8' );
	}

	public static function color_name( $hex ) {
		foreach ( self::settings()['palette'] as $p ) {
			if ( strtolower( $p['hex'] ) === strtolower( $hex ) ) {
				return $p['name'];
			}
		}
		return __( 'Custom', 'personalized-3d-prints' );
	}

	public static function sanitize_colors( $json, $max ) {
		$arr = json_decode( (string) $json, true );
		$out = array();
		foreach ( is_array( $arr ) ? $arr : array() as $c ) {
			if ( is_string( $c ) && preg_match( '/^#[0-9a-fA-F]{6}$/', $c ) ) {
				$out[] = strtolower( $c );
			}
			if ( count( $out ) >= $max ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Formdan gelen değerlerle siparişin tam bilgisini hesaplar.
	 *
	 * @param string $type  text|logo|keychain
	 * @param array  $in    p3dp_* alanları (önekleri olmadan): text, size, colors, plate_color, upload, source, ncolors, dims
	 * @return array|WP_Error
	 */
	public static function build_spec( $type, $in ) {
		$s = self::settings();
		if ( ! isset( $s[ $type ] ) ) {
			return new WP_Error( 'p3dp_type', __( 'Invalid product type.', 'personalized-3d-prints' ) );
		}
		if ( self::is_photo( $type ) ) {
			return self::clock_spec( $s, $in, $type );
		}
		if ( P3DP_Desk::is_desk( $type ) ) {
			return P3DP_Desk::spec( $s, $type, $in );
		}
		if ( 'deskparts' === $type ) {
			return new WP_Error( 'p3dp_type', __( 'Invalid product type.', 'personalized-3d-prints' ) );
		}
		$t    = $s[ $type ];
		$size = (float) str_replace( ',', '.', (string) ( $in['size'] ?? 0 ) );
		if ( $size < (float) $t['min'] - 1e-6 || $size > (float) $t['max'] + 1e-6 ) {
			return new WP_Error( 'p3dp_size', sprintf( /* translators: 1: minimum size, 2: maximum size */ __( 'The size must be between %1$s and %2$s cm.', 'personalized-3d-prints' ), $t['min'], $t['max'] ) );
		}
		$spec = array(
			'type'      => $type,
			'type_name' => self::types()[ $type ],
			'size_cm'   => $size,
			'upload'    => '',
		);
		$token = preg_replace( '/[^a-f0-9]/', '', (string) ( $in['upload'] ?? '' ) );
		if ( $token && P3DP_Uploads::exists( $token ) ) {
			$spec['upload'] = $token;
		}

		if ( 'text' === $type ) {
			$set  = self::letter_set();
			$text = trim( preg_replace( '/\s+/u', ' ', (string) ( $in['text'] ?? '' ) ) );
			$text = self::tr_upper( $text );
			if ( '' === $text ) {
				return new WP_Error( 'p3dp_empty', __( 'Please enter the text to print.', 'personalized-3d-prints' ) );
			}
			if ( mb_strlen( $text, 'UTF-8' ) > (int) $t['max_chars'] ) {
				return new WP_Error( 'p3dp_long', sprintf( /* translators: %d: maximum number of characters */ __( 'The text can be at most %d characters.', 'personalized-3d-prints' ), (int) $t['max_chars'] ) );
			}
			$letters = array();
			$missing = array();
			foreach ( preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) as $ch ) {
				if ( ' ' === $ch ) {
					continue;
				}
				if ( isset( $set['letters'][ $ch ] ) ) {
					$letters[] = $ch;
				} else {
					$missing[ $ch ] = true;
				}
			}
			if ( $missing ) {
				return new WP_Error( 'p3dp_missing', __( 'These characters cannot be printed:', 'personalized-3d-prints' ) . ' ' . implode( ' ', array_keys( $missing ) ) );
			}
			if ( ! $letters ) {
				return new WP_Error( 'p3dp_empty', __( 'Please enter the text to print.', 'personalized-3d-prints' ) );
			}
			$colors = self::sanitize_colors( $in['colors'] ?? '', count( $letters ) );
			$first  = $colors ? $colors[0] : $s['palette'][0]['hex'];
			$colors = array_pad( $colors, count( $letters ), $first );

			$scale = ( $size * 10 ) / $set['ref_height'];
			$unit  = self::band_price( $t['bands'], $size );
			$rows  = array();
			foreach ( $letters as $i => $ch ) {
				$key = $ch . '|' . $colors[ $i ];
				if ( ! isset( $rows[ $key ] ) ) {
					$d            = $set['letters'][ $ch ];
					$rows[ $key ] = array(
						'letter' => $ch,
						'slug'   => $d['s'],
						'color'  => $colors[ $i ],
						'count'  => 0,
						'w_mm'   => round( $d['w'] * $scale, 1 ),
						'h_mm'   => round( $d['h'] * $scale, 1 ),
						'd_mm'   => round( $d['d'] * $scale, 1 ),
					);
				}
				$rows[ $key ]['count']++;
			}
			$spec += array(
				'text'         => $text,
				'set'          => $set['key'],
				'set_name'     => $set['name'],
				'letter_count' => count( $letters ),
				'unit_price'   => $unit,
				'total'        => $unit * count( $letters ),
				'scale_pct'    => round( $scale * 100, 3 ),
				'colors'       => $colors,
				'rows'         => array_values( $rows ),
			);
			return $spec;
		}

		// Logo ve anahtarlık
		$source = 'keychain' === $type && 'text' === ( $in['source'] ?? '' ) ? 'text' : 'logo';
		$colors = self::sanitize_colors( $in['colors'] ?? '', 6 );
		if ( ! $colors ) {
			return new WP_Error( 'p3dp_colors', __( 'Please choose a color.', 'personalized-3d-prints' ) );
		}
		if ( 'logo' === $source ) {
			if ( ! $spec['upload'] || ! P3DP_Uploads::has_logo( $spec['upload'] ) ) {
				return new WP_Error( 'p3dp_logo', __( 'Please upload your logo.', 'personalized-3d-prints' ) );
			}
		} else {
			$kt = trim( sanitize_text_field( (string) ( $in['text'] ?? '' ) ) );
			if ( '' === $kt ) {
				return new WP_Error( 'p3dp_empty', __( 'Please enter the keychain text.', 'personalized-3d-prints' ) );
			}
			if ( mb_strlen( $kt, 'UTF-8' ) > 20 ) {
				return new WP_Error( 'p3dp_long', __( 'The keychain text can be at most 20 characters.', 'personalized-3d-prints' ) );
			}
			$spec['text']      = $kt;
			$spec['font']      = self::font( $in );
			$spec['font_name'] = self::fonts()[ $spec['font'] ];
		}
		if ( 'keychain' === $type && 'text' === $source ) {
			$spec['orient'] = 'yatay' === ( $in['orient'] ?? '' ) ? 'yatay' : 'dikey';
		}
		if ( ! $spec['upload'] ) {
			return new WP_Error( 'p3dp_upload', __( 'The design files could not be uploaded, please try again.', 'personalized-3d-prints' ) );
		}
		// Yüklenen modelin gerçek ölçüsü seçilen boyutla uyuşmalı (fiyat oynamasına karşı).
		$um = P3DP_Uploads::meta( $spec['upload'] );
		if ( ( $um['type'] ?? '' ) !== $type || empty( $um['bbox'] ) ) {
			return new WP_Error( 'p3dp_upload', __( 'The design files do not match this product. Please refresh the page and try again.', 'personalized-3d-prints' ) );
		}
		$longest = max( (float) $um['bbox'][0], (float) $um['bbox'][1] );
		if ( abs( $longest - $size * 10 ) > max( 1.0, $size * 10 * 0.03 ) ) {
			return new WP_Error( 'p3dp_upload', __( 'The design size does not match the selected size. Please refresh the page and try again.', 'personalized-3d-prints' ) );
		}
		$dims = array( (float) $um['bbox'][0], (float) $um['bbox'][1] );
		$plate = (string) ( $in['plate_color'] ?? '' );
		$spec += array(
			'source'      => $source,
			'colors'      => $colors,
			'plate_color' => 'keychain' === $type && preg_match( '/^#[0-9a-fA-F]{6}$/', $plate ) ? strtolower( $plate ) : '',
			'dims_mm'     => count( $dims ) === 2 ? array( round( $dims[0], 1 ), round( $dims[1], 1 ) ) : array(),
			'thickness'   => 'logo' === $type ? (float) $t['thickness'] : (float) $t['plate'] + (float) $t['relief'],
			'unit_price'  => 'keychain' === $type
				? self::keychain_price( $s, $source, $size, $spec['text'] ?? '' )
				: self::band_price( $t['bands'], $size ),
		);
		$spec['total'] = $spec['unit_price'];
		return $spec;
	}

	/** Fotoğraflı duvar/masa saati: tek fiyat. Tasarım dosyaları (fotoğraf + ön yüz resmi) yüklenmiş olmalı. */
	private static function clock_spec( $s, $in, $type ) {
		$c      = $s[ $type ];
		$shapes = P3DP_Clock::shapes( $c );
		$shape  = (string) ( $in['shape'] ?? '' );
		if ( ! isset( $shapes[ $shape ] ) ) {
			return new WP_Error( 'p3dp_shape', __( 'Please choose the clock shape.', 'personalized-3d-prints' ) );
		}
		$token = preg_replace( '/[^a-f0-9]/', '', (string) ( $in['upload'] ?? '' ) );
		if ( ! $token || ! P3DP_Uploads::exists( $token ) ) {
			return new WP_Error( 'p3dp_upload', __( 'Please upload your photo.', 'personalized-3d-prints' ) );
		}
		$um = P3DP_Uploads::meta( $token );
		if ( $type !== ( $um['type'] ?? '' ) || ( $um['shape'] ?? '' ) !== $shape || empty( $um['face'] ) || empty( $um['photo'] ) ) {
			return new WP_Error( 'p3dp_upload', __( 'The design files do not match this product. Please refresh the page and try again.', 'personalized-3d-prints' ) );
		}
		$grid = P3DP_Clock::face_grid( $c, $shape );
		$fp   = P3DP_Uploads::file_path( $token, $um['face'] );
		$fi   = $fp ? @getimagesize( $fp ) : false; // phpcs:ignore
		if ( ! $fi || (int) $fi[0] !== $grid['w'] || (int) $fi[1] !== $grid['h'] || ! P3DP_Uploads::file_path( $token, $um['photo'] ) ) {
			return new WP_Error( 'p3dp_upload', __( 'The design files are out of date. Please refresh the page and try again.', 'personalized-3d-prints' ) );
		}
		$case = strtolower( (string) ( $in['case_color'] ?? '' ) );
		if ( ! preg_match( '/^#[0-9a-f]{6}$/', $case ) ) {
			return new WP_Error( 'p3dp_colors', __( 'Please choose the case color.', 'personalized-3d-prints' ) );
		}
		$hand = strtolower( (string) ( $in['hand_color'] ?? '' ) );
		$hn   = '';
		foreach ( P3DP_Clock::hands() as $h ) {
			if ( $h['hex'] === $hand ) {
				$hn = $h['name'];
			}
		}
		if ( ! $hn ) {
			return new WP_Error( 'p3dp_colors', __( 'Please choose the hands color.', 'personalized-3d-prints' ) );
		}
		$dims = P3DP_Clock::dims( $c, $shape );
		return array(
			'type'       => $type,
			'type_name'  => self::types()[ $type ],
			'shape'      => $shape,
			'shape_name' => $shapes[ $shape ],
			'size_cm'    => max( $dims[0], $dims[1] ) / 10,
			'dims_mm'    => $dims,
			'upload'     => $token,
			'case_color' => $case,
			'hand_color' => $hand,
			'hand_name'  => $hn,
			'colors'     => array( $case ),
			'source'     => 'photo',
			'clock'      => $c,
			'unit_price' => (float) $c['price'],
			'total'      => (float) $c['price'],
		);
	}
}
