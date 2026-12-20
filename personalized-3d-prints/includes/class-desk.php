<?php
/**
 * Masa saatleri (fotoğraflı olan hariç; o P3DP_Clock ile üretilir):
 *  - deskdial:   Saat öğreten renkli kadran (mini kuvars mekanizma, kasa ve ayak fotoğraflı masa saatiyle ortak)
 *  - deskanimal: Hayvan dostu saat (figür + baskı kadran + isimli taban)
 *  - desklogo:   Logolu masa saati (blok gövde + baskı kadran + taban)
 * Hepsi aynı standart kare kuvars mekanizmayı kullanır (ölçüleri Fotoğraflı Masa Saati ayarlarında).
 * Hayvan ve logolu saatte mekanizma gövdenin arkasındaki yuvaya girer, önde ayrı basılan kadran
 * bir cebe oturur; akrep ve yelkovan mekanizmanın milinden takılır.
 * Renkli parçalar müşterinin ekranında üretilip STL olarak yüklenir (logo/anahtarlıktaki gibi); fiyat sabittir.
 */

defined( 'ABSPATH' ) || exit;

class P3DP_Desk {

	const TYPES = array( 'deskdial', 'deskanimal', 'desklogo' );

	public static function animals() {
		return array(
			'bear' => __( 'Bear', 'personalized-3d-prints' ),
			'cat'  => __( 'Cat', 'personalized-3d-prints' ),
			'owl'  => __( 'Owl', 'personalized-3d-prints' ),
			'dino' => __( 'Dinosaur', 'personalized-3d-prints' ),
		);
	}

	public static function is_desk( $type ) {
		return in_array( $type, self::TYPES, true );
	}

	public static function defaults( $k ) {
		$d = array(
			'deskdial'   => array(
				'price'     => 399,
				'plate'     => 2,    // mm: renkli dilimlerin kalınlığı
				'raise'     => 0.8,  // mm: rakam ve yazıların kabartması
				'max_chars' => 12,
			),
			'deskanimal' => array(
				'price'     => 349,
				'height'    => 170,  // mm: figür yüksekliği
				'thick'     => 20,   // mm: figür kalınlığı (mekanizma arkadan içine girer)
				'relief'    => 1.2,  // mm: yüz/göbek detaylarının kabartması
				'max_chars' => 10,
			),
			'desklogo'   => array(
				'price'     => 399,
				'width'     => 120,
				'height'    => 160,
				'thick'     => 22,
				'relief'    => 1.2,
				'max_chars' => 24,
			),
			// Hayvan ve logolu saatin ayrı basılan kadranı ve tabanı.
			'deskparts'  => array(
				'dial'        => 92,   // mm: kadran çapı (mekanizma yuvasını örtmeli)
				'dial_t'      => 2.4,  // mm: kadran kalınlığı (gövdedeki cebin derinliği)
				'dial_raise'  => 0.8,  // mm: kadrandaki rakam ve çizgilerin kabartması
				'dial_fit'    => 0.3,  // mm: kadran ile cep arası boşluk
				'wall'        => 1.2,  // mm: yuva ile kadran arasındaki ön duvar (somun kadranı ve bu duvarı mekanizmaya sıkar)
				'rib'         => 0.5,  // mm: yuva duvarlarındaki tutunma çıkıntıları (0: yok)
				'base_depth'  => 55,   // mm: taban derinliği
				'base_height' => 10,
				'slot'        => 6,    // mm: tabandaki yuvanın derinliği
				'slot_fit'    => 0.3,
			),
		);
		return $d[ $k ];
	}

	public static function normalize( $k, $c ) {
		$d   = self::defaults( $k );
		$c   = is_array( $c ) ? $c : array();
		$o   = array();
		$lim = array(
			'price' => array( 0, 100000 ), 'plate' => array( 1, 5 ), 'raise' => array( 0.4, 3 ), 'max_chars' => array( 0, 30 ),
			'height' => array( 80, 240 ), 'thick' => array( 8, 40 ), 'relief' => array( 0.4, 4 ), 'width' => array( 80, 240 ),
			'dial' => array( 60, 160 ), 'dial_t' => array( 1.5, 5 ), 'dial_raise' => array( 0.4, 2 ), 'dial_fit' => array( 0, 1 ),
			'wall' => array( 0.8, 3 ), 'rib' => array( 0, 1 ),
			'base_depth' => array( 30, 120 ), 'base_height' => array( 5, 30 ), 'slot' => array( 3, 20 ),
			'slot_fit' => array( 0, 1.5 ),
		);
		foreach ( $d as $key => $v ) {
			$x         = isset( $c[ $key ] ) && is_numeric( $c[ $key ] ) ? (float) $c[ $key ] : (float) $v;
			$r         = $lim[ $key ] ?? array( -INF, INF );
			$o[ $key ] = min( $r[1], max( $r[0], $x ) );
		}
		if ( isset( $o['max_chars'] ) ) {
			$o['max_chars'] = (int) $o['max_chars'];
		}
		return $o;
	}

	/** Hayvan/logolu saat için gerekli mekanizma ölçüleri (fotoğraflı masa saatinden). */
	public static function mech( $s ) {
		$c = $s['deskphoto'];
		$o = array();
		foreach ( array( 'mech_w', 'mech_h', 'mech_d', 'mech_off', 'fit', 'shaft' ) as $k ) {
			$o[ $k ] = (float) $c[ $k ];
		}
		return $o + $s['deskparts'];
	}

	/** Ayar uyarıları. */
	public static function check( $s ) {
		$m   = self::mech( $s );
		$err = array();
		if ( $m['dial'] < hypot( $m['mech_w'] + 2 * $m['fit'], $m['mech_h'] + 2 * $m['fit'] ) + 6 ) {
			$err[] = __( 'The face diameter does not cover the movement pocket: make the face larger.', 'personalized-3d-prints' );
		}
		foreach ( array( 'deskanimal', 'desklogo' ) as $t ) {
			if ( $m['mech_d'] + $m['dial_t'] + $m['wall'] > $s[ $t ]['thick'] + 3 ) {
				/* translators: %s: product type name */
				$err[] = sprintf( __( '%s: the body is too thin for the movement (it sticks out more than 3 mm at the back).', 'personalized-3d-prints' ), P3DP_Core::types()[ $t ] );
			}
		}
		if ( $m['dial_t'] + $m['wall'] > 5 ) {
			/* translators: %s: thickness in mm */
			$err[] = sprintf( __( 'Face + front wall %s mm: the shaft thread of most standard movements clamps at most 4-5 mm, choose your movement accordingly.', 'personalized-3d-prints' ), $m['dial_t'] + $m['wall'] );
		}
		if ( $m['rib'] > $m['fit'] + 0.3 ) {
			$err[] = __( 'The grip ribs are much larger than the pocket clearance: the movement may not fit.', 'personalized-3d-prints' );
		}
		return $err;
	}

	/** Sipariş bilgisi. Fiyat ayardan; tasarım dosyaları yüklenmiş ve ölçüleri makul olmalı. */
	public static function spec( $s, $type, $in ) {
		$t     = $s[ $type ];
		$token = preg_replace( '/[^a-f0-9]/', '', (string) ( $in['upload'] ?? '' ) );
		if ( ! $token || ! P3DP_Uploads::exists( $token ) ) {
			return new WP_Error( 'p3dp_upload', __( 'The design files could not be uploaded, please try again.', 'personalized-3d-prints' ) );
		}
		$um = P3DP_Uploads::meta( $token );
		if ( ( $um['type'] ?? '' ) !== $type || empty( $um['parts'] ) || empty( $um['bbox'] ) ) {
			return new WP_Error( 'p3dp_upload', __( 'The design files do not match this product. Please refresh the page and try again.', 'personalized-3d-prints' ) );
		}
		$text = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) ( $in['text'] ?? '' ) ) ) );
		if ( mb_strlen( $text, 'UTF-8' ) > (int) $t['max_chars'] ) {
			return new WP_Error( 'p3dp_long', sprintf( /* translators: %d: maximum number of characters */ __( 'The text can be at most %d characters.', 'personalized-3d-prints' ), (int) $t['max_chars'] ) );
		}
		$colors = P3DP_Core::sanitize_colors( $in['colors'] ?? '', count( self::color_roles( $type ) ) );
		if ( count( $colors ) < ( 'desklogo' === $type ? 3 : count( self::color_roles( $type ) ) ) ) {
			return new WP_Error( 'p3dp_colors', __( 'Please choose the colors.', 'personalized-3d-prints' ) );
		}
		$bb = array_map( 'floatval', $um['bbox'] );
		// Ölçü kontrolü: fiyat sabit olduğu için tasarım beklenen boyutu aşamaz.
		if ( 'deskdial' === $type ) {
			$g  = P3DP_Clock::face_grid( $s['deskphoto'], 'round' );
			$ok = abs( max( $bb[0], $bb[1] ) - $g['fw'] ) < 3 && $bb[2] <= $t['plate'] + $t['raise'] + 0.6;
		} else {
			$p    = $s['deskparts'];
			$long = ( 'deskanimal' === $type ? $t['height'] : max( $t['width'], $t['height'] ) ) + $p['base_depth'] + $p['dial'] + 30;
			$ok   = max( $bb[0], $bb[1] ) <= $long && $bb[2] <= max( $t['thick'] + $t['relief'], $p['base_height'] + 2 ) + 0.6;
		}
		if ( ! $ok ) {
			return new WP_Error( 'p3dp_upload', __( 'The design size does not match this product. Please refresh the page and try again.', 'personalized-3d-prints' ) );
		}
		$spec = array(
			'type'       => $type,
			'type_name'  => P3DP_Core::types()[ $type ],
			'size_cm'    => round( max( $bb[0], $bb[1] ) / 10, 1 ),
			'upload'     => $token,
			'text'       => $text,
			'colors'     => $colors,
			'source'     => 'desk',
			'unit_price' => (float) $t['price'],
			'total'      => (float) $t['price'],
		);
		if ( '' !== $text ) {
			$spec['font']      = P3DP_Core::font( $in );
			$spec['font_name'] = P3DP_Core::fonts()[ $spec['font'] ];
		}
		if ( 'deskanimal' === $type ) {
			$a = (string) ( $in['animal'] ?? '' );
			if ( ! isset( self::animals()[ $a ] ) ) {
				return new WP_Error( 'p3dp_animal', __( 'Please choose an animal.', 'personalized-3d-prints' ) );
			}
			$spec['animal']      = $a;
			$spec['animal_name'] = self::animals()[ $a ];
		}
		if ( 'desklogo' === $type && empty( $um['logo'] ) ) {
			return new WP_Error( 'p3dp_logo', __( 'Please upload your logo.', 'personalized-3d-prints' ) );
		}
		if ( 'deskdial' === $type ) {
			$spec['clock'] = $s['deskphoto']; // kasa ve ayak bu ölçülerle üretilir
			$spec['shape'] = 'round';
		} else {
			$spec['mech'] = self::mech( $s );
		}
		return $spec;
	}

	public static function color_roles( $type ) {
		if ( 'deskdial' === $type ) {
			return array( __( 'Segment 1', 'personalized-3d-prints' ), __( 'Segment 2', 'personalized-3d-prints' ), __( 'Segment 3', 'personalized-3d-prints' ), __( 'Numbers and text', 'personalized-3d-prints' ), __( 'Case and stand', 'personalized-3d-prints' ) );
		}
		if ( 'deskanimal' === $type ) {
			return array( __( 'Body', 'personalized-3d-prints' ), __( 'Light details and face', 'personalized-3d-prints' ), __( 'Dark details, numbers and name', 'personalized-3d-prints' ), __( 'Base', 'personalized-3d-prints' ) );
		}
		return array( __( 'Body and face', 'personalized-3d-prints' ), __( 'Base, text and numbers', 'personalized-3d-prints' ), __( 'Logo color 1', 'personalized-3d-prints' ), __( 'Logo color 2', 'personalized-3d-prints' ), __( 'Logo color 3', 'personalized-3d-prints' ) );
	}

	public static function visible_meta( $spec ) {
		$m = array( __( 'Product', 'personalized-3d-prints' ) => $spec['type_name'] );
		if ( ! empty( $spec['animal_name'] ) ) {
			$m[ __( 'Figure', 'personalized-3d-prints' ) ] = $spec['animal_name'];
		}
		if ( 'desklogo' === $spec['type'] ) {
			$meta              = P3DP_Uploads::meta( $spec['upload'] );
			$m[ __( 'Logo file', 'personalized-3d-prints' ) ] = $meta['logo_name'] ?? 'logo';
		}
		if ( '' !== $spec['text'] ) {
			$m[ 'desklogo' === $spec['type'] ? __( 'Text', 'personalized-3d-prints' ) : _x( 'Name', 'person name', 'personalized-3d-prints' ) ] = $spec['text'];
			if ( ! empty( $spec['font_name'] ) ) {
				$m[ __( 'Font', 'personalized-3d-prints' ) ] = $spec['font_name'];
			}
		}
		$roles = self::color_roles( $spec['type'] );
		$cs    = array();
		foreach ( $spec['colors'] as $i => $c ) {
			$cs[] = ( $roles[ $i ] ?? __( 'Color', 'personalized-3d-prints' ) . ' ' . ( $i + 1 ) ) . ': ' . P3DP_Core::color_name( $c ) . ' (' . strtoupper( $c ) . ')';
		}
		$m[ __( 'Colors', 'personalized-3d-prints' ) ] = implode( ', ', $cs );
		return $m;
	}

	/** Baskı ve montaj notu (ZIP içinde). */
	public static function notes( $spec ) {
		$t = '';
		if ( 'deskdial' === $spec['type'] ) {
			$c  = P3DP_Clock::normalize( $spec['clock'], P3DP_Clock::desk_defaults() );
			$t .= __( 'FACE: the parca-* files are combined in place (each color is a separate part; on a multi-head printer each goes to its own head). Print face up, 100% infill.
', 'personalized-3d-prints' );
			$t .= sprintf( /* translators: 1-3: movement size, 4: shaft hole, 5: face thickness (mm) */ __( 'MOVEMENT: quartz (assumed %1$s x %2$s x %3$s mm, shaft hole %4$s mm), AA battery. The face is %5$s mm thick.
', 'personalized-3d-prints' ), $c['mech_w'], $c['mech_h'], $c['mech_d'], $c['shaft'], P3DP_Core::settings()['deskdial']['plate'] + P3DP_Core::settings()['deskdial']['raise'] );
			$t .= __( 'Case and stand: case_round.stl and stand_round.stl (same as the photo desk clock), in the \'Case and stand\' color.
', 'personalized-3d-prints' );
			$t .= P3DP_Clock::print_notes( $c, false );
			return $t;
		}
		$p  = $spec['mech'] ?? self::mech( P3DP_Core::settings() );
		$t .= sprintf( /* translators: 1-3: movement size, 4: shaft (mm) */ __( 'MOVEMENT: standard square quartz (assumed %1$s x %2$s x %3$s mm, shaft %4$s mm), AA battery. Same as the photo desk clock.
', 'personalized-3d-prints' ), $p['mech_w'], $p['mech_h'], $p['mech_d'], $p['shaft'] );
		$t .= sprintf( /* translators: 1: grip rib size, 2: wall thickness (mm) */ __( 'BODY: print lying on its back (front up), no supports needed. Movement pocket at the back (with %1$s mm grip ribs at the edges), a %2$s mm wall with a shaft hole in front of it, and a face pocket at the front. Detail parts are combined in place with the body.
', 'personalized-3d-prints' ), $p['rib'] ?? 0, $p['wall'] ?? 0 );
		$t .= sprintf( /* translators: 1: diameter, 2: thickness, 3: relief (mm) */ __( 'FACE: the kadran-* parts (diameter %1$s mm, %2$s mm thick + %3$s mm relief) are printed face up and combined in place.
', 'personalized-3d-prints' ), $p['dial'], $p['dial_t'], $p['dial_raise'] );
		$t .= sprintf( /* translators: 1: slot depth, 2: clearance (mm) */ __( 'BASE: print as is. The flat bottom edge of the body sits in the %1$s mm slot in the base (%2$s mm clearance); glue it if needed.
', 'personalized-3d-prints' ), $p['slot'], $p['slot_fit'] );
		$t .= __( 'ASSEMBLY: 1) Seat the face in the pocket at the front of the body. 2) Push the movement into the pocket at the back with the shaft facing forward; the shaft comes out through the hole in the middle of the face. 3) Tighten the washer and nut: the face and the front wall of the body are clamped to the movement, which holds the movement in the body. Fit the hands. 4) Fit the body into the base.
', 'personalized-3d-prints' );
		if ( 'deskanimal' === $spec['type'] ) {
			$t .= __( 'CHILDREN\'S PRODUCT: do not use button cells. The product is decorative and not suitable for children under 3.
', 'personalized-3d-prints' );
		}
		return $t;
	}
}
