<?php
/**
 * Adds a "Member Access" column & one-click "Add to Membership / Unlock" controls
 * directly to the WordPress Pages and Posts admin list tables.
 *
 * @package KMBKMemberEngine\Admin
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Admin;

use KMBKMemberEngine\Access\PageProtectionManager;
use KMBKMemberEngine\Database\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PagesListIntegration {

	private PlanRepository $plans;

	public function __construct( PlanRepository $plans ) {
		$this->plans = $plans;
	}

	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'handle_quick_actions' ) );

		// Pages & Posts list table columns.
		add_filter( 'manage_pages_columns', array( $this, 'add_column' ) );
		add_action( 'manage_pages_custom_column', array( $this, 'render_column' ), 10, 2 );

		add_filter( 'manage_posts_columns', array( $this, 'add_column' ) );
		add_action( 'manage_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
	}

	/**
	 * Handle one-click lock / unlock requests from the Pages or Posts list table.
	 */
	public function handle_quick_actions(): void {
		if ( ! current_user_can( 'edit_pages' ) ) {
			return;
		}

		if ( empty( $_REQUEST['kmbkmb_quick_protect_action'] ) || empty( $_REQUEST['post_id'] ) || empty( $_REQUEST['_wpnonce'] ) ) {
			return;
		}

		$post_id = absint( $_REQUEST['post_id'] );
		$action  = sanitize_key( (string) wp_unslash( $_REQUEST['kmbkmb_quick_protect_action'] ) );

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'kmbkmb_quick_protect_' . $post_id ) ) {
			return;
		}

		if ( 'unlock' === $action ) {
			PageProtectionManager::unlock_post( $post_id );
		} elseif ( 'assign' === $action ) {
			$plan_id = absint( $_REQUEST['kmbkmb_plan_id'] ?? 0 );
			PageProtectionManager::add_post_to_plan( $post_id, $plan_id, 'redirect_login' );
		}

		$referer = wp_get_referer() ?: admin_url( 'edit.php?post_type=page' );
		wp_safe_redirect( add_query_arg( 'kmbkmb_access_updated', '1', $referer ) );
		exit;
	}

	/**
	 * Register the "Member Access" column.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public function add_column( array $columns ): array {
		$columns['kmbkmb_member_access'] = __( 'Member Access', 'kmbk-member-engine' );
		return $columns;
	}

	/**
	 * Render status badge and one-click Add-to-Membership / Unlock button inside the column.
	 */
	public function render_column( string $column_name, int $post_id ): void {
		if ( 'kmbkmb_member_access' !== $column_name ) {
			return;
		}

		$enabled  = (bool) get_post_meta( $post_id, '_kmbkmb_restrict_enabled', true );
		$mode     = (string) ( get_post_meta( $post_id, '_kmbkmb_restrict_mode', true ) ?: 'plans' );
		$plan_ids = get_post_meta( $post_id, '_kmbkmb_restrict_plans', true );
		$plan_ids = is_array( $plan_ids ) ? array_map( 'absint', $plan_ids ) : array();

		$all_plans   = $this->plans->all( array( 'status' => 'active' ) );
		$plans_by_id = array();
		foreach ( $all_plans as $p ) {
			$plans_by_id[ $p->id ] = $p->name;
		}

		$nonce = wp_create_nonce( 'kmbkmb_quick_protect_' . $post_id );

		if ( $enabled ) {
			if ( 'logged_in' === $mode ) {
				$label = __( 'Logged-In Users', 'kmbk-member-engine' );
			} elseif ( 'any_member' === $mode ) {
				$label = __( 'Any Active Member', 'kmbk-member-engine' );
			} else {
				$names = array();
				foreach ( $plan_ids as $pid ) {
					if ( isset( $plans_by_id[ $pid ] ) ) {
						$names[] = $plans_by_id[ $pid ];
					}
				}
				$label = ! empty( $names ) ? implode( ', ', $names ) : __( 'Members Only', 'kmbk-member-engine' );
			}

			$unlock_url = add_query_arg(
				array(
					'kmbkmb_quick_protect_action' => 'unlock',
					'post_id'                 => $post_id,
					'_wpnonce'                => $nonce,
				),
				admin_url( 'edit.php' )
			);

			echo '<span style="display:inline-block;padding:2px 8px;border-radius:9999px;background:#e0e7ff;color:#3730a3;font-size:11px;font-weight:600;margin-bottom:4px;">&#128274; ' . esc_html( $label ) . '</span><br />';
			echo '<a href="' . esc_url( $unlock_url ) . '" style="font-size:12px;color:#b91c1c;">' . esc_html__( 'Make Public', 'kmbk-member-engine' ) . '</a>';
			return;
		}

		// Public page: show quick one-click "Add to Membership" mini-control.
		$base_url = add_query_arg(
			array(
				'kmbkmb_quick_protect_action' => 'assign',
				'post_id'                 => $post_id,
				'_wpnonce'                => $nonce,
			),
			admin_url( 'edit.php' )
		);
		?>
		<span style="color:#6b7280;font-size:12px;"><?php esc_html_e( 'Public', 'kmbk-member-engine' ); ?></span>
		<div style="margin-top:4px;display:flex;gap:4px;align-items:center;flex-wrap:wrap;">
			<select class="kmbkmb-quick-plan-select" style="max-width:130px;font-size:11px;min-height:26px;">
				<option value="0"><?php esc_html_e( 'Logged-In Only', 'kmbk-member-engine' ); ?></option>
				<?php foreach ( $all_plans as $p ) : ?>
					<option value="<?php echo esc_attr( (string) $p->id ); ?>"><?php echo esc_html( $p->name ); ?></option>
				<?php endforeach; ?>
			</select>
			<a href="<?php echo esc_url( $base_url . '&kmbkmb_plan_id=0' ); ?>" data-base-url="<?php echo esc_attr( $base_url ); ?>" class="button button-small kmbkmb-quick-assign-btn">
				+ <?php esc_html_e( 'Lock', 'kmbk-member-engine' ); ?>
			</a>
		</div>
		<?php
	}
}
