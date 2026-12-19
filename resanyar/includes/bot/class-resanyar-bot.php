<?php
/**
 * Secure bot core: REST webhook, secret verification, allow-list, rate limit
 * and conversation state. Publish and comment modules plug into this class.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bot core.
 */
class Resanyar_Bot {

	const REST_NAMESPACE = 'resanyar/v1';

	/**
	 * Transient prefix for conversation state.
	 */
	const STATE_PREFIX = 'resanyar_bot_state_';

	/**
	 * Conversation state lifetime in seconds.
	 */
	const STATE_TTL = 900;

	/**
	 * Maximum requests per minute from one IP address.
	 */
	const RATE_LIMIT = 120;

	/**
	 * Maximum accepted webhook body size in bytes.
	 */
	const MAX_BODY = 524288;

	/**
	 * Publish module.
	 *
	 * @var Resanyar_Bot_Publish
	 */
	public $publish;

	/**
	 * Comment module.
	 *
	 * @var Resanyar_Comments
	 */
	public $comments;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		$this->publish  = new Resanyar_Bot_Publish( $this );
		$this->comments = new Resanyar_Comments( $this );
	}

	/**
	 * Register the webhook route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/bot/(?P<platform>[a-z]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Public webhook endpoint URL for a platform.
	 *
	 * @param string $platform Platform key.
	 * @param bool   $with_secret Include the secret query argument.
	 * @return string
	 */
	public static function webhook_url( $platform, $with_secret = false ) {
		$url = rest_url( self::REST_NAMESPACE . '/bot/' . sanitize_key( $platform ) );
		if ( $with_secret ) {
			$secret = (string) Resanyar_Settings::get_bot( 'webhook_secret', '' );
			if ( '' !== $secret ) {
				$url = add_query_arg( 'secret', rawurlencode( $secret ), $url );
			}
		}
		return $url;
	}

	/**
	 * Handle an incoming webhook update.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_webhook( $request ) {
		$platform = sanitize_key( (string) $request->get_param( 'platform' ) );

		if ( ! $this->verify_request( $request, $platform ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 403 );
		}

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( $this->is_rate_limited( $platform, $ip ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 429 );
		}

		$body = (string) $request->get_body();
		if ( '' === $body || strlen( $body ) > self::MAX_BODY ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}

		$update = json_decode( $body, true, 20 );
		if ( ! is_array( $update ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}

		try {
			$this->handle_update( $platform, $update );
		} catch ( \Throwable $exception ) {
			Resanyar_Logger::error(
				sprintf(
					/* translators: %s: error message. */
					__( 'خطا در پردازش پیام ربات: %s', 'resanyar' ),
					Resanyar_Logger::redact( $exception->getMessage() )
				),
				$platform
			);
		}

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Verify that the bot is enabled, the platform matches and the secret is valid.
	 *
	 * @param WP_REST_Request $request  Request.
	 * @param string          $platform Platform from the route.
	 * @return bool
	 */
	protected function verify_request( $request, $platform ) {
		$bot = Resanyar_Settings::bot();

		if ( empty( $bot['enabled'] ) ) {
			return false;
		}

		$configured_platform = sanitize_key( isset( $bot['platform'] ) ? $bot['platform'] : '' );
		if ( '' === $configured_platform || $configured_platform !== $platform ) {
			return false;
		}

		if ( ! in_array( $platform, Resanyar_Settings::bot_platform_keys(), true ) ) {
			return false;
		}

		$secret = isset( $bot['webhook_secret'] ) ? (string) $bot['webhook_secret'] : '';
		if ( strlen( $secret ) < 20 ) {
			return false;
		}

		$provided = '';

		$header = $request->get_header( 'x_telegram_bot_api_secret_token' );
		if ( empty( $header ) ) {
			$header = $request->get_header( 'x-resanyar-secret' );
		}
		if ( ! empty( $header ) ) {
			$provided = (string) $header;
		} else {
			$query = $request->get_param( 'secret' );
			if ( is_string( $query ) && '' !== $query ) {
				$provided = $query;
			}
		}

		if ( '' === $provided ) {
			return false;
		}

		return hash_equals( $secret, $provided );
	}

	/**
	 * Simple per-IP rate limiting.
	 *
	 * @param string $platform Platform key.
	 * @param string $ip       Client IP.
	 * @return bool True when the limit is exceeded.
	 */
	protected function is_rate_limited( $platform, $ip ) {
		if ( '' === $ip ) {
			return false;
		}

		$key   = 'resanyar_bot_rl_' . md5( $platform . '|' . $ip );
		$count = (int) get_transient( $key );
		if ( $count >= self::RATE_LIMIT ) {
			return true;
		}

		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return false;
	}

	/**
	 * Whether a user/chat pair is allowed to use the bot.
	 *
	 * Both lists must be configured: an empty allow-list denies everyone.
	 *
	 * @param string $platform Platform key.
	 * @param int    $user_id  Sender user ID.
	 * @param int    $chat_id  Chat ID.
	 * @return bool
	 */
	public function is_allowed( $platform, $user_id, $chat_id ) {
		$bot   = Resanyar_Settings::bot();
		$users = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_users'] ) ? $bot['allowed_users'] : '' );
		$chats = Resanyar_Settings::sanitize_id_list( isset( $bot['allowed_chats'] ) ? $bot['allowed_chats'] : '' );

		if ( empty( $users ) && empty( $chats ) ) {
			return false;
		}

		$user_key = (string) (int) $user_id;
		$chat_key = (string) (int) $chat_id;

		if ( in_array( $user_key, $users, true ) || in_array( $chat_key, $chats, true ) ) {
			return true;
		}

		Resanyar_Logger::warning(
			sprintf(
				/* translators: 1: user ID, 2: chat ID. */
				__( 'درخواست ربات از کاربر %1$d در گفت‌وگوی %2$d رد شد (خارج از فهرست مجاز).', 'resanyar' ),
				$user_id,
				$chat_id
			),
			$platform
		);

		return false;
	}

	/**
	 * Conversation state transient key.
	 *
	 * @param string $platform Platform key.
	 * @param int    $chat_id  Chat ID.
	 * @param int    $user_id  User ID.
	 * @return string
	 */
	protected function state_key( $platform, $chat_id, $user_id ) {
		return self::STATE_PREFIX . md5( $platform . '|' . (int) $chat_id . '|' . (int) $user_id );
	}

	/**
	 * Read conversation state.
	 *
	 * @param string $platform Platform key.
	 * @param int    $chat_id  Chat ID.
	 * @param int    $user_id  User ID.
	 * @return array
	 */
	public function get_state( $platform, $chat_id, $user_id ) {
		$state = get_transient( $this->state_key( $platform, $chat_id, $user_id ) );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Store conversation state.
	 *
	 * @param string $platform Platform key.
	 * @param int    $chat_id  Chat ID.
	 * @param int    $user_id  User ID.
	 * @param array  $state    State data.
	 * @return void
	 */
	public function set_state( $platform, $chat_id, $user_id, array $state ) {
		set_transient( $this->state_key( $platform, $chat_id, $user_id ), $state, self::STATE_TTL );
	}

	/**
	 * Clear conversation state.
	 *
	 * @param string $platform Platform key.
	 * @param int    $chat_id  Chat ID.
	 * @param int    $user_id  User ID.
	 * @return void
	 */
	public function clear_state( $platform, $chat_id, $user_id ) {
		delete_transient( $this->state_key( $platform, $chat_id, $user_id ) );
	}

	/**
	 * First administrator (or the configured bot author) used for created content.
	 *
	 * @return int User ID or 0.
	 */
	public function admin_user_id() {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}

		$configured = absint( Resanyar_Settings::get_bot( 'author', 0 ) );
		if ( $configured && get_userdata( $configured ) ) {
			$cached = $configured;
			return $cached;
		}

		$users = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'fields'  => 'ID',
			)
		);

		$cached = $users ? (int) $users[0] : 0;
		return $cached;
	}

	/**
	 * Route one decoded update to the right module.
	 *
	 * @param string $platform Platform key.
	 * @param array  $update   Decoded update.
	 * @return void
	 */
	protected function handle_update( $platform, array $update ) {
		$api = Resanyar_Bot_Api::for_platform( $platform );
		if ( ! $api ) {
			return;
		}

		if ( isset( $update['callback_query'] ) && is_array( $update['callback_query'] ) ) {
			$this->handle_callback_query( $api, $platform, $update['callback_query'] );
			return;
		}

		if ( ! isset( $update['message'] ) || ! is_array( $update['message'] ) ) {
			return;
		}

		$message = $update['message'];
		$user_id = isset( $message['from']['id'] ) ? (int) $message['from']['id'] : 0;
		$chat_id = isset( $message['chat']['id'] ) ? (int) $message['chat']['id'] : 0;

		if ( $user_id <= 0 || $chat_id <= 0 || ! empty( $message['from']['is_bot'] ) ) {
			return;
		}

		if ( ! $this->is_allowed( $platform, $user_id, $chat_id ) ) {
			return;
		}

		$text = isset( $message['text'] ) && is_string( $message['text'] ) ? trim( $message['text'] ) : '';

		if ( '' !== $text && '/' === $text[0] ) {
			$this->handle_command( $api, $platform, $chat_id, $user_id, $text );
			return;
		}

		$state = $this->get_state( $platform, $chat_id, $user_id );
		$flow  = isset( $state['flow'] ) ? $state['flow'] : '';

		if ( 'comment_reply' === $flow && '' !== $text && $this->comments->is_enabled() ) {
			$this->comments->handle_reply_text( $api, $platform, $chat_id, $user_id, $text, $state );
			return;
		}

		if ( 'publish' === $flow && ! empty( $message['photo'] ) && is_array( $message['photo'] ) ) {
			if ( ! $this->publish->is_enabled() ) {
				$api->send_message( $chat_id, esc_html__( 'قابلیت انتشار از پیام‌رسان در تنظیمات خاموش است.', 'resanyar' ) );
				return;
			}
			if ( isset( $state['step'] ) && 'image' === $state['step'] ) {
				$this->publish->handle_photo( $api, $platform, $chat_id, $user_id, $message, $state );
				return;
			}
		}

		if ( '' !== $text ) {
			if ( ! $this->publish->is_enabled() ) {
				$api->send_message( $chat_id, esc_html__( 'قابلیت انتشار از پیام‌رسان در تنظیمات خاموش است. برای مدیریت دیدگاه‌ها از دکمه‌های پیام‌ها استفاده کنید.', 'resanyar' ) );
				return;
			}
			$this->publish->start( $api, $platform, $chat_id, $user_id, $text );
			return;
		}

		if ( ! empty( $message['photo'] ) && $this->publish->is_enabled() ) {
			$api->send_message( $chat_id, esc_html__( 'ابتدا متن مطلب را بفرستید، سپس تصویر را اضافه کنید.', 'resanyar' ) );
		}
	}

	/**
	 * Handle a callback query (inline button press).
	 *
	 * @param Resanyar_Bot_Api $api   Bot API client.
	 * @param string           $platform Platform key.
	 * @param array            $query Callback query data.
	 * @return void
	 */
	protected function handle_callback_query( $api, $platform, array $query ) {
		$user_id    = isset( $query['from']['id'] ) ? (int) $query['from']['id'] : 0;
		$chat_id    = isset( $query['message']['chat']['id'] ) ? (int) $query['message']['chat']['id'] : 0;
		$message_id = isset( $query['message']['message_id'] ) ? (int) $query['message']['message_id'] : 0;
		$query_id   = isset( $query['id'] ) ? sanitize_text_field( (string) $query['id'] ) : '';
		$data       = isset( $query['data'] ) && is_string( $query['data'] ) ? trim( $query['data'] ) : '';

		if ( '' === $query_id || '' === $data || $user_id <= 0 || $chat_id <= 0 ) {
			return;
		}

		if ( ! $this->is_allowed( $platform, $user_id, $chat_id ) ) {
			$api->answer_callback( $query_id, __( 'دسترسی ندارید.', 'resanyar' ) );
			return;
		}

		if ( 0 === strpos( $data, 'rsnpub:' ) ) {
			if ( ! $this->publish->is_enabled() ) {
				$api->answer_callback( $query_id, __( 'این قابلیت خاموش است.', 'resanyar' ) );
				return;
			}
			$this->publish->handle_callback( $api, $platform, $chat_id, $user_id, $message_id, $data, $query_id );
			return;
		}

		if ( 0 === strpos( $data, 'rsncm:' ) ) {
			$this->comments->handle_callback( $api, $platform, $chat_id, $user_id, $message_id, $data, $query_id );
			return;
		}

		$api->answer_callback( $query_id );
	}

	/**
	 * Handle bot commands.
	 *
	 * @param Resanyar_Bot_Api $api      Bot API client.
	 * @param string           $platform Platform key.
	 * @param int              $chat_id  Chat ID.
	 * @param int              $user_id  User ID.
	 * @param string           $text     Message text.
	 * @return void
	 */
	protected function handle_command( $api, $platform, $chat_id, $user_id, $text ) {
		if ( ! preg_match( '#^/([a-zA-Z0-9_]+)(?:@\S+)?#', $text, $matches ) ) {
			return;
		}

		$command = strtolower( $matches[1] );

		switch ( $command ) {
			case 'start':
			case 'help':
				$this->clear_state( $platform, $chat_id, $user_id );
				$api->send_message( $chat_id, $this->help_text() );
				break;

			case 'cancel':
				$this->clear_state( $platform, $chat_id, $user_id );
				$api->send_message( $chat_id, esc_html__( 'عملیات جاری لغو شد.', 'resanyar' ) );
				break;

			case 'new':
				$this->clear_state( $platform, $chat_id, $user_id );
				if ( ! $this->publish->is_enabled() ) {
					$api->send_message( $chat_id, esc_html__( 'قابلیت انتشار از پیام‌رسان در تنظیمات خاموش است.', 'resanyar' ) );
					break;
				}
				$api->send_message( $chat_id, esc_html__( 'متن مطلب جدید را بفرستید. خط اول به‌عنوان عنوان استفاده می‌شود.', 'resanyar' ) );
				break;

			case 'id':
				$api->send_message(
					$chat_id,
					sprintf(
						/* translators: 1: user ID, 2: chat ID. */
						__( 'شناسهٔ کاربر: <code>%1$d</code>' . "\n" . 'شناسهٔ گفت‌وگو: <code>%2$d</code>', 'resanyar' ),
						$user_id,
						$chat_id
					)
				);
				break;

			default:
				$api->send_message( $chat_id, esc_html__( 'دستور شناخته نشد. برای دیدن راهنما /help را بفرستید.', 'resanyar' ) );
		}
	}

	/**
	 * Help message text.
	 *
	 * @return string
	 */
	protected function help_text() {
		$lines = array(
			'<b>' . esc_html__( 'ربات رسانیار', 'resanyar' ) . '</b>',
			'',
			esc_html__( '• ارسال متن مطلب: ساخت مطلب جدید (خط اول عنوان می‌شود).', 'resanyar' ),
			esc_html__( '• /new: شروع ساخت مطلب جدید', 'resanyar' ),
			esc_html__( '• /cancel: لغو عملیات جاری', 'resanyar' ),
			esc_html__( '• /id: نمایش شناسهٔ کاربر و گفت‌وگو', 'resanyar' ),
		);

		if ( Resanyar_Settings::get_bot( 'comments_enabled', 0 ) ) {
			$lines[] = '';
			$lines[] = esc_html__( 'دیدگاه‌های جدید با دکمه‌های تأیید، رد، حذف، اسپم و پاسخ به همین گفت‌وگو فرستاده می‌شوند.', 'resanyar' );
		}

		return implode( "\n", $lines );
	}
}
