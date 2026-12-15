<?php
/**
 * Cart logic: adds / removes free gifts automatically and makes them ₹0.
 *
 * @package AutoFreeGift
 */

defined( 'ABSPATH' ) || exit;

class AFG_Cart {

	/** Cart item key that marks a line as a free gift (value = rule id). */
	const KEY = '_afg_gift_rule';

	private static $instance = null;

	/** Prevents recursion while we add/remove gifts. */
	private $syncing = false;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Price handling.
		add_filter( 'woocommerce_get_cart_item_from_session', array( $this, 'restore_from_session' ), 20, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'zero_gift_prices' ), 9999 );

		// Extra safety: re-check gift lines whenever the cart is loaded, added to or shown.
		add_action( 'woocommerce_cart_loaded_from_session', array( $this, 'enforce_gift_lines' ), 999 );
		add_action( 'woocommerce_add_to_cart', array( $this, 'enforce_gift_lines' ), 999 );
		add_action( 'woocommerce_check_cart_items', array( $this, 'enforce_gift_lines' ), 999 );
		add_action( 'woocommerce_before_cart', array( $this, 'enforce_gift_lines' ), 1 );
		add_action( 'woocommerce_before_mini_cart', array( $this, 'enforce_gift_lines' ), 1 );
		add_action( 'woocommerce_before_checkout_form', array( $this, 'enforce_gift_lines' ), 1 );

		// Add / remove gifts whenever cart totals change (add to cart, qty update, coupon, removal, AJAX, blocks).
		add_action( 'woocommerce_after_calculate_totals', array( $this, 'sync_gifts' ), 20 );

		// Cart / mini-cart display.
		add_filter( 'woocommerce_cart_item_price', array( $this, 'free_price_html' ), 20, 2 );
		add_filter( 'woocommerce_cart_item_subtotal', array( $this, 'free_price_html' ), 20, 2 );
		add_filter( 'woocommerce_cart_item_quantity', array( $this, 'fixed_qty_html' ), 20, 3 );
		add_filter( 'woocommerce_widget_cart_item_quantity', array( $this, 'mini_cart_qty_html' ), 20, 3 );
		add_filter( 'woocommerce_cart_item_remove_link', array( $this, 'hide_remove_link' ), 20, 2 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'gift_item_data' ), 20, 2 );
		add_filter( 'woocommerce_store_api_product_quantity_editable', array( $this, 'blocks_qty_editable' ), 20, 3 );
		add_filter( 'woocommerce_stock_amount_cart_item', array( $this, 'lock_updated_qty' ), 9999, 2 );

		// Progress / success messages.
		add_action( 'woocommerce_before_cart', array( $this, 'print_progress_notice' ) );
		add_action( 'woocommerce_before_checkout_form', array( $this, 'print_progress_notice' ), 5 );

		// Order meta so the owner sees which line was the gift.
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'order_item_meta' ), 20, 4 );

		add_action( 'wp_enqueue_scripts', array( $this, 'front_styles' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	public static function is_gift( $cart_item ) {
		return ! empty( $cart_item[ self::KEY ] );
	}

	/**
	 * Cart amount used to check the offer limit. Gift lines are ₹0 so they never count.
	 */
	public function qualifying_total( $cart ) {
		$settings = AFG_Settings::get();
		$total    = (float) $cart->get_displayed_subtotal();

		if ( 'after_discount' === $settings['basis'] ) {
			$discount = (float) $cart->get_discount_total();
			if ( $cart->display_prices_including_tax() ) {
				$discount += (float) $cart->get_discount_tax();
			}
			$total -= $discount;
		}

		return max( 0, $total );
	}

	/**
	 * Total quantity of paid (non-gift) items in the cart.
	 */
	public function count_items( $cart ) {
		$count = 0;
		foreach ( $cart->get_cart() as $item ) {
			if ( ! self::is_gift( $item ) ) {
				$count += (int) $item['quantity'];
			}
		}
		return $count;
	}

	/**
	 * Quantity of paid items that match any of the given products / variations.
	 */
	public function count_trigger_products( $cart, $product_ids ) {
		$ids   = array_map( 'absint', (array) $product_ids );
		$count = 0;
		if ( ! $ids ) {
			return 0;
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( self::is_gift( $item ) ) {
				continue;
			}
			if ( in_array( (int) $item['product_id'], $ids, true ) || ( $item['variation_id'] && in_array( (int) $item['variation_id'], $ids, true ) ) ) {
				$count += (int) $item['quantity'];
			}
		}
		return $count;
	}

	/**
	 * Rules the cart currently qualifies for, keyed by rule id.
	 */
	public function eligible_rules( $cart ) {
		if ( ! AFG_Settings::is_enabled() ) {
			return array();
		}

		$total  = $this->qualifying_total( $cart );
		$amount = array();
		$other  = array();

		foreach ( AFG_Settings::active_rules() as $id => $rule ) {
			switch ( $rule['trigger'] ) {
				case 'items':
					if ( $this->count_items( $cart ) >= max( 1, (int) $rule['min_qty'] ) ) {
						$other[ $id ] = $rule;
					}
					break;

				case 'product':
					if ( $this->count_trigger_products( $cart, $rule['trigger_products'] ) >= max( 1, (int) $rule['min_qty'] ) ) {
						$other[ $id ] = $rule;
					}
					break;

				default: // amount.
					if ( (float) $rule['threshold'] > 0 && $total >= (float) $rule['threshold'] ) {
						$amount[ $id ] = $rule;
					}
			}
		}

		// "Biggest gift only" applies to amount offers: keep just the highest amount reached.
		if ( $amount && 'highest' === AFG_Settings::get()['mode'] ) {
			$amount = array_slice( $amount, -1, 1, true );
		}

		return $amount + $other;
	}

	private function gift_name( $rule ) {
		$product = wc_get_product( $rule['product_id'] );
		return $product ? $product->get_name() : '';
	}

	private function can_show_notices() {
		return function_exists( 'wc_add_notice' ) && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	}

	/* ------------------------------------------------------------------ */
	/* Prices                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Quantity the owner set for the offer this gift line belongs to.
	 */
	private function rule_qty( $cart_item ) {
		$rule = AFG_Settings::get_rule( $cart_item[ self::KEY ] );
		return $rule ? max( 1, (int) $rule['qty'] ) : 1;
	}

	public function restore_from_session( $cart_item, $values ) {
		if ( ! empty( $values[ self::KEY ] ) ) {
			$cart_item[ self::KEY ]   = $values[ self::KEY ];
			$cart_item['quantity']    = $this->rule_qty( $cart_item ); // Never trust a stored gift quantity.
			$cart_item['data']->set_price( 0 );
		}
		return $cart_item;
	}

	/**
	 * Keep exactly one line per offer, with exactly the quantity the owner set.
	 */
	public function enforce_gift_lines( $cart = null ) {
		static $running = false;
		if ( $running ) {
			return;
		}
		if ( ! ( $cart instanceof WC_Cart ) ) {
			$cart = ( function_exists( 'WC' ) && WC()->cart ) ? WC()->cart : null;
		}
		if ( ! $cart ) {
			return;
		}

		$running  = true;
		$seen     = array();
		$changed  = false;
		$contents = $cart->get_cart_contents();

		foreach ( $contents as $key => $item ) {
			if ( ! self::is_gift( $item ) ) {
				continue;
			}
			$rule_id = $item[ self::KEY ];
			if ( isset( $seen[ $rule_id ] ) ) {
				unset( $contents[ $key ] ); // Duplicate gift line.
				$changed = true;
				continue;
			}
			$seen[ $rule_id ] = true;

			$qty = $this->rule_qty( $item );
			if ( (int) $item['quantity'] !== $qty ) {
				$contents[ $key ]['quantity'] = $qty;
				$changed                      = true;
			}
		}

		if ( $changed ) {
			$cart->set_cart_contents( $contents );
			$cart->calculate_totals();
		}
		$running = false;
	}

	public function zero_gift_prices( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! self::is_gift( $item ) ) {
				continue;
			}
			$item['data']->set_price( 0 );

			// Lock the gift quantity to the owner's setting, whatever changed it.
			$qty = $this->rule_qty( $item );
			if ( (int) $item['quantity'] !== $qty ) {
				$cart->set_quantity( $key, $qty, false );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* Core: add / remove gifts                                           */
	/* ------------------------------------------------------------------ */

	public function sync_gifts( $cart ) {
		if ( $this->syncing ) {
			return;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		// Some themes/plugins calculate totals on a copy of the cart; only touch the real cart.
		if ( function_exists( 'WC' ) && WC()->cart && $cart !== WC()->cart ) {
			return;
		}

		$this->syncing = true;

		$eligible = $this->eligible_rules( $cart );
		$present  = array();
		$changed  = false;
		$added    = array();
		$removed  = array();

		// 1. Check gifts already in the cart.
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! self::is_gift( $item ) ) {
				continue;
			}

			$rule_id     = $item[ self::KEY ];
			$rule        = isset( $eligible[ $rule_id ] ) ? $eligible[ $rule_id ] : null;
			$item_pid    = $item['variation_id'] ? (int) $item['variation_id'] : (int) $item['product_id'];
			$is_wrong    = ! $rule || isset( $present[ $rule_id ] ) || (int) $rule['product_id'] !== $item_pid;

			if ( $is_wrong ) {
				$cart->remove_cart_item( $key );
				$changed = true;
				if ( ! $rule ) {
					$removed[] = $item['data']->get_name();
				}
				continue;
			}

			$present[ $rule_id ] = $key;

			// Customers can't change the gift quantity.
			if ( (int) $item['quantity'] !== (int) $rule['qty'] ) {
				$cart->set_quantity( $key, (int) $rule['qty'], false );
				$changed = true;
			}
		}

		// 2. Add missing gifts.
		foreach ( $eligible as $rule_id => $rule ) {
			if ( isset( $present[ $rule_id ] ) ) {
				continue;
			}
			$changed = true;
			if ( $this->add_gift( $cart, $rule ) ) {
				$added[] = $this->gift_name( $rule );
			}
		}

		if ( $changed ) {
			$cart->calculate_totals();
		}

		$this->syncing = false;

		if ( $this->can_show_notices() ) {
			foreach ( $added as $name ) {
				/* translators: %s: gift product name */
				wc_add_notice( sprintf( __( '🎁 %s has been added to your cart as a FREE gift!', 'auto-free-gift' ), esc_html( $name ) ), 'success' );
			}
			foreach ( $removed as $name ) {
				/* translators: %s: gift product name */
				wc_add_notice( sprintf( __( 'The free gift (%s) was removed because your cart no longer qualifies for the offer.', 'auto-free-gift' ), esc_html( $name ) ), 'notice' );
			}
		}
	}

	private function add_gift( $cart, $rule ) {
		$product = wc_get_product( $rule['product_id'] );
		if ( ! $product ) {
			return false;
		}

		$is_variation = $product->is_type( 'variation' );
		$product_id   = $is_variation ? $product->get_parent_id() : $product->get_id();
		$variation_id = $is_variation ? $product->get_id() : 0;
		$attributes   = $is_variation ? $product->get_variation_attributes() : array();
		$qty          = max( 1, (int) $rule['qty'] );

		// If this gift line already exists, fix its quantity instead of adding more
		// (WooCommerce's add_to_cart would otherwise increase the existing quantity).
		$cart_id  = $cart->generate_cart_id( $product_id, $variation_id, $attributes, array( self::KEY => $rule['id'] ) );
		$existing = $cart->find_product_in_cart( $cart_id );
		if ( $existing ) {
			$cart->set_quantity( $existing, $qty, false );
			return false; // Not newly added, so no "gift added" message.
		}

		try {
			$key = $cart->add_to_cart( $product_id, $qty, $variation_id, $attributes, array( self::KEY => $rule['id'] ) );
		} catch ( Exception $e ) {
			$key = false;
		}

		return (bool) $key;
	}

	/* ------------------------------------------------------------------ */
	/* Display                                                             */
	/* ------------------------------------------------------------------ */

	public function free_price_html( $html, $cart_item ) {
		if ( self::is_gift( $cart_item ) ) {
			return '<span class="afg-free">' . esc_html__( 'FREE', 'auto-free-gift' ) . '</span>';
		}
		return $html;
	}

	public function fixed_qty_html( $html, $cart_item_key, $cart_item = null ) {
		if ( null === $cart_item ) {
			$cart_item = WC()->cart->get_cart_item( $cart_item_key );
		}
		if ( $cart_item && self::is_gift( $cart_item ) ) {
			return '<span class="afg-qty">' . absint( $cart_item['quantity'] ) . '</span>';
		}
		return $html;
	}

	public function mini_cart_qty_html( $html, $cart_item, $cart_item_key ) {
		if ( self::is_gift( $cart_item ) ) {
			return '<span class="quantity">' . absint( $cart_item['quantity'] ) . ' &times; <span class="afg-free">' . esc_html__( 'FREE', 'auto-free-gift' ) . '</span></span>';
		}
		return $html;
	}

	public function hide_remove_link( $link, $cart_item_key ) {
		$item = WC()->cart ? WC()->cart->get_cart_item( $cart_item_key ) : null;
		if ( $item && self::is_gift( $item ) ) {
			return '';
		}
		return $link;
	}

	public function gift_item_data( $data, $cart_item ) {
		if ( self::is_gift( $cart_item ) ) {
			$rule  = AFG_Settings::get_rule( $cart_item[ self::KEY ] );
			$label = ( $rule && ! empty( $rule['label'] ) ) ? $rule['label'] : __( 'Free gift offer', 'auto-free-gift' );
			$data[] = array(
				'key'   => __( '🎁 Free gift', 'auto-free-gift' ),
				'value' => esc_html( $label ),
			);
		}
		return $data;
	}

	/**
	 * Ignore quantity changes sent for a gift line from the cart form / theme AJAX.
	 */
	public function lock_updated_qty( $quantity, $cart_item_key ) {
		$item = WC()->cart ? WC()->cart->get_cart_item( $cart_item_key ) : null;
		if ( $item && self::is_gift( $item ) ) {
			return $this->rule_qty( $item );
		}
		return $quantity;
	}

	public function blocks_qty_editable( $editable, $product, $cart_item = null ) {
		if ( is_array( $cart_item ) && self::is_gift( $cart_item ) ) {
			return false;
		}
		return $editable;
	}

	public function print_progress_notice() {
		$settings = AFG_Settings::get();
		if ( 'yes' !== $settings['enabled'] || 'yes' !== $settings['show_progress'] || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}

		$total    = $this->qualifying_total( WC()->cart );
		$eligible = $this->eligible_rules( WC()->cart );

		// Next amount offer not reached yet.
		$next = null;
		foreach ( AFG_Settings::active_rules() as $rule ) {
			if ( 'amount' === $rule['trigger'] && (float) $rule['threshold'] > $total ) {
				$next = $rule;
				break;
			}
		}

		if ( $eligible ) {
			$names = array_map( array( $this, 'gift_name' ), $eligible );
			$msg   = str_replace(
				array( '{gift}', '{amount}', '{threshold}' ),
				array( '<strong>' . esc_html( implode( ', ', $names ) ) . '</strong>', '', '' ),
				wp_kses_post( $settings['qualified_text'] )
			);
			wc_print_notice( $msg, 'success' );
		}

		if ( $next ) {
			$msg = str_replace(
				array( '{amount}', '{gift}', '{threshold}' ),
				array(
					'<strong>' . wc_price( (float) $next['threshold'] - $total ) . '</strong>',
					'<strong>' . esc_html( $this->gift_name( $next ) ) . '</strong>',
					wc_price( (float) $next['threshold'] ),
				),
				wp_kses_post( $settings['progress_text'] )
			);
			wc_print_notice( $msg, 'notice' );
		}
	}

	public function order_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( self::is_gift( $values ) ) {
			$item->add_meta_data( __( 'Free gift', 'auto-free-gift' ), __( 'Yes', 'auto-free-gift' ), true );
			$item->add_meta_data( '_afg_rule_id', $values[ self::KEY ], true );
		}
	}

	public function front_styles() {
		if ( ! function_exists( 'is_cart' ) ) {
			return;
		}
		wp_register_style( 'afg-front', false, array(), AFG_VERSION );
		wp_enqueue_style( 'afg-front' );
		wp_add_inline_style( 'afg-front', '.afg-free{color:#2e7d32;font-weight:700;letter-spacing:.5px}' );
	}
}
