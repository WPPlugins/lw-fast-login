<?php
namespace LWFL;

defined( 'ABSPATH' ) || exit;

/** Keep one site-specific method, independent of current connections. */
final class MemberLogins {
	private static int $password_user = 0;
	private static int $signed_in = 0;
	private static array $pending = array();

	private static function key(): string {
		return '_lwfl_last_login_method_' . get_current_blog_id();
	}

	public static function hooks(): void {
		// Core validates passwords inside authenticate, Fast Login checks outside it.
		add_action( 'wp_authenticate', static function () { self::$password_user = self::$signed_in = 0; }, 1, 0 );
		add_filter( 'wp_authenticate_user', static function ( $user ) {
			if ( doing_filter( 'authenticate' ) && $user instanceof \WP_User ) {
				self::$password_user = (int) $user->ID;
			}
			return $user;
		} );
		add_action( 'wp_login_failed', static function () {
			self::$pending = array();
			self::$password_user = self::$signed_in = 0;
		}, 1, 0 );
		add_action( 'wp_login', static function ( $login, $user ) {
			self::$signed_in = $user instanceof \WP_User ? (int) $user->ID : 0;
			if ( self::$signed_in && self::$password_user === self::$signed_in ) {
				self::record( self::$signed_in, 'local' );
				self::$pending = array();
			}
			self::$password_user = 0;
		}, 1, 2 );
		// Match the verified provider to the same successful wp_signon.
		add_filter( 'lwfl_login_session_marker', static function ( $marker, $id, $provider ) {
			self::$signed_in = 0;
			self::$pending = array( $id, $provider );
			return $marker;
		}, 1, 3 );
		add_action( 'lwfl_social_login_succeeded', static function ( $provider ) {
			$pending = self::$pending;
			self::$pending = array();
			if ( self::$signed_in && $pending === array( self::$signed_in, $provider ) && isset( Settings::available()[ $provider ] ) ) {
				self::record( self::$signed_in, $provider );
			}
		}, 1 );
		add_action( 'lwfl_user_erased', static function ( $id ) { delete_user_meta( $id, self::key() ); } );
		// Include password-only removals.
		add_filter( 'wp_privacy_personal_data_erasers', static function ( $erasers ) {
			$erase = $erasers['lwfl']['callback'] ?? null;
			if ( ! $erase ) { return $erasers; }
			$erasers['lwfl']['callback'] = static function ( $email, $page = 1 ) use ( $erase ) {
				$user = get_user_by( 'email', $email );
				$had = $user && metadata_exists( 'user', $user->ID, self::key() );
				$result = $erase( $email, $page );
				if ( $had ) {
					$retained = metadata_exists( 'user', $user->ID, self::key() );
					$result[ $retained ? 'items_retained' : 'items_removed' ] = true;
				}
				return $result;
			};
			return $erasers;
		}, 20 );
		add_filter( 'wp_privacy_personal_data_exporters', static function ( $exporters ) {
			$exporters['lwfl-method'] = array( 'exporter_friendly_name' => 'LW fast login', 'callback' => array( __CLASS__, 'export' ) );
			return $exporters;
		} );
		add_action( 'current_screen', array( __CLASS__, 'screen' ) );
	}

	private static function record( int $id, string $method ): void {
		try {
			update_user_meta( $id, self::key(), $method );
		} catch ( \Throwable $ignored ) {
			// Optional reporting must never interrupt login.
		}
	}

	public static function export( string $email ): array {
		$user = get_user_by( 'email', $email );
		$method = $user ? get_user_meta( $user->ID, self::key(), true ) : '';
		$items = array();
		if ( is_string( $method ) && ( 'local' === $method || isset( Settings::available()[ $method ] ) ) ) {
			$items[] = array(
				'group_id' => 'lwfl', 'group_label' => 'LW fast login', 'item_id' => 'lwfl-method',
				'data' => array( array( 'name' => __( 'Last login method', 'lw-fast-login' ), 'value' => $method ) ),
			);
		}
		return array( 'data' => $items, 'done' => true );
	}

	public static function screen( $screen ): void {
		$users = 'users' === $screen->id;
		if ( ! $users && 'edit-wc_user_membership' !== $screen->id ) { return; }
		if ( ! current_user_can( 'list_users' ) ) { return; }
		if ( ! $users && ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce_user_memberships' ) ) { return; }
		$list = new self();
		add_filter( "manage_{$screen->id}_columns", static fn( $columns ) => $columns + $list->labels, 30 );
		add_action( 'admin_enqueue_scripts', static function () {
			wp_add_inline_style( 'list-tables', '
				.wp-list-table .lwfl-methods{display:inline-flex;align-items:center;gap:5px;vertical-align:middle}
				.tablenav.top:has(.lwfl-filter){height:auto}
				.tablenav .lwfl-filter{max-width:15em}
				@media(min-width:783px){.wp-list-table th.column-lwfl_linked,.wp-list-table th.column-lwfl_last{width:8em}}
				@media(max-width:782px){
					.tablenav.top .actions:has(.lwfl-filter){display:flex;flex-wrap:wrap;gap:6px;padding:0;margin-bottom:10px;width:100%}
					.tablenav.top .actions .lwfl-filter{margin:0;max-width:100%;flex:1 1 9em}
					.users-php .tablenav.top .actions:has(.lwfl-filter) :is(#new_role,#changeit){display:none}
				}' );
		} );
		if ( $users ) {
			add_action( 'restrict_manage_users', array( $list, 'filters' ) );
			add_filter( 'manage_users_custom_column', array( $list, 'cell' ), 20, 3 );
			if ( $list->selected ) {
				add_filter( 'users_list_table_query_args', static fn( $args ) =>
					array( 'lwfl_directory' => true, 'cache_results' => false ) + $args
				);
				add_action( 'pre_user_query', static function ( $query ) use ( $list ) {
					global $wpdb;
					if ( $query->get( 'lwfl_directory' ) ) { $query->query_where .= $list->where( "$wpdb->users.ID" ); }
				} );
			}
		} else {
			add_action( 'restrict_manage_posts', static function ( $type, $which ) use ( $list ) {
				if ( 'wc_user_membership' === $type ) { $list->filters( $which ); }
			}, 20, 2 );
			add_action( 'manage_wc_user_membership_posts_custom_column', static function ( $column, $id ) use ( $list ) {
				if ( isset( $list->labels[ $column ] ) ) {
					echo wp_kses_post( $list->cell( '', $column, (int) get_post_field( 'post_author', $id, 'raw' ) ) );
				}
			}, 20, 2 );
			if ( $list->selected ) {
				// Memberships replaces the WHERE clause for searches at priority 10.
				add_filter( 'posts_clauses', static function ( $parts, $query ) use ( $list ) {
					global $wpdb;
					if ( $query->is_main_query() && 'wc_user_membership' === $query->get( 'post_type' ) ) {
						$query->set( 'cache_results', false );
						$parts['where'] .= $list->where( "$wpdb->posts.post_author" );
					}
					return $parts;
				}, 30, 2 );
			}
		}
	}

	private array $labels;
	private array $options;
	private array $selected = array();
	private array $rows = array();
	private array $icons = array();

	private function __construct() {
		$this->labels = array(
			'lwfl_linked' => __( 'Connected accounts', 'lw-fast-login' ),
			'lwfl_last'   => __( 'Last login method', 'lw-fast-login' ),
		);
		$providers = Settings::available();
		foreach ( $providers as $slug => $data ) {
			$name = esc_attr( $data['name'] );
			$this->icons[ $slug ] = '<img alt="' . $name . '" height="20" src="' . esc_url( Settings::icon_url( $data ) ) . '" title="' . $name . '" width="20">';
		}
		$names = wp_list_pluck( $providers, 'name' );
		$this->options = array(
			'lwfl_linked' => $names + array( 'none' => __( 'Not connected', 'lw-fast-login' ) ),
			'lwfl_last'   => $names + array( 'local' => __( 'Email or username and password', 'lw-fast-login' ), 'none' => __( 'No record', 'lw-fast-login' ) ),
		);
		foreach ( $this->options as $key => $choices ) {
			$value = Support::input( $key );
			if ( isset( $choices[ $value ] ) ) { $this->selected[ $key ] = $value; }
		}
	}

	public function filters( $which ): void {
		if ( 'top' !== $which ) { return; }
		foreach ( $this->labels as $key => $label ) {
			echo '<select class="lwfl-filter" name="' . esc_attr( $key ) . '" aria-label="' . esc_attr( $label ) . '">';
			echo '<option value="">' . esc_html( $label ) . '</option>';
			foreach ( $this->options[ $key ] as $value => $name ) {
				echo '<option value="' . esc_attr( $value ) . '"' . selected( $this->selected[ $key ] ?? '', $value, false ) . '>' . esc_html( $label . ' · ' . $name ) . '</option>';
			}
			echo '</select>';
		}
		if ( 'users' === get_current_screen()->id ) {
			submit_button( __( 'Filter', 'lw-fast-login' ), 'secondary', 'filter_action', false );
		}
	}

	/** EXISTS preserves totals when a member has several connections. */
	private function where( string $owner ): string {
		global $wpdb;
		$sql = '';
		foreach ( $this->selected as $key => $value ) {
			$linked = 'lwfl_linked' === $key;
			$from = $wpdb->prepare( 'FROM %i fl', $linked ? Store::table() : $wpdb->usermeta );
			$match = $linked ? '' : $wpdb->prepare( ' AND fl.meta_key = %s', self::key() );
			if ( 'none' === $value ) {
				// A method from an inactive edition is not visible in this directory.
				$visible = array_keys( $this->icons );
				if ( ! $linked ) { $visible[] = 'local'; }
				if ( $visible ) {
					$match .= $wpdb->prepare(
						' AND fl.%i IN (' . implode( ',', array_fill( 0, count( $visible ), '%s' ) ) . ')',
						array_merge( array( $linked ? 'provider' : 'meta_value' ), $visible )
					);
				} else {
					$match .= ' AND 1=0';
				}
			} else {
				$match .= $wpdb->prepare( ' AND fl.%i = %s', $linked ? 'provider' : 'meta_value', $value );
			}
			$sql .= ( 'none' === $value ? ' AND NOT EXISTS' : ' AND EXISTS' ) . " (SELECT 1 $from WHERE fl.user_id = $owner$match)";
		}
		return $sql;
	}

	public function cell( $output, $column, $id ) {
		if ( ! isset( $this->labels[ $column ] ) || ! current_user_can( 'list_users' ) ) { return $output; }
		if ( ! isset( $this->rows[ $id ] ) ) { $this->prime( $id ); }
		$row = $this->rows[ $id ];
		if ( 'lwfl_linked' === $column ) {
			$icons = implode( '', array_intersect_key( $this->icons, $row ) );
			if ( ! $icons ) { return '&mdash;'; }
		} else {
			$method = $row['last'] ?? '';
			if ( 'local' === $method ) {
				$title = esc_attr( $this->options[ $column ]['local'] );
				return '<span class="dashicons dashicons-email-alt" role="img" aria-label="' . $title . '" title="' . $title . '"></span>';
			}
			$icons = $this->icons[ $method ] ?? '';
			if ( ! $icons ) { return esc_html( $this->options[ $column ]['none'] ); }
		}
		return '<span class="lwfl-methods">' . $icons . '</span>';
	}

	/** Fetch only the two fields for this page. */
	private function prime( int $id ): void {
		global $wpdb, $wp_list_table, $wp_query;
		$ids = 'users' === get_current_screen()->id
			? wp_list_pluck( $wp_list_table->items ?? array(), 'ID' )
			: wp_list_pluck( $wp_query->posts ?? array(), 'post_author' );
		$ids[] = $id;
		$page = array_fill_keys( $ids, array() );
		$this->rows += $page;
		$ids = array_keys( $page );
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT u.ID, i.provider, m.meta_value
			FROM %i u LEFT JOIN %i i ON i.user_id = u.ID
			LEFT JOIN %i m ON m.user_id = u.ID AND m.meta_key = %s
			WHERE u.ID IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
			array_merge( array( $wpdb->users, Store::table(), $wpdb->usermeta, self::key() ), $ids )
		) );
		foreach ( $rows as $row ) {
			if ( $row->provider ) { $this->rows[ $row->ID ][ $row->provider ] = true; }
			$this->rows[ $row->ID ]['last'] = $row->meta_value;
		}
	}
}
