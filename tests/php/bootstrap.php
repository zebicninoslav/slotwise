<?php
// Runs Slotwise's PHP against a real SQLite database through a small wpdb
// stand-in. The tables come from the plugin's own install SQL (dbDelta is
// translated to SQLite), so every query in the plugin is actually executed.

define( 'ABSPATH', __DIR__ . '/' );
define( 'SLOTWISE_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'SLOTWISE_URL', 'https://example.test/wp-content/plugins/slotwise/' );
define( 'SLOTWISE_FILE', SLOTWISE_DIR . 'slotwise.php' );
define( 'SLOTWISE_VERSION', 'test' );
define( 'SLOTWISE_DB_VERSION', '1' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
@mkdir( __DIR__ . '/wp-admin/includes', 0777, true );
file_put_contents( __DIR__ . '/wp-admin/includes/upgrade.php', '<?php' );

class wpdb {
	public $prefix = 'wp_';
	public $insert_id = 0;
	public $pdo;
	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:' );
		$this->pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
	}
	public function esc_like( $t ) { return addcslashes( $t, '_%\\' ); }
	public function get_charset_collate() { return ''; }
	public function prepare( $sql, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$i = 0;
		$pdo = $this->pdo;
		return preg_replace_callback(
			'/%[sdf]/',
			function ( $m ) use ( &$i, $args, $pdo ) {
				$v = $args[ $i++ ];
				if ( '%d' === $m[0] ) { return (string) (int) $v; }
				if ( '%f' === $m[0] ) { return (string) (float) $v; }
				return $pdo->quote( (string) $v );
			},
			$sql
		);
	}
	private function rows( $sql ) {
		return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC );
	}
	public function get_results( $sql, $output = null ) { return $this->rows( $sql ); }
	public function get_row( $sql, $output = null ) { $r = $this->rows( $sql ); return $r ? $r[0] : null; }
	public function get_col( $sql ) { return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_COLUMN ); }
	public function get_var( $sql ) { $r = $this->pdo->query( $sql )->fetch( PDO::FETCH_NUM ); return $r ? $r[0] : null; }
	public function query( $sql ) { return $this->pdo->exec( $sql ); }
	public function insert( $table, $data ) {
		$cols = array_keys( $data );
		$st   = $this->pdo->prepare( "INSERT INTO $table (" . implode( ',', $cols ) . ') VALUES (' . implode( ',', array_fill( 0, count( $cols ), '?' ) ) . ')' );
		$st->execute( array_values( $data ) );
		$this->insert_id = (int) $this->pdo->lastInsertId();
		return 1;
	}
	public function update( $table, $data, $where ) {
		$set = implode( ',', array_map( function ( $c ) { return "$c = ?"; }, array_keys( $data ) ) );
		$wh  = implode( ' AND ', array_map( function ( $c ) { return "$c = ?"; }, array_keys( $where ) ) );
		$st  = $this->pdo->prepare( "UPDATE $table SET $set WHERE $wh" );
		$st->execute( array_merge( array_values( $data ), array_values( $where ) ) );
		return $st->rowCount();
	}
	public function delete( $table, $where ) {
		$wh = implode( ' AND ', array_map( function ( $c ) { return "$c = ?"; }, array_keys( $where ) ) );
		$st = $this->pdo->prepare( "DELETE FROM $table WHERE $wh" );
		$st->execute( array_values( $where ) );
		return $st->rowCount();
	}
}
$GLOBALS['wpdb'] = new wpdb();
function dbDelta( $sql ) {
	$sql = preg_replace( '/bigint\(20\) unsigned NOT NULL AUTO_INCREMENT/', 'INTEGER PRIMARY KEY AUTOINCREMENT', $sql );
	$sql = preg_replace( '/\s+unsigned/', '', $sql );
	$sql = preg_replace( '/,\s*PRIMARY KEY\s+\(id\)/', '', $sql );
	$sql = preg_replace( '/,\s*(UNIQUE )?KEY [a-z_]+ \([a-z_,]+\)/', '', $sql );
	$sql = preg_replace( '/PRIMARY KEY\s+\(/', 'PRIMARY KEY (', $sql );
	$GLOBALS['wpdb']->pdo->exec( $sql );
}

// --- Minimal WordPress ---
$GLOBALS['sw_options']  = array( 'admin_email' => 'owner@example.com', 'date_format' => 'Y-m-d' );
$GLOBALS['sw_mail']     = array();
$GLOBALS['sw_hooks']    = array();
$GLOBALS['sw_can']      = false;
$GLOBALS['sw_trans']    = array();
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function wp_timezone() { return new DateTimeZone( 'Europe/Belgrade' ); }
function __( $t ) { return $t; }
function _n( $s, $p, $n ) { return 1 === $n ? $s : $p; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_url( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_sql( $t ) { return str_replace( "'", "''", $t ); }
function sanitize_text_field( $t ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $t ) ) ); }
function sanitize_textarea_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function sanitize_email( $e ) { return trim( (string) $e ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_hex_color( $c ) { return preg_match( '/^#[0-9a-fA-F]{6}$/', $c ) ? $c : null; }
function wp_kses_post( $t ) { return strip_tags( (string) $t, '<b><strong><em><p><br><a>' ); }
function is_email( $e ) { return (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function rest_sanitize_boolean( $v ) { return filter_var( $v, FILTER_VALIDATE_BOOLEAN ); }
function wp_generate_password( $n = 12, $s = true ) { return substr( bin2hex( random_bytes( $n ) ), 0, $n ); }
function wp_get_attachment_image_url( $id, $size ) { return 'https://example.test/img/' . $id . '.jpg'; }
function get_option( $k, $d = false ) { return $GLOBALS['sw_options'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['sw_options'][ $k ] = $v; return true; }
function get_bloginfo( $k ) { return 'Studio'; }
function wp_specialchars_decode( $s ) { return $s; }
function date_i18n( $f, $t ) { return gmdate( 'Y-m-d', $t ); }
function number_format_i18n( $n, $d ) { return number_format( $n, $d ); }
function add_query_arg( ...$a ) { if ( is_array( $a[0] ) ) { $args = $a[0]; $url = $a[1]; } else { $args = array( $a[0] => $a[1] ); $url = $a[2]; } $pairs = array(); foreach ( $args as $k => $v ) { $pairs[] = $k . '=' . $v; } return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . implode( '&', $pairs ); } // Like WordPress: values are not encoded.
function get_permalink( $id ) { return 'https://example.test/book/'; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
// HTTP: tests set $GLOBALS['sw_http'] = fn( $method, $url, $args ) => [ code, body ] and read $GLOBALS['sw_requests'].
function sw_http( $method, $url, $args ) {
	$GLOBALS['sw_requests'][] = array( 'method' => $method, 'url' => $url, 'args' => $args );
	$r = isset( $GLOBALS['sw_http'] ) ? call_user_func( $GLOBALS['sw_http'], $method, $url, $args ) : array( 200, '{}' );
	return $r instanceof WP_Error ? $r : array( 'response' => array( 'code' => $r[0] ), 'body' => $r[1] );
}
function wp_remote_post( $url, $args = array() ) { return sw_http( 'POST', $url, $args ); }
function wp_remote_request( $url, $args = array() ) { return sw_http( $args['method'] ?? 'GET', $url, $args ); }
function wp_remote_retrieve_response_code( $r ) { return $r['response']['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_schedule_single_event( $t, $hook, $args = array() ) { $GLOBALS['sw_cron'][] = array( $t, $hook, $args ); return true; }
function sw_run_cron() { $n = 0; while ( ! empty( $GLOBALS['sw_cron'] ) ) { $e = array_shift( $GLOBALS['sw_cron'] ); if ( $e[0] > time() + 5 ) { $GLOBALS['sw_later'][] = $e; continue; } do_action( $e[1], ...$e[2] ); ++$n; } return $n; }
function wp_create_nonce( $a ) { return substr( md5( 'nonce' . $a ), 0, 10 ); }
function wp_verify_nonce( $n, $a ) { return hash_equals( wp_create_nonce( $a ), (string) $n ) ? 1 : false; }
function wp_timezone_string() { return 'Europe/Belgrade'; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function delete_option( $k ) { unset( $GLOBALS['sw_options'][ $k ] ); return true; }
if ( ! defined( 'SLOTWISE_VERSION' ) ) { define( 'SLOTWISE_VERSION', 'test' ); }
function get_user_by( $f, $v ) { return false; }
function esc_url_raw( $u ) { return (string) $u; }
function wp_get_current_user() { return $GLOBALS['sw_user'] ?? (object) array( 'ID' => 0, 'user_email' => '' ); }
function get_locale() { return 'en_US'; }
function get_post( $id ) { return null; }
function apply_filters( $h, $v, ...$more ) { if ( 'slotwise_quote' === $h && isset( $GLOBALS['sw_price_filter'] ) ) { $v = call_user_func( $GLOBALS['sw_price_filter'], $v ); } $list = $GLOBALS['sw_hooks'][ $h ] ?? array(); ksort( $list ); foreach ( $list as $cbs ) { foreach ( $cbs as $cb ) { $v = call_user_func( $cb, $v, ...$more ); } } return $v; }
function add_filter( $h, $cb, $p = 10, $n = 1 ) { add_action( $h, $cb, $p, $n ); }
function add_action( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['sw_hooks'][ $h ][ $p ][] = $cb; }
function do_action( $h, ...$args ) { $list = $GLOBALS['sw_hooks'][ $h ] ?? array(); ksort( $list ); foreach ( $list as $cbs ) { foreach ( $cbs as $cb ) { call_user_func_array( $cb, $args ); } } }
function wp_mail( $to, $s, $b, $h ) { $GLOBALS['sw_mail'][] = array( 'to' => (array) $to, 's' => $s, 'b' => $b ); return true; }
function current_user_can( $c ) { return $GLOBALS['sw_can']; }
function is_user_logged_in() { return $GLOBALS['sw_can']; }
function get_transient( $k ) { return $GLOBALS['sw_trans'][ $k ] ?? false; }
function set_transient( $k, $v, $e ) { $GLOBALS['sw_trans'][ $k ] = $v; }
function rest_ensure_response( $v ) { return $v instanceof WP_REST_Response ? $v : new WP_REST_Response( $v ); }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
class WP_Error { public $code; public $message; public $data; public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; } public function get_error_code() { return $this->code; } }
class WP_REST_Response { public $data; public $status; public $headers = array(); public function __construct( $d = null, $s = 200 ) { $this->data = $d; $this->status = $s; } public function header( $k, $v ) { $this->headers[ $k ] = $v; } }
class WP_REST_Request implements ArrayAccess {
	private $p;
	public function __construct( $p = array() ) { $this->p = $p; }
	public function get_params() { return $this->p; }
	public function offsetExists( $o ): bool { return isset( $this->p[ $o ] ); }
	public function offsetGet( $o ): mixed { return $this->p[ $o ] ?? null; }
	public function offsetSet( $o, $v ): void { $this->p[ $o ] = $v; }
	public function offsetUnset( $o ): void { unset( $this->p[ $o ] ); }
}

foreach ( array( 'db', 'install', 'settings', 'catalog', 'schedule', 'availability', 'pricing', 'bookings', 'payments', 'templates', 'notify', 'account', 'waitlist', 'reminders', 'feeds', 'webhooks', 'google', 'rest', 'rest-admin', 'frontend', 'admin' ) as $part ) {
	require SLOTWISE_DIR . "includes/class-sw-$part.php";
}
SW_Install::create_tables();
SW_Notify::init();
SW_Payments::init();
SW_Waitlist::init();
SW_Webhooks::init();
SW_Google::init();

function sw_check( $cond, $msg ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $msg . "\n";
	if ( ! $cond ) {
		$GLOBALS['sw_failed'] = true;
	}
}
