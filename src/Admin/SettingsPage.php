<?php
/**
 * Multi-Tab Settings & Extensible Customization Page.
 *
 * Core tabs:
 *  - general  : Currency, core pages, 1-click page generator, access behavior
 *  - gateways : Free, Stripe (+ any gateways added by MemberCraft Pro / extensions)
 *  - styling  : Core brand colors & paywall copy (+ Pro advanced styling hooks)
 *  - emails   : Welcome email (+ Pro receipt/cancellation hooks)
 *
 * MemberCraft Pro adds: Signup Fields tab, License tab, Profile Replacement controls,
 * PayPal & Square gateways, full palette/Custom CSS, and Receipt/Cancel emails.
 *
 * @package MemberCraft\Admin
 */

declare(strict_types=1);

namespace MemberCraft\Admin;

use MemberCraft\Gateways\GatewayManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SettingsPage {

	private GatewayManager $gateways;

	public function __construct( GatewayManager $gateways ) {
		$this->gateways = $gateways;
	}

	/**
	 * Process settings saves & 1-click starter page generation.
	 */
	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// 1-Click Starter Pages Generator.
		if ( ! empty( $_POST['mc_generate_pages_nonce'] ) ) {
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mc_generate_pages_nonce'] ) ), 'mc_generate_pages' ) ) {
				$this->generate_starter_pages();
				wp_safe_redirect( add_query_arg( array( 'page' => 'membercraft-settings', 'tab' => 'general', 'mc_msg' => 'pages_created' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		if ( empty( $_POST['mc_settings_nonce'] ) || empty( $_POST['mc_settings_tab'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mc_settings_nonce'] ) ), 'mc_save_settings' ) ) {
			return;
		}

		$tab = sanitize_key( (string) wp_unslash( $_POST['mc_settings_tab'] ) );

		switch ( $tab ) {
			case 'general':
				$this->save_general();
				break;
			case 'gateways':
				$this->save_gateways();
				break;
			case 'styling':
				$this->save_styling();
				break;
			case 'emails':
				$this->save_emails();
				break;
			default:
				do_action( 'membercraft_save_settings_tab_' . $tab );
				break;
		}

		wp_safe_redirect( add_query_arg( array( 'page' => 'membercraft-settings', 'tab' => $tab, 'mc_msg' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render tabbed settings interface.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = sanitize_key( (string) wp_unslash( $_GET['tab'] ?? 'general' ) );

		$tabs = array(
			'general'  => __( 'General & Pages', 'membercraft' ),
			'gateways' => __( 'Payment Gateways', 'membercraft' ),
			'styling'  => __( 'Styling & Branding', 'membercraft' ),
			'emails'   => __( 'Emails', 'membercraft' ),
		);

		/**
		 * Allow MemberCraft Pro & extensions to add settings tabs (e.g. Signup Fields, License).
		 *
		 * @param array<string, string> $tabs Tab slug => label map.
		 */
		$tabs = (array) apply_filters( 'membercraft_settings_tabs', $tabs );

		if ( ! array_key_exists( $tab, $tabs ) ) {
			$tab = 'general';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = sanitize_key( (string) wp_unslash( $_GET['mc_msg'] ?? '' ) );
		?>
		<div class="wrap mc-admin-wrap">
			<?php
			AdminMenu::render_brand_header(
				__( 'MemberCraft Settings & Customization', 'membercraft' ),
				__( 'Configure pages, payment gateways, branding, and email notifications.', 'membercraft' )
			);
			?>

			<?php if ( 'saved' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'membercraft' ); ?></p></div>
			<?php elseif ( 'pages_created' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Starter membership pages have been created and assigned!', 'membercraft' ); ?></p></div>
			<?php endif; ?>

			<h2 class="nav-tab-wrapper">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=membercraft-settings&tab=' . $slug ) ); ?>" class="nav-tab <?php echo $tab === $slug ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( (string) $label ); ?>
					</a>
				<?php endforeach; ?>
			</h2>

			<div class="mc-admin-panel" style="margin-top:16px;">
				<?php
				switch ( $tab ) {
					case 'general':
						$this->render_general_tab();
						break;
					case 'gateways':
						$this->render_gateways_tab();
						break;
					case 'styling':
						$this->render_styling_tab();
						break;
					case 'emails':
						$this->render_emails_tab();
						break;
					default:
						do_action( 'membercraft_render_settings_tab_' . $tab );
						break;
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * General & Pages tab.
	 */
	private function render_general_tab(): void {
		$s     = get_option( 'membercraft_settings', array() );
		$pages = get_pages();

		$page_fields = (array) apply_filters(
			'membercraft_settings_page_fields',
			array(
				'pricing_page_id'  => __( 'Pricing / Join Page ([membercraft_pricing])', 'membercraft' ),
				'checkout_page_id' => __( 'Checkout Page ([membercraft_checkout])', 'membercraft' ),
				'account_page_id'  => __( 'Member Account Page ([membercraft_account])', 'membercraft' ),
				'login_page_id'    => __( 'Login Page ([membercraft_login])', 'membercraft' ),
			)
		);
		?>
		<form method="post">
			<?php wp_nonce_field( 'mc_save_settings', 'mc_settings_nonce' ); ?>
			<input type="hidden" name="mc_settings_tab" value="general" />

			<h2><?php esc_html_e( 'Currency & Access Defaults', 'membercraft' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><label for="mc_currency"><?php esc_html_e( 'Default Currency', 'membercraft' ); ?></label></th>
					<td>
						<select id="mc_currency" name="currency">
							<?php foreach ( array( 'USD' => 'USD ($)', 'EUR' => 'EUR (€)', 'GBP' => 'GBP (£)', 'CAD' => 'CAD (CA$)', 'AUD' => 'AUD (A$)', 'JPY' => 'JPY (¥)' ) as $code => $label ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['currency'] ?? 'USD', $code ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<input type="text" name="currency_symbol" value="<?php echo esc_attr( (string) ( $s['currency_symbol'] ?? '$' ) ); ?>" style="width:60px;" />
						<select name="currency_position">
							<option value="before" <?php selected( $s['currency_position'] ?? 'before', 'before' ); ?>><?php esc_html_e( 'Before ($19.00)', 'membercraft' ); ?></option>
							<option value="after" <?php selected( $s['currency_position'] ?? 'before', 'after' ); ?>><?php esc_html_e( 'After (19.00$)', 'membercraft' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Core Membership Pages', 'membercraft' ); ?></th>
					<td>
						<?php foreach ( $page_fields as $field_key => $field_label ) : ?>
							<p>
								<label style="display:inline-block;min-width:290px;"><?php echo esc_html( (string) $field_label ); ?></label>
								<select name="<?php echo esc_attr( (string) $field_key ); ?>">
									<option value="0"><?php esc_html_e( '— Select Page —', 'membercraft' ); ?></option>
									<?php foreach ( $pages as $page ) : ?>
										<option value="<?php echo esc_attr( (string) $page->ID ); ?>" <?php selected( (int) ( $s[ $field_key ] ?? 0 ), $page->ID ); ?>>
											<?php echo esc_html( $page->post_title ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</p>
						<?php endforeach; ?>
					</td>
				</tr>
				<tr>
					<th><label for="mc_teaser_words"><?php esc_html_e( 'Default Teaser Length (Words)', 'membercraft' ); ?></label></th>
					<td><input type="number" id="mc_teaser_words" name="default_teaser_words" min="10" max="500" value="<?php echo esc_attr( (string) ( $s['default_teaser_words'] ?? 40 ) ); ?>" style="width:90px;" /></td>
				</tr>
				<?php do_action( 'membercraft_settings_general_rows', $s, $pages ); ?>
				<tr>
					<th><?php esc_html_e( 'Administrator Bypass', 'membercraft' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="admin_bypass_restriction" value="1" <?php checked( ! empty( $s['admin_bypass_restriction'] ) ); ?> />
							<?php esc_html_e( 'Allow site administrators to view all restricted pages without a membership.', 'membercraft' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Uninstall Cleanup', 'membercraft' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( ! empty( $s['delete_data_on_uninstall'] ) ); ?> />
							<?php esc_html_e( 'Delete all MemberCraft database tables and settings when the plugin is uninstalled.', 'membercraft' ); ?>
						</label>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Save General Settings', 'membercraft' ) ); ?>
		</form>

		<hr />
		<h3><?php esc_html_e( 'One-Click Page Setup', 'membercraft' ); ?></h3>
		<p><?php esc_html_e( 'Automatically create any missing MemberCraft pages with the right shortcodes pre-filled.', 'membercraft' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( 'mc_generate_pages', 'mc_generate_pages_nonce' ); ?>
			<button type="submit" class="button button-secondary"><?php esc_html_e( 'Auto-Create Missing Pages', 'membercraft' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Payment Gateways tab (Free + Stripe in Core; PayPal & Square added by MemberCraft Pro).
	 */
	private function render_gateways_tab(): void {
		$saved = get_option( 'membercraft_gateway_settings', array() );
		?>
		<form method="post">
			<?php wp_nonce_field( 'mc_save_settings', 'mc_settings_nonce' ); ?>
			<input type="hidden" name="mc_settings_tab" value="gateways" />

			<?php foreach ( $this->gateways->all() as $gw_id => $gateway ) : ?>
				<?php $gw_vals = is_array( $saved[ $gw_id ] ?? null ) ? $saved[ $gw_id ] : array(); ?>
				<div class="mc-gateway-card">
					<div class="mc-gateway-card-header">
						<div>
							<h3><?php echo esc_html( $gateway->get_label() ); ?></h3>
							<p class="description"><?php echo esc_html( $gateway->get_description() ); ?></p>
						</div>
						<div>
							<?php if ( $gateway->is_enabled() && $gateway->is_configured() ) : ?>
								<span class="mc-status mc-status--active"><?php esc_html_e( 'Active', 'membercraft' ); ?></span>
							<?php elseif ( $gateway->is_enabled() ) : ?>
								<span class="mc-status mc-status--pending"><?php esc_html_e( 'Missing Keys', 'membercraft' ); ?></span>
							<?php else : ?>
								<span class="mc-status mc-status--canceled"><?php esc_html_e( 'Disabled', 'membercraft' ); ?></span>
							<?php endif; ?>
						</div>
					</div>

					<table class="form-table">
						<?php foreach ( $gateway->get_settings_fields() as $field_key => $field ) : ?>
							<?php
							$name  = sprintf( 'gateways[%s][%s]', $gw_id, $field_key );
							$value = $gw_vals[ $field_key ] ?? ( $field['default'] ?? '' );
							$type  = (string) ( $field['type'] ?? 'text' );
							?>
							<tr>
								<th><label><?php echo esc_html( (string) $field['label'] ); ?></label></th>
								<td>
									<?php if ( 'checkbox' === $type ) : ?>
										<label>
											<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( ! empty( $value ) ); ?> />
											<?php echo ! empty( $field['description'] ) ? wp_kses_post( (string) $field['description'] ) : ''; ?>
										</label>
									<?php else : ?>
										<input
											type="<?php echo esc_attr( 'password' === $type ? 'password' : 'text' ); ?>"
											name="<?php echo esc_attr( $name ); ?>"
											value="<?php echo esc_attr( (string) $value ); ?>"
											placeholder="<?php echo esc_attr( (string) ( $field['placeholder'] ?? '' ) ); ?>"
											class="regular-text"
											autocomplete="off"
										/>
										<?php if ( ! empty( $field['description'] ) ) : ?>
											<p class="description"><?php echo wp_kses_post( (string) $field['description'] ); ?></p>
										<?php endif; ?>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</table>
				</div>
			<?php endforeach; ?>

			<?php if ( ! membercraft()->is_pro() ) : ?>
				<div class="mc-gateway-card" style="background:#f8fafc;border-style:dashed;">
					<h3 style="margin-top:0;"><?php esc_html_e( 'Need PayPal & Square?', 'membercraft' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Install and activate MemberCraft Pro to unlock PayPal Checkout/Subscriptions, Square Payment Links, recurring free trials, Custom Profile replacement, and Signup Fields.', 'membercraft' ); ?></p>
				</div>
			<?php endif; ?>

			<?php submit_button( __( 'Save Payment Gateways', 'membercraft' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Styling & Branding tab (Core colors & paywall text; Pro adds full palette, layouts & Custom CSS).
	 */
	private function render_styling_tab(): void {
		$s = membercraft()->get_style_settings();
		?>
		<form method="post">
			<?php wp_nonce_field( 'mc_save_settings', 'mc_settings_nonce' ); ?>
			<input type="hidden" name="mc_settings_tab" value="styling" />

			<h2><?php esc_html_e( 'Colors & Paywall Copy', 'membercraft' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Primary Colors', 'membercraft' ); ?></th>
					<td class="mc-color-grid">
						<label class="mc-color-item">
							<span><?php esc_html_e( 'Primary', 'membercraft' ); ?></span>
							<input type="color" name="primary_color" value="<?php echo esc_attr( (string) $s['primary_color'] ); ?>" />
						</label>
						<label class="mc-color-item">
							<span><?php esc_html_e( 'Primary Hover', 'membercraft' ); ?></span>
							<input type="color" name="primary_hover" value="<?php echo esc_attr( (string) $s['primary_hover'] ); ?>" />
						</label>
						<label class="mc-color-item">
							<span><?php esc_html_e( 'Accent', 'membercraft' ); ?></span>
							<input type="color" name="accent_color" value="<?php echo esc_attr( (string) $s['accent_color'] ); ?>" />
						</label>
					</td>
				</tr>
				<tr>
					<th><label for="mc_border_radius"><?php esc_html_e( 'Card Border Radius (px)', 'membercraft' ); ?></label></th>
					<td>
						<input type="range" id="mc_border_radius" name="border_radius" min="0" max="28" value="<?php echo esc_attr( (string) $s['border_radius'] ); ?>" oninput="this.nextElementSibling.textContent = this.value + 'px'" />
						<span><?php echo esc_html( (string) $s['border_radius'] ); ?>px</span>
					</td>
				</tr>
				<tr>
					<th><label for="mc_paywall_heading"><?php esc_html_e( 'Default Paywall Heading', 'membercraft' ); ?></label></th>
					<td><input type="text" id="mc_paywall_heading" name="paywall_heading" class="regular-text" value="<?php echo esc_attr( (string) $s['paywall_heading'] ); ?>" /></td>
				</tr>
				<tr>
					<th><label for="mc_paywall_message"><?php esc_html_e( 'Default Paywall Message', 'membercraft' ); ?></label></th>
					<td><textarea id="mc_paywall_message" name="paywall_message" rows="3" class="large-text"><?php echo esc_textarea( (string) $s['paywall_message'] ); ?></textarea></td>
				</tr>
				<tr>
					<th><label for="mc_paywall_cta"><?php esc_html_e( 'Paywall Button Text', 'membercraft' ); ?></label></th>
					<td><input type="text" id="mc_paywall_cta" name="paywall_cta_label" class="regular-text" value="<?php echo esc_attr( (string) $s['paywall_cta_label'] ); ?>" /></td>
				</tr>
				<tr>
					<th><label for="mc_login_prompt"><?php esc_html_e( 'Login Prompt Text', 'membercraft' ); ?></label></th>
					<td><input type="text" id="mc_login_prompt" name="login_prompt_label" class="regular-text" value="<?php echo esc_attr( (string) $s['login_prompt_label'] ); ?>" /></td>
				</tr>
				<?php do_action( 'membercraft_settings_styling_rows', $s ); ?>
			</table>

			<?php submit_button( __( 'Save Styling Settings', 'membercraft' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Transactional Emails tab (Core Welcome Email; Pro adds Receipt & Cancellation templates).
	 */
	private function render_emails_tab(): void {
		$e = get_option( 'membercraft_email_settings', array() );
		?>
		<form method="post">
			<?php wp_nonce_field( 'mc_save_settings', 'mc_settings_nonce' ); ?>
			<input type="hidden" name="mc_settings_tab" value="emails" />

			<h2><?php esc_html_e( 'Email Notifications', 'membercraft' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Available merge tags:', 'membercraft' ); ?>
				<code>{site_name}</code> <code>{user_name}</code> <code>{user_email}</code> <code>{plan_name}</code> <code>{amount}</code> <code>{transaction_id}</code> <code>{account_url}</code>
			</p>

			<table class="form-table">
				<tr>
					<th><label for="mc_from_name"><?php esc_html_e( 'From Name & Email', 'membercraft' ); ?></label></th>
					<td>
						<input type="text" id="mc_from_name" name="from_name" value="<?php echo esc_attr( (string) ( $e['from_name'] ?? get_bloginfo( 'name' ) ) ); ?>" class="regular-text" />
						<input type="email" name="from_email" value="<?php echo esc_attr( (string) ( $e['from_email'] ?? get_option( 'admin_email' ) ) ); ?>" class="regular-text" />
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Welcome Email', 'membercraft' ); ?></th>
					<td>
						<label><input type="checkbox" name="enable_welcome_email" value="1" <?php checked( ! empty( $e['enable_welcome_email'] ) ); ?> /> <?php esc_html_e( 'Send when membership activates', 'membercraft' ); ?></label><br /><br />
						<input type="text" name="welcome_subject" value="<?php echo esc_attr( (string) ( $e['welcome_subject'] ?? '' ) ); ?>" class="large-text" placeholder="Subject" /><br /><br />
						<textarea name="welcome_body" rows="5" class="large-text"><?php echo esc_textarea( (string) ( $e['welcome_body'] ?? '' ) ); ?></textarea>
					</td>
				</tr>
				<?php do_action( 'membercraft_settings_email_rows', $e ); ?>
			</table>

			<?php submit_button( __( 'Save Email Settings', 'membercraft' ) ); ?>
		</form>
		<?php
	}

	private function save_general(): void {
		$existing = get_option( 'membercraft_settings', array() );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		$settings = array_merge(
			$existing,
			array(
				'currency'                 => strtoupper( sanitize_text_field( (string) wp_unslash( $_POST['currency'] ?? 'USD' ) ) ),
				'currency_symbol'          => sanitize_text_field( (string) wp_unslash( $_POST['currency_symbol'] ?? '$' ) ),
				'currency_position'        => 'after' === ( $_POST['currency_position'] ?? 'before' ) ? 'after' : 'before',
				'pricing_page_id'          => absint( $_POST['pricing_page_id'] ?? 0 ),
				'checkout_page_id'         => absint( $_POST['checkout_page_id'] ?? 0 ),
				'account_page_id'          => absint( $_POST['account_page_id'] ?? 0 ),
				'login_page_id'            => absint( $_POST['login_page_id'] ?? 0 ),
				'default_teaser_words'     => max( 10, absint( $_POST['default_teaser_words'] ?? 40 ) ),
				'admin_bypass_restriction' => ! empty( $_POST['admin_bypass_restriction'] ) ? 1 : 0,
				'delete_data_on_uninstall' => ! empty( $_POST['delete_data_on_uninstall'] ) ? 1 : 0,
			)
		);

		$settings = (array) apply_filters( 'membercraft_save_general_settings', $settings );
		update_option( 'membercraft_settings', $settings );
	}

	private function save_gateways(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$submitted = isset( $_POST['gateways'] ) && is_array( $_POST['gateways'] ) ? wp_unslash( $_POST['gateways'] ) : array();
		$existing  = get_option( 'membercraft_gateway_settings', array() );
		$clean     = is_array( $existing ) ? $existing : array();

		foreach ( $this->gateways->all() as $gw_id => $gateway ) {
			$gw_input        = is_array( $submitted[ $gw_id ] ?? null ) ? $submitted[ $gw_id ] : array();
			$clean[ $gw_id ] = array();

			foreach ( $gateway->get_settings_fields() as $field_key => $field ) {
				if ( 'checkbox' === ( $field['type'] ?? 'text' ) ) {
					$clean[ $gw_id ][ $field_key ] = ! empty( $gw_input[ $field_key ] ) ? 1 : 0;
				} else {
					$clean[ $gw_id ][ $field_key ] = sanitize_text_field( (string) ( $gw_input[ $field_key ] ?? '' ) );
				}
			}
		}

		update_option( 'membercraft_gateway_settings', $clean );
		delete_transient( 'mc_paypal_token_sandbox' );
		delete_transient( 'mc_paypal_token_live' );
	}

	private function save_styling(): void {
		$existing = membercraft()->get_style_settings();
		$style    = array_merge(
			$existing,
			array(
				'primary_color'      => sanitize_hex_color( (string) wp_unslash( $_POST['primary_color'] ?? '' ) ) ?: '#4f46e5',
				'primary_hover'      => sanitize_hex_color( (string) wp_unslash( $_POST['primary_hover'] ?? '' ) ) ?: '#4338ca',
				'accent_color'       => sanitize_hex_color( (string) wp_unslash( $_POST['accent_color'] ?? '' ) ) ?: '#10b981',
				'border_radius'      => (string) max( 0, min( 28, absint( $_POST['border_radius'] ?? 12 ) ) ),
				'paywall_heading'    => sanitize_text_field( (string) wp_unslash( $_POST['paywall_heading'] ?? '' ) ),
				'paywall_message'    => wp_kses_post( (string) wp_unslash( $_POST['paywall_message'] ?? '' ) ),
				'paywall_cta_label'  => sanitize_text_field( (string) wp_unslash( $_POST['paywall_cta_label'] ?? '' ) ),
				'login_prompt_label' => sanitize_text_field( (string) wp_unslash( $_POST['login_prompt_label'] ?? '' ) ),
			)
		);

		$style = (array) apply_filters( 'membercraft_save_styling_settings', $style );
		update_option( 'membercraft_style_settings', $style );
	}

	private function save_emails(): void {
		$existing = get_option( 'membercraft_email_settings', array() );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		$emails = array_merge(
			$existing,
			array(
				'from_name'            => sanitize_text_field( (string) wp_unslash( $_POST['from_name'] ?? '' ) ),
				'from_email'           => sanitize_email( (string) wp_unslash( $_POST['from_email'] ?? '' ) ),
				'enable_welcome_email' => ! empty( $_POST['enable_welcome_email'] ) ? 1 : 0,
				'welcome_subject'      => sanitize_text_field( (string) wp_unslash( $_POST['welcome_subject'] ?? '' ) ),
				'welcome_body'         => sanitize_textarea_field( (string) wp_unslash( $_POST['welcome_body'] ?? '' ) ),
			)
		);

		$emails = (array) apply_filters( 'membercraft_save_email_settings', $emails );
		update_option( 'membercraft_email_settings', $emails );
	}

	/**
	 * Create any unassigned starter membership pages automatically.
	 */
	private function generate_starter_pages(): void {
		$settings = get_option( 'membercraft_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$definitions = (array) apply_filters(
			'membercraft_starter_pages_definitions',
			array(
				'pricing_page_id'  => array(
					'title'   => __( 'Membership Plans', 'membercraft' ),
					'content' => '[membercraft_pricing]',
				),
				'checkout_page_id' => array(
					'title'   => __( 'Membership Checkout', 'membercraft' ),
					'content' => '[membercraft_checkout]',
				),
				'account_page_id'  => array(
					'title'   => __( 'Member Account', 'membercraft' ),
					'content' => '[membercraft_account]',
				),
				'login_page_id'    => array(
					'title'   => __( 'Member Login', 'membercraft' ),
					'content' => '[membercraft_login]',
				),
			)
		);

		foreach ( $definitions as $key => $def ) {
			$existing_id = (int) ( $settings[ $key ] ?? 0 );
			if ( $existing_id > 0 && 'publish' === get_post_status( $existing_id ) ) {
				continue;
			}

			$page_id = wp_insert_post(
				array(
					'post_title'   => $def['title'],
					'post_content' => $def['content'],
					'post_status'  => 'publish',
					'post_type'    => 'page',
				)
			);

			if ( ! is_wp_error( $page_id ) && $page_id > 0 ) {
				$settings[ $key ] = $page_id;
			}
		}

		update_option( 'membercraft_settings', $settings );
	}
}
