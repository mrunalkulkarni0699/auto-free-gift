<?php
/**
 * Settings storage and rule helpers.
 *
 * @package AutoFreeGift
 */

defined( 'ABSPATH' ) || exit;

class AFG_Settings {

	const OPTION = 'afg_settings';

	/**
	 * Default settings.
	 */
	public static function defaults() {
		return array(
			'enabled'        => 'yes',
			'mode'           => 'highest',        // highest | all.
			'basis'          => 'after_discount', // after_discount | before_discount.
			'show_progress'  => 'yes',
			'progress_text'  => 'Add {amount} more to your cart and get a FREE {gift}!',
			'qualified_text' => 'Congratulations! A FREE {gift} has been added to your cart.',
			'rules'          => array(),
		);
	}

	/**
	 * Default values for one offer.
	 *
	 * trigger: amount  = cart amount reaches threshold
	 *          product = customer buys min_qty of any of trigger_products
	 *          items   = customer buys min_qty items in total (1 = any purchase)
	 */
	public static function rule_defaults() {
		return array(
			'id'               => '',
			'enabled'          => 'yes',
			'label'            => '',
			'trigger'          => 'amount',
			'threshold'        => '',
			'trigger_products' => array(),
			'min_qty'          => 1,
			'product_id'       => 0,
			'qty'              => 1,
			'start'            => '',
			'end'              => '',
		);
	}

	/**
	 * All settings merged with defaults.
	 */
	public static function get() {
		$saved    = get_option( self::OPTION, array() );
		$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );

		$rules = array();
		foreach ( (array) $settings['rules'] as $rule ) {
			$rules[] = wp_parse_args( (array) $rule, self::rule_defaults() );
		}
		$settings['rules'] = $rules;

		return $settings;
	}

	public static function is_enabled() {
		$s = self::get();
		return 'yes' === $s['enabled'];
	}

	/**
	 * Status of a single rule: active | disabled | scheduled | expired | unavailable.
	 */
	public static function rule_status( $rule ) {
		if ( empty( $rule['enabled'] ) || 'yes' !== $rule['enabled'] ) {
			return 'disabled';
		}

		$today = current_time( 'Y-m-d' );
		if ( ! empty( $rule['start'] ) && $today < $rule['start'] ) {
			return 'scheduled';
		}
		if ( ! empty( $rule['end'] ) && $today > $rule['end'] ) {
			return 'expired';
		}

		$product = wc_get_product( $rule['product_id'] );
		if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() || ! $product->has_enough_stock( (int) $rule['qty'] ) ) {
			return 'unavailable';
		}

		return 'active';
	}

	/**
	 * Rules that are currently running, sorted by amount (lowest first).
	 */
	public static function active_rules() {
		$settings = self::get();
		$rules    = array();

		foreach ( (array) $settings['rules'] as $rule ) {
			if ( 'active' === self::rule_status( $rule ) ) {
				$rules[ $rule['id'] ] = $rule;
			}
		}

		uasort(
			$rules,
			function ( $a, $b ) {
				return (float) $a['threshold'] <=> (float) $b['threshold'];
			}
		);

		return $rules;
	}

	/**
	 * Find any saved rule by id (active or not).
	 */
	public static function get_rule( $id ) {
		foreach ( (array) self::get()['rules'] as $rule ) {
			if ( isset( $rule['id'] ) && $rule['id'] === $id ) {
				return $rule;
			}
		}
		return null;
	}
}
