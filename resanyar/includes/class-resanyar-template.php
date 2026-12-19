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
	 * Supported site types with their label, description and default template.
	 *
	 * Each type keeps its own caption template, so a news website, a movie
	 * website, an online shop and a personal blog can all use the plugin with
	 * a ready-made layout that fits their content.
	 *
	 * @return array<string, array{label:string,description:string,default:string}>
	 */
	public static function site_types() {
		return array(
			'news'  => array(
				'label'       => __( 'خبری', 'resanyar' ),
				'description' => __( 'سایت خبری و اطلاع‌رسانی؛ قالب با دسته، تاریخ و لینک خبر', 'resanyar' ),
				'default'     => "{title}\n\n{description}\n\n📌 دسته: {categories}\n📅 {date}\n🔗 {link}\n\n{footer}",
			),
			'movie' => array(
				'label'       => __( 'فیلم و سریال', 'resanyar' ),
				'description' => __( 'سایت فیلم و سریال؛ قالب مناسب معرفی فیلم و لینک تماشا', 'resanyar' ),
				'default'     => "🎬 {title}\n\n{description}\n\n🍿 دسته: {categories}\n🔗 {link}\n\n{footer}",
			),
			'shop'  => array(
				'label'       => __( 'فروشگاهی', 'resanyar' ),
				'description' => __( 'فروشگاه اینترنتی؛ قالب مناسب معرفی محصول و لینک خرید', 'resanyar' ),
				'default'     => "🛍 {title}\n\n{description}\n\n🚚 مشاهده و خرید: {link}\n\n{footer}",
			),
			'blog'  => array(
				'label'       => __( 'وبلاگ و شخصی', 'resanyar' ),
				'description' => __( 'وبلاگ، مجله و سایت شخصی؛ قالب ساده و خوانا برای مقاله‌ها', 'resanyar' ),
				'default'     => "{title}\n\n{description}\n\n🔗 {link}\n\n{footer}",
			),
		);
	}

	/**
	 * Whether a site type key exists.
	 *
	 * @param string $type Site type key.
	 * @return bool
	 */
	public static function is_site_type( $type ) {
		$types = self::site_types();
		return is_string( $type ) && isset( $types[ $type ] );
	}

	/**
	 * Default template for a site type.
	 *
	 * @param string $type Site type key.
	 * @return string
	 */
	public static function default_template( $type ) {
		$types = self::site_types();
		if ( isset( $types[ $type ] ) ) {
			return $types[ $type ]['default'];
		}

		return $types['news']['default'];
	}

	/**
	 * Human-readable label of a site type.
	 *
	 * @param string $type Site type key.
	 * @return string
	 */
	public static function site_type_label( $type ) {
		$types = self::site_types();
		return isset( $types[ $type ] ) ? $types[ $type ]['label'] : '';
	}

	/**
	 * Guess the website type from the active plugins, post types and taxonomies.
	 *
	 * The guess is only a suggestion; the site owner can always pick another
	 * type in the template settings.
	 *
	 * @return string Site type key.
	 */
	public static function detect_site_type() {
		$type = 'news';

		if ( class_exists( 'WooCommerce' ) || post_type_exists( 'product' ) ) {
			$type = 'shop';
		} else {
			$movie_post_types = array( 'movie', 'movies', 'film', 'films', 'series' );
			foreach ( $movie_post_types as $post_type ) {
				if ( post_type_exists( $post_type ) ) {
					$type = 'movie';
					break;
				}
			}

			if ( 'movie' !== $type ) {
				$movie_taxonomies = array( 'movie_genre', 'movie_category', 'film_genre' );
				foreach ( $movie_taxonomies as $taxonomy ) {
					if ( taxonomy_exists( $taxonomy ) ) {
						$type = 'movie';
						break;
					}
				}
			}
		}

		/**
		 * Filter the automatically detected website type.
		 *
		 * @param string $type Detected site type key (news|movie|shop|blog).
		 */
		$type = apply_filters( 'resanyar_detected_site_type', $type );

		return self::is_site_type( $type ) ? $type : 'news';
	}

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
		if ( false !== strpos( $rendered, '{meta:' ) ) {
			$rendered = preg_replace_callback(
				'/\{meta:([A-Za-z0-9_\-]+)\}/',
				function ( $matches ) use ( $data ) {
					$key = $matches[1];
					if ( ! isset( $data['post_id'] ) ) {
						return '';
					}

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

					if ( ! is_scalar( $value ) ) {
						return '';
					}

					$value = html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

					return resanyar_normalize_text( wp_strip_all_tags( $value ) );
				},
				$rendered
			);
		}

		// Remove any leftover unknown placeholders so they never reach the messengers.
		$rendered = preg_replace( '/\{[a-zA-Z0-9_\-:]+\}/', '', $rendered );

		return resanyar_normalize_text( $rendered );
	}
}
