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

	/** "Price (₺)" label for the settings rows. */
	private static function price_label() {
		/* translators: %s: currency symbol */
		return sprintf( __( 'Price (%s)', 'personalized-3d-prints' ), self::cur() );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=personalized-3d-prints' ) ) . '">' . esc_html__( 'Settings', 'personalized-3d-prints' ) . '</a>' );
		return $links;
	}

	/** Ayarlar hiç kaydedilmediyse yöneticiye hatırlatma. */
	public static function setup_notice() {
		// Yalnızca ilgili ekranlarda: eklentiler, ürün listesi ve ürün düzenleme.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'edit-product', 'product' ), true ) || P3DP_Core::is_configured() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Personalized 3D Prints:', 'personalized-3d-prints' ) . '</strong> ' . esc_html__( 'Design products cannot be purchased until you set and save your prices.', 'personalized-3d-prints' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=personalized-3d-prints' ) ) . '">' . esc_html__( 'Go to settings', 'personalized-3d-prints' ) . '</a></p></div>';
	}

	/* ---------- Ürün ---------- */

	public static function product_field() {
		global $product_object;
		echo '<div class="options_group">';
		woocommerce_wp_select(
			array(
				'id'          => '_p3dp_type',
				'label'       => __( 'Personalized print design', 'personalized-3d-prints' ),
				'value'       => $product_object ? P3DP_Core::product_type( $product_object ) : '',
				'options'     => array( '' => __( 'None (regular product)', 'personalized-3d-prints' ) ) + P3DP_Core::types(),
				'description' => __( 'If selected, the product page shows a 3D preview and design fields, and the price is calculated automatically.', 'personalized-3d-prints' ),
				'desc_tip'    => true,
			)
		);
		echo '</div>';
	}

	public static function save_product( $product ) {
		$nonce = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'woocommerce_save_data' ) || ! current_user_can( 'edit_products' ) ) {
			return;
		}
		$t = isset( $_POST['_p3dp_type'] ) ? sanitize_key( wp_unslash( $_POST['_p3dp_type'] ) ) : '';
		$product->update_meta_data( '_p3dp_type', isset( P3DP_Core::types()[ $t ] ) ? $t : '' );
		$product->delete_meta_data( '_p3dp_enabled' );
	}

	/* ---------- Ayarlar sayfası ---------- */

	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Personalized 3D Prints', 'personalized-3d-prints' ), __( 'Personalized 3D Prints', 'personalized-3d-prints' ), 'manage_woocommerce', 'personalized-3d-prints', array( __CLASS__, 'page' ) );
	}

	private static function bands_fields( $type, $bands ) {
		foreach ( array_pad( $bands, 6, array( 'max' => '', 'price' => '' ) ) as $i => $b ) {
			printf(
				'<p>%6$s <input type="number" step="0.5" name="%1$s[bands][%2$d][max]" value="%3$s" style="width:80px"> %7$s <input type="number" step="0.01" min="0" name="%1$s[bands][%2$d][price]" value="%4$s" style="width:90px"> %5$s</p>',
				esc_attr( $type ),
				(int) $i,
				esc_attr( $b['max'] ),
				esc_attr( $b['price'] ),
				esc_html( self::cur() ),
				esc_html__( 'up to', 'personalized-3d-prints' ),
				esc_html__( 'cm:', 'personalized-3d-prints' )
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
		echo '<h2>' . ( $desk ? esc_html__( 'Photo Desk Clock', 'personalized-3d-prints' ) : esc_html__( 'Wall Clock', 'personalized-3d-prints' ) ) . '</h2>';
		if ( $desk ) {
			echo '<p class="description">' . esc_html__( 'The case, movement and stand dimensions are also used for the "Teaching Desk Clock".', 'personalized-3d-prints' ) . '</p>';
		}
		foreach ( P3DP_Clock::check( $c ) as $e ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $e ) . '</p></div>';
		}
		echo '<table class="form-table">';
		$row( 'price', self::price_label(), '0.01' );
		if ( $desk ) {
			$row( 'size', __( 'Size (cm)', 'personalized-3d-prints' ), '0.5', __( 'Diameter for round and sun, side for square. 15 cm is recommended.', 'personalized-3d-prints' ) );
		} else {
			$row( 'size', __( 'Size (cm)', 'personalized-3d-prints' ), '0.5', __( 'Diameter for round and sun, side for square, long side for rectangles. 25 cm is recommended for a 27 cm print bed.', 'personalized-3d-prints' ) );
			$row( 'rect_short', __( 'Rectangle short side (cm)', 'personalized-3d-prints' ), '0.05', __( 'A 4:3 ratio for a 25 cm long side is 18.75 cm.', 'personalized-3d-prints' ) );
		}
		$row( 'corner', __( 'Corner radius (mm)', 'personalized-3d-prints' ), '0.5' );
		$row( 'waves', __( 'Sun: number of waves', 'personalized-3d-prints' ), '1' );
		$row( 'wave', __( 'Sun: wave depth (mm)', 'personalized-3d-prints' ), '0.5' );
		echo '</table><h3>' . esc_html__( 'Case and movement', 'personalized-3d-prints' ) . '</h3><table class="form-table">';
		$row( 'wall', __( 'Visible front frame (mm)', 'personalized-3d-prints' ), '0.1' );
		$row( 'ledge', __( 'Ledge the face rests on (mm)', 'personalized-3d-prints' ), '0.1' );
		$row( 'lip', __( 'Pocket depth (mm)', 'personalized-3d-prints' ), '0.1' );
		$row( 'clearance', __( 'Face clearance (mm)', 'personalized-3d-prints' ), '0.05' );
		$row( 'back', __( 'Back wall (mm)', 'personalized-3d-prints' ), '0.1' );
		$row( 'depth', __( 'Inner depth (mm)', 'personalized-3d-prints' ), '0.5' );
		$row( 'mech_w', __( 'Movement width (mm)', 'personalized-3d-prints' ), '0.5', __( 'Assumes the common square quartz movement (56 x 56 x 16 mm, 1 AA battery). Measure yours with a caliper.', 'personalized-3d-prints' ) . ( $desk ? ' ' . __( 'These dimensions are used for all desk clocks.', 'personalized-3d-prints' ) : '' ) );
		$row( 'mech_h', __( 'Movement height (mm)', 'personalized-3d-prints' ), '0.5' );
		$row( 'mech_d', __( 'Movement depth (mm)', 'personalized-3d-prints' ), '0.5' );
		$row( 'mech_off', __( 'Shaft offset above the body center (mm)', 'personalized-3d-prints' ), '0.5' );
		$row( 'fit', __( 'Pocket clearance (mm, each side)', 'personalized-3d-prints' ), '0.05', __( 'The movement press-fits into the pocket at the back. 0.3-0.5 mm is recommended; reduce it if loose.', 'personalized-3d-prints' ) );
		$row( 'sleeve', __( 'Pocket wall (mm)', 'personalized-3d-prints' ), '0.1' );
		$row( 'shaft', __( 'Shaft hole diameter (mm)', 'personalized-3d-prints' ), '0.1' );
		if ( $desk ) {
			echo '</table><h3>' . esc_html__( 'Back stand', 'personalized-3d-prints' ) . '</h3><table class="form-table">';
			$row( 'tilt', __( 'Clock tilt back (degrees)', 'personalized-3d-prints' ), '1' );
			$row( 'leg_angle', __( 'Stand angle (degrees)', 'personalized-3d-prints' ), '1' );
			$row( 'leg_w', __( 'Stand width (mm)', 'personalized-3d-prints' ), '0.5' );
			$row( 'leg_t', __( 'Stand thickness (mm)', 'personalized-3d-prints' ), '0.1', __( 'The stand slides into the slot below the pocket from the back.', 'personalized-3d-prints' ) );
			$row( 'leg_ins', __( 'Length inside the slot (mm)', 'personalized-3d-prints' ), '0.5' );
			$row( 'leg_gap', __( 'Straight part behind the case (mm)', 'personalized-3d-prints' ), '0.5' );
			$row( 'leg_fit', __( 'Slot clearance (mm)', 'personalized-3d-prints' ), '0.05' );
		}
		echo '</table><h3>' . esc_html__( '3D painting (face)', 'personalized-3d-prints' ) . '</h3><table class="form-table">';
		$row( 'cell', __( 'Resolution (mm)', 'personalized-3d-prints' ), '0.05', __( 'Between 0.3 and 1 mm. 0.4 mm is recommended; smaller values make the file larger.', 'personalized-3d-prints' ) );
		$row( 'layer', __( 'Layer height (mm)', 'personalized-3d-prints' ), '0.01' );
		$row( 'top', __( 'Maximum thickness (mm)', 'personalized-3d-prints' ), '0.01' );
		echo '<tr><th>' . esc_html__( 'Filaments (bottom to top)', 'personalized-3d-prints' ) . '</th><td><table class="widefat" style="max-width:640px"><thead><tr><th>' . esc_html__( 'Head', 'personalized-3d-prints' ) . '</th><th>' . esc_html__( 'Name', 'personalized-3d-prints' ) . '</th><th>' . esc_html__( 'Color', 'personalized-3d-prints' ) . '</th><th>TD (mm)</th><th>' . esc_html__( 'Starts at (mm)', 'personalized-3d-prints' ) . '</th></tr></thead><tbody>';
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
		echo '</tbody></table><p class="description">' . esc_html__( 'TD: the thickness at which the filament fully covers the one below (HueForge value). Starts at: the height where you switch to that filament; it must be a multiple of the layer height. The customer preview is calculated from these values.', 'personalized-3d-prints' ) . '</p></td></tr>';
		echo '</table>';
	}

	private static function desk_settings( $s ) {
		$row = function ( $k, $key, $label, $step = '0.1', $desc = '' ) use ( $s ) {
			self::num_row( $k, $key, $label, $s[ $k ][ $key ], $step, $desc );
		};
		echo '<h2>' . esc_html__( 'Teaching Desk Clock', 'personalized-3d-prints' ) . '</h2><table class="form-table">';
		$row( 'deskdial', 'price', self::price_label(), '0.01' );
		$row( 'deskdial', 'plate', __( 'Colored segment thickness (mm)', 'personalized-3d-prints' ) );
		$row( 'deskdial', 'raise', __( 'Number relief (mm)', 'personalized-3d-prints' ) );
		$row( 'deskdial', 'max_chars', __( 'Name maximum (characters)', 'personalized-3d-prints' ), '1' );
		echo '</table><p class="description">' . esc_html__( 'Face size, case, movement and stand come from the Photo Desk Clock settings (round).', 'personalized-3d-prints' ) . '</p>';
		echo '<h2>' . esc_html__( 'Animal Desk Clock', 'personalized-3d-prints' ) . '</h2><table class="form-table">';
		$row( 'deskanimal', 'price', self::price_label(), '0.01' );
		$row( 'deskanimal', 'height', __( 'Figure height (mm)', 'personalized-3d-prints' ), '1' );
		$row( 'deskanimal', 'thick', __( 'Figure thickness (mm)', 'personalized-3d-prints' ), '0.5', __( 'If it is less than the movement depth plus the face thickness, the movement sticks out at the back.', 'personalized-3d-prints' ) );
		$row( 'deskanimal', 'relief', __( 'Detail relief (mm)', 'personalized-3d-prints' ) );
		$row( 'deskanimal', 'max_chars', __( 'Name maximum (characters)', 'personalized-3d-prints' ), '1' );
		echo '</table><h2>' . esc_html__( 'Logo Desk Clock', 'personalized-3d-prints' ) . '</h2><table class="form-table">';
		$row( 'desklogo', 'price', self::price_label(), '0.01' );
		$row( 'desklogo', 'width', __( 'Body width (mm)', 'personalized-3d-prints' ), '1' );
		$row( 'desklogo', 'height', __( 'Body height (mm)', 'personalized-3d-prints' ), '1' );
		$row( 'desklogo', 'thick', __( 'Body thickness (mm)', 'personalized-3d-prints' ), '0.5' );
		$row( 'desklogo', 'relief', __( 'Logo relief (mm)', 'personalized-3d-prints' ) );
		$row( 'desklogo', 'max_chars', __( 'Text maximum (characters)', 'personalized-3d-prints' ), '1' );
		echo '</table><h3>' . esc_html__( 'Face and base (animal and logo clocks)', 'personalized-3d-prints' ) . '</h3>';
		foreach ( P3DP_Desk::check( $s ) as $e ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $e ) . '</p></div>';
		}
		echo '<p class="description">' . esc_html__( 'The movement (sized as in the Photo Desk Clock settings) fits into the pocket at the back of the body; the separately printed face sits in a pocket at the front.', 'personalized-3d-prints' ) . '</p><table class="form-table">';
		$row( 'deskparts', 'dial', __( 'Face diameter (mm)', 'personalized-3d-prints' ), '0.5' );
		$row( 'deskparts', 'dial_t', __( 'Face thickness (mm)', 'personalized-3d-prints' ), '0.1' );
		$row( 'deskparts', 'dial_raise', __( 'Number relief (mm)', 'personalized-3d-prints' ), '0.1' );
		$row( 'deskparts', 'dial_fit', __( 'Face pocket clearance (mm)', 'personalized-3d-prints' ), '0.05' );
		$row( 'deskparts', 'wall', __( 'Wall in front of the pocket (mm)', 'personalized-3d-prints' ), '0.1' );
		$row( 'deskparts', 'rib', __( 'Grip ribs in the pocket (mm, 0: none)', 'personalized-3d-prints' ), '0.05' );
		$row( 'deskparts', 'base_depth', __( 'Base depth (mm)', 'personalized-3d-prints' ), '1' );
		$row( 'deskparts', 'base_height', __( 'Base height (mm)', 'personalized-3d-prints' ), '0.5' );
		$row( 'deskparts', 'slot', __( 'Base slot depth (mm)', 'personalized-3d-prints' ), '0.5' );
		$row( 'deskparts', 'slot_fit', __( 'Slot clearance (mm)', 'personalized-3d-prints' ), '0.05' );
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
			<h1><?php esc_html_e( 'Personalized 3D Prints', 'personalized-3d-prints' ); ?></h1>
			<?php if ( $msg ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( $msg ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! P3DP_Core::is_configured() ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'The prices below are examples. Design products cannot be purchased until you enter your own prices and click Save.', 'personalized-3d-prints' ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Products', 'personalized-3d-prints' ); ?></h2>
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
					(<?php echo esc_html( get_post_status( $id ) ); ?>, <a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>"><?php esc_html_e( 'edit', 'personalized-3d-prints' ); ?></a>)<br>
				<?php endforeach; ?>
				<?php if ( ! $ids ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<?php wp_nonce_field( 'p3dp_product' ); ?>
						<input type="hidden" name="action" value="p3dp_product">
						<input type="hidden" name="type" value="<?php echo esc_attr( $t ); ?>">
						<button class="button"><?php esc_html_e( 'Create product (draft)', 'personalized-3d-prints' ); ?></button>
					</form>
				<?php endif; ?>
				</td></tr>
			<?php endforeach; ?>
			</tbody></table>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:10px 0 0">
				<?php wp_nonce_field( 'p3dp_images' ); ?>
				<input type="hidden" name="action" value="p3dp_images">
				<button class="button"><?php esc_html_e( 'Add ready-made images to products without one', 'personalized-3d-prints' ); ?></button>
				<span class="description"><?php esc_html_e( 'Uses the preview images bundled with the plugin as product images (products that already have an image are not changed).', 'personalized-3d-prints' ); ?></span>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'p3dp_save' ); ?>
				<input type="hidden" name="action" value="p3dp_save">

				<h2><?php esc_html_e( 'Letters / Name', 'personalized-3d-prints' ); ?></h2>
				<table class="form-table">
					<?php self::num_row( 'text', 'min', __( 'Smallest letter (cm)', 'personalized-3d-prints' ), $s['text']['min'] ); ?>
					<?php self::num_row( 'text', 'max', __( 'Largest letter (cm)', 'personalized-3d-prints' ), $s['text']['max'] ); ?>
					<?php self::num_row( 'text', 'step', __( 'Size step (cm)', 'personalized-3d-prints' ), $s['text']['step'], '0.1', __( 'With 1, only whole centimeters can be chosen. With 0.5, values like 4.5 cm fall into the next price tier.', 'personalized-3d-prints' ) ); ?>
					<?php self::num_row( 'text', 'max_chars', __( 'Maximum characters', 'personalized-3d-prints' ), $s['text']['max_chars'], '1' ); ?>
					<tr><th><?php esc_html_e( 'Price per letter', 'personalized-3d-prints' ); ?></th><td><?php self::bands_fields( 'text', $s['text']['bands'] ); ?></td></tr>
				</table>

				<h2>Logo</h2>
				<table class="form-table">
					<?php self::num_row( 'logo', 'min', __( 'Smallest (cm)', 'personalized-3d-prints' ), $s['logo']['min'] ); ?>
					<?php self::num_row( 'logo', 'max', __( 'Largest (cm)', 'personalized-3d-prints' ), $s['logo']['max'] ); ?>
					<?php self::num_row( 'logo', 'step', __( 'Size step (cm)', 'personalized-3d-prints' ), $s['logo']['step'], '0.1' ); ?>
					<?php self::num_row( 'logo', 'thickness', __( 'Thickness (mm)', 'personalized-3d-prints' ), $s['logo']['thickness'], '0.1' ); ?>
					<tr><th><?php esc_html_e( 'Price (by longest side)', 'personalized-3d-prints' ); ?></th><td><?php self::bands_fields( 'logo', $s['logo']['bands'] ); ?></td></tr>
				</table>

				<h2><?php esc_html_e( 'Keychain', 'personalized-3d-prints' ); ?></h2>
				<table class="form-table">
					<?php self::num_row( 'keychain', 'min', __( 'Smallest (cm)', 'personalized-3d-prints' ), $s['keychain']['min'] ); ?>
					<?php self::num_row( 'keychain', 'max', __( 'Largest (cm)', 'personalized-3d-prints' ), $s['keychain']['max'] ); ?>
					<?php self::num_row( 'keychain', 'step', __( 'Size step (cm)', 'personalized-3d-prints' ), $s['keychain']['step'], '0.1' ); ?>
					<?php self::num_row( 'keychain', 'plate', __( 'Base thickness (mm)', 'personalized-3d-prints' ), $s['keychain']['plate'], '0.1' ); ?>
					<?php self::num_row( 'keychain', 'relief', __( 'Relief height (mm)', 'personalized-3d-prints' ), $s['keychain']['relief'], '0.1' ); ?>
					<?php self::num_row( 'keychain', 'chain', sprintf( /* translators: %s: currency symbol */ __( 'Chain fee (%s, per item)', 'personalized-3d-prints' ), self::cur() ), $s['keychain']['chain'], '0.5', __( 'Keychain price = price of the design + chain. A logo keychain uses the logo tiers (longest side); a text keychain uses the smallest per-letter price.', 'personalized-3d-prints' ) ); ?>
				</table>

				<?php self::clock_settings( $s['clock'] ); ?>
				<?php self::clock_settings( $s['deskphoto'], 'deskphoto' ); ?>
				<?php self::desk_settings( $s ); ?>

				<?php
				$diag_remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '-';
				$diag_cf     = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '-';
				?>
				<p class="description" id="p3dp-ipdiag"><?php esc_html_e( 'IP check (for the upload limit): seen by the server', 'personalized-3d-prints' ); ?> <code><?php echo esc_html( $diag_remote ); ?></code> · CF-Connecting-IP <code><?php echo esc_html( $diag_cf ); ?></code> · <?php esc_html_e( 'used by the plugin', 'personalized-3d-prints' ); ?> <code><?php echo esc_html( P3DP_Uploads::client_ip() ); ?></code></p>
				<p class="description" id="p3dp-storage"><?php esc_html_e( 'File storage:', 'personalized-3d-prints' ); ?> <?php echo 0 === strpos( P3DP_Uploads::root(), trailingslashit( wp_upload_dir()['basedir'] ) ) ? esc_html__( 'inside the uploads folder, in a folder with an unguessable name', 'personalized-3d-prints' ) : esc_html__( 'in the folder set by the p3dp_private_root filter', 'personalized-3d-prints' ); ?></p>

				<h2><?php esc_html_e( 'Colors and uploads', 'personalized-3d-prints' ); ?></h2>
				<table class="form-table">
					<tr><th><?php esc_html_e( 'Page that shows the design cards', 'personalized-3d-prints' ); ?></th><td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'cards_page',
								'selected'          => (int) $s['cards_page'],
								'show_option_none'  => esc_html__( '— None (I will use the shortcode) —', 'personalized-3d-prints' ),
								'option_none_value' => '0',
							)
						);
						?>
						<p class="description"><?php esc_html_e( 'Cards for your published design products are added to the top of the selected page. You can also place the shortcode anywhere:', 'personalized-3d-prints' ); ?> <code>[personalized_3d_prints]</code></p>
					</td></tr>
					<tr><th><?php esc_html_e( 'Disk limit for pending uploads (MB)', 'personalized-3d-prints' ); ?></th><td><input type="number" step="1" min="50" name="quota_mb" value="<?php echo esc_attr( $s['quota_mb'] ); ?>">
						<p class="description"><?php esc_html_e( 'If design files that have not become orders exceed this limit, new uploads are refused (protects against disk-filling attacks). These files are deleted automatically after 3 days.', 'personalized-3d-prints' ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'Keep order files (days)', 'personalized-3d-prints' ); ?></th><td><input type="number" step="1" min="0" name="order_keep_days" value="<?php echo esc_attr( $s['order_keep_days'] ); ?>">
						<p class="description"><?php esc_html_e( '0: forever. For example, with 180 the customer\'s uploaded logo/photo and print files are deleted after 180 days (personal data retention).', 'personalized-3d-prints' ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'Color palette', 'personalized-3d-prints' ); ?></th><td>
						<textarea name="palette" rows="10" cols="40" class="code"><?php echo esc_textarea( implode( "\n", array_map( function ( $p ) { return $p['name'] . ' ' . $p['hex']; }, $s['palette'] ) ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One color per line: name and #RRGGBB code. Customers can also pick any RGB color.', 'personalized-3d-prints' ); ?></p>
					</td></tr>
					<tr><th><?php esc_html_e( 'Maximum logo file size (MB)', 'personalized-3d-prints' ); ?></th><td><input type="number" step="0.5" name="max_upload_mb" value="<?php echo esc_attr( $s['max_upload_mb'] ); ?>"></td></tr>
					<tr><th><?php esc_html_e( 'Minimum logo size (pixels)', 'personalized-3d-prints' ); ?></th><td><input type="number" step="1" name="min_pixels" value="<?php echo esc_attr( $s['min_pixels'] ); ?>"></td></tr>
				</table>
				<?php submit_button( __( 'Save', 'personalized-3d-prints' ) ); ?>
			</form>

			<h2><?php esc_html_e( 'Letter STL files', 'personalized-3d-prints' ); ?> (<?php echo esc_html( $set['name'] ); ?>)</h2>
			<p><?php esc_html_e( 'Upload these to download the letters as STL files scaled to the ordered size in the order screen. File names: a.stl … z.stl and c_cedilla, g_breve, i_dot, o_umlaut, s_cedilla, u_umlaut (.stl). You can select the letter ZIPs from the plugin\'s GitHub page directly.', 'personalized-3d-prints' ); ?></p>
			<?php
			$miss = array();
			foreach ( $set['letters'] as $l => $d ) {
				if ( ! P3DP_STL::letter_path( $set['key'], $d['s'] ) ) {
					$miss[] = $l;
				}
			}
			?>
			<p><?php esc_html_e( 'Installed:', 'personalized-3d-prints' ); ?> <strong><?php echo esc_html( count( $set['letters'] ) - count( $miss ) ); ?>/<?php echo esc_html( count( $set['letters'] ) ); ?></strong>
			<?php if ( $miss ) : ?> · <?php esc_html_e( 'Missing:', 'personalized-3d-prints' ); ?> <?php echo esc_html( implode( ' ', $miss ) ); ?><?php endif; ?></p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'p3dp_upload' ); ?>
				<input type="hidden" name="action" value="p3dp_upload">
				<input type="file" name="stl[]" accept=".stl,.zip" multiple>
				<?php submit_button( __( 'Upload STL', 'personalized-3d-prints' ), 'secondary', 'submit', false ); ?>
				<p class="description"><?php esc_html_e( 'Server upload limit (total per upload):', 'personalized-3d-prints' ); ?> <?php echo esc_html( size_format( wp_max_upload_size() ) ); ?>. <?php esc_html_e( 'If you exceed it, upload in several batches.', 'personalized-3d-prints' ); ?></p>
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
			wp_die( esc_html__( 'You do not have permission to do this.', 'personalized-3d-prints' ) );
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
		self::back( __( 'Settings saved.', 'personalized-3d-prints' ) );
	}

	public static function upload_stl() {
		check_admin_referer( 'p3dp_upload' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'personalized-3d-prints' ) );
		}
		$set   = P3DP_Core::letter_set();
		$slugs = wp_list_pluck( $set['letters'], 's' );
		if ( empty( $_FILES['stl'] ) || ! is_array( $_FILES['stl']['name'] ?? null ) ) {
			self::back( __( 'No file selected.', 'personalized-3d-prints' ) );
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
					$skip[] = $name . ' ' . __( '(the server has no ZIP support)', 'personalized-3d-prints' );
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
			$one = array(
				'name'     => $slug . '.stl',
				'type'     => 'model/stl',
				'tmp_name' => $tmp,
				'error'    => UPLOAD_ERR_OK,
				'size'     => filesize( $tmp ),
			);
			// WordPress STL türünü tanımaz; içerik yukarıda doğrulandığı için yalnızca bu yüklemede tanıtılır.
			$as_stl = function ( $r ) {
				$r['ext']  = 'stl';
				$r['type'] = 'model/stl';
				return $r;
			};
			add_filter( 'wp_check_filetype_and_ext', $as_stl, 999 );
			$ok = P3DP_Uploads::store( $one, $dir . $slug . '.stl', array( 'stl' => 'model/stl' ) );
			remove_filter( 'wp_check_filetype_and_ext', $as_stl, 999 );
			if ( $ok ) {
				$done[] = $slug;
			} else {
				$skip[] = $name;
			}
		}
		$done = array_unique( $done );
		$msg  = $done ? __( 'Uploaded:', 'personalized-3d-prints' ) . ' ' . implode( ' ', $done ) . '.' : __( 'No files were uploaded.', 'personalized-3d-prints' );
		if ( $skip ) {
			$msg .= ' ' . __( 'Skipped:', 'personalized-3d-prints' ) . ' ' . implode( ', ', $skip ) . ' ' . __( '(the file name must be one from the list and the file must be a binary STL within the size limit).', 'personalized-3d-prints' );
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
			wp_die( esc_html__( 'You do not have permission to do this.', 'personalized-3d-prints' ) );
		}
		$type  = sanitize_key( wp_unslash( $_POST['type'] ?? 'text' ) );
		$names = array(
			'text'     => array( __( 'Personalized 3D Letters and Names', 'personalized-3d-prints' ), __( 'Type your name or any text, choose the letter size and color, and rotate it in the 3D preview.', 'personalized-3d-prints' ) ),
			'logo'     => array( __( '3D Logo Print', 'personalized-3d-prints' ), __( 'Upload your logo as JPG or PNG, choose the size and colors, and see the price instantly.', 'personalized-3d-prints' ) ),
			'keychain' => array( __( 'Personalized Keychain', 'personalized-3d-prints' ), __( 'A keychain with your logo or name: see it with its ring and chain in the preview.', 'personalized-3d-prints' ) ),
			'clock'    => array( __( 'Photo Wall Clock', 'personalized-3d-prints' ), __( 'Upload your photo, choose the shape and case color. The face is printed layer by layer with 4 filaments using the "3D painting" technique.', 'personalized-3d-prints' ) ),
			'deskphoto'  => array( __( 'Photo Desk Clock', 'personalized-3d-prints' ), __( 'Upload your photo, choose the shape and case color. The 15 cm face is printed with 4 filaments using the "3D painting" technique; it stands on the desk with its back stand.', 'personalized-3d-prints' ) ),
			'deskdial'   => array( __( 'Teaching Desk Clock', 'personalized-3d-prints' ), __( 'Teach kids to tell time with a face that has colored segments, numbers and minutes. Choose the colors and add a name.', 'personalized-3d-prints' ) ),
			'deskanimal' => array( __( 'Animal Desk Clock', 'personalized-3d-prints' ), __( 'Bear, cat, owl or dinosaur: choose the colors and we will put the name on the base. Decorative; not suitable for children under 3.', 'personalized-3d-prints' ) ),
			'desklogo'   => array( __( 'Logo Desk Clock', 'personalized-3d-prints' ), __( 'Upload your logo, choose the body and base color and add your slogan. For offices and gifts.', 'personalized-3d-prints' ) ),
		);
		if ( ! isset( $names[ $type ] ) ) {
			wp_die( esc_html__( 'Invalid type.', 'personalized-3d-prints' ) );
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
			wp_die( esc_html__( 'You do not have permission to do this.', 'personalized-3d-prints' ) );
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
		self::back( $done ? __( 'Image added:', 'personalized-3d-prints' ) . ' ' . implode( ', ', $done ) . '.' : __( 'No products without an image were found.', 'personalized-3d-prints' ) );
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
		add_meta_box( 'p3dp-print', __( 'Print info (Personalized 3D Prints)', 'personalized-3d-prints' ), array( __CLASS__, 'render_box' ), $screen, 'normal', 'high' );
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
				$spec['type_name'] = __( 'Letters / Name', 'personalized-3d-prints' );
				$spec['colors']    = array();
				$spec['upload']    = '';
			}
			$qty = $item->get_quantity();
			echo '<div style="margin-bottom:22px;padding-bottom:16px;border-bottom:1px solid #eee">';
			echo '<p style="margin:4px 0"><span style="background:#2271b1;color:#fff;border-radius:4px;padding:2px 8px">' . esc_html( $spec['type_name'] ) . '</span>';
			if ( $qty > 1 ) {
				echo ' <strong>' . esc_html__( 'Quantity:', 'personalized-3d-prints' ) . ' ' . esc_html( $qty ) . '</strong>';
			}
			echo '</p>';
			echo '<div style="display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap;margin:10px 0">' . P3DP_STL::inline_preview( $spec ) . '<div>'; // phpcs:ignore

			if ( P3DP_Desk::is_desk( $spec['type'] ) ) {
				$meta = P3DP_Uploads::meta( $spec['upload'] );
				foreach ( P3DP_Desk::visible_meta( $spec ) as $k => $v ) {
					if ( __( 'Product', 'personalized-3d-prints' ) !== $k ) {
						echo '<p style="margin:0 0 4px">' . esc_html( $k ) . ': <strong>' . esc_html( $v ) . '</strong></p>';
					}
				}
				echo '<p>';
				$roles = P3DP_Desk::color_roles( $spec['type'] );
				foreach ( $spec['colors'] as $i => $c ) {
					echo esc_html( $roles[ $i ] ?? '' ) . ': ' . self::swatch( $c ) . '<br>'; // phpcs:ignore
				}
				echo '</p></div></div><p>';
				echo '<a class="button button-primary" href="' . esc_url( P3DP_STL::url( $item_id, 'zip' ) ) . '">' . esc_html__( 'Download all as ZIP', 'personalized-3d-prints' ) . '</a> ';
				foreach ( P3DP_STL::clock_parts( $spec ) as $part => $label ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'clock:' . $part ) ) . '">' . esc_html( ucfirst( $label ) ) . ' STL</a> ';
				}
				foreach ( (array) ( $meta['parts'] ?? array() ) as $part ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'design:' . $part ) ) . '">' . esc_html( $part ) . '</a> ';
				}
				if ( ! empty( $meta['logo'] ) ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'design:' . $meta['logo'] ) ) . '">' . esc_html__( 'Original logo', 'personalized-3d-prints' ) . '</a>';
				}
				echo '</p><p class="description">' . esc_html__( 'The ZIP includes a print and assembly note.', 'personalized-3d-prints' ) . '</p></div>';
				continue;
			}
			if ( P3DP_Core::is_photo( $spec['type'] ) ) {
				$c    = P3DP_Clock::normalize( $spec['clock'] ?? array() );
				$meta = P3DP_Uploads::meta( $spec['upload'] );
				echo '<p style="font-size:18px;margin:0 0 6px"><strong>' . esc_html( $spec['shape_name'] ) . '</strong> · ' . esc_html( P3DP_Cart::num( $spec['dims_mm'][0] ) . ' × ' . P3DP_Cart::num( $spec['dims_mm'][1] ) . ' × ' . P3DP_Cart::num( $spec['dims_mm'][2] ) ) . ' mm</p>';
				echo '<p>' . esc_html__( 'Case:', 'personalized-3d-prints' ) . ' ' . self::swatch( $spec['case_color'] ) . '<br>' . esc_html__( 'Hands:', 'personalized-3d-prints' ) . ' <strong>' . esc_html( $spec['hand_name'] ) . '</strong></p>'; // phpcs:ignore
				echo '<p><strong>' . esc_html__( 'Face filaments', 'personalized-3d-prints' ) . '</strong> (' . esc_html( sprintf( /* translators: %s: layer height in mm */ __( 'layer %s mm, 100%% infill', 'personalized-3d-prints' ), P3DP_Cart::num( $c['layer'] ) ) ) . '):<br>';
				foreach ( $c['filaments'] as $i => $f ) {
					echo esc_html__( 'Head', 'personalized-3d-prints' ) . ' ' . ( (int) $i + 1 ) . ': ' . self::swatch( $f['hex'] ) . ' ' . esc_html( $f['name'] ) . ' · ' . ( $i ? esc_html( sprintf( /* translators: %s: height in mm */ __( 'after %s mm', 'personalized-3d-prints' ), P3DP_Cart::num( $f['from'] ) ) ) : esc_html__( 'start', 'personalized-3d-prints' ) ) . '<br>'; // phpcs:ignore
				}
				echo '</p></div></div><p>';
				echo '<a class="button button-primary" href="' . esc_url( P3DP_STL::url( $item_id, 'zip' ) ) . '">' . esc_html__( 'Download all as ZIP', 'personalized-3d-prints' ) . '</a> ';
				echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'clock:face' ) ) . '">' . esc_html__( 'Face STL', 'personalized-3d-prints' ) . '</a> ';
				echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'clock:case' ) ) . '">' . esc_html__( 'Case STL', 'personalized-3d-prints' ) . '</a> ';
				if ( ! empty( $c['leg'] ) ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'clock:leg' ) ) . '">' . esc_html__( 'Stand STL', 'personalized-3d-prints' ) . '</a> ';
				}
				if ( ! empty( $meta['photo'] ) ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'design:' . $meta['photo'] ) ) . '">' . esc_html__( 'Original photo', 'personalized-3d-prints' ) . '</a>';
				}
				echo '</p><p class="description">' . esc_html__( 'The ZIP includes a print note (filament swap heights). The face STL is large (~50-70 MB); compressed in the ZIP it is ~8 MB.', 'personalized-3d-prints' ) . '</p>';
				echo '</div>';
				continue;
			}
			if ( 'text' === $spec['type'] ) {
				echo '<p style="font-size:22px;letter-spacing:3px;margin:0 0 6px"><strong>' . esc_html( $spec['text'] ) . '</strong></p>';
				echo '<p>' . esc_html__( 'Size:', 'personalized-3d-prints' ) . ' <strong>' . esc_html( P3DP_Cart::num( $spec['size_cm'] ) ) . ' cm</strong> · ' . esc_html__( 'Slicer scale:', 'personalized-3d-prints' ) . ' <strong>' . esc_html( P3DP_Cart::num( $spec['scale_pct'] ) ) . ' %</strong> · ' . esc_html__( 'Letters:', 'personalized-3d-prints' ) . ' <strong>' . esc_html( $spec['letter_count'] * $qty ) . '</strong></p>';
				echo '</div></div>';
				echo '<table class="widefat striped" style="max-width:860px"><thead><tr><th>' . esc_html__( 'Letter', 'personalized-3d-prints' ) . '</th><th>' . esc_html__( 'Qty', 'personalized-3d-prints' ) . '</th><th>' . esc_html__( 'Color', 'personalized-3d-prints' ) . '</th><th>' . esc_html__( 'Width', 'personalized-3d-prints' ) . '</th><th>' . esc_html__( 'Height', 'personalized-3d-prints' ) . '</th><th>' . esc_html__( 'Thickness', 'personalized-3d-prints' ) . '</th><th>STL</th></tr></thead><tbody>';
				$all = true;
				foreach ( $spec['rows'] as $row ) {
					$slug = $row['slug'] ?? strtolower( $row['letter'] );
					$has  = (bool) P3DP_STL::letter_path( $spec['set'], $slug );
					$all  = $all && $has;
					echo '<tr><td><strong>' . esc_html( $row['letter'] ) . '</strong></td><td>' . esc_html( $row['count'] * $qty ) . '</td><td>' . ( ! empty( $row['color'] ) ? self::swatch( $row['color'] ) : '-' ) . '</td>'; // phpcs:ignore
					echo '<td>' . esc_html( P3DP_Cart::num( $row['w_mm'] ) ) . ' mm</td><td>' . esc_html( P3DP_Cart::num( $row['h_mm'] ) ) . ' mm</td><td>' . esc_html( P3DP_Cart::num( $row['d_mm'] ) ) . ' mm</td>';
					echo '<td>' . ( $has ? '<a href="' . esc_url( P3DP_STL::url( $item_id, 'letter:' . $slug ) ) . '">' . esc_html__( 'Scaled STL', 'personalized-3d-prints' ) . '</a>' : '<span style="color:#999">' . esc_html__( 'not uploaded', 'personalized-3d-prints' ) . '</span>' ) . '</td></tr>';
				}
				echo '</tbody></table>';
				echo '<p><a class="button button-primary" href="' . esc_url( P3DP_STL::url( $item_id, 'zip' ) ) . '">' . esc_html__( 'Download all as ZIP', 'personalized-3d-prints' ) . '</a>';
				if ( ! $all ) {
					echo ' <em>' . esc_html__( 'Some letter STL files are not uploaded. Upload them on the settings page:', 'personalized-3d-prints' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=personalized-3d-prints' ) ) . '">' . esc_html__( 'Personalized 3D Prints', 'personalized-3d-prints' ) . '</a></em>';
				}
				echo '</p>';
			} else {
				$meta = P3DP_Uploads::meta( $spec['upload'] );
				if ( 'text' === $spec['source'] ) {
					echo '<p style="font-size:20px;margin:0 0 6px"><strong>' . esc_html( $spec['text'] ) . '</strong></p>';
				}
				echo '<p>' . esc_html__( 'Size:', 'personalized-3d-prints' ) . ' <strong>' . esc_html( P3DP_Cart::num( $spec['size_cm'] ) ) . ' cm</strong>';
				if ( $spec['dims_mm'] ) {
					echo ' (' . esc_html( P3DP_Cart::num( $spec['dims_mm'][0] ) ) . ' × ' . esc_html( P3DP_Cart::num( $spec['dims_mm'][1] ) ) . ' mm, ' . esc_html__( 'thickness', 'personalized-3d-prints' ) . ' ' . esc_html( P3DP_Cart::num( $spec['thickness'] ) ) . ' mm)';
				}
				echo '</p><p>' . esc_html__( 'Colors:', 'personalized-3d-prints' ) . '<br>';
				foreach ( $spec['colors'] as $i => $c ) {
					echo ( count( $spec['colors'] ) > 1 ? esc_html__( 'Color', 'personalized-3d-prints' ) . ' ' . ( (int) $i + 1 ) . ': ' : '' ) . self::swatch( $c ) . '<br>'; // phpcs:ignore
				}
				if ( $spec['plate_color'] ) {
					echo esc_html__( 'Base:', 'personalized-3d-prints' ) . ' ' . self::swatch( $spec['plate_color'] ) . '<br>'; // phpcs:ignore
				}
				echo '</p></div></div><p>';
				if ( ! empty( $meta['logo'] ) ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'design:' . $meta['logo'] ) ) . '">' . esc_html__( 'Original logo', 'personalized-3d-prints' ) . ' (' . esc_html( $meta['logo_name'] ?? '' ) . ')</a> ';
				}
				foreach ( (array) ( $meta['parts'] ?? array() ) as $part ) {
					echo '<a class="button" href="' . esc_url( P3DP_STL::url( $item_id, 'design:' . $part ) ) . '">' . esc_html( $part ) . '</a> ';
				}
				echo '<a class="button button-primary" href="' . esc_url( P3DP_STL::url( $item_id, 'zip' ) ) . '">' . esc_html__( 'Download all as ZIP', 'personalized-3d-prints' ) . '</a></p>';
				echo '<p class="description">' . esc_html__( 'The STL parts were generated at real size (mm) from the design the customer saw on screen. Each color is a separate part; combine them in place for multi-color printing. Check the logo conversion before printing.', 'personalized-3d-prints' ) . '</p>';
			}
			echo '</div>';
		}
	}
}
