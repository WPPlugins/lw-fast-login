<?php
namespace LWFL;
defined( 'ABSPATH' ) || exit;

/** Daily, per-site aggregates. No member or session identifiers. */
final class LoginStats {
	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'lwfl_login_counts';
	}

	public static function install(): void {
		if ( get_option( 'lwfl_counts_schema' ) === '1' ) {
			return;
		}

		global $wpdb;
		$previous = $wpdb->suppress_errors();
		try {
			$created = $wpdb->query( $wpdb->prepare( "CREATE TABLE IF NOT EXISTS %i (
				login_day date NOT NULL,
				provider varchar(16) NOT NULL,
				successes bigint unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY (login_day, provider)
			)", self::table() ) . ' ' . $wpdb->get_charset_collate() );
			if ( false !== $created ) {
				update_option( 'lwfl_counts_schema', '1', true );
			}
		} finally {
			$wpdb->suppress_errors( $previous );
		}
	}

	public static function record( string $provider ): void {
		if ( ! isset( Settings::available()[ $provider ] ) ) {
			return;
		}
		global $wpdb;
		$previous = $wpdb->suppress_errors();
		try {
			$written = $wpdb->query( $wpdb->prepare(
				'INSERT INTO %i (login_day, provider, successes) VALUES (%s, %s, 1)
				ON DUPLICATE KEY UPDATE successes = successes + 1',
				self::table(), current_datetime()->format( 'Y-m-d' ), $provider
			) );
		} catch ( \Throwable $ignored ) {
			$written = false;
		} finally {
			$wpdb->suppress_errors( $previous );
		}
		try {
			do_action( 'lwfl_login_count_result', $provider, $written > 0 );
		} catch ( \Throwable $ignored ) {
			// Reporting must never prevent a verified login.
		}
	}

	/** Calendar days use the WordPress site's timezone, including today. */
	public static function totals(): ?array {
		global $wpdb;
		$today = current_datetime();
		$previous = $wpdb->suppress_errors();
		try {
			$rows = $wpdb->query( $wpdb->prepare(
				'SELECT provider, SUM(successes) AS total FROM %i WHERE login_day BETWEEN %s AND %s GROUP BY provider',
				self::table(), $today->modify( '-29 days' )->format( 'Y-m-d' ), $today->format( 'Y-m-d' )
			) );
			if ( false === $rows || $wpdb->last_error ) {
				return null;
			}
			$rows = $wpdb->last_result;
		} catch ( \Throwable $ignored ) {
			return null;
		} finally {
			$wpdb->suppress_errors( $previous );
		}
		$totals = array_fill_keys( array_keys( Settings::available() ), 0 );
		foreach ( $rows as $row ) {
			if ( isset( $totals[ $row->provider ] ) ) {
				$totals[ $row->provider ] = (int) $row->total;
			}
		}
		return $totals;
	}

	public static function cleanup(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE login_day < %s', self::table(), current_datetime()->modify( '-29 days' )->format( 'Y-m-d' ) ) );
	}
}
