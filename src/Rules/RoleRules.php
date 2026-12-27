<?php
/**
 * Role rows on products and categories, picked by the shopper's roles (SPEC §9, F13).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Rules;

/**
 * Reads only. Roles are never stored, logged or sent (SPEC §13).
 */
final class RoleRules {

	public const GUEST = 'guest';

	/**
	 * The roles that count for a user: their roles, or "guest" when nobody is signed in.
	 *
	 * @param \WP_User|null $user The user; null is the current user.
	 * @return string[]
	 */
	public static function roles( ?\WP_User $user = null ): array {
		$user  = $user ?? wp_get_current_user();
		$roles = $user->exists() ? array_values( array_map( 'strval', (array) $user->roles ) ) : array( self::GUEST );

		/**
		 * Filters the roles used to pick role rows.
		 *
		 * @param string[]      $roles The roles; "guest" when nobody is signed in.
		 * @param \WP_User|null $user  The user, or null when nobody is signed in.
		 */
		$filtered = apply_filters( 'perfqr_user_roles', $roles, $user->exists() ? $user : null );
		return array_values( array_unique( array_filter( array_map( 'strval', (array) $filtered ) ) ) );
	}

	/**
	 * The combined rule of the rows whose role is in $roles: highest minimum, lowest maximum, least common multiple of the steps.
	 *
	 * @param array<int, array{role: string, min: int|null, max: int|null, step: int|null}> $rows  Rows from Store.
	 * @param string[]                                                                      $roles The roles that count.
	 * @return array{min: int|null, max: int|null, step: int|null}
	 */
	public static function pick( array $rows, array $roles ): array {
		$mins  = array();
		$maxes = array();
		$steps = array();
		foreach ( $rows as $row ) {
			if ( ! in_array( $row['role'], $roles, true ) || ! self::exists( $row['role'] ) ) {
				continue;
			}
			if ( null !== $row['min'] ) {
				$mins[] = $row['min'];
			}
			if ( null !== $row['max'] ) {
				$maxes[] = $row['max'];
			}
			if ( null !== $row['step'] ) {
				$steps[] = $row['step'];
			}
		}
		return array(
			'min'  => $mins ? max( $mins ) : null,
			'max'  => $maxes ? min( $maxes ) : null,
			'step' => Resolver::lcm( $steps ),
		);
	}

	/**
	 * A role still exists, or is "guest". A row for a removed role is ignored and left in storage.
	 *
	 * @param string $role The role.
	 */
	private static function exists( string $role ): bool {
		return self::GUEST === $role || wp_roles()->is_role( $role );
	}
}
