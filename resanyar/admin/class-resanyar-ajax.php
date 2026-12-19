<?php
/**
 * AJAX endpoints.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX handlers.
 */
class Resanyar_Ajax {

	const NONCE = 'resanyar_ajax';

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_action( 'wp_ajax_resanyar_post_status', array( $this, 'post_status' ) );
		add_action( 'wp_ajax_resanyar_manual_send', array( $this, 'manual_send' ) );
		add_action( 'wp_ajax_resanyar_test_send', array( $this, 'test_send' ) );
		add_action( 'wp_ajax_resanyar_preview', array( $this, 'preview' ) );
		add_action( 'wp_ajax_resanyar_search_posts', array( $this, 'search_posts' ) );
	}

	/**
	 * Verify the AJAX nonce.
	 *
	 * @return void
	 */
	protected function verify_nonce() {
		check_ajax_referer( self::NONCE, 'nonce' );
	}

	/**
	 * Return the live status of all platforms for a post.
	 *
	 * @return void
	 */
	public function post_status() {
		$this->verify_nonce();

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( __( 'دسترسی مجاز نیست.', 'resanyar' ) );
		}

		wp_send_json_success(
			array(
				'status' => Resanyar_Plugin::instance()->manager->post_status( $post_id ),
			)
		);
	}

	/**
	 * Send a post now from the meta box.
	 *
	 * @return void
	 */
	public function manual_send() {
		$this->verify_nonce();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'دسترسی مجاز نیست.', 'resanyar' ) );
		}

		$post_id  = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$platform = isset( $_POST['platform'] ) ? sanitize_key( wp_unslash( $_POST['platform'] ) ) : '';
		$manager  = Resanyar_Plugin::instance()->manager;

		if ( ! $post_id || ! $platform ) {
			wp_send_json_error( __( 'پارامترهای درخواست نامعتبر است.', 'resanyar' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, Resanyar_Settings::post_types(), true ) ) {
			wp_send_json_error( __( 'مطلب یافت نشد.', 'resanyar' ) );
		}

		if ( 'all' === $platform ) {
			$platforms = array();
			foreach ( $manager->all() as $key => $sender ) {
				if ( $sender->is_enabled() && $sender->is_send_enabled_for_post( $post_id ) ) {
					$platforms[] = $key;
				}
			}
			if ( empty( $platforms ) ) {
				wp_send_json_error( __( 'هیچ پلتفرم فعالی برای ارسال وجود ندارد.', 'resanyar' ) );
			}
		} else {
			$platforms = array( $platform );
		}

		$results = array();
		foreach ( $platforms as $key ) {
			$sender = $manager->get( $key );
			if ( ! $sender ) {
				continue;
			}

			$result    = Resanyar_Dispatcher::send_now( $post_id, $key, 'manual' );
			$results[] = array(
				'platform' => $key,
				'name'     => $sender->get_name(),
				'success'  => ! empty( $result['success'] ),
				'message'  => ! empty( $result['success'] ) ? __( 'با موفقیت ارسال شد.', 'resanyar' ) : ( isset( $result['error'] ) ? $result['error'] : __( 'خطای نامشخص', 'resanyar' ) ),
			);
		}

		wp_send_json_success(
			array(
				'results' => $results,
				'status'  => $manager->post_status( $post_id ),
			)
		);
	}

	/**
	 * Send a test message.
	 *
	 * @return void
	 */
	public function test_send() {
		$this->verify_nonce();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'دسترسی مجاز نیست.', 'resanyar' ) );
		}

		$post_id  = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$platform = isset( $_POST['platform'] ) ? sanitize_key( wp_unslash( $_POST['platform'] ) ) : '';
		$manager  = Resanyar_Plugin::instance()->manager;

		if ( ! $post_id || ! $platform || ! $manager->get( $platform ) ) {
			wp_send_json_error( __( 'مطلب یا پلتفرم انتخاب‌شده نامعتبر است.', 'resanyar' ) );
		}

		$result = Resanyar_Dispatcher::send_now( $post_id, $platform, 'test' );

		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success(
				array(
					'message' => __( 'پیام آزمایشی با موفقیت ارسال شد.', 'resanyar' ),
					'status'  => $manager->post_status( $post_id ),
				)
			);
		}

		wp_send_json_error( isset( $result['error'] ) ? $result['error'] : __( 'ارسال ناموفق بود.', 'resanyar' ) );
	}

	/**
	 * Preview the caption for a post using the current (unsaved) template.
	 *
	 * @return void
	 */
	public function preview() {
		$this->verify_nonce();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'دسترسی مجاز نیست.', 'resanyar' ) );
		}

		$post_id  = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$template = isset( $_POST['template'] ) ? sanitize_textarea_field( wp_unslash( $_POST['template'] ) ) : '';

		if ( ! $post_id || ! get_post( $post_id ) ) {
			wp_send_json_error( __( 'برای پیش‌نمایش، یک مطلب انتخاب کنید.', 'resanyar' ) );
		}

		if ( '' === trim( $template ) ) {
			$template = Resanyar_Settings::template();
		}

		$args = array();
		if ( isset( $_POST['emoji'] ) && is_string( $_POST['emoji'] ) && '' !== $_POST['emoji'] ) {
			$emoji_input = json_decode( wp_unslash( $_POST['emoji'] ), true );
			if ( is_array( $emoji_input ) ) {
				$args['emoji'] = Resanyar_Settings::sanitize_emoji( $emoji_input );
			}
		}
		if ( isset( $_POST['site_type'] ) ) {
			$site_type = sanitize_key( wp_unslash( $_POST['site_type'] ) );
			if ( Resanyar_Template::is_site_type( $site_type ) ) {
				$args['site_type'] = $site_type;
			}
		}

		$data            = Resanyar_Fields::collect( $post_id, isset( $args['site_type'] ) ? $args['site_type'] : null );
		$data['caption'] = Resanyar_Template::render( $template, $data, $args );

		wp_send_json_success(
			array(
				'caption'   => $data['caption'],
				'length'    => mb_strlen( $data['caption'] ),
				'image_url' => $data['image_url'],
			)
		);
	}

	/**
	 * Search published posts of the supported types.
	 *
	 * @return void
	 */
	public function search_posts() {
		$this->verify_nonce();

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'دسترسی مجاز نیست.', 'resanyar' ) );
		}

		$search = isset( $_POST['s'] ) ? sanitize_text_field( wp_unslash( $_POST['s'] ) ) : '';

		$query = new WP_Query(
			array(
				'post_type'           => Resanyar_Settings::post_types(),
				'post_status'         => 'publish',
				's'                   => $search,
				'posts_per_page'      => 15,
				'orderby'             => 'date',
				'order'               => 'DESC',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);

		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = array(
				'id'    => (int) $post->ID,
				'title' => wp_strip_all_tags( get_the_title( $post ) ),
				'date'  => get_the_date( '', $post ),
			);
		}

		wp_send_json_success( array( 'items' => $items ) );
	}
}
