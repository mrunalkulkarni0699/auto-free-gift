<?php
/**
 * Admin screen: WooCommerce → Free Gift.
 *
 * @package AutoFreeGift
 */

defined( 'ABSPATH' ) || exit;

class AFG_Admin {

	const PAGE = 'afg-free-gift';

	private static $instance = null;
	private $hook = '';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_afg_save', array( $this, 'save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AFG_FILE ), array( $this, 'action_links' ) );
	}

	public function menu() {
		$this->hook = add_submenu_page(
			'woocommerce',
			__( 'Free Gift Offers', 'auto-free-gift' ),
			__( 'Free Gift', 'auto-free-gift' ),
			'manage_woocommerce',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'auto-free-gift' ) . '</a>' );
		return $links;
	}

	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'afg-admin', AFG_URL . 'assets/admin.css', array(), AFG_VERSION );
		wp_enqueue_script( 'afg-admin', AFG_URL . 'assets/admin.js', array( 'jquery', 'wc-enhanced-select' ), AFG_VERSION, true );
	}

	/* ------------------------------------------------------------------ */
	/* Save                                                                */
	/* ------------------------------------------------------------------ */

	public function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'auto-free-gift' ) );
		}
		check_admin_referer( 'afg_save_settings' );

		$post    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$skipped = 0;

		$settings = array(
			'enabled'        => ! empty( $post['enabled'] ) ? 'yes' : 'no',
			'mode'           => ( isset( $post['mode'] ) && 'all' === $post['mode'] ) ? 'all' : 'highest',
			'basis'          => ( isset( $post['basis'] ) && 'before_discount' === $post['basis'] ) ? 'before_discount' : 'after_discount',
			'show_progress'  => ! empty( $post['show_progress'] ) ? 'yes' : 'no',
			'progress_text'  => isset( $post['progress_text'] ) ? sanitize_text_field( $post['progress_text'] ) : '',
			'qualified_text' => isset( $post['qualified_text'] ) ? sanitize_text_field( $post['qualified_text'] ) : '',
			'rules'          => array(),
		);

		$defaults = AFG_Settings::defaults();
		if ( '' === $settings['progress_text'] ) {
			$settings['progress_text'] = $defaults['progress_text'];
		}
		if ( '' === $settings['qualified_text'] ) {
			$settings['qualified_text'] = $defaults['qualified_text'];
		}

		$raw_rules = isset( $post['rules'] ) && is_array( $post['rules'] ) ? $post['rules'] : array();

		foreach ( $raw_rules as $raw ) {
			$trigger          = isset( $raw['trigger'] ) && in_array( $raw['trigger'], array( 'amount', 'product', 'items' ), true ) ? $raw['trigger'] : 'amount';
			$threshold        = isset( $raw['threshold'] ) ? (float) wc_format_decimal( $raw['threshold'] ) : 0;
			$product_id       = isset( $raw['product_id'] ) ? absint( $raw['product_id'] ) : 0;
			$trigger_products = isset( $raw['trigger_products'] ) ? array_values( array_filter( array_map( 'absint', (array) $raw['trigger_products'] ) ) ) : array();
			$min_qty          = max( 1, isset( $raw['min_qty'] ) ? absint( $raw['min_qty'] ) : 1 );

			$valid = (bool) $product_id;
			if ( 'amount' === $trigger && $threshold <= 0 ) {
				$valid = false;
			}
			if ( 'product' === $trigger && ! $trigger_products ) {
				$valid = false;
			}

			if ( ! $valid ) {
				$skipped++;
				continue;
			}

			$id = isset( $raw['id'] ) ? sanitize_key( $raw['id'] ) : '';
			if ( '' === $id ) {
				$id = 'r' . strtolower( wp_generate_password( 8, false, false ) );
			}

			$settings['rules'][] = array(
				'id'         => $id,
				'enabled'    => ! empty( $raw['enabled'] ) ? 'yes' : 'no',
				'label'            => isset( $raw['label'] ) ? sanitize_text_field( $raw['label'] ) : '',
				'trigger'          => $trigger,
				'threshold'        => 'amount' === $trigger ? $threshold : 0,
				'trigger_products' => 'product' === $trigger ? $trigger_products : array(),
				'min_qty'          => $min_qty,
				'product_id'       => $product_id,
				'qty'        => max( 1, isset( $raw['qty'] ) ? absint( $raw['qty'] ) : 1 ),
				'start'      => $this->clean_date( isset( $raw['start'] ) ? $raw['start'] : '' ),
				'end'        => $this->clean_date( isset( $raw['end'] ) ? $raw['end'] : '' ),
			);
		}

		update_option( AFG_Settings::OPTION, $settings );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::PAGE,
					'updated' => 1,
					'skipped' => $skipped,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	private function clean_date( $value ) {
		$value = trim( (string) $value );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches ) ) {
			return '';
		}
		return checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ? $value : '';
	}

	/* ------------------------------------------------------------------ */
	/* Render                                                              */
	/* ------------------------------------------------------------------ */

	public function render() {
		$s = AFG_Settings::get();
		?>
		<div class="wrap afg-wrap">
			<h1><?php esc_html_e( 'Free Gift Offers', 'auto-free-gift' ); ?></h1>

			<?php if ( ! empty( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Free gift settings saved.', 'auto-free-gift' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! empty( $_GET['skipped'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-warning is-dismissible"><p>
					<?php
					/* translators: %d: number of rows */
					printf( esc_html__( '%d offer row(s) were not saved because the gift product, amount or "buy" products were missing.', 'auto-free-gift' ), absint( $_GET['skipped'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
					?>
				</p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="afg_save" />
				<?php wp_nonce_field( 'afg_save_settings' ); ?>

				<h2><?php esc_html_e( 'General', 'auto-free-gift' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Enable free gifts', 'auto-free-gift' ); ?></th>
						<td><label><input type="checkbox" name="enabled" value="yes" <?php checked( $s['enabled'], 'yes' ); ?> /> <?php esc_html_e( 'Turn the free gift feature on', 'auto-free-gift' ); ?></label></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'When several offers are reached', 'auto-free-gift' ); ?></th>
						<td>
							<select name="mode">
								<option value="highest" <?php selected( $s['mode'], 'highest' ); ?>><?php esc_html_e( 'Give only the biggest gift reached', 'auto-free-gift' ); ?></option>
								<option value="all" <?php selected( $s['mode'], 'all' ); ?>><?php esc_html_e( 'Give every gift reached', 'auto-free-gift' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Applies to cart-amount offers. Example: offers at ₹5,000 and ₹10,000 — a ₹12,000 cart gets only the ₹10,000 gift, or both gifts. "Buy a product" and "number of items" offers are always given when their condition is met.', 'auto-free-gift' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Cart amount to check', 'auto-free-gift' ); ?></th>
						<td>
							<select name="basis">
								<option value="after_discount" <?php selected( $s['basis'], 'after_discount' ); ?>><?php esc_html_e( 'Subtotal after coupon discounts', 'auto-free-gift' ); ?></option>
								<option value="before_discount" <?php selected( $s['basis'], 'before_discount' ); ?>><?php esc_html_e( 'Subtotal before coupon discounts', 'auto-free-gift' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Shipping is never counted. The gift itself is ₹0 so it never counts either.', 'auto-free-gift' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Cart messages', 'auto-free-gift' ); ?></th>
						<td>
							<label><input type="checkbox" name="show_progress" value="yes" <?php checked( $s['show_progress'], 'yes' ); ?> /> <?php esc_html_e( 'Show "add ₹X more" and "gift unlocked" messages on cart and checkout', 'auto-free-gift' ); ?></label>
							<p><input type="text" class="large-text" name="progress_text" value="<?php echo esc_attr( $s['progress_text'] ); ?>" /></p>
							<p><input type="text" class="large-text" name="qualified_text" value="<?php echo esc_attr( $s['qualified_text'] ); ?>" /></p>
							<p class="description"><?php esc_html_e( 'Placeholders: {amount} = amount still needed, {gift} = gift name, {threshold} = offer amount.', 'auto-free-gift' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Gift offers', 'auto-free-gift' ); ?></h2>
				<p class="description"><?php esc_html_e( 'For each offer choose the condition: cart amount (e.g. ₹5,000 or more), buying specific products, or buying a minimum number of items (set 1 to give a gift with every order). The gift is added automatically when the condition is met and removed if it no longer is. Leave dates empty to run the offer until you switch it off.', 'auto-free-gift' ); ?></p>

				<table class="widefat afg-rules">
					<thead>
						<tr>
							<th class="afg-col-on"><?php esc_html_e( 'On', 'auto-free-gift' ); ?></th>
							<th><?php esc_html_e( 'Offer name', 'auto-free-gift' ); ?></th>
							<th class="afg-col-cond"><?php esc_html_e( 'Customer gets the gift when…', 'auto-free-gift' ); ?></th>
							<th class="afg-col-gift"><?php esc_html_e( 'Free gift product', 'auto-free-gift' ); ?></th>
							<th class="afg-col-qty"><?php esc_html_e( 'Qty', 'auto-free-gift' ); ?></th>
							<th class="afg-col-date"><?php esc_html_e( 'Start date', 'auto-free-gift' ); ?></th>
							<th class="afg-col-date"><?php esc_html_e( 'End date', 'auto-free-gift' ); ?></th>
							<th><?php esc_html_e( 'Status', 'auto-free-gift' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody id="afg-rules-body">
						<?php
						foreach ( (array) $s['rules'] as $i => $rule ) {
							$this->render_row( 'e' . $i, $rule );
						}
						?>
					</tbody>
				</table>
				<p><button type="button" class="button" id="afg-add-rule">+ <?php esc_html_e( 'Add gift offer', 'auto-free-gift' ); ?></button></p>

				<?php submit_button( __( 'Save settings', 'auto-free-gift' ) ); ?>
			</form>

			<script type="text/html" id="afg-rule-template">
				<?php $this->render_row( '{{i}}', array() ); ?>
			</script>
		</div>
		<?php
	}

	private function render_row( $index, $rule ) {
		$rule     = wp_parse_args( $rule, AFG_Settings::rule_defaults() );
		$name     = 'rules[' . $index . ']';
		$product  = $rule['product_id'] ? wc_get_product( $rule['product_id'] ) : null;
		$currency = html_entity_decode( get_woocommerce_currency_symbol() );
		$trigger  = $rule['trigger'];

		$status_labels = array(
			'active'      => __( 'Running', 'auto-free-gift' ),
			'disabled'    => __( 'Off', 'auto-free-gift' ),
			'scheduled'   => __( 'Starts later', 'auto-free-gift' ),
			'expired'     => __( 'Ended', 'auto-free-gift' ),
			'unavailable' => __( 'Gift out of stock / not purchasable', 'auto-free-gift' ),
		);
		$status = $rule['id'] ? AFG_Settings::rule_status( $rule ) : '';
		?>
		<tr class="afg-rule">
			<td class="afg-col-on">
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( $rule['id'] ); ?>" />
				<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="yes" <?php checked( $rule['enabled'], 'yes' ); ?> />
			</td>
			<td><input type="text" class="widefat" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $rule['label'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Diwali offer', 'auto-free-gift' ); ?>" /></td>
			<td class="afg-col-cond">
				<select class="afg-trigger widefat" name="<?php echo esc_attr( $name ); ?>[trigger]">
					<option value="amount" <?php selected( $trigger, 'amount' ); ?>><?php esc_html_e( 'Cart amount reaches…', 'auto-free-gift' ); ?></option>
					<option value="product" <?php selected( $trigger, 'product' ); ?>><?php esc_html_e( 'Customer buys a specific product', 'auto-free-gift' ); ?></option>
					<option value="items" <?php selected( $trigger, 'items' ); ?>><?php esc_html_e( 'Customer buys any products (number of items)', 'auto-free-gift' ); ?></option>
				</select>

				<div class="afg-cond afg-cond-amount">
					<label><?php /* translators: %s currency symbol */ printf( esc_html__( 'Minimum amount (%s)', 'auto-free-gift' ), esc_html( $currency ) ); ?>
						<input type="number" class="widefat" min="0" step="0.01" name="<?php echo esc_attr( $name ); ?>[threshold]" value="<?php echo $rule['threshold'] ? esc_attr( $rule['threshold'] ) : ''; ?>" placeholder="5000" />
					</label>
				</div>

				<div class="afg-cond afg-cond-product">
					<label><?php esc_html_e( 'Products to buy (any of these)', 'auto-free-gift' ); ?></label>
					<select class="wc-product-search" multiple="multiple" style="width:100%" name="<?php echo esc_attr( $name ); ?>[trigger_products][]" data-placeholder="<?php esc_attr_e( 'Search for products…', 'auto-free-gift' ); ?>" data-action="woocommerce_json_search_products_and_variations">
						<?php
						foreach ( (array) $rule['trigger_products'] as $tp_id ) {
							$tp = wc_get_product( $tp_id );
							if ( $tp ) {
								echo '<option value="' . esc_attr( $tp->get_id() ) . '" selected="selected">' . esc_html( wp_strip_all_tags( $tp->get_formatted_name() ) ) . '</option>';
							}
						}
						?>
					</select>
				</div>

				<div class="afg-cond afg-cond-product afg-cond-items">
					<label><?php esc_html_e( 'Minimum quantity bought', 'auto-free-gift' ); ?>
						<input type="number" class="small-text" min="1" step="1" name="<?php echo esc_attr( $name ); ?>[min_qty]" value="<?php echo esc_attr( max( 1, (int) $rule['min_qty'] ) ); ?>" />
					</label>
					<p class="description afg-cond afg-cond-items"><?php esc_html_e( '1 = every order gets the gift, even with just one product.', 'auto-free-gift' ); ?></p>
				</div>
			</td>
			<td class="afg-col-gift">
				<select class="wc-product-search afg-product" style="width:100%" name="<?php echo esc_attr( $name ); ?>[product_id]" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'auto-free-gift' ); ?>" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true">
					<?php if ( $product ) : ?>
						<option value="<?php echo esc_attr( $product->get_id() ); ?>" selected="selected"><?php echo esc_html( wp_strip_all_tags( $product->get_formatted_name() ) ); ?></option>
					<?php endif; ?>
				</select>
			</td>
			<td class="afg-col-qty"><input type="number" class="widefat" min="1" step="1" name="<?php echo esc_attr( $name ); ?>[qty]" value="<?php echo esc_attr( $rule['qty'] ); ?>" /></td>
			<td class="afg-col-date"><input type="date" name="<?php echo esc_attr( $name ); ?>[start]" value="<?php echo esc_attr( $rule['start'] ); ?>" /></td>
			<td class="afg-col-date"><input type="date" name="<?php echo esc_attr( $name ); ?>[end]" value="<?php echo esc_attr( $rule['end'] ); ?>" /></td>
			<td><?php if ( $status ) : ?><span class="afg-status afg-status-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $status_labels[ $status ] ); ?></span><?php endif; ?></td>
			<td><button type="button" class="button-link-delete afg-remove-rule" aria-label="<?php esc_attr_e( 'Remove offer', 'auto-free-gift' ); ?>">&times;</button></td>
		</tr>
		<?php
	}
}
