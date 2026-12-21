<?php
/**
 * Fotoğraflı duvar saati: şekiller, ölçüler, "3D boyama" (HueForge mantığı) yükseklik tablosu
 * ve baskı dosyalarının (ön yüz + kasa STL) üretilmesi.
 *
 * Ön yüz: fotoğrafın her noktası, üst üste basılan 4 filamentin (beyaz, açık gri, koyu gri, siyah)
 * o noktada vereceği tona göre bir yüksekliğe çevrilir. Yazıcı katman katman basarken belirli
 * yüksekliklerde filament değiştirir; ince yerler açık, kalın yerler koyu görünür.
 * Kasa: kenar + arka, tek renk. Ön yüz kasanın önündeki cebe oturur, arkada mekanizma penceresi vardır.
 *
 * Bütün ölçüler mm. x sağa, y yukarı, z öne (saatin yüzüne) doğru.
 */

defined( 'ABSPATH' ) || exit;

class P3DP_Clock {

	public static function shapes( $c = null ) {
		if ( $c && ! empty( $c['desk'] ) ) {
			return array(
				'round'  => __( 'Round', 'personalized-3d-prints' ),
				'sun'    => __( 'Sun (wavy)', 'personalized-3d-prints' ),
				'square' => __( 'Square', 'personalized-3d-prints' ),
			);
		}
		return array(
			'round'  => __( 'Round', 'personalized-3d-prints' ),
			'sun'    => __( 'Sun (wavy)', 'personalized-3d-prints' ),
			'square' => __( 'Square', 'personalized-3d-prints' ),
			'rect'   => __( 'Rectangle (landscape)', 'personalized-3d-prints' ),
			'rectv'  => __( 'Rectangle (portrait)', 'personalized-3d-prints' ),
		);
	}

	public static function hands() {
		return array(
			array( 'name' => __( 'Black', 'personalized-3d-prints' ), 'hex' => '#1c1c1c' ),
			array( 'name' => __( 'White', 'personalized-3d-prints' ), 'hex' => '#ffffff' ),
			array( 'name' => __( 'Gold', 'personalized-3d-prints' ), 'hex' => '#d4af37' ),
			array( 'name' => __( 'Silver', 'personalized-3d-prints' ), 'hex' => '#c0c0c0' ),
		);
	}

	public static function defaults() {
		return array(
			'price'      => 499,
			'size'       => 25,    // cm: yuvarlak çap, kare kenar, dikdörtgenin uzun kenarı
			'rect_short' => 18.75, // cm: dikdörtgenin kısa kenarı (4:3)
			'corner'     => 8,     // mm: kare/dikdörtgen köşe yuvarlatma
			'waves'      => 24,    // güneş: dalga sayısı
			'wave'       => 4,     // güneş: dalga derinliği (mm)
			'wall'       => 3,     // mm: önden görünen kasa çerçevesi
			'clearance'  => 0.3,   // mm: ön yüz ile kasa cebi arası boşluk
			'ledge'      => 4,     // mm: ön yüzün oturduğu iç basamak genişliği
			'lip'        => 1.6,   // mm: cep derinliği (ön yüzün kenarını saran kısım)
			'back'       => 2,     // mm: arka duvar kalınlığı
			'depth'      => 24,    // mm: iç derinlik (mekanizma için)
			'mech_w'     => 56,    // mm: mekanizma gövdesi (VARSAYIM: piyasadaki standart kare kuvars, 1 kalem pil)
			'mech_h'     => 56,
			'mech_d'     => 16,
			'mech_off'   => 0,     // mm: mili gövde merkezinin ne kadar üstünde
			'fit'        => 0.4,   // mm: mekanizma ile yuva arası boşluk (her kenarda, sıkı geçme)
			'sleeve'     => 2,     // mm: mekanizma yuvasının duvar kalınlığı
			'shaft'      => 8,     // mm: ön yüzdeki mil deliği
			'cell'       => 0.4,   // mm: ön yüz çözünürlüğü
			'layer'      => 0.08,  // mm: katman yüksekliği
			'top'        => 3.04,  // mm: ön yüzün en kalın yeri
			// Masa saati: arkadaki ayak. Ayağın dili mekanizma yuvasının altındaki kanala girer.
			'desk'       => 0,
			'leg'        => 0,
			'leg_w'      => 12,    // mm: ayak genişliği
			'leg_t'      => 4,     // mm: ayak kalınlığı
			'leg_ins'    => 10,    // mm: dilin kanala giren boyu
			'leg_gap'    => 4,     // mm: kasanın arkasından çıktıktan sonra düz kısım
			'leg_fit'    => 0.2,   // mm: kanal boşluğu
			'tilt'       => 15,    // derece: saatin arkaya yatma açısı
			'leg_angle'  => 25,    // derece: ayağın dikeyle açısı
			'filaments'  => array(
				array( 'name' => __( 'White', 'personalized-3d-prints' ), 'hex' => '#f2f2ee', 'td' => 2.6, 'from' => 0 ),
				array( 'name' => __( 'Light gray', 'personalized-3d-prints' ), 'hex' => '#a8aaad', 'td' => 1.8, 'from' => 1.2 ),
				array( 'name' => __( 'Dark gray', 'personalized-3d-prints' ), 'hex' => '#5b5e63', 'td' => 1.0, 'from' => 1.6 ),
				array( 'name' => __( 'Black', 'personalized-3d-prints' ), 'hex' => '#1c1c1c', 'td' => 0.6, 'from' => 2.16 ),
			),
		);
	}

	/**
	 * Fotoğraflı masa saati: duvar saatinin küçük hali + arka ayak. Mekanizma VARSAYIMI: mini kuvars
	 * 56 x 56 x 16 mm, 8 mm mil (panelden değişir).
	 */
	public static function desk_defaults() {
		return array_merge(
			self::defaults(),
			array(
				'price'    => 449,
				'size'     => 15,
				'corner'   => 6,
				'waves'    => 20,
				'wave'     => 3,
				'wall'     => 2.5,
				'ledge'    => 3,
				'lip'      => 1.6,
				'back'     => 2,
				'depth'    => 16,
				'mech_w'   => 56,
				'mech_h'   => 56,
				'mech_d'   => 16,
				'mech_off' => 0,
				'desk'     => 1,
				'leg'      => 1,
			)
		);
	}

	/** Kayıtlı ayarları varsayılanlarla birleştirir. */
	public static function normalize( $c, $d = null ) {
		$d = $d ? $d : ( ! empty( $c['desk'] ) ? self::desk_defaults() : self::defaults() );
		$c = is_array( $c ) ? $c : array();
		$o = array();
		foreach ( $d as $k => $v ) {
			if ( 'filaments' === $k ) {
				$f = array();
				foreach ( (array) ( $c['filaments'] ?? array() ) as $i => $x ) {
					if ( $i > 3 || ! is_array( $x ) || ! preg_match( '/^#[0-9a-fA-F]{6}$/', (string) ( $x['hex'] ?? '' ) ) ) {
						continue;
					}
					$f[] = array(
						'name' => sanitize_text_field( (string) ( $x['name'] ?? '' ) ),
						'hex'  => strtolower( $x['hex'] ),
						'td'   => max( 0.05, (float) ( $x['td'] ?? 1 ) ),
						'from' => max( 0, (float) ( $x['from'] ?? 0 ) ),
					);
				}
				if ( 4 !== count( $f ) ) {
					$f = $v;
				}
				$f[0]['from'] = 0;
				usort(
					$f,
					function ( $a, $b ) {
						return $a['from'] <=> $b['from'];
					}
				);
				$o[ $k ] = $f;
			} else {
				$o[ $k ] = isset( $c[ $k ] ) && is_numeric( $c[ $k ] ) ? (float) $c[ $k ] : (float) $v;
			}
		}
		// Mantıksız ya da sunucuyu zorlayacak değerlere karşı sınırlar.
		$lim = array(
			'price' => array( 0, 100000 ), 'size' => array( 5, 27 ), 'rect_short' => array( 3, 27 ), 'corner' => array( 0, 50 ),
			'wave' => array( 0, 15 ), 'wall' => array( 1, 15 ), 'clearance' => array( 0, 2 ), 'ledge' => array( 1, 30 ),
			'lip' => array( 0, 10 ), 'back' => array( 0.8, 10 ), 'depth' => array( 5, 80 ), 'mech_w' => array( 10, 200 ),
			'mech_h' => array( 10, 200 ), 'mech_d' => array( 3, 80 ), 'mech_off' => array( -60, 60 ), 'fit' => array( 0, 3 ), 'sleeve' => array( 1, 6 ),
			'shaft' => array( 3, 20 ), 'top' => array( 0.5, 10 ),
			'leg_w' => array( 6, 30 ), 'leg_t' => array( 2.5, 8 ), 'leg_ins' => array( 4, 30 ), 'leg_gap' => array( 1, 20 ),
			'leg_fit' => array( 0, 1 ), 'tilt' => array( 5, 30 ), 'leg_angle' => array( 10, 45 ),
		);
		$o['desk'] = $d['desk'];
		$o['leg']  = $d['leg'];
		foreach ( $lim as $k => $r ) {
			$o[ $k ] = min( $r[1], max( $r[0], $o[ $k ] ) );
		}
		$o['rect_short'] = min( $o['size'], $o['rect_short'] );
		foreach ( $o['filaments'] as $i => $f ) {
			$o['filaments'][ $i ]['td']   = min( 20, $f['td'] );
			$o['filaments'][ $i ]['from'] = min( 10, $f['from'] );
		}
		$o['cell']  = min( 1, max( 0.3, $o['cell'] ) );
		$o['layer'] = min( 0.3, max( 0.04, $o['layer'] ) );
		$o['top']   = max( $o['filaments'][3]['from'] + $o['layer'], $o['top'] );
		$o['waves'] = min( 96, max( 4, round( $o['waves'] ) ) );
		return $o;
	}

	/* ---------- Şekil ---------- */

	/** Dış ölçünün yarısı [a, b] (mm). */
	public static function outer_half( $c, $shape ) {
		$l = $c['size'] * 5;
		$s = $c['rect_short'] * 5;
		if ( 'rect' === $shape ) {
			return array( $l, $s );
		}
		if ( 'rectv' === $shape ) {
			return array( $s, $l );
		}
		return array( $l, $l );
	}

	public static function is_box( $shape ) {
		return in_array( $shape, array( 'square', 'rect', 'rectv' ), true );
	}

	/** Güneş şeklinin dış yarıçapı. */
	private static function sun_r( $c, $theta ) {
		$r = $c['size'] * 5;
		return $r - $c['wave'] + $c['wave'] * cos( $c['waves'] * $theta );
	}

	/** (x, y) noktası, dış kenardan $inset mm içeride kalan şeklin içinde mi? */
	public static function inside( $c, $shape, $x, $y, $inset ) {
		if ( 'round' === $shape ) {
			return $x * $x + $y * $y <= pow( $c['size'] * 5 - $inset, 2 );
		}
		if ( 'sun' === $shape ) {
			return sqrt( $x * $x + $y * $y ) <= self::sun_r( $c, atan2( $y, $x ) ) - $inset;
		}
		list( $a, $b ) = self::outer_half( $c, $shape );
		$a  -= $inset;
		$b  -= $inset;
		$r   = max( 0, $c['corner'] - $inset );
		$ax  = abs( $x );
		$ay  = abs( $y );
		if ( $ax > $a || $ay > $b ) {
			return false;
		}
		$qx = $ax - ( $a - $r );
		$qy = $ay - ( $b - $r );
		return $qx <= 0 || $qy <= 0 || $qx * $qx + $qy * $qy <= $r * $r;
	}

	/** Merkezden $theta yönünde, $inset mm içerideki kenara uzaklık. */
	public static function radius( $c, $shape, $theta, $inset ) {
		if ( 'round' === $shape ) {
			return $c['size'] * 5 - $inset;
		}
		if ( 'sun' === $shape ) {
			return self::sun_r( $c, $theta ) - $inset;
		}
		$cx = cos( $theta );
		$cy = sin( $theta );
		$lo = 0;
		$hi = $c['size'] * 10;
		for ( $i = 0; $i < 40; $i++ ) {
			$m = ( $lo + $hi ) / 2;
			if ( self::inside( $c, $shape, $m * $cx, $m * $cy, $inset ) ) {
				$lo = $m;
			} else {
				$hi = $m;
			}
		}
		return $lo;
	}

	/** Ön yüzün kenardan içeri payı. */
	public static function face_inset( $c ) {
		return $c['wall'] + $c['clearance'];
	}

	/** Ön yüz piksel ızgarası: W x H nokta, aralık cell mm. Tarayıcı aynı ölçüde gri resim yükler. */
	public static function face_grid( $c, $shape ) {
		list( $a, $b ) = self::outer_half( $c, $shape );
		$in = self::face_inset( $c );
		$fw = 2 * ( $a - $in );
		$fh = 2 * ( $b - $in );
		return array(
			'w'    => (int) ceil( $fw / $c['cell'] ) + 1,
			'h'    => (int) ceil( $fh / $c['cell'] ) + 1,
			'cell' => $c['cell'],
			'fw'   => round( $fw, 2 ),
			'fh'   => round( $fh, 2 ),
		);
	}

	/**
	 * Mekanizma yuvası (arka pencere = yuvanın içi): [yarı genişlik, yarı yükseklik, merkez y].
	 * Yuva, arka duvardan ön yüzün arkasına kadar uzanan dikdörtgen bir kovandır. Mekanizma arkadan
	 * sıkı geçmeyle içine itilir, ön yüzüne dayanır; mil ön yüzdeki delikten çıkar ve somunla sıkılır.
	 */
	public static function window( $c, $extra = 0 ) {
		return array( $c['mech_w'] / 2 + $c['fit'] + $extra, $c['mech_h'] / 2 + $c['fit'] + $extra, -$c['mech_off'] );
	}

	/** Toplam ölçü: [genişlik, yükseklik, derinlik] mm. */
	public static function dims( $c, $shape ) {
		list( $a, $b ) = self::outer_half( $c, $shape );
		return array( round( 2 * $a, 1 ), round( 2 * $b, 1 ), round( $c['back'] + $c['depth'] + $c['lip'], 1 ) );
	}

	/* ---------- 3D boyama (filament katmanları) ---------- */

	public static function hex_rgb( $hex ) {
		$h = ltrim( $hex, '#' );
		return array( hexdec( substr( $h, 0, 2 ) ) / 255, hexdec( substr( $h, 2, 2 ) ) / 255, hexdec( substr( $h, 4, 2 ) ) / 255 );
	}

	/**
	 * Yüksekliği $h olan noktanın önden görünen rengi. Her filament, kalınlığı TD (geçirgenlik
	 * mesafesi) kadar olunca alttakini tamamen örter; daha incede alttakiyle karışır.
	 */
	public static function composite( $c, $h ) {
		$f   = $c['filaments'];
		$col = self::hex_rgb( $f[0]['hex'] );
		for ( $k = 1; $k < 4; $k++ ) {
			$end = $k < 3 ? $f[ $k + 1 ]['from'] : INF;
			$t   = max( 0, min( $h, $end ) - $f[ $k ]['from'] );
			if ( $t <= 0 ) {
				break;
			}
			$al = min( 1, $t / $f[ $k ]['td'] );
			$fc = self::hex_rgb( $f[ $k ]['hex'] );
			for ( $i = 0; $i < 3; $i++ ) {
				$col[ $i ] = $col[ $i ] * ( 1 - $al ) + $fc[ $i ] * $al;
			}
		}
		return $col;
	}

	/** Gri değer (0 siyah - 255 beyaz) → ön yüz yüksekliği (mm, katmana yuvarlı). */
	public static function lut( $c ) {
		$layer = $c['layer'];
		$min   = round( $c['filaments'][1]['from'] / $layer ) * $layer;
		$lv    = array();
		for ( $n = 0; ; $n++ ) {
			$h = $min + $n * $layer;
			if ( $h > $c['top'] + 1e-6 ) {
				break;
			}
			$rgb  = self::composite( $c, $h );
			$lv[] = array( round( $h, 3 ), 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2] );
		}
		$lmax = $lv[0][1];
		$lmin = $lv[ count( $lv ) - 1 ][1];
		$out  = array();
		for ( $g = 0; $g < 256; $g++ ) {
			$target = $lmin + ( $g / 255 ) * ( $lmax - $lmin );
			$best   = 0;
			$bd     = INF;
			foreach ( $lv as $i => $l ) {
				$d = abs( $l[1] - $target );
				if ( $d < $bd ) {
					$bd   = $d;
					$best = $i;
				}
			}
			$out[] = $lv[ $best ][0];
		}
		return $out;
	}

	/** Baskı notu: hangi yükseklikte hangi filamente geçilir. */
	public static function print_notes( $c, $face = true ) {
		$f = $c['filaments'];
		$t = '';
		if ( ! $face ) {
			return self::case_notes( $c );
		}
		$t = sprintf( /* translators: 1: layer height, 2: first layer height, 3: maximum thickness (mm) */ __( 'FACE (3D painting)
Layer height %1$s mm (first layer %2$s mm), 100%% infill, 2-3 walls.
Print face up without changing the scale. Maximum thickness %3$s mm.
', 'personalized-3d-prints' ), self::n( $c['layer'] ), self::n( 2 * $c['layer'] ), self::n( max( self::lut( $c ) ) ) );
		$t .= sprintf( /* translators: 1: filament name, 2: color code */ __( 'Filament 1 (%1$s %2$s): starts at 0 mm.
', 'personalized-3d-prints' ), $f[0]['name'], $f[0]['hex'] );
		for ( $k = 1; $k < 4; $k++ ) {
			$t .= sprintf( /* translators: 1: filament number, 2: filament name, 3: color code, 4: height in mm */ __( 'Filament %1$d (%2$s %3$s): switch at the first layer above %4$s mm.
', 'personalized-3d-prints' ), $k + 1, $f[ $k ]['name'], $f[ $k ]['hex'], self::n( $f[ $k ]['from'] ) );
		}
		$t .= __( 'Snapmaker U1 / Orca: after slicing, right-click that layer on the layer slider and choose the matching head with "Change filament".
', 'personalized-3d-prints' );
		return $t . self::case_notes( $c );
	}

	private static function case_notes( $c ) {
		$t = sprintf( /* translators: 1: pocket width, 2: pocket height, 3: depth, 4: clearance, 5: shaft hole (all mm) */ __( '
CASE
Print with the back on the bed, no supports needed. Movement pocket (inside) %1$s x %2$s mm, depth %3$s mm.
ASSEMBLY: 1) Seat the face in the pocket at the front of the case (%4$s mm clearance at the edges); glue at the edge if needed.
2) Push the movement into the pocket at the back with the shaft facing forward; the pocket holds it tightly at the sides and the movement rests against the back of the face.
3) The shaft comes out through the %5$s mm hole in the face: tighten the washer and nut, then fit the hands. The movement is held between the pocket and the nut. If it is loose, reduce the pocket clearance in the settings.
', 'personalized-3d-prints' ), self::n( $c['mech_w'] + 2 * $c['fit'] ), self::n( $c['mech_h'] + 2 * $c['fit'] ), self::n( $c['depth'] ), self::n( $c['clearance'] ), self::n( $c['shaft'] ) );
		if ( ! empty( $c['leg'] ) ) {
			$t .= sprintf( /* translators: 1: insertion length in mm, 2: tilt in degrees */ __( '
STAND
Print on its side (wide face on the bed), no supports needed. Push the straight tab of the stand %1$s mm into the slot at the back of the case (just below the movement pocket); fit the movement after the stand. The clock leans back %2$s degrees.
', 'personalized-3d-prints' ), self::n( $c['leg_ins'] ), self::n( $c['tilt'] ) );
		}
		return $t;
	}

	private static function n( $v ) {
		return rtrim( rtrim( number_format( (float) $v, 2, '.', '' ), '0' ), '.' );
	}

	/* ---------- STL üretimi ---------- */

	/** Binary STL yazıcı (dosyaya, parça parça). */
	private static function stl_open( $path ) {
		$fh = fopen( $path, 'wb' ); // phpcs:ignore
		fwrite( $fh, str_pad( 'Personalized 3D Prints - clock', 80, ' ' ) . pack( 'V', 0 ) ); // phpcs:ignore
		return array( 'fh' => $fh, 'n' => 0, 'buf' => '' );
	}

	private static function tri( &$w, $a, $b, $c ) {
		$ux = $b[0] - $a[0];
		$uy = $b[1] - $a[1];
		$uz = $b[2] - $a[2];
		$vx = $c[0] - $a[0];
		$vy = $c[1] - $a[1];
		$vz = $c[2] - $a[2];
		$nx = $uy * $vz - $uz * $vy;
		$ny = $uz * $vx - $ux * $vz;
		$nz = $ux * $vy - $uy * $vx;
		$l  = sqrt( $nx * $nx + $ny * $ny + $nz * $nz );
		if ( $l < 1e-12 ) {
			return; // dejenere üçgen
		}
		$w['buf'] .= pack( 'g12', $nx / $l, $ny / $l, $nz / $l, $a[0], $a[1], $a[2], $b[0], $b[1], $b[2], $c[0], $c[1], $c[2] ) . "\0\0";
		$w['n']++;
		if ( strlen( $w['buf'] ) > 1 << 20 ) {
			fwrite( $w['fh'], $w['buf'] ); // phpcs:ignore
			$w['buf'] = '';
		}
	}

	private static function quad( &$w, $a, $b, $c, $d ) {
		self::tri( $w, $a, $b, $c );
		self::tri( $w, $a, $c, $d );
	}

	private static function stl_close( &$w ) {
		fwrite( $w['fh'], $w['buf'] ); // phpcs:ignore
		fseek( $w['fh'], 80 );
		fwrite( $w['fh'], pack( 'V', $w['n'] ) ); // phpcs:ignore
		fclose( $w['fh'] ); // phpcs:ignore
		return $w['n'];
	}

	/**
	 * Ön yüz STL'si: gri resimden (face.png) yükseklik alanı. Alt yüz düz (z=0), üst yüz resim.
	 * Şeklin dışı ve mil deliği boş bırakılır. Kenarlar dik duvarla kapatılır (kapalı, su geçirmez model).
	 */
	public static function face_stl( $c, $shape, $png, $out ) {
		$g  = self::face_grid( $c, $shape );
		$im = @imagecreatefrompng( $png ); // phpcs:ignore
		if ( ! $im ) {
			return new WP_Error( 'p3dp_face', __( 'The face image could not be read.', 'personalized-3d-prints' ) );
		}
		if ( ! imageistruecolor( $im ) ) {
			imagepalettetotruecolor( $im );
		}
		$W = $g['w'];
		$H = $g['h'];
		if ( imagesx( $im ) !== $W || imagesy( $im ) !== $H ) {
			return new WP_Error( 'p3dp_face', __( 'The face image size does not match this shape.', 'personalized-3d-prints' ) );
		}
		$lut  = self::lut( $c );
		$cell = $g['cell'];
		$x0   = -( $W - 1 ) * $cell / 2;
		$y0   = ( $H - 1 ) * $cell / 2;
		$in   = self::face_inset( $c );
		$hole = pow( $c['shaft'] / 2, 2 );

		// Nokta yükseklikleri ve maske (şeklin içinde, deliğin dışında).
		$z  = array();
		$ok = array();
		for ( $j = 0; $j < $H; $j++ ) {
			$y = $y0 - $j * $cell;
			for ( $i = 0; $i < $W; $i++ ) {
				$x   = $x0 + $i * $cell;
				$k   = $j * $W + $i;
				$ok[ $k ] = self::inside( $c, $shape, $x, $y, $in ) && $x * $x + $y * $y >= $hole;
				$rgb = imagecolorat( $im, $i, $j );
				$gr  = (int) round( 0.2126 * ( ( $rgb >> 16 ) & 255 ) + 0.7152 * ( ( $rgb >> 8 ) & 255 ) + 0.0722 * ( $rgb & 255 ) );
				$z[ $k ] = $lut[ max( 0, min( 255, $gr ) ) ];
			}
		}
		imagedestroy( $im );

		// Hücre: dört köşesi de içerideyse dolu.
		$cellok = array();
		for ( $j = 0; $j < $H - 1; $j++ ) {
			for ( $i = 0; $i < $W - 1; $i++ ) {
				$k = $j * $W + $i;
				$cellok[ $j * ( $W - 1 ) + $i ] = $ok[ $k ] && $ok[ $k + 1 ] && $ok[ $k + $W ] && $ok[ $k + $W + 1 ];
			}
		}
		$filled = function ( $i, $j ) use ( $cellok, $W, $H ) {
			return $i >= 0 && $j >= 0 && $i < $W - 1 && $j < $H - 1 && $cellok[ $j * ( $W - 1 ) + $i ];
		};

		$w = self::stl_open( $out );
		for ( $j = 0; $j < $H - 1; $j++ ) {
			$ya = $y0 - $j * $cell;
			$yb = $ya - $cell;
			for ( $i = 0; $i < $W - 1; $i++ ) {
				if ( ! $cellok[ $j * ( $W - 1 ) + $i ] ) {
					continue;
				}
				$xa  = $x0 + $i * $cell;
				$xb  = $xa + $cell;
				$k   = $j * $W + $i;
				$t00 = array( $xa, $ya, $z[ $k ] );
				$t10 = array( $xb, $ya, $z[ $k + 1 ] );
				$t01 = array( $xa, $yb, $z[ $k + $W ] );
				$t11 = array( $xb, $yb, $z[ $k + $W + 1 ] );
				$b00 = array( $xa, $ya, 0 );
				$b10 = array( $xb, $ya, 0 );
				$b01 = array( $xa, $yb, 0 );
				$b11 = array( $xb, $yb, 0 );
				// Üst (önden bakınca saat yönünün tersi) ve alt yüz.
				self::tri( $w, $t00, $t01, $t11 );
				self::tri( $w, $t00, $t11, $t10 );
				self::tri( $w, $b00, $b11, $b01 );
				self::tri( $w, $b00, $b10, $b11 );
				// Kenar duvarları: komşu hücre boşsa.
				if ( ! $filled( $i - 1, $j ) ) {
					self::quad( $w, $b00, $b01, $t01, $t00 );
				}
				if ( ! $filled( $i + 1, $j ) ) {
					self::quad( $w, $b11, $b10, $t10, $t11 );
				}
				if ( ! $filled( $i, $j - 1 ) ) {
					self::quad( $w, $b10, $b00, $t00, $t10 );
				}
				if ( ! $filled( $i, $j + 1 ) ) {
					self::quad( $w, $b01, $b11, $t11, $t01 );
				}
			}
		}
		return self::stl_close( $w );
	}

	/** Ayak kanalı (yuvanın alt kenarında, ortada): [yarı genişlik, derinlik]. Ayak yoksa [0, 0]. */
	public static function notch( $c ) {
		if ( empty( $c['leg'] ) ) {
			return array( 0, 0 );
		}
		return array( $c['leg_w'] / 2 + $c['leg_fit'], $c['leg_t'] + 2 * $c['leg_fit'] );
	}

	/**
	 * Yuvanın içi ($sleeve=false; altta ayak kanalıyla) ya da dışı ($sleeve=true) çokgen olarak,
	 * saat yönünün tersine. İkisi de merkezden (mil) bakınca yıldız biçimli: her ışın kenarı bir kez keser.
	 */
	public static function window_poly( $c, $sleeve = false ) {
		list( $hw, $hh, $cy ) = self::window( $c );
		list( $nw, $nd )      = self::notch( $c );
		$bot = $cy - $hh;
		if ( $sleeve ) {
			$e = $c['sleeve'];
			return array( array( -$hw - $e, $bot - $nd - $e ), array( $hw + $e, $bot - $nd - $e ), array( $hw + $e, $cy + $hh + $e ), array( -$hw - $e, $cy + $hh + $e ) );
		}
		$p = array( array( -$hw, $bot ) );
		if ( $nd > 0 ) {
			array_push( $p, array( -$nw, $bot ), array( -$nw, $bot - $nd ), array( $nw, $bot - $nd ), array( $nw, $bot ) );
		}
		array_push( $p, array( $hw, $bot ), array( $hw, $cy + $hh ), array( -$hw, $cy + $hh ) );
		return $p;
	}

	/** Merkezden $theta yönündeki ışının (yıldız biçimli) çokgeni kestiği uzaklık. */
	public static function poly_r( $poly, $theta ) {
		$dx   = cos( $theta );
		$dy   = sin( $theta );
		$best = INF;
		$n    = count( $poly );
		for ( $i = 0; $i < $n; $i++ ) {
			$a   = $poly[ $i ];
			$b   = $poly[ ( $i + 1 ) % $n ];
			$ex  = $b[0] - $a[0];
			$ey  = $b[1] - $a[1];
			$den = $dx * $ey - $dy * $ex;
			if ( abs( $den ) < 1e-12 ) {
				continue;
			}
			$t = ( $a[0] * $ey - $a[1] * $ex ) / $den;
			$u = ( $a[0] * $dy - $a[1] * $dx ) / $den;
			if ( $t > 1e-9 && $u >= -1e-9 && $u <= 1 + 1e-9 && $t < $best ) {
				$best = $t;
			}
		}
		return $best;
	}

	/** Kasa açıları: düzgün aralık + pencere köşeleri (keskin köşe için). */
	private static function angles( $c, $shape ) {
		$n = 'sun' === $shape ? max( 720, (int) $c['waves'] * 32 ) : 720;
		$a = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$a[] = 2 * M_PI * $i / $n;
		}
		foreach ( array_merge( self::window_poly( $c ), self::window_poly( $c, true ) ) as $p ) {
			$t   = atan2( $p[1], $p[0] );
			$a[] = $t < 0 ? $t + 2 * M_PI : $t;
		}
		sort( $a );
		$u = array();
		foreach ( $a as $t ) {
			if ( ! $u || $t - end( $u ) > 1e-7 ) {
				$u[] = $t;
			}
		}
		return $u;
	}

	/** Kasa geometrisinin profil halkaları (her açı için yarıçaplar). */
	public static function case_rings( $c, $shape ) {
		$ang = self::angles( $c, $shape );
		$wp  = self::window_poly( $c );
		$sp  = self::window_poly( $c, true );
		$r   = array( 'o' => array(), 'p' => array(), 'i' => array(), 's' => array(), 'w' => array() );
		foreach ( $ang as $t ) {
			$r['o'][] = self::radius( $c, $shape, $t, 0 );
			$r['p'][] = self::radius( $c, $shape, $t, $c['wall'] );
			$r['i'][] = self::radius( $c, $shape, $t, $c['wall'] + $c['ledge'] );
			$r['s'][] = self::poly_r( $sp, $t );
			$r['w'][] = self::poly_r( $wp, $t );
		}
		return array( $ang, $r );
	}

	/** Pencerenin iç boşluğa sığıp sığmadığı (ayar kontrolü). */
	public static function check( $c ) {
		$err = array();
		foreach ( self::shapes( $c ) as $sh => $sname ) {
			list( , $r ) = self::case_rings( $c, $sh );
			foreach ( $r['s'] as $i => $rs ) {
				if ( $rs > $r['i'][ $i ] - 1 ) {
					/* translators: %s: shape name */
					$err[] = sprintf( __( '%s: the movement pocket does not fit inside the case.', 'personalized-3d-prints' ), $sname );
					break;
				}
			}
		}
		if ( $c['mech_d'] > $c['depth'] ) {
			$err[] = __( 'The movement is deeper than the inner depth.', 'personalized-3d-prints' );
		}
		return $err;
	}

	/**
	 * Kasa STL'si (z=0 arka yüz, tablaya gelir). Profil: arka duvar (pencereli), iç boşluk, ön yüzün
	 * oturduğu basamak ve ön yüzü saran cep.
	 */
	public static function case_stl( $c, $shape, $out ) {
		list( $ang, $r ) = self::case_rings( $c, $shape );
		$B  = $c['back'];
		$Z1 = $B + $c['depth'];
		$Z2 = $Z1 + $c['lip'];
		$n  = count( $ang );
		$P  = function ( $ring, $k, $z ) use ( $ang, $r ) {
			return array( $r[ $ring ][ $k ] * cos( $ang[ $k ] ), $r[ $ring ][ $k ] * sin( $ang[ $k ] ), $z );
		};
		$w = self::stl_open( $out );
		for ( $k = 0; $k < $n; $k++ ) {
			$q = ( $k + 1 ) % $n;
			// Yatay halkalar: +z'ye bakan (iç → dış, açı artarak) ve -z'ye bakan.
			$up = function ( $ri, $ro, $z ) use ( &$w, $P, $k, $q ) {
				self::quad( $w, $P( $ri, $k, $z ), $P( $ro, $k, $z ), $P( $ro, $q, $z ), $P( $ri, $q, $z ) );
			};
			$down = function ( $ri, $ro, $z ) use ( &$w, $P, $k, $q ) {
				self::quad( $w, $P( $ri, $k, $z ), $P( $ri, $q, $z ), $P( $ro, $q, $z ), $P( $ro, $k, $z ) );
			};
			$out_wall = function ( $ring, $z0, $z1 ) use ( &$w, $P, $k, $q ) {
				self::quad( $w, $P( $ring, $k, $z0 ), $P( $ring, $q, $z0 ), $P( $ring, $q, $z1 ), $P( $ring, $k, $z1 ) );
			};
			$in_wall = function ( $ring, $z0, $z1 ) use ( &$w, $P, $k, $q ) {
				self::quad( $w, $P( $ring, $k, $z0 ), $P( $ring, $k, $z1 ), $P( $ring, $q, $z1 ), $P( $ring, $q, $z0 ) );
			};
			$down( 'w', 'o', 0 );      // arka dış yüz
			$up( 's', 'i', $B );       // arka iç yüz (yuva ile kenar arası)
			$up( 'w', 's', $Z1 );      // yuvanın üstü: ön yüzün arkasına dayanır
			$up( 'i', 'p', $Z1 );      // ön yüzün oturduğu basamak
			$up( 'p', 'o', $Z2 );      // önden görünen çerçeve
			$out_wall( 'o', 0, $Z2 );  // dış kenar
			$in_wall( 'p', $Z1, $Z2 ); // cep duvarı
			$in_wall( 'i', $B, $Z1 );  // iç boşluk duvarı
			$out_wall( 's', $B, $Z1 ); // yuvanın dış duvarı
			$in_wall( 'w', 0, $Z1 );   // yuvanın içi (mekanizma buraya oturur)
		}
		return self::stl_close( $w );
	}

	/* ---------- Masa saati ayağı ---------- */

	/**
	 * Ayak profili (yandan): u saatin arka yüzü boyunca en alt noktadan yukarı, v arka yüzden geriye (mm).
	 * Dil kanala girer (v<0), arkadan leg_gap kadar düz çıkar, sonra masaya iner; ucu masaya paralel kesilir.
	 * Dönen çokgen saat yönünün tersine; ayak bu profilin leg_w kalınlığında düz basılmış halidir.
	 */
	public static function leg_poly( $c, $shape ) {
		list( , $hh, $cy ) = self::window( $c );
		list( , $b )       = self::outer_half( $c, $shape );
		$ut  = ( $cy - $hh ) - ( $c['leg_t'] / 2 + $c['leg_fit'] ) + $b; // dilin ortası, alttan
		$a   = deg2rad( $c['tilt'] );
		$h   = $c['leg_t'] / 2;
		$A   = array( $ut, -$c['leg_ins'] );
		$E   = array( $ut, $c['leg_gap'] );
		// Dünyada: y yukarı, z geri. E'nin yeri; ayak ucu E'nin leg_angle kadar gerisinde masaya iner.
		$ey  = $E[0] * cos( $a ) - $E[1] * sin( $a );
		$ez  = $E[0] * sin( $a ) + $E[1] * cos( $a );
		$k   = $ez + $ey * tan( deg2rad( $c['leg_angle'] ) );
		$F   = array( $k * sin( $a ), $k * cos( $a ) );
		$d2  = array( $F[0] - $E[0], $F[1] - $E[1] );
		$l2  = hypot( $d2[0], $d2[1] );
		$n2  = array( $d2[1] / $l2, -$d2[0] / $l2 );
		if ( $n2[0] < 0 ) {
			$n2 = array( -$n2[0], -$n2[1] );
		}
		$T   = array( sin( $a ), cos( $a ) ); // masa doğrultusu
		$isect = function ( $p, $d, $q, $e ) {
			$den = $d[0] * $e[1] - $d[1] * $e[0];
			$t   = ( ( $q[0] - $p[0] ) * $e[1] - ( $q[1] - $p[1] ) * $e[0] ) / $den;
			return array( $p[0] + $t * $d[0], $p[1] + $t * $d[1] );
		};
		$pts = array();
		foreach ( array( 1, -1 ) as $sg ) {
			$p1 = array( $A[0] + $sg * $h, $A[1] );
			$p2 = array( $E[0] + $sg * $h * $n2[0], $E[1] + $sg * $h * $n2[1] );
			$m  = $isect( $p1, array( 0, 1 ), $p2, $d2 );
			$f  = $isect( $p2, $d2, array( 0, 0 ), $T );
			$pts[ $sg ] = array( $p1, $m, $f );
		}
		$poly = array( $pts[1][0], $pts[1][1], $pts[1][2], $pts[-1][2], $pts[-1][1], $pts[-1][0] );
		$area = 0;
		for ( $i = 0; $i < 6; $i++ ) {
			$p     = $poly[ $i ];
			$q     = $poly[ ( $i + 1 ) % 6 ];
			$area += $p[0] * $q[1] - $q[0] * $p[1];
		}
		return $area < 0 ? array_reverse( $poly ) : $poly;
	}

	/** Basit çokgeni üçgenlere böler (kulak kırpma). Çokgen saat yönünün tersine olmalı. */
	public static function triangulate( $poly ) {
		$idx = array_keys( $poly );
		$out = array();
		$guard = 0;
		while ( count( $idx ) > 3 && $guard++ < 1000 ) {
			$n = count( $idx );
			for ( $i = 0; $i < $n; $i++ ) {
				$a = $poly[ $idx[ ( $i + $n - 1 ) % $n ] ];
				$b = $poly[ $idx[ $i ] ];
				$c = $poly[ $idx[ ( $i + 1 ) % $n ] ];
				if ( ( $b[0] - $a[0] ) * ( $c[1] - $a[1] ) - ( $b[1] - $a[1] ) * ( $c[0] - $a[0] ) <= 1e-9 ) {
					continue; // içbükey köşe
				}
				$ok = true;
				foreach ( $idx as $j ) {
					$p = $poly[ $j ];
					if ( $p === $a || $p === $b || $p === $c ) {
						continue;
					}
					$s1 = ( $b[0] - $a[0] ) * ( $p[1] - $a[1] ) - ( $b[1] - $a[1] ) * ( $p[0] - $a[0] );
					$s2 = ( $c[0] - $b[0] ) * ( $p[1] - $b[1] ) - ( $c[1] - $b[1] ) * ( $p[0] - $b[0] );
					$s3 = ( $a[0] - $c[0] ) * ( $p[1] - $c[1] ) - ( $a[1] - $c[1] ) * ( $p[0] - $c[0] );
					if ( $s1 >= 0 && $s2 >= 0 && $s3 >= 0 ) {
						$ok = false;
						break;
					}
				}
				if ( $ok ) {
					$out[] = array( $a, $b, $c );
					array_splice( $idx, $i, 1 );
					break;
				}
			}
		}
		if ( count( $idx ) === 3 ) {
			$out[] = array( $poly[ $idx[0] ], $poly[ $idx[1] ], $poly[ $idx[2] ] );
		}
		return $out;
	}

	/** Ayak STL'si: profil düz yatırılmış, leg_w kalınlığında (tablaya yan yatık basılır). */
	public static function leg_stl( $c, $shape, $out ) {
		$poly = self::leg_poly( $c, $shape );
		$H    = $c['leg_w'];
		$w    = self::stl_open( $out );
		foreach ( self::triangulate( $poly ) as $t ) {
			self::tri( $w, array( $t[0][0], $t[0][1], $H ), array( $t[1][0], $t[1][1], $H ), array( $t[2][0], $t[2][1], $H ) );
			self::tri( $w, array( $t[0][0], $t[0][1], 0 ), array( $t[2][0], $t[2][1], 0 ), array( $t[1][0], $t[1][1], 0 ) );
		}
		$n = count( $poly );
		for ( $i = 0; $i < $n; $i++ ) {
			$p = $poly[ $i ];
			$q = $poly[ ( $i + 1 ) % $n ];
			self::quad( $w, array( $p[0], $p[1], 0 ), array( $q[0], $q[1], 0 ), array( $q[0], $q[1], $H ), array( $p[0], $p[1], $H ) );
		}
		return self::stl_close( $w );
	}

	/* ---------- Sipariş ---------- */

	/** Siparişe yazılacak saat ayarları (sonradan ayar değişse de dosyalar aynı üretilir). */
	public static function snapshot( $c ) {
		return $c;
	}
}
