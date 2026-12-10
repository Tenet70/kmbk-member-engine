<?php
/**
 * Admin Bulk Access Rules Page (Lock Categories, Tags, Post Types, or URL Wildcards).
 *
 * @package KMBKMemberEngine\Admin
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Admin;

use KMBKMemberEngine\Database\AccessRuleRepository;
use KMBKMemberEngine\Database\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AccessRulesPage {

	private PlanRepository $plans;
	private AccessRuleRepository $rules;

	public function __construct( PlanRepository $plans, AccessRuleRepository $rules ) {
		$this->plans = $plans;
		$this->rules = $rules;
	}

	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if (
			isset( $_GET['page'], $_GET['action'], $_GET['rule_id'], $_GET['_wpnonce'] )
			&& 'kmbk-member-engine-rules' === $_GET['page']
			&& 'delete' === $_GET['action']
		) {
			$rule_id = absint( $_GET['rule_id'] );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'kmbkmb_delete_rule_' . $rule_id ) ) {
				$this->rules->delete( $rule_id );
				wp_safe_redirect( add_query_arg( array( 'page' => 'kmbk-member-engine-rules', 'kmbkmb_msg' => 'deleted' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		if ( empty( $_POST['kmbkmb_save_rule_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmb_save_rule_nonce'] ) ), 'kmbkmb_save_rule' ) ) {
			return;
		}

		$plan_ids = isset( $_POST['plan_ids'] ) && is_array( $_POST['plan_ids'] )
			? array_map( 'absint', wp_unslash( $_POST['plan_ids'] ) )
			: array();

		$this->rules->create(
			array(
				'name'         => sanitize_text_field( (string) wp_unslash( $_POST['name'] ?? '' ) ),
				'rule_type'    => sanitize_key( (string) wp_unslash( $_POST['rule_type'] ?? 'category' ) ),
				'target_value' => sanitize_text_field( (string) wp_unslash( $_POST['target_value'] ?? '' ) ),
				'access_mode'  => sanitize_key( (string) wp_unslash( $_POST['access_mode'] ?? 'plans' ) ),
				'plan_ids'     => $plan_ids,
				'action'       => sanitize_key( (string) wp_unslash( $_POST['restrict_action'] ?? 'paywall' ) ),
				'redirect_url' => esc_url_raw( (string) wp_unslash( $_POST['redirect_url'] ?? '' ) ),
				'drip_days'    => absint( $_POST['drip_days'] ?? 0 ),
			)
		);

		wp_safe_redirect( add_query_arg( array( 'page' => 'kmbk-member-engine-rules', 'kmbkmb_msg' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function render(): void {
		$rules       = $this->rules->all();
		$plans       = $this->plans->all( array( 'status' => 'active' ) );
		$plans_by_id = array();
		foreach ( $plans as $p ) {
			$plans_by_id[ $p->id ] = $p->name;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = sanitize_key( (string) wp_unslash( $_GET['kmbkmb_msg'] ?? '' ) );
		?>
		<div class="wrap kmbkmb-admin-wrap">
			<?php
			AdminMenu::render_brand_header(
				__( 'Bulk Access Rules', 'kmbk-member-engine' ),
				__( 'Automatically protect entire Categories, Tags, Custom Post Types, or URL patterns in one rule.', 'kmbk-member-engine' )
			);
			?>

			<?php if ( 'saved' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Access rule created.', 'kmbk-member-engine' ); ?></p></div>
			<?php elseif ( 'deleted' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Access rule deleted.', 'kmbk-member-engine' ); ?></p></div>
			<?php endif; ?>

			<div class="kmbkmb-admin-panel" style="margin-bottom:20px;">
				<h2><?php esc_html_e( 'Create New Access Rule', 'kmbk-member-engine' ); ?></h2>
				<form method="post">
					<?php wp_nonce_field( 'kmbkmb_save_rule', 'kmbkmb_save_rule_nonce' ); ?>
					<table class="form-table">
						<tr>
							<th><label for="kmbkmb_rule_name"><?php esc_html_e( 'Rule Name', 'kmbk-member-engine' ); ?></label></th>
							<td><input type="text" id="kmbkmb_rule_name" name="name" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Lock Premium Articles', 'kmbk-member-engine' ); ?>" required /></td>
						</tr>
						<tr>
							<th><label for="kmbkmb_rule_type"><?php esc_html_e( 'Protect Content By', 'kmbk-member-engine' ); ?></label></th>
							<td>
								<select id="kmbkmb_rule_type" name="rule_type">
									<option value="category"><?php esc_html_e( 'Post Category (slug or name)', 'kmbk-member-engine' ); ?></option>
									<option value="tag"><?php esc_html_e( 'Post Tag (slug or name)', 'kmbk-member-engine' ); ?></option>
									<option value="post_type"><?php esc_html_e( 'Custom Post Type (slug, e.g. course)', 'kmbk-member-engine' ); ?></option>
									<option value="url_pattern"><?php esc_html_e( 'URL Path Wildcard (e.g. /members/*)', 'kmbk-member-engine' ); ?></option>
								</select>
								<input type="text" name="target_value" class="regular-text" placeholder="<?php esc_attr_e( 'premium  or  /members/*', 'kmbk-member-engine' ); ?>" required style="margin-left:8px;" />
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Allowed Members', 'kmbk-member-engine' ); ?></th>
							<td>
								<select name="access_mode" style="margin-bottom:8px;">
									<option value="plans"><?php esc_html_e( 'Specific Plans (checked below)', 'kmbk-member-engine' ); ?></option>
									<option value="any_member"><?php esc_html_e( 'Any Active Member', 'kmbk-member-engine' ); ?></option>
									<option value="logged_in"><?php esc_html_e( 'Any Logged-In User', 'kmbk-member-engine' ); ?></option>
								</select>
								<div>
									<?php foreach ( $plans as $p ) : ?>
										<label style="display:inline-block;margin-right:14px;">
											<input type="checkbox" name="plan_ids[]" value="<?php echo esc_attr( (string) $p->id ); ?>" />
											<?php echo esc_html( $p->name ); ?>
										</label>
									<?php endforeach; ?>
								</div>
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'When Unauthorized', 'kmbk-member-engine' ); ?></th>
							<td>
								<select name="restrict_action">
									<option value="paywall"><?php esc_html_e( 'Show Join / Paywall Box', 'kmbk-member-engine' ); ?></option>
									<option value="teaser"><?php esc_html_e( 'Show Teaser + Paywall Box', 'kmbk-member-engine' ); ?></option>
									<option value="redirect_login"><?php esc_html_e( 'Redirect to Login Page', 'kmbk-member-engine' ); ?></option>
									<option value="redirect"><?php esc_html_e( 'Redirect to Pricing / Custom URL', 'kmbk-member-engine' ); ?></option>
								</select>
								<input type="url" name="redirect_url" class="regular-text" placeholder="<?php esc_attr_e( 'Optional custom redirect URL', 'kmbk-member-engine' ); ?>" style="margin-left:8px;" />
							</td>
						</tr>
						<?php if ( kmbk_member_engine()->is_pro() ) : ?>
							<tr>
								<th><label for="kmbkmb_rule_drip"><?php esc_html_e( 'Content Drip Delay (Days, Pro)', 'kmbk-member-engine' ); ?></label></th>
								<td>
									<input type="number" id="kmbkmb_rule_drip" name="drip_days" min="0" value="0" style="width:90px;" />
									<span class="description"><?php esc_html_e( '0 = unlock immediately; e.g. 14 = unlock 14 days after member joins.', 'kmbk-member-engine' ); ?></span>
								</td>
							</tr>
						<?php endif; ?>
					</table>
					<?php submit_button( __( 'Add Access Rule', 'kmbk-member-engine' ) ); ?>
				</form>
			</div>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Rule Name', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Target', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Access Requirement', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Action', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Drip', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Manage', 'kmbk-member-engine' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rules ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'No bulk access rules configured yet.', 'kmbk-member-engine' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $rules as $r ) : ?>
							<?php
							$pnames = array();
							foreach ( $r->plan_ids as $pid ) {
								if ( isset( $plans_by_id[ $pid ] ) ) {
									$pnames[] = $plans_by_id[ $pid ];
								}
							}
							$req_lbl = 'plans' === $r->access_mode ? ( ! empty( $pnames ) ? implode( ', ', $pnames ) : __( 'Selected Plans', 'kmbk-member-engine' ) ) : ucfirst( str_replace( '_', ' ', (string) $r->access_mode ) );
							?>
							<tr>
								<td><strong><?php echo esc_html( (string) $r->name ); ?></strong></td>
								<td><code><?php echo esc_html( $r->rule_type . ': ' . $r->target_value ); ?></code></td>
								<td><?php echo esc_html( $req_lbl ); ?></td>
								<td><?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) $r->action ) ) ); ?></td>
								<td><?php echo (int) $r->drip_days > 0 ? esc_html( $r->drip_days . 'd' ) : '&mdash;'; ?></td>
								<td>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=kmbk-member-engine-rules&action=delete&rule_id=' . $r->id ), 'kmbkmb_delete_rule_' . $r->id ) ); ?>" style="color:#b91c1c;" onclick="return confirm('<?php echo esc_js( __( 'Delete this access rule?', 'kmbk-member-engine' ) ); ?>');">
										<?php esc_html_e( 'Delete', 'kmbk-member-engine' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
