<?php
/**
 * Comment management module.
 *
 * Sends new comments to the bot chat with inline buttons to approve, hold,
 * mark as spam, trash or reply. Includes an optional notify-only mode.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Comment module.
 */
class Resanyar_Comments {

	/**
	 * Comment meta flag for comments created by the bot.
	 */
	const BOT_META = '_resanyar_cm_bot';

	/**
	 * Comment meta flag storing the notification timestamp.
	 */
	const NOTIFIED_META = '_resanyar_cm_notified';

	/**
	 * Bot core.
	 *
	 * @var Resanyar_Bot
	 */
	protected $bot;

	/**
	 * Guards against notifying about a comment created by the module itself.
	 *
	 * @var bool
	 */
	protected static $suppress = false;

	/**
	 * Constructor.
	 *
	 * @param Resanyar_Bot $bot Bot core.
	 */
	public function __construct( Resanyar_Bot $bot ) {
		$this->bot = $bot;

		add_action( 'wp_insert_comment', array( $this, 'on_insert_comment' ), 20, 2 );
		add_action( 'transition_comment_status', array( $this, 'on_transition_status' ), 20, 3 );
	}

	/**
	 * Whether the feature is enabled and usable.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return (bool) Resanyar_Settings::get_bot( 'enabled', 0 )
			&& (bool) Resanyar_Settings::get_bot( 'comments_enabled', 0 )
			&& null !== $this->api();
	}

	/**
	 * Bot API client for the configured platform.
	 *
	 * @return Resanyar_Bot_Api|null
	 */
	protected function api() {
		$platform = sanitize_key( (string) Resanyar_Settings::get_bot( 'platform', '' ) );
		return Resanyar_Bot_Api::for_platform( $platform );
	}

	/**
	 * Chat IDs that receive comment notifications.
	 *
	 * @return string[]
	 */
	protected function targets() {
		$chats = Resanyar_Settings::sanitize_id_list( (string) Resanyar_Settings::get_bot( 'allowed_chats', '' ) );
		if ( empty( $chats ) ) {
			$platform = sanitize_key( (string) Resanyar_Settings::get_bot( 'platform', '' ) );
			foreach ( Resanyar_Settings::platform_channels( $platform ) as $channel ) {
				if ( ! empty( $channel['chat_id'] ) ) {
					$chats[] = (string) $channel['chat_id'];
				}
			}
		}

		return array_slice( array_values( array_unique( $chats ) ), 0, 5 );
	}

	/**
	 * Whether the comment should be skipped.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return bool
	 */
	protected function should_skip( $comment ) {
		if ( ! $comment instanceof WP_Comment ) {
			return true;
		}

		if ( ! in_array( $comment->comment_type, array( '', 'comment' ), true ) ) {
			return true;
		}

		if ( in_array( (string) $comment->comment_approved, array( 'spam', 'trash' ), true ) ) {
			return true;
		}

		if ( get_comment_meta( $comment->comment_ID, self::BOT_META, true ) ) {
			return true;
		}

		$admin_id = $this->bot->admin_user_id();
		if ( $admin_id && (int) $comment->user_id === $admin_id ) {
			return true;
		}

		$admin_email = strtolower( trim( (string) get_option( 'admin_email' ) ) );
		if ( '' !== $admin_email && strtolower( trim( (string) $comment->comment_author_email ) ) === $admin_email ) {
			return true;
		}

		if ( $comment->user_id ) {
			$user = get_userdata( (int) $comment->user_id );
			if ( $user && user_can( $user, 'moderate_comments' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a comment matches the configured notification status.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return bool
	 */
	protected function matches_status( $comment ) {
		$status = sanitize_key( (string) Resanyar_Settings::get_bot( 'comments_status', 'pending' ) );
		if ( 'all' === $status ) {
			return in_array( (string) $comment->comment_approved, array( '0', '1' ), true );
		}

		return '0' === (string) $comment->comment_approved;
	}

	/**
	 * Notify about a newly inserted comment.
	 *
	 * @param int        $comment_id Comment ID.
	 * @param WP_Comment $comment    Comment object.
	 * @return void
	 */
	public function on_insert_comment( $comment_id, $comment ) {
		if ( self::$suppress ) {
			return;
		}

		if ( ! $this->is_enabled() ) {
			return;
		}

		if ( ! $comment instanceof WP_Comment || $this->should_skip( $comment ) ) {
			return;
		}

		if ( ! $this->matches_status( $comment ) ) {
			return;
		}

		$this->notify( $comment );
	}

	/**
	 * Notify when a comment is approved later and was not notified yet.
	 *
	 * @param string     $new_status New status.
	 * @param string     $old_status Old status.
	 * @param WP_Comment $comment    Comment object.
	 * @return void
	 */
	public function on_transition_status( $new_status, $old_status, $comment ) {
		if ( self::$suppress ) {
			return;
		}

		if ( 'approve' !== $new_status ) {
			return;
		}

		if ( ! $this->is_enabled() || ! $comment instanceof WP_Comment ) {
			return;
		}

		if ( 'all' !== sanitize_key( (string) Resanyar_Settings::get_bot( 'comments_status', 'pending' ) ) ) {
			return;
		}

		if ( $this->should_skip( $comment ) || get_comment_meta( $comment->comment_ID, self::NOTIFIED_META, true ) ) {
			return;
		}

		$this->notify( $comment );
	}

	/**
	 * Send the notification message for a comment.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return void
	 */
	protected function notify( $comment ) {
		$api = $this->api();
		if ( ! $api ) {
			return;
		}

		if ( get_comment_meta( $comment->comment_ID, self::NOTIFIED_META, true ) ) {
			return;
		}

		$chats = $this->targets();
		if ( empty( $chats ) ) {
			return;
		}

		$post      = get_post( (int) $comment->comment_post_ID );
		$post_name = $post ? wp_strip_all_tags( get_the_title( $post ) ) : '';
		if ( mb_strlen( $post_name ) > 80 ) {
			$post_name = mb_substr( $post_name, 0, 79 ) . '…';
		}

		$author = trim( (string) $comment->comment_author );
		if ( '' === $author ) {
			$author = __( 'مهمان', 'resanyar' );
		}
		if ( mb_strlen( $author ) > 60 ) {
			$author = mb_substr( $author, 0, 59 ) . '…';
		}

		$body = wp_strip_all_tags( (string) $comment->comment_content );
		$body = trim( preg_replace( '/\s+/u', ' ', $body ) );
		if ( mb_strlen( $body ) > 500 ) {
			$body = mb_substr( $body, 0, 499 ) . '…';
		}

		$link = get_comment_link( $comment );
		$link = is_string( $link ) ? $link : '';

		$status_label = '1' === (string) $comment->comment_approved
			? __( 'تأییدشده', 'resanyar' )
			: __( 'در انتظار بررسی', 'resanyar' );

		$lines = array(
			'<b>' . esc_html__( 'دیدگاه جدید', 'resanyar' ) . '</b>',
			'<b>' . esc_html__( 'مطلب:', 'resanyar' ) . '</b> ' . esc_html( $post_name ),
			'<b>' . esc_html__( 'فرستنده:', 'resanyar' ) . '</b> ' . esc_html( $author ),
			'<b>' . esc_html__( 'وضعیت:', 'resanyar' ) . '</b> ' . esc_html( $status_label ),
		);
		if ( '' !== $body ) {
			$lines[] = '';
			$lines[] = esc_html( $body );
		}
		if ( '' !== $link ) {
			$lines[] = '';
			$lines[] = esc_html( $link );
		}

		$mode     = sanitize_key( (string) Resanyar_Settings::get_bot( 'comments_mode', 'buttons' ) );
		$keyboard = ( 'buttons' === $mode ) ? $this->keyboard( $comment ) : null;

		foreach ( $chats as $chat_id ) {
			$api->send_message( $chat_id, implode( "\n", $lines ), $keyboard );
		}

		update_comment_meta( $comment->comment_ID, self::NOTIFIED_META, time() );
	}

	/**
	 * Inline keyboard for a comment notification.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return array
	 */
	protected function keyboard( $comment ) {
		$id   = (int) $comment->comment_ID;
		$rows = array();

		if ( '1' !== (string) $comment->comment_approved ) {
			$rows[] = array(
				array(
					'text'          => __( 'تأیید', 'resanyar' ),
					'callback_data' => 'rsncm:approve:' . $id,
				),
				array(
					'text'          => __( 'در انتظار', 'resanyar' ),
					'callback_data' => 'rsncm:hold:' . $id,
				),
			);
		}

		$rows[] = array(
			array(
				'text'          => __( 'پاسخ', 'resanyar' ),
				'callback_data' => 'rsncm:reply:' . $id,
			),
			array(
				'text'          => __( 'اسپم', 'resanyar' ),
				'callback_data' => 'rsncm:spam:' . $id,
			),
			array(
				'text'          => __( 'حذف', 'resanyar' ),
				'callback_data' => 'rsncm:trash:' . $id,
			),
		);

		return $rows;
	}

	/**
	 * Handle an inline button press of this module.
	 *
	 * @param Resanyar_Bot_Api $api        Bot API.
	 * @param string           $platform   Platform key.
	 * @param int              $chat_id    Chat ID.
	 * @param int              $user_id    User ID.
	 * @param int              $message_id Message ID.
	 * @param string           $data       Callback data.
	 * @param string           $query_id   Callback query ID.
	 * @return void
	 */
	public function handle_callback( Resanyar_Bot_Api $api, $platform, $chat_id, $user_id, $message_id, $data, $query_id ) {
		if ( ! Resanyar_Settings::get_bot( 'comments_enabled', 0 ) ) {
			$api->answer_callback( $query_id, __( 'مدیریت دیدگاه‌ها خاموش است.', 'resanyar' ) );
			return;
		}

		if ( 'buttons' !== sanitize_key( (string) Resanyar_Settings::get_bot( 'comments_mode', 'buttons' ) ) ) {
			$api->answer_callback( $query_id, __( 'حالت اطلاع‌رسانی فعال است.', 'resanyar' ) );
			return;
		}

		$rest   = substr( (string) $data, strlen( 'rsncm:' ) );
		$parts  = explode( ':', $rest, 2 );
		$action = isset( $parts[0] ) ? sanitize_key( $parts[0] ) : '';
		$id     = isset( $parts[1] ) ? absint( $parts[1] ) : 0;

		if ( 'cancel' === $action ) {
			$this->bot->clear_state( $platform, $chat_id, $user_id );
			$api->answer_callback( $query_id, __( 'لغو شد.', 'resanyar' ) );
			return;
		}

		if ( $id <= 0 ) {
			$api->answer_callback( $query_id );
			return;
		}

		$comment = get_comment( $id );
		if ( ! $comment instanceof WP_Comment ) {
			$api->answer_callback( $query_id, __( 'دیدگاه یافت نشد.', 'resanyar' ) );
			return;
		}

		if ( 'reply' === $action ) {
			$this->bot->set_state(
				$platform,
				$chat_id,
				$user_id,
				array(
					'flow'       => 'comment_reply',
					'comment_id' => (int) $comment->comment_ID,
				)
			);
			$api->answer_callback( $query_id );
			$api->send_message(
				$chat_id,
				esc_html__( 'متن پاسخ را بفرستید. برای لغو /cancel را ارسال کنید.', 'resanyar' ),
				array(
					array(
						array(
							'text'          => __( 'انصراف', 'resanyar' ),
							'callback_data' => 'rsncm:cancel:0',
						),
					),
				)
			);
			return;
		}

		$result  = false;
		$message = '';

		switch ( $action ) {
			case 'approve':
				$result  = wp_set_comment_status( $id, 'approve' );
				$message = __( 'دیدگاه تأیید شد.', 'resanyar' );
				break;

			case 'hold':
				$result  = wp_set_comment_status( $id, 'hold' );
				$message = __( 'دیدگاه به حالت در انتظار بررسی برگشت.', 'resanyar' );
				break;

			case 'spam':
				$result  = wp_spam_comment( $id );
				$message = __( 'دیدگاه به‌عنوان اسپم علامت خورد.', 'resanyar' );
				break;

			case 'trash':
				$result  = wp_trash_comment( $id );
				$message = __( 'دیدگاه به زباله‌دان منتقل شد.', 'resanyar' );
				break;

			default:
				$api->answer_callback( $query_id );
				return;
		}

		if ( ! $result ) {
			$api->answer_callback( $query_id, __( 'انجام این عملیات ممکن نشد.', 'resanyar' ) );
			return;
		}

		$api->answer_callback( $query_id, $message );
		$api->edit_message(
			$chat_id,
			$message_id,
			'<b>' . esc_html( $message ) . '</b>' . "\n" . sprintf(
				/* translators: %d: comment ID. */
				esc_html__( 'شناسهٔ دیدگاه: %d', 'resanyar' ),
				$id
			),
			array()
		);
	}

	/**
	 * Handle the reply text while in the comment reply flow.
	 *
	 * @param Resanyar_Bot_Api $api      Bot API.
	 * @param string           $platform Platform key.
	 * @param int              $chat_id  Chat ID.
	 * @param int              $user_id  User ID.
	 * @param string           $text     Reply text.
	 * @param array            $state    Conversation state.
	 * @return void
	 */
	public function handle_reply_text( Resanyar_Bot_Api $api, $platform, $chat_id, $user_id, $text, array $state ) {
		$comment_id = isset( $state['comment_id'] ) ? absint( $state['comment_id'] ) : 0;
		$parent     = $comment_id ? get_comment( $comment_id ) : null;

		if ( ! $parent instanceof WP_Comment ) {
			$this->bot->clear_state( $platform, $chat_id, $user_id );
			$api->send_message( $chat_id, esc_html__( 'دیدگاه مورد نظر یافت نشد.', 'resanyar' ) );
			return;
		}

		$content = sanitize_textarea_field( wp_unslash( (string) $text ) );
		if ( '' === trim( $content ) ) {
			$api->send_message( $chat_id, esc_html__( 'متن پاسخ خالی است.', 'resanyar' ) );
			return;
		}
		if ( mb_strlen( $content ) > 5000 ) {
			$content = mb_substr( $content, 0, 5000 );
		}

		$admin_id = $this->bot->admin_user_id();
		if ( ! $admin_id ) {
			$api->send_message( $chat_id, esc_html__( 'نویسندهٔ معتبری برای پاسخ یافت نشد.', 'resanyar' ) );
			return;
		}

		$user = get_userdata( $admin_id );
		if ( ! $user ) {
			$api->send_message( $chat_id, esc_html__( 'نویسندهٔ معتبری برای پاسخ یافت نشد.', 'resanyar' ) );
			return;
		}

		// Do not announce the bot's own reply back to the chat.
		$previous_suppress = self::$suppress;
		self::$suppress    = true;
		try {
			$reply_id = wp_insert_comment(
				array(
					'comment_post_ID'      => (int) $parent->comment_post_ID,
					'comment_parent'       => (int) $parent->comment_ID,
					'comment_content'      => $content,
					'comment_author'       => $user->display_name,
					'comment_author_email' => $user->user_email,
					'comment_author_url'   => '',
					'user_id'              => (int) $admin_id,
					'comment_approved'     => 1,
					'comment_type'         => 'comment',
				)
			);
		} finally {
			self::$suppress = $previous_suppress;
		}

		if ( ! $reply_id ) {
			$api->send_message( $chat_id, esc_html__( 'ثبت پاسخ ناموفق بود.', 'resanyar' ) );
			return;
		}

		update_comment_meta( $reply_id, self::BOT_META, 1 );
		update_comment_meta( $reply_id, self::NOTIFIED_META, time() );
		$this->bot->clear_state( $platform, $chat_id, $user_id );

		$api->send_message(
			$chat_id,
			sprintf(
				/* translators: %d: reply comment ID. */
				esc_html__( 'پاسخ ثبت شد (شناسه: %d).', 'resanyar' ),
				(int) $reply_id
			)
		);
	}
}
