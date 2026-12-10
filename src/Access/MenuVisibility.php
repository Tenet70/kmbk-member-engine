<?php
/**
 * WordPress Navigation Menu Item Visibility by Membership Plan or Login State.
 *
 * @package KMBKMemberEngine\Access
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Access;

use KMBKMemberEngine\Database\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MenuVisibility {

	private const META_KEY = '_kmbkmb_menu_visibility';

	private AccessManager $access;
	private PlanRepository $plans;

	public function __construct( AccessManager $access, PlanRepository $plans ) {
		$this->access = $access;
		$this->plans  = $plans;
	}

	public function register_hooks(): void {
		add_action( 'wp_nav_menu_item_custom_fields', array( $this, 'render_menu_item_field' ), 10, 2 );
		add_action( 'wp_update_nav_menu_item', array( $this, 'save_menu_item_field' ), 10, 2 );
		add_filter( 'wp_get_nav_menu_items', array( $this, 'filter_frontend_menu_items' ), 20 );
	}

	public function render_menu_item_field( int $item_id ): void {
		$val   = (string) get_post_meta( $item_id, self::META_KEY, true );
		$plans = $this->plans->all( array( 'status' => 'active' ) );
		?>
		<p class="field-kmbkmb-visibility description description-wide">
			<label for="edit-menu-item-kmbkmb-vis-<?php echo esc_attr( (string) $item_id ); ?>">
				<?php esc_html_e( 'KMBK Member Engine Visibility', 'kmbk-member-engine' ); ?><br />
				<select id="edit-menu-item-kmbkmb-vis-<?php echo esc_attr( (string) $item_id ); ?>" name="kmbkmb_menu_vis[<?php echo esc_attr( (string) $item_id ); ?>]" class="widefat">
					<option value="" <?php selected( $val, '' ); ?>><?php esc_html_e( 'Everyone', 'kmbk-member-engine' ); ?></option>
					<option value="logged_in" <?php selected( $val, 'logged_in' ); ?>><?php esc_html_e( 'Logged-In Users Only', 'kmbk-member-engine' ); ?></option>
					<option value="logged_out" <?php selected( $val, 'logged_out' ); ?>><?php esc_html_e( 'Logged-Out Visitors Only', 'kmbk-member-engine' ); ?></option>
					<option value="any_member" <?php selected( $val, 'any_member' ); ?>><?php esc_html_e( 'Any Active Member', 'kmbk-member-engine' ); ?></option>
					<option value="non_member" <?php selected( $val, 'non_member' ); ?>><?php esc_html_e( 'Non-Members Only', 'kmbk-member-engine' ); ?></option>
					<?php foreach ( $plans as $p ) : ?>
						<option value="plan:<?php echo esc_attr( (string) $p->id ); ?>" <?php selected( $val, 'plan:' . $p->id ); ?>>
							<?php
							printf(
								/* translators: %s: plan name */
								esc_html__( 'Plan Only: %s', 'kmbk-member-engine' ),
								esc_html( $p->name )
							);
							?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>
		</p>
		<?php
	}

	public function save_menu_item_field( int $menu_id, int $menu_item_db_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WordPress core verifies nav-menu nonce before firing hook.
		if ( ! isset( $_POST['kmbkmb_menu_vis'][ $menu_item_db_id ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw = sanitize_text_field( (string) wp_unslash( $_POST['kmbkmb_menu_vis'][ $menu_item_db_id ] ) );
		if ( '' === $raw ) {
			delete_post_meta( $menu_item_db_id, self::META_KEY );
		} else {
			update_post_meta( $menu_item_db_id, self::META_KEY, $raw );
		}
	}

	/**
	 * @param array<int, \WP_Post> $items Menu items.
	 * @return array<int, \WP_Post>
	 */
	public function filter_frontend_menu_items( array $items ): array {
		if ( is_admin() ) {
			return $items;
		}

		$user_id = get_current_user_id();
		$hidden  = array();
		$kept    = array();

		foreach ( $items as $item ) {
			$rule = (string) get_post_meta( (int) $item->ID, self::META_KEY, true );
			$show = true;

			if ( 'logged_in' === $rule ) {
				$show = $user_id > 0;
			} elseif ( 'logged_out' === $rule ) {
				$show = 0 === $user_id;
			} elseif ( 'any_member' === $rule ) {
				$show = $this->access->user_has_any_plan( $user_id );
			} elseif ( 'non_member' === $rule ) {
				$show = ! $this->access->user_has_any_plan( $user_id );
			} elseif ( 0 === strpos( $rule, 'plan:' ) ) {
				$pid  = absint( substr( $rule, 5 ) );
				$show = $pid > 0 && $this->access->user_has_any_plan( $user_id, array( $pid ) );
			}

			if ( ! $show || ( ! empty( $item->menu_item_parent ) && isset( $hidden[ (int) $item->menu_item_parent ] ) ) ) {
				$hidden[ (int) $item->ID ] = true;
				continue;
			}

			$kept[] = $item;
		}

		return $kept;
	}
}
