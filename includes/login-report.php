<?php
namespace LWFL;

defined( 'ABSPATH' ) || exit;

/** Store only the most recent affected day and recovery flag per provider. */
final class LoginReport {
	public static function observe( string $provider, bool $written ): void {
		if ( ! isset( Settings::available()[ $provider ] ) ) { return; }
		$key = 'lwfl_count_issue_' . $provider;
		$issue = get_option( $key );
		if ( ! $written ) {
			update_option( $key, array( 'day' => current_datetime()->format( 'Y-m-d' ), 'recovered' => false ), false );
		} elseif ( is_array( $issue ) && empty( $issue['recovered'] ) ) {
			$issue['recovered'] = true;
			update_option( $key, $issue, false );
		}
	}

	private static function members(): ?array {
		global $wpdb;
		$previous = $wpdb->suppress_errors();
		try {
			$rows = $wpdb->query( $wpdb->prepare(
				'SELECT i.provider, COUNT(DISTINCT i.user_id) AS members FROM %i i
				INNER JOIN %i u ON u.ID = i.user_id GROUP BY i.provider',
				Store::table(), $wpdb->users
			) );
			return false === $rows || $wpdb->last_error ? null : array_column( $wpdb->last_result, 'members', 'provider' );
		} catch ( \Throwable $ignored ) {
			return null;
		} finally {
			$wpdb->suppress_errors( $previous );
		}
	}

	public static function report( array $report, ?array $totals ): array {
		$members = self::members();
		$checks = array();
		$warnings = array();
		$label = __( 'Login statistics', 'lw-fast-login' );
		if ( null === $members ) {
			$warnings[] = __( 'Unable to read linked members. Check database permissions.', 'lw-fast-login' );
			$checks[] = array( $label, $warnings[0], true );
		}
		if ( null === $totals ) {
			$checks[] = array( $label, __( 'Statistics are unavailable. Check database permissions.', 'lw-fast-login' ), true );
		}
		$cutoff = current_datetime()->modify( '-29 days' )->format( 'Y-m-d' );
		$affected = array();
		foreach ( Settings::available() as $id => $service ) {
			$issue = get_option( 'lwfl_count_issue_' . $id );
			if ( ! is_string( $issue['day'] ?? null ) || $issue['day'] < $cutoff ) { continue; }
			$affected[] = $service['name'];
			$message = empty( $issue['recovered'] )
				/* translators: %s: day of the last failed write, in site time. */
				? __( 'A login was not counted on %s. Check database write permissions.', 'lw-fast-login' )
				/* translators: %s: day of the last failed write, in site time. */
				: __( 'Counting resumed after a failure on %s. Missing sign-ins were not backfilled.', 'lw-fast-login' );
			$checks[] = array( $label . ' · ' . $service['name'], sprintf( $message, $issue['day'] ), true );
		}
		if ( $affected ) {
			/* translators: %s: affected providers. */
			$warnings[] = sprintf( __( 'Some %s sign-ins were not counted. See setup diagnostics.', 'lw-fast-login' ), implode( ', ', $affected ) );
		}
		if ( ! $checks ) {
			$checks[] = array( $label, __( 'No counting errors recorded for this period.', 'lw-fast-login' ), false );
		}
		return $report + array(
			'members'      => $members,
			'member_label' => __( 'Linked members', 'lw-fast-login' ),
			'login_label'  => __( 'Sign-ins (30 days)', 'lw-fast-login' ),
			'note'         => __( 'Each currently linked member counts once per service. Sign-ins include every successful social login today and in the previous 29 days.', 'lw-fast-login' ),
			'warning'      => implode( ' ', $warnings ),
			'checks'       => $checks,
		);
	}
}
