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
			'bear' => 'Ayı',
			'cat'  => 'Kedi',
			'owl'  => 'Baykuş',
			'dino' => 'Dinozor',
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
			$err[] = 'Kadran çapı, mekanizma yuvasını örtmüyor: kadranı büyütün.';
		}
		foreach ( array( 'deskanimal', 'desklogo' ) as $t ) {
			if ( $m['mech_d'] + $m['dial_t'] + $m['wall'] > $s[ $t ]['thick'] + 3 ) {
				$err[] = P3DP_Core::types()[ $t ] . ': gövde, mekanizma için ince (arkadan 3 mm\'den fazla taşar).';
			}
		}
		if ( $m['dial_t'] + $m['wall'] > 5 ) {
			$err[] = 'Kadran + ön duvar ' . ( $m['dial_t'] + $m['wall'] ) . ' mm: çoğu standart mekanizmanın mil vidası en fazla 4-5 mm sıkar, mekanizmayı buna göre seçin.';
		}
		if ( $m['rib'] > $m['fit'] + 0.3 ) {
			$err[] = 'Tutunma çıkıntısı, yuva boşluğundan çok büyük: mekanizma yuvaya girmeyebilir.';
		}
		return $err;
	}

	/** Sipariş bilgisi. Fiyat ayardan; tasarım dosyaları yüklenmiş ve ölçüleri makul olmalı. */
	public static function spec( $s, $type, $in ) {
		$t     = $s[ $type ];
		$token = preg_replace( '/[^a-f0-9]/', '', (string) ( $in['upload'] ?? '' ) );
		if ( ! $token || ! P3DP_Uploads::exists( $token ) ) {
			return new WP_Error( 'p3dp_upload', 'Tasarım dosyaları yüklenemedi, lütfen tekrar deneyin.' );
		}
		$um = P3DP_Uploads::meta( $token );
		if ( ( $um['type'] ?? '' ) !== $type || empty( $um['parts'] ) || empty( $um['bbox'] ) ) {
			return new WP_Error( 'p3dp_upload', 'Tasarım dosyaları bu ürünle eşleşmiyor, lütfen sayfayı yenileyip tekrar deneyin.' );
		}
		$text = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) ( $in['text'] ?? '' ) ) ) );
		if ( mb_strlen( $text, 'UTF-8' ) > (int) $t['max_chars'] ) {
			return new WP_Error( 'p3dp_long', sprintf( 'Yazı en fazla %d karakter olabilir.', (int) $t['max_chars'] ) );
		}
		$colors = P3DP_Core::sanitize_colors( $in['colors'] ?? '', count( self::color_roles( $type ) ) );
		if ( count( $colors ) < ( 'desklogo' === $type ? 3 : count( self::color_roles( $type ) ) ) ) {
			return new WP_Error( 'p3dp_colors', 'Lütfen renkleri seçin.' );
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
			return new WP_Error( 'p3dp_upload', 'Tasarım ölçüsü bu ürünle uyuşmuyor, lütfen sayfayı yenileyip tekrar deneyin.' );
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
				return new WP_Error( 'p3dp_animal', 'Lütfen bir hayvan seçin.' );
			}
			$spec['animal']      = $a;
			$spec['animal_name'] = self::animals()[ $a ];
		}
		if ( 'desklogo' === $type && empty( $um['logo'] ) ) {
			return new WP_Error( 'p3dp_logo', 'Lütfen logonuzu yükleyin.' );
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
			return array( 'Dilim 1', 'Dilim 2', 'Dilim 3', 'Rakam ve yazı', 'Kasa ve ayak' );
		}
		if ( 'deskanimal' === $type ) {
			return array( 'Gövde', 'Açık detay ve kadran', 'Koyu detay, rakamlar ve isim', 'Taban' );
		}
		return array( 'Gövde ve kadran', 'Taban, yazı ve rakamlar', 'Logo rengi 1', 'Logo rengi 2', 'Logo rengi 3' );
	}

	public static function visible_meta( $spec ) {
		$m = array( 'Ürün' => $spec['type_name'] );
		if ( ! empty( $spec['animal_name'] ) ) {
			$m['Figür'] = $spec['animal_name'];
		}
		if ( 'desklogo' === $spec['type'] ) {
			$meta              = P3DP_Uploads::meta( $spec['upload'] );
			$m['Logo dosyası'] = $meta['logo_name'] ?? 'logo';
		}
		if ( '' !== $spec['text'] ) {
			$m[ 'desklogo' === $spec['type'] ? 'Yazı' : 'İsim' ] = $spec['text'];
			if ( ! empty( $spec['font_name'] ) ) {
				$m['Yazı tipi'] = $spec['font_name'];
			}
		}
		$roles = self::color_roles( $spec['type'] );
		$cs    = array();
		foreach ( $spec['colors'] as $i => $c ) {
			$cs[] = ( $roles[ $i ] ?? 'Renk ' . ( $i + 1 ) ) . ': ' . P3DP_Core::color_name( $c ) . ' (' . strtoupper( $c ) . ')';
		}
		$m['Renkler'] = implode( ', ', $cs );
		return $m;
	}

	/** Baskı ve montaj notu (ZIP içinde). */
	public static function notes( $spec ) {
		$t = '';
		if ( 'deskdial' === $spec['type'] ) {
			$c  = P3DP_Clock::normalize( $spec['clock'], P3DP_Clock::desk_defaults() );
			$t .= "KADRAN: parca-* dosyalari ayni konumda birlestirilir (her renk ayri parca, U1'de her biri bir kafaya). Yuz yukari basin, dolgu %100.\n";
			$t .= sprintf( "MEKANIZMA: mini kuvars (varsayim %s x %s x %s mm, mil deligi %s mm), AA pil. Kadran %s mm kalinliginda.\n", $c['mech_w'], $c['mech_h'], $c['mech_d'], $c['shaft'], P3DP_Core::settings()['deskdial']['plate'] + P3DP_Core::settings()['deskdial']['raise'] );
			$t .= "Kasa ve ayak: kasa_round.stl ve ayak_round.stl (fotografli masa saatiyle ayni), 'Kasa ve ayak' renginde.\n";
			$t .= P3DP_Clock::print_notes( $c, false );
			return $t;
		}
		$p  = $spec['mech'] ?? self::mech( P3DP_Core::settings() );
		$t .= sprintf( "MEKANIZMA: standart kare kuvars (varsayim %s x %s x %s mm, mil %s mm), kalem pil. Fotografli masa saatiyle ayni.\n", $p['mech_w'], $p['mech_h'], $p['mech_d'], $p['shaft'] );
		$t .= sprintf( "GOVDE: sirt ustu yatik basin (on yuz yukari), destek gerekmez. Arkadan mekanizma yuvasi (kenarlarinda %s mm tutunma cikintilari), onunde mil delikli %s mm duvar, onden kadran cebi. Detay parcalari govdeyle ayni konumda birlestirilir.\n", $p['rib'] ?? 0, $p['wall'] ?? 0 );
		$t .= sprintf( "KADRAN: kadran-* parcalari (cap %s mm, %s mm kalin + %s mm kabartma) yuz yukari, ayni konumda birlestirilir.\n", $p['dial'], $p['dial_t'], $p['dial_raise'] );
		$t .= sprintf( "TABAN: oldugu gibi basin. Govdenin duz alt kenari tabandaki %s mm'lik yuvaya oturur (%s mm pay); gerekirse yapistirin.\n", $p['slot'], $p['slot_fit'] );
		$t .= "MONTAJ: 1) Kadrani govdenin onundeki cebe oturtun. 2) Mekanizmayi arkadaki yuvaya mili one bakacak sekilde itin; mil kadranin ortasindaki delikten cikar. 3) Pulu ve somunu sikin: kadran ve govdenin on duvari mekanizmaya sikisir, mekanizma govdeye sabitlenir. Akrep ve yelkovani takin. 4) Govdeyi tabana takin.\n";
		if ( 'deskanimal' === $spec['type'] ) {
			$t .= "COCUK URUNU: dugme pil kullanmayin. Urun dekoratiftir, 3 yas alti icin uygun degildir.\n";
		}
		return $t;
	}
}
