<?php
/**
 * Baskı dosyaları: harf STL'leri (yöneticinin yüklediği tam çözünürlüklü dosyalar), ölçekleme ve sipariş dosyalarının indirilmesi.
 */

defined( 'ABSPATH' ) || exit;

class P3DP_STL {

	public static function init() {
		add_action( 'admin_post_p3dp_file', array( __CLASS__, 'download' ) );
		add_action( 'admin_init', array( __CLASS__, 'install_bundled_letters' ) );
	}

	/**
	 * Eklentiyle gelen tam çözünürlüklü harf STL'lerini korumalı yükleme klasörüne taşır
	 * (eklenti klasörü herkese açık olabileceği için orada bırakılmaz).
	 */
	public static function install_bundled_letters() {
		$src = P3DP_DIR . 'letters-full/';
		if ( ! is_dir( $src ) ) {
			return;
		}
		foreach ( glob( $src . '*', GLOB_ONLYDIR ) as $set_dir ) {
			$set = sanitize_key( basename( $set_dir ) );
			$dst = self::letters_dir( $set );
			foreach ( glob( $set_dir . '/*.stl' ) as $f ) {
				$target = $dst . sanitize_file_name( basename( $f ) );
				if ( ! file_exists( $target ) ) {
					copy( $f, $target ); // phpcs:ignore
				}
				if ( file_exists( $target ) && filesize( $target ) === filesize( $f ) ) {
					wp_delete_file( $f );
				}
			}
		}
	}

	public static function letters_dir( $set ) {
		P3DP_Uploads::base_dir(); // korumalı kök klasörü oluşturur
		$dir = P3DP_Uploads::root() . 'letters/' . sanitize_key( $set ) . '/';
		wp_mkdir_p( $dir );
		return $dir;
	}

	public static function letter_path( $set, $slug ) {
		$p = self::letters_dir( $set ) . sanitize_key( $slug ) . '.stl';
		if ( file_exists( $p ) ) {
			return $p;
		}
		// v0.1 klasörü
		$old = P3DP_Uploads::root() . sanitize_key( $set ) . '/' . sanitize_key( $slug ) . '.stl';
		return file_exists( $old ) ? $old : '';
	}

	/** Binary STL'yi verilen oranla ölçekler. ASCII STL ise null döner. */
	public static function scale_binary( $bytes, $scale ) {
		if ( strlen( $bytes ) < 84 ) {
			return null;
		}
		$n = unpack( 'V', substr( $bytes, 80, 4 ) )[1];
		if ( 84 + $n * 50 !== strlen( $bytes ) ) {
			return null;
		}
		$out = substr( $bytes, 0, 80 ) . pack( 'V', $n );
		for ( $i = 0; $i < $n; $i++ ) {
			$off = 84 + $i * 50;
			$f   = array_values( unpack( 'g12', substr( $bytes, $off, 48 ) ) );
			for ( $k = 3; $k < 12; $k++ ) {
				$f[ $k ] *= $scale;
			}
			$out .= pack( 'g12', ...$f ) . substr( $bytes, $off + 48, 2 );
		}
		return $out;
	}

	public static function url( $item_id, $what ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'p3dp_file',
					'item'   => $item_id,
					'what'   => $what,
				),
				admin_url( 'admin-post.php' )
			),
			'p3dp_file_' . $item_id
		);
	}

	public static function download() {
		$item_id = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0;
		check_admin_referer( 'p3dp_file_' . $item_id );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'personalized-3d-prints' ), '', array( 'response' => 403 ) );
		}
		$item = WC_Order_Factory::get_order_item( $item_id );
		$spec = $item ? $item->get_meta( '_p3dp' ) : null;
		if ( ! $spec ) {
			wp_die( esc_html__( 'Print info not found.', 'personalized-3d-prints' ), '', array( 'response' => 404 ) );
		}
		$what  = isset( $_GET['what'] ) ? sanitize_text_field( wp_unslash( $_GET['what'] ) ) : '';
		$order = $item->get_order_id();
		$size  = str_replace( ',', '_', P3DP_Cart::num( $spec['size_cm'] ) );

		// Tasarım klasöründeki bir dosya (logo, parça STL, önizleme)
		if ( 0 === strpos( $what, 'design:' ) ) {
			$p = P3DP_Uploads::file_path( $spec['upload'], substr( $what, 7 ) );
			if ( ! $p ) {
				wp_die( esc_html__( 'File not found.', 'personalized-3d-prints' ), '', array( 'response' => 404 ) );
			}
			self::headers( sprintf( 'order%d_%s', $order, basename( $p ) ), filesize( $p ) );
			readfile( $p ); // phpcs:ignore
			exit;
		}

		// Saatler: ön yüz, kasa ya da ayak STL'si (sipariş anındaki ayarlarla üretilir)
		$parts = self::clock_parts( $spec );
		if ( 0 === strpos( $what, 'clock:' ) && isset( $parts[ substr( $what, 6 ) ] ) ) {
			self::heavy_task();
			$part = substr( $what, 6 );
			$tmp  = self::clock_part( $spec, $part );
			nocache_headers();
			header( 'Content-Type: model/stl' );
			header( 'Content-Disposition: attachment; filename="' . sprintf( 'order%d_%s_%s.stl', $order, $parts[ $part ], sanitize_key( $spec['shape'] ) ) . '"' );
			header( 'Content-Length: ' . filesize( $tmp ) );
			header( 'X-Content-Type-Options: nosniff' );
			readfile( $tmp ); // phpcs:ignore
			@unlink( $tmp ); // phpcs:ignore
			exit;
		}

		// Tek harf (ölçekli)
		if ( 0 === strpos( $what, 'letter:' ) ) {
			$slug = sanitize_key( substr( $what, 7 ) );
			$ok   = 'text' === ( $spec['type'] ?? '' ) && in_array( $slug, wp_list_pluck( (array) ( $spec['rows'] ?? array() ), 'slug' ), true );
			$p    = $ok ? self::letter_path( $spec['set'], $slug ) : '';
			if ( ! $p ) {
				wp_die( esc_html__( 'The STL file for this letter has not been uploaded.', 'personalized-3d-prints' ), '', array( 'response' => 404 ) );
			}
			self::heavy_task();
			$data = self::scale_binary( file_get_contents( $p ), $spec['scale_pct'] / 100 ); // phpcs:ignore
			if ( null === $data ) {
				wp_die( esc_html__( 'The STL file is not in binary format.', 'personalized-3d-prints' ) );
			}
			self::send( $data, sprintf( 'order%d_%s_%scm.stl', $order, $slug, $size ) );
		}

		// Hepsi ZIP
		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'The server has no ZIP support; download the files one by one.', 'personalized-3d-prints' ) );
		}
		self::heavy_task();
		$tmp = wp_tempnam( 'p3dp' );
		$zip = new ZipArchive();
		$zip->open( $tmp, ZipArchive::OVERWRITE );
		$clean = array();
		$notes = sprintf( /* translators: 1: order number, 2: product type, 3: size in cm */ __( 'Order #%1$d
Product: %2$s
Size: %3$s cm
', 'personalized-3d-prints' ), $order, $spec['type_name'], $size );
		if ( 'text' === $spec['type'] ) {
			$notes .= sprintf( /* translators: 1: text, 2: slicer scale percentage */ __( 'Text: %1$s
Scale: %2$s%%

', 'personalized-3d-prints' ), $spec['text'], $spec['scale_pct'] );
			foreach ( $spec['rows'] as $row ) {
				$notes .= sprintf( /* translators: 1: letter, 2: count, 3: color, 4-6: dimensions in mm */ __( '%1$s x%2$d  color %3$s  (%4$s x %5$s x %6$s mm)
', 'personalized-3d-prints' ), $row['letter'], $row['count'], $row['color'], $row['w_mm'], $row['h_mm'], $row['d_mm'] );
				$p = self::letter_path( $spec['set'], $row['slug'] );
				$n = sprintf( '%s_%s_x%d.stl', $row['slug'], ltrim( $row['color'], '#' ), $row['count'] );
				if ( $p && ! $zip->locateName( $n ) ) {
					$data = self::scale_binary( file_get_contents( $p ), $spec['scale_pct'] / 100 ); // phpcs:ignore
					if ( null !== $data ) {
						$zip->addFromString( $n, $data );
					}
				}
			}
		} elseif ( $parts ) {
			if ( P3DP_Core::is_photo( $spec['type'] ) ) {
				$c      = P3DP_Clock::normalize( $spec['clock'] );
				$notes .= sprintf( /* translators: 1: shape, 2-4: dimensions in mm, 5: case color, 6: hands color */ __( 'Shape: %1$s
Dimensions: %2$s x %3$s x %4$s mm
Case color: %5$s
Hands: %6$s

', 'personalized-3d-prints' ), $spec['shape_name'], $spec['dims_mm'][0], $spec['dims_mm'][1], $spec['dims_mm'][2], $spec['case_color'], $spec['hand_name'] );
				$notes .= P3DP_Clock::print_notes( $c );
			} else {
				$notes .= self::desk_header( $spec ) . P3DP_Desk::notes( $spec );
			}
			foreach ( $parts as $part => $label ) {
				$tmp_part = self::clock_part( $spec, $part );
				$zip->addFile( $tmp_part, sprintf( '%s_%s.stl', $label, $spec['shape'] ) );
				$clean[] = $tmp_part;
			}
		} elseif ( P3DP_Desk::is_desk( $spec['type'] ) ) {
			$notes .= self::desk_header( $spec ) . P3DP_Desk::notes( $spec );
		} else {
			$notes .= __( 'Colors:', 'personalized-3d-prints' ) . ' ' . implode( ', ', $spec['colors'] ) . "\n";
			if ( $spec['plate_color'] ) {
				$notes .= __( 'Base:', 'personalized-3d-prints' ) . ' ' . $spec['plate_color'] . "\n";
			}
		}
		if ( ! empty( $spec['upload'] ) ) {
			$meta = P3DP_Uploads::meta( $spec['upload'] );
			foreach ( array_merge( (array) ( $meta['parts'] ?? array() ), array( $meta['logo'] ?? '', $meta['preview'] ?? '', $meta['photo'] ?? '', $meta['face'] ?? '' ) ) as $f ) {
				$p = $f ? P3DP_Uploads::file_path( $spec['upload'], $f ) : '';
				if ( $p ) {
					$zip->addFile( $p, $f );
				}
			}
		}
		$zip->addFromString( 'print-info.txt', $notes );
		$zip->close();
		foreach ( $clean as $f ) {
			@unlink( $f ); // phpcs:ignore
		}
		$data = file_get_contents( $tmp ); // phpcs:ignore
		@unlink( $tmp ); // phpcs:ignore
		self::send( $data, sprintf( 'order%d_%s.zip', $order, $item_id ) );
	}

	/** Yalnızca STL üreten/ölçekleyen ve ZIP hazırlayan indirmelerde: bellek ve süre sınırını bu istek için yükseltir. */
	private static function heavy_task() {
		$limit = function () {
			return '512M';
		};
		add_filter( 'p3dp_stl_memory_limit', $limit );
		wp_raise_memory_limit( 'p3dp_stl' );
		remove_filter( 'p3dp_stl_memory_limit', $limit );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 );
		}
	}

	/** Sunucuda üretilen saat parçaları: anahtar => dosya adı. */
	public static function clock_parts( $spec ) {
		$p = array();
		if ( P3DP_Core::is_photo( $spec['type'] ) ) {
			$p['face'] = 'face';
		}
		if ( P3DP_Core::is_photo( $spec['type'] ) || 'deskdial' === $spec['type'] ) {
			$p['case'] = 'case';
			if ( ! empty( $spec['clock']['leg'] ) ) {
				$p['leg'] = 'stand';
			}
		}
		return $p;
	}

	private static function desk_header( $spec ) {
		$roles = P3DP_Desk::color_roles( $spec['type'] );
		$t     = '';
		if ( ! empty( $spec['animal_name'] ) ) {
			$t .= __( 'Figure:', 'personalized-3d-prints' ) . ' ' . $spec['animal_name'] . "\n";
		}
		if ( '' !== $spec['text'] ) {
			$t .= __( 'Text:', 'personalized-3d-prints' ) . ' ' . $spec['text'] . "\n";
		}
		foreach ( $spec['colors'] as $i => $c ) {
			$t .= ( $roles[ $i ] ?? __( 'Color', 'personalized-3d-prints' ) . ' ' . ( $i + 1 ) ) . ': ' . $c . "\n";
		}
		return $t . "\n";
	}

	/** Saat parçasını geçici dosyaya üretir, yolunu döndürür. */
	private static function clock_part( $spec, $part ) {
		$c   = P3DP_Clock::normalize( $spec['clock'] ?? array() );
		$tmp = wp_tempnam( 'p3dp-' . $part );
		if ( 'face' === $part ) {
			// Dosya adı meta'dan okunur: 1.1.0 ve öncesindeki siparişlerde 'yuz.png'.
			$png = P3DP_Uploads::file_path( $spec['upload'], P3DP_Uploads::meta( $spec['upload'] )['face'] ?? '' );
			$r   = $png ? P3DP_Clock::face_stl( $c, $spec['shape'], $png, $tmp ) : new WP_Error( 'x', __( 'The face image was not found.', 'personalized-3d-prints' ) );
		} elseif ( 'leg' === $part ) {
			$r = P3DP_Clock::leg_stl( $c, $spec['shape'], $tmp );
		} else {
			$r = P3DP_Clock::case_stl( $c, $spec['shape'], $tmp );
		}
		if ( is_wp_error( $r ) ) {
			@unlink( $tmp ); // phpcs:ignore
			wp_die( esc_html( $r->get_error_message() ) );
		}
		return $tmp;
	}

	private static function headers( $name, $length ) {
		$types = array(
			'stl' => 'model/stl',
			'zip' => 'application/zip',
			'png' => 'image/png',
			'jpg' => 'image/jpeg',
		);
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		nocache_headers();
		header( 'Content-Type: ' . ( $types[ $ext ] ?? 'application/octet-stream' ) );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . $length );
		header( 'X-Content-Type-Options: nosniff' );
	}

	private static function send( $data, $name ) {
		self::headers( $name, strlen( $data ) );
		echo $data; // phpcs:ignore
		exit;
	}

	/** Yönetimde önizleme resmini satır içi göstermek için. */
	public static function inline_preview( $spec ) {
		if ( empty( $spec['upload'] ) ) {
			return '';
		}
		$m = P3DP_Uploads::meta( $spec['upload'] );
		$out = '';
		foreach ( array( 'preview', 'logo', 'face' ) as $k ) {
			if ( empty( $m[ $k ] ) ) {
				continue;
			}
			$p = P3DP_Uploads::file_path( $spec['upload'], $m[ $k ] );
			if ( $p && filesize( $p ) < 3 * 1024 * 1024 ) {
				$mime = 'logo' === $k && 'jpg' === pathinfo( $p, PATHINFO_EXTENSION ) ? 'image/jpeg' : 'image/png';
				$out .= '<img src="data:' . $mime . ';base64,' . base64_encode( file_get_contents( $p ) ) . '" style="max-width:220px;max-height:220px;border:1px solid #ddd;border-radius:6px;margin-right:10px;background:#fafafa">'; // phpcs:ignore
			}
		}
		return $out;
	}
}
