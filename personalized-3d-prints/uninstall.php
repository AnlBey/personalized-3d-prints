<?php
/**
 * Eklenti silinirken ayarları ve geçici kayıtları temizler.
 *
 * Müşterilerin sipariş dosyaları (logo, fotoğraf, STL) siparişlerin parçası olduğu için SİLİNMEZ;
 * yeri "p3dp_private_root" ayarında yazılıdır. Silmek isterseniz o klasörü elle kaldırın.
 *
 * @package Personalized3DPrints
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'p3dp_settings' );
delete_transient( 'p3dp_rl_global' );
delete_transient( 'p3dp_pending_bytes' );
wp_clear_scheduled_hook( 'p3dp_cleanup' );
