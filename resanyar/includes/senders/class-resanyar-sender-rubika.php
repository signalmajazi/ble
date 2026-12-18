<?php
/**
 * Rubika sender (Bot API v3).
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rubika sender.
 */
class Resanyar_Sender_Rubika extends Resanyar_Sender_Base {

	const API_BASE = 'https://botapi.rubika.ir/v3/';

	/**
	 * Platform key.
	 *
	 * @var string
	 */
	protected $platform = 'rubika';

	/**
	 * Display name.
	 *
	 * @var string
	 */
	protected $name = 'روبیکا';

	/**
	 * Monogram.
	 *
	 * @var string
	 */
	protected $monogram = 'رو';

	/**
	 * Text limits (characters).
	 *
	 * @var int
	 */
	protected $max_caption = 800;

	/**
	 * Text limits (characters).
	 *
	 * @var int
	 */
	protected $max_text = 800;

	/**
	 * Docs hint.
	 *
	 * @var string
	 */
	protected $docs_hint = 'در پنل ربات‌های روبیکا (botapi.rubika.ir) یک ربات بسازید، توکن آن را بردارید و ربات را در کانال ادمین کنید.';

	/**
	 * Send via Rubika Bot API v3.
	 *
	 * Files must be uploaded first (requestSendFile). If the upload fails the
	 * message falls back to sendMessage so the endpoint always matches the payload.
	 *
	 * @param array $data   Prepared data.
	 * @param array $config Platform config.
	 * @return array
	 */
	protected function dispatch( array $data, array $config ) {
		$token   = trim( (string) $config['token'] );
		$chat_id = trim( (string) $config['chat_id'] );
		$base    = self::API_BASE . rawurlencode( $token ) . '/';
		$args    = $this->http_args( $config, 45 );
		$caption = $this->limit( $data['caption'], $this->max_text );
		$file_id = '';

		if ( ! empty( $data['image_url'] ) ) {
			$file = $this->download_image( $data['image_url'] );

			if ( $file ) {
				$file_id = $this->upload_file( $base, $file, $args );
				$this->remove_file( $file );
			}

			if ( '' === $file_id ) {
				Resanyar_Logger::warning( __( 'آپلود تصویر در روبیکا انجام نشد؛ پیام به‌صورت متنی ارسال می‌شود.', 'resanyar' ), $this->platform );
			}
		}

		if ( '' !== $file_id ) {
			$payload = array(
				'chat_id' => $chat_id,
				'file_id' => $file_id,
			);
			if ( '' !== $caption ) {
				$payload['text'] = $caption;
			}

			$response = Resanyar_Http::post_json( $base . 'sendFile', $payload, $args );
		} else {
			$response = Resanyar_Http::post_json(
				$base . 'sendMessage',
				array(
					'chat_id' => $chat_id,
					'text'    => '' !== $caption ? $caption : ' ',
				),
				$args
			);
		}

		return $this->check_response( $response );
	}

	/**
	 * Upload an image and return its file_id.
	 *
	 * @param string $base API base URL with token.
	 * @param array  $file File data from download_image().
	 * @param array  $args HTTP arguments.
	 * @return string
	 */
	protected function upload_file( $base, array $file, array $args ) {
		$request = Resanyar_Http::post_json(
			$base . 'requestSendFile',
			array( 'type' => 'Image' ),
			$args
		);

		$data       = isset( $request['data'] ) && is_array( $request['data'] ) ? $request['data'] : array();
		$upload_url = '';

		if ( isset( $data['data']['upload_url'] ) ) {
			$upload_url = $data['data']['upload_url'];
		} elseif ( isset( $data['upload_url'] ) ) {
			$upload_url = $data['upload_url'];
		}

		if ( ! $upload_url || ! wp_http_validate_url( $upload_url ) ) {
			Resanyar_Logger::warning( __( 'دریافت آدرس آپلود روبیکا ناموفق بود.', 'resanyar' ), $this->platform );
			return '';
		}

		$upload_args             = $args;
		$upload_args['timeout']  = 60;
		$upload                  = Resanyar_Http::post_multipart( $upload_url, array(), $file, $upload_args );
		$upload_data             = isset( $upload['data'] ) && is_array( $upload['data'] ) ? $upload['data'] : array();

		if ( isset( $upload_data['data']['file_id'] ) ) {
			return (string) $upload_data['data']['file_id'];
		}
		if ( isset( $upload_data['file_id'] ) ) {
			return (string) $upload_data['file_id'];
		}
		if ( isset( $upload_data['data']['file']['id'] ) ) {
			return (string) $upload_data['data']['file']['id'];
		}
		if ( isset( $upload_data['file']['id'] ) ) {
			return (string) $upload_data['file']['id'];
		}

		Resanyar_Logger::warning( __( 'شناسهٔ فایل آپلودشده در روبیکا دریافت نشد.', 'resanyar' ), $this->platform );
		return '';
	}
}
