<?php
/**
 * Müşteri yüklemeleri (üye olmadan): logo görseli, tarayıcıda üretilen STL parçaları ve önizleme resmi.
 * Dosyalar herkese kapalı bir klasörde tutulur. Siparişe bağlanmayanlar 3 gün sonra silinir.
 */

defined( 'ABSPATH' ) || exit;

class P3DP_Uploads {

	const NONCE          = 'p3dp_design_upload';
	const MAX_PARTS      = 8;
	const MAX_STL_BYTES  = 20 * 1024 * 1024; // tek parça (açılmış hali)
	const MAX_TOTAL      = 40 * 1024 * 1024; // bir yüklemedeki bütün parçalar
	const KEEP_DAYS      = 3;
	const HOURLY_LIMIT   = 40;  // aynı IP'den saatte
	const HOURLY_GLOBAL  = 400; // bütün site için saatte

	public static function init() {
		add_action( 'wp_ajax_p3dp_upload', array( __CLASS__, 'ajax_upload' ) );
		add_action( 'wp_ajax_nopriv_p3dp_upload', array( __CLASS__, 'ajax_upload' ) );
		add_action( 'wp_ajax_p3dp_nonce', array( __CLASS__, 'ajax_nonce' ) );
		add_action( 'wp_ajax_nopriv_p3dp_nonce', array( __CLASS__, 'ajax_nonce' ) );
		add_action( 'p3dp_cleanup', array( __CLASS__, 'cleanup' ) );
		add_action(
			'init',
			function () {
				if ( ! wp_next_scheduled( 'p3dp_cleanup' ) ) {
					wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'p3dp_cleanup' );
				}
			}
		);
	}

	/**
	 * Korumalı kök klasör: uploads/personalized-3d-prints/ içinde, tahmin edilemeyen adlı bir klasör.
	 * Nginx .htaccess dosyasını okumadığı için klasör adı da gizlidir ve hiçbir sayfada gösterilmez.
	 * Yol 'p3dp_private_root' filtresiyle de verilebilir.
	 */
	public static function root() {
		static $root = null;
		if ( null !== $root ) {
			return $root;
		}
		$forced = (string) apply_filters( 'p3dp_private_root', '' );
		if ( $forced && ( is_dir( $forced ) || wp_mkdir_p( $forced ) ) ) {
			$root = trailingslashit( $forced );
			return $root;
		}
		$saved = (string) get_option( 'p3dp_private_root' );
		if ( $saved && is_dir( $saved ) ) {
			if ( ! self::in_uploads( $saved ) ) {
				$saved = self::move_into_uploads( $saved );
			}
			$root = trailingslashit( $saved );
			return $root;
		}
		$target = self::new_root();
		wp_mkdir_p( $target );
		update_option( 'p3dp_private_root', $target, false );
		$root = trailingslashit( $target );
		return $root;
	}

	private static function in_uploads( $path ) {
		$base = trailingslashit( wp_normalize_path( wp_upload_dir()['basedir'] ) );
		return 0 === strpos( trailingslashit( wp_normalize_path( $path ) ), $base );
	}

	private static function new_root() {
		return trailingslashit( wp_upload_dir()['basedir'] ) . 'personalized-3d-prints/private-' . bin2hex( random_bytes( 16 ) );
	}

	/**
	 * 1.1.1 ve öncesi dosyaları site kökünün dışında tutabiliyordu: bir kez uploads klasörüne taşınır.
	 * Taşıma tamamlanamazsa hiçbir dosya silinmez ve eski klasör kullanılmaya devam eder.
	 */
	private static function move_into_uploads( $old ) {
		if ( get_transient( 'p3dp_moving' ) ) {
			return $old;
		}
		set_transient( 'p3dp_moving', 1, 10 * MINUTE_IN_SECONDS );
		$new = self::new_root();
		$ok  = wp_mkdir_p( dirname( $new ) ) && @rename( untrailingslashit( $old ), $new ); // phpcs:ignore
		if ( ! $ok ) {
			// Farklı disk: önce kopyala. Eski klasör yedek olarak yerinde kalır.
			require_once ABSPATH . 'wp-admin/includes/file.php';
			$ok = WP_Filesystem() && wp_mkdir_p( $new ) && true === copy_dir( $old, $new );
		}
		if ( $ok ) {
			update_option( 'p3dp_private_root', $new, false );
		}
		delete_transient( 'p3dp_moving' );
		return $ok ? $new : $old;
	}

	public static function base_dir() {
		$root = self::root();
		wp_mkdir_p( $root . 'designs/' );
		if ( ! file_exists( $root . '.htaccess' ) ) {
			file_put_contents( $root . '.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
		}
		if ( ! file_exists( $root . 'index.php' ) ) {
			file_put_contents( $root . 'index.php', "<?php\n// Silence.\n" ); // phpcs:ignore
		}
		if ( ! file_exists( $root . 'designs/index.php' ) ) {
			file_put_contents( $root . 'designs/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore
		}
		return $root . 'designs/';
	}

	public static function dir( $token ) {
		return self::base_dir() . preg_replace( '/[^a-f0-9]/', '', $token ) . '/';
	}

	public static function exists( $token ) {
		return is_string( $token ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $token ) && is_dir( self::dir( $token ) );
	}

	public static function meta( $token ) {
		if ( ! self::exists( (string) $token ) ) {
			return array();
		}
		$f = self::dir( $token ) . 'meta.json';
		return file_exists( $f ) ? (array) json_decode( file_get_contents( $f ), true ) : array(); // phpcs:ignore
	}

	public static function has_logo( $token ) {
		$m = self::meta( $token );
		return ! empty( $m['logo'] );
	}

	/** Siparişe bağlanan yüklemeler temizlikte silinmez. */
	public static function claim( $token, $order_id ) {
		if ( self::exists( $token ) ) {
			$m          = self::meta( $token );
			$m['order'] = (int) $order_id;
			file_put_contents( self::dir( $token ) . 'meta.json', wp_json_encode( $m ) ); // phpcs:ignore
		}
	}

	private static function fail( $msg, $code = 400 ) {
		wp_send_json_error( array( 'message' => $msg ), $code );
	}

	const CF_RANGES = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
		'108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
		'162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
		'2a06:98c0::/29', '2c0f:f248::/32',
	);

	private static function in_range( $ip, $cidr ) {
		list( $net, $bits ) = explode( '/', $cidr );
		$a = @inet_pton( $ip ); // phpcs:ignore
		$b = @inet_pton( $net ); // phpcs:ignore
		if ( false === $a || false === $b || strlen( $a ) !== strlen( $b ) ) {
			return false;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $a, 0, $bytes ) !== substr( $b, 0, $bytes ) ) {
			return false;
		}
		$rem = $bits % 8;
		if ( ! $rem ) {
			return true;
		}
		$mask = chr( ( 0xff << ( 8 - $rem ) ) & 0xff );
		return ( $a[ $bytes ] & $mask ) === ( $b[ $bytes ] & $mask );
	}

	/**
	 * Ziyaretçinin IP'si. Sunucu isteği Cloudflare üzerinden alıyorsa (REMOTE_ADDR bir Cloudflare
	 * adresiyse) gerçek IP CF-Connecting-IP başlığındadır; aksi halde bu başlığa güvenilmez.
	 * Başka bir vekil sunucu (reverse proxy) arkasındaysanız 'p3dp_client_ip' filtresini kullanın.
	 * Cloudflare adres listesi 'p3dp_cloudflare_ranges' filtresiyle güncellenebilir.
	 */
	public static function client_ip() {
		$ip = self::detect_ip();
		return (string) apply_filters( 'p3dp_client_ip', $ip );
	}

	private static function detect_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$cf = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '';
		if ( $cf && filter_var( $cf, FILTER_VALIDATE_IP ) ) {
			foreach ( (array) apply_filters( 'p3dp_cloudflare_ranges', self::CF_RANGES ) as $r ) {
				if ( self::in_range( $ip, $r ) ) {
					return $cf;
				}
			}
		}
		return $ip;
	}

	/** Önbellekten gelen ürün sayfalarında eskimiş olabilecek güvenlik anahtarının yenisi. */
	public static function ajax_nonce() {
		nocache_headers();
		wp_send_json_success( array( 'nonce' => wp_create_nonce( self::NONCE ) ) );
	}

	/** Herkese açık (üyeliksiz müşteriler tasarım yükler): yetki yerine nonce, hız sınırı ve disk kotası uygulanır. */
	public static function ajax_upload() {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'code'    => 'p3dp_nonce',
					'message' => __( 'The page has expired. Please refresh it and try again.', 'personalized-3d-prints' ),
				),
				403
			);
		}
		$s = P3DP_Core::settings();

		// Basit kötüye kullanım sınırı: aynı IP'den (IPv6'da aynı /64 ağından) saatte en fazla N yükleme.
		$ip  = self::rate_key_ip( self::client_ip() );
		$key = 'p3dp_rl_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= (int) apply_filters( 'p3dp_hourly_limit', self::HOURLY_LIMIT ) ) {
			self::fail( __( 'Too many attempts, please try again a little later.', 'personalized-3d-prints' ), 429 );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		$g = (int) get_transient( 'p3dp_rl_global' );
		if ( $g >= (int) apply_filters( 'p3dp_hourly_global_limit', self::HOURLY_GLOBAL ) ) {
			self::fail( __( 'We are very busy right now, please try again a little later.', 'personalized-3d-prints' ), 429 );
		}
		set_transient( 'p3dp_rl_global', $g + 1, HOUR_IN_SECONDS );

		// Siparişe bağlanmamış yüklemelerin toplam boyutu sınırı (disk doldurma saldırısına karşı).
		if ( self::pending_bytes() > (float) $s['quota_mb'] * 1024 * 1024 ) {
			self::cleanup();
			if ( self::pending_bytes() > (float) $s['quota_mb'] * 1024 * 1024 ) {
				self::fail( __( 'New designs cannot be accepted right now, please try again later.', 'personalized-3d-prints' ), 503 );
			}
		}

		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		if ( ! isset( P3DP_Core::types()[ $type ] ) ) {
			self::fail( __( 'Invalid request.', 'personalized-3d-prints' ) );
		}

		$token = bin2hex( random_bytes( 16 ) );
		$dir   = self::dir( $token );
		wp_mkdir_p( $dir );
		$meta = array(
			'created' => time(),
			'type'    => $type,
			'parts'   => array(),
		);

		$files = $_FILES;
		// Logo (JPG/PNG)
		$photo = P3DP_Core::is_photo( $type );
		if ( ! $photo && in_array( $type, array( 'logo', 'keychain', 'desklogo' ), true ) && ! empty( $files['logo']['tmp_name'] ) ) {
			$f = $files['logo'];
			if ( UPLOAD_ERR_OK !== $f['error'] ) {
				self::remove_dir( $dir );
				self::fail( sprintf( /* translators: %d: size in MB */ __( 'The logo could not be uploaded. The file can be at most %d MB.', 'personalized-3d-prints' ), (int) $s['max_upload_mb'] ) );
			}
			if ( $f['size'] > $s['max_upload_mb'] * 1024 * 1024 ) {
				self::remove_dir( $dir );
				self::fail( sprintf( /* translators: %d: size in MB */ __( 'The logo can be at most %d MB.', 'personalized-3d-prints' ), (int) $s['max_upload_mb'] ) );
			}
			$info = @getimagesize( $f['tmp_name'] ); // phpcs:ignore
			if ( ! $info || ! in_array( $info[2], array( IMAGETYPE_PNG, IMAGETYPE_JPEG ), true ) ) {
				self::remove_dir( $dir );
				self::fail( __( 'You can only upload JPG or PNG files.', 'personalized-3d-prints' ) );
			}
			if ( max( $info[0], $info[1] ) < (int) $s['min_pixels'] ) {
				self::remove_dir( $dir );
				self::fail( sprintf( /* translators: %d: pixels */ __( 'The logo is too small. It must be at least %d pixels.', 'personalized-3d-prints' ), (int) $s['min_pixels'] ) );
			}
			$ext = IMAGETYPE_PNG === $info[2] ? 'png' : 'jpg';
			if ( ! self::store_image( $f, $dir . 'logo.' . $ext ) ) {
				self::remove_dir( $dir );
				self::fail( __( 'The logo could not be saved.', 'personalized-3d-prints' ), 500 );
			}
			$meta['logo']      = 'logo.' . $ext;
			$meta['logo_name'] = mb_substr( sanitize_file_name( (string) $f['name'] ), 0, 80, 'UTF-8' );
			$meta['logo_px']   = array( $info[0], $info[1] );
		}

		// Duvar saati: fotoğraf (tarayıcıda küçültülmüş) ve ön yüzün gri resmi (yükseklik buna göre sunucuda üretilir).
		if ( $photo ) {
			$shape = isset( $_POST['shape'] ) ? sanitize_key( wp_unslash( $_POST['shape'] ) ) : '';
			if ( ! isset( P3DP_Clock::shapes( $s[ $type ] )[ $shape ] ) ) {
				self::remove_dir( $dir );
				self::fail( __( 'Invalid shape.', 'personalized-3d-prints' ) );
			}
			$grid = P3DP_Clock::face_grid( $s[ $type ], $shape );
			$f    = $files['face'] ?? null;
			$info = $f && UPLOAD_ERR_OK === $f['error'] && $f['size'] < 3 * 1024 * 1024 ? @getimagesize( $f['tmp_name'] ) : false; // phpcs:ignore
			if ( ! $info || IMAGETYPE_PNG !== $info[2] || (int) $info[0] !== $grid['w'] || (int) $info[1] !== $grid['h'] ) {
				self::remove_dir( $dir );
				self::fail( __( 'The clock face could not be created. Please refresh the page and try again.', 'personalized-3d-prints' ) );
			}
			if ( ! self::store_image( $f, $dir . 'face.png' ) ) {
				self::remove_dir( $dir );
				self::fail( __( 'The file could not be saved.', 'personalized-3d-prints' ), 500 );
			}
			$f    = $files['photo'] ?? null;
			$info = $f && UPLOAD_ERR_OK === $f['error'] && $f['size'] < 8 * 1024 * 1024 ? @getimagesize( $f['tmp_name'] ) : false; // phpcs:ignore
			if ( ! $info || ! in_array( $info[2], array( IMAGETYPE_PNG, IMAGETYPE_JPEG ), true ) ) {
				self::remove_dir( $dir );
				self::fail( __( 'The photo could not be uploaded. It must be JPG or PNG (at most 8 MB).', 'personalized-3d-prints' ) );
			}
			$ext = IMAGETYPE_PNG === $info[2] ? 'png' : 'jpg';
			if ( ! self::store_image( $f, $dir . 'photo.' . $ext ) ) {
				self::remove_dir( $dir );
				self::fail( __( 'The file could not be saved.', 'personalized-3d-prints' ), 500 );
			}
			$meta['shape']      = $shape;
			$meta['face']       = 'face.png';
			$meta['photo']      = 'photo.' . $ext;
			$meta['photo_name'] = mb_substr( sanitize_file_name( isset( $_POST['photo_name'] ) && is_string( $_POST['photo_name'] ) ? wp_unslash( $_POST['photo_name'] ) : (string) $f['name'] ), 0, 80, 'UTF-8' );
			$meta['photo_px']   = array( $info[0], $info[1] );
		}

		// STL parçaları (tarayıcıda üretilir)
		$total = 0;
		$bbox  = null;
		for ( $i = 0; ! $photo && $i < self::MAX_PARTS; $i++ ) {
			if ( empty( $files[ 'stl_' . $i ]['tmp_name'] ) ) {
				continue;
			}
			$f = $files[ 'stl_' . $i ];
			if ( ! is_string( $f['tmp_name'] ) || UPLOAD_ERR_OK !== $f['error'] || $f['size'] > self::MAX_STL_BYTES || ! is_uploaded_file( $f['tmp_name'] ) ) {
				self::remove_dir( $dir );
				self::fail( __( 'The model file could not be uploaded (server file size limit). Please try a smaller size.', 'personalized-3d-prints' ) );
			}
			$label = substr( sanitize_key( preg_replace( '/\.stl(\.gz)?$/i', '', (string) $f['name'] ) ), 0, 40 );
			$name  = sprintf( 'part-%d-%s.stl', $i, $label ? $label : 'part' );
			$raw   = file_get_contents( $f['tmp_name'] ); // phpcs:ignore
			if ( "\x1f\x8b" === substr( $raw, 0, 2 ) ) {
				// Tarayıcı gzip ile sıkıştırdı. Açılmış boyut da sınırlı.
				$raw = function_exists( 'gzdecode' ) ? @gzdecode( $raw, self::MAX_STL_BYTES ) : false; // phpcs:ignore
			}
			$total += $raw ? strlen( $raw ) : 0;
			if ( ! $raw || ! self::is_binary_stl_bytes( $raw ) || $total > self::MAX_TOTAL ) {
				self::remove_dir( $dir );
				self::fail( __( 'The model file is invalid or too large. Please refresh the page and try again.', 'personalized-3d-prints' ) );
			}
			$bbox = self::merge_bbox( $bbox, self::stl_bbox( $raw ) );
			file_put_contents( $dir . $name, $raw ); // phpcs:ignore
			$meta['parts'][] = $name;
		}

		// Önizleme resmi
		if ( ! empty( $files['preview']['tmp_name'] ) && is_string( $files['preview']['tmp_name'] ) && UPLOAD_ERR_OK === $files['preview']['error'] && $files['preview']['size'] < 6 * 1024 * 1024 ) {
			$info = @getimagesize( $files['preview']['tmp_name'] ); // phpcs:ignore
			if ( $info && IMAGETYPE_PNG === $info[2] ) {
				if ( self::store_image( $files['preview'], $dir . 'preview.png' ) ) {
					$meta['preview'] = 'preview.png';
				}
			}
		}

		if ( $bbox ) {
			// Gerçek ölçü sunucuda STL'den okunur; fiyat kontrolü buna göre yapılır.
			$meta['bbox'] = array( round( $bbox[3] - $bbox[0], 2 ), round( $bbox[4] - $bbox[1], 2 ), round( $bbox[5] - $bbox[2], 2 ) );
		}
		if ( 'text' !== $type && ! $photo && ! $meta['parts'] ) {
			self::remove_dir( $dir );
			self::fail( __( 'The model file could not be created.', 'personalized-3d-prints' ) );
		}
		file_put_contents( $dir . 'meta.json', wp_json_encode( $meta ) ); // phpcs:ignore
		$pending = get_transient( 'p3dp_pending_bytes' );
		if ( false !== $pending ) {
			$size = 0;
			foreach ( (array) glob( $dir . '*' ) as $f ) {
				$size += is_file( $f ) ? (int) filesize( $f ) : 0;
			}
			set_transient( 'p3dp_pending_bytes', (float) $pending + $size, 5 * MINUTE_IN_SECONDS );
		}
		wp_send_json_success( array( 'token' => $token ) );
	}

	/**
	 * Yüklenen dosyayı WordPress'in yükleyicisiyle (wp_handle_upload) korumalı klasöre kaydeder.
	 * Dosya adını her zaman sunucu belirler; aynı adlı dosya varsa üzerine yazılır.
	 *
	 * @param array  $file  Tek bir $_FILES kaydı.
	 * @param string $dest  Hedef dosyanın tam yolu.
	 * @param array  $mimes İzin verilen uzantı => tür listesi.
	 */
	public static function store( $file, $dest, $mimes ) {
		if ( ! is_array( $file ) || ! is_string( $file['tmp_name'] ?? null ) ) {
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$dir          = untrailingslashit( dirname( $dest ) );
		$name         = basename( $dest );
		$file['name'] = $name;
		$to_private   = function ( $up ) use ( $dir ) {
			$up['path']   = $dir;
			$up['url']    = '';
			$up['subdir'] = '';
			$up['error']  = false;
			return $up;
		};
		add_filter( 'upload_dir', $to_private, 999 );
		$r = wp_handle_upload(
			$file,
			array(
				'test_form'                => false,
				'mimes'                    => $mimes,
				'unique_filename_callback' => function () use ( $name ) {
					return $name;
				},
			)
		);
		remove_filter( 'upload_dir', $to_private, 999 );
		return empty( $r['error'] ) && is_file( $dest );
	}

	private static function store_image( $file, $dest ) {
		return self::store(
			$file,
			$dest,
			array(
				'png' => 'image/png',
				'jpg' => 'image/jpeg',
			)
		);
	}

	/** Hız sınırı anahtarı: IPv4 olduğu gibi, IPv6 /64 ağına indirgenir (tek kişinin elinde binlerce adres olabilir). */
	public static function rate_key_ip( $ip ) {
		if ( false !== strpos( $ip, ':' ) ) {
			$bin = @inet_pton( $ip ); // phpcs:ignore
			if ( false !== $bin && 16 === strlen( $bin ) ) {
				return bin2hex( substr( $bin, 0, 8 ) ) . '::/64';
			}
		}
		return $ip;
	}

	/** Siparişe bağlanmamış yüklemelerin toplam boyutu (bayt). Sonuç kısa süre önbelleklenir. */
	public static function pending_bytes() {
		$cached = get_transient( 'p3dp_pending_bytes' );
		if ( false !== $cached ) {
			return (float) $cached;
		}
		$total = 0;
		foreach ( (array) glob( self::base_dir() . '*', GLOB_ONLYDIR ) as $dir ) {
			$m = (array) json_decode( (string) @file_get_contents( $dir . '/meta.json' ), true ); // phpcs:ignore
			if ( ! empty( $m['order'] ) ) {
				continue;
			}
			foreach ( (array) glob( $dir . '/*' ) as $f ) {
				$total += is_file( $f ) ? (int) filesize( $f ) : 0;
			}
		}
		set_transient( 'p3dp_pending_bytes', $total, 5 * MINUTE_IN_SECONDS );
		return (float) $total;
	}

	/** [minx,miny,minz,maxx,maxy,maxz] */
	public static function stl_bbox( $b ) {
		$n  = unpack( 'V', substr( $b, 80, 4 ) )[1];
		$mn = array( INF, INF, INF );
		$mx = array( -INF, -INF, -INF );
		for ( $i = 0; $i < $n; $i++ ) {
			$v = unpack( 'g9', substr( $b, 84 + $i * 50 + 12, 36 ) );
			for ( $k = 0; $k < 9; $k++ ) {
				$a = $k % 3;
				$x = $v[ $k + 1 ];
				if ( ! is_finite( $x ) ) {
					return array( 0, 0, 0, INF, INF, INF );
				}
				if ( $x < $mn[ $a ] ) {
					$mn[ $a ] = $x;
				}
				if ( $x > $mx[ $a ] ) {
					$mx[ $a ] = $x;
				}
			}
		}
		return array_merge( $mn, $mx );
	}

	private static function merge_bbox( $a, $b ) {
		if ( ! $a ) {
			return $b;
		}
		return array( min( $a[0], $b[0] ), min( $a[1], $b[1] ), min( $a[2], $b[2] ), max( $a[3], $b[3] ), max( $a[4], $b[4] ), max( $a[5], $b[5] ) );
	}

	private static function is_binary_stl_bytes( $b ) {
		if ( strlen( $b ) < 134 ) {
			return false;
		}
		$n = unpack( 'V', substr( $b, 80, 4 ) )[1];
		return 84 + $n * 50 === strlen( $b );
	}

	public static function remove_dir( $dir ) {
		foreach ( (array) glob( trailingslashit( $dir ) . '*' ) as $f ) {
			if ( is_file( $f ) ) {
				@unlink( $f ); // phpcs:ignore
			}
		}
		@rmdir( $dir ); // phpcs:ignore
	}

	/**
	 * Günlük temizlik: siparişe bağlanmayan yüklemeler KEEP_DAYS gün sonra silinir.
	 * Ayarlarda "sipariş dosyalarını sakla" süresi verilmişse, siparişe bağlı dosyalar da o süre sonunda silinir.
	 */
	public static function cleanup() {
		$limit       = time() - self::KEEP_DAYS * DAY_IN_SECONDS;
		$order_days  = (int) ( P3DP_Core::settings()['order_keep_days'] ?? 0 );
		$order_limit = $order_days > 0 ? time() - $order_days * DAY_IN_SECONDS : 0;
		foreach ( (array) glob( self::base_dir() . '*', GLOB_ONLYDIR ) as $dir ) {
			$m       = (array) json_decode( (string) @file_get_contents( $dir . '/meta.json' ), true ); // phpcs:ignore
			$created = (int) ( $m['created'] ?? filemtime( $dir ) );
			if ( empty( $m['order'] ) ? $created < $limit : ( $order_limit && $created < $order_limit ) ) {
				self::remove_dir( $dir );
			}
		}
		delete_transient( 'p3dp_pending_bytes' );
	}

	/** Tasarım klasöründeki bir dosyanın yolu. Sadece meta.json'da kayıtlı dosyalar verilir. */
	public static function file_path( $token, $name ) {
		if ( ! self::exists( (string) $token ) ) {
			return '';
		}
		$name    = basename( (string) $name );
		$m       = self::meta( $token );
		$allowed = array_merge( (array) ( $m['parts'] ?? array() ), array( $m['logo'] ?? '', $m['preview'] ?? '', $m['photo'] ?? '', $m['face'] ?? '' ) );
		if ( '' === $name || ! in_array( $name, $allowed, true ) ) {
			return '';
		}
		$p = self::dir( $token ) . $name;
		return is_file( $p ) ? $p : '';
	}
}
