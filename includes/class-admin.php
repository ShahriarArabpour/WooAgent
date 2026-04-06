<?php
/**
 * Admin pages and settings.
 *
 * @package WooProductDraftCopilot
 */

namespace Shahriar\WooAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin {
	/**
	 * Plugin runtime.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Registered page hooks.
	 *
	 * @var array<int,string>
	 */
	protected $page_hooks = array();

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin runtime.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;

		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'render_admin_notices' ) );
	}

	/**
	 * Register plugin admin menus.
	 *
	 * @return void
	 */
	public function register_menus() {
		if ( ! $this->plugin->is_woocommerce_active() ) {
			return;
		}

		$capability = $this->plugin->get_admin_capability();

		$this->page_hooks[] = add_submenu_page(
			'woocommerce',
			__( 'Draft Copilot', 'woo-agent' ),
			__( 'Draft Copilot', 'woo-agent' ),
			$capability,
			'wpdcp-draft-copilot',
			array( $this, 'render_draft_page' )
		);
		// Settings is rendered as a tab within the Draft Copilot page.
	}

	/**
	 * Register plugin settings.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'wooagent_settings_group',
			Plugin::OPTION_KEY,
			array(
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => Plugin::default_settings(),
			)
		);

		add_settings_section(
			'wooagent_ai_section',
			__( 'AI Provider Settings', 'woo-agent' ),
			array( $this, 'render_ai_section_intro' ),
			'wpdcp-draft-copilot'
		);

		add_settings_field(
			'provider',
			__( 'Provider', 'woo-agent' ),
			array( $this, 'render_provider_field' ),
			'wpdcp-draft-copilot',
			'wooagent_ai_section'
		);

		add_settings_field(
			'api_key',
			__( 'OpenRouter API Key', 'woo-agent' ),
			array( $this, 'render_api_key_field' ),
			'wpdcp-draft-copilot',
			'wooagent_ai_section'
		);

		add_settings_field(
			'model',
			__( 'OpenRouter Model', 'woo-agent' ),
			array( $this, 'render_model_field' ),
			'wpdcp-draft-copilot',
			'wooagent_ai_section'
		);

		add_settings_field(
			'request_timeout',
			__( 'Request Timeout', 'woo-agent' ),
			array( $this, 'render_timeout_field' ),
			'wpdcp-draft-copilot',
			'wooagent_ai_section'
		);
	}

	/**
	 * Sanitize settings input.
	 *
	 * @param array<string,mixed> $input Raw settings input.
	 * @return array<string,mixed>
	 */
	public function sanitize_settings( $input ) {
		$current = $this->plugin->get_settings();
		$output  = Plugin::default_settings();

		if ( isset( $input['provider'] ) ) {
			$output['provider'] = 'openrouter';
		}

		if ( isset( $input['api_key'] ) ) {
			$output['api_key'] = sanitize_text_field( wp_unslash( $input['api_key'] ) );
		} else {
			$output['api_key'] = $current['api_key'];
		}

		if ( isset( $input['model'] ) ) {
			$output['model'] = sanitize_text_field( wp_unslash( $input['model'] ) );
		}

		if ( isset( $input['request_timeout'] ) ) {
			$output['request_timeout'] = min(
				120,
				max(
					15,
					absint( $input['request_timeout'] )
				)
			);
		}

		add_settings_error(
			'wooagent_messages',
			'wooagent_settings_saved',
			__( 'Draft Copilot settings saved.', 'woo-agent' ),
			'updated'
		);

		return $output;
	}

	/**
	 * Render missing WooCommerce notice.
	 *
	 * @return void
	 */
	public function render_admin_notices() {
		if ( $this->plugin->is_woocommerce_active() ) {
			return;
		}

		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'WooAgent AI requires WooCommerce to be installed and active.', 'woo-agent' )
		);
	}

	/**
	 * Enqueue admin assets for plugin pages.
	 *
	 * @param string $hook_suffix Current page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, $this->page_hooks, true ) ) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_style(
			'wpdcp-admin',
			wooagent_URL . 'assets/css/admin.css',
			array(),
			wooagent_VERSION
		);

		wp_enqueue_script(
			'wpdcp-admin',
			wooagent_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			wooagent_VERSION,
			true
		);

		wp_localize_script(
			'wpdcp-admin',
			'wpdcpAdmin',
			array(
				'frameTitle'  => __( 'Select product images', 'woo-agent' ),
				'frameButton' => __( 'Use selected images', 'woo-agent' ),
			)
		);
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	/**
	 * Render the Settings tab content (called from render_draft_page).
	 *
	 * @return void
	 */
	protected function render_settings_tab() {
		?>
		<p class="wpdcp-intro">
			<?php echo esc_html__( 'Configure the OpenRouter connection and model that will power product draft generation.', 'woo-agent' ); ?>
		</p>

		<?php settings_errors( 'wooagent_messages' ); ?>

		<form method="post" action="options.php" class="wpdcp-settings-form">
			<?php
			settings_fields( 'wooagent_settings_group' );
			do_settings_sections( 'wpdcp-draft-copilot' );
			submit_button( __( 'Save Settings', 'woo-agent' ) );
			?>
		</form>
		<?php
	}

	/**
	 * Render draft page.
	 *
	 * @return void
	 */
	public function render_draft_page() {
		if ( ! current_user_can( $this->plugin->get_admin_capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'woo-agent' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'generate';

		$generate_url = admin_url( 'admin.php?page=wpdcp-draft-copilot' );
		$settings_url = admin_url( 'admin.php?page=wpdcp-draft-copilot&tab=settings' );
		?>
		<div class="wrap wpdcp-wrap">
			<h1><?php echo esc_html__( 'Draft Copilot', 'woo-agent' ); ?></h1>

			<nav class="nav-tab-wrapper woo-nav-tab-wrapper">
				<a href="<?php echo esc_url( $generate_url ); ?>" class="nav-tab <?php echo 'generate' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php echo esc_html__( 'Generate Draft', 'woo-agent' ); ?>
				</a>
				<a href="<?php echo esc_url( $settings_url ); ?>" class="nav-tab <?php echo 'settings' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php echo esc_html__( 'Settings', 'woo-agent' ); ?>
				</a>
			</nav>

			<?php if ( 'settings' === $active_tab ) : ?>
				<?php $this->render_settings_tab(); ?>
			<?php else : ?>
				<?php
				$settings          = $this->plugin->get_settings();
				$session           = $this->get_draft_session_from_request();
				$generated_preview = $this->handle_generation_request( $session, $settings );
				$this->handle_create_draft_request( $session, $generated_preview );
				$has_key           = ! empty( $settings['api_key'] );
				$has_model         = ! empty( $settings['model'] );
				?>
				<p class="wpdcp-intro">
					<?php echo esc_html__( 'Prepare a product draft session from images and merchant context, then send it to OpenRouter for a structured AI preview.', 'woo-agent' ); ?>
				</p>

				<?php settings_errors( 'wooagent_messages' ); ?>
				<?php $this->render_created_notice(); ?>

			<?php if ( ! $has_key ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<?php echo esc_html__( 'No AI API key is configured yet. You can still prepare a draft session, but generation will stay unavailable until the provider settings are saved.', 'woo-agent' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( ! $has_model ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<?php echo esc_html__( 'No OpenRouter model is configured yet. Add a model slug in Settings before generating a draft preview.', 'woo-agent' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<div class="wpdcp-grid">
				<div class="wpdcp-card">
					<h2><?php echo esc_html__( 'Draft Session Input', 'woo-agent' ); ?></h2>
					<form method="post" action="" class="wpdcp-generate-form">
						<?php wp_nonce_field( 'wooagent_generate_preview', 'wooagent_generate_preview_nonce' ); ?>
						<input type="hidden" name="wooagent_action" value="generate_preview" />

						<table class="form-table" role="presentation">
							<tbody>
								<tr>
									<th scope="row">
										<label for="wpdcp-image-ids"><?php echo esc_html__( 'Product Images', 'woo-agent' ); ?></label>
									</th>
									<td>
										<input type="hidden" id="wpdcp-image-ids" name="wooagent_image_ids" value="<?php echo esc_attr( implode( ',', $session['image_ids'] ) ); ?>" />
										<button type="button" class="button button-secondary js-wpdcp-select-images">
											<?php echo esc_html__( 'Select Images', 'woo-agent' ); ?>
										</button>
										<button type="button" class="button-link-delete js-wpdcp-clear-images<?php echo empty( $session['image_ids'] ) ? ' is-hidden' : ''; ?>">
											<?php echo esc_html__( 'Clear Selection', 'woo-agent' ); ?>
										</button>
										<p class="description">
											<?php echo esc_html__( 'Choose one or more product images from the media library.', 'woo-agent' ); ?>
										</p>
										<div class="wpdcp-image-preview js-wpdcp-image-preview">
											<?php $this->render_selected_images( $session['image_ids'] ); ?>
										</div>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="wpdcp-category-hint"><?php echo esc_html__( 'Category Hint', 'woo-agent' ); ?></label>
									</th>
									<td>
										<input type="text" class="regular-text" id="wpdcp-category-hint" name="wooagent_category_hint" value="<?php echo esc_attr( $session['category_hint'] ); ?>" />
										<p class="description">
											<?php echo esc_html__( 'Optional. Example: Home decor, vintage lighting, or handmade jewelry.', 'woo-agent' ); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="wpdcp-brand"><?php echo esc_html__( 'Brand Hint', 'woo-agent' ); ?></label>
									</th>
									<td>
										<input type="text" class="regular-text" id="wpdcp-brand" name="wooagent_brand" value="<?php echo esc_attr( $session['brand'] ); ?>" />
										<p class="description">
											<?php echo esc_html__( 'Optional. Use this when the draft should reflect a known brand or house label.', 'woo-agent' ); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="wpdcp-merchant-note"><?php echo esc_html__( 'Merchant Note', 'woo-agent' ); ?></label>
									</th>
									<td>
										<textarea class="large-text" rows="6" id="wpdcp-merchant-note" name="wooagent_merchant_note"><?php echo esc_textarea( $session['merchant_note'] ); ?></textarea>
										<p class="description">
											<?php echo esc_html__( 'Optional. Add quick facts or tone guidance for the AI.', 'woo-agent' ); ?>
										</p>
									</td>
								</tr>
							</tbody>
						</table>

						<?php
						$generate_disabled = ! $this->has_generation_config( $settings );
						$button_attrs      = $generate_disabled ? array( 'disabled' => true ) : array();
						submit_button(
							__( 'Generate Draft', 'woo-agent' ),
							'primary',
							'submit',
							true,
							$button_attrs
						);
						?>
						<?php if ( $generate_disabled ) : ?>
							<p class="description">
								<?php echo esc_html__( 'Configure an OpenRouter API key and model in the Settings tab to enable generation.', 'woo-agent' ); ?>
							</p>
						<?php endif; ?>
					</form>
				</div>

				<div class="wpdcp-card">
					<h2><?php echo esc_html__( 'Draft Preview', 'woo-agent' ); ?></h2>
					<?php if ( is_array( $generated_preview ) ) : ?>
						<?php $this->render_review_form( $generated_preview, $session ); ?>
					<?php else : ?>
						<p><?php echo esc_html__( 'Select images, fill in any optional hints, then click Generate Draft. The AI will return a title, descriptions, tags, and more for you to review before saving.', 'woo-agent' ); ?></p>
						<ul class="wpdcp-output-list">
							<li><?php echo esc_html__( 'Product title', 'woo-agent' ); ?></li>
							<li><?php echo esc_html__( 'Short description', 'woo-agent' ); ?></li>
							<li><?php echo esc_html__( 'Long description', 'woo-agent' ); ?></li>
							<li><?php echo esc_html__( 'Tags', 'woo-agent' ); ?></li>
							<li><?php echo esc_html__( 'Category suggestions', 'woo-agent' ); ?></li>
							<li><?php echo esc_html__( 'Image alt text', 'woo-agent' ); ?></li>
						</ul>
					<?php endif; ?>
				</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render AI settings section intro.
	 *
	 * @return void
	 */
	public function render_ai_section_intro() {
		echo '<p>' . esc_html__( 'Version 1 uses OpenRouter as the AI gateway and keeps the configuration intentionally small.', 'woo-agent' ) . '</p>';
	}

	/**
	 * Render provider field.
	 *
	 * @return void
	 */
	public function render_provider_field() {
		$settings = $this->plugin->get_settings();
		?>
		<select name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[provider]" id="wpdcp-provider">
			<option value="openrouter" <?php selected( $settings['provider'], 'openrouter' ); ?>>
				<?php echo esc_html__( 'OpenRouter', 'woo-agent' ); ?>
			</option>
		</select>
		<p class="description">
			<?php echo esc_html__( 'The MVP uses a single OpenRouter connection to keep the first version focused and easy to test.', 'woo-agent' ); ?>
		</p>
		<?php
	}

	/**
	 * Render API key field.
	 *
	 * @return void
	 */
	public function render_api_key_field() {
		$settings = $this->plugin->get_settings();
		?>
		<input
			type="password"
			class="regular-text"
			id="wpdcp-api-key"
			name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[api_key]"
			value="<?php echo esc_attr( $settings['api_key'] ); ?>"
			autocomplete="off"
		/>
		<p class="description">
			<?php echo esc_html__( 'Store the OpenRouter API key that will be used for product draft generation.', 'woo-agent' ); ?>
		</p>
		<?php
	}

	/**
	 * Render model field.
	 *
	 * @return void
	 */
	public function render_model_field() {
		$settings = $this->plugin->get_settings();
		?>
		<input
			type="text"
			class="regular-text"
			id="wpdcp-model"
			name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[model]"
			value="<?php echo esc_attr( $settings['model'] ); ?>"
			placeholder="openai/gpt-4.1-mini"
		/>
		<p class="description">
			<?php echo esc_html__( 'Enter the full OpenRouter model slug, for example openai/gpt-4.1-mini.', 'woo-agent' ); ?>
		</p>
		<?php
	}

	/**
	 * Render timeout field.
	 *
	 * @return void
	 */
	public function render_timeout_field() {
		$settings = $this->plugin->get_settings();
		?>
		<input
			type="number"
			class="small-text"
			id="wpdcp-request-timeout"
			name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[request_timeout]"
			value="<?php echo esc_attr( (string) $settings['request_timeout'] ); ?>"
			min="15"
			max="120"
			step="1"
		/>
		<p class="description">
			<?php echo esc_html__( 'Number of seconds allowed for a provider request.', 'woo-agent' ); ?>
		</p>
		<?php
	}

	/**
	 * Handle a preview generation request.
	 *
	 * @param array<string,mixed> $session  Draft session.
	 * @param array<string,mixed> $settings Plugin settings.
	 * @return array<string,mixed>|null
	 */
	protected function handle_generation_request( array $session, array $settings ) {
		$action = $this->get_current_action();

		if ( 'create_draft' === $action ) {
			return $this->extract_preview_from_post();
		}

		if ( 'generate_preview' !== $action ) {
			return null;
		}

		if ( empty( $session['image_ids'] ) ) {
			add_settings_error(
				'wooagent_messages',
				'wooagent_missing_images',
				__( 'Select at least one image before generating a preview.', 'woo-agent' ),
				'error'
			);
			return null;
		}

		$client  = new OpenRouter_Client( $settings );
		$preview = $client->generate_preview( $session );

		if ( is_wp_error( $preview ) ) {
			add_settings_error(
				'wooagent_messages',
				'wooagent_generation_failed',
				$preview->get_error_message(),
				'error'
			);
			return null;
		}

		add_settings_error(
			'wooagent_messages',
			'wooagent_generation_success',
			__( 'Draft preview generated successfully from OpenRouter.', 'woo-agent' ),
			'updated'
		);

		return $preview;
	}

	/**
	 * Handle WooCommerce draft creation from reviewed preview data.
	 *
	 * @param array<string,mixed>      $session  Draft session input.
	 * @param array<string,mixed>|null $preview  Generated preview.
	 * @return void
	 */
	protected function handle_create_draft_request( array $session, $preview ) {
		if ( 'create_draft' !== $this->get_current_action() ) {
			return;
		}

		if ( ! is_array( $preview ) ) {
			add_settings_error(
				'wooagent_messages',
				'wooagent_missing_preview',
				__( 'No generated preview data was available to create a draft product.', 'woo-agent' ),
				'error'
			);
			return;
		}

		if ( ! $this->plugin->is_woocommerce_active() || ! class_exists( 'WC_Product_Simple' ) ) {
			add_settings_error(
				'wooagent_messages',
				'wooagent_wc_missing',
				__( 'WooCommerce simple product classes are unavailable. Please confirm WooCommerce is active.', 'woo-agent' ),
				'error'
			);
			return;
		}

		if ( empty( $preview['title'] ) ) {
			add_settings_error(
				'wooagent_messages',
				'wooagent_missing_title',
				__( 'The draft title is required before creating a WooCommerce draft.', 'woo-agent' ),
				'error'
			);
			return;
		}

		$product = new \WC_Product_Simple();
		$product->set_name( $preview['title'] );
		$product->set_status( 'draft' );
		$product->set_description( $preview['long_description'] );
		$product->set_short_description( $preview['short_description'] );

		if ( ! empty( $session['image_ids'] ) ) {
			$product->set_image_id( (int) $session['image_ids'][0] );

			if ( count( $session['image_ids'] ) > 1 ) {
				$product->set_gallery_image_ids(
					array_map( 'absint', array_slice( $session['image_ids'], 1 ) )
				);
			}
		}

		$product_id = $product->save();

		if ( ! $product_id ) {
			add_settings_error(
				'wooagent_messages',
				'wooagent_draft_create_failed',
				__( 'The WooCommerce draft could not be created.', 'woo-agent' ),
				'error'
			);
			return;
		}

		if ( ! empty( $preview['tags'] ) ) {
			wp_set_object_terms( $product_id, $preview['tags'], 'product_tag', false );
		}

		$category_term_ids = $this->resolve_existing_category_term_ids( $preview['category_suggestions'] );
		if ( ! empty( $category_term_ids ) ) {
			wp_set_object_terms( $product_id, $category_term_ids, 'product_cat', false );
		}

		update_post_meta( $product_id, '_wooagent_source_image_ids', array_map( 'absint', $session['image_ids'] ) );
		update_post_meta( $product_id, '_wooagent_category_suggestions', $preview['category_suggestions'] );
		update_post_meta( $product_id, '_wooagent_merchant_review_notes', $preview['merchant_review_notes'] );

		if ( ! empty( $_POST['wooagent_apply_alt_texts'] ) ) {
			$this->apply_generated_alt_texts( $session['image_ids'], $preview['image_alt_texts'] );
		}

		$redirect_url = add_query_arg(
			array(
				'page'                 => 'wpdcp-draft-copilot',
				'wooagent_created_product' => $product_id,
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Check if generation settings are complete.
	 *
	 * @param array<string,mixed> $settings Plugin settings.
	 * @return bool
	 */
	protected function has_generation_config( array $settings ) {
		return ! empty( $settings['api_key'] ) && ! empty( $settings['model'] );
	}

	/**
	 * Extract reviewed preview data from POST.
	 *
	 * @return array<string,mixed>|null
	 */
	protected function extract_preview_from_post() {
		if ( empty( $_POST['wooagent_preview'] ) || ! is_array( $_POST['wooagent_preview'] ) ) {
			return null;
		}

		$preview = wp_unslash( $_POST['wooagent_preview'] );

		$merchant_review_notes = array();
		if ( isset( $preview['merchant_review_notes'] ) && is_string( $preview['merchant_review_notes'] ) ) {
			$merchant_review_notes = array_values(
				array_filter(
					array_map(
						'sanitize_text_field',
						preg_split( '/\r\n|\r|\n/', $preview['merchant_review_notes'] )
					)
				)
			);
		}

		$image_alt_texts = array();
		if ( isset( $preview['image_alt_texts'] ) && is_array( $preview['image_alt_texts'] ) ) {
			foreach ( $preview['image_alt_texts'] as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}

				$image_alt_texts[] = array(
					'image_index' => isset( $item['image_index'] ) ? absint( $item['image_index'] ) : 0,
					'alt_text'    => isset( $item['alt_text'] ) ? sanitize_text_field( (string) $item['alt_text'] ) : '',
				);
			}
		}

		return array(
			'title'                 => isset( $preview['title'] ) ? sanitize_text_field( (string) $preview['title'] ) : '',
			'short_description'     => isset( $preview['short_description'] ) ? sanitize_textarea_field( (string) $preview['short_description'] ) : '',
			'long_description'      => isset( $preview['long_description'] ) ? sanitize_textarea_field( (string) $preview['long_description'] ) : '',
			'tags'                  => $this->parse_csv_list( $preview['tags'] ?? '' ),
			'category_suggestions'  => $this->parse_csv_list( $preview['category_suggestions'] ?? '' ),
			'image_alt_texts'       => $image_alt_texts,
			'merchant_review_notes' => $merchant_review_notes,
		);
	}

	/**
	 * Get the current action from the request.
	 *
	 * @return string
	 */
	protected function get_current_action() {
		if ( ! isset( $_POST['wooagent_action'] ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( $_POST['wooagent_action'] ) );
	}

	/**
	 * Render hidden session fields.
	 *
	 * @param array<string,mixed> $session Draft session.
	 * @return void
	 */
	protected function render_hidden_session_fields( array $session ) {
		?>
		<input type="hidden" name="wooagent_image_ids" value="<?php echo esc_attr( implode( ',', $session['image_ids'] ) ); ?>" />
		<input type="hidden" name="wooagent_category_hint" value="<?php echo esc_attr( $session['category_hint'] ); ?>" />
		<input type="hidden" name="wooagent_brand" value="<?php echo esc_attr( $session['brand'] ); ?>" />
		<input type="hidden" name="wooagent_merchant_note" value="<?php echo esc_attr( $session['merchant_note'] ); ?>" />
		<?php
	}

	/**
	 * Render preview fields for final review and draft creation.
	 *
	 * @param array<string,mixed> $preview Generated preview.
	 * @param array<string,mixed> $session Draft session input.
	 * @return void
	 */
	protected function render_review_form( array $preview, array $session ) {
		?>
		<form method="post" action="" class="wpdcp-review-form">
			<?php wp_nonce_field( 'wooagent_create_draft', 'wooagent_create_draft_nonce' ); ?>
			<input type="hidden" name="wooagent_action" value="create_draft" />
			<?php $this->render_hidden_session_fields( $session ); ?>

			<div class="wpdcp-preview-block">
				<h3><?php echo esc_html__( 'Review Generated Draft', 'woo-agent' ); ?></h3>
				<p>
					<?php echo esc_html__( 'Edit any field you want before creating the WooCommerce draft.', 'woo-agent' ); ?>
				</p>
			</div>

			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row">
							<label for="wpdcp-preview-title"><?php echo esc_html__( 'Title', 'woo-agent' ); ?></label>
						</th>
						<td>
							<input type="text" class="regular-text" id="wpdcp-preview-title" name="wooagent_preview[title]" value="<?php echo esc_attr( $preview['title'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpdcp-preview-short-description"><?php echo esc_html__( 'Short Description', 'woo-agent' ); ?></label>
						</th>
						<td>
							<textarea class="large-text" rows="5" id="wpdcp-preview-short-description" name="wooagent_preview[short_description]"><?php echo esc_textarea( $preview['short_description'] ); ?></textarea>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpdcp-preview-long-description"><?php echo esc_html__( 'Long Description', 'woo-agent' ); ?></label>
						</th>
						<td>
							<textarea class="large-text" rows="10" id="wpdcp-preview-long-description" name="wooagent_preview[long_description]"><?php echo esc_textarea( $preview['long_description'] ); ?></textarea>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpdcp-preview-tags"><?php echo esc_html__( 'Tags', 'woo-agent' ); ?></label>
						</th>
						<td>
							<input type="text" class="regular-text" id="wpdcp-preview-tags" name="wooagent_preview[tags]" value="<?php echo esc_attr( implode( ', ', $preview['tags'] ) ); ?>" />
							<p class="description">
								<?php echo esc_html__( 'Comma-separated product tags.', 'woo-agent' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpdcp-preview-categories"><?php echo esc_html__( 'Category Suggestions', 'woo-agent' ); ?></label>
						</th>
						<td>
							<input type="text" class="regular-text" id="wpdcp-preview-categories" name="wooagent_preview[category_suggestions]" value="<?php echo esc_attr( implode( ', ', $preview['category_suggestions'] ) ); ?>" />
							<p class="description">
								<?php echo esc_html__( 'Comma-separated category names. Existing WooCommerce categories will be assigned to the draft when names match.', 'woo-agent' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<?php echo esc_html__( 'Image Alt Text', 'woo-agent' ); ?>
						</th>
						<td>
							<?php $this->render_alt_text_fields( $preview['image_alt_texts'] ); ?>
							<label class="wpdcp-checkbox-row">
								<input type="checkbox" name="wooagent_apply_alt_texts" value="1" />
								<span><?php echo esc_html__( 'Apply the reviewed alt text values to the selected media items when the draft is created.', 'woo-agent' ); ?></span>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpdcp-preview-review-notes"><?php echo esc_html__( 'Merchant Review Notes', 'woo-agent' ); ?></label>
						</th>
						<td>
							<textarea class="large-text" rows="4" id="wpdcp-preview-review-notes" name="wooagent_preview[merchant_review_notes]"><?php echo esc_textarea( implode( "\n", $preview['merchant_review_notes'] ) ); ?></textarea>
							<p class="description">
								<?php echo esc_html__( 'These notes are stored with the draft for reference and do not appear on the frontend.', 'woo-agent' ); ?>
							</p>
						</td>
					</tr>
				</tbody>
			</table>

			<?php submit_button( __( 'Create WooCommerce Draft', 'woo-agent' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Render editable alt text fields.
	 *
	 * @param array<int,array<string,mixed>> $items Alt text items.
	 * @return void
	 */
	protected function render_alt_text_fields( array $items ) {
		if ( empty( $items ) ) {
			echo '<p class="wpdcp-empty-state">' . esc_html__( 'No alt text suggestions generated.', 'woo-agent' ) . '</p>';
			return;
		}

		foreach ( $items as $index => $item ) {
			$image_index = isset( $item['image_index'] ) ? absint( $item['image_index'] ) : $index + 1;
			$alt_text    = isset( $item['alt_text'] ) ? (string) $item['alt_text'] : '';
			?>
			<div class="wpdcp-alt-text-row">
				<label for="wpdcp-alt-text-<?php echo esc_attr( (string) $index ); ?>">
					<?php echo esc_html( sprintf( __( 'Image %d Alt Text', 'woo-agent' ), $image_index ) ); ?>
				</label>
				<input type="hidden" name="wooagent_preview[image_alt_texts][<?php echo esc_attr( (string) $index ); ?>][image_index]" value="<?php echo esc_attr( (string) $image_index ); ?>" />
				<input
					type="text"
					class="regular-text"
					id="wpdcp-alt-text-<?php echo esc_attr( (string) $index ); ?>"
					name="wooagent_preview[image_alt_texts][<?php echo esc_attr( (string) $index ); ?>][alt_text]"
					value="<?php echo esc_attr( $alt_text ); ?>"
				/>
			</div>
			<?php
		}
	}

	/**
	 * Render a basic string list.
	 *
	 * @param array<int,string> $items Items to render.
	 * @return void
	 */
	protected function render_string_list( array $items ) {
		if ( empty( $items ) ) {
			echo '<p class="wpdcp-empty-state">' . esc_html__( 'No items generated.', 'woo-agent' ) . '</p>';
			return;
		}

		echo '<ul class="wpdcp-output-list">';
		foreach ( $items as $item ) {
			echo '<li>' . esc_html( $item ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Render generated alt text output.
	 *
	 * @param array<int,array<string,mixed>> $items Alt text items.
	 * @return void
	 */
	protected function render_alt_text_list( array $items ) {
		if ( empty( $items ) ) {
			echo '<p class="wpdcp-empty-state">' . esc_html__( 'No alt text suggestions generated.', 'woo-agent' ) . '</p>';
			return;
		}

		echo '<ul class="wpdcp-output-list">';
		foreach ( $items as $item ) {
			$image_index = isset( $item['image_index'] ) ? absint( $item['image_index'] ) : 0;
			$alt_text    = isset( $item['alt_text'] ) ? (string) $item['alt_text'] : '';

			echo '<li><strong>' . esc_html( sprintf( __( 'Image %d:', 'woo-agent' ), $image_index ) ) . '</strong> ' . esc_html( $alt_text ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Parse a comma-separated list into sanitized items.
	 *
	 * @param mixed $value Raw input value.
	 * @return array<int,string>
	 */
	protected function parse_csv_list( $value ) {
		if ( ! is_string( $value ) ) {
			return array();
		}

		return array_values(
			array_filter(
				array_map(
					'sanitize_text_field',
					array_map( 'trim', explode( ',', $value ) )
				)
			)
		);
	}

	/**
	 * Resolve existing category term IDs from suggested names.
	 *
	 * @param array<int,string> $names Category names.
	 * @return array<int,int>
	 */
	protected function resolve_existing_category_term_ids( array $names ) {
		$term_ids = array();

		foreach ( $names as $name ) {
			$term = get_term_by( 'name', $name, 'product_cat' );

			if ( ! $term ) {
				$term = get_term_by( 'slug', sanitize_title( $name ), 'product_cat' );
			}

			if ( $term && ! is_wp_error( $term ) ) {
				$term_ids[] = (int) $term->term_id;
			}
		}

		return array_values( array_unique( $term_ids ) );
	}

	/**
	 * Apply reviewed alt text to selected media attachments.
	 *
	 * @param array<int,int>                $image_ids Attachment IDs.
	 * @param array<int,array<string,mixed>> $alt_text_items Alt text items.
	 * @return void
	 */
	protected function apply_generated_alt_texts( array $image_ids, array $alt_text_items ) {
		foreach ( $alt_text_items as $item ) {
			$image_index = isset( $item['image_index'] ) ? absint( $item['image_index'] ) : 0;
			$alt_text    = isset( $item['alt_text'] ) ? sanitize_text_field( (string) $item['alt_text'] ) : '';

			if ( $image_index < 1 || '' === $alt_text ) {
				continue;
			}

			$image_position = $image_index - 1;

			if ( ! isset( $image_ids[ $image_position ] ) ) {
				continue;
			}

			update_post_meta( (int) $image_ids[ $image_position ], '_wp_attachment_image_alt', $alt_text );
		}
	}

	/**
	 * Render a success notice when a draft is created.
	 *
	 * @return void
	 */
	protected function render_created_notice() {
		if ( empty( $_GET['wooagent_created_product'] ) ) {
			return;
		}

		$product_id = absint( $_GET['wooagent_created_product'] );
		if ( ! $product_id ) {
			return;
		}

		$edit_link = get_edit_post_link( $product_id, 'raw' );
		if ( ! $edit_link ) {
			return;
		}

		?>
		<div class="notice notice-success inline">
			<p>
				<?php echo esc_html__( 'WooCommerce draft created successfully.', 'woo-agent' ); ?>
				<a href="<?php echo esc_url( $edit_link ); ?>">
					<?php echo esc_html__( 'Open draft product', 'woo-agent' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Build sanitized session data from the request.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_draft_session_from_request() {
		$session = array(
			'image_ids'      => array(),
			'category_hint'  => '',
			'brand'          => '',
			'merchant_note'  => '',
			'has_submission' => false,
		);

		$action = $this->get_current_action();

		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return $session;
		}

		if ( ! in_array( $action, array( 'generate_preview', 'create_draft' ), true ) ) {
			return $session;
		}

		if ( 'generate_preview' === $action ) {
			check_admin_referer( 'wooagent_generate_preview', 'wooagent_generate_preview_nonce' );
		} elseif ( 'create_draft' === $action ) {
			check_admin_referer( 'wooagent_create_draft', 'wooagent_create_draft_nonce' );
		}

		$image_ids = array();

		if ( ! empty( $_POST['wooagent_image_ids'] ) ) {
			$raw_ids  = explode( ',', sanitize_text_field( wp_unslash( $_POST['wooagent_image_ids'] ) ) );
			$image_ids = array_values(
				array_filter(
					array_map( 'absint', $raw_ids )
				)
			);
		}

		$session['image_ids']      = $image_ids;
		$session['category_hint']  = isset( $_POST['wooagent_category_hint'] ) ? sanitize_text_field( wp_unslash( $_POST['wooagent_category_hint'] ) ) : '';
		$session['brand']          = isset( $_POST['wooagent_brand'] ) ? sanitize_text_field( wp_unslash( $_POST['wooagent_brand'] ) ) : '';
		$session['merchant_note']  = isset( $_POST['wooagent_merchant_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wooagent_merchant_note'] ) ) : '';
		$session['has_submission'] = true;

		return $session;
	}

	/**
	 * Render selected image previews.
	 *
	 * @param array<int,int> $image_ids Selected attachment IDs.
	 * @return void
	 */
	protected function render_selected_images( $image_ids ) {
		if ( empty( $image_ids ) ) {
			echo '<p class="wpdcp-empty-state">' . esc_html__( 'No images selected yet.', 'woo-agent' ) . '</p>';
			return;
		}

		foreach ( $image_ids as $image_id ) {
			$image_html = wp_get_attachment_image( $image_id, 'thumbnail' );

			if ( ! $image_html ) {
				continue;
			}

			echo '<div class="wpdcp-image-thumb">' . wp_kses_post( $image_html ) . '</div>';
		}
	}
}
