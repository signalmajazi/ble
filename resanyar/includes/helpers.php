<?php
/**
 * Helper functions.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Convert a timestamp into a short Persian relative time string.
 *
 * @param int      $timestamp Unix timestamp.
 * @param int|null $now       Reference timestamp. Defaults to current time.
 * @return string
 */
function resanyar_time_ago( $timestamp, $now = null ) {
	$timestamp = (int) $timestamp;
	$now       = null === $now ? (int) current_time( 'timestamp' ) : (int) $now;
	$diff      = abs( $now - $timestamp );

	if ( $diff < MINUTE_IN_SECONDS ) {
		return __( 'همین حالا', 'resanyar' );
	}

	if ( $diff < HOUR_IN_SECONDS ) {
		/* translators: %s: number of minutes. */
		return sprintf( __( '%s دقیقه پیش', 'resanyar' ), number_format_i18n( floor( $diff / MINUTE_IN_SECONDS ) ) );
	}

	if ( $diff < DAY_IN_SECONDS ) {
		/* translators: %s: number of hours. */
		return sprintf( __( '%s ساعت پیش', 'resanyar' ), number_format_i18n( floor( $diff / HOUR_IN_SECONDS ) ) );
	}

	if ( $diff < MONTH_IN_SECONDS ) {
		/* translators: %s: number of days. */
		return sprintf( __( '%s روز پیش', 'resanyar' ), number_format_i18n( floor( $diff / DAY_IN_SECONDS ) ) );
	}

	if ( $diff < YEAR_IN_SECONDS ) {
		/* translators: %s: number of months. */
		return sprintf( __( '%s ماه پیش', 'resanyar' ), number_format_i18n( floor( $diff / MONTH_IN_SECONDS ) ) );
	}

	/* translators: %s: number of years. */
	return sprintf( __( '%s سال پیش', 'resanyar' ), number_format_i18n( floor( $diff / YEAR_IN_SECONDS ) ) );
}

/**
 * Normalize multiline plain text: trim lines and collapse extra blank lines.
 *
 * @param string $text Raw text.
 * @return string
 */
function resanyar_normalize_text( $text ) {
	$text  = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
	$lines = explode( "\n", $text );
	$lines = array_map(
		function ( $line ) {
			return rtrim( $line, " \t" );
		},
		$lines
	);
	$text  = implode( "\n", $lines );
	$text  = preg_replace( "/\n{3,}/", "\n\n", $text );

	return trim( $text );
}

/**
 * Convert an HTML string into clean plain text.
 *
 * @param string $html HTML content.
 * @return string
 */
function resanyar_html_to_text( $html ) {
	$html = strip_shortcodes( (string) $html );

	// Keep block boundaries as line breaks before stripping tags.
	$html = preg_replace( '#<br\s*/?>#i', "\n", $html );
	$html = preg_replace( '#</(?:p|div|li|h[1-6]|tr|blockquote|section|article)>#i', "\n", $html );
	$html = preg_replace( '#<(?:li|h[1-6]|blockquote)[^>]*>#i', "\n", $html );

	$html = wp_strip_all_tags( $html );
	$html = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	// Keep the Persian half-space (ZWNJ) intact; only replace non-breaking spaces.
	$html = str_replace( "\xC2\xA0", ' ', $html );
	$html = preg_replace( '/[ \t]{2,}/u', ' ', $html );

	return resanyar_normalize_text( $html );
}
