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
	 * Cached auto-detected site type for the current request.
	 *
	 * @var string|null
	 */
	private static $detected_type = null;

	/**
	 * Supported site types with their label, description and default template.
	 *
	 * Each type keeps its own caption template, so a news website, a movie
	 * website, a music website, an online shop and a personal blog can all use
	 * the plugin with a ready-made layout that fits their content.
	 *
	 * @return array<string, array{label:string,description:string,default:string}>
	 */
	public static function site_types() {
		return array(
			'news'  => array(
				'label'       => __( 'خبری', 'resanyar' ),
				'description' => __( 'سایت خبری و اطلاع‌رسانی؛ قالب با دسته، تاریخ و لینک خبر', 'resanyar' ),
				'default'     => "{title}\n\n{description}\n\n{line:categories}\n{line:date}\n{post_link}\n\n{footer}",
			),
			'movie' => array(
				'label'       => __( 'فیلم و سریال', 'resanyar' ),
				'description' => __( 'سایت فیلم و سریال با فیلدهای ACF (عنوان فارسی، سال تولید، IMDb، مدت زمان، توضیحات)', 'resanyar' ),
				'default'     => "{title}\n{released}\n{imdb_rating}\n{duration}\n\n{description}\n\n{website_url}\n{post_link}\n\n{footer}",
			),
			'music' => array(
				'label'       => __( 'آهنگ و موسیقی', 'resanyar' ),
				'description' => __( 'سایت آهنگ و موسیقی؛ قالب با نام خواننده، نام آهنگ، آلبوم و لینک دانلود', 'resanyar' ),
				'default'     => "{title}\n{line:singer}\n{line:song}\n{line:album}\n{duration}\n\n{description}\n\n{website_url}\n{post_link}\n\n{footer}",
			),
			'shop'  => array(
				'label'       => __( 'فروشگاهی', 'resanyar' ),
				'description' => __( 'فروشگاه اینترنتی؛ قالب مناسب معرفی محصول، قیمت و لینک خرید', 'resanyar' ),
				'default'     => "{title}\n\n{description}\n\n{line:price}\n{post_link}\n\n{footer}",
			),
			'blog'  => array(
				'label'       => __( 'وبلاگ و شخصی', 'resanyar' ),
				'description' => __( 'وبلاگ، مجله و سایت شخصی؛ قالب ساده و خوانا برای مقاله‌ها', 'resanyar' ),
				'default'     => "{title}\n\n{description}\n\n{post_link}\n\n{footer}",
			),
		);
	}

	/**
	 * Default templates of version 1.1.0, used to upgrade untouched templates.
	 *
	 * @return array<string, string>
	 */
	public static function legacy_defaults() {
		return array(
			'news'  => "{title}\n\n{description}\n\n📌 دسته: {categories}\n📅 {date}\n🔗 {link}\n\n{footer}",
			'movie' => "🎬 {title}\n\n{description}\n\n🍿 دسته: {categories}\n🔗 {link}\n\n{footer}",
			'shop'  => "🛍 {title}\n\n{description}\n\n🚚 مشاهده و خرید: {link}\n\n{footer}",
			'blog'  => "{title}\n\n{description}\n\n🔗 {link}\n\n{footer}",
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
	 * Guess the website type from plugins, post types, taxonomies, ACF fields
	 * and the site title/description.
	 *
	 * The guess is only a suggestion; the site owner can always pick another
	 * type in the template settings.
	 *
	 * @return string Site type key.
	 */
	public static function detect_site_type() {
		if ( null !== self::$detected_type ) {
			return self::$detected_type;
		}

		$scores = array(
			'news'  => 1,
			'movie' => 0,
			'music' => 0,
			'shop'  => 0,
			'blog'  => 0,
		);

		$post_types = array_keys( get_post_types( array(), 'names' ) );
		$taxonomies = array_keys( get_taxonomies( array(), 'names' ) );

		if ( class_exists( 'WooCommerce' ) || in_array( 'product', $post_types, true ) || in_array( 'product_cat', $taxonomies, true ) ) {
			$scores['shop'] += 6;
		}

		foreach ( array( 'movie', 'movies', 'film', 'films', 'series', 'tv_series', 'serial', 'cinema' ) as $post_type ) {
			if ( in_array( $post_type, $post_types, true ) ) {
				$scores['movie'] += 5;
				break;
			}
		}

		foreach ( array( 'movie_genre', 'movie_category', 'film_genre', 'movie_type', 'series_genre' ) as $taxonomy ) {
			if ( in_array( $taxonomy, $taxonomies, true ) ) {
				$scores['movie'] += 4;
				break;
			}
		}

		foreach ( array( 'music', 'song', 'songs', 'album', 'albums', 'track', 'artist' ) as $post_type ) {
			if ( in_array( $post_type, $post_types, true ) ) {
				$scores['music'] += 5;
				break;
			}
		}

		foreach ( array( 'music_genre', 'song_genre', 'artist', 'album' ) as $taxonomy ) {
			if ( in_array( $taxonomy, $taxonomies, true ) ) {
				$scores['music'] += 4;
				break;
			}
		}

		// Signals from ACF field groups / field names and labels.
		$acf_scores = self::acf_signal_scores();
		$scores['movie'] += $acf_scores['movie'];
		$scores['music'] += $acf_scores['music'];
		$scores['shop']  += $acf_scores['shop'];

		// Signals from ACF / custom field keys stored in postmeta.
		$scores['movie'] += self::meta_key_score( array( 'imdbRating', 'imdb_rating', 'released', 'fa_title', 'time' ) );
		$scores['music'] += self::meta_key_score( array( 'singer', 'artist', 'song', 'album', 'music' ) );
		$scores['shop']  += self::meta_key_score( array( '_price', '_regular_price', '_sku' ) );

		// Signals from the site title and tagline.
		$site_text = mb_strtolower( trim( (string) get_bloginfo( 'name' ) . ' ' . (string) get_bloginfo( 'description' ) ) );

		$keywords = array(
			'movie' => array( 'فیلم', 'مووی', 'سریال', 'سینما', 'دانلود فیلم', 'movie', 'film', 'series' ),
			'music' => array( 'آهنگ', 'موسیقی', 'ترانه', 'song', 'music', 'mp3' ),
			'shop'  => array( 'فروشگاه', 'خرید', 'فروش', 'shop', 'store', 'market' ),
			'news'  => array( 'خبر', 'اخبار', 'خبری', 'news' ),
		);

		foreach ( $keywords as $type => $words ) {
			foreach ( $words as $word ) {
				if ( '' !== $word && false !== mb_strpos( $site_text, $word ) ) {
					$scores[ $type ] += 3;
					break;
				}
			}
		}

		// Prefer the strongest non-news type; news stays the safe fallback.
		$best_type  = 'news';
		$best_score = 0;
		foreach ( array( 'movie', 'music', 'shop' ) as $type ) {
			if ( $scores[ $type ] > $best_score ) {
				$best_score = $scores[ $type ];
				$best_type  = $type;
			}
		}

		if ( $best_score < 3 || $scores['news'] > $best_score ) {
			$best_type = 'news';
		}

		/**
		 * Filter the automatically detected website type.
		 *
		 * @param string $type   Detected site type key (news|movie|music|shop|blog).
		 * @param array  $scores Detection scores per site type.
		 */
		$type = apply_filters( 'resanyar_detected_site_type', $best_type, $scores );

		self::$detected_type = self::is_site_type( $type ) ? $type : 'news';

		return self::$detected_type;
	}

	/**
	 * Score movie/music/shop signals from ACF field groups (names, labels, titles).
	 *
	 * @return array{movie:int,music:int,shop:int}
	 */
	protected static function acf_signal_scores() {
		$scores = array(
			'movie' => 0,
			'music' => 0,
			'shop'  => 0,
		);

		if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) ) {
			return $scores;
		}

		$groups = acf_get_field_groups();
		if ( ! is_array( $groups ) ) {
			return $scores;
		}

		$tokens = array();
		foreach ( $groups as $group ) {
			if ( ! empty( $group['title'] ) ) {
				$tokens[] = mb_strtolower( (string) $group['title'] );
			}
			$fields = acf_get_fields( $group );
			if ( is_array( $fields ) ) {
				self::collect_field_tokens( $fields, $tokens );
			}
		}

		$signals = array(
			'movie' => array( 'imdb', 'released', 'release_year', 'سال تولید', 'سال انتشار', 'امتیاز', 'مدت زمان', 'کیفیت', 'کارگردان', 'بازیگر', 'فیلم', 'سریال', 'movie', 'film', 'series', 'cinema', 'poster' ),
			'music' => array( 'خواننده', 'آهنگ', 'آلبوم', 'موسیقی', 'singer', 'artist', 'album', 'song', 'track', 'lyric', 'متن آهنگ', 'آهنگساز', 'composer', 'music' ),
			'shop'  => array( 'woocommerce', 'product', 'قیمت', 'price', 'sku', 'فروشگاه', 'سبد خرید', 'stock', 'موجودی' ),
		);

		foreach ( $signals as $type => $words ) {
			$hits = 0;
			foreach ( $words as $word ) {
				foreach ( $tokens as $token ) {
					if ( false !== mb_strpos( $token, $word ) ) {
						$hits++;
						break;
					}
				}
			}
			$scores[ $type ] = min( $hits * 2, 12 );
		}

		return $scores;
	}

	/**
	 * Collect lowercase ACF field names and labels recursively.
	 *
	 * @param array    $fields Field list.
	 * @param string[] $tokens Tokens (by reference).
	 * @return void
	 */
	protected static function collect_field_tokens( array $fields, array &$tokens ) {
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			foreach ( array( 'name', 'label' ) as $prop ) {
				if ( ! empty( $field[ $prop ] ) ) {
					$tokens[] = mb_strtolower( (string) $field[ $prop ] );
				}
			}
			if ( ! empty( $field['sub_fields'] ) && is_array( $field['sub_fields'] ) ) {
				self::collect_field_tokens( $field['sub_fields'], $tokens );
			}
		}
	}

	/**
	 * Score the presence of known meta keys in the posts table.
	 *
	 * @param string[] $keys Candidate meta keys.
	 * @return int
	 */
	protected static function meta_key_score( array $keys ) {
		global $wpdb;

		if ( ! isset( $wpdb ) || empty( $keys ) ) {
			return 0;
		}

		$placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One lightweight index lookup to detect site type.
		$found = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key IN ($placeholders) LIMIT 10", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders built above.
				$keys
			)
		);

		$count = is_array( $found ) ? count( $found ) : 0;
		if ( $count >= 2 ) {
			return 6;
		}
		if ( 1 === $count ) {
			return 3;
		}

		return 0;
	}

	/**
	 * Built-in emoji items the user can configure.
	 *
	 * @return array<string, array{label:string,default:string}>
	 */
	public static function emoji_items() {
		return array(
			'title'       => array(
				'label'   => __( 'عنوان', 'resanyar' ),
				'default' => '🎬',
			),
			'released'    => array(
				'label'   => __( 'سال تولید', 'resanyar' ),
				'default' => '📅',
			),
			'imdb_rating' => array(
				'label'   => __( 'امتیاز IMDb', 'resanyar' ),
				'default' => '⭐',
			),
			'duration'    => array(
				'label'   => __( 'مدت زمان', 'resanyar' ),
				'default' => '⏳',
			),
			'description' => array(
				'label'   => __( 'توضیحات', 'resanyar' ),
				'default' => '📝',
			),
			'website_url' => array(
				'label'   => __( 'وب‌سایت', 'resanyar' ),
				'default' => '🌐',
			),
			'post_link'   => array(
				'label'   => __( 'لینک پست', 'resanyar' ),
				'default' => '🔗',
			),
			'link'        => array(
				'label'   => __( 'لینک', 'resanyar' ),
				'default' => '🔗',
			),
			'categories'  => array(
				'label'   => __( 'دسته‌بندی', 'resanyar' ),
				'default' => '🏷',
			),
			'date'        => array(
				'label'   => __( 'تاریخ انتشار', 'resanyar' ),
				'default' => '📅',
			),
			'author'      => array(
				'label'   => __( 'نویسنده', 'resanyar' ),
				'default' => '✍️',
			),
			'tags'        => array(
				'label'   => __( 'برچسب‌ها', 'resanyar' ),
				'default' => '🏷️',
			),
			'singer'      => array(
				'label'   => __( 'خواننده', 'resanyar' ),
				'default' => '🎤',
			),
			'song'        => array(
				'label'   => __( 'آهنگ', 'resanyar' ),
				'default' => '🎵',
			),
			'album'       => array(
				'label'   => __( 'آلبوم', 'resanyar' ),
				'default' => '💿',
			),
			'price'       => array(
				'label'   => __( 'قیمت', 'resanyar' ),
				'default' => '💰',
			),
			'site_name'   => array(
				'label'   => __( 'نام سایت', 'resanyar' ),
				'default' => '🏠',
			),
		);
	}

	/**
	 * Default emoji map.
	 *
	 * @return array<string, string>
	 */
	public static function emoji_defaults() {
		$defaults = array();
		foreach ( self::emoji_items() as $key => $info ) {
			$defaults[ $key ] = $info['default'];
		}
		return $defaults;
	}

	/**
	 * Built-in emoji choices shown in the admin selector.
	 *
	 * @return string[]
	 */
	public static function emoji_options() {
		return array(
			'🎬', '📺', '🎞️', '🍿', '🎭', '🎤', '🎵', '🎶', '🎧', '💿',
			'📀', '🎼', '🎹', '🎸', '🎺', '🎻', '🥁', '🎷', '🎙️', '🎚️',
			'📅', '🗓️', '📆', '⏳', '⌛', '⏱️', '⏲️', '🕐', '🕒', '🕔',
			'⭐', '🌟', '💫', '✨', '🏆', '🥇', '🥈', '🥉', '🎖️', '🏅',
			'📝', '📄', '📃', '📖', '📚', '📑', '🗒️', '🖊️', '🖋️', '✏️',
			'📰', '🗞️', '📢', '📣', '📌', '📍', '🔗', '🌐', '🖇️', '📎',
			'🏷️', '🔖', '📂', '📁', '🗂️', '✍️', '👤', '👥', '🎥', '📷',
			'📸', '🖼️', '🎨', '🎞', '💰', '💵', '💳', '🛒', '🛍️', '🚚',
			'🎁', '🔥', '💥', '💬', '🗨️', '💭', '📊', '📈', '📉', '🧾',
			'⚡', '✅', '☑️', '🔔', '🔕', '🙂', '😍', '😎', '🤩', '😊',
			'❤️', '🧡', '💛', '💚', '💙', '💜', '🖤', '🤍', '🎯', '🎉',
			'🎊', '👑', '💎', '🛡️', '🧩', '🔍', '🔎', '📡', '🛰️', '🚀',
		);
	}

	/**
	 * Emoji choices grouped for the dropdown menus.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function emoji_groups() {
		return array(
			__( 'فیلم و سریال', 'resanyar' )   => array( '🎬', '📺', '🎞️', '🎞', '🍿', '🎭', '🎥', '🎦', '📽️' ),
			__( 'موسیقی و صدا', 'resanyar' )    => array( '🎵', '🎶', '🎧', '🎼', '🎤', '🎙️', '🎹', '🎸', '🎺', '🎻', '🥁', '🎷', '💿', '📀', '🎚️' ),
			__( 'تاریخ و زمان', 'resanyar' )    => array( '📅', '🗓️', '📆', '⏳', '⌛', '⏱️', '⏲️', '🕐', '🕒', '🕔', '⏰' ),
			__( 'امتیاز و افتخار', 'resanyar' ) => array( '⭐', '🌟', '💫', '✨', '🏆', '🥇', '🥈', '🥉', '🎖️', '🏅', '👑', '💎' ),
			__( 'متن و توضیحات', 'resanyar' )   => array( '📝', '📄', '📃', '📖', '📚', '📑', '🗒️', '🖊️', '🖋️', '✏️', '✍️', '💬', '🗨️', '💭' ),
			__( 'خبر و لینک', 'resanyar' )      => array( '📰', '🗞️', '📢', '📣', '📌', '📍', '🔗', '🌐', '🖇️', '📎', '🏷️', '🔖', '🔍', '🔎' ),
			__( 'فروشگاه و پرداخت', 'resanyar' ) => array( '💰', '💵', '💳', '🛒', '🛍️', '🚚', '🎁', '🧾', '🏪', '📦' ),
			__( 'تصویر و طراحی', 'resanyar' )   => array( '📷', '📸', '🖼️', '🎨', '📂', '📁', '🗂️' ),
			__( 'عمومی', 'resanyar' )           => array( '🔥', '💥', '⚡', '✅', '☑️', '🔔', '🔕', '🙂', '😍', '😎', '🤩', '😊', '❤️', '🧡', '💛', '💚', '💙', '💜', '🖤', '🤍', '🎯', '🎉', '🎊', '🛡️', '🧩', '📡', '🛰️', '🚀', '📊', '📈', '📉', '👤', '👥' ),
		);
	}

	/**
	 * Per-site-type emoji defaults, applied while the user has not customized
	 * a given emoji.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function type_emoji_defaults() {
		return array(
			'news'  => array(
				'title'       => '📰',
				'description' => '📝',
				'categories'  => '🏷️',
				'date'        => '📅',
				'post_link'   => '🔗',
				'link'        => '🔗',
				'tags'        => '🏷️',
				'author'      => '✍️',
			),
			'movie' => array(
				'title'       => '🎬',
				'description' => '📝',
				'released'    => '📅',
				'imdb_rating' => '⭐',
				'duration'    => '⏳',
				'website_url' => '🌐',
				'post_link'   => '🔗',
				'categories'  => '🍿',
			),
			'music' => array(
				'title'       => '🎵',
				'description' => '📝',
				'singer'      => '🎤',
				'song'        => '🎵',
				'album'       => '💿',
				'duration'    => '⏳',
				'website_url' => '🌐',
				'post_link'   => '🔗',
			),
			'shop'  => array(
				'title'       => '🛍️',
				'description' => '📝',
				'price'       => '💰',
				'website_url' => '🌐',
				'post_link'   => '🛒',
				'categories'  => '📂',
			),
			'blog'  => array(
				'title'       => '✍️',
				'description' => '📝',
				'categories'  => '🏷️',
				'date'        => '📅',
				'post_link'   => '🔗',
			),
		);
	}

	/**
	 * Resolve the emoji configured for an item.
	 *
	 * @param string $key  Emoji item key.
	 * @param array  $args Optional. May contain an `emoji` override map and `site_type`.
	 * @return string
	 */
	public static function emoji( $key, array $args = array() ) {
		$defaults = self::emoji_defaults();

		if ( isset( $args['emoji'] ) && is_array( $args['emoji'] ) && array_key_exists( $key, $args['emoji'] ) ) {
			$value = trim( (string) $args['emoji'][ $key ] );
		} else {
			$saved = Resanyar_Settings::emoji_settings();
			if ( array_key_exists( $key, $saved ) ) {
				$value = trim( (string) $saved[ $key ] );
			} else {
				$value = isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';
			}
		}

		// While unchanged from the built-in default, use the default of the active site type.
		if ( isset( $defaults[ $key ] ) && $value === $defaults[ $key ] ) {
			$site_type = isset( $args['site_type'] ) ? sanitize_key( (string) $args['site_type'] ) : '';
			$type_map  = self::type_emoji_defaults();
			if ( '' !== $site_type && isset( $type_map[ $site_type ][ $key ] ) ) {
				return $type_map[ $site_type ][ $key ];
			}
		}

		return $value;
	}

	/**
	 * Labels used by smart line tokens ({line:key} and classic tokens).
	 *
	 * @return array<string, string>
	 */
	public static function line_labels() {
		return array(
			'title'       => '',
			'released'    => __( 'سال تولید', 'resanyar' ),
			'imdb_rating' => __( 'امتیاز IMDb', 'resanyar' ),
			'duration'    => __( 'مدت زمان', 'resanyar' ),
			'description' => __( 'توضیحات', 'resanyar' ),
			'website_url' => __( 'وب‌سایت', 'resanyar' ),
			'post_link'   => __( 'لینک پست', 'resanyar' ),
			'link'        => __( 'لینک', 'resanyar' ),
			'categories'  => __( 'دسته', 'resanyar' ),
			'date'        => __( 'تاریخ انتشار', 'resanyar' ),
			'author'      => __( 'نویسنده', 'resanyar' ),
			'tags'        => __( 'برچسب‌ها', 'resanyar' ),
			'singer'      => __( 'خواننده', 'resanyar' ),
			'song'        => __( 'آهنگ', 'resanyar' ),
			'album'       => __( 'آلبوم', 'resanyar' ),
			'price'       => __( 'قیمت', 'resanyar' ),
			'site_name'   => __( 'نام سایت', 'resanyar' ),
		);
	}

	/**
	 * Available built-in placeholders with descriptions.
	 *
	 * @return array<string, string>
	 */
	public static function placeholders() {
		return array(
			'{title}'         => __( 'عنوان (با ایموجی انتخابی)', 'resanyar' ),
			'{released}'      => __( 'سال تولید — فیلد ACF: released', 'resanyar' ),
			'{imdb_rating}'   => __( 'امتیاز IMDb — فیلد ACF: imdbRating', 'resanyar' ),
			'{duration}'      => __( 'مدت زمان — فیلد ACF: time', 'resanyar' ),
			'{description}'   => __( 'توضیحات — فیلد ACF: about یا خلاصه/محتوا', 'resanyar' ),
			'{website_url}'   => __( 'آدرس سایت با برچسب «وب‌سایت»', 'resanyar' ),
			'{post_link}'     => __( 'لینک پست با برچسب «لینک پست»', 'resanyar' ),
			'{singer}'        => __( 'خواننده — فیلد ACF: singer یا artist', 'resanyar' ),
			'{song}'          => __( 'نام آهنگ — فیلد ACF: song یا music', 'resanyar' ),
			'{album}'         => __( 'آلبوم — فیلد ACF: album', 'resanyar' ),
			'{price}'         => __( 'قیمت محصول', 'resanyar' ),
			'{line:categories}' => __( 'دسته‌بندی‌ها با ایموجی و برچسب', 'resanyar' ),
			'{line:date}'     => __( 'تاریخ انتشار با ایموجی و برچسب', 'resanyar' ),
			'{line:author}'   => __( 'نویسنده با ایموجی و برچسب', 'resanyar' ),
			'{line:tags}'     => __( 'برچسب‌ها با ایموجی و برچسب', 'resanyar' ),
			'{link}'          => __( 'لینک کوتاه مطلب (طبق تنظیم «قالب لینک پست»)', 'resanyar' ),
			'{fa_title}'      => __( 'عنوان فارسی — فیلد ACF: fa_title', 'resanyar' ),
			'{about}'         => __( 'متن خام فیلد about', 'resanyar' ),
			'{categories}'    => __( 'نام دسته‌ها (بدون برچسب)', 'resanyar' ),
			'{date}'          => __( 'تاریخ انتشار (خام)', 'resanyar' ),
			'{author}'        => __( 'نویسنده (خام)', 'resanyar' ),
			'{tags}'          => __( 'برچسب‌ها (خام)', 'resanyar' ),
			'{site_name}'     => __( 'نام سایت', 'resanyar' ),
			'{site_url}'      => __( 'آدرس سایت (خام)', 'resanyar' ),
			'{footer}'        => __( 'متن پایانی (همیشه در پایین پیام اضافه می‌شود)', 'resanyar' ),
			'{meta:key}'      => __( 'هر فیلد دلخواه یا ACF با نام یا برچسب آن، مثل {meta:released}', 'resanyar' ),
			'{emoji:key}'     => __( 'ایموجی انتخاب‌شده برای هر بخش، مثل {emoji:title}', 'resanyar' ),
		);
	}

	/**
	 * Render the template with collected data.
	 *
	 * @param string $template Template text.
	 * @param array  $data     Collected data from Resanyar_Fields::collect().
	 * @param array  $args     Optional. emoji => override map.
	 * @return string
	 */
	public static function render( $template, array $data, array $args = array() ) {
		$template = (string) $template;

		if ( empty( $args['site_type'] ) && ! empty( $data['site_type'] ) ) {
			$args['site_type'] = $data['site_type'];
		}

		// Custom fields: {meta:field_key} and {acf:field_key}.
		if ( false !== strpos( $template, '{meta:' ) || false !== strpos( $template, '{acf:' ) ) {
			$template = preg_replace_callback(
				'/\{(?:meta|acf):([A-Za-z0-9_\-\.\[\]]+)\}/',
				function ( $matches ) use ( $data ) {
					if ( empty( $data['post_id'] ) ) {
						return '';
					}

					$value = Resanyar_Fields::meta_value( $matches[1], (int) $data['post_id'] );
					return Resanyar_Fields::format_value( $value );
				},
				$template
			);
		}

		// Smart lines: {line:key}.
		if ( false !== strpos( $template, '{line:' ) ) {
			$template = preg_replace_callback(
				'/\{line:([a-z0-9_\-]+)\}/i',
				function ( $matches ) use ( $data, $args ) {
					return self::render_line( strtolower( $matches[1] ), $data, $args );
				},
				$template
			);
		}

		// Emoji tokens: {emoji:key}.
		if ( false !== strpos( $template, '{emoji:' ) ) {
			$template = preg_replace_callback(
				'/\{emoji:([a-z0-9_\-]+)\}/i',
				function ( $matches ) use ( $args ) {
					return self::emoji( strtolower( $matches[1] ), $args );
				},
				$template
			);
		}

		$title     = isset( $data['title'] ) ? (string) $data['title'] : '';
		$permalink = isset( $data['link'] ) ? (string) $data['link'] : '';
		$short_link = isset( $data['post_link'] ) && '' !== $data['post_link'] ? (string) $data['post_link'] : $permalink;
		$site_url  = isset( $data['site_url'] ) ? (string) $data['site_url'] : '';

		$replacements = array(
			// Classic tokens (compatible with the old movie plugin).
			'{title}'       => self::render_line( 'title', $data, $args ),
			'{released}'    => self::render_line( 'released', $data, $args ),
			'{imdb_rating}' => self::render_line( 'imdb_rating', $data, $args ),
			'{duration}'    => self::render_line( 'duration', $data, $args ),
			'{description}' => self::render_line( 'description', $data, $args ),
			'{website_url}' => self::render_line( 'website_url', $data, $args ),
			'{post_link}'   => self::render_line( 'post_link', $data, $args ),
			'{singer}'      => self::render_line( 'singer', $data, $args ),
			'{song}'        => self::render_line( 'song', $data, $args ),
			'{album}'       => self::render_line( 'album', $data, $args ),
			'{price}'       => self::render_line( 'price', $data, $args ),
			// Raw tokens.
			'{link}'        => $short_link,
			'{fa_title}'    => isset( $data['fa_title'] ) && '' !== $data['fa_title'] ? (string) $data['fa_title'] : $title,
			'{about}'       => isset( $data['about'] ) ? (string) $data['about'] : ( isset( $data['description'] ) ? (string) $data['description'] : '' ),
			'{site_url}'    => $site_url,
			'{site_name}'   => isset( $data['site_name'] ) ? (string) $data['site_name'] : '',
			'{date}'        => isset( $data['date'] ) ? (string) $data['date'] : '',
			'{author}'      => isset( $data['author'] ) ? (string) $data['author'] : '',
			'{categories}'  => isset( $data['categories'] ) ? (string) $data['categories'] : '',
			'{tags}'        => isset( $data['tags'] ) ? (string) $data['tags'] : '',
			'{image_url}'   => isset( $data['image_url'] ) ? (string) $data['image_url'] : '',
			// Footer is always appended at the bottom.
			'{footer}'      => '',
			'{footer_text}' => '',
		);

		$rendered = strtr( $template, $replacements );

		// Remove any leftover unknown placeholders so they never reach the messengers.
		$rendered = preg_replace( '/\{[a-zA-Z0-9_\-:]+\}/', '', $rendered );

		// Footer always appears at the very bottom of the message.
		$footer = isset( $data['footer'] ) ? trim( (string) $data['footer'] ) : '';
		if ( '' === $footer && isset( $data['footer_text'] ) ) {
			$footer = trim( (string) $data['footer_text'] );
		}

		$rendered = resanyar_normalize_text( $rendered );

		if ( '' !== $footer && '' !== $rendered && $footer !== $rendered ) {
			$rendered = $rendered . "\n\n" . $footer;
		} elseif ( '' !== $footer && '' === $rendered ) {
			$rendered = $footer;
		}

		return resanyar_normalize_text( $rendered );
	}

	/**
	 * Render one smart line (emoji + label + value), or an empty string when
	 * the value is missing so the whole line disappears.
	 *
	 * @param string $key  Line key.
	 * @param array  $data Collected data.
	 * @param array  $args Optional. emoji overrides.
	 * @return string
	 */
	protected static function render_line( $key, array $data, array $args = array() ) {
		$value = self::line_value( $key, $data );
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}

		$labels = self::line_labels();
		$label  = isset( $labels[ $key ] ) ? $labels[ $key ] : '';
		$emoji  = self::emoji( $key, $args );

		$prefix = '';
		if ( '' !== $emoji ) {
			$prefix .= $emoji . ' ';
		}
		if ( '' !== $label ) {
			$prefix .= $label . ':';
		}

		if ( '' === trim( $prefix ) ) {
			return $value;
		}

		if ( 'description' === $key ) {
			return rtrim( $prefix ) . "\n" . $value;
		}

		return rtrim( $prefix ) . ' ' . $value;
	}

	/**
	 * Read the raw value for a line key.
	 *
	 * @param string $key  Line key.
	 * @param array  $data Collected data.
	 * @return string
	 */
	protected static function line_value( $key, array $data ) {
		switch ( $key ) {
			case 'website_url':
				return isset( $data['website_url'] ) && '' !== $data['website_url'] ? (string) $data['website_url'] : ( isset( $data['site_url'] ) ? (string) $data['site_url'] : '' );
			case 'post_link':
				return isset( $data['post_link'] ) && '' !== $data['post_link'] ? (string) $data['post_link'] : ( isset( $data['link'] ) ? (string) $data['link'] : '' );
			case 'fa_title':
				return isset( $data['fa_title'] ) && '' !== $data['fa_title'] ? (string) $data['fa_title'] : ( isset( $data['title'] ) ? (string) $data['title'] : '' );
			default:
				return isset( $data[ $key ] ) ? (string) $data[ $key ] : '';
		}
	}

	/**
	 * Truncate a caption while keeping the last paragraph (links) and footer.
	 *
	 * @param string $caption Rendered caption.
	 * @param int    $max     Maximum characters.
	 * @param string $footer  Footer text that must survive truncation.
	 * @return string
	 */
	public static function truncate( $caption, $max, $footer = '' ) {
		$caption = (string) $caption;
		$max     = (int) $max;

		if ( $max <= 0 || mb_strlen( $caption ) <= $max ) {
			return $caption;
		}

		$footer       = trim( (string) $footer );
		$footer_block = '';
		$body         = $caption;

		if ( '' !== $footer ) {
			$footer_len = mb_strlen( $footer );
			if ( mb_strlen( $caption ) >= $footer_len && mb_substr( $caption, -$footer_len ) === $footer ) {
				$footer_block = $footer;
				$body         = rtrim( mb_substr( $caption, 0, mb_strlen( $caption ) - $footer_len ) );
				$body         = rtrim( $body, "\n" );
			}
		}

		$tail        = '';
		$head        = $body;
		$paragraphs  = preg_split( '/\n{2,}/u', $body );
		$footer_cost = '' !== $footer_block ? mb_strlen( $footer_block ) + 2 : 0;
		$reserve     = $max - $footer_cost;

		if ( is_array( $paragraphs ) && count( $paragraphs ) > 1 ) {
			$last = trim( (string) end( $paragraphs ) );
			if ( '' !== $last && mb_strlen( $last ) <= max( 30, (int) floor( $reserve * 0.45 ) ) ) {
				$tail = $last;
				array_pop( $paragraphs );
				$head = implode( "\n\n", $paragraphs );
			}
		}

		$fixed  = ( '' !== $tail ? mb_strlen( $tail ) + 2 : 0 ) + $footer_cost;
		$budget = $max - $fixed;

		if ( $budget < 20 ) {
			return rtrim( mb_substr( $caption, 0, max( 1, $max - 1 ) ) ) . '…';
		}

		$head = trim( $head );
		if ( mb_strlen( $head ) > $budget ) {
			$head = rtrim( mb_substr( $head, 0, max( 1, $budget - 1 ) ) ) . '…';
		}

		$result = $head;
		if ( '' !== $tail ) {
			$result .= "\n\n" . $tail;
		}
		if ( '' !== $footer_block ) {
			$result .= "\n\n" . $footer_block;
		}

		$result = trim( $result );
		if ( mb_strlen( $result ) > $max ) {
			$result = rtrim( mb_substr( $result, 0, max( 1, $max - 1 ) ) ) . '…';
		}

		return $result;
	}
}
