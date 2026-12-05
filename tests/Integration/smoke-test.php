<?php
/**
 * WordPress INTEGRATION smoke test (real WordPress, real database).
 *
 * Unlike tests/Unit (isolated, WordPress stubbed), this script loads a real
 * WordPress install with the plugin present and drives the full editorial
 * workflow through the plugin's services, REST API and uninstall routine.
 *
 * It CREATES USERS, POSTS AND DATA and finally UNINSTALLS the plugin with data
 * deletion enabled. Run it ONLY against a disposable site:
 *
 *     AET_SMOKE_DISPOSABLE=1 php tests/Integration/smoke-test.php /path/to/wordpress
 *
 * Exit code 0 = all checks passed.
 *
 * @package Advercio\EditorialTools\Tests
 */

// phpcs:ignoreFile -- CLI test harness, not plugin code.

use Advercio\EditorialTools\Activity_Log;
use Advercio\EditorialTools\Assignments;
use Advercio\EditorialTools\Calendar;
use Advercio\EditorialTools\Corrections;
use Advercio\EditorialTools\Installer;
use Advercio\EditorialTools\Notifications;
use Advercio\EditorialTools\Reporters;
use Advercio\EditorialTools\Reports;
use Advercio\EditorialTools\Revisions;
use Advercio\EditorialTools\Settings;
use Advercio\EditorialTools\Workflow;

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}
if ( '1' !== getenv( 'AET_SMOKE_DISPOSABLE' ) ) {
	fwrite( STDERR, "Refusing to run: set AET_SMOKE_DISPOSABLE=1 and point at a throwaway WordPress install.\n" );
	exit( 2 );
}
$wp_dir = rtrim( $argv[1] ?? '', '/' );
if ( '' === $wp_dir || ! is_file( $wp_dir . '/wp-load.php' ) ) {
	fwrite( STDERR, "Usage: php smoke-test.php /path/to/wordpress\n" );
	exit( 2 );
}

$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
if ( 'uninstall' === ( $argv[2] ?? '' ) ) {
	// Mirrors uninstall_plugin(): one request, WP_UNINSTALL_PLUGIN defined, plugin file not loaded.
	define( 'WP_UNINSTALL_PLUGIN', 'advercio-editorial-tools/advercio-editorial-tools.php' );
	require $wp_dir . '/wp-load.php';
	include WP_PLUGIN_DIR . '/advercio-editorial-tools/uninstall.php';
	exit( 0 );
}
$_SERVER['REQUEST_URI'] = '/';
require $wp_dir . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

// Capture outgoing email instead of sending it (core short-circuit filter).
$aet_mail = array();
add_filter(
	'pre_wp_mail',
	static function ( $short, $atts ) {
		$GLOBALS['aet_mail'][] = $atts;
		return true;
	},
	10,
	2
);

/**
 * Emails captured so far for an address.
 *
 * @param string $to Address.
 * @return array<int,array<string,mixed>>
 */
function aet_mail_to( string $to ): array {
	return array_values( array_filter( $GLOBALS['aet_mail'], static fn( $m ) => in_array( $to, (array) $m['to'], true ) ) );
}
require_once ABSPATH . 'wp-admin/includes/user.php';

$aet_failures = 0;
$aet_passes   = 0;

/**
 * Record one check.
 *
 * @param bool   $ok    Result.
 * @param string $label Description.
 * @param mixed  $debug Shown on failure.
 */
function aet_check( bool $ok, string $label, $debug = null ): void {
	global $aet_failures, $aet_passes;
	if ( $ok ) {
		++$aet_passes;
		echo "  PASS  {$label}\n";
		return;
	}
	++$aet_failures;
	echo "  FAIL  {$label}\n";
	if ( null !== $debug ) {
		echo '        ' . str_replace( "\n", "\n        ", print_r( $debug instanceof WP_Error ? $debug->get_error_codes() + array( 'message' => $debug->get_error_message() ) : $debug, true ) ) . "\n";
	}
}

/**
 * Stop when a prerequisite for the remaining checks failed.
 *
 * @param bool   $ok    Condition.
 * @param string $label What is missing.
 */
function aet_require( bool $ok, string $label ): void {
	global $aet_failures, $aet_passes;
	if ( ! $ok ) {
		echo "  ABORT {$label}; later checks depend on it.\n\n{$aet_passes} passed, {$aet_failures} failed\n";
		exit( 1 );
	}
}

/**
 * Run a REST request as the current user.
 *
 * @param string $method Method.
 * @param string $route  Route below the namespace.
 * @param array  $params Params.
 */
function aet_rest( string $method, string $route, array $params = array() ): WP_REST_Response {
	$request = new WP_REST_Request( $method, '/advercio-editorial/v1' . $route );
	foreach ( $params as $k => $v ) {
		$request->set_param( $k, $v );
	}
	return rest_ensure_response( rest_do_request( $request ) );
}

/**
 * Run uninstall.php in a separate request, as WordPress does.
 *
 * @param string $wp_dir WordPress directory.
 */
function aet_uninstall( string $wp_dir ): void {
	passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $wp_dir ) . ' uninstall', $code );
	aet_check( 0 === $code, 'uninstall.php ran without fatal errors', $code );
}

/**
 * Create (or fetch) a user.
 *
 * @param string $login Login.
 * @param string $role  Role.
 */
function aet_user( string $login, string $role ): int {
	$existing = get_user_by( 'login', $login );
	if ( $existing ) {
		return (int) $existing->ID;
	}
	return (int) wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => wp_generate_password( 24 ),
			'user_email' => $login . '@example.org',
			'role'       => $role,
		)
	);
}

$plugin = 'advercio-editorial-tools/advercio-editorial-tools.php';
global $wpdb;

echo "== Environment\n";
echo '  WordPress ' . get_bloginfo( 'version' ) . ', PHP ' . PHP_VERSION . ', DB ' . ( defined( 'DB_ENGINE' ) ? DB_ENGINE : 'mysql' ) . ', timezone ' . wp_timezone_string() . "\n";

// Phase 1: activate in its own process, then re-run so the plugin boots
// exactly as it does on a normal request (plugins_loaded, init, rest_api_init).
if ( 'run' !== ( $argv[2] ?? '' ) ) {
	echo "== Activation\n";
	wp_set_current_user( 1 );
	$result = activate_plugin( $plugin );
	aet_check( null === $result, 'plugin activates without error', $result );
	if ( null !== $result ) {
		exit( 1 );
	}
	passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $wp_dir ) . ' run', $code );
	exit( $code );
}

echo "== After activation\n";
wp_set_current_user( 1 );
aet_check( is_plugin_active( $plugin ), 'plugin is active' );
aet_check( did_action( 'aet_loaded' ) > 0, 'plugin booted on a normal request' );
aet_check( 1 === (int) get_option( Installer::DB_OPTION ), 'DB version recorded as 1' );
foreach ( Installer::TABLES as $name ) {
	$table = Installer::table( $name );
	aet_check( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ), "table {$table} exists" );
}
aet_check( (bool) get_role( 'aet_managing_editor' ), 'Managing Editor role created' );
aet_check( (bool) get_role( 'aet_reporter' ), 'Reporter role created' );
aet_check( get_role( 'administrator' )->has_cap( 'aet_manage_settings' ), 'administrator can manage settings' );
aet_check( ! get_role( 'editor' )->has_cap( 'aet_manage_settings' ), 'editor cannot manage settings' );
aet_check( get_role( 'editor' )->has_cap( 'aet_approve_articles' ), 'editor can approve' );
aet_check( ! get_role( 'aet_reporter' )->has_cap( 'aet_approve_articles' ), 'reporter cannot approve' );
aet_check( ! empty( get_option( 'aet_granted_caps' ) ), 'capability ledger stored' );
aet_check( (bool) wp_next_scheduled( 'aet_hourly_tasks' ), 'hourly cron scheduled' );

// Re-running the installer must be harmless (idempotent migrations).
Installer::install();
aet_check( 1 === (int) get_option( Installer::DB_OPTION ), 'installer is idempotent' );


echo "== Users and reporter profile\n";
$editor   = aet_user( 'aet_smoke_editor', 'editor' );
$reporter = aet_user( 'aet_smoke_reporter', 'aet_reporter' );
$other    = aet_user( 'aet_smoke_reporter2', 'aet_reporter' );
aet_check( $editor > 0 && $reporter > 0 && $other > 0, 'test users created' );

$profile = wp_insert_post(
	array(
		'post_type'   => Reporters::POST_TYPE,
		'post_title'  => 'Asha Reporter',
		'post_status' => 'publish',
	)
);
update_post_meta( $profile, '_aet_user_id', $reporter );
update_post_meta( $profile, '_aet_department', 'Politics' );
update_post_meta( $profile, '_aet_phone', '+91 00000 00000' );
aet_check( $profile === Reporters::for_user( $reporter ), 'reporter profile linked to user' );

echo "== Assignments\n";
wp_set_current_user( $editor );
$deadline   = wp_date( 'Y-m-d H:i', time() + 2 * DAY_IN_SECONDS );
$assignment = Assignments::create(
	array(
		'title'       => 'Budget session coverage',
		'description' => 'Cover the budget session.',
		'reporter_id' => $profile,
		'editor_id'   => $editor,
		'priority'    => 'high',
		'deadline'    => $deadline,
		'word_count'  => 800,
	)
);
aet_check( is_int( $assignment ) && $assignment > 0, 'editor creates assignment', $assignment );
aet_require( is_int( $assignment ), 'assignment' );
$row = Assignments::get( (int) $assignment );
aet_check( $reporter === (int) $row['assignee_id'], 'reporter profile implies assignee' );
aet_check( 'assigned' === $row['status'], 'initial status is assigned' );
aet_check( Notifications::unread_count( $reporter ) >= 1, 'reporter notified of assignment' );
$mails = aet_mail_to( 'aet_smoke_reporter@example.org' );
aet_check( 1 === count( $mails ), 'reporter emailed once about the assignment', $GLOBALS['aet_mail'] );
aet_check( isset( $mails[0] ) && str_contains( (string) $mails[0]['subject'], 'Budget session coverage' ) || isset( $mails[0] ) && str_contains( (string) $mails[0]['message'], 'Budget session coverage' ), 'assignment email names the story', $mails );
aet_check( 0 === count( aet_mail_to( 'aet_smoke_editor@example.org' ) ), 'acting editor is not emailed about their own action' );
aet_check( abs( strtotime( $row['deadline'] . ' UTC' ) - strtotime( get_gmt_from_date( $deadline . ':00' ) . ' UTC' ) ) < 60, 'deadline stored in UTC from site-local input' );

wp_set_current_user( $other );
aet_check( ! current_user_can( 'aet_view_assignment', $assignment ), 'another reporter cannot view the assignment' );
aet_check( is_wp_error( Assignments::change_status( (int) $assignment, 'accepted' ) ), 'another reporter cannot accept it' );

wp_set_current_user( $reporter );
aet_check( true === Assignments::change_status( (int) $assignment, 'accepted' ), 'assignee accepts' );
aet_check( is_wp_error( Assignments::change_status( (int) $assignment, 'completed' ) ), 'assignee cannot mark completed' );
$post_id = Assignments::start_article( (int) $assignment );
aet_check( is_int( $post_id ) && $post_id > 0, 'assignee starts linked draft', $post_id );
aet_require( is_int( $post_id ), 'article' );
$row = Assignments::get( (int) $assignment );
aet_check( 'in_progress' === $row['status'] && (int) $row['post_id'] === $post_id, 'assignment in progress and linked' );
aet_check( $profile === Reporters::article_reporter( (int) $post_id ), 'article credited to reporter profile' );

echo "== Publication gate\n";
wp_update_post(
	array(
		'ID'           => $post_id,
		'post_content' => 'Budget story body.',
		'post_status'  => 'publish',
	)
);
aet_check( 'pending' === get_post_status( $post_id ), 'publish attempt by reporter is held as pending', get_post_status( $post_id ) );
aet_check( 'submitted' === Workflow::get_state( (int) $post_id ), 'blocked publish records a submission', Workflow::get_state( (int) $post_id ) );
aet_check( 'submitted' === Assignments::get( (int) $assignment )['status'], 'assignment follows to submitted' );

$response = aet_rest( 'POST', "/articles/{$post_id}/approve" );
aet_check( 403 === $response->get_status(), 'REST: reporter cannot approve (403)', $response->get_status() );

echo "== Review\n";
wp_set_current_user( $editor );
aet_check( true === Workflow::start_review( (int) $post_id ), 'editor starts review' );
$revision = Workflow::request_revision(
	(int) $post_id,
	array(
		'summary'      => 'Add opposition quotes.',
		'instructions' => 'Two named sources.',
		'deadline'     => wp_date( 'Y-m-d H:i', time() + DAY_IN_SECONDS ),
	)
);
aet_check( is_int( $revision ) && $revision > 0, 'editor requests revision', $revision );
aet_require( is_int( $revision ), 'revision request' );
aet_check( 'revision_required' === Workflow::get_state( (int) $post_id ), 'state is revision_required' );
aet_check( 'draft' === get_post_status( $post_id ), 'post returned to draft' );
aet_check( 'revision_required' === Assignments::get( (int) $assignment )['status'], 'assignment follows to revision_required' );

wp_set_current_user( $reporter );
aet_check( true === Revisions::respond( (int) $revision, 'Added two named sources.', true ), 'reporter responds and resubmits' );
aet_check( 'submitted' === Workflow::get_state( (int) $post_id ), 'article resubmitted' );
aet_check( 'pending' === get_post_status( $post_id ), 'post pending after resubmission' );

update_user_meta( $reporter, Notifications::PREFS_META, array( 'article_approved' => false ) );
$before_approval = count( aet_mail_to( 'aet_smoke_reporter@example.org' ) );
$unread_before   = Notifications::unread_count( $reporter );
wp_set_current_user( $editor );
$response = aet_rest( 'POST', "/articles/{$post_id}/approve", array( 'comment' => 'Good to go.' ) );
aet_check( $before_approval === count( aet_mail_to( 'aet_smoke_reporter@example.org' ) ), 'email preference opt-out respected', array_map( static fn( $m ) => $m['subject'], array_slice( aet_mail_to( 'aet_smoke_reporter@example.org' ), $before_approval ) ) );
aet_check( Notifications::unread_count( $reporter ) > $unread_before, 'opted-out event still appears in the dashboard inbox' );
aet_check( 200 === $response->get_status(), 'REST: editor approves (200)', $response->get_data() );
aet_check( 'approved' === Workflow::get_state( (int) $post_id ), 'state is approved' );
aet_check( 'pending' === get_post_status( $post_id ), 'approval does not publish by itself' );

$when = wp_date( 'Y-m-d H:i', time() + 3 * DAY_IN_SECONDS );
aet_check( true === Workflow::schedule( (int) $post_id, $when ), 'editor schedules approved article' );
aet_check( 'future' === get_post_status( $post_id ), 'WordPress status is future' );
aet_check( 'scheduled' === Workflow::get_state( (int) $post_id ), 'state is scheduled' );
aet_check( $when . ':00' === get_post( $post_id )->post_date, 'scheduled in site timezone', get_post( $post_id )->post_date );

echo "== Calendar\n";
$from   = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
$to     = wp_date( 'Y-m-d', time() + 10 * DAY_IN_SECONDS );
$events = Calendar::events( $from, $to );
$kinds  = array_count_values( array_map( static fn( $e ) => $e['type'] ?? $e['kind'] ?? '?', $events ) );
aet_check( count( $events ) >= 2, 'calendar returns post and deadline events', $kinds );
$new_day = wp_date( 'Y-m-d', time() + 5 * DAY_IN_SECONDS );
$moved   = Calendar::move( 'post', (int) $post_id, $new_day );
aet_check( true === $moved, 'drag-and-drop reschedules post', $moved );
aet_check( str_starts_with( get_post( $post_id )->post_date, $new_day . ' ' ) && substr( get_post( $post_id )->post_date, 11, 5 ) === substr( $when, 11, 5 ), 'move keeps the time of day', get_post( $post_id )->post_date );
$response = aet_rest( 'GET', '/calendar', array( 'from' => $from, 'to' => $to ) );
aet_check( 200 === $response->get_status(), 'REST calendar (200)', $response->get_data() );

echo "== Publishing and corrections\n";
wp_publish_post( $post_id );
aet_check( 'publish' === get_post_status( $post_id ), 'scheduled post publishes' );
aet_check( 'published' === Workflow::get_state( (int) $post_id ), 'state is published' );
$correction = Corrections::create(
	(int) $post_id,
	array(
		'reason'      => array_key_first( Corrections::reasons() ),
		'description' => 'An earlier version misstated the allocation.',
		'is_public'   => 1,
	)
);
aet_check( is_int( $correction ) && $correction > 0, 'editor records correction', $correction );
// Simulate the main query of a single-article page view.
$GLOBALS['wp_the_query'] = new WP_Query( array( 'p' => $post_id ) );
$GLOBALS['wp_query']     = $GLOBALS['wp_the_query'];
$content                 = '';
while ( have_posts() ) {
	the_post();
	$content = apply_filters( 'the_content', get_the_content() );
}
wp_reset_postdata();
aet_check( str_contains( $content, 'misstated the allocation' ) && str_contains( $content, 'aet-corrections' ), 'public correction notice shown on single article', $content );
$outside = apply_filters( 'the_content', 'Feed excerpt' );
aet_check( 'Feed excerpt' === trim( wp_strip_all_tags( $outside ) ), 'notice not injected outside the main loop' );

echo "== Editor-direct publish (implicit approval)\n";
$direct = wp_insert_post(
	array(
		'post_title'   => 'Editor brief',
		'post_content' => 'Brief.',
		'post_status'  => 'publish',
		'post_author'  => $editor,
	)
);
aet_check( 'publish' === get_post_status( $direct ), 'editor may publish directly' );
aet_check( 'published' === Workflow::get_state( (int) $direct ), 'implicit approval recorded' );

echo "== REST permissions\n";
wp_set_current_user( 0 );
$response = aet_rest( 'GET', '/assignments' );
aet_check( 401 === $response->get_status(), 'logged-out REST request rejected (401)', $response->get_status() );
wp_set_current_user( $other );
$response = aet_rest( 'GET', '/assignments' );
$items    = $response->get_data();
$items    = $items['items'] ?? $items;
aet_check( 200 === $response->get_status() && 0 === count( (array) $items ), 'reporter sees only own assignments via REST', $response->get_data() );
$response = aet_rest( 'GET', "/assignments/{$assignment}" );
aet_check( 403 === $response->get_status(), 'reporter cannot read another reporter\'s assignment', $response->get_status() );
$response = aet_rest( 'GET', '/reporters' );
aet_check( 200 === $response->get_status() && ! str_contains( (string) wp_json_encode( $response->get_data() ), '00000' ), 'reporter directory hides private phone', $response->get_data() );

echo "== Reports and audit log\n";
wp_set_current_user( $editor );
foreach ( array_keys( Reports::definitions() ) as $report ) {
	$data = Reports::run( $report, Reports::filters( array() ) );
	aet_check( is_array( $data ) && isset( $data['columns'], $data['rows'] ), "report {$report} runs", $data );
}
wp_set_current_user( $reporter );
aet_check( is_wp_error( Reports::run( 'assignment_status', Reports::filters( array() ) ) ), 'reporter cannot run reports' );
$log     = Activity_Log::query( array( 'post_id' => $post_id ) );
$actions = array_column( $log['items'], 'action' );
foreach ( array( 'article_submitted', 'review_started', 'revision_requested', 'article_approved', 'article_scheduled', 'article_published', 'article_corrected' ) as $expected ) {
	aet_check( in_array( $expected, $actions, true ), "audit log has {$expected}", $actions );
}
$all_details = (string) $wpdb->get_var( 'SELECT GROUP_CONCAT(details) FROM ' . Installer::table( 'activity' ) );
aet_check( ! str_contains( $all_details, '@example.org' ) && ! str_contains( $all_details, '00000' ), 'audit log holds no emails or phone numbers' );

echo "== Settings round-trip\n";
wp_set_current_user( 1 );
$settings                   = Settings::all();
$settings['role_caps']      = array( 'editor' => array( 'aet_view_dashboard' => '1', '__present' => '1' ) );
update_option( Settings::OPTION, Settings::sanitize( $settings ) );
aet_check( ! get_role( 'editor' )->has_cap( 'aet_approve_articles' ), 'removing a cap in settings revokes it from the role' );
aet_check( get_role( 'editor' )->has_cap( 'edit_others_posts' ), 'core editor caps are untouched' );
$settings['role_caps'] = array();
update_option( Settings::OPTION, Settings::sanitize( $settings ) );
aet_check( get_role( 'editor' )->has_cap( 'aet_approve_articles' ), 'restoring defaults re-grants it' );

echo "== Deactivation keeps data\n";
deactivate_plugins( $plugin );
aet_check( ! wp_next_scheduled( 'aet_hourly_tasks' ), 'cron cleared on deactivation' );
aet_check( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::table( 'assignments' ) ) > 0, 'assignments kept after deactivation' );
aet_check( (bool) get_role( 'aet_reporter' ), 'roles kept after deactivation' );

echo "== Uninstall without opt-in keeps data\n";
$settings                             = get_option( Settings::OPTION );
$settings['delete_data_on_uninstall'] = false;
update_option( Settings::OPTION, $settings );
aet_uninstall( $wp_dir );
aet_check( Installer::table( 'assignments' ) === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Installer::table( 'assignments' ) ) ), 'tables kept when deletion not enabled' );
wp_cache_flush();
aet_check( false !== get_option( Settings::OPTION ), 'settings kept when deletion not enabled' );

echo "== Uninstall with opt-in removes plugin data\n";
$settings['delete_data_on_uninstall'] = true;
update_option( Settings::OPTION, $settings );
aet_uninstall( $wp_dir );
wp_cache_flush();
$GLOBALS['wp_roles'] = new WP_Roles();
foreach ( Installer::TABLES as $name ) {
	$table = Installer::table( $name );
	aet_check( null === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ), "table {$table} dropped" );
}
aet_check( false === get_option( Settings::OPTION ) && false === get_option( Installer::DB_OPTION ), 'options deleted' );
aet_check( ! get_role( 'aet_reporter' ) && ! get_role( 'aet_managing_editor' ), 'custom roles removed' );
aet_check( in_array( 'contributor', get_userdata( $reporter )->roles, true ), 'reporters reassigned to contributor' );
aet_check( ! get_role( 'editor' )->has_cap( 'aet_view_dashboard' ), 'plugin caps revoked from core roles' );
aet_check( get_role( 'editor' )->has_cap( 'edit_others_posts' ), 'core caps untouched by uninstall' );
aet_check( 'publish' === get_post_status( $post_id ), 'articles themselves are never deleted' );
aet_check( '' === (string) get_post_meta( $post_id, '_aet_state', true ), 'plugin post meta removed' );

echo "\n{$aet_passes} passed, {$aet_failures} failed\n";
exit( $aet_failures > 0 ? 1 : 0 );
