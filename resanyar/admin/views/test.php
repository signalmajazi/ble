<?php
/**
 * Test send view.
 *
 * @package Resanyar
 *
 * @var array                               $settings Plugin settings.
 * @var Resanyar_Manager                    $manager  Sender manager.
 * @var array<string, Resanyar_Sender_Base> $senders  Registered senders.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$recent = Resanyar_Stats::recent( 1 );
?>
<div class="rsn-page">
	<div class="rsn-page__head">
		<div>
			<h2 class="rsn-page__title"><?php esc_html_e( 'تست ارسال', 'resanyar' ); ?></h2>
			<p class="rsn-page__lead"><?php esc_html_e( 'یک مطلب نمونه را انتخاب کنید و پیام ساخته‌شده را به پلتفرم‌های دلخواه بفرستید تا از صحت اتصال و قالب مطمئن شوید. این ارسال‌ها در آمار ثبت می‌شوند.', 'resanyar' ); ?></p>
		</div>
	</div>

	<div class="rsn-grid rsn-grid--two">
		<section class="rsn-card">
			<header class="rsn-card__head">
				<h3><?php esc_html_e( '۱. انتخاب مطلب', 'resanyar' ); ?></h3>
			</header>

			<div class="rsn-field">
				<label for="rsn-test-search"><?php esc_html_e( 'جست‌وجوی مطلب', 'resanyar' ); ?></label>
				<div class="rsn-search">
					<input
						type="search"
						id="rsn-test-search"
						placeholder="<?php esc_attr_e( 'عنوان مطلب را بنویسید…', 'resanyar' ); ?>"
						autocomplete="off"
						data-test-search
					/>
					<ul class="rsn-search__results" data-test-results hidden></ul>
				</div>
				<input type="hidden" id="rsn-test-post" value="" data-test-post />
				<p class="rsn-selected-post" data-test-selected-post hidden></p>
			</div>
		</section>

		<section class="rsn-card">
			<header class="rsn-card__head">
				<h3><?php esc_html_e( '۲. انتخاب پلتفرم‌ها', 'resanyar' ); ?></h3>
			</header>

			<div class="rsn-check-grid rsn-check-grid--compact">
				<?php foreach ( $senders as $key => $sender ) : ?>
					<label class="rsn-check rsn-check--card">
						<input type="checkbox" class="rsn-test-platform" value="<?php echo esc_attr( $key ); ?>" <?php checked( $sender->is_enabled() ); ?> />
						<span>
							<span class="rsn-logo rsn-logo--<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $sender->get_monogram() ); ?></span>
							<strong><?php echo esc_html( $sender->get_name() ); ?></strong>
							<small>
								<?php
								if ( $sender->is_configured() ) {
									esc_html_e( 'آماده', 'resanyar' );
								} else {
									esc_html_e( 'توکن یا شناسه وارد نشده', 'resanyar' );
								}
								?>
							</small>
						</span>
					</label>
				<?php endforeach; ?>
			</div>

			<div class="rsn-test__actions">
				<button type="button" class="rsn-btn rsn-btn--primary" data-test-send>
					<?php esc_html_e( 'ارسال پیام آزمایشی', 'resanyar' ); ?>
				</button>
				<span class="rsn-spinner" data-test-spinner hidden></span>
			</div>
		</section>
	</div>

	<section class="rsn-card" data-test-results-card hidden>
		<header class="rsn-card__head">
			<h3><?php esc_html_e( 'نتیجهٔ ارسال', 'resanyar' ); ?></h3>
		</header>
		<div class="rsn-test-results" data-test-output></div>
	</section>

	<?php if ( ! empty( $recent ) ) : ?>
		<?php $last = $recent[0]; ?>
		<p class="rsn-help">
			<?php
			printf(
				/* translators: 1: post title, 2: platform name, 3: relative time. */
				esc_html__( 'آخرین تلاش ثبت‌شده: «%1$s» برای %2$s، %3$s.', 'resanyar' ),
				esc_html( get_the_title( (int) $last['post_id'] ) ? get_the_title( (int) $last['post_id'] ) : __( 'مطلب حذف‌شده', 'resanyar' ) ),
				esc_html( isset( $senders[ $last['platform'] ] ) ? $senders[ $last['platform'] ]->get_name() : $last['platform'] ),
				esc_html( resanyar_time_ago( strtotime( $last['created_at'] ) ) )
			);
			?>
		</p>
	<?php endif; ?>
</div>
