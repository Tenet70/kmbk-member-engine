<?php
/**
 * WordPress Admin Menu & Subpages Coordinator.
 *
 * @package MemberCraft\Admin
 */

declare(strict_types=1);

namespace MemberCraft\Admin;

use MemberCraft\Database\MembershipRepository;
use MemberCraft\Database\PaymentRepository;
use MemberCraft\Database\PlanRepository;
use MemberCraft\Gateways\GatewayManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AdminMenu {

	private DashboardPage $dashboard;
	private PlansPage $plans_page;
	private MembersPage $members_page;
	private PaymentsPage $payments_page;
	private SettingsPage $settings_page;

	public function __construct(
		PlanRepository $plans,
		MembershipRepository $memberships,
		PaymentRepository $payments,
		GatewayManager $gateways
	) {
		$this->dashboard     = new DashboardPage( $plans, $memberships, $payments, $gateways );
		$this->plans_page    = new PlansPage( $plans );
		$this->members_page  = new MembersPage( $plans, $memberships );
		$this->payments_page = new PaymentsPage( $plans, $payments );
		$this->settings_page = new SettingsPage( $gateways );
	}

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_head', array( $this, 'render_menu_icon_css' ) );
		add_action( 'admin_init', array( $this->plans_page, 'handle_actions' ) );
		add_action( 'admin_init', array( $this->members_page, 'handle_actions' ) );
		add_action( 'admin_init', array( $this->settings_page, 'handle_actions' ) );
		add_filter( 'plugin_action_links_' . MEMBERCRAFT_BASENAME, array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Keep the custom MemberCraft sidebar menu icon crisp at standard WP sidebar size.
	 */
	public function render_menu_icon_css(): void {
		echo '<style>
			#adminmenu .toplevel_page_membercraft .wp-menu-image img {
				width: 22px;
				height: 22px;
				padding: 6px 0 0;
				opacity: 1;
				border-radius: 5px;
			}
		</style>';
	}

	/**
	 * Render sleek branded dark-navy banner header on MemberCraft admin screens.
	 */
	public static function render_brand_header( string $title, string $subtitle = '' ): void {
		$icon_url     = MEMBERCRAFT_URL . 'assets/images/icon-512x512.png';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_page = sanitize_key( (string) wp_unslash( $_GET['page'] ?? 'membercraft' ) );

		$nav_items = array(
			'membercraft'          => __( 'Dashboard', 'membercraft' ),
			'membercraft-plans'    => __( 'Plans', 'membercraft' ),
			'membercraft-members'  => __( 'Members', 'membercraft' ),
			'membercraft-payments' => __( 'Payments', 'membercraft' ),
			'membercraft-settings' => __( 'Settings', 'membercraft' ),
		);
		?>
		<div class="mc-brand-banner">
			<div class="mc-brand-banner-left">
				<img src="<?php echo esc_url( $icon_url ); ?>" alt="<?php esc_attr_e( 'MemberCraft', 'membercraft' ); ?>" class="mc-brand-banner-logo" width="112" height="112" />
				<div class="mc-brand-banner-copy">
					<div class="mc-brand-banner-eyebrow">
						<span class="mc-wordmark-gold">MEMBER</span><span class="mc-wordmark-steel">CRAFT</span>
						<span class="mc-brand-version">v<?php echo esc_html( MEMBERCRAFT_VERSION ); ?></span>
						<?php if ( membercraft()->is_pro() ) : ?>
							<span class="mc-edition-pill mc-edition-pill--pro"><?php esc_html_e( 'PRO', 'membercraft' ); ?></span>
						<?php else : ?>
							<span class="mc-edition-pill mc-edition-pill--free"><?php esc_html_e( 'FREE', 'membercraft' ); ?></span>
						<?php endif; ?>
					</div>
					<h1 class="mc-brand-banner-title"><?php echo esc_html( $title ); ?></h1>
					<?php if ( '' !== $subtitle ) : ?>
						<p class="mc-brand-banner-subtitle"><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<nav class="mc-brand-banner-nav" aria-label="<?php esc_attr_e( 'MemberCraft Navigation', 'membercraft' ); ?>">
				<?php foreach ( $nav_items as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" class="mc-brand-nav-link <?php echo $current_page === $slug ? 'is-active' : ''; ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
		</div>
		<?php
	}

	/**
	 * Register MemberCraft top-level menu and subpages.
	 */
	public function register_menus(): void {
		add_menu_page(
			__( 'MemberCraft', 'membercraft' ),
			__( 'MemberCraft', 'membercraft' ),
			'manage_options',
			'membercraft',
			array( $this->dashboard, 'render' ),
			MEMBERCRAFT_URL . 'assets/images/menu-icon.png',
			58
		);

		add_submenu_page(
			'membercraft',
			__( 'Dashboard', 'membercraft' ),
			__( 'Dashboard', 'membercraft' ),
			'manage_options',
			'membercraft',
			array( $this->dashboard, 'render' )
		);

		add_submenu_page(
			'membercraft',
			__( 'Membership Plans', 'membercraft' ),
			__( 'Plans', 'membercraft' ),
			'manage_options',
			'membercraft-plans',
			array( $this->plans_page, 'render' )
		);

		add_submenu_page(
			'membercraft',
			__( 'Members', 'membercraft' ),
			__( 'Members', 'membercraft' ),
			'manage_options',
			'membercraft-members',
			array( $this->members_page, 'render' )
		);

		add_submenu_page(
			'membercraft',
			__( 'Payments', 'membercraft' ),
			__( 'Payments', 'membercraft' ),
			'manage_options',
			'membercraft-payments',
			array( $this->payments_page, 'render' )
		);

		add_submenu_page(
			'membercraft',
			__( 'Settings & Customization', 'membercraft' ),
			__( 'Settings', 'membercraft' ),
			'manage_options',
			'membercraft-settings',
			array( $this->settings_page, 'render' )
		);
	}

	/**
	 * Add quick "Settings" link on the Plugins list table.
	 *
	 * @param array<int, string> $links Existing links.
	 * @return array<int, string>
	 */
	public function add_plugin_action_links( array $links ): array {
		$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=membercraft-settings' ) ) . '">' . esc_html__( 'Settings', 'membercraft' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
}
