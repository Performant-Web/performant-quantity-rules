<?php
/**
 * Finds quantity rules that cannot be met, and says so in the editor and in Site Health (SPEC §9, F8).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Admin;

use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\Store;

/**
 * Detection is problems() and term_problems(); the rest only shows the result.
 */
final class RuleChecker {

	public const GUIDE_URL = 'https://performantweb.com/guides/quantity-rules/rules-that-cannot-be-met/';

	private const TEST_ID    = 'perfqr_unmeetable_rules';
	private const CHECK_CAP  = 500;
	private const LIST_LIMIT = 20;

	/**
	 * Hook the editor notice and the Site Health test. Called from Plugin::boot() in the admin only.
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render_notice' ) );
		add_filter( 'site_status_tests', array( self::class, 'add_test' ) );
	}

	/**
	 * What stops a product's rule from being met as set.
	 *
	 * @param \WC_Product $product The product or variation.
	 * @return array<string, string> Code => message.
	 */
	public static function problems( \WC_Product $product ): array {
		$rules = Resolver::rules( $product );
		$min   = $rules['min'];
		$step  = $rules['step'];

		if ( $product->is_sold_individually() ) {
			if ( ( $min ?? 1 ) > 1 || ( $step ?? 1 ) > 1 ) {
				return array(
					'sold_individually' => __( 'This product is sold individually, so its quantity rule has no effect. Turn off Sold individually or clear the rule.', 'performant-quantity-rules-for-woocommerce' ),
				);
			}
			return array();
		}

		$found = self::rule_problems( $rules );

		$stock = $product->managing_stock() && ! $product->backorders_allowed() ? $product->get_stock_quantity() : null;
		if ( null !== $stock && $stock > 0 ) {
			if ( null !== $min && $stock < $min ) {
				$found['min_above_stock'] = __( 'The minimum is higher than the stock, so the stock decides. Add stock, allow backorders or lower the minimum.', 'performant-quantity-rules-for-woocommerce' );
			}
			if ( null !== $step && $stock < $step ) {
				$found['step_above_stock'] = __( 'The multiple is higher than the stock, so the stock decides. Add stock, allow backorders or lower the multiple.', 'performant-quantity-rules-for-woocommerce' );
			}
		}
		return $found;
	}

	/**
	 * The problems in a category's own three values.
	 *
	 * @param int $term_id The product category's term id.
	 * @return array<string, string> Code => message.
	 */
	public static function term_problems( int $term_id ): array {
		return self::rule_problems( Store::term( $term_id ) );
	}

	/**
	 * The problems that need only min, max and step.
	 *
	 * @param array<string, int|null> $rules The rule.
	 * @return array<string, string>
	 */
	private static function rule_problems( array $rules ): array {
		$min  = $rules['min'] ?? null;
		$max  = $rules['max'] ?? null;
		$step = $rules['step'] ?? null;
		if ( null === $max ) {
			return array();
		}

		if ( null !== $min && $max < $min ) {
			return array(
				/* translators: 1: the maximum, 2: the minimum. */
				'max_below_min' => sprintf( __( 'The maximum quantity (%1$s) is lower than the minimum (%2$s), so the maximum is ignored. Raise the maximum or lower the minimum.', 'performant-quantity-rules-for-woocommerce' ), number_format_i18n( $max ), number_format_i18n( $min ) ),
			);
		}
		if ( null !== $step && $step > 1 && (int) ( ceil( ( $min ?? 1 ) / $step ) * $step ) > $max ) {
			return array(
				/* translators: 1: the multiple, 2: the minimum, 3: the maximum. */
				'no_multiple_fits' => sprintf( __( 'No multiple of %1$s is between the minimum (%2$s) and the maximum (%3$s), so the maximum is ignored. Change one of the three.', 'performant-quantity-rules-for-woocommerce' ), number_format_i18n( $step ), number_format_i18n( $min ?? 1 ), number_format_i18n( $max ) ),
			);
		}
		return array();
	}

	/**
	 * Print the warning on a product's or a category's edit screen.
	 */
	public static function render_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}

		$items = array();
		if ( 'product' === $screen->id ) {
			$items = self::product_items( self::current_post_id() );
		} elseif ( 'edit-product_cat' === $screen->id ) {
			$term_id = isset( $_GET['tag_ID'] ) ? absint( $_GET['tag_ID'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only.
			$items   = $term_id ? array( array( get_term( $term_id )->name ?? '', self::term_problems( $term_id ) ) ) : array();
		}
		$items = array_filter(
			$items,
			static function ( array $item ): bool {
				return (bool) $item[1];
			}
		);
		if ( ! $items ) {
			return;
		}

		echo '<div class="notice notice-warning" data-perfqr-notice><p><strong>' . esc_html__( 'Quantity rules that cannot be met', 'performant-quantity-rules-for-woocommerce' ) . '</strong></p><ul>';
		foreach ( $items as $item ) {
			foreach ( $item[1] as $message ) {
				echo '<li>' . esc_html( $item[0] . ': ' . $message ) . '</li>';
			}
		}
		echo '</ul><p>' . self::learn_more() . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in learn_more().
	}

	/**
	 * The product and its variations, each with its problems.
	 *
	 * @param int $post_id The product being edited.
	 * @return array<int, array{0: string, 1: array<string, string>}>
	 */
	private static function product_items( int $post_id ): array {
		$product = $post_id ? wc_get_product( $post_id ) : false;
		if ( ! $product instanceof \WC_Product ) {
			return array();
		}
		$items = array( array( $product->get_name(), self::problems( $product ) ) );

		$children = $product->get_children();
		if ( $children ) {
			// One set of queries for every variation, not one per variation.
			_prime_post_caches( $children, false, true );
			foreach ( $children as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child instanceof \WC_Product ) {
					$items[] = array( $child->get_name(), self::problems( $child ) );
				}
			}
		}
		return $items;
	}

	/**
	 * The id of the product on the edit screen.
	 */
	private static function current_post_id(): int {
		$post = get_post();
		return $post instanceof \WP_Post ? $post->ID : 0;
	}

	/**
	 * The "Learn more" link, escaped.
	 */
	private static function learn_more(): string {
		return '<a href="' . esc_url( self::GUIDE_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Learn more', 'performant-quantity-rules-for-woocommerce' ) . '</a>';
	}

	/**
	 * Add the Site Health test.
	 *
	 * @param mixed $tests The tests.
	 * @return mixed
	 */
	public static function add_test( $tests ) {
		if ( is_array( $tests ) ) {
			$tests['direct'][ self::TEST_ID ] = array(
				'label' => __( 'Quantity rules that cannot be met', 'performant-quantity-rules-for-woocommerce' ),
				'test'  => array( self::class, 'run_test' ),
			);
		}
		return $tests;
	}

	/**
	 * The Site Health result.
	 *
	 * @return array<string, mixed>
	 */
	public static function run_test(): array {
		$result = array(
			'label'       => __( 'All quantity rules can be met', 'performant-quantity-rules-for-woocommerce' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Quantity rules', 'performant-quantity-rules-for-woocommerce' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'No product has a quantity rule that its stock or its other rules prevent.', 'performant-quantity-rules-for-woocommerce' ) . '</p>',
			'actions'     => '',
			'test'        => self::TEST_ID,
		);

		list( $found, $capped ) = self::scan();

		$note = $capped ? '<p>' . esc_html(
			/* translators: %d: how many products were checked. */
			sprintf( __( 'Checked the first %d products by ID.', 'performant-quantity-rules-for-woocommerce' ), self::CHECK_CAP )
		) . '</p>' : '';
		if ( ! $found ) {
			$result['description'] .= $note;
			return $result;
		}

		$result['status']      = 'recommended';
		$result['label']       = __( 'Quantity rules that cannot be met', 'performant-quantity-rules-for-woocommerce' );
		$result['description'] = self::list_html( $found ) . $note;
		$result['actions']     = '<p>' . self::learn_more() . '</p>';
		return $result;
	}

	/**
	 * Check the first products by ID, up to the check cap. Shared by the Site Health test and the Info section.
	 *
	 * @return array{0: array<int, array{0: \WC_Product, 1: string}>, 1: bool} Products with a problem and their first
	 *                                                                        problem, and whether the cap was reached.
	 */
	public static function scan(): array {
		$ids     = self::candidate_ids();
		$capped  = count( $ids ) > self::CHECK_CAP;
		$found   = array();
		$checked = array_filter( array_map( 'wc_get_product', array_slice( $ids, 0, self::CHECK_CAP ) ) );
		foreach ( $checked as $product ) {
			$problems = self::problems( $product );
			if ( $problems ) {
				$found[] = array( $product, (string) reset( $problems ) );
			}
		}
		return array( $found, $capped );
	}

	/**
	 * The first products as a list, each linked to its editor.
	 *
	 * @param array<int, array{0: \WC_Product, 1: string}> $found Product and its first problem.
	 */
	private static function list_html( array $found ): string {
		$html = '<ul>';
		foreach ( array_slice( $found, 0, self::LIST_LIMIT ) as $entry ) {
			$product = $entry[0];
			$link    = get_edit_post_link( $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id() );
			$name    = esc_html( $product->get_name() );
			$html   .= '<li>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . $name . '</a>' : $name ) . ': ' . esc_html( $entry[1] ) . '</li>';
		}
		$html .= '</ul>';
		if ( count( $found ) > self::LIST_LIMIT ) {
			/* translators: %s: how many more products. */
			$html .= '<p>' . esc_html( sprintf( __( 'and %s more.', 'performant-quantity-rules-for-woocommerce' ), number_format_i18n( count( $found ) - self::LIST_LIMIT ) ) ) . '</p>';
		}
		return $html;
	}

	/**
	 * Ids of products and variations that carry a rule themselves or sit in a category that does, by ID, one past the cap.
	 *
	 * @return int[]
	 */
	private static function candidate_ids(): array {
		$limit = self::CHECK_CAP + 1;
		$base  = array(
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'posts_per_page' => $limit,
			'no_found_rows'  => true,
		);

		$own = get_posts(
			$base + array(
				'post_type'  => array( 'product', 'product_variation' ),
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array( 'key' => '_perfqr_min' ),
					array( 'key' => '_perfqr_max' ),
					array( 'key' => '_perfqr_step' ),
				),
			)
		);

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'fields'     => 'ids',
				'hide_empty' => false,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array( 'key' => 'perfqr_min' ),
					array( 'key' => 'perfqr_max' ),
					array( 'key' => 'perfqr_step' ),
				),
			)
		);
		$ids   = array_map( 'intval', $own );
		if ( is_array( $terms ) && $terms ) {
			$in_categories = get_posts(
				$base + array(
					'post_type' => 'product',
					'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
						array(
							'taxonomy'         => 'product_cat',
							'terms'            => array_map( 'intval', $terms ),
							'include_children' => true,
						),
					),
				)
			);
			$ids           = array_merge( $ids, array_map( 'intval', $in_categories ) );
			if ( $in_categories ) {
				$variations = get_posts(
					$base + array(
						'post_type'       => 'product_variation',
						'post_parent__in' => array_map( 'intval', $in_categories ),
					)
				);
				$ids        = array_merge( $ids, array_map( 'intval', $variations ) );
			}
		}

		$ids = array_values( array_unique( $ids ) );
		sort( $ids );
		return $ids;
	}
}
