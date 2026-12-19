<?php
/**
 * Admin menu, pages and form handlers.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin controller.
 */
class Resanyar_Admin {

	const CAPABILITY = 'manage_options';

	/**
	 * Pages: slug => [title, view, capability].
	 *
	 * @return array
	 */
	public static function pages() {
		return array(
			'resanyar'           => array(
				'title' => __( 'پیشخوان', 'resanyar' ),
				'view'  => 'dashboard',
			),
			'resanyar-platforms' => array(
				'title' => __( 'پلتفرم‌ها', 'resanyar' ),
				'view'  => 'platforms',
			),
			'resanyar-template'  => array(
				'title' => __( 'قالب پیام', 'resanyar' ),
				'view'  => 'template',
			),
			'resanyar-general'   => array(
				'title' => __( 'تنظیمات عمومی', 'resanyar' ),
				'view'  => 'general',
			),
			'resanyar-test'      => array(
				'title' => __( 'تست ارسال', 'resanyar' ),
				'view'  => 'test',
			),
			'resanyar-stats'     => array(
				'title' => __( 'آمار ارسال', 'resanyar' ),
				'view'  => 'stats',
			),
			'resanyar-logs'      => array(
				'title' => __( 'گزارش‌ها', 'resanyar' ),
				'view'  => 'logs',
			),
		);
	}

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_resanyar_save_general', array( $this, 'save_general' ) );
		add_action( 'admin_post_resanyar_save_platforms', array( $this, 'save_platforms' ) );
		add_action( 'admin_post_resanyar_save_template', array( $this, 'save_template' ) );
		add_action( 'admin_post_resanyar_clear_logs', array( $this, 'clear_logs' ) );
		add_action( 'admin_post_resanyar_clear_stats', array( $this, 'clear_stats' ) );
		add_filter( 'plugin_action_links_' . RESANYAR_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * URL of one of the plugin admin pages.
	 *
	 * @param string $slug Page slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function page_url( $slug, array $args = array() ) {
		$args = array_merge( array( 'page' => $slug ), $args );
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Register menu and submenus.
	 *
	 * @return void
	 */
	public function menu() {
		$pages = self::pages();
		$first = 'resanyar';

		add_menu_page(
			__( 'رسانیار', 'resanyar' ),
			__( 'رسانیار', 'resanyar' ),
			self::CAPABILITY,
			$first,
			array( $this, 'render_page' ),
			'dashicons-megaphone',
			58
		);

		foreach ( $pages as $slug => $page ) {
			add_submenu_page(
				$first,
				$page['title'] . ' — ' . __( 'رسانیار', 'resanyar' ),
				$page['title'],
				self::CAPABILITY,
				$slug,
				array( $this, 'render_page' )
			);
		}
	}

	/**
	 * Enqueue admin assets on plugin pages and post editors.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function assets( $hook ) {
		$is_plugin_page = false !== strpos( (string) $hook, 'resanyar' );
		$screen         = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_editor      = $screen && 'post' === $screen->base && in_array( $screen->post_type, Resanyar_Settings::post_types(), true );

		if ( ! $is_plugin_page && ! $is_editor ) {
			return;
		}

		wp_enqueue_style(
			'resanyar-admin',
			RESANYAR_URL . 'admin/css/admin.css',
			array(),
			RESANYAR_VERSION
		);

		wp_enqueue_script(
			'resanyar-admin',
			RESANYAR_URL . 'admin/js/admin.js',
			array(),
			RESANYAR_VERSION,
			true
		);

		$site_types = array();
		foreach ( Resanyar_Template::site_types() as $type => $info ) {
			$site_types[ $type ] = array(
				'label'   => $info['label'],
				'default' => $info['default'],
			);
		}

		wp_localize_script(
			'resanyar-admin',
			'ResanyarData',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( Resanyar_Ajax::NONCE ),
				'postId'    => $is_editor && ! empty( $_GET['post'] ) ? absint( $_GET['post'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'siteType'        => Resanyar_Settings::site_type(),
				'siteTypes'       => $site_types,
				'i18n'            => array(
					'sending'         => __( 'در حال ارسال…', 'resanyar' ),
					'send'            => __( 'ارسال', 'resanyar' ),
					'sendAll'         => __( 'ارسال به همهٔ کانال‌ها', 'resanyar' ),
					'working'         => __( 'در حال انجام…', 'resanyar' ),
					'networkError'    => __( 'ارتباط با سرور برقرار نشد؛ دوباره تلاش کنید.', 'resanyar' ),
					'selectPost'      => __( 'برای پیش‌نمایش، یک مطلب جست‌وجو و انتخاب کنید.', 'resanyar' ),
					'noResults'       => __( 'مطلبی یافت نشد.', 'resanyar' ),
					'confirmClear'    => __( 'این مورد برای همیشه حذف می‌شود. ادامه می‌دهید؟', 'resanyar' ),
					'copied'          => __( 'کپی شد', 'resanyar' ),
					'defaultTemplate' => __( 'قالب پیش‌فرض', 'resanyar' ),
					'customTemplate'  => __( 'قالب سفارشی', 'resanyar' ),
					'testing'         => __( 'در حال تست…', 'resanyar' ),
					'connectionOk'    => __( 'اتصال برقرار است.', 'resanyar' ),
					'connectionFail'  => __( 'اتصال برقرار نشد.', 'resanyar' ),
					'lookupEmpty'     => __( 'شناسهٔ عددی مطلب را وارد کنید.', 'resanyar' ),
					'lookupLoading'   => __( 'در حال آوردن مطلب…', 'resanyar' ),
					'lookupFound'     => __( 'مطلب انتخاب شد:', 'resanyar' ),
				),
			)
		);
	}

	/**
	 * Render the current plugin page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'دسترسی شما به این صفحه مجاز نیست.', 'resanyar' ) );
		}

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'resanyar'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pages = self::pages();

		if ( ! isset( $pages[ $page ] ) ) {
			$page = 'resanyar';
		}

		$view    = $pages[ $page ]['view'];
		$view    = preg_replace( '/[^a-z0-9_\-]/', '', $view );
		$file    = RESANYAR_DIR . 'admin/views/' . $view . '.php';
		$message = isset( $_GET['resanyar_notice'] ) ? sanitize_key( wp_unslash( $_GET['resanyar_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! file_exists( $file ) ) {
			return;
		}

		$settings = Resanyar_Settings::all();
		$manager  = Resanyar_Plugin::instance()->manager;
		$senders  = $manager->all();

		echo '<div class="wrap rsn-wrap" dir="rtl">';
		$this->render_header( $page, $pages );

		if ( 'saved' === $message ) {
			echo '<div class="notice notice-success is-dismissible rsn-notice"><p>' . esc_html__( 'تنظیمات با موفقیت ذخیره شد.', 'resanyar' ) . '</p></div>';
		} elseif ( 'cleared' === $message ) {
			echo '<div class="notice notice-success is-dismissible rsn-notice"><p>' . esc_html__( 'با موفقیت پاک شد.', 'resanyar' ) . '</p></div>';
		} elseif ( 'invalid' === $message ) {
			echo '<div class="notice notice-error is-dismissible rsn-notice"><p>' . esc_html__( 'درخواست نامعتبر بود.', 'resanyar' ) . '</p></div>';
		}

		include $file;

		echo '</div>';
	}

	/**
	 * Render the top navigation header.
	 *
	 * @param string $current Current page slug.
	 * @param array  $pages   All pages.
	 * @return void
	 */
	protected function render_header( $current, array $pages ) {
		?>
		<header class="rsn-header">
			<div class="rsn-header__brand">
				<span class="rsn-header__mark" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12l16-7-5 16-3.5-6.5L4 12z"/></svg>
				</span>
				<div>
					<h1 class="rsn-header__title"><?php esc_html_e( 'رسانیار', 'resanyar' ); ?></h1>
					<p class="rsn-header__sub"><?php esc_html_e( 'ارسال خودکار مطالب به پیام‌رسان‌ها', 'resanyar' ); ?></p>
				</div>
			</div>
			<nav class="rsn-nav" aria-label="<?php esc_attr_e( 'منوی رسانیار', 'resanyar' ); ?>">
				<?php foreach ( $pages as $slug => $page ) : ?>
					<a
						class="rsn-nav__item<?php echo $slug === $current ? ' is-active' : ''; ?>"
						href="<?php echo esc_url( self::page_url( $slug ) ); ?>"
						<?php echo $slug === $current ? 'aria-current="page"' : ''; ?>
					>
						<?php echo esc_html( $page['title'] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
			<span class="rsn-header__version"><?php echo esc_html( RESANYAR_VERSION ); ?></span>
		</header>
		<?php
	}

	/**
	 * Redirect after a form action.
	 *
	 * @param string $page   Page slug.
	 * @param string $notice Notice key.
	 * @return void
	 */
	protected function redirect( $page, $notice ) {
		wp_safe_redirect( self::page_url( $page, array( 'resanyar_notice' => $notice ) ) );
		exit;
	}

	/**
	 * Validate a submitted admin-post request.
	 *
	 * @param string $action Nonce action.
	 * @param string $field  Nonce field.
	 * @return void
	 */
	protected function guard( $action, $field ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'دسترسی شما به این عملیات مجاز نیست.', 'resanyar' ), 403 );
		}

		$nonce = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			$this->redirect( 'resanyar', 'invalid' );
		}
	}

	/**
	 * Save general settings.
	 *
	 * @return void
	 */
	public function save_general() {
		$this->guard( 'resanyar_save_general', 'resanyar_nonce' );

		$input = isset( $_POST['resanyar'] ) && is_array( $_POST['resanyar'] ) ? wp_unslash( $_POST['resanyar'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in Resanyar_Settings::sanitize_general().
		Resanyar_Settings::update_section( 'general', Resanyar_Settings::sanitize_general( $input ) );

		$this->redirect( 'resanyar-general', 'saved' );
	}

	/**
	 * Save platform settings.
	 *
	 * @return void
	 */
	public function save_platforms() {
		$this->guard( 'resanyar_save_platforms', 'resanyar_nonce' );

		$input = isset( $_POST['resanyar'] ) && is_array( $_POST['resanyar'] ) ? wp_unslash( $_POST['resanyar'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in Resanyar_Settings::sanitize_platforms().
		Resanyar_Settings::update_section( 'platforms', Resanyar_Settings::sanitize_platforms( $input ) );

		$this->redirect( 'resanyar-platforms', 'saved' );
	}

	/**
	 * Save template and field mapping.
	 *
	 * @return void
	 */
	public function save_template() {
		$this->guard( 'resanyar_save_template', 'resanyar_nonce' );

		$input = isset( $_POST['resanyar'] ) && is_array( $_POST['resanyar'] ) ? wp_unslash( $_POST['resanyar'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in Resanyar_Settings::sanitize_template().
		$clean = Resanyar_Settings::sanitize_template( $input );

		$all              = Resanyar_Settings::all();
		$all['site_type'] = $clean['site_type'];
		$all['templates'] = $clean['templates'];
		$all['emoji']     = $clean['emoji'];
		$all['fields']    = $clean['fields'];
		unset( $all['template'] );
		update_option( Resanyar_Settings::OPTION, $all );
		Resanyar_Settings::flush_cache();

		$this->redirect( 'resanyar-template', 'saved' );
	}

	/**
	 * Clear debug log entries.
	 *
	 * @return void
	 */
	public function clear_logs() {
		$this->guard( 'resanyar_clear_logs', 'resanyar_nonce' );
		Resanyar_Logger::clear();
		$this->redirect( 'resanyar-logs', 'cleared' );
	}

	/**
	 * Clear statistics rows.
	 *
	 * @return void
	 */
	public function clear_stats() {
		$this->guard( 'resanyar_clear_stats', 'resanyar_nonce' );
		Resanyar_Stats::delete_all();
		$this->redirect( 'resanyar-stats', 'cleared' );
	}

	/**
	 * Add a settings shortcut in the plugins list.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$custom = array(
			'<a href="' . esc_url( self::page_url( 'resanyar' ) ) . '">' . esc_html__( 'پیشخوان', 'resanyar' ) . '</a>',
			'<a href="' . esc_url( self::page_url( 'resanyar-platforms' ) ) . '">' . esc_html__( 'تنظیمات', 'resanyar' ) . '</a>',
		);

		return array_merge( $custom, (array) $links );
	}
}
