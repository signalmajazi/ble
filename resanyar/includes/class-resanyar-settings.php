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

		$templates = array();
		foreach ( Resanyar_Template::site_types() as $type => $info ) {
			$templates[ $type ] = $info['default'];
		}

		return array(
			'general'   => array(
				'post_types'      => array( 'post' ),
				'send_on_update'  => 0,
				'footer_text'     => '',
				'max_description' => 600,
				'debug_mode'      => 0,
			),
			'site_type' => '',
			'templates' => $templates,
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
			'platforms' => $platforms,
		);
	}

	/**
	 * Cached settings for the current request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Clear the in-request cache.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		self::$cache = null;
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$settings = self::merge( self::defaults(), $saved );

		// Migrate the single template stored by versions before 1.1.0.
		if ( empty( $saved['templates'] ) && ! empty( $saved['template'] ) && is_string( $saved['template'] ) ) {
			$legacy_type = isset( $saved['site_type'] ) ? (string) $saved['site_type'] : '';
			$legacy_type = self::resolve_site_type( $legacy_type );
			$settings['templates'][ $legacy_type ] = $saved['template'];
		}

		self::$cache = $settings;

		return self::$cache;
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
	 * Resolve a site type key, falling back to the automatically detected type.
	 *
	 * @param string $type Stored site type key.
	 * @return string
	 */
	public static function resolve_site_type( $type = '' ) {
		$type = sanitize_key( (string) $type );
		if ( Resanyar_Template::is_site_type( $type ) ) {
			return $type;
		}

		return Resanyar_Template::detect_site_type();
	}

	/**
	 * Active site type (news|movie|shop|blog).
	 *
	 * @return string
	 */
	public static function site_type() {
		$all = self::all();
		return self::resolve_site_type( isset( $all['site_type'] ) ? $all['site_type'] : '' );
	}

	/**
	 * All site-type templates, with defaults filled in for empty values.
	 *
	 * @return array<string, string>
	 */
	public static function templates() {
		$all       = self::all();
		$templates = array();

		foreach ( Resanyar_Template::site_types() as $type => $info ) {
			$value              = isset( $all['templates'][ $type ] ) ? (string) $all['templates'][ $type ] : '';
			$templates[ $type ] = '' !== trim( $value ) ? $value : $info['default'];
		}

		return $templates;
	}

	/**
	 * Get the caption template.
	 *
	 * @param string|null $type Optional site type; defaults to the active one.
	 * @return string
	 */
	public static function template( $type = null ) {
		$type      = null === $type ? self::site_type() : self::resolve_site_type( $type );
		$templates = self::templates();

		return isset( $templates[ $type ] ) ? $templates[ $type ] : Resanyar_Template::default_template( $type );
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
		self::flush_cache();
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

		$site_type = isset( $input['site_type'] ) ? sanitize_key( $input['site_type'] ) : '';
		$site_type = self::resolve_site_type( $site_type );

		$input_templates = isset( $input['templates'] ) && is_array( $input['templates'] ) ? $input['templates'] : array();
		$templates       = array();

		foreach ( Resanyar_Template::site_types() as $type => $info ) {
			$value = isset( $input_templates[ $type ] ) ? sanitize_textarea_field( $input_templates[ $type ] ) : '';
			if ( '' === trim( $value ) ) {
				$value = $info['default'];
			}
			$templates[ $type ] = $value;
		}

		return array(
			'site_type' => $site_type,
			'templates' => $templates,
			'fields'    => $fields,
		);
	}
}
