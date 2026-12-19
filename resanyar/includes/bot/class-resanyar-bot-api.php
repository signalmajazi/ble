<?php
/**
 * Small client for the Telegram-compatible bot APIs (Bale and Telegram).
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bot API client.
 */
class Resanyar_Bot_Api {

	/**
	 * Platform key (bale|telegram).
	 *
	 * @var string
	 */
	protected $platform;

	/**
	 * Bot token.
	 *
	 * @var string
	 */
	protected $token;

	/**
	 * Platform configuration.
	 *
	 * @var array
	 */
	protected $config;

	/**
	 * Constructor.
	 *
	 * @param string $platform Platform key.
	 * @param array  $config   Platform configuration.
	 */
	protected function __construct( $platform, array $config ) {
		$this->platform = $platform;
		$this->config   = $config;
		$this->token    = trim( (string) ( isset( $config['token'] ) ? $config['token'] : '' ) );
	}

	/**
	 * Build a client for a bot platform when its token is configured.
	 *
	 * @param string $platform Platform key.
	 * @return Resanyar_Bot_Api|null
	 */
	public static function for_platform( $platform ) {
		$platform = sanitize_key( $platform );
		if ( ! in_array( $platform, Resanyar_Settings::bot_platform_keys(), true ) ) {
			return null;
		}

		$config = Resanyar_Settings::platform( $platform );
		if ( '' === trim( (string) ( isset( $config['token'] ) ? $config['token'] : '' ) ) ) {
			return null;
		}

		return new self( $platform, $config );
	}

	/**
	 * Platform key.
	 *
	 * @return string
	 */
	public function get_platform() {
		return $this->platform;
	}

	/**
	 * API host root (without /bot<token>).
	 *
	 * @return string
	 */
	protected function root() {
		if ( 'telegram' === $this->platform ) {
			if ( ! empty( $this->config['proxy_enabled'] ) && ! empty( $this->config['proxy_url'] ) ) {
				$proxy = untrailingslashit( trim( (string) $this->config['proxy_url'] ) );
				if ( wp_http_validate_url( $proxy ) ) {
					return $proxy;
				}
			}
			return 'https://api.telegram.org';
		}

		return 'https://tapi.bale.ai';
	}

	/**
	 * Bot API method URL.
	 *
	 * @param string $method API method name.
	 * @return string
	 */
	protected function method_url( $method ) {
		return $this->root() . '/bot' . rawurlencode( $this->token ) . '/' . $method;
	}

	/**
	 * Download URL for a file returned by getFile.
	 *
	 * @param string $file_path File path reported by the platform.
	 * @return string
	 */
	public function file_url( $file_path ) {
		$file_path = ltrim( (string) $file_path, '/' );
		if ( '' === $file_path || false !== strpos( $file_path, '..' ) || ! preg_match( '#^[A-Za-z0-9_\-./]+$#', $file_path ) ) {
			return '';
		}

		return $this->root() . '/file/bot' . rawurlencode( $this->token ) . '/' . $file_path;
	}

	/**
	 * Call a Bot API method.
	 *
	 * @param string $method  Method name.
	 * @param array  $params  Parameters.
	 * @param int    $timeout Timeout in seconds.
	 * @return array{success:bool,data?:mixed,error?:string}
	 */
	public function call( $method, array $params = array(), $timeout = 20 ) {
		$method = preg_replace( '/[^A-Za-z]/', '', (string) $method );
		if ( '' === $method ) {
			return array(
				'success' => false,
				'error'   => __( 'نام متد ربات نامعتبر است.', 'resanyar' ),
			);
		}

		$args = array(
			'timeout'   => absint( $timeout ),
			'sslverify' => empty( $this->config['disable_ssl'] ),
		);

		// JSON body with object values (keyboards, booleans) is accepted by both
		// Telegram and Bale; form-encoded arrays with JSON strings are not reliable.
		// An empty PHP array would encode as [] which some servers reject, so
		// send an empty object for parameterless methods (getMe, getWebhookInfo…).
		$payload  = empty( $params ) ? new stdClass() : $params;
		$response = Resanyar_Http::post_json( $this->method_url( $method ), $payload, $args );
		$data     = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();

		if ( ! empty( $data['ok'] ) || ( isset( $data['status'] ) && 'OK' === $data['status'] ) ) {
			return array(
				'success' => true,
				'data'    => isset( $data['result'] ) ? $data['result'] : $data,
			);
		}

		$error = ! empty( $response['error'] ) ? (string) $response['error'] : '';
		if ( '' === $error ) {
			$error = Resanyar_Http::extract_error( $data );
		}
		if ( '' === $error ) {
			$error = __( 'پاسخ نامعتبر از سرویس پیام‌رسان.', 'resanyar' );
		}

		return array(
			'success' => false,
			'error'   => $error,
		);
	}

	/**
	 * Send a text message with an optional inline keyboard.
	 *
	 * @param string     $chat_id  Chat ID.
	 * @param string     $text     HTML message text.
	 * @param array|null $keyboard Inline keyboard rows.
	 * @return array
	 */
	public function send_message( $chat_id, $text, $keyboard = null ) {
		$text = (string) $text;
		if ( mb_strlen( $text ) > 4000 ) {
			$text = mb_substr( $text, 0, 3997 ) . '…';
		}

		$params = array(
			'chat_id'                  => trim( (string) $chat_id ),
			'text'                     => $text,
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => true,
		);

		if ( is_array( $keyboard ) && ! empty( $keyboard ) ) {
			$params['reply_markup'] = array( 'inline_keyboard' => array_values( $keyboard ) );
		}

		return $this->call( 'sendMessage', $params );
	}

	/**
	 * Edit the text and keyboard of a message previously sent by the bot.
	 *
	 * @param string     $chat_id    Chat ID.
	 * @param int        $message_id Message ID.
	 * @param string     $text       HTML message text.
	 * @param array|null $keyboard   Inline keyboard rows.
	 * @return array
	 */
	public function edit_message( $chat_id, $message_id, $text, $keyboard = null ) {
		$text = (string) $text;
		if ( mb_strlen( $text ) > 4000 ) {
			$text = mb_substr( $text, 0, 3997 ) . '…';
		}

		if ( absint( $message_id ) <= 0 ) {
			return $this->send_message( $chat_id, $text, is_array( $keyboard ) && ! empty( $keyboard ) ? $keyboard : null );
		}

		$params = array(
			'chat_id'                  => trim( (string) $chat_id ),
			'message_id'               => absint( $message_id ),
			'text'                     => $text,
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => true,
		);

		if ( is_array( $keyboard ) ) {
			$params['reply_markup'] = array( 'inline_keyboard' => array_values( $keyboard ) );
		}

		$result = $this->call( 'editMessageText', $params );
		if ( empty( $result['success'] ) && isset( $result['error'] ) ) {
			$error = (string) $result['error'];
			if ( false !== stripos( $error, 'not modified' ) ) {
				return array( 'success' => true );
			}
			// The original message may be too old or deleted; send a fresh one.
			if ( false !== stripos( $error, 'not found' ) || false !== stripos( $error, 'can\'t be edited' ) || false !== stripos( $error, 'message_id_invalid' ) ) {
				return $this->send_message( $chat_id, $text, is_array( $keyboard ) && ! empty( $keyboard ) ? $keyboard : null );
			}
		}

		return $result;
	}

	/**
	 * Acknowledge a callback query (stops the loading spinner on the button).
	 *
	 * @param string $callback_id Callback query ID.
	 * @param string $text        Optional toast text.
	 * @return array
	 */
	public function answer_callback( $callback_id, $text = '' ) {
		$params = array( 'callback_query_id' => (string) $callback_id );
		if ( '' !== $text ) {
			$params['text'] = mb_substr( (string) $text, 0, 180 );
		}

		return $this->call( 'answerCallbackQuery', $params );
	}

	/**
	 * Basic information about the bot (getMe).
	 *
	 * @return array
	 */
	public function get_me() {
		return $this->call( 'getMe', array(), 15 );
	}

	/**
	 * Register the webhook URL with the messenger.
	 *
	 * The webhook secret travels inside the URL query string, which both Bale
	 * and Telegram preserve when calling the endpoint.
	 *
	 * @param string $url Public webhook URL.
	 * @return array
	 */
	public function set_webhook( $url ) {
		return $this->call( 'setWebhook', array( 'url' => (string) $url ), 20 );
	}

	/**
	 * Remove the registered webhook.
	 *
	 * @return array
	 */
	public function delete_webhook() {
		return $this->call( 'deleteWebhook', array(), 15 );
	}

	/**
	 * Current webhook state reported by the messenger.
	 *
	 * @return array
	 */
	public function get_webhook_info() {
		return $this->call( 'getWebhookInfo', array(), 15 );
	}

	/**
	 * Publish the chat command menu.
	 *
	 * @param array $commands List of command/description pairs.
	 * @return array
	 */
	public function set_commands( array $commands ) {
		return $this->call( 'setMyCommands', array( 'commands' => array_values( $commands ) ), 10 );
	}

	/**
	 * Resolve a file ID to its remote file path.
	 *
	 * @param string $file_id Platform file ID.
	 * @return array{success:bool,file_path?:string,error?:string}
	 */
	public function get_file( $file_id ) {
		$result = $this->call( 'getFile', array( 'file_id' => (string) $file_id ) );
		if ( empty( $result['success'] ) || ! is_array( $result['data'] ) || empty( $result['data']['file_path'] ) ) {
			return array(
				'success' => false,
				'error'   => isset( $result['error'] ) ? $result['error'] : __( 'فایل در پیام‌رسان یافت نشد.', 'resanyar' ),
			);
		}

		$path = (string) $result['data']['file_path'];
		if ( '' === $this->file_url( $path ) ) {
			return array(
				'success' => false,
				'error'   => __( 'مسیر فایل نامعتبر است.', 'resanyar' ),
			);
		}

		return array(
			'success'   => true,
			'file_path' => $path,
		);
	}

	/**
	 * Download a file sent to the bot into a temporary image file.
	 *
	 * @param string $file_path File path from get_file().
	 * @return array{path:string,name:string,mime:string}|null
	 */
	public function download_image( $file_path ) {
		$url = $this->file_url( $file_path );
		if ( '' === $url ) {
			return null;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => 30,
				'redirection'         => 0,
				'limit_response_size' => 10 * MB_IN_BYTES,
				'sslverify'           => empty( $this->config['disable_ssl'] ),
				'user-agent'          => 'Resanyar/' . RESANYAR_VERSION,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = wp_remote_retrieve_body( $response );
		if ( '' === $body || strlen( $body ) > 10 * MB_IN_BYTES ) {
			return null;
		}

		$path = function_exists( 'wp_tempnam' ) ? wp_tempnam( 'resanyar-bot' ) : tempnam( get_temp_dir(), 'resanyar_bot_' );
		if ( ! $path ) {
			return null;
		}

		if ( false === file_put_contents( $path, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary file.
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return null;
		}

		$mime = '';
		if ( function_exists( 'wp_get_image_mime' ) ) {
			$mime = (string) wp_get_image_mime( $path );
		}
		if ( '' === $mime && function_exists( 'getimagesize' ) ) {
			$info = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $info ) && ! empty( $info['mime'] ) ) {
				$mime = (string) $info['mime'];
			}
		}
		$mime = strtolower( trim( $mime ) );
		if ( 'image/jpg' === $mime ) {
			$mime = 'image/jpeg';
		}

		$types = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
		);

		if ( ! isset( $types[ $mime ] ) ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return null;
		}

		return array(
			'path' => $path,
			'name' => 'bot-image.' . $types[ $mime ],
			'mime' => $mime,
		);
	}

	/**
	 * Send a short notification to the configured admin chats.
	 *
	 * Used for failure alerts and other system messages. Never throws.
	 *
	 * @param string $text Plain text message.
	 * @return void
	 */
	public static function notify_admins( $text ) {
		try {
			$bot = Resanyar_Settings::bot();
			if ( empty( $bot['enabled'] ) ) {
				return;
			}

			$platform = sanitize_key( isset( $bot['platform'] ) ? $bot['platform'] : '' );
			$api      = self::for_platform( $platform );
			if ( ! $api ) {
				return;
			}

			$chats = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_chats'] ) ? $bot['allowed_chats'] : '' );
			foreach ( array_slice( $chats, 0, 5 ) as $chat_id ) {
				$api->send_message( $chat_id, esc_html( (string) $text ) );
			}
		} catch ( \Throwable $exception ) {
			// Notifications are best-effort and must never break the main flow.
		}
	}
}
