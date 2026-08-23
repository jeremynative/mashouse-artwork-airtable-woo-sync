<?php
/**
 * Plugin Name: Ma Airtable Library
 * Description: Syncs Airtable library records into WordPress book posts, plus search and highlights shortcodes.
 * Version: 0.3.29
 * Author: Ma's House
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MA_LIBRARY_OPTION_TOKEN', 'ma_library_airtable_token' );
define( 'MA_LIBRARY_OPTION_BASE', 'ma_library_airtable_base' );
define( 'MA_LIBRARY_OPTION_TABLE', 'ma_library_airtable_table' );
define( 'MA_LIBRARY_OPTION_UPDATE_MANIFEST', 'ma_library_update_manifest' );
define( 'MA_LIBRARY_OPTION_TURNSTILE_SITE_KEY', 'ma_library_turnstile_site_key' );
define( 'MA_LIBRARY_OPTION_TURNSTILE_SECRET_KEY', 'ma_library_turnstile_secret_key' );
define( 'MA_LIBRARY_OPTION_SYNC_OFFSET', 'ma_library_airtable_sync_offset' );
define( 'MA_LIBRARY_SYNC_HOOK', 'ma_library_sync_books' );
define( 'MA_LIBRARY_LOAN_REMINDER_HOOK', 'ma_library_loan_return_reminders' );
define( 'MA_LIBRARY_PATRONS_TABLE', 'Library Patrons' );
define( 'MA_LIBRARY_SYNC_LOCK', 'ma_library_sync_lock' );
define( 'MA_LIBRARY_SYNC_BATCH_SIZE', 10 );
define( 'MA_LIBRARY_VERSION', '0.3.29' );

add_filter( 'cron_schedules', 'ma_library_cron_schedules' );
function ma_library_cron_schedules( $schedules ) {
	$schedules['ma_library_slow_sync'] = array(
		'interval' => 2 * HOUR_IN_SECONDS,
		'display'  => 'Every 2 hours for Ma Library slow sync',
	);
	return $schedules;
}

register_activation_hook( __FILE__, 'ma_library_activate' );
function ma_library_activate() {
	ma_library_register_book_post_type();
	ma_library_register_rewrite_rules();
	flush_rewrite_rules();

	if ( ! wp_next_scheduled( MA_LIBRARY_SYNC_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'ma_library_slow_sync', MA_LIBRARY_SYNC_HOOK );
	}
	if ( ! wp_next_scheduled( MA_LIBRARY_LOAN_REMINDER_HOOK ) ) {
		wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', MA_LIBRARY_LOAN_REMINDER_HOOK );
	}
}

register_deactivation_hook( __FILE__, 'ma_library_deactivate' );
function ma_library_deactivate() {
	wp_clear_scheduled_hook( MA_LIBRARY_SYNC_HOOK );
	wp_clear_scheduled_hook( MA_LIBRARY_LOAN_REMINDER_HOOK );
	flush_rewrite_rules();
}

add_action( 'init', 'ma_library_maybe_schedule_events' );
function ma_library_maybe_schedule_events() {
	if ( wp_next_scheduled( MA_LIBRARY_SYNC_HOOK ) && 'ma_library_slow_sync' !== wp_get_schedule( MA_LIBRARY_SYNC_HOOK ) ) {
		wp_clear_scheduled_hook( MA_LIBRARY_SYNC_HOOK );
	}

	if ( ! wp_next_scheduled( MA_LIBRARY_SYNC_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'ma_library_slow_sync', MA_LIBRARY_SYNC_HOOK );
	}
	if ( ! wp_next_scheduled( MA_LIBRARY_LOAN_REMINDER_HOOK ) ) {
		wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', MA_LIBRARY_LOAN_REMINDER_HOOK );
	}
}

add_action( 'init', 'ma_library_register_book_post_type' );
function ma_library_register_book_post_type() {
	register_post_type(
		'book',
		array(
			'labels'       => array(
				'name'          => 'Books',
				'singular_name' => 'Book',
				'add_new_item'  => 'Add New Book',
				'edit_item'     => 'Edit Book',
				'search_items'  => 'Search Books',
			),
			'public'       => true,
			'has_archive'  => 'library',
			'menu_icon'    => 'dashicons-book',
			'rewrite'      => array(
				'slug'       => 'library',
				'with_front' => false,
			),
			'show_in_rest' => true,
			'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields' ),
		)
	);

	$rest_meta = array(
		'_ma_library_airtable_id',
		'_ma_library_author',
		'_ma_library_isbn',
		'_ma_library_date',
		'_ma_library_publisher',
		'_ma_library_tags',
		'_ma_library_ai_tags',
		'_ma_library_cover_url',
		'_ma_library_catalog_url',
		'_ma_library_highlight',
		'_ma_library_note',
		'_ma_library_loan_status',
		'_ma_library_current_borrower',
		'_ma_library_checkout_date',
		'_ma_library_return_due_date',
		'_ma_library_description_source',
		'_ma_library_social_caption',
		'_ma_library_short_description',
		'_ma_library_caption_review_status',
		'_ma_library_caption_last_reviewed',
		'_ma_library_needs_manual_review',
		'_ma_library_do_not_post',
		'_ma_library_social_post_category',
		'_ma_library_research_source_url',
	);

	foreach ( $rest_meta as $meta_key ) {
		register_post_meta(
			'book',
			$meta_key,
			array(
				'show_in_rest'      => true,
				'single'            => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => function() {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}
}

add_filter( 'the_title', 'ma_library_decode_book_title', 10, 2 );
function ma_library_decode_book_title( $title, $post_id = 0 ) {
	if ( $post_id && 'book' === get_post_type( $post_id ) ) {
		return ma_library_clean_text( $title );
	}

	return $title;
}

add_action( 'wp_head', 'ma_library_single_book_title_style', 30 );
function ma_library_single_book_title_style() {
	if ( ! is_singular( 'book' ) ) {
		return;
	}
	?>
	<style id="ma-library-single-book-title-style">
		.single-book .entry-title,
		.single-book h1.entry-title,
		.single-book .nv-single-post-wrap h1,
		.single-book .neve-main h1 {
			font-size: clamp(1.85rem, 3.2vw, 2.7rem) !important;
			letter-spacing: 0 !important;
			line-height: 1.12 !important;
			margin-bottom: 1rem !important;
			max-width: 900px;
		}
		@media (max-width: 700px) {
			.single-book .entry-title,
			.single-book h1.entry-title,
			.single-book .nv-single-post-wrap h1,
			.single-book .neve-main h1 {
				font-size: clamp(1.55rem, 8vw, 2.1rem) !important;
			}
		}
	</style>
	<?php
}

function ma_library_clean_text( $text ) {
	$text = wp_strip_all_tags( (string) $text );
	for ( $i = 0; $i < 3; $i++ ) {
		$decoded = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) );
		if ( $decoded === $text ) {
			break;
		}
		$text = $decoded;
	}

	$text = str_replace( "\xc2\xa0", ' ', $text );
	return trim( preg_replace( '/\s+/', ' ', $text ) );
}

add_action( 'init', 'ma_library_register_rewrite_rules' );
function ma_library_register_rewrite_rules() {
	add_rewrite_rule( '^library/tag/([^/]+)/?$', 'index.php?ma_library_tag=$matches[1]', 'top' );
	add_rewrite_rule( '^library/tags/([^/]+)/?$', 'index.php?ma_library_tag=$matches[1]', 'top' );
	add_rewrite_rule( '^library/author/([^/]+)/?$', 'index.php?ma_library_author=$matches[1]', 'top' );
	add_rewrite_rule( '^library/authors/([^/]+)/?$', 'index.php?ma_library_author=$matches[1]', 'top' );
	add_rewrite_rule( '^library/checkout/?$', 'index.php?ma_library_checkout=1', 'top' );
}

add_filter( 'query_vars', 'ma_library_query_vars' );
function ma_library_query_vars( $vars ) {
	$vars[] = 'ma_library_tag';
	$vars[] = 'ma_library_author';
	$vars[] = 'ma_library_checkout';
	return $vars;
}

add_action( 'template_redirect', 'ma_library_render_virtual_library_routes', 0 );
function ma_library_render_virtual_library_routes() {
	$request_path = ma_library_current_library_request_path();
	if ( ! $request_path ) {
		return;
	}

	if ( preg_match( '/^library\/tags?\/([^\/]+)\/?$/', $request_path, $matches ) ) {
		set_query_var( 'ma_library_tag', sanitize_title( rawurldecode( $matches[1] ) ) );
		ma_library_render_tag_page();
		exit;
	}

	if ( preg_match( '/^library\/authors?\/([^\/]+)\/?$/', $request_path, $matches ) ) {
		set_query_var( 'ma_library_author', sanitize_title( rawurldecode( $matches[1] ) ) );
		ma_library_render_author_page();
		exit;
	}

	if ( preg_match( '/^library\/checkout\/?$/', $request_path ) ) {
		set_query_var( 'ma_library_checkout', 1 );
		ma_library_render_checkout_page();
		exit;
	}
}

add_action( 'init', 'ma_library_maybe_flush_rewrites', 30 );
function ma_library_maybe_flush_rewrites() {
	if ( get_option( 'ma_library_rewrite_version' ) === MA_LIBRARY_VERSION ) {
		return;
	}

	ma_library_register_book_post_type();
	ma_library_register_rewrite_rules();
	flush_rewrite_rules( false );
	update_option( 'ma_library_rewrite_version', MA_LIBRARY_VERSION, false );
}

add_filter( 'term_link', 'ma_library_filter_tag_link', 10, 3 );
function ma_library_filter_tag_link( $url, $term, $taxonomy ) {
	if ( 'post_tag' !== $taxonomy || empty( $term->slug ) ) {
		return $url;
	}

	return home_url( '/library/tags/' . $term->slug . '/' );
}

add_action( 'template_redirect', 'ma_library_redirect_default_tag_archive', 1 );
function ma_library_redirect_default_tag_archive() {
	if ( ! is_tag() ) {
		return;
	}

	$term = get_queried_object();
	if ( empty( $term->slug ) ) {
		return;
	}

	wp_safe_redirect( home_url( '/library/tags/' . $term->slug . '/' ), 301 );
	exit;
}

add_action( MA_LIBRARY_SYNC_HOOK, 'ma_library_sync_books_from_airtable' );
add_action( MA_LIBRARY_LOAN_REMINDER_HOOK, 'ma_library_send_loan_return_reminders' );

function ma_library_send_loan_return_reminders() {
	$formula = "AND({Status}='On Loan')";
	$records = ma_library_fetch_airtable_records_from_table( MA_LIBRARY_PATRONS_TABLE, $formula );
	$today = current_time( 'Y-m-d' );

	foreach ( $records as $record ) {
		$fields = $record['fields'] ?? array();
		$due = $fields['Return Due Date'] ?? '';
		$email = sanitize_email( $fields['Email'] ?? '' );
		if ( ! $due || $due > $today || ! is_email( $email ) ) {
			continue;
		}

		$book_record_id = $fields['Book Airtable Record ID'] ?? '';
		if ( $book_record_id && ! ma_library_airtable_book_is_on_loan( $book_record_id ) ) {
			ma_library_airtable_request(
				MA_LIBRARY_PATRONS_TABLE,
				$record['id'],
				array(
					'method' => 'PATCH',
					'body'   => wp_json_encode( array( 'fields' => array( 'Status' => 'Returned' ), 'typecast' => true ) ),
				)
			);
			continue;
		}

		$last = $fields['Last Reminder Sent'] ?? '';
		if ( $last && strtotime( $last ) > strtotime( '-3 days', current_time( 'timestamp' ) ) ) {
			continue;
		}

		$title = $fields['Book Title'] ?? 'your Ma\'s House Library book';
		$subject = 'Reminder: Ma\'s House Library book return';
		$message = sprintf(
			"Hi %s,\n\nThis is a friendly reminder to return %s to the Ma's House Library. It was due back on %s.\n\nIf you have already returned it, thank you. We will stop reminders once the book is marked available in the library catalog.\n\nMa's House",
			$fields['Patron Name'] ?? '',
			$title,
			$due
		);

		add_filter( 'wp_mail_from', 'ma_library_reminder_mail_from' );
		add_filter( 'wp_mail_from_name', 'ma_library_reminder_mail_from_name' );
		wp_mail( $email, $subject, $message );
		remove_filter( 'wp_mail_from', 'ma_library_reminder_mail_from' );
		remove_filter( 'wp_mail_from_name', 'ma_library_reminder_mail_from_name' );

		ma_library_airtable_request(
			MA_LIBRARY_PATRONS_TABLE,
			$record['id'],
			array(
				'method' => 'PATCH',
				'body'   => wp_json_encode(
					array(
						'fields' => array(
							'Last Reminder Sent' => current_time( 'c' ),
							'Reminder Count'     => absint( $fields['Reminder Count'] ?? 0 ) + 1,
						),
						'typecast' => true,
					)
				),
			)
		);
	}
}

function ma_library_reminder_mail_from() {
	return 'mashousestudio@gmail.com';
}

function ma_library_reminder_mail_from_name() {
	return 'Ma\'s House Library';
}

function ma_library_airtable_book_is_on_loan( $airtable_id ) {
	$record = ma_library_airtable_request( get_option( MA_LIBRARY_OPTION_TABLE, 'Library' ), $airtable_id );
	if ( is_wp_error( $record ) ) {
		return true;
	}
	return 'On Loan' === ( $record['fields']['Loan Status'] ?? '' );
}

add_action( 'admin_menu', 'ma_library_register_settings_page' );
function ma_library_register_settings_page() {
	add_options_page(
		'Ma Library',
		'Ma Library',
		'manage_options',
		'ma-library',
		'ma_library_render_settings_page'
	);
}

function ma_library_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'ma-library' ) );
	}

	$message = '';
	if ( isset( $_POST['ma_library_save'] ) && check_admin_referer( 'ma_library_save' ) ) {
		update_option( MA_LIBRARY_OPTION_TOKEN, sanitize_text_field( wp_unslash( $_POST['ma_library_token'] ?? '' ) ), false );
		update_option( MA_LIBRARY_OPTION_BASE, sanitize_text_field( wp_unslash( $_POST['ma_library_base'] ?? '' ) ), false );
		update_option( MA_LIBRARY_OPTION_TABLE, sanitize_text_field( wp_unslash( $_POST['ma_library_table'] ?? 'Library' ) ), false );
		update_option( MA_LIBRARY_OPTION_UPDATE_MANIFEST, esc_url_raw( wp_unslash( $_POST['ma_library_update_manifest'] ?? '' ) ), false );
		update_option( MA_LIBRARY_OPTION_TURNSTILE_SITE_KEY, sanitize_text_field( wp_unslash( $_POST['ma_library_turnstile_site_key'] ?? '' ) ), false );
		update_option( MA_LIBRARY_OPTION_TURNSTILE_SECRET_KEY, sanitize_text_field( wp_unslash( $_POST['ma_library_turnstile_secret_key'] ?? '' ) ), false );
		delete_transient( 'ma_library_highlights' );
		$message = 'Settings saved.';
	}

	if ( isset( $_POST['ma_library_sync'] ) && check_admin_referer( 'ma_library_sync' ) ) {
		$result = ma_library_sync_books_from_airtable();
		$message = $result['locked'] ? 'A library sync is already running. Try again in a few minutes.' : sprintf(
			'Synced a small batch of %d books. Created %d, updated %d. %s',
			(int) $result['seen'],
			(int) $result['created'],
			(int) $result['updated'],
			$result['complete'] ? 'This pass reached the end of Airtable and will begin from the top next time.' : 'The next small batch will continue automatically.'
		);
	}

	$token = get_option( MA_LIBRARY_OPTION_TOKEN, '' );
	$base  = get_option( MA_LIBRARY_OPTION_BASE, '' );
	$table = get_option( MA_LIBRARY_OPTION_TABLE, 'Library' );
	$update_manifest = get_option( MA_LIBRARY_OPTION_UPDATE_MANIFEST, '' );
	$turnstile_site_key = get_option( MA_LIBRARY_OPTION_TURNSTILE_SITE_KEY, '' );
	$turnstile_secret_key = get_option( MA_LIBRARY_OPTION_TURNSTILE_SECRET_KEY, '' );
	?>
	<div class="wrap">
		<h1>Ma Library</h1>
		<?php if ( $message ) : ?>
			<div class="notice notice-success"><p><?php echo esc_html( $message ); ?></p></div>
		<?php endif; ?>
		<form method="post">
			<?php wp_nonce_field( 'ma_library_save' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ma_library_token">Airtable token</label></th>
					<td><input id="ma_library_token" name="ma_library_token" type="password" class="regular-text" value="<?php echo esc_attr( $token ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ma_library_base">Airtable base ID</label></th>
					<td><input id="ma_library_base" name="ma_library_base" type="text" class="regular-text" value="<?php echo esc_attr( $base ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ma_library_table">Airtable table</label></th>
					<td><input id="ma_library_table" name="ma_library_table" type="text" class="regular-text" value="<?php echo esc_attr( $table ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ma_library_update_manifest">Update manifest URL</label></th>
					<td>
						<input id="ma_library_update_manifest" name="ma_library_update_manifest" type="url" class="regular-text" value="<?php echo esc_attr( $update_manifest ); ?>">
						<p class="description">Optional. Host the generated manifest JSON somewhere public to enable normal WordPress plugin updates.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ma_library_turnstile_site_key">Turnstile site key</label></th>
					<td><input id="ma_library_turnstile_site_key" name="ma_library_turnstile_site_key" type="text" class="regular-text" value="<?php echo esc_attr( $turnstile_site_key ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ma_library_turnstile_secret_key">Turnstile secret key</label></th>
					<td>
						<input id="ma_library_turnstile_secret_key" name="ma_library_turnstile_secret_key" type="password" class="regular-text" value="<?php echo esc_attr( $turnstile_secret_key ); ?>">
						<p class="description">Required for public checkout. The managed widget normally verifies visitors without asking them to solve anything.</p>
					</td>
				</tr>
			</table>
			<p><button class="button button-primary" type="submit" name="ma_library_save" value="1">Save settings</button></p>
		</form>
		<form method="post">
			<?php wp_nonce_field( 'ma_library_sync' ); ?>
			<p><button class="button" type="submit" name="ma_library_sync" value="1">Sync next small batch</button></p>
		</form>
		<p>Use <code>[ma_library_search]</code> on the library page and <code>[ma_library_highlights limit="6"]</code> where featured books should appear. Each synced Airtable record becomes a public <code>book</code> post under <code>/library/</code> for FS Poster.</p>
	</div>
	<?php
}

add_action( 'rest_api_init', 'ma_library_register_rest_routes' );
function ma_library_register_rest_routes() {
	register_rest_route(
		'ma-library/v1',
		'/search',
		array(
			'methods'             => 'GET',
			'callback'            => 'ma_library_rest_search',
			'permission_callback' => '__return_true',
			'args'                => array(
				'q' => array(
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);

	register_rest_route(
		'ma-library/v1',
		'/highlights',
		array(
			'methods'             => 'GET',
			'callback'            => 'ma_library_rest_highlights',
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		'ma-library/v1',
		'/tag/(?P<tag>[a-z0-9-]+)',
		array(
			'methods'             => 'GET',
			'callback'            => 'ma_library_rest_tag',
			'permission_callback' => '__return_true',
			'args'                => array(
				'tag' => array(
					'sanitize_callback' => 'sanitize_title',
				),
			),
		)
	);

	register_rest_route(
		'ma-library/v1',
		'/author/(?P<author>[a-z0-9-]+)',
		array(
			'methods'             => 'GET',
			'callback'            => 'ma_library_rest_author',
			'permission_callback' => '__return_true',
			'args'                => array(
				'author' => array(
					'sanitize_callback' => 'sanitize_title',
				),
			),
		)
	);

	register_rest_route(
		'ma-library/v1',
		'/sync-batch',
		array(
			'methods'             => 'POST',
			'callback'            => 'ma_library_rest_sync_batch',
			'permission_callback' => function() {
				return current_user_can( 'manage_options' );
			},
			'args'                => array(
				'offset' => array(
					'sanitize_callback' => 'sanitize_text_field',
				),
				'pageSize' => array(
					'default'           => 25,
					'sanitize_callback' => 'absint',
				),
			),
		)
	);

	register_rest_route(
		'ma-library/v1',
		'/checkout-search',
		array(
			'methods'             => 'GET',
			'callback'            => 'ma_library_rest_checkout_search',
			'permission_callback' => '__return_true',
			'args'                => array(
				'q' => array(
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);

	register_rest_route(
		'ma-library/v1',
		'/checkout',
		array(
			'methods'             => 'POST',
			'callback'            => 'ma_library_rest_checkout',
			'permission_callback' => '__return_true',
		)
	);
}

function ma_library_rest_search( WP_REST_Request $request ) {
	$query = trim( (string) $request->get_param( 'q' ) );
	$posts = ma_library_search_book_posts( $query );

	return rest_ensure_response(
		array(
			'items' => array_map( 'ma_library_public_post', $posts ),
		)
	);
}

function ma_library_rest_highlights() {
	$cached = get_transient( 'ma_library_highlights' );
	if ( false !== $cached ) {
		return rest_ensure_response( array( 'items' => $cached ) );
	}

	$posts = ma_library_highlight_book_posts();
	$items = array_map( 'ma_library_public_post', $posts );
	set_transient( 'ma_library_highlights', $items, 30 * MINUTE_IN_SECONDS );

	return rest_ensure_response( array( 'items' => $items ) );
}

function ma_library_rest_tag( WP_REST_Request $request ) {
	$tag = sanitize_title( (string) $request->get_param( 'tag' ) );
	$posts = ma_library_tagged_book_posts( $tag );

	return rest_ensure_response(
		array(
			'items' => array_map( 'ma_library_public_post', $posts ),
		)
	);
}

function ma_library_rest_author( WP_REST_Request $request ) {
	$author = sanitize_title( (string) $request->get_param( 'author' ) );
	$posts = ma_library_author_book_posts( $author );

	return rest_ensure_response(
		array(
			'items' => array_map( 'ma_library_public_post', $posts ),
		)
	);
}

function ma_library_rest_sync_batch( WP_REST_Request $request ) {
	if ( get_transient( MA_LIBRARY_SYNC_LOCK ) ) {
		return rest_ensure_response(
			array(
				'seen'       => 0,
				'created'    => 0,
				'updated'    => 0,
				'nextOffset' => get_option( MA_LIBRARY_OPTION_SYNC_OFFSET, '' ),
				'locked'     => true,
				'message'    => 'A library sync is already running. Please wait a few minutes before starting another batch.',
			)
		);
	}

	set_transient( MA_LIBRARY_SYNC_LOCK, 1, 5 * MINUTE_IN_SECONDS );
	$page_size = min( MA_LIBRARY_SYNC_BATCH_SIZE, max( 1, absint( $request->get_param( 'pageSize' ) ) ) );
	$page = ma_library_fetch_airtable_page( $request->get_param( 'offset' ), $page_size );
	$result = array(
		'seen'       => 0,
		'created'    => 0,
		'updated'    => 0,
		'nextOffset' => $page['offset'] ?? '',
		'locked'     => false,
	);

	foreach ( $page['records'] as $record ) {
		$record_result = ma_library_sync_airtable_record( $record );
		$result['seen'] += $record_result['seen'];
		$result['created'] += $record_result['created'];
		$result['updated'] += $record_result['updated'];
	}

	delete_transient( 'ma_library_highlights' );
	delete_transient( MA_LIBRARY_SYNC_LOCK );
	return rest_ensure_response( $result );
}

function ma_library_rest_checkout_search( WP_REST_Request $request ) {
	$query = trim( (string) $request->get_param( 'q' ) );
	if ( strlen( $query ) < 2 ) {
		return rest_ensure_response( array( 'items' => array() ) );
	}

	$tax_posts = get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'publish',
			'posts_per_page' => 12,
			's'              => $query,
		)
	);

	$items = array();
	foreach ( $posts as $post ) {
		$items[] = ma_library_checkout_book_payload( $post->ID );
	}

	return rest_ensure_response( array( 'items' => $items ) );
}

function ma_library_rest_checkout( WP_REST_Request $request ) {
	$honeypot = sanitize_text_field( (string) $request->get_param( 'website' ) );
	$physical_confirmation = sanitize_text_field( (string) $request->get_param( 'physicalConfirmation' ) );
	if ( $honeypot ) {
		return new WP_Error( 'ma_library_checkout_rejected', 'The checkout could not be saved.', array( 'status' => 400 ) );
	}
	if ( 'physical_book_in_hand' !== $physical_confirmation ) {
		return new WP_Error( 'ma_library_checkout_physical_confirmation', 'Please confirm that you are at Ma\'s House and have the physical book in hand. The library does not provide e-books, downloads, or shipping.', array( 'status' => 400 ) );
	}

	$turnstile = ma_library_verify_turnstile( $request );
	if ( is_wp_error( $turnstile ) ) {
		return $turnstile;
	}

	$name = sanitize_text_field( (string) $request->get_param( 'name' ) );
	$email = sanitize_email( (string) $request->get_param( 'email' ) );
	$post_id = absint( $request->get_param( 'postId' ) );
	$title = sanitize_text_field( (string) $request->get_param( 'title' ) );

	if ( ! $name || ! is_email( $email ) ) {
		return new WP_Error( 'ma_library_checkout_contact', 'Please enter a valid name and email.', array( 'status' => 400 ) );
	}

	$rate_key = 'ma_library_checkout_rate_' . md5( strtolower( $email ) . '|' . sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ) );
	$rate_count = (int) get_transient( $rate_key );
	if ( $rate_count >= 5 ) {
		return new WP_Error( 'ma_library_checkout_rate_limited', 'Too many checkout attempts were received. Please ask a Ma\'s House staff member for help.', array( 'status' => 429 ) );
	}

	if ( ! $post_id && $title ) {
		$post = ma_library_find_book_by_title( $title );
		$post_id = $post ? $post->ID : 0;
	}

	if ( ! $post_id || 'book' !== get_post_type( $post_id ) ) {
		return new WP_Error( 'ma_library_checkout_book', 'Please choose a book from the library catalog.', array( 'status' => 400 ) );
	}

	$airtable_id = get_post_meta( $post_id, '_ma_library_airtable_id', true );
	if ( ! $airtable_id ) {
		return new WP_Error( 'ma_library_checkout_unavailable', 'This book is not ready for online checkout yet.', array( 'status' => 400 ) );
	}

	$status = get_post_meta( $post_id, '_ma_library_loan_status', true );
	if ( 'On Loan' === $status ) {
		return new WP_Error( 'ma_library_checkout_on_loan', 'This book is already on loan.', array( 'status' => 409 ) );
	}

	$checkout_date = current_time( 'Y-m-d' );
	$due_date = gmdate( 'Y-m-d', strtotime( $checkout_date . ' +14 days' ) );
	$patron = ma_library_airtable_request(
		MA_LIBRARY_PATRONS_TABLE,
		'',
		array(
			'method' => 'POST',
			'body'   => wp_json_encode(
				array(
					'fields' => array(
						'Patron Name'             => $name,
						'Email'                   => $email,
						'Book Title'              => get_the_title( $post_id ),
						'Book Airtable Record ID' => $airtable_id,
						'Checkout Date'           => $checkout_date,
						'Return Due Date'         => $due_date,
						'Status'                  => 'On Loan',
						'Reminder Count'          => 0,
					),
					'typecast' => true,
				)
			),
		)
	);

	if ( is_wp_error( $patron ) || empty( $patron['id'] ) ) {
		return new WP_Error( 'ma_library_checkout_airtable', 'The checkout could not be saved. Please try again.', array( 'status' => 500 ) );
	}

	ma_library_airtable_request(
		get_option( MA_LIBRARY_OPTION_TABLE, 'Library' ),
		$airtable_id,
		array(
			'method' => 'PATCH',
			'body'   => wp_json_encode(
				array(
					'fields' => array(
						'Loan Status'             => 'On Loan',
						'Current Borrower Name'   => $name,
						'Current Borrower Email'  => $email,
						'Checkout Date'           => $checkout_date,
						'Return Due Date'         => $due_date,
						'Last Checkout Record ID' => $patron['id'],
					),
					'typecast' => true,
				)
			),
		)
	);

	update_post_meta( $post_id, '_ma_library_loan_status', 'On Loan' );
	update_post_meta( $post_id, '_ma_library_current_borrower', $name );
	update_post_meta( $post_id, '_ma_library_checkout_date', $checkout_date );
	update_post_meta( $post_id, '_ma_library_return_due_date', $due_date );
	set_transient( $rate_key, $rate_count + 1, 15 * MINUTE_IN_SECONDS );

	return rest_ensure_response(
		array(
			'ok'      => true,
			'title'   => get_the_title( $post_id ),
			'dueDate' => $due_date,
			'message' => 'Checkout saved. Please return this book by ' . $due_date . '.',
		)
	);
}

function ma_library_verify_turnstile( WP_REST_Request $request ) {
	$secret = get_option( MA_LIBRARY_OPTION_TURNSTILE_SECRET_KEY, '' );
	$token = sanitize_text_field( (string) $request->get_param( 'turnstileToken' ) );
	if ( ! $secret || ! $token ) {
		return new WP_Error( 'ma_library_checkout_verification_required', 'Please complete the quick security check and try again.', array( 'status' => 403 ) );
	}

	$response = wp_remote_post(
		'https://challenges.cloudflare.com/turnstile/v0/siteverify',
		array(
			'timeout' => 8,
			'body' => array(
				'secret' => $secret,
				'response' => $token,
				'remoteip' => sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ),
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		return new WP_Error( 'ma_library_checkout_verification_unavailable', 'The security check is temporarily unavailable. Please try again.', array( 'status' => 503 ) );
	}

	$result = json_decode( wp_remote_retrieve_body( $response ), true );
	$expected_host = wp_parse_url( home_url(), PHP_URL_HOST );
	if (
		empty( $result['success'] ) ||
		( ! empty( $result['action'] ) && 'library_checkout' !== $result['action'] ) ||
		( ! empty( $result['hostname'] ) && $expected_host && strtolower( $expected_host ) !== strtolower( $result['hostname'] ) )
	) {
		return new WP_Error( 'ma_library_checkout_verification_failed', 'The security check expired or could not be verified. Please try again.', array( 'status' => 403 ) );
	}

	return true;
}

function ma_library_airtable_url( $query_args = array() ) {
	$token = get_option( MA_LIBRARY_OPTION_TOKEN, '' );
	$base  = get_option( MA_LIBRARY_OPTION_BASE, '' );
	$table = get_option( MA_LIBRARY_OPTION_TABLE, 'Library' );

	if ( ! $token || ! $base || ! $table ) {
		return '';
	}

	return add_query_arg(
		array_filter( $query_args ),
		'https://api.airtable.com/v0/' . rawurlencode( $base ) . '/' . rawurlencode( $table )
	);
}

function ma_library_airtable_request( $table, $record_id = '', $args = array() ) {
	$token = get_option( MA_LIBRARY_OPTION_TOKEN, '' );
	$base = get_option( MA_LIBRARY_OPTION_BASE, '' );
	if ( ! $token || ! $base || ! $table ) {
		return new WP_Error( 'ma_library_airtable_config', 'Airtable is not configured.' );
	}

	$url = 'https://api.airtable.com/v0/' . rawurlencode( $base ) . '/' . rawurlencode( $table );
	if ( $record_id ) {
		$url .= '/' . rawurlencode( $record_id );
	}

	$response = wp_remote_request(
		$url,
		array_merge(
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
			),
			$args
		)
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	$code = wp_remote_retrieve_response_code( $response );
	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error( 'ma_library_airtable_request', 'Airtable request failed.', array( 'status' => $code, 'body' => $body ) );
	}

	return is_array( $body ) ? $body : array();
}

function ma_library_fetch_airtable_page( $offset = '', $page_size = 100, $formula = '' ) {
	$url = ma_library_airtable_url(
		array(
			'pageSize'         => $page_size,
			'filterByFormula' => $formula,
			'offset'          => $offset,
		)
	);

	if ( ! $url ) {
		return array(
			'records' => array(),
			'offset'  => '',
		);
	}

	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . get_option( MA_LIBRARY_OPTION_TOKEN, '' ),
			),
		)
	);

	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return array(
			'records' => array(),
			'offset'  => '',
		);
	}

	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	return array(
		'records' => is_array( $body['records'] ?? null ) ? $body['records'] : array(),
		'offset'  => $body['offset'] ?? '',
	);
}

function ma_library_fetch_airtable_records( $formula = '' ) {
	$records = array();
	$offset = '';

	do {
		$page = ma_library_fetch_airtable_page( $offset, 100, $formula );
		$records = array_merge( $records, $page['records'] );
		$offset = $page['offset'];
	} while ( $offset );

	return $records;
}

function ma_library_fetch_airtable_records_from_table( $table, $formula = '' ) {
	$token = get_option( MA_LIBRARY_OPTION_TOKEN, '' );
	$base = get_option( MA_LIBRARY_OPTION_BASE, '' );
	if ( ! $token || ! $base || ! $table ) {
		return array();
	}

	$records = array();
	$offset = '';
	do {
		$url = add_query_arg(
			array_filter(
				array(
					'pageSize'         => 100,
					'filterByFormula' => $formula,
					'offset'          => $offset,
				)
			),
			'https://api.airtable.com/v0/' . rawurlencode( $base ) . '/' . rawurlencode( $table )
		);
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			break;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$records = array_merge( $records, is_array( $body['records'] ?? null ) ? $body['records'] : array() );
		$offset = $body['offset'] ?? '';
	} while ( $offset );

	return $records;
}

function ma_library_sync_books_from_airtable() {
	if ( get_transient( MA_LIBRARY_SYNC_LOCK ) ) {
		return array(
			'seen'     => 0,
			'created'  => 0,
			'updated'  => 0,
			'complete' => false,
			'locked'   => true,
		);
	}

	set_transient( MA_LIBRARY_SYNC_LOCK, 1, 5 * MINUTE_IN_SECONDS );
	$offset = get_option( MA_LIBRARY_OPTION_SYNC_OFFSET, '' );
	$page = ma_library_fetch_airtable_page( $offset, MA_LIBRARY_SYNC_BATCH_SIZE );
	$records = $page['records'];
	$result = array(
		'seen'     => 0,
		'created'  => 0,
		'updated'  => 0,
		'complete' => empty( $page['offset'] ),
		'locked'   => false,
	);

	foreach ( $records as $record ) {
		$record_result = ma_library_sync_airtable_record( $record );
		$result['seen'] += $record_result['seen'];
		$result['created'] += $record_result['created'];
		$result['updated'] += $record_result['updated'];
	}

	if ( $page['offset'] ) {
		update_option( MA_LIBRARY_OPTION_SYNC_OFFSET, sanitize_text_field( $page['offset'] ), false );
	} else {
		update_option( MA_LIBRARY_OPTION_SYNC_OFFSET, '', false );
	}

	if ( $result['seen'] ) {
		delete_transient( 'ma_library_highlights' );
	}
	delete_transient( MA_LIBRARY_SYNC_LOCK );
	return $result;
}

function ma_library_sync_airtable_record( $record ) {
	$result = array(
		'seen'    => 0,
		'created' => 0,
		'updated' => 0,
	);
	$fields = $record['fields'] ?? array();
	if ( empty( $fields['Title'] ) ) {
		return $result;
	}

	$result['seen']++;
	$post_id = ma_library_find_book_post( $record['id'] );
	$title = sanitize_text_field( ma_library_clean_text( $fields['Title'] ) );
	$author = sanitize_text_field( ma_library_clean_text( $fields['Author'] ?? '' ) );
	$isbn = sanitize_text_field( ma_library_clean_text( $fields['ISBN13'] ?? ( $fields['ISBN'] ?? '' ) ) );
	$date = sanitize_text_field( ma_library_clean_text( $fields['Publication Date'] ?? '' ) );
	$description_data = ma_library_best_book_description( $fields, $title, $author, $isbn, $date );
	$existing_description = $post_id ? trim( wp_strip_all_tags( (string) get_post_field( 'post_content', $post_id ) ) ) : '';
	if (
		$post_id
		&& 'manual-editorial' === get_post_meta( $post_id, '_ma_library_description_source', true )
		&& '' !== $existing_description
		&& ! ma_library_is_weak_book_description( $existing_description, $title, $author, $date )
	) {
		$description_data = array(
			'description' => $existing_description,
			'source'      => 'manual-editorial',
		);
	}
	$postarr = array(
		'post_type'    => 'book',
		'post_status'  => 'publish',
		'post_title'   => $title,
		'post_content' => wp_kses_post( $description_data['description'] ),
		'post_excerpt' => wp_trim_words( wp_strip_all_tags( $description_data['description'] ), 35 ),
	);

	if ( $post_id ) {
		$postarr['ID'] = $post_id;
		$saved_id = wp_update_post( $postarr, true );
		$result['updated']++;
	} else {
		$saved_id = wp_insert_post( $postarr, true );
		$result['created']++;
	}

	if ( is_wp_error( $saved_id ) || ! $saved_id ) {
		return $result;
	}

	ma_library_update_book_meta( $saved_id, $record );
	update_post_meta( $saved_id, '_ma_library_description_source', sanitize_text_field( $description_data['source'] ) );
	if ( empty( $fields['WordPress Post ID'] ) || (string) $saved_id !== (string) $fields['WordPress Post ID'] ) {
		ma_library_update_airtable_wordpress_link( $record['id'], $saved_id );
	}
	return $result;
}

function ma_library_best_book_description( $fields, $title, $author, $isbn, $date ) {
	$airtable_description = trim( wp_strip_all_tags( (string) ( $fields['Description'] ?? '' ) ) );
	if ( ! ma_library_is_weak_book_description( $airtable_description, $title, $author, $date ) ) {
		return array(
			'description' => $airtable_description,
			'source'      => 'airtable',
		);
	}

	$enriched = ma_library_fetch_book_description( $isbn, $title, $author );
	if ( $enriched ) {
		return $enriched;
	}

	return array(
		'description' => '',
		'source'      => $airtable_description ? 'weak-airtable-hidden' : 'missing',
	);
}

function ma_library_is_weak_book_description( $description, $title, $author = '', $date = '' ) {
	$description = trim( wp_strip_all_tags( (string) $description ) );
	if ( '' === $description ) {
		return true;
	}

	$word_count = str_word_count( $description );
	if ( $word_count < 12 ) {
		return true;
	}

	$normalized_description = ma_library_normalize_description_text( $description );
	$normalized_title = ma_library_normalize_description_text( $title );
	$weak_boilerplate_phrases = array(
		'visitors can use this entry as a starting point',
		'supports research and browsing around',
		'is part of the ma s house library collection',
	);
	foreach ( $weak_boilerplate_phrases as $phrase ) {
		if ( false !== strpos( $normalized_description, $phrase ) ) {
			return true;
		}
	}
	if ( $normalized_title && $normalized_description === $normalized_title ) {
		return true;
	}
	if ( $normalized_title && 0 === strpos( $normalized_description, $normalized_title . ' by ' ) && $word_count < 38 ) {
		return true;
	}

	$author = trim( (string) $author );
	$date = trim( (string) $date );
	if ( $author || $date ) {
		$catalog_sentence = trim( implode( ' ', array_filter( array( $title, $author ? 'by ' . $author : '', $date ? '(' . $date . ')' : '' ) ) ) );
		if ( ma_library_normalize_description_text( $catalog_sentence ) === $normalized_description ) {
			return true;
		}
	}

	return false;
}

function ma_library_normalize_description_text( $text ) {
	$text = strtolower( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, get_bloginfo( 'charset' ) ) );
	$text = preg_replace( '/[^a-z0-9]+/', ' ', $text );
	return trim( preg_replace( '/\s+/', ' ', $text ) );
}

function ma_library_fetch_book_description( $isbn, $title, $author = '' ) {
	$isbn = preg_replace( '/[^0-9Xx]/', '', (string) $isbn );
	$cache_key = 'ma_library_book_description_' . md5( strtolower( $isbn . '|' . $title . '|' . $author ) );
	$cached = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$sources = array();
	if ( $isbn ) {
		$sources[] = ma_library_fetch_google_books_description( 'isbn:' . $isbn );
		$sources[] = ma_library_fetch_openlibrary_description_by_isbn( $isbn );
	}
	if ( $title ) {
		$query = 'intitle:' . $title;
		if ( $author ) {
			$query .= ' inauthor:' . $author;
		}
		$sources[] = ma_library_fetch_google_books_description( $query );
		$sources[] = ma_library_fetch_openlibrary_description_by_title( $title, $author );
	}

	foreach ( $sources as $source ) {
		if ( ! is_array( $source ) || empty( $source['description'] ) ) {
			continue;
		}
		$description = trim( wp_strip_all_tags( $source['description'] ) );
		if ( ma_library_is_weak_book_description( $description, $title, $author ) ) {
			continue;
		}
		$result = array(
			'description' => $description,
			'source'      => sanitize_text_field( $source['source'] ),
		);
		set_transient( $cache_key, $result, 30 * DAY_IN_SECONDS );
		return $result;
	}

	set_transient( $cache_key, array(), 7 * DAY_IN_SECONDS );
	return array();
}

function ma_library_fetch_google_books_description( $query ) {
	$url = add_query_arg(
		array(
			'q'          => $query,
			'maxResults' => 1,
			'printType'  => 'books',
			'fields'     => 'items(volumeInfo/title,volumeInfo/authors,volumeInfo/description)',
		),
		'https://www.googleapis.com/books/v1/volumes'
	);
	$response = wp_remote_get( $url, array( 'timeout' => 10 ) );
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return array();
	}
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	$description = $body['items'][0]['volumeInfo']['description'] ?? '';
	return $description ? array( 'description' => $description, 'source' => 'google-books' ) : array();
}

function ma_library_fetch_openlibrary_description_by_isbn( $isbn ) {
	$url = 'https://openlibrary.org/isbn/' . rawurlencode( $isbn ) . '.json';
	$response = wp_remote_get( $url, array( 'timeout' => 10 ) );
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return array();
	}
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	$description = $body['description'] ?? '';
	if ( is_array( $description ) ) {
		$description = $description['value'] ?? '';
	}
	return $description ? array( 'description' => $description, 'source' => 'openlibrary' ) : array();
}

function ma_library_fetch_openlibrary_description_by_title( $title, $author = '' ) {
	$args = array(
		'title' => $title,
		'limit' => 3,
		'fields' => 'key,title,author_name',
	);
	if ( $author ) {
		$args['author'] = $author;
	}
	$response = wp_remote_get( add_query_arg( $args, 'https://openlibrary.org/search.json' ), array( 'timeout' => 10 ) );
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return array();
	}
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	$docs = is_array( $body['docs'] ?? null ) ? $body['docs'] : array();
	foreach ( $docs as $doc ) {
		$key = $doc['key'] ?? '';
		if ( ! $key || 0 !== strpos( $key, '/works/' ) ) {
			continue;
		}
		$work = ma_library_fetch_openlibrary_work( $key );
		if ( $work ) {
			return $work;
		}
	}
	return array();
}

function ma_library_fetch_openlibrary_work( $key ) {
	$url = 'https://openlibrary.org' . $key . '.json';
	$response = wp_remote_get( $url, array( 'timeout' => 10 ) );
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return array();
	}
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	$description = $body['description'] ?? '';
	if ( is_array( $description ) ) {
		$description = $description['value'] ?? '';
	}
	return $description ? array( 'description' => $description, 'source' => 'openlibrary-title' ) : array();
}

function ma_library_find_book_post( $airtable_id ) {
	$existing = get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_ma_library_airtable_id',
			'meta_value'     => sanitize_text_field( $airtable_id ),
		)
	);

	return $existing ? (int) $existing[0] : 0;
}

function ma_library_update_book_meta( $post_id, $record ) {
	$fields = $record['fields'] ?? array();
	$airtable_tags = ma_library_split_tag_string( $fields['Tags'] ?? array() );
	$airtable_ai_tags = ma_library_split_tag_string( $fields['AI Tags'] ?? array() );
	$meta = array(
		'_ma_library_airtable_id' => $record['id'] ?? '',
		'_ma_library_author'      => ma_library_clean_text( $fields['Author'] ?? '' ),
		'_ma_library_isbn'        => ma_library_clean_text( $fields['ISBN13'] ?? ( $fields['ISBN'] ?? '' ) ),
		'_ma_library_date'        => ma_library_clean_text( $fields['Publication Date'] ?? '' ),
		'_ma_library_publisher'   => ma_library_clean_text( $fields['Publisher'] ?? '' ),
		'_ma_library_tags'        => implode( ', ', $airtable_tags ),
		'_ma_library_ai_tags'     => implode( ', ', $airtable_ai_tags ),
		'_ma_library_cover_url'   => $fields['Cover URL'] ?? '',
		'_ma_library_catalog_url' => $fields['Catalog URL'] ?? '',
		'_ma_library_highlight'   => ! empty( $fields['Website Highlight'] ) ? '1' : '0',
		'_ma_library_note'        => ma_library_clean_text( $fields['Highlight Note'] ?? '' ),
		'_ma_library_loan_status' => ma_library_clean_text( $fields['Loan Status'] ?? 'Available' ),
		'_ma_library_current_borrower' => ma_library_clean_text( $fields['Current Borrower Name'] ?? '' ),
		'_ma_library_checkout_date' => ma_library_clean_text( $fields['Checkout Date'] ?? '' ),
		'_ma_library_return_due_date' => ma_library_clean_text( $fields['Return Due Date'] ?? '' ),
		'_ma_library_social_caption' => ma_library_clean_text( $fields['Social Caption'] ?? '' ),
		'_ma_library_short_description' => ma_library_clean_text( $fields['Short Book Description'] ?? '' ),
		'_ma_library_caption_review_status' => ma_library_clean_text( $fields['Caption Review Status'] ?? '' ),
		'_ma_library_caption_last_reviewed' => ma_library_clean_text( $fields['Caption Last Reviewed'] ?? '' ),
		'_ma_library_needs_manual_review' => ma_library_airtable_truthy_string( $fields['Needs Manual Review'] ?? '' ),
		'_ma_library_do_not_post' => ma_library_airtable_truthy_string( $fields['Do Not Post'] ?? '' ),
		'_ma_library_social_post_category' => ma_library_clean_text( $fields['Social Post Category'] ?? '' ),
		'_ma_library_research_source_url' => esc_url_raw( (string) ( $fields['Research Source URL'] ?? '' ) ),
	);
	if ( 'manual-editorial' === get_post_meta( $post_id, '_ma_library_description_source', true ) ) {
		foreach ( array(
			'_ma_library_author',
			'_ma_library_date',
			'_ma_library_social_caption',
			'_ma_library_short_description',
			'_ma_library_caption_review_status',
			'_ma_library_caption_last_reviewed',
			'_ma_library_research_source_url',
		) as $editorial_key ) {
			if ( '' === trim( (string) $meta[ $editorial_key ] ) ) {
				$meta[ $editorial_key ] = get_post_meta( $post_id, $editorial_key, true );
			}
		}
	}

	foreach ( $meta as $key => $value ) {
		update_post_meta( $post_id, $key, sanitize_text_field( (string) $value ) );
	}

	$tags = $airtable_ai_tags ?: $airtable_tags;
	if ( $tags ) {
		wp_set_object_terms( $post_id, array_map( 'sanitize_text_field', $tags ), 'post_tag', false );
	}
}

function ma_library_airtable_truthy_string( $value ) {
	if ( is_bool( $value ) ) {
		return $value ? '1' : '0';
	}

	if ( is_array( $value ) ) {
		$value = implode( ', ', array_filter( array_map( 'strval', $value ) ) );
	}

	$value = strtolower( ma_library_clean_text( $value ) );
	return in_array( $value, array( '1', 'yes', 'true', 'on', 'checked' ), true ) ? '1' : '0';
}

function ma_library_update_airtable_wordpress_link( $airtable_id, $post_id ) {
	$token = get_option( MA_LIBRARY_OPTION_TOKEN, '' );
	$base  = get_option( MA_LIBRARY_OPTION_BASE, '' );
	$table = get_option( MA_LIBRARY_OPTION_TABLE, 'Library' );

	if ( ! $token || ! $base || ! $table || ! $airtable_id || ! $post_id ) {
		return;
	}

	wp_remote_request(
		'https://api.airtable.com/v0/' . rawurlencode( $base ) . '/' . rawurlencode( $table ) . '/' . rawurlencode( $airtable_id ),
		array(
			'method'  => 'PATCH',
			'timeout' => 15,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode(
				array(
					'fields' => array(
						'WordPress URL'     => get_permalink( $post_id ),
						'WordPress Post ID' => (string) $post_id,
					),
				)
			),
		)
	);
}

function ma_library_search_book_posts( $query = '' ) {
	$posts = get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'publish',
			'posts_per_page' => $query ? -1 : 24,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);

	if ( ! $query ) {
		return $posts;
	}

	$needles = array_values( array_filter( preg_split( '/\s+/', strtolower( $query ) ) ) );
	$matches = array();

	foreach ( $posts as $post ) {
		$title = strtolower( html_entity_decode( get_the_title( $post ), ENT_QUOTES ) );
		$author = strtolower( get_post_meta( $post->ID, '_ma_library_author', true ) );
		$isbn = strtolower( get_post_meta( $post->ID, '_ma_library_isbn', true ) );
		$publisher = strtolower( get_post_meta( $post->ID, '_ma_library_publisher', true ) );
		$tags = strtolower( get_post_meta( $post->ID, '_ma_library_tags', true ) );
		$ai_tags = strtolower( get_post_meta( $post->ID, '_ma_library_ai_tags', true ) );
		$description = strtolower( wp_strip_all_tags( $post->post_content ) );
		$haystack = implode( ' ', array( $title, $author, $isbn, $publisher, $tags, $ai_tags, $description ) );

		if ( $needles && ! array_reduce( $needles, function ( $carry, $needle ) use ( $haystack ) {
			return $carry && false !== strpos( $haystack, $needle );
		}, true ) ) {
			continue;
		}

		$score = 0;
		foreach ( $needles as $needle ) {
			if ( ma_library_contains_word( $author, $needle ) ) {
				$score += 220;
			}
			if ( ma_library_contains_word( $title, $needle ) ) {
				$score += 170;
			}
			if ( ma_library_contains_word( $tags, $needle ) ) {
				$score += 95;
			}
			if ( ma_library_contains_word( $ai_tags, $needle ) ) {
				$score += 105;
			}
			if ( false !== strpos( $title, $needle ) ) {
				$score += 50;
			}
			if ( false !== strpos( $author, $needle ) ) {
				$score += 45;
			}
			if ( false !== strpos( $isbn, $needle ) ) {
				$score += 60;
			}
			if ( false !== strpos( $tags, $needle ) ) {
				$score += 35;
			}
			if ( false !== strpos( $ai_tags, $needle ) ) {
				$score += 38;
			}
			if ( false !== strpos( $publisher, $needle ) ) {
				$score += 30;
			}
			if ( false !== strpos( $description, $needle ) ) {
				$score += 20;
			}
		}

		$matches[] = array(
			'post'  => $post,
			'score' => $score,
		);
	}

	usort(
		$matches,
		function ( $a, $b ) {
			if ( $a['score'] === $b['score'] ) {
				return strcasecmp( $a['post']->post_title, $b['post']->post_title );
			}
			return $b['score'] <=> $a['score'];
		}
	);

	return array_slice( array_column( $matches, 'post' ), 0, 24 );
}

function ma_library_contains_word( $haystack, $needle ) {
	return in_array( $needle, preg_split( '/[^a-z0-9]+/', $haystack ), true );
}

function ma_library_highlight_book_posts() {
	$highlighted = get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'publish',
			'posts_per_page' => 24,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'meta_key'       => '_ma_library_highlight',
			'meta_value'     => '1',
		)
	);

	if ( $highlighted ) {
		return $highlighted;
	}

	return get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'publish',
			'posts_per_page' => 24,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		)
	);
}

function ma_library_tagged_book_posts( $tag_slug ) {
	if ( ! $tag_slug ) {
		return array();
	}

	$posts = get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'publish',
			'posts_per_page' => 48,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'tax_query'      => array(
				array(
					'taxonomy' => 'post_tag',
					'field'    => 'slug',
					'terms'    => $tag_slug,
				),
			),
		)
	);

	$all_posts = get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	$tax_posts = is_array( $tax_posts ) ? $tax_posts : array();
	$all_posts = is_array( $all_posts ) ? $all_posts : array();

	$meta_posts = array_values(
		array_filter(
			$all_posts,
			function( $post ) use ( $tag_slug ) {
				$wanted = ma_library_normalized_tag_slugs( $tag_slug );
				$tags = array_merge(
					array_filter( array_map( 'trim', explode( ',', get_post_meta( $post->ID, '_ma_library_tags', true ) ) ) ),
					array_filter( array_map( 'trim', explode( ',', get_post_meta( $post->ID, '_ma_library_ai_tags', true ) ) ) )
				);

				foreach ( $tags as $tag ) {
					if ( array_intersect( $wanted, ma_library_normalized_tag_slugs( $tag ) ) ) {
						return true;
					}
				}

				return false;
			}
		)
	);

	$combined = array();
	foreach ( array_merge( $tax_posts, $meta_posts ) as $post ) {
		$combined[ $post->ID ] = $post;
	}

	uasort(
		$combined,
		function( $a, $b ) {
			return strcasecmp( get_the_title( $a ), get_the_title( $b ) );
		}
	);

	return array_values( $combined );
}

function ma_library_normalized_tag_slugs( $tag ) {
	$slug = sanitize_title( (string) $tag );
	if ( '' === $slug ) {
		return array();
	}

	$slugs = array( $slug );
	if ( 's' === substr( $slug, -1 ) ) {
		$slugs[] = rtrim( $slug, 's' );
	} else {
		$slugs[] = $slug . 's';
	}

	return array_values( array_unique( array_filter( $slugs ) ) );
}

function ma_library_author_book_posts( $author_slug ) {
	if ( ! $author_slug ) {
		return array();
	}

	$all_posts = get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);

	return array_values(
		array_filter(
			$all_posts,
			function( $post ) use ( $author_slug ) {
				return sanitize_title( get_post_meta( $post->ID, '_ma_library_author', true ) ) === $author_slug;
			}
		)
	);
}

function ma_library_public_post( $post ) {
	$post_id = is_object( $post ) ? $post->ID : (int) $post;

	return array(
		'id'          => $post_id,
		'title'       => get_the_title( $post_id ),
		'author'      => get_post_meta( $post_id, '_ma_library_author', true ),
		'authorUrl'   => ma_library_author_url( get_post_meta( $post_id, '_ma_library_author', true ) ),
		'description' => get_the_excerpt( $post_id ),
		'isbn'        => get_post_meta( $post_id, '_ma_library_isbn', true ),
		'date'        => get_post_meta( $post_id, '_ma_library_date', true ),
		'publisher'   => get_post_meta( $post_id, '_ma_library_publisher', true ),
		'tags'        => array_filter( array_map( 'trim', explode( ',', get_post_meta( $post_id, '_ma_library_tags', true ) ) ) ),
		'aiTags'      => array_filter( array_map( 'trim', explode( ',', get_post_meta( $post_id, '_ma_library_ai_tags', true ) ) ) ),
		'coverUrl'    => esc_url_raw( ma_library_display_cover_url( $post_id ) ),
		'catalogUrl'  => esc_url_raw( get_permalink( $post_id ) ),
		'note'        => get_post_meta( $post_id, '_ma_library_note', true ),
	);
}

function ma_library_checkout_book_payload( $post_id ) {
	$status = get_post_meta( $post_id, '_ma_library_loan_status', true );
	if ( ! $status ) {
		$status = 'Available';
	}

	return array(
		'postId'     => (int) $post_id,
		'airtableId' => get_post_meta( $post_id, '_ma_library_airtable_id', true ),
		'title'      => get_the_title( $post_id ),
		'author'     => get_post_meta( $post_id, '_ma_library_author', true ),
		'status'     => $status,
		'coverUrl'   => esc_url_raw( ma_library_display_cover_url( $post_id ) ),
		'url'        => esc_url_raw( get_permalink( $post_id ) ),
	);
}

add_filter( 'the_content', 'ma_library_append_book_details' );
function ma_library_append_book_details( $content ) {
	if ( ! is_singular( 'book' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}

	$post_id = get_the_ID();
	$cover = ma_library_display_cover_url( $post_id );
	$author = get_post_meta( $post_id, '_ma_library_author', true );
	$date = get_post_meta( $post_id, '_ma_library_date', true );
	$publisher = get_post_meta( $post_id, '_ma_library_publisher', true );
	$isbn = get_post_meta( $post_id, '_ma_library_isbn', true );
	$ai_tags = get_post_meta( $post_id, '_ma_library_ai_tags', true );

	ob_start();
	?>
	<div class="ma-library-book-details">
		<?php if ( $cover ) : ?>
			<img class="ma-library-book-details__cover" src="<?php echo esc_url( $cover ); ?>" alt="">
		<?php endif; ?>
		<dl>
			<?php if ( $author ) : ?><dt>Author</dt><dd><?php echo esc_html( $author ); ?></dd><?php endif; ?>
			<?php if ( $date ) : ?><dt>Publication Date</dt><dd><?php echo esc_html( $date ); ?></dd><?php endif; ?>
			<?php if ( $publisher ) : ?><dt>Publisher</dt><dd><?php echo esc_html( $publisher ); ?></dd><?php endif; ?>
			<?php if ( $isbn ) : ?><dt>ISBN</dt><dd><?php echo esc_html( $isbn ); ?></dd><?php endif; ?>
			<?php if ( $ai_tags ) : ?><dt>Themes</dt><dd><?php echo esc_html( $ai_tags ); ?></dd><?php endif; ?>
			<?php if ( $tags ) : ?><dt>Tags</dt><dd><?php echo esc_html( $tags ); ?></dd><?php endif; ?>
		</dl>
	</div>
	<?php
	return ob_get_clean() . $content;
}

function ma_library_tag_links( $tags ) {
	$items = array_filter( array_map( 'trim', explode( ',', (string) $tags ) ) );
	if ( ! $items ) {
		return '';
	}

	$links = array_map(
		function( $tag ) {
			return '<a href="' . esc_url( home_url( '/library/tags/' . sanitize_title( $tag ) . '/' ) ) . '">' . esc_html( $tag ) . '</a>';
		},
		$items
	);

	return implode( ', ', $links );
}

function ma_library_display_cover_url( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return '';
	}

	$url = trim( (string) get_post_meta( $post_id, '_ma_library_cover_url', true ) );
	if ( ! $url ) {
		return '';
	}

	if ( ma_library_is_real_cover_photo_url( $url ) ) {
		return esc_url_raw( $url );
	}

	$quality = get_post_meta( $post_id, '_ma_lfh_cover_quality_status', true );
	if ( 'low' !== $quality ) {
		return esc_url_raw( $url );
	}

	$width  = (int) get_post_meta( $post_id, '_ma_lfh_cover_quality_width', true );
	$height = (int) get_post_meta( $post_id, '_ma_lfh_cover_quality_height', true );
	if ( $width >= 500 && $height >= 650 ) {
		return esc_url_raw( $url );
	}

	if ( false !== strpos( $url, 'ma-library-placeholder-covers' ) || false !== strpos( $url, 'ma-library-social' ) ) {
		return esc_url_raw( $url );
	}

	return '';
}

function ma_library_is_real_cover_photo_url( $url ) {
	$url = trim( (string) $url );
	if ( ! $url ) {
		return false;
	}

	$generated_markers = array(
		'generated-cover-',
		'ma-library-placeholder-covers',
		'ma-library-social',
	);

	foreach ( $generated_markers as $marker ) {
		if ( false !== strpos( $url, $marker ) ) {
			return false;
		}
	}

	if ( false !== strpos( $url, 'drive.google.com/thumbnail' ) ) {
		return true;
	}

	if ( false !== strpos( $url, 'covers.openlibrary.org' ) || false !== strpos( $url, 'books.google.' ) || false !== strpos( $url, 'books.googleusercontent.' ) ) {
		return true;
	}

	return (bool) preg_match( '/\.(jpe?g|png|webp)(\?.*)?$/i', $url );
}

function ma_library_author_url( $author ) {
	$author = trim( (string) $author );
	if ( ! $author ) {
		return '';
	}

	return home_url( '/library/authors/' . sanitize_title( $author ) . '/' );
}

function ma_library_author_link( $author ) {
	$url = ma_library_author_url( $author );
	if ( ! $url ) {
		return '';
	}

	return '<a href="' . esc_url( $url ) . '">' . esc_html( $author ) . '</a>';
}

add_shortcode( 'ma_library_search', 'ma_library_search_shortcode' );
function ma_library_search_shortcode() {
	ma_library_enqueue_assets();
	ob_start();
	?>
	<div class="ma-library" data-ma-library-search>
		<form class="ma-library__search" role="search">
			<label class="screen-reader-text" for="ma-library-query">Search the library</label>
			<input id="ma-library-query" type="search" placeholder="Search books, authors, themes, tags" autocomplete="off">
			<button type="submit">Search</button>
		</form>
		<div class="ma-library__status" aria-live="polite">Showing selected and recently updated books.</div>
		<div class="ma-library__grid">
			<?php foreach ( array_slice( ma_library_highlight_book_posts(), 0, 12 ) as $post ) : ?>
				<?php echo ma_library_book_card_markup( $post ); ?>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

function ma_library_book_card_markup( $post ) {
	$post_id = is_object( $post ) ? $post->ID : absint( $post );
	if ( ! $post_id ) {
		return '';
	}

	$title = get_the_title( $post_id );
	$author = get_post_meta( $post_id, '_ma_library_author', true );
	$date = get_post_meta( $post_id, '_ma_library_date', true );
	$cover = ma_library_display_cover_url( $post_id );
	$tags = get_post_meta( $post_id, '_ma_library_tags', true );
	$ai_tags = get_post_meta( $post_id, '_ma_library_ai_tags', true );
	$description = get_the_excerpt( $post_id );
	$has_description = '' !== $description && ! ma_library_is_weak_book_description( $description, $title, $author, $date );

	ob_start();
	?>
	<article class="ma-library-card">
		<?php if ( $cover ) : ?>
			<img class="ma-library-card__cover" src="<?php echo esc_url( $cover ); ?>" alt="<?php echo esc_attr( $title ); ?> cover" loading="lazy">
		<?php else : ?>
			<div class="ma-library-card__cover ma-library-card__cover--fallback" role="img" aria-label="<?php echo esc_attr( $title ); ?>"><span><?php echo esc_html( trim( $title . ( $author ? ' - ' . $author : '' ) ) ); ?></span></div>
		<?php endif; ?>
		<div>
			<h3 class="ma-library-card__title"><a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>"><?php echo esc_html( $title ); ?></a></h3>
			<?php if ( $author || $date ) : ?><p class="ma-library-card__meta"><?php echo wp_kses_post( implode( ' - ', array_filter( array( $author ? ma_library_author_link( $author ) : '', $date ? esc_html( $date ) : '' ) ) ) ); ?></p><?php endif; ?>
			<?php if ( $has_description ) : ?><p class="ma-library-card__description"><?php echo esc_html( wp_trim_words( $description, 28 ) ); ?></p><?php endif; ?>
			<?php if ( $ai_tags ) : ?><p class="ma-library-card__themes"><?php echo wp_kses_post( ma_library_tag_links( implode( ', ', array_slice( array_map( 'trim', explode( ',', $ai_tags ) ), 0, 5 ) ) ) ); ?></p><?php endif; ?>
		</div>
	</article>
	<?php
	return ob_get_clean();
}

function ma_library_popular_tags( $limit = 16 ) {
	$posts = get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);

	if ( ! $posts ) {
		return array();
	}

	$counts = array();
	foreach ( $posts as $post_id ) {
		$ai_tags = get_post_meta( $post_id, '_ma_library_ai_tags', true );
		foreach ( ma_library_split_tag_string( $ai_tags ) as $tag ) {
			$slug = sanitize_title( $tag );
			if ( ! $slug ) {
				continue;
			}
			if ( ! isset( $counts[ $slug ] ) ) {
				$counts[ $slug ] = (object) array(
					'name'  => $tag,
					'slug'  => $slug,
					'count' => 0,
				);
			}
			$counts[ $slug ]->count++;
		}
	}

	$count_by_slug = $counts;
	usort(
		$counts,
		function( $a, $b ) {
			if ( $a->count === $b->count ) {
				return strcasecmp( $a->name, $b->name );
			}

			return $b->count <=> $a->count;
		}
	);

	$pinned = array(
		'Indigenous Long Island',
		'Shinnecock',
		'Unkechaug',
		'Montaukett',
		'Poospatuck',
		'Matinecock',
		'Setalcott',
		'Secatogue',
	);
	$ordered = array();
	foreach ( $pinned as $tag ) {
		$slug = sanitize_title( $tag );
		$count = isset( $count_by_slug[ $slug ] ) ? (int) $count_by_slug[ $slug ]->count : count( ma_library_tagged_book_posts( $slug ) );
		if ( $count > 0 ) {
			$ordered[ $slug ] = (object) array(
				'name'  => $tag,
				'slug'  => $slug,
				'count' => $count,
			);
		}
	}

	foreach ( $counts as $tag ) {
		if ( ! isset( $ordered[ $tag->slug ] ) ) {
			$ordered[ $tag->slug ] = $tag;
		}
	}

	return array_slice( array_values( $ordered ), 0, absint( $limit ) );
}

function ma_library_split_tag_string( $tags ) {
	if ( is_array( $tags ) ) {
		$tags = implode( ',', $tags );
	}

	$items = array_map(
		function( $tag ) {
			return ma_library_clean_text( $tag );
		},
		explode( ',', (string) $tags )
	);

	return array_values( array_unique( array_filter( $items ) ) );
}

function ma_library_category_chips( $limit = 16 ) {
	$terms = ma_library_popular_tags( $limit );
	if ( ! $terms ) {
		return '';
	}

	ob_start();
	?>
	<nav class="ma-library-categories" aria-label="Browse library categories">
		<?php foreach ( $terms as $term ) : ?>
			<a href="<?php echo esc_url( home_url( '/library/tags/' . $term->slug . '/' ) ); ?>">
				<span><?php echo esc_html( $term->name ); ?></span>
				<small><?php echo esc_html( number_format_i18n( $term->count ) ); ?></small>
			</a>
		<?php endforeach; ?>
	</nav>
	<?php
	return ob_get_clean();
}

add_shortcode( 'ma_library_highlights', 'ma_library_highlights_shortcode' );
function ma_library_highlights_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'limit' => 6 ), $atts );
	ma_library_enqueue_assets();
	return '<div class="ma-library" data-ma-library-highlights data-limit="' . esc_attr( absint( $atts['limit'] ) ) . '"><div class="ma-library__grid"></div></div>';
}

add_shortcode( 'ma_library_checkout', 'ma_library_checkout_shortcode' );
function ma_library_checkout_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'post_id' => 0,
			'title'   => '',
		),
		$atts
	);
	ma_library_enqueue_assets();
	return ma_library_checkout_form( absint( $atts['post_id'] ), sanitize_text_field( $atts['title'] ) );
}

function ma_library_checkout_form( $post_id = 0, $title = '' ) {
	$payload = $post_id ? ma_library_checkout_book_payload( $post_id ) : array();
	$book_title = $payload['title'] ?? $title;
	$status = $payload['status'] ?? 'Available';
	$is_single_book = (bool) $post_id;
	ob_start();
	?>
	<div class="ma-library-checkout" data-ma-library-checkout data-post-id="<?php echo esc_attr( $post_id ); ?>" data-book-title="<?php echo esc_attr( $book_title ); ?>">
		<h3><?php echo $is_single_book ? 'Check Out This Book' : 'Check Out a Library Book'; ?></h3>
		<div class="ma-library-checkout__physical-notice" role="note">
			<strong>Physical books only.</strong> This form is for visitors who are at Ma's House and already have the library book in hand. We do not offer e-books, downloads, holds, or shipping.
		</div>
		<?php if ( 'On Loan' === $status ) : ?>
			<p class="ma-library-checkout__status">This book is currently on loan<?php echo ! empty( $payload['author'] ) ? '.' : '.'; ?></p>
		<?php endif; ?>
		<form>
			<label class="ma-library-checkout__honeypot" aria-hidden="true">
				<span>Website</span>
				<input type="text" name="website" tabindex="-1" autocomplete="off">
			</label>
			<?php if ( ! $is_single_book ) : ?>
				<label>
					<span>Book title</span>
					<input type="search" name="book" value="<?php echo esc_attr( $book_title ); ?>" placeholder="Search by book title" autocomplete="off" required>
				</label>
				<div class="ma-library-checkout__suggestions" hidden></div>
			<?php else : ?>
				<p class="ma-library-checkout__book"><?php echo esc_html( $book_title ); ?></p>
			<?php endif; ?>
			<label>
				<span>Your name</span>
				<input type="text" name="name" autocomplete="name" required>
			</label>
			<label>
				<span>Email</span>
				<input type="email" name="email" autocomplete="email" required>
			</label>
			<label class="ma-library-checkout__confirmation">
				<input type="checkbox" name="physical_confirmation" value="physical_book_in_hand" required>
				<span>I am at Ma's House and have this physical book in hand. I understand that submitting this form checks out the physical book and will not send me an e-book or download.</span>
			</label>
			<?php if ( get_option( MA_LIBRARY_OPTION_TURNSTILE_SITE_KEY, '' ) ) : ?>
				<div class="cf-turnstile" data-sitekey="<?php echo esc_attr( get_option( MA_LIBRARY_OPTION_TURNSTILE_SITE_KEY, '' ) ); ?>" data-action="library_checkout" data-appearance="interaction-only" data-theme="auto"></div>
			<?php else : ?>
				<p class="ma-library-checkout__security">Checkout is temporarily unavailable while its security check is configured.</p>
			<?php endif; ?>
			<button type="submit" <?php disabled( 'On Loan' === $status || ! get_option( MA_LIBRARY_OPTION_TURNSTILE_SITE_KEY, '' ) ); ?>><?php echo 'On Loan' === $status ? 'Currently On Loan' : 'Confirm Physical Book Checkout'; ?></button>
			<p class="ma-library-checkout__message" aria-live="polite"></p>
		</form>
	</div>
	<?php
	return ob_get_clean();
}

add_shortcode( 'ma_library_book_club', 'ma_library_book_club_shortcode' );
function ma_library_book_club_shortcode() {
	$selections = ma_library_book_club_selections();
	ob_start();
	?>
	<div class="ma-library-program-grid">
		<?php foreach ( $selections as $selection ) : ?>
			<?php $post = ma_library_find_book_by_title( $selection['title'] ); ?>
			<article class="ma-library-program-card">
				<?php if ( $post ) : ?>
					<?php $cover = ma_library_display_cover_url( $post->ID ); ?>
					<a class="ma-library-program-card__media" href="<?php echo esc_url( get_permalink( $post ) ); ?>">
						<?php if ( $cover ) : ?>
							<img src="<?php echo esc_url( $cover ); ?>" alt="<?php echo esc_attr( get_the_title( $post ) ); ?> cover" loading="lazy">
						<?php else : ?>
							<span><?php echo esc_html( get_the_title( $post ) ); ?></span>
						<?php endif; ?>
					</a>
					<div>
						<p class="ma-library-program-card__eyebrow"><?php echo esc_html( $selection['date'] ); ?></p>
						<h3><a href="<?php echo esc_url( get_permalink( $post ) ); ?>"><?php echo esc_html( get_the_title( $post ) ); ?></a></h3>
						<?php if ( get_post_meta( $post->ID, '_ma_library_author', true ) ) : ?>
							<p class="ma-library-program-card__meta"><?php echo wp_kses_post( ma_library_author_link( get_post_meta( $post->ID, '_ma_library_author', true ) ) ); ?></p>
						<?php endif; ?>
						<p><?php echo esc_html( $selection['note'] ); ?></p>
						<a class="ma-library-program-card__event" href="<?php echo esc_url( $selection['event_url'] ); ?>">View the event</a>
					</div>
				<?php else : ?>
					<div class="ma-library-program-card__media ma-library-program-card__media--fallback"><span><?php echo esc_html( $selection['title'] ); ?></span></div>
					<div>
						<p class="ma-library-program-card__eyebrow"><?php echo esc_html( $selection['date'] ); ?></p>
						<h3><?php echo esc_html( $selection['title'] ); ?></h3>
						<p class="ma-library-program-card__meta"><?php echo esc_html( $selection['author'] ); ?></p>
						<p><?php echo esc_html( $selection['note'] ); ?></p>
						<a class="ma-library-program-card__event" href="<?php echo esc_url( $selection['event_url'] ); ?>">View the event</a>
					</div>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>
	<?php
	return ob_get_clean();
}

function ma_library_book_club_selections() {
	return array(
		array(
			'title'     => 'Hunting By Stars',
			'author'    => 'Cherie Dimaline',
			'date'      => 'March 2025 Book Club',
			'note'      => 'A public discussion on Indigenous futurism, survival, kinship, and collective care.',
			'event_url' => 'https://www.mashouse.studio/event/mas-house-book-club-5-march-10th-hunting-by-stars/',
		),
		array(
			'title'     => 'Conspiracy of Interests: Iroquois Dispossession and the Rise of New York State',
			'author'    => 'Laurence M. Hauptman',
			'date'      => 'December 2025 Book Club',
			'note'      => 'A gathering on Iroquois dispossession, New York history, land speculation, and sovereignty.',
			'event_url' => 'https://www.mashouse.studio/event/mas-house-book-club-conspiracy-of-interests-iroquois-dispossession-and-the-rise-of-new-york-state-in-person-or-zoom/',
		),
		array(
			'title'     => 'The Round House',
			'author'    => 'Louise Erdrich',
			'date'      => 'December 2024 Book Club',
			'note'      => 'A facilitated book club session centering influential Native American voices.',
			'event_url' => 'https://www.mashouse.studio/event/december-9th-book-club-at-mas-house-the-round-house-by-louise-erdrich-led-by-tohanash-tarrant/',
		),
		array(
			'title'     => 'The Marrow Thieves',
			'author'    => 'Cherie Dimaline',
			'date'      => 'Book Club Selection',
			'note'      => 'A selected title in the Ma\'s House Book Club reading series.',
			'event_url' => 'https://www.mashouse.studio/event/december-9th-book-club-at-mas-house-the-round-house-by-louise-erdrich-led-by-tohanash-tarrant/',
		),
		array(
			'title'     => 'There There',
			'author'    => 'Tommy Orange',
			'date'      => 'Book Club Selection',
			'note'      => 'A selected title in the Ma\'s House Book Club reading series.',
			'event_url' => 'https://www.mashouse.studio/event/december-9th-book-club-at-mas-house-the-round-house-by-louise-erdrich-led-by-tohanash-tarrant/',
		),
		array(
			'title'     => 'The Only Good Indians',
			'author'    => 'Stephen Graham Jones',
			'date'      => 'Book Club Selection',
			'note'      => 'A selected title in the Ma\'s House Book Club reading series.',
			'event_url' => 'https://www.mashouse.studio/event/december-9th-book-club-at-mas-house-the-round-house-by-louise-erdrich-led-by-tohanash-tarrant/',
		),
	);
}

function ma_library_find_book_by_title( $title ) {
	$posts = get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'title'          => $title,
		)
	);

	if ( $posts ) {
		return $posts[0];
	}

	$posts = get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'publish',
			'posts_per_page' => 10,
			's'              => $title,
		)
	);

	$needle = ma_library_normalize_book_title( $title );
	foreach ( $posts as $post ) {
		$haystack = ma_library_normalize_book_title( get_the_title( $post ) );
		if ( $needle === $haystack || 0 === strpos( $haystack, $needle . ' ' ) || 0 === strpos( $haystack, $needle . ':' ) ) {
			return $post;
		}
	}

	return null;
}

function ma_library_normalize_book_title( $title ) {
	$title = strtolower( wp_strip_all_tags( (string) $title ) );
	$title = html_entity_decode( $title, ENT_QUOTES, get_bloginfo( 'charset' ) );
	$title = preg_replace( '/[^a-z0-9]+/', ' ', $title );
	return trim( preg_replace( '/\s+/', ' ', $title ) );
}

function ma_library_enqueue_assets() {
	$turnstile_site_key = get_option( MA_LIBRARY_OPTION_TURNSTILE_SITE_KEY, '' );
	if ( $turnstile_site_key ) {
		wp_enqueue_script( 'cloudflare-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, true );
	}
	wp_enqueue_style( 'ma-library', plugin_dir_url( __FILE__ ) . 'assets/ma-library.css', array(), MA_LIBRARY_VERSION );
	wp_enqueue_script( 'ma-library', plugin_dir_url( __FILE__ ) . 'assets/ma-library.js', $turnstile_site_key ? array( 'cloudflare-turnstile' ) : array(), MA_LIBRARY_VERSION, true );
	wp_localize_script(
		'ma-library',
		'MaLibrary',
		array(
			'restUrl' => esc_url_raw( rest_url( 'ma-library/v1/' ) ),
			'turnstileSiteKey' => $turnstile_site_key,
		)
	);
}

add_action( 'wp_enqueue_scripts', 'ma_library_enqueue_home_carousel_assets' );
function ma_library_enqueue_home_carousel_assets() {
	if ( is_front_page() ) {
		ma_library_enqueue_assets();
	}
}

add_action( 'wp_footer', 'ma_library_render_home_carousel' );
function ma_library_render_home_carousel() {
	if ( ! is_front_page() ) {
		return;
	}

	$books = ma_library_random_cover_books( 12 );
	if ( ! $books ) {
		return;
	}
	?>
	<section id="ma-library-home-carousel" class="ma-library-home-carousel" data-ma-library-home-carousel hidden>
		<div class="ma-library-home-carousel__inner">
			<div class="ma-library-home-carousel__head">
				<div>
					<p class="ma-library-home-carousel__eyebrow">From the Ma's House Library</p>
					<h2>Browse the Community Library</h2>
					<p>Random selections from the catalog, refreshed each time the page loads.</p>
				</div>
				<a class="ma-library-home-carousel__link" href="<?php echo esc_url( home_url( '/library/' ) ); ?>">Search the library</a>
			</div>
			<div class="ma-library-home-carousel__stage">
				<div class="ma-library-home-carousel__track">
					<?php foreach ( $books as $index => $post ) : ?>
						<?php
						$post_id = $post->ID;
						$cover = ma_library_display_cover_url( $post_id );
						$author = get_post_meta( $post_id, '_ma_library_author', true );
						$date = get_post_meta( $post_id, '_ma_library_date', true );
						?>
						<article class="ma-library-home-slide<?php echo 0 === $index ? ' is-active' : ''; ?>">
							<a class="ma-library-home-slide__cover" href="<?php echo esc_url( get_permalink( $post_id ) ); ?>">
								<img src="<?php echo esc_url( $cover ); ?>" alt="<?php echo esc_attr( get_the_title( $post_id ) ); ?> cover" loading="<?php echo 0 === $index ? 'eager' : 'lazy'; ?>">
							</a>
							<div class="ma-library-home-slide__body">
								<p class="ma-library-home-slide__eyebrow">Library book</p>
								<h3><a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>"><?php echo esc_html( get_the_title( $post_id ) ); ?></a></h3>
								<?php if ( $author || $date ) : ?>
									<p class="ma-library-home-slide__meta"><?php echo wp_kses_post( implode( ' - ', array_filter( array( ma_library_author_link( $author ), $date ? esc_html( $date ) : '' ) ) ) ); ?></p>
								<?php endif; ?>
								<p class="ma-library-home-slide__summary"><?php echo esc_html( wp_trim_words( get_the_excerpt( $post_id ), 24 ) ); ?></p>
							</div>
						</article>
					<?php endforeach; ?>
				</div>
				<div class="ma-library-home-carousel__controls" aria-label="Library carousel controls">
					<button type="button" data-ma-library-carousel-prev aria-label="Previous library book">&lsaquo;</button>
					<button type="button" data-ma-library-carousel-next aria-label="Next library book">&rsaquo;</button>
				</div>
			</div>
		</div>
	</section>
	<?php
}

function ma_library_random_cover_books( $limit = 12 ) {
	$posts = get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'publish',
			'posts_per_page' => absint( $limit ),
			'orderby'        => 'rand',
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'     => '_ma_library_cover_url',
					'value'   => '',
					'compare' => '!=',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => '_ma_lfh_cover_quality_status',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_ma_lfh_cover_quality_status',
						'value'   => 'low',
						'compare' => '!=',
					),
				),
			),
		)
	);

	if ( $posts ) {
		return $posts;
	}

	return get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'publish',
			'posts_per_page' => absint( $limit ),
			'orderby'        => 'rand',
		)
	);
}

add_action( 'template_redirect', 'ma_library_render_archive_page' );
function ma_library_render_archive_page() {
	if ( ! is_post_type_archive( 'book' ) && ! is_page( 'library' ) ) {
		return;
	}

	ma_library_enqueue_assets();
	get_header();
	?>
	<link id="ma-library-body-css" rel="stylesheet" href="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'assets/ma-library.css?ver=' . MA_LIBRARY_VERSION ); ?>" data-no-minify="1" data-no-optimize="1">
	<style id="ma-library-critical-css" data-no-minify="1" data-no-optimize="1"><?php echo ma_library_archive_critical_css(); ?></style>
	<script data-no-minify="1" data-no-optimize="1">
	(function(){
		var tries = 0;
		var timer = window.setInterval(function(){
			tries++;
			document.querySelectorAll('.needsclick').forEach(function(el){
				if ((el.innerText || '').indexOf('Limited Time') !== -1 && window.getComputedStyle(el).position === 'fixed') {
					el.remove();
				}
			});
			if (tries > 20) {
				window.clearInterval(timer);
			}
		}, 500);
	})();
	</script>
	<main class="ma-library-archive" style="background:#fffdfa;color:#1f1b18;display:block;margin:0;overflow:hidden;width:100%;">
		<section class="ma-library-hero" style="background:#8f2119;color:#fffdfa;padding:2.4rem 1.25rem 1.9rem;">
			<div class="ma-library-hero__inner" style="display:grid;gap:1.35rem;grid-template-columns:minmax(0,1fr) minmax(240px,340px);margin:0 auto;max-width:980px;width:100%;">
				<div>
				<p class="ma-library-hero__eyebrow" style="font-size:.78rem;letter-spacing:0;margin:0 0 .5rem;text-transform:uppercase;">Ma's House collection</p>
				<h1 style="color:inherit;font-size:clamp(2rem,4.4vw,3.4rem);line-height:1;margin:0;">Ma's House Library</h1>
				<p class="ma-library-hero__copy" style="font-size:.98rem;line-height:1.42;margin:.75rem 0 0;max-width:560px;">A working collection of books, journals, poetry, art, history, and community knowledge held at Ma's House, with more than 450 books focused on Native American content.</p>
				</div>
				<div class="ma-library-hero__panel" style="align-self:end;border-top:1px solid rgba(255,253,250,.45);padding-top:1rem;">
					<p style="font-size:.92rem;line-height:1.42;margin:0 0 .65rem;">Thanks to John Jermain Memorial Library for their generous 2022 donation of more than 400 Native American books.</p>
					<p style="font-size:.92rem;line-height:1.42;margin:0;">Free to browse Thursdays and Sundays, 10 am to 5 pm, or by appointment. Books may be checked out for two weeks at a time.</p>
				</div>
			</div>
		</section>
		<section class="ma-library-section" style="padding:2.25rem 1.25rem 3.25rem;">
			<div class="ma-library-section__inner" style="margin:0 auto;max-width:1180px;width:100%;">
				<h2 style="color:#1f1b18;font-size:clamp(1.6rem,3vw,2.3rem);line-height:1.1;margin:0 0 1.25rem;">Search the Collection</h2>
				<?php echo ma_library_category_chips( 16 ); ?>
				<?php echo do_shortcode( '[ma_library_search]' ); ?>
			</div>
		</section>
		<section class="ma-library-section ma-library-section--muted" style="background:#f3eee8;padding:4rem 1.25rem;">
			<div class="ma-library-section__inner" style="margin:0 auto;max-width:1180px;width:100%;">
				<h2 style="color:#1f1b18;font-size:clamp(1.6rem,3vw,2.3rem);line-height:1.1;margin:0 0 .75rem;">Borrow From the Library</h2>
				<p class="ma-library-section__copy">Physical books may be checked out in person for two weeks. Bring the book to this form while you are at Ma's House; the library does not provide e-books, downloads, holds, or shipping. Return reminders begin after the due date.</p>
				<?php echo do_shortcode( '[ma_library_checkout]' ); ?>
			</div>
		</section>
		<section class="ma-library-section ma-library-section--muted" style="background:#f3eee8;padding:4rem 1.25rem;">
			<div class="ma-library-section__inner" style="margin:0 auto;max-width:1180px;width:100%;">
				<h2 style="color:#1f1b18;font-size:clamp(1.6rem,3vw,2.3rem);line-height:1.1;margin:0 0 1.25rem;">Highlights</h2>
				<?php echo do_shortcode( '[ma_library_highlights limit="6"]' ); ?>
			</div>
		</section>
		<section class="ma-library-section" style="padding:4rem 1.25rem;">
			<div class="ma-library-section__inner" style="margin:0 auto;max-width:1180px;width:100%;">
				<p class="ma-library-hero__eyebrow" style="color:#8f2119;font-size:.85rem;letter-spacing:0;margin:0 0 .75rem;text-transform:uppercase;">Public programming</p>
				<h2 style="color:#1f1b18;font-size:clamp(1.6rem,3vw,2.3rem);line-height:1.1;margin:0 0 .75rem;">Ma's House Book Club</h2>
				<p class="ma-library-section__copy">Selected books from the library become shared points of focus for public conversations, hybrid gatherings, and community reading at Ma's House.</p>
				<?php echo do_shortcode( '[ma_library_book_club]' ); ?>
			</div>
		</section>
	</main>
	<?php
	get_footer();
	exit;
}

add_action( 'template_redirect', 'ma_library_render_checkout_page' );
function ma_library_render_checkout_page() {
	if ( ! get_query_var( 'ma_library_checkout' ) ) {
		return;
	}

	ma_library_enqueue_assets();
	get_header();
	?>
	<link id="ma-library-body-css" rel="stylesheet" href="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'assets/ma-library.css?ver=' . MA_LIBRARY_VERSION ); ?>" data-no-minify="1" data-no-optimize="1">
	<main class="ma-library-checkout-page">
		<section class="ma-library-checkout-page__inner">
			<p class="ma-library-checkout-page__eyebrow">Ma's House Library</p>
			<h1>Book Checkout</h1>
			<p class="ma-library-checkout-page__copy"><strong>Physical books only.</strong> Use this page while you are at Ma's House with the book in hand. This is not an e-book, download, hold, or shipping request. Checked-out books are due back within two weeks.</p>
			<?php echo ma_library_checkout_form(); ?>
			<p class="ma-library-checkout-page__link"><a href="<?php echo esc_url( home_url( '/library/' ) ); ?>">Browse the full library</a></p>
		</section>
	</main>
	<?php
	get_footer();
	exit;
}

add_action( 'template_redirect', 'ma_library_render_tag_page' );
function ma_library_render_tag_page() {
	$tag = sanitize_title( get_query_var( 'ma_library_tag' ) ?: ma_library_library_path_slug( 'tag' ) ?: ma_library_library_path_slug( 'tags' ) );
	if ( ! $tag ) {
		return;
	}

	$term = get_term_by( 'slug', $tag, 'post_tag' );
	$name = $term && ! is_wp_error( $term ) ? $term->name : ucwords( str_replace( '-', ' ', $tag ) );
	$posts = ma_library_tagged_book_posts( $tag );

	ma_library_enqueue_assets();
	get_header();
	?>
	<link id="ma-library-body-css" rel="stylesheet" href="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'assets/ma-library.css?ver=' . MA_LIBRARY_VERSION ); ?>" data-no-minify="1" data-no-optimize="1">
	<style id="ma-library-critical-css" data-no-minify="1" data-no-optimize="1"><?php echo ma_library_archive_critical_css(); ?></style>
	<main class="ma-library-archive">
		<section class="ma-library-hero">
			<div class="ma-library-hero__inner">
				<div>
					<p class="ma-library-hero__eyebrow">Library tag</p>
					<h1><?php echo esc_html( $name ); ?></h1>
					<p class="ma-library-hero__copy">Books in the Ma's House Library collection tagged with <?php echo esc_html( $name ); ?>.</p>
				</div>
			</div>
		</section>
		<section class="ma-library-section">
			<div class="ma-library-section__inner">
				<p><a class="ma-library-back-link" href="<?php echo esc_url( home_url( '/library/' ) ); ?>">Back to the full library</a></p>
				<div class="ma-library" data-ma-library-tag="<?php echo esc_attr( $tag ); ?>">
					<div class="ma-library__status" aria-live="polite"><?php echo esc_html( count( $posts ) . ' ' . _n( 'book', 'books', count( $posts ) ) ); ?></div>
					<?php echo ma_library_render_book_cards( $posts ); ?>
				</div>
			</div>
		</section>
	</main>
	<?php
	get_footer();
	exit;
}

function ma_library_render_book_cards( $posts ) {
	if ( ! $posts ) {
		return '<p class="ma-library__empty">No matching books found.</p>';
	}

	ob_start();
	?>
	<div class="ma-library__grid">
		<?php foreach ( $posts as $post ) : ?>
			<?php
			$post_id = is_object( $post ) ? (int) $post->ID : (int) $post;
			$title = get_the_title( $post_id );
			$cover = ma_library_display_cover_url( $post_id );
			$author = get_post_meta( $post_id, '_ma_library_author', true );
			$date = get_post_meta( $post_id, '_ma_library_date', true );
			$publisher = get_post_meta( $post_id, '_ma_library_publisher', true );
			$tags = array_filter( array_map( 'trim', explode( ',', get_post_meta( $post_id, '_ma_library_ai_tags', true ) ) ) );
			?>
			<article class="ma-library-card">
				<a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>" aria-label="<?php echo esc_attr( $title ); ?>">
					<?php if ( $cover ) : ?>
						<img class="ma-library-card__cover" src="<?php echo esc_url( $cover ); ?>" alt="<?php echo esc_attr( $title ); ?> cover" loading="lazy">
					<?php else : ?>
						<span class="ma-library-card__cover ma-library-card__cover--fallback"><span><?php echo esc_html( $title ); ?></span></span>
					<?php endif; ?>
				</a>
				<div>
					<h3 class="ma-library-card__title"><a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>"><?php echo esc_html( $title ); ?></a></h3>
					<?php if ( $author || $date || $publisher ) : ?>
						<p class="ma-library-card__meta"><?php echo wp_kses_post( implode( ' - ', array_filter( array( ma_library_author_link( $author ), $date ? esc_html( $date ) : '', $publisher ? esc_html( $publisher ) : '' ) ) ) ); ?></p>
					<?php endif; ?>
					<?php if ( get_the_excerpt( $post_id ) ) : ?>
						<p class="ma-library-card__description"><?php echo esc_html( get_the_excerpt( $post_id ) ); ?></p>
					<?php endif; ?>
					<?php if ( $tags ) : ?>
						<p class="ma-library-card__themes"><?php echo wp_kses_post( ma_library_tag_links( implode( ', ', array_slice( $tags, 0, 5 ) ) ) ); ?></p>
					<?php endif; ?>
				</div>
			</article>
		<?php endforeach; ?>
	</div>
	<?php
	return ob_get_clean();
}

function ma_library_related_book_posts( $post_id, $limit = 3 ) {
	$post_id = absint( $post_id );
	$limit = max( 3, absint( $limit ) );
	if ( ! $post_id ) {
		return array();
	}

	$tag_values = array_merge(
		ma_library_split_tag_string( get_post_meta( $post_id, '_ma_library_ai_tags', true ) ),
		ma_library_split_tag_string( get_post_meta( $post_id, '_ma_library_tags', true ) )
	);
	$tag_slugs = array_filter( array_unique( array_map( 'sanitize_title', $tag_values ) ) );
	$author = sanitize_title( get_post_meta( $post_id, '_ma_library_author', true ) );

	$candidates = get_posts(
		array(
			'post_type'      => 'book',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'post__not_in'   => array( $post_id ),
		)
	);

	$scored = array();
	foreach ( $candidates as $candidate_id ) {
		$candidate_tags = array_merge(
			ma_library_split_tag_string( get_post_meta( $candidate_id, '_ma_library_ai_tags', true ) ),
			ma_library_split_tag_string( get_post_meta( $candidate_id, '_ma_library_tags', true ) )
		);
		$candidate_slugs = array_filter( array_unique( array_map( 'sanitize_title', $candidate_tags ) ) );
		$shared = array_intersect( $tag_slugs, $candidate_slugs );
		$score = count( $shared ) * 10;

		if ( $author && $author === sanitize_title( get_post_meta( $candidate_id, '_ma_library_author', true ) ) ) {
			$score += 8;
		}

		if ( $score > 0 ) {
			$scored[] = array(
				'id'    => $candidate_id,
				'score' => $score,
				'title' => get_the_title( $candidate_id ),
			);
		}
	}

	usort(
		$scored,
		function( $a, $b ) {
			if ( $a['score'] === $b['score'] ) {
				return strcasecmp( $a['title'], $b['title'] );
			}

			return $b['score'] <=> $a['score'];
		}
	);

	$related_ids = array_slice( array_column( $scored, 'id' ), 0, $limit );
	if ( count( $related_ids ) < 3 ) {
		$fallback = get_posts(
			array(
				'post_type'      => 'book',
				'post_status'    => 'publish',
				'posts_per_page' => $limit - count( $related_ids ),
				'fields'         => 'ids',
				'orderby'        => 'rand',
				'post__not_in'   => array_merge( array( $post_id ), $related_ids ),
			)
		);
		$related_ids = array_merge( $related_ids, $fallback );
	}

	return array_map( 'get_post', array_slice( array_filter( $related_ids ), 0, $limit ) );
}

add_action( 'template_redirect', 'ma_library_render_author_page' );
function ma_library_render_author_page() {
	$author = sanitize_title( get_query_var( 'ma_library_author' ) ?: ma_library_library_path_slug( 'author' ) ?: ma_library_library_path_slug( 'authors' ) );
	if ( ! $author ) {
		return;
	}

	$posts = ma_library_author_book_posts( $author );
	$name = $posts ? get_post_meta( $posts[0]->ID, '_ma_library_author', true ) : ucwords( str_replace( '-', ' ', $author ) );

	ma_library_enqueue_assets();
	get_header();
	?>
	<link id="ma-library-body-css" rel="stylesheet" href="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'assets/ma-library.css?ver=' . MA_LIBRARY_VERSION ); ?>" data-no-minify="1" data-no-optimize="1">
	<style id="ma-library-critical-css" data-no-minify="1" data-no-optimize="1"><?php echo ma_library_archive_critical_css(); ?></style>
	<main class="ma-library-archive">
		<section class="ma-library-hero">
			<div class="ma-library-hero__inner">
				<div>
					<p class="ma-library-hero__eyebrow">Library author</p>
					<h1><?php echo esc_html( $name ); ?></h1>
					<p class="ma-library-hero__copy">Books in the Ma's House Library collection by <?php echo esc_html( $name ); ?>.</p>
				</div>
			</div>
		</section>
		<section class="ma-library-section">
			<div class="ma-library-section__inner">
				<p><a class="ma-library-back-link" href="<?php echo esc_url( home_url( '/library/' ) ); ?>">Back to the full library</a></p>
				<div class="ma-library" data-ma-library-author="<?php echo esc_attr( $author ); ?>">
					<div class="ma-library__status" aria-live="polite"></div>
					<div class="ma-library__grid"></div>
				</div>
			</div>
		</section>
	</main>
	<?php
	get_footer();
	exit;
}

function ma_library_library_path_slug( $section ) {
	$request_path = ma_library_current_library_request_path();
	if ( ! $request_path ) {
		return '';
	}

	$section = preg_quote( trim( (string) $section, '/' ), '/' );
	if ( preg_match( '/^library\/' . $section . '\/([^\/]+)\/?$/', $request_path, $matches ) ) {
		return sanitize_title( rawurldecode( $matches[1] ) );
	}

	return '';
}

function ma_library_current_library_request_path() {
	$path = parse_url( home_url( '/' ), PHP_URL_PATH );
	$request_path = parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
	$home_path = trim( (string) $path, '/' );
	$request_path = trim( (string) $request_path, '/' );
	if ( $home_path && 0 === strpos( $request_path, $home_path . '/' ) ) {
		$request_path = substr( $request_path, strlen( $home_path ) + 1 );
	}

	return $request_path;
}

add_action( 'template_redirect', 'ma_library_render_single_book_page' );
function ma_library_render_single_book_page() {
	if ( ! is_singular( 'book' ) ) {
		return;
	}

	$post_id = get_queried_object_id();
	$cover = ma_library_display_cover_url( $post_id );
	$author = get_post_meta( $post_id, '_ma_library_author', true );
	$date = get_post_meta( $post_id, '_ma_library_date', true );
	$publisher = get_post_meta( $post_id, '_ma_library_publisher', true );
	$isbn = get_post_meta( $post_id, '_ma_library_isbn', true );
	$tags = get_post_meta( $post_id, '_ma_library_tags', true );
	$ai_tags = get_post_meta( $post_id, '_ma_library_ai_tags', true );
	$loan_status = get_post_meta( $post_id, '_ma_library_loan_status', true ) ?: 'Available';
	$return_due_date = get_post_meta( $post_id, '_ma_library_return_due_date', true );
	$description = trim( wp_strip_all_tags( get_post_field( 'post_content', $post_id ) ) );
	$has_description = '' !== $description && ! ma_library_is_weak_book_description( $description, get_the_title( $post_id ), $author, $date );
	$related_books = ma_library_related_book_posts( $post_id, 3 );

	ma_library_enqueue_assets();
	get_header();
	?>
	<link id="ma-library-body-css" rel="stylesheet" href="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'assets/ma-library.css?ver=' . MA_LIBRARY_VERSION ); ?>" data-no-minify="1" data-no-optimize="1">
	<style id="ma-library-critical-css" data-no-minify="1" data-no-optimize="1"><?php echo ma_library_archive_critical_css(); ?></style>
	<main class="ma-library-single">
		<section class="ma-library-single__inner">
			<p><a class="ma-library-back-link" href="<?php echo esc_url( home_url( '/library/' ) ); ?>">Back to the library</a></p>
			<div class="ma-library-single__layout">
				<aside class="ma-library-single__media">
					<?php if ( $cover ) : ?>
						<img class="ma-library-single__cover" src="<?php echo esc_url( $cover ); ?>" alt="<?php echo esc_attr( get_the_title( $post_id ) ); ?> cover">
					<?php else : ?>
						<div class="ma-library-single__cover ma-library-card__cover--fallback"><span><?php echo esc_html( get_the_title( $post_id ) ); ?></span></div>
					<?php endif; ?>
				</aside>
				<article class="ma-library-single__content">
					<p class="ma-library-hero__eyebrow">Library book</p>
					<h1><?php echo esc_html( get_the_title( $post_id ) ); ?></h1>
					<?php if ( $author || $date ) : ?>
						<p class="ma-library-single__byline"><?php echo wp_kses_post( implode( ' - ', array_filter( array( ma_library_author_link( $author ), $date ? esc_html( $date ) : '' ) ) ) ); ?></p>
					<?php endif; ?>
					<?php if ( $has_description ) : ?>
						<section class="ma-library-single__section">
							<h2>About This Book</h2>
							<p><?php echo esc_html( $description ); ?></p>
						</section>
					<?php endif; ?>
					<section class="ma-library-single__section">
						<h2>Catalog Details</h2>
						<dl class="ma-library-single__details">
							<?php if ( $author ) : ?><dt>Author</dt><dd><?php echo wp_kses_post( ma_library_author_link( $author ) ); ?></dd><?php endif; ?>
							<?php if ( $publisher ) : ?><dt>Publisher</dt><dd><?php echo esc_html( $publisher ); ?></dd><?php endif; ?>
							<?php if ( $date ) : ?><dt>Publication Date</dt><dd><?php echo esc_html( $date ); ?></dd><?php endif; ?>
							<?php if ( $isbn ) : ?><dt>ISBN</dt><dd><?php echo esc_html( $isbn ); ?></dd><?php endif; ?>
							<dt>Availability</dt><dd><?php echo esc_html( $loan_status ); ?><?php echo 'On Loan' === $loan_status && $return_due_date ? ' until ' . esc_html( $return_due_date ) : ''; ?></dd>
							<?php if ( $ai_tags ) : ?><dt>Themes</dt><dd><?php echo wp_kses_post( ma_library_tag_links( $ai_tags ) ); ?></dd><?php endif; ?>
							<?php if ( $tags ) : ?><dt>Tags</dt><dd><?php echo wp_kses_post( ma_library_tag_links( $tags ) ); ?></dd><?php endif; ?>
						</dl>
					</section>
					<section class="ma-library-single__section">
						<?php echo ma_library_checkout_form( $post_id ); ?>
					</section>
				</article>
			</div>
			<?php if ( $related_books ) : ?>
				<section class="ma-library-single__section ma-library-single__related">
					<h2>Related Books</h2>
					<?php echo ma_library_render_book_cards( $related_books ); ?>
				</section>
			<?php endif; ?>
		</section>
	</main>
	<?php
	get_footer();
	exit;
}

function ma_library_archive_critical_css() {
	return <<<'CSS'
.ma-library-archive{background:#fffdfa;color:#1f1b18;display:block;margin:0;overflow:hidden;width:100%;}.ma-library,.ma-library *{box-sizing:border-box;}.ma-library-hero{background:#8f2119;color:#fffdfa;padding:clamp(2rem,4vw,3rem) 1.25rem clamp(1.5rem,3vw,2rem);}.ma-library-hero__inner{display:grid;gap:1.35rem;grid-template-columns:minmax(0,1fr) minmax(240px,340px);}.ma-library-hero__inner{margin:0 auto;max-width:980px;width:100%;}.ma-library-section__inner{margin:0 auto;max-width:1180px;width:100%;}.ma-library-section{padding:clamp(2rem,5vw,4rem) 1.25rem;}.ma-library-section--muted{background:#f6eee9;}.ma-library-hero h1{color:inherit;font-size:clamp(2rem,4.4vw,3.4rem);line-height:1;margin:0;}.ma-library-hero__copy{font-size:.98rem;line-height:1.42;margin:.75rem 0 0;max-width:560px;}.ma-library-hero__panel{align-self:end;border-top:1px solid rgba(255,253,250,.45);padding-top:1rem;}.ma-library-section h2{color:#1f1b18;font-size:clamp(1.6rem,3vw,2.3rem);line-height:1.1;margin:0 0 1.25rem;}.ma-library__search{background:#fff;border:1px solid #dcc8bf;display:grid;gap:.75rem;grid-template-columns:minmax(0,1fr) auto;margin:0 0 1.25rem;padding:.75rem;}.ma-library__search input{border:1px solid #bda69b;border-radius:4px;font:inherit;min-height:3rem;padding:.75rem .9rem;width:100%;}.ma-library__search button{background:#8f2119;border:0;border-radius:4px;color:#fff;cursor:pointer;font:inherit;font-weight:700;min-height:3rem;padding:.75rem 1.15rem;}.ma-library__grid{display:grid;gap:1rem;grid-template-columns:repeat(auto-fill,minmax(min(100%,340px),1fr));}.ma-library-card{background:#fff;border:1px solid #dcc8bf;border-radius:6px;display:grid;gap:1rem;grid-template-columns:132px minmax(0,1fr);min-height:218px;min-width:0;overflow-wrap:break-word;padding:1rem;word-break:normal;}.ma-library-card__cover{aspect-ratio:2/3;background:#eadbd3;border-radius:3px;box-shadow:0 8px 18px rgba(31,27,24,.14);object-fit:contain;width:132px;}.ma-library-card__cover--fallback{align-items:flex-end;background:linear-gradient(160deg,#8f2119,#2a1f1c);color:#fffdfa;display:flex;font-size:.8rem;font-weight:700;line-height:1.2;overflow:hidden;padding:.75rem;}.ma-library-card__cover--fallback span{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:5;overflow:hidden;}.ma-library-card__title{font-size:1.05rem;line-height:1.25;margin:0 0 .25rem;min-width:0;overflow-wrap:break-word;word-break:normal;}.ma-library-card__title a{color:#8f2119;text-decoration-thickness:1px;text-underline-offset:3px;}.ma-library-card__meta a{color:#8f2119;font-weight:700;text-decoration-thickness:1px;text-underline-offset:2px;}.ma-library-card__meta,.ma-library-card__description,.ma-library-card__themes,.ma-library-card__tags{font-size:.9rem;line-height:1.35;margin:.25rem 0 0;overflow-wrap:break-word;word-break:normal;}.ma-library-card__description{display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;}.ma-library-card__themes{color:#8f2119;font-weight:700;}.ma-library-card__tags{color:#625950;}@media(max-width:760px){.ma-library-hero{padding:2rem 1rem 1.5rem!important;}.ma-library-hero__inner{grid-template-columns:minmax(0,1fr)!important;gap:1.35rem!important;}.ma-library-hero__panel{align-self:stretch!important;}.ma-library-section{padding:2rem 1rem!important;}.ma-library__search,.ma-library-card{grid-template-columns:minmax(0,1fr);}.ma-library__grid{grid-template-columns:minmax(0,1fr);}.ma-library-card{width:100%;}.ma-library-card__cover{width:min(160px,52vw);}.ma-library-card,.ma-library-card__title,.ma-library-card__meta,.ma-library-card__description,.ma-library-card__themes,.ma-library-card__tags{word-break:normal!important;overflow-wrap:break-word;}}
CSS;
	return '.ma-library-archive{background:#fffdfa;color:#1f1b18;display:block;margin:0;overflow:hidden;width:100%;}.ma-library-hero{background:#8f2119;color:#fffdfa;padding:clamp(2rem,4vw,3rem) 1.25rem clamp(1.5rem,3vw,2rem);}.ma-library-hero__inner{display:grid;gap:1.35rem;grid-template-columns:minmax(0,1fr) minmax(240px,340px);}.ma-library-hero__inner{margin:0 auto;max-width:980px;width:100%;}.ma-library-section__inner{margin:0 auto;max-width:1180px;width:100%;}.ma-library-section{padding:clamp(2rem,5vw,4rem) 1.25rem;}.ma-library-section--muted{background:#f6eee9;}.ma-library-hero h1{color:inherit;font-size:clamp(2rem,4.4vw,3.4rem);line-height:1;margin:0;}.ma-library-hero__copy{font-size:.98rem;line-height:1.42;margin:.75rem 0 0;max-width:560px;}.ma-library-hero__panel{align-self:end;border-top:1px solid rgba(255,253,250,.45);padding-top:1rem;}.ma-library-section h2{color:#1f1b18;font-size:clamp(1.6rem,3vw,2.3rem);line-height:1.1;margin:0 0 1.25rem;}.ma-library__search{background:#fff;border:1px solid #dcc8bf;display:grid;gap:.75rem;grid-template-columns:minmax(0,1fr) auto;margin:0 0 1.25rem;padding:.75rem;}.ma-library__search input{border:1px solid #bda69b;border-radius:4px;font:inherit;min-height:3rem;padding:.75rem .9rem;width:100%;}.ma-library__search button{background:#8f2119;border:0;border-radius:4px;color:#fff;cursor:pointer;font:inherit;font-weight:700;min-height:3rem;padding:.75rem 1.15rem;}.ma-library__grid{display:grid;gap:1rem;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));}.ma-library-card{background:#fff;border:1px solid #dcc8bf;border-radius:6px;display:grid;gap:1rem;grid-template-columns:132px minmax(0,1fr);min-height:218px;padding:1rem;}.ma-library-card__cover{aspect-ratio:2/3;background:#eadbd3;border-radius:3px;box-shadow:0 8px 18px rgba(31,27,24,.14);object-fit:contain;width:132px;}.ma-library-card__cover--fallback{align-items:flex-end;background:linear-gradient(160deg,#8f2119,#2a1f1c);color:#fffdfa;display:flex;font-size:.8rem;font-weight:700;line-height:1.2;overflow:hidden;padding:.75rem;}.ma-library-card__cover--fallback span{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:5;overflow:hidden;}.ma-library-card__title{font-size:1.05rem;line-height:1.25;margin:0 0 .25rem;}.ma-library-card__title a{color:#8f2119;text-decoration-thickness:1px;text-underline-offset:3px;}.ma-library-card__meta a{color:#8f2119;font-weight:700;text-decoration-thickness:1px;text-underline-offset:2px;}.ma-library-card__meta,.ma-library-card__description,.ma-library-card__themes,.ma-library-card__tags{font-size:.9rem;line-height:1.35;margin:.25rem 0 0;}.ma-library-card__description{display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;}.ma-library-card__themes{color:#8f2119;font-weight:700;}.ma-library-card__tags{color:#625950;}@media(max-width:760px){.ma-library-hero__inner{grid-template-columns:1fr;}.ma-library__search,.ma-library-card{grid-template-columns:1fr;}.ma-library__grid{grid-template-columns:1fr;}.ma-library-card__cover{width:min(160px,52vw);}}';
}

add_filter( 'pre_set_site_transient_update_plugins', 'ma_library_check_for_plugin_update' );
function ma_library_check_for_plugin_update( $transient ) {
	if ( empty( $transient->checked ) ) {
		return $transient;
	}

	$manifest = ma_library_get_update_manifest();
	if ( empty( $manifest['version'] ) || empty( $manifest['download_url'] ) ) {
		return $transient;
	}

	if ( ! version_compare( MA_LIBRARY_VERSION, $manifest['version'], '<' ) ) {
		return $transient;
	}

	$plugin_file = plugin_basename( __FILE__ );
	$transient->response[ $plugin_file ] = (object) array(
		'id'          => $plugin_file,
		'slug'        => 'ma-airtable-library',
		'plugin'      => $plugin_file,
		'new_version' => sanitize_text_field( $manifest['version'] ),
		'url'         => esc_url_raw( $manifest['homepage'] ?? 'https://mashouse.studio' ),
		'package'     => esc_url_raw( $manifest['download_url'] ),
	);

	return $transient;
}

add_filter( 'plugins_api', 'ma_library_plugin_update_details', 20, 3 );
function ma_library_plugin_update_details( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || empty( $args->slug ) || 'ma-airtable-library' !== $args->slug ) {
		return $result;
	}

	$manifest = ma_library_get_update_manifest();
	if ( empty( $manifest['version'] ) ) {
		return $result;
	}

	return (object) array(
		'name'          => 'Ma Airtable Library',
		'slug'          => 'ma-airtable-library',
		'version'       => sanitize_text_field( $manifest['version'] ),
		'author'        => 'Ma\'s House',
		'homepage'      => esc_url_raw( $manifest['homepage'] ?? 'https://mashouse.studio' ),
		'download_link' => esc_url_raw( $manifest['download_url'] ?? '' ),
		'sections'      => array(
			'description' => wp_kses_post( $manifest['description'] ?? 'Sync Airtable library records into WordPress book posts.' ),
			'changelog'   => wp_kses_post( $manifest['changelog'] ?? '' ),
		),
	);
}

function ma_library_get_update_manifest() {
	$url = get_option( MA_LIBRARY_OPTION_UPDATE_MANIFEST, '' );
	if ( ! $url ) {
		return array();
	}

	$cache_key = 'ma_library_update_manifest_' . md5( $url );
	$cached = get_transient( $cache_key );
	if ( false !== $cached ) {
		return $cached;
	}

	$response = wp_remote_get( $url, array( 'timeout' => 10 ) );
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return array();
	}

	$manifest = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $manifest ) ) {
		return array();
	}

	set_transient( $cache_key, $manifest, 6 * HOUR_IN_SECONDS );
	return $manifest;
}

