<?php
/**
 * Quantity-rules lab: the product fixture (SPEC §12). Run: wp eval-file products.php small|remove
 * Rule values are written straight to meta with SPEC §9's keys. Mirrored in tests/e2e/utils/lab.ts.
 *
 * | SKU       | Name                      | Rule / setup                                         |
 * | qrlab-01  | Lab box of 6              | min 6, max 60, step 6; no stock management           |
 * | qrlab-02  | Lab min 6, 4 in stock     | min 6; 4 in stock, backorders off                    |
 * | qrlab-03  | Lab step 6, 4 in stock    | step 6; 4 in stock, backorders off                   |
 * | qrlab-04  | Lab min 6, backorders     | min 6; 4 in stock, backorders allowed                |
 * | qrlab-05  | Lab max 50                | max 50                                               |
 * | qrlab-06  | Lab in boxes              | category Lab boxes                                   |
 * | qrlab-07  | Lab own min 2 in boxes    | min 2; category Lab boxes                            |
 * | qrlab-08  | Lab fours and sixes       | categories Lab fours, Lab sixes                      |
 * | qrlab-09  | Lab in child category     | category Lab child (parent Lab parent)               |
 * | qrlab-10  | Lab variable              | variable; min 6; Small blank, Large min 12           |
 * | qrlab-11  | Lab no rule               | none                                                 |
 * | qrlab-12  | Lab sold individually     | min 6; sold individually                             |
 * | qrlab-13  | Lab cannot be met         | min 10, max 11, step 6                               |
 * | qrlab-14  | Lab one and one           | min 1, step 1                                        |
 *
 * @package PerfqrLab
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'qrlab_term' ) ) {
	/** Find or create a product category; returns its id. */
	function qrlab_term( $name, $rule = array(), $parent = 0 ) {
		$found = term_exists( $name, 'product_cat' );
		if ( $found ) {
			$id = (int) ( is_array( $found ) ? $found['term_id'] : $found );
		} else {
			$made = wp_insert_term( $name, 'product_cat', array( 'parent' => $parent ) );
			$id   = (int) $made['term_id'];
		}
		foreach ( $rule as $key => $value ) {
			update_term_meta( $id, 'perfqr_' . $key, (string) $value );
		}
		return $id;
	}

	/** Remove every lab product (and variations) and category. */
	function qrlab_remove() {
		global $wpdb;
		$ids = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value LIKE 'qrlab-%'" ); // phpcs:ignore
		foreach ( $ids as $id ) {
			$product = wc_get_product( (int) $id );
			if ( $product ) {
				$product->delete( true );
			}
		}
		foreach ( array( 'Lab child', 'Lab parent', 'Lab boxes', 'Lab fours', 'Lab sixes' ) as $name ) {
			$term = term_exists( $name, 'product_cat' );
			if ( $term ) {
				wp_delete_term( is_array( $term ) ? $term['term_id'] : $term, 'product_cat' );
			}
		}
	}

	/** Create (or fetch by SKU) a product; returns it. */
	function qrlab_product( $sku, $name, $rule = array(), $cats = array(), $props = array() ) {
		$existing = wc_get_product_id_by_sku( $sku );
		if ( $existing ) {
			return wc_get_product( $existing );
		}
		$product = ! empty( $props['variable'] ) ? new WC_Product_Variable() : new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_sku( $sku );
		$product->set_status( 'publish' );
		$product->set_virtual( true );
		$product->set_regular_price( '10.00' );
		$product->set_category_ids( $cats );
		if ( isset( $props['stock'] ) ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $props['stock'] );
			$product->set_backorders( empty( $props['backorders'] ) ? 'no' : 'yes' );
		}
		if ( ! empty( $props['individually'] ) ) {
			$product->set_sold_individually( true );
		}
		if ( ! empty( $props['variable'] ) ) {
			$attribute = new WC_Product_Attribute();
			$attribute->set_name( 'Size' );
			$attribute->set_options( array( 'Small', 'Large' ) );
			$attribute->set_visible( true );
			$attribute->set_variation( true );
			$product->set_attributes( array( $attribute ) );
		}
		$product->save();
		foreach ( $rule as $key => $value ) {
			update_post_meta( $product->get_id(), '_perfqr_' . $key, (string) $value );
		}
		return $product;
	}

	/** Create a variation of a variable product with its own (maybe blank) rule. */
	function qrlab_variation( $parent, $size, $min ) {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'size' => $size ) );
		$variation->set_virtual( true );
		$variation->set_status( 'publish' );
		$variation->set_regular_price( '10.00' );
		$variation->save();
		update_post_meta( $variation->get_id(), '_perfqr_min', $min );
		return $variation;
	}
}

$qrlab_mode = isset( $args[0] ) ? $args[0] : 'small'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
if ( 'remove' === $qrlab_mode ) {
	qrlab_remove();
	return;
}

$qrlab_boxes  = qrlab_term( 'Lab boxes', array( 'min' => 4 ) );
$qrlab_fours  = qrlab_term( 'Lab fours', array( 'step' => 4 ) );
$qrlab_sixes  = qrlab_term( 'Lab sixes', array( 'step' => 6 ) );
$qrlab_parent = qrlab_term( 'Lab parent', array( 'min' => 4 ) );
$qrlab_child  = qrlab_term( 'Lab child', array(), $qrlab_parent );

$qrlab_made = array(
	'qrlab-01' => qrlab_product( 'qrlab-01', 'Lab box of 6', array( 'min' => 6, 'max' => 60, 'step' => 6 ) ),
	'qrlab-02' => qrlab_product( 'qrlab-02', 'Lab min 6, 4 in stock', array( 'min' => 6 ), array(), array( 'stock' => 4 ) ),
	'qrlab-03' => qrlab_product( 'qrlab-03', 'Lab step 6, 4 in stock', array( 'step' => 6 ), array(), array( 'stock' => 4 ) ),
	'qrlab-04' => qrlab_product( 'qrlab-04', 'Lab min 6, backorders', array( 'min' => 6 ), array(), array( 'stock' => 4, 'backorders' => true ) ),
	'qrlab-05' => qrlab_product( 'qrlab-05', 'Lab max 50', array( 'max' => 50 ) ),
	'qrlab-06' => qrlab_product( 'qrlab-06', 'Lab in boxes', array(), array( $qrlab_boxes ) ),
	'qrlab-07' => qrlab_product( 'qrlab-07', 'Lab own min 2 in boxes', array( 'min' => 2 ), array( $qrlab_boxes ) ),
	'qrlab-08' => qrlab_product( 'qrlab-08', 'Lab fours and sixes', array(), array( $qrlab_fours, $qrlab_sixes ) ),
	'qrlab-09' => qrlab_product( 'qrlab-09', 'Lab in child category', array(), array( $qrlab_child ) ),
	'qrlab-10' => qrlab_product( 'qrlab-10', 'Lab variable', array( 'min' => 6 ), array(), array( 'variable' => true ) ),
	'qrlab-11' => qrlab_product( 'qrlab-11', 'Lab no rule' ),
	'qrlab-12' => qrlab_product( 'qrlab-12', 'Lab sold individually', array( 'min' => 6 ), array(), array( 'individually' => true ) ),
	'qrlab-13' => qrlab_product( 'qrlab-13', 'Lab cannot be met', array( 'min' => 10, 'max' => 11, 'step' => 6 ) ),
	'qrlab-14' => qrlab_product( 'qrlab-14', 'Lab one and one', array( 'min' => 1, 'step' => 1 ) ),
);

$qrlab_out = array();
foreach ( $qrlab_made as $qrlab_sku => $qrlab_product ) {
	$qrlab_out[ $qrlab_sku ] = array(
		'id'  => $qrlab_product->get_id(),
		'url' => get_permalink( $qrlab_product->get_id() ),
	);
}

$qrlab_variable = $qrlab_made['qrlab-10'];
if ( ! $qrlab_variable->get_children() ) {
	qrlab_variation( $qrlab_variable, 'Small', '' );
	qrlab_variation( $qrlab_variable, 'Large', '12' );
	WC_Product_Variable::sync( $qrlab_variable->get_id() );
}
$qrlab_children = wc_get_product( $qrlab_variable->get_id() )->get_children();
$qrlab_out['qrlab-10-small'] = array( 'id' => (int) $qrlab_children[0], 'url' => get_permalink( $qrlab_variable->get_id() ) );
$qrlab_out['qrlab-10-large'] = array( 'id' => (int) $qrlab_children[1], 'url' => get_permalink( $qrlab_variable->get_id() ) );

echo wp_json_encode( $qrlab_out );
