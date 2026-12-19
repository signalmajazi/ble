<?php
/**
 * Plugin Name:       رسانیار
 * Plugin URI:        https://github.com/signalmajazi/ble
 * Description:       ارسال خودکار مطالب سایت به پیام‌رسان‌ها؛ ایتا، بله، تلگرام، روبیکا، سروش پلاس و وب‌هوک. مناسب هر نوع سایت (خبری، فیلم، وبلاگ و فروشگاهی) با قالب پیام، چند کانال، زمان‌بندی، ارسال مجدد خودکار، ربات انتشار و مدیریت دیدگاه‌ها.
 * Version:           1.7.0
 * Author:            signalmajazi
 * Author URI:        https://github.com/signalmajazi
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       resanyar
 * Domain Path:       /languages
 * Requires at least: 5.6
 * Requires PHP:      7.4
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RESANYAR_VERSION', '1.7.0' );
define( 'RESANYAR_FILE', __FILE__ );
define( 'RESANYAR_DIR', plugin_dir_path( __FILE__ ) );
define( 'RESANYAR_URL', plugin_dir_url( __FILE__ ) );
define( 'RESANYAR_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Class autoloader.
 *
 * Maps `Resanyar_Example_Name` to `class-resanyar-example-name.php`
 * inside the includes, senders or admin directory.
 *
 * @param string $class_name Class name.
 * @return void
 */
spl_autoload_register(
	function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'Resanyar_' ) ) {
			return;
		}

		$slug = strtolower( str_replace( '_', '-', $class_name ) );
		$file = 'class-' . $slug . '.php';

		$directories = array(
			RESANYAR_DIR . 'includes/',
			RESANYAR_DIR . 'includes/senders/',
			RESANYAR_DIR . 'includes/bot/',
			RESANYAR_DIR . 'includes/modules/',
			RESANYAR_DIR . 'admin/',
		);

		foreach ( $directories as $directory ) {
			if ( file_exists( $directory . $file ) ) {
				require_once $directory . $file;
				return;
			}
		}
	}
);

require_once RESANYAR_DIR . 'includes/helpers.php';

Resanyar_Plugin::instance();
