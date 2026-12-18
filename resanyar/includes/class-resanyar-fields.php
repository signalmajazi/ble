<?php
/**
 * Collects the content of a post based on the configured field mapping.
 *
 * Works with regular post fields, custom fields and ACF fields, so the plugin
 * can be used on news, movie, blog or shop websites alike.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post data collector.
 */
class Resanyar_Fields {

	/**
	 * Collect all template values for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function collect( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return array();
		}

		$mapping = Resanyar_Settings::fields();
		$general = Resanyar_Settings::general();

		$title       = self::resolve_title( $post, $mapping['title'] );
		$description = self::resolve_description( $post, $mapping['description'], absint( $general['max_description'] ) );
		$image_url   = self::resolve_image( $post, $mapping['image'] );

		$categories = array();
		if ( taxonomy_exists( 'category' ) ) {
			$terms      = wp_get_post_terms( $post->ID, 'category', array( 'fields' => 'names' ) );
			$categories = is_wp_error( $terms ) ? array() : $terms;
		}

		$tags = array();
		if ( taxonomy_exists( 'post_tag' ) ) {
			$terms = wp_get_post_terms( $post->ID, 'post_tag', array( 'fields' => 'names' ) );
			$tags  = is_wp_error( $terms ) ? array() : $terms;
		}

		$author_id   = (int) $post->post_author;
		$author_name = $author_id ? get_the_author_meta( 'display_name', $author_id ) : '';

		$data = array(
			'post_id'     => (int) $post->ID,
			'post_type'   => $post->post_type,
			'title'       => $title,
			'description' => $description,
			'link'        => get_permalink( $post ),
			'site_url'    => untrailingslashit( home_url() ),
			'site_name'   => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'date'        => get_the_date( '', $post ),
			'author'      => (string) $author_name,
			'categories'  => implode( '، ', array_map( 'wp_strip_all_tags', $categories ) ),
			'tags'        => implode( '، ', array_map( 'wp_strip_all_tags', $tags ) ),
			'footer'      => (string) $general['footer_text'],
			'image_url'   => $image_url,
		);

		/**
		 * Filter collected values before rendering the caption.
		 *
		 * @param array   $data    Collected data.
		 * @param WP_Post $post    Post object.
		 */
		return apply_filters( 'resanyar_post_data', $data, $post );
	}

	/**
	 * Resolve the title value.
	 *
	 * @param WP_Post $post    Post.
	 * @param array   $mapping Mapping row.
	 * @return string
	 */
	protected static function resolve_title( $post, $mapping ) {
		if ( isset( $mapping['source'] ) && 'meta' === $mapping['source'] ) {
			return self::clean_text( self::meta_value( $mapping['meta_key'], $post->ID ) );
		}

		return self::clean_text( get_the_title( $post ) );
	}

	/**
	 * Resolve the description value.
	 *
	 * @param WP_Post $post     Post.
	 * @param array   $mapping  Mapping row.
	 * @param int     $max_char Maximum characters (0 = unlimited).
	 * @return string
	 */
	protected static function resolve_description( $post, $mapping, $max_char ) {
		$source = isset( $mapping['source'] ) ? $mapping['source'] : 'post_excerpt';

		if ( 'meta' === $source ) {
			$value = self::clean_text( self::meta_value( $mapping['meta_key'], $post->ID ) );
		} elseif ( 'post_content' === $source ) {
			$value = resanyar_html_to_text( $post->post_content );
		} else {
			$value = self::clean_text( $post->post_excerpt );
			if ( '' === $value ) {
				// Fall back to the beginning of the content when no excerpt exists.
				$value = resanyar_html_to_text( $post->post_content );
			}
		}

		if ( $max_char > 0 && mb_strlen( $value ) > $max_char ) {
			$value = rtrim( mb_substr( $value, 0, $max_char ) ) . '…';
		}

		return $value;
	}

	/**
	 * Resolve the image URL.
	 *
	 * @param WP_Post $post    Post.
	 * @param array   $mapping Mapping row.
	 * @return string
	 */
	protected static function resolve_image( $post, $mapping ) {
		$source = isset( $mapping['source'] ) ? $mapping['source'] : 'featured';

		if ( 'none' === $source ) {
			return '';
		}

		if ( 'meta' === $source ) {
			$value = self::meta_value( $mapping['meta_key'], $post->ID );
			return self::image_from_value( $value );
		}

		$url = get_the_post_thumbnail_url( $post, 'full' );
		return $url ? esc_url_raw( $url ) : '';
	}

	/**
	 * Convert a meta value (URL, attachment ID, ACF array) to an image URL.
	 *
	 * @param mixed $value Meta value.
	 * @return string
	 */
	protected static function image_from_value( $value ) {
		if ( is_array( $value ) ) {
			if ( ! empty( $value['url'] ) ) {
				return esc_url_raw( $value['url'] );
			}
			if ( ! empty( $value['ID'] ) ) {
				$url = wp_get_attachment_url( (int) $value['ID'] );
				return $url ? esc_url_raw( $url ) : '';
			}
			return '';
		}

		if ( is_numeric( $value ) ) {
			$url = wp_get_attachment_url( (int) $value );
			return $url ? esc_url_raw( $url ) : '';
		}

		if ( is_string( $value ) && '' !== trim( $value ) ) {
			return esc_url_raw( trim( $value ) );
		}

		return '';
	}

	/**
	 * Read a custom field value; uses ACF when available.
	 *
	 * @param string $key     Meta key.
	 * @param int    $post_id Post ID.
	 * @return mixed
	 */
	public static function meta_value( $key, $post_id ) {
		$key = trim( (string) $key );
		if ( '' === $key ) {
			return '';
		}

		if ( function_exists( 'get_field' ) ) {
			$value = get_field( $key, $post_id );
			if ( null !== $value && false !== $value && '' !== $value ) {
				return $value;
			}
		}

		return get_post_meta( $post_id, $key, true );
	}

	/**
	 * Convert any scalar/array value to a clean plain-text string.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	protected static function clean_text( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			if ( is_array( $value ) && isset( $value['url'] ) ) {
				$value = $value['url'];
			} else {
				return '';
			}
		}

		if ( ! is_scalar( $value ) ) {
			return '';
		}

		return self::clean_plain( (string) $value );
	}

	/**
	 * Clean a plain-text value.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	protected static function clean_plain( $value ) {
		if ( false !== strpos( $value, '<' ) ) {
			$value = resanyar_html_to_text( $value );
		} else {
			$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$value = resanyar_normalize_text( $value );
		}

		return $value;
	}
}
