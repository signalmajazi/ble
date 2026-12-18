<?php
/**
 * Caption template renderer.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Template engine for message captions.
 */
class Resanyar_Template {

	/**
	 * Available built-in placeholders with descriptions.
	 *
	 * @return array<string, string>
	 */
	public static function placeholders() {
		return array(
			'{title}'       => __( 'عنوان مطلب', 'resanyar' ),
			'{description}' => __( 'توضیحات (خلاصه یا محتوا)', 'resanyar' ),
			'{link}'        => __( 'لینک مطلب', 'resanyar' ),
			'{site_name}'   => __( 'نام سایت', 'resanyar' ),
			'{site_url}'    => __( 'آدرس سایت', 'resanyar' ),
			'{date}'        => __( 'تاریخ انتشار', 'resanyar' ),
			'{author}'      => __( 'نویسنده', 'resanyar' ),
			'{categories}'  => __( 'دسته‌ها', 'resanyar' ),
			'{tags}'        => __( 'برچسب‌ها', 'resanyar' ),
			'{footer}'      => __( 'متن پایانی (از تنظیمات عمومی)', 'resanyar' ),
			'{meta:key}'    => __( 'هر فیلد دلخواه یا ACF با کلید آن، مثل {meta:released}', 'resanyar' ),
		);
	}

	/**
	 * Render the template with collected data.
	 *
	 * @param string $template Template text.
	 * @param array  $data     Collected data from Resanyar_Fields::collect().
	 * @return string
	 */
	public static function render( $template, array $data ) {
		$template = (string) $template;

		$replacements = array();
		foreach ( array( 'title', 'description', 'link', 'site_url', 'site_name', 'date', 'author', 'categories', 'tags', 'footer' ) as $key ) {
			$replacements[ '{' . $key . '}' ] = isset( $data[ $key ] ) ? (string) $data[ $key ] : '';
		}

		$rendered = strtr( $template, $replacements );

		// Custom fields: {meta:field_key}.
		$rendered = preg_replace_callback(
			'/\{meta:([A-Za-z0-9_\-]+)\}/',
			function ( $matches ) use ( $data ) {
				$key = $matches[1];
				if ( isset( $data['post_id'] ) ) {
					$value = Resanyar_Fields::meta_value( $key, (int) $data['post_id'] );
					if ( is_array( $value ) ) {
						if ( isset( $value['url'] ) ) {
							$value = $value['url'];
						} elseif ( isset( $value['title'] ) ) {
							$value = $value['title'];
						} else {
							$value = '';
						}
					}
					$value = is_scalar( $value ) ? html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
					return wp_strip_all_tags( $value );
				}
				return '';
			},
			$rendered
		);

		// Remove any leftover unknown placeholders so they never reach the messengers.
		$rendered = preg_replace( '/\{[a-zA-Z0-9_\-:]+\}/', '', $rendered );

		return resanyar_normalize_text( $rendered );
	}
}
