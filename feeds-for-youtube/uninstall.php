<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit();
}

// Free and Pro share every sby_ option, table, transient, cron hook, the CPT and the uploads folder: keep them all
// while another installation is still on disk, including the older Pro bootstrap (youtube-feed.php).
if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
$sby_current_dir = dirname( plugin_basename( __FILE__ ) );
foreach ( array_keys( get_plugins() ) as $sby_plugin ) {
	if ( dirname( $sby_plugin ) !== $sby_current_dir
		&& in_array( basename( $sby_plugin ), array( 'youtube-feed.php', 'youtube-feed-pro.php' ), true )
		&& is_file( WP_PLUGIN_DIR . '/' . $sby_plugin )
	) {
		return;
	}
}

//If the user is preserving the settings then don't delete them
$options = get_option( 'sby_settings' );
$sby_preserve_settings = isset( $options[ 'preserve_settings' ] ) ? $options[ 'preserve_settings' ] : false;

// allow the user to preserve their settings in case they are upgrading
if ( ! $sby_preserve_settings ) {
	// Last Smash Balloon plugin: remove the family's shared nav state and support users (sb-common).
	$sb_nav = __DIR__ . '/vendor/smashballoon/framework/Packages/Navigation/uninstall.php';
	file_exists( $sb_nav ) && include_once $sb_nav;

	// clear cron jobs
	wp_clear_scheduled_hook( 'sby_cron_job' );
	wp_clear_scheduled_hook( 'sby_feed_update' );
	wp_clear_scheduled_hook( 'sby_smash_usage_tracking_cron' );
	wp_clear_scheduled_hook( 'sby_notification_update' );
	wp_clear_scheduled_hook( 'sby_usage_tracking_cron' );

	// clean up options from the database
	delete_option( 'sby_license_key' );
	delete_option( 'sby_license_data' );
	delete_option( 'sby_license_status' );
	// One-time licence token state and its lock (SMASH-2574).
	delete_option( 'sby_license_otp' );
	delete_option( 'sby_license_otp_lock' );
	delete_option( 'sby_settings' );
	// After the settings delete: with the plugin's gate hooks live, deleting sby_settings records an epoch.
	delete_option( 'sb_abilities_sby_gate_epoch' );
	delete_option( 'sby_cron_report' );
	delete_option( 'sby_errors' );
	delete_option( 'sby_ajax_status' );
	delete_option( 'sby_db_version' );
	delete_option( 'sby_statuses' );
	delete_option( 'sby_channel_ids' );
	delete_option( 'sby_check_license_api_when_expires' );
	delete_option( 'sby_check_license_api_post_grace_period' );

	delete_option( 'sby_rating_notice' );
	delete_option( 'sby_notifications' );
	delete_option( 'sby_newuser_notifications' );
	delete_option( 'sby_usage_tracking_config' );
	delete_option( 'sby_usage_tracking' );

	// Smash Usage Tracking options.
	delete_option( 'sby_smash_usage_tracking' );
	delete_option( 'sby_smash_usage_tracking_site_token' );
	delete_option( 'sby_smash_usage_tracking_schedule' );
	delete_option( 'sby_smash_usage_active_dates' );
	delete_option( 'sby_smash_usage_session_durations' );
	delete_option( 'sby_smash_usage_error_counters' );
	delete_option( 'sby_smash_usage_events' );

	delete_option( 'sby_videos_settings' );
	delete_option( 'sby_review_consent' );
	delete_option( 'sby_one_click_upgrade' );
	delete_option( 'sby_islicence_upgraded' );
	delete_option( 'sby_upgraded_info' );
	delete_option( 'sby_license_last_check_timestamp' );
	delete_option( 'sby_api_key_verification' );
	delete_option( 'sby_channel_status' );
	delete_option( 'sby_saved_channel_ids' );
	delete_option( 'sby_legacy_feed_settings' );
	delete_option( 'sby_plugin_do_activation_redirect' );
	delete_option( 'sbc_deprecated_backup_youtube' ); // shared Settings page Reset to defaults backup
	delete_transient( 'sb_youtube_object_cache_clear' );
	delete_transient( 'youtube_feed_dismiss_lite' );
	delete_transient( 'feeds_for_youtube_rating_notice_waiting' );
	foreach ( array( 'sby_api_key_notice', 'sby_at_warning_notice', 'sby_connect_warning_notice', 'sby_ignore_notice', 'sby_ignore_new_user_sale_notice', 'sby_ignore_bfcm_sale_notice', 'sby_ignore_dashboard_license_notice' ) as $sby_meta ) {
		delete_metadata( 'user', 0, $sby_meta, '', true );
	}
	// delete role
	global $wp_roles;
	$wp_roles->remove_cap( 'administrator', 'manage_youtube_feed_options' );

	// delete all custom post type data
	global $wpdb;

	$youtube_ids = $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_type = 'sby_videos';" );

	$id_string = implode( ', ', $youtube_ids );
	if ( ! empty( $id_string ) ) {
		$wpdb->query( "DELETE FROM $wpdb->postmeta WHERE post_id IN ($id_string);" );
		$wpdb->query( "DELETE FROM $wpdb->posts WHERE post_type = 'sby_videos';" );
	}

	// delete the onboarding data
	$wpdb->query( $wpdb->prepare("DELETE FROM $wpdb->usermeta WHERE meta_key LIKE `%sby_onboarding%`") );

	// delete transients and backup data
	$table_name = $wpdb->prefix . "options";
	$wpdb->query( "
        DELETE
        FROM $table_name
        WHERE `option_name` LIKE ('%\!sby\_%')
        " );
	$wpdb->query( "
        DELETE
        FROM $table_name
        WHERE `option_name` LIKE ('%\_transient\_sby\_%')
        " );
	$wpdb->query( "
        DELETE
        FROM $table_name
        WHERE `option_name` LIKE ('%\_transient\_timeout\_sby\_%')
        " );
	$wpdb->query( "
        DELETE
        FROM $table_name
        WHERE `option_name` LIKE ('%\_transient\_&sby\_%')
        " );
	$wpdb->query( "
        DELETE
        FROM $table_name
        WHERE `option_name` LIKE ('%\_transient\_timeout\_&sby\_%')
        " );
	$wpdb->query( "
        DELETE
        FROM $table_name
        WHERE `option_name` LIKE ('%\_transient\_\$sby\_%')
        " );
	$wpdb->query( "
        DELETE
        FROM $table_name
        WHERE `option_name` LIKE ('%\_transient\_timeout\_\$sby\_%')
        " );
	$wpdb->query( "
        DELETE
        FROM $table_name
        WHERE `option_name` LIKE '%~sby%'
        " );
	// Pro live stream caches (SBY_Live_Streams::cache_name).
	$wpdb->query( "DELETE FROM $table_name WHERE `option_name` LIKE 'sby\_livestreams\_%'" );

	// Delete sby_onboarding data from usermeta table
	$usermeta_table_name = $wpdb->prefix . "usermeta";
	$wpdb->query( "
        DELETE
        FROM $usermeta_table_name
        WHERE `meta_key` LIKE '%sby_onboarding%'
        " );

	//delete image resizing related things
	$posts_table_name       = $wpdb->prefix . 'sby_items';
	$feeds_posts_table_name = $wpdb->prefix . 'sby_items_feeds';
	$locator_table_name = $wpdb->prefix . 'sby_feed_locator';
	$feed_caches_table_name = $wpdb->prefix . 'sby_feed_caches';
	$feeds_table_name = $wpdb->prefix . 'sby_feeds';
	$sources_table_name = $wpdb->prefix . 'sby_sources';

	$upload                 = wp_upload_dir();
	$wpdb->query( "DROP TABLE IF EXISTS $posts_table_name" );
	$wpdb->query( "DROP TABLE IF EXISTS $feeds_posts_table_name" );
	$wpdb->query( "DROP TABLE IF EXISTS $locator_table_name" );
	$wpdb->query( "DROP TABLE IF EXISTS $feed_caches_table_name" );
	$wpdb->query( "DROP TABLE IF EXISTS $feeds_table_name" );
	$wpdb->query( "DROP TABLE IF EXISTS $sources_table_name" );

	$image_files = glob( trailingslashit( $upload['basedir'] ) . trailingslashit( 'sby-local-media' ) . '*' ); // get all file names
	foreach ( $image_files as $file ) { // iterate files
		if ( is_file( $file ) ) {
			unlink( $file );
		} // delete file
	}

	global $wp_filesystem;
	// Not set up outside the admin UI (wp-cli `plugin uninstall`, some delete flows).
	if ( ! $wp_filesystem ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
	}

	$wp_filesystem && $wp_filesystem->delete( trailingslashit( $upload['basedir'] ) . trailingslashit( 'sby-local-media' ) , true );

	$pto = get_post_type_object( 'sby_videos' );

	// Only the plugin's own sby_video(s) caps. Never list a WordPress core cap such as 'read': removing it locks roles out of wp-admin.

	$admin_caps = array(
		'edit_sby_videos',
		'read_sby_videos',
		'delete_sby_videos',
		'edit_sby_videos',
		'edit_others_sby_videos',
		'publish_sby_videos',
		'read_private_sby_videos',
		'delete_sby_videos',
		'delete_private_sby_videos',
		'delete_published_sby_videos',
		'delete_others_sby_videos',
		'edit_private_sby_videos',
		'edit_published_sby_videos',
	);
	$author_caps = array(
		'edit_sby_videos',
		'read_sby_videos',
		'delete_sby_videos',
		'edit_sby_videos',
		'publish_sby_videos',
		'delete_sby_videos',
		'delete_published_sby_videos',
		'edit_published_sby_videos',
	);

	if ( ! empty( $pto ) ) {
		foreach ( array( 'administrator', 'editor' ) as $role_id ) {
			foreach ( $admin_caps as $cap ) {
				$wp_roles->remove_cap( $role_id, $cap );
			}
		}
		foreach ( $author_caps as $cap ) {
			$wp_roles->remove_cap( 'author', $cap );
		}
	}

	$admin_caps = array(
		'edit_sby_video',
		'read_sby_video',
		'delete_sby_video',
		'edit_sby_video',
		'edit_others_sby_video',
		'publish_sby_video',
		'read_private_sby_video',
		'delete_sby_video',
		'delete_private_sby_video',
		'delete_published_sby_video',
		'delete_others_sby_video',
		'edit_private_sby_video',
		'edit_published_sby_video',
	);
	$author_caps = array(
		'edit_sby_video',
		'read_sby_video',
		'delete_sby_video',
		'edit_sby_video',
		'publish_sby_video',
		'delete_sby_video',
		'delete_published_sby_video',
		'edit_published_sby_video',
	);

	if ( ! empty( $pto ) ) {
		foreach ( array( 'administrator', 'editor' ) as $role_id ) {
			foreach ( $admin_caps as $cap ) {
				$wp_roles->remove_cap( $role_id, $cap );
			}
		}
		foreach ( $author_caps as $cap ) {
			$wp_roles->remove_cap( 'author', $cap );
		}
	}
}

// Abilities API state tokens + slots (SBY_State_Token::PREFIX). Short-lived
// credentials, so removed even when the user preserves their settings. They do
// not start with `sby_`, so the wipe patterns above do not reach them; remove
// the transient and its timeout row explicitly.
global $wpdb;
$sby_options_table = $wpdb->prefix . 'options';
$wpdb->query( "DELETE FROM $sby_options_table WHERE `option_name` LIKE ('\_transient\_sb\_abilities\_sby\_state\_%')" );
$wpdb->query( "DELETE FROM $sby_options_table WHERE `option_name` LIKE ('\_transient\_timeout\_sb\_abilities\_sby\_state\_%')" );
