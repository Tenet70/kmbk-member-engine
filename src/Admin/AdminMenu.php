<?php
/**
 * WordPress Admin Menu & Subpages Coordinator.
 *
 * @package KMBKMemberEngine\Admin
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Admin;

use KMBKMemberEngine\Database\AccessRuleRepository;
use KMBKMemberEngine\Database\MembershipRepository;
use KMBKMemberEngine\Database\PaymentRepository;
use KMBKMemberEngine\Database\PlanRepository;
use KMBKMemberEngine\Gateways\GatewayManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AdminMenu {

	private DashboardPage $dashboard;
	private PlansPage $plans_page;
	private AccessRulesPage $rules_page;
	private MembersPage $members_page;
	private PaymentsPage $payments_page;
	private SettingsPage $settings_page;

	public function __construct(
		PlanRepository $plans,
		MembershipRepository $memberships,
		PaymentRepository $payments,
		AccessRuleRepository $rules,
		GatewayManager $gateways
	) {
		$this->dashboard     = new DashboardPage( $plans, $memberships, $payments, $gateways );
		$this->plans_page    = new PlansPage( $plans );
		$this->rules_page    = new AccessRulesPage( $plans, $rules );
		$this->members_page  = new MembersPage( $plans, $memberships );
		$this->payments_page = new PaymentsPage( $plans, $memberships, $payments );
		$this->settings_page = new SettingsPage( $gateways );
	}

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_head', array( $this, 'render_menu_icon_css' ) );
		add_action( 'admin_init', array( $this->plans_page, 'handle_actions' ) );
		add_action( 'admin_init', array( $this->rules_page, 'handle_actions' ) );
		add_action( 'admin_init', array( $this->members_page, 'handle_actions' ) );
		add_action( 'admin_init', array( $this->payments_page, 'handle_actions' ) );
		add_action( 'admin_init', array( $this->settings_page, 'handle_actions' ) );
		add_filter( 'plugin_action_links_' . KMBK_MEMBER_ENGINE_BASENAME, array( $this, 'add_plugin_action_links' ) );
	}

	public function render_menu_icon_css(): void {
		echo '<style>
			#adminmenu .toplevel_page_kmbk-member-engine .wp-menu-image img {
				width: 22px;
				height: 22px;
				padding: 6px 0 0;
				opacity: 1;
				border-radius: 5px;
			}
		</style>';
	}

	/**
	 * Render branded header banner on KMBK Member Engine admin screens.
	 */
	public static function render_brand_header( string $title, string $subtitle = '' ): void {
		$icon_url = KMBK_MEMBER_ENGINE_URL . 'assets/images/icon-512x512.png';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_page = sanitize_key( (string) wp_unslash( $_GET['page'] ?? 'kmbk-member-engine' ) );

		$nav_items = (array) apply_filters(
			'kmbk_member_engine_admin_nav_items',
			array(
				'kmbk-member-engine'          => __( 'Dashboard', 'kmbk-member-engine' ),
				'kmbk-member-engine-plans'    => __( 'Plans', 'kmbk-member-engine' ),
				'kmbk-member-engine-rules'    => __( 'Access Rules', 'kmbk-member-engine' ),
				'kmbk-member-engine-members'  => __( 'Members', 'kmbk-member-engine' ),
				'kmbk-member-engine-payments' => __( 'Payments', 'kmbk-member-engine' ),
				'kmbk-member-engine-settings' => __( 'Settings', 'kmbk-member-engine' ),
			)
		);
		?>
		<div class="kmbkmb-brand-banner">
			<div class="kmbkmb-brand-banner-left">
				<img src="<?php echo esc_url( $icon_url ); ?>" alt="<?php esc_attr_e( 'KMBK Member Engine', 'kmbk-member-engine' ); ?>" class="kmbkmb-brand-banner-logo" width="112" height="112" />
				<div class="kmbkmb-brand-banner-copy">
					<div class="kmbkmb-brand-banner-eyebrow">
						<span class="kmbkmb-wordmark-gold">KMBK</span> <span class="kmbkmb-wordmark-steel">MEMBER ENGINE</span>
						<span class="kmbkmb-brand-version">v<?php echo esc_html( KMBK_MEMBER_ENGINE_VERSION ); ?></span>
						<?php if ( kmbk_member_engine()->is_pro() ) : ?>
							<span class="kmbkmb-edition-pill kmbkmb-edition-pill--pro"><?php esc_html_e( 'PRO', 'kmbk-member-engine' ); ?></span>
						<?php else : ?>
							<span class="kmbkmb-edition-pill kmbkmb-edition-pill--free"><?php esc_html_e( 'FREE', 'kmbk-member-engine' ); ?></span>
						<?php endif; ?>
					</div>
					<h1 class="kmbkmb-brand-banner-title"><?php echo esc_html( $title ); ?></h1>
					<?php if ( '' !== $subtitle ) : ?>
						<p class="kmbkmb-brand-banner-subtitle"><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<nav class="kmbkmb-brand-banner-nav" aria-label="<?php esc_attr_e( 'KMBK Member Engine Navigation', 'kmbk-member-engine' ); ?>">
				<?php foreach ( $nav_items as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" class="kmbkmb-brand-nav-link <?php echo $current_page === $slug ? 'is-active' : ''; ?>">
						<?php echo esc_html( (string) $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
		</div>
		<?php
	}

	public function register_menus(): void {
		add_menu_page(
			__( 'KMBK Member Engine', 'kmbk-member-engine' ),
			__( 'KMBK Member Engine', 'kmbk-member-engine' ),
			'manage_options',
			'kmbk-member-engine',
			array( $this->dashboard, 'render' ),
			KMBK_MEMBER_ENGINE_URL . 'assets/images/menu-icon.png',
			58
		);

		add_submenu_page(
			'kmbk-member-engine',
			__( 'Dashboard', 'kmbk-member-engine' ),
			__( 'Dashboard', 'kmbk-member-engine' ),
			'manage_options',
			'kmbk-member-engine',
			array( $this->dashboard, 'render' )
		);

		add_submenu_page(
			'kmbk-member-engine',
			__( 'Membership Plans', 'kmbk-member-engine' ),
			__( 'Plans', 'kmbk-member-engine' ),
			'manage_options',
			'kmbk-member-engine-plans',
			array( $this->plans_page, 'render' )
		);

		add_submenu_page(
			'kmbk-member-engine',
			__( 'Bulk Access Rules', 'kmbk-member-engine' ),
			__( 'Access Rules', 'kmbk-member-engine' ),
			'manage_options',
			'kmbk-member-engine-rules',
			array( $this->rules_page, 'render' )
		);

		add_submenu_page(
			'kmbk-member-engine',
			__( 'Members', 'kmbk-member-engine' ),
			__( 'Members', 'kmbk-member-engine' ),
			'manage_options',
			'kmbk-member-engine-members',
			array( $this->members_page, 'render' )
		);

		add_submenu_page(
			'kmbk-member-engine',
			__( 'Payments', 'kmbk-member-engine' ),
			__( 'Payments', 'kmbk-member-engine' ),
			'manage_options',
			'kmbk-member-engine-payments',
			array( $this->payments_page, 'render' )
		);

		do_action( 'kmbk_member_engine_register_submenus' );

		add_submenu_page(
			'kmbk-member-engine',
			__( 'Settings & Customization', 'kmbk-member-engine' ),
			__( 'Settings', 'kmbk-member-engine' ),
			'manage_options',
			'kmbk-member-engine-settings',
			array( $this->settings_page, 'render' )
		);
	}

	/**
	 * @param array<int, string> $links Existing links.
	 * @return array<int, string>
	 */
	public function add_plugin_action_links( array $links ): array {
		$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=kmbk-member-engine-settings' ) ) . '">' . esc_html__( 'Settings', 'kmbk-member-engine' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
}
