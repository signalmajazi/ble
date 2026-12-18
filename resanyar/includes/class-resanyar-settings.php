<?php
/**
 * Settings storage and sanitization.
 *
 * All plugin settings live in a single option as an associative array.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings repository.
 */
class Resanyar_Settings {

	const OPTION = 'resanyar_settings';

	/**
	 * Platform keys managed by the plugin.
	 *
	 * @return string[]
	 */
	public static function platform_keys() {
		return array( 'eitaa', 'bale', 'telegram', 'rubika', 'soroush' );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		$platform_defaults = array(
			'enabled'     => 0,
			'token'       => '',
			'chat_id'     => '',
			'delay'       => 30,
			'disable_ssl' => 0,
		);

		$platforms = array();
		foreach ( self::platform_keys() as $key ) {
			$platforms[ $key ] = $platform_defaults;
		}
		$platforms['telegram']['proxy_enabled'] = 0;
		$platforms['telegram']['proxy_url']     = '';

		return array(
			'general'   => array(
				'post_types'      => array( 'post' ),
				'send_on_update'  => 0,
				'footer_text'     => '',
				'max_description' => 600,
				'debug_mode'      => 0,
			),
			'fields'    => array(
				'title'       => array(
					'source'   => 'post_title',
					'meta_key' => '',
				),
				'description' => array(
					'source'   => 'post_excerpt',
					'meta_key' => '',
				),
				'image'       => array(
					'source'   => 'featured',
					'meta_key' => '',
				),
			),
			'template'  => "{title}\n\n{description}\n\n🔗 {link}\n\n{footer}",
			'platforms' => $platforms,
		);
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return self::merge( self::defaults(), $saved );
	}

	/**
	 * Recursively merge saved values onto defaults, keeping only known keys.
	 *
	 * @param array $defaults Default values.
	 * @param array $saved    Saved values.
	 * @return array
	 */
	private static function merge( array $defaults, array $saved ) {
		$result = $defaults;

		foreach ( $defaults as $key => $default_value ) {
			if ( ! array_key_exists( $key, $saved ) ) {
				continue;
			}

			$saved_value = $saved[ $key ];

			if ( is_array( $default_value ) && is_array( $saved_value ) ) {
				// List values (such as post_types) are replaced, not merged.
				if ( self::is_list( $default_value ) ) {
					$result[ $key ] = $saved_value;
				} elseif ( 0 === count( $default_value ) ) {
					$result[ $key ] = $saved_value;
				} else {
					$result[ $key ] = self::merge( $default_value, $saved_value );
				}
			} else {
				$result[ $key ] = $saved_value;
			}
		}

		return $result;
	}

	/**
	 * Whether an array is a sequential list.
	 *
	 * @param array $array Array to test.
	 * @return bool
	 */
	private static function is_list( array $array ) {
		return array_keys( $array ) === range( 0, count( $array ) - 1 );
	}

	/**
	 * Get the general section.
	 *
	 * @return array
	 */
	public static function general() {
		$all = self::all();
		return $all['general'];
	}

	/**
	 * Get a single general value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public static function get_general( $key, $default = null ) {
		$general = self::general();
		return array_key_exists( $key, $general ) ? $general[ $key ] : $default;
	}

	/**
	 * Get supported post types.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = self::get_general( 'post_types', array( 'post' ) );
		if ( ! is_array( $types ) ) {
			$types = array( 'post' );
		}
		$types = array_values( array_filter( array_map( 'sanitize_key', $types ) ) );

		return $types ? $types : array( 'post' );
	}

	/**
	 * Get the caption template.
	 *
	 * @return string
	 */
	public static function template() {
		$all = self::all();
		return (string) $all['template'];
	}

	/**
	 * Get field mapping settings.
	 *
	 * @return array
	 */
	public static function fields() {
		$all = self::all();
		return $all['fields'];
	}

	/**
	 * Get configuration for one platform merged with defaults.
	 *
	 * @param string $platform Platform key.
	 * @return array
	 */
	public static function platform( $platform ) {
		$all       = self::all();
		$platforms = $all['platforms'];
		if ( isset( $platforms[ $platform ] ) ) {
			return $platforms[ $platform ];
		}

		$defaults = self::defaults();
		return isset( $defaults['platforms'][ $platform ] ) ? $defaults['platforms'][ $platform ] : array();
	}

	/**
	 * Replace a top-level section and persist.
	 *
	 * @param string $section Section key (general, fields, template, platforms).
	 * @param mixed  $value   New value.
	 * @return void
	 */
	public static function update_section( $section, $value ) {
		$all              = self::all();
		$all[ $section ]  = $value;
		update_option( self::OPTION, $all );
	}

	/**
	 * Sanitize general settings from form input.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize_general( array $input ) {
		$public_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $public_types['attachment'] );

		$post_types = array();
		if ( isset( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			foreach ( $input['post_types'] as $type ) {
				$type = sanitize_key( $type );
				if ( isset( $public_types[ $type ] ) ) {
					$post_types[] = $type;
				}
			}
		}
		$post_types = array_values( array_unique( $post_types ) );
		if ( empty( $post_types ) ) {
			$post_types = array( 'post' );
		}

		$max_description = isset( $input['max_description'] ) ? absint( $input['max_description'] ) : 600;
		$max_description = min( $max_description, 5000 );

		return array(
			'post_types'      => $post_types,
			'send_on_update'  => empty( $input['send_on_update'] ) ? 0 : 1,
			'footer_text'     => isset( $input['footer_text'] ) ? sanitize_textarea_field( $input['footer_text'] ) : '',
			'max_description' => $max_description,
			'debug_mode'      => empty( $input['debug_mode'] ) ? 0 : 1,
		);
	}

	/**
	 * Sanitize platform settings from form input.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize_platforms( array $input ) {
		$clean = array();

		foreach ( self::platform_keys() as $key ) {
			$row = isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? $input[ $key ] : array();

			$delay = isset( $row['delay'] ) ? absint( $row['delay'] ) : 30;
			$delay = min( $delay, DAY_IN_SECONDS );

			$clean[ $key ] = array(
				'enabled'     => empty( $row['enabled'] ) ? 0 : 1,
				'token'       => isset( $row['token'] ) ? sanitize_text_field( $row['token'] ) : '',
				'chat_id'     => isset( $row['chat_id'] ) ? sanitize_text_field( $row['chat_id'] ) : '',
				'delay'       => $delay,
				'disable_ssl' => empty( $row['disable_ssl'] ) ? 0 : 1,
			);
		}

		$telegram                  = isset( $input['telegram'] ) && is_array( $input['telegram'] ) ? $input['telegram'] : array();
		$clean['telegram']['proxy_enabled'] = empty( $telegram['proxy_enabled'] ) ? 0 : 1;
		$clean['telegram']['proxy_url']     = isset( $telegram['proxy_url'] ) ? esc_url_raw( trim( $telegram['proxy_url'] ) ) : '';

		return $clean;
	}

	/**
	 * Sanitize template and field mapping input.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize_template( array $input ) {
		$current = self::all();
		$fields  = $current['fields'];

		$input_fields = isset( $input['fields'] ) && is_array( $input['fields'] ) ? $input['fields'] : array();

		$allowed = array(
			'title'       => array( 'post_title', 'meta' ),
			'description' => array( 'post_excerpt', 'post_content', 'meta' ),
			'image'       => array( 'featured', 'meta', 'none' ),
		);

		foreach ( $allowed as $field_key => $sources ) {
			$row    = isset( $input_fields[ $field_key ] ) && is_array( $input_fields[ $field_key ] ) ? $input_fields[ $field_key ] : array();
			$source = isset( $row['source'] ) ? sanitize_key( $row['source'] ) : '';

			if ( ! in_array( $source, $sources, true ) ) {
				$source = $sources[0];
			}

			$fields[ $field_key ] = array(
				'source'   => $source,
				'meta_key' => isset( $row['meta_key'] ) ? sanitize_text_field( $row['meta_key'] ) : '',
			);
		}

		$template = isset( $input['template'] ) ? sanitize_textarea_field( $input['template'] ) : '';
		if ( '' === trim( $template ) ) {
			$template = self::defaults()['template'];
		}

		return array(
			'fields'   => $fields,
			'template' => $template,
		);
	}
}
