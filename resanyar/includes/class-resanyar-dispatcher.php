<?php
/**
 * Scheduling and delivery dispatcher.
 *
 * Uses WP-Cron single events for automatic sends and direct calls for manual
 * or test sends. No public/unauthenticated endpoint is exposed.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dispatcher.
 */
class Resanyar_Dispatcher {

	const HOOK = 'resanyar_send_event';

	/**
	 * Schedule sends for a post on every applicable enabled platform.
	 *
	 * @param int $post_id Post ID.
	 * @return int Number of scheduled/platform sends.
	 */
	public static function schedule_post( $post_id ) {
		$post_id = absint( $post_id );
		$manager = Resanyar_Plugin::instance()->manager;
		$count   = 0;
		$due_now = false;

		foreach ( $manager->all() as $key => $sender ) {
			if ( ! $sender->is_enabled() ) {
				continue;
			}

			if ( ! $sender->is_send_enabled_for_post( $post_id ) ) {
				continue;
			}

			if ( $sender->is_already_sent( $post_id ) ) {
				continue;
			}

			if ( wp_next_scheduled( self::HOOK, array( $post_id, $key ) ) ) {
				continue;
			}

			$delay = $sender->get_delay();
			$when  = time() + $delay;

			$scheduled = wp_schedule_single_event( $when, self::HOOK, array( $post_id, $key ) );
			if ( false === $scheduled || is_wp_error( $scheduled ) ) {
				Resanyar_Logger::warning(
					sprintf(
						/* translators: 1: post ID, 2: platform key. */
						__( 'زمان‌بندی ارسال مطلب %1$d برای %2$s ناموفق بود.', 'resanyar' ),
						$post_id,
						$key
					),
					$key
				);
				continue;
			}

			$sender->set_queued_time( $post_id, $when );
			$count++;

			if ( 0 === $delay ) {
				$due_now = true;
			}

			Resanyar_Logger::info(
				sprintf(
					/* translators: 1: post ID, 2: delay in seconds. */
					__( 'ارسال مطلب %1$d برای %2$d ثانیه دیگر زمان‌بندی شد.', 'resanyar' ),
					$post_id,
					$delay
				),
				$key
			);
		}

		if ( $due_now ) {
			self::spawn_cron();
		}

		return $count;
	}

	/**
	 * Cron callback: send one post to one platform.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $platform Platform key.
	 * @return void
	 */
	public static function handle_event( $post_id, $platform ) {
		$sender = Resanyar_Plugin::instance()->manager->get( $platform );
		if ( ! $sender ) {
			return;
		}

		$sender->clear_queued_time( $post_id );

		if ( ! $sender->is_enabled() ) {
			return;
		}

		if ( ! $sender->is_send_enabled_for_post( $post_id ) ) {
			return;
		}

		if ( $sender->is_already_sent( $post_id ) ) {
			return;
		}

		$sender->send( $post_id, array( 'context' => 'auto' ) );
	}

	/**
	 * Send a post immediately (manual resend or test).
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $platform Platform key.
	 * @param string $context  manual|test.
	 * @return array
	 */
	public static function send_now( $post_id, $platform, $context = 'manual' ) {
		$sender = Resanyar_Plugin::instance()->manager->get( $platform );
		if ( ! $sender ) {
			return array(
				'success' => false,
				'error'   => __( 'پلتفرم نامعتبر است.', 'resanyar' ),
			);
		}

		return $sender->send(
			$post_id,
			array(
				'force'   => true,
				'context' => $context,
			)
		);
	}

	/**
	 * Ask WP-Cron to run due events in the background.
	 *
	 * @return void
	 */
	public static function spawn_cron() {
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Remove all pending events.
	 *
	 * @return void
	 */
	public static function clear() {
		wp_clear_scheduled_hook( self::HOOK );
	}
}
