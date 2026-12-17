<?php

namespace SmashBalloon\YouTubeFeed\Services\Admin;

use Smashballoon\Customizer\Feed_Saver_Manager;
use Smashballoon\Stubs\Services\ServiceProvider;
use SmashBalloon\YouTubeFeed\Helpers\Util;

class ImporterService extends ServiceProvider {
	/**
	 * @var Feed_Saver_Manager
	 */
	private $saver_manager;

	public function __construct(Feed_Saver_Manager $saver_manager) {
		$this->saver_manager = $saver_manager;
	}

	public function register() {
		add_action('wp_ajax_sby_do_feed_import', [$this, 'ajax_handle_file_import']);
	}

	public function ajax_handle_file_import() {
		Util::ajaxPreflightChecks();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajaxPreflightChecks() verified the sby-admin nonce.
		if ( empty( $_FILES['feedFile']['name'] ) || empty( $_FILES['feedFile']['tmp_name'] ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'No file was uploaded.', 'feeds-for-youtube' ),
					'success' => false,
				)
			);
		}

		$filename = $_FILES['feedFile']['name'];
		$ext      = pathinfo( $filename, PATHINFO_EXTENSION );

		if ( 'json' !== $ext ) {
			wp_send_json_error(['message' => __('Unsupported file type.', 'feeds-for-youtube'), 'success' => false]);
		}

		$imported_settings = file_get_contents( $_FILES['feedFile']['tmp_name'] );

		if ( empty($imported_settings) ) {
			wp_send_json_error(['message' => __('Could not parse file contents.', 'feeds-for-youtube'), 'success' => false]);
		}

		$decoded_settings = json_decode($imported_settings, true);

		// Every export carries feedName (the released and the shared Settings export: {feedName, ...settings}), newer ones
		// also the feed type. Other Smash Balloon exports carry `type` too (Facebook: an array of post types, Instagram:
		// "user", "hashtag", "single", X: "search"), so an export with a type must hold a YouTube feed type and a key only
		// YouTube writes (showsubscribe from every template and settings_defaults(), or a source key the builder writes on
		// create), or else no other plugin's marker key: a V2Routine legacy feed can hold only type plus playlist or single.
		// Markers: Instagram videotypes, Facebook eventsource, X usertimeline_includeretweets, Reviews headerButtonLinkTo,
		// TikTok open_id. An old export with no type but feedName is still imported as a channel feed below.
		$types   = array( 'channel', 'playlist', 'favorites', 'search', 'live', 'shorts', 'single' );
		$keys    = array( 'showsubscribe', 'channel', 'favorites', 'live', 'shorts' );
		$markers = array( 'videotypes', 'eventsource', 'usertimeline_includeretweets', 'headerButtonLinkTo', 'open_id' );
		if ( ! is_array( $decoded_settings )
			|| ( empty( $decoded_settings['type'] ) && ! array_key_exists( 'feedName', $decoded_settings ) )
			|| ( ! empty( $decoded_settings['type'] ) && ( ! in_array( $decoded_settings['type'], $types, true ) || ( ! array_intersect_key( $decoded_settings, array_flip( $keys ) ) && array_intersect_key( $decoded_settings, array_flip( $markers ) ) ) ) ) ) {
			wp_send_json_error(['message' => __('This file is not a YouTube feed export.', 'feeds-for-youtube'), 'success' => false]);
		}

		// Older exports may lack the feed type: import them as a channel feed, the default type.
		if ( ! isset( $decoded_settings['type'] ) ) {
			$decoded_settings['type'] = 'channel';
			$imported_settings        = wp_json_encode( $decoded_settings );
		}

		$feed_name = isset( $decoded_settings['feedName'] ) ? $decoded_settings['feedName'] : null;
		$result    = $this->saver_manager->import_feed( $imported_settings, $feed_name );

		wp_send_json_success($result);
	}
}