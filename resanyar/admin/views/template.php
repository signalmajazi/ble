<?php
/**
 * Template and field mapping view.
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

$template = isset( $settings['template'] ) ? $settings['template'] : '';
$fields   = isset( $settings['fields'] ) ? $settings['fields'] : array();

$field_sources = array(
	'title'       => array(
		'post_title' => __( 'عنوان مطلب', 'resanyar' ),
		'meta'       => __( 'فیلد دلخواه / ACF', 'resanyar' ),
	),
	'description' => array(
		'post_excerpt' => __( 'خلاصه (چکیده)', 'resanyar' ),
		'post_content' => __( 'متن کامل مطلب', 'resanyar' ),
		'meta'         => __( 'فیلد دلخواه / ACF', 'resanyar' ),
	),
	'image'       => array(
		'featured' => __( 'تصویر شاخص', 'resanyar' ),
		'meta'     => __( 'فیلد دلخواه / ACF', 'resanyar' ),
		'none'     => __( 'بدون تصویر', 'resanyar' ),
	),
);

$field_labels = array(
	'title'       => __( 'عنوان', 'resanyar' ),
	'description' => __( 'توضیحات', 'resanyar' ),
	'image'       => __( 'تصویر', 'resanyar' ),
);
?>
<div class="rsn-page">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rsn-form" id="rsn-template-form">
		<input type="hidden" name="action" value="resanyar_save_template" />
		<?php wp_nonce_field( 'resanyar_save_template', 'resanyar_nonce' ); ?>

		<div class="rsn-page__head">
			<div>
				<h2 class="rsn-page__title"><?php esc_html_e( 'قالب پیام و فیلدها', 'resanyar' ); ?></h2>
				<p class="rsn-page__lead"><?php esc_html_e( 'مشخص کنید عنوان، توضیحات و تصویر هر مطلب از کجا خوانده شود و پیام نهایی با چه قالبی ساخته شود. این تنظیمات برای همهٔ انواع محتوا (خبر، فیلم، وبلاگ و…) کار می‌کند.', 'resanyar' ); ?></p>
			</div>
			<button type="submit" class="rsn-btn rsn-btn--primary"><?php esc_html_e( 'ذخیرهٔ تغییرات', 'resanyar' ); ?></button>
		</div>

		<div class="rsn-grid rsn-grid--template">
			<div class="rsn-stack">
				<section class="rsn-card">
					<header class="rsn-card__head">
						<h3><?php esc_html_e( 'فیلدهای مطلب', 'resanyar' ); ?></h3>
					</header>
					<p class="rsn-help"><?php esc_html_e( 'برای هر بخش پیام، منبع داده را انتخاب کنید. اگر «فیلد دلخواه» را انتخاب کردید، کلید متافیلد را وارد کنید (مثلاً year یا movie_poster). فیلدهای ACF نیز پشتیبانی می‌شوند.', 'resanyar' ); ?></p>

					<div class="rsn-mapping">
						<?php foreach ( $field_sources as $field_key => $sources ) : ?>
							<?php
							$row    = isset( $fields[ $field_key ] ) ? $fields[ $field_key ] : array(
								'source'   => array_key_first( $sources ),
								'meta_key' => '',
							);
							$source = isset( $row['source'] ) ? $row['source'] : '';
							$meta   = isset( $row['meta_key'] ) ? $row['meta_key'] : '';
							?>
							<div class="rsn-mapping__row" data-field="<?php echo esc_attr( $field_key ); ?>">
								<div class="rsn-field">
									<label for="rsn-field-<?php echo esc_attr( $field_key ); ?>"><?php echo esc_html( $field_labels[ $field_key ] ); ?></label>
									<select id="rsn-field-<?php echo esc_attr( $field_key ); ?>" name="resanyar[fields][<?php echo esc_attr( $field_key ); ?>][source]" data-source-select="<?php echo esc_attr( $field_key ); ?>">
										<?php foreach ( $sources as $value => $label ) : ?>
											<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $source, $value ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div class="rsn-field rsn-mapping__meta" data-meta-row="<?php echo esc_attr( $field_key ); ?>">
									<label for="rsn-field-<?php echo esc_attr( $field_key ); ?>-meta"><?php esc_html_e( 'کلید متافیلد', 'resanyar' ); ?></label>
									<input
										type="text"
										id="rsn-field-<?php echo esc_attr( $field_key ); ?>-meta"
										name="resanyar[fields][<?php echo esc_attr( $field_key ); ?>][meta_key]"
										value="<?php echo esc_attr( $meta ); ?>"
										dir="ltr"
										spellcheck="false"
										placeholder="custom_key"
									/>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</section>

				<section class="rsn-card">
					<header class="rsn-card__head">
						<h3><?php esc_html_e( 'متن قالب', 'resanyar' ); ?></h3>
					</header>

					<div class="rsn-placeholders">
						<span class="rsn-placeholders__label"><?php esc_html_e( 'برای درج، روی جای‌نگهدار کلیک کنید:', 'resanyar' ); ?></span>
						<?php foreach ( Resanyar_Template::placeholders() as $token => $description ) : ?>
							<button
								type="button"
								class="rsn-chip"
								data-insert-placeholder="<?php echo esc_attr( $token ); ?>"
								title="<?php echo esc_attr( $description ); ?>"
							><?php echo esc_html( $token ); ?></button>
						<?php endforeach; ?>
					</div>

					<textarea
						class="rsn-template-editor"
						name="resanyar[template]"
						id="rsn-template"
						rows="12"
						spellcheck="false"
						dir="auto"
					><?php echo esc_textarea( $template ); ?></textarea>
					<p class="rsn-help"><?php esc_html_e( 'پیام‌ها به‌صورت متن ساده ارسال می‌شوند؛ نیازی به کدهای چیدمان نیست. طول هر پیام به‌صورت خودکار با محدودیت هر پیام‌رسان هماهنگ می‌شود.', 'resanyar' ); ?></p>
				</section>
			</div>

			<div class="rsn-stack">
				<section class="rsn-card rsn-preview">
					<header class="rsn-card__head">
						<h3><?php esc_html_e( 'پیش‌نمایش پیام', 'resanyar' ); ?></h3>
						<span class="rsn-preview__length" id="rsn-preview-length"></span>
					</header>

					<div class="rsn-preview__search">
						<label for="rsn-preview-search"><?php esc_html_e( 'مطلب نمونه', 'resanyar' ); ?></label>
						<div class="rsn-search">
							<input
								type="search"
								id="rsn-preview-search"
								placeholder="<?php esc_attr_e( 'عنوان مطلب را جست‌وجو کنید…', 'resanyar' ); ?>"
								autocomplete="off"
								data-preview-search
							/>
							<ul class="rsn-search__results" data-preview-results hidden></ul>
						</div>
						<input type="hidden" id="rsn-preview-post" value="" data-preview-post />
					</div>

					<div class="rsn-preview__stage">
						<div class="rsn-preview__image" data-preview-image hidden></div>
						<div class="rsn-preview__bubble" data-preview-caption>
							<span class="rsn-preview__empty"><?php esc_html_e( 'یکی از مطالب سایت را انتخاب کنید تا پیام نهایی همان‌طور که ارسال می‌شود نمایش داده شود.', 'resanyar' ); ?></span>
						</div>
					</div>

					<div class="rsn-preview__actions">
						<button type="button" class="rsn-btn rsn-btn--ghost" data-preview-run>
							<?php esc_html_e( 'به‌روزرسانی پیش‌نمایش', 'resanyar' ); ?>
						</button>
					</div>
				</section>

				<section class="rsn-card">
					<header class="rsn-card__head">
						<h3><?php esc_html_e( 'راهنمای جای‌نگهدارها', 'resanyar' ); ?></h3>
					</header>
					<ul class="rsn-placeholder-guide">
						<?php foreach ( Resanyar_Template::placeholders() as $token => $description ) : ?>
							<li>
								<code><?php echo esc_html( $token ); ?></code>
								<span><?php echo esc_html( $description ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			</div>
		</div>

		<div class="rsn-form__footer">
			<button type="submit" class="rsn-btn rsn-btn--primary"><?php esc_html_e( 'ذخیرهٔ تغییرات', 'resanyar' ); ?></button>
		</div>
	</form>
</div>
