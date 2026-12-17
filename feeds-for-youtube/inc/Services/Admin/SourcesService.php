<?php

namespace SmashBalloon\YouTubeFeed\Services\Admin;

use Smashballoon\Stubs\Services\ServiceProvider;
use SmashBalloon\YouTubeFeed\Data\DataFactory;
use SmashBalloon\YouTubeFeed\Data\GoogleAPIResponseStruct;
use SmashBalloon\YouTubeFeed\Helpers\Util;
use SmashBalloon\YouTubeFeed\SBY_API_Connect;
use SmashBalloon\YouTubeFeed\SBY_Settings;

class SourcesService extends ServiceProvider {

	/**
	 * @var SBY_Settings
	 */
	private $settings;
	/**
	 * @var SBY_API_Connect
	 */
	private $connect;
	/**
	 * @var GoogleAPIResponseStruct
	 */
	private $api_verification_data;
	/**
	 * @var DataFactory
	 */
	private $data_factory;

	public function __construct(SBY_Settings $settings, SBY_API_Connect $connect, DataFactory $data_factory) {
		$this->settings = $settings;
		$this->connect = $connect;
		$this->data_factory = $data_factory;

		$this->api_verification_data = $this->data_factory->create(GoogleAPIResponseStruct::class);

	}

	public function register() {
		add_action('wp_ajax_remove_connected_account', [$this, 'ajax_remove_account']);
		add_action('wp_ajax_verify_api_key', [$this, 'ajax_verify_api_key']);

	}
	
	public function ajax_remove_account() {
		Util::ajaxPreflightChecks();

		$account  = trim( sanitize_text_field( $_POST['account_id'] ) );
		$settings = $this->settings->get_settings();
		$connected_accounts = $settings['connected_accounts'];
		if ( ! empty( $account ) && ! empty( $connected_accounts ) && array_key_exists( $account,
				$connected_accounts ) ) {
			unset( $connected_accounts[ $account ] );
			$settings['connected_accounts'] = $connected_accounts;
			$this->settings->update_settings( $settings );
		}
		// Answer JSON: a bare 0 reads as a lost session to the shared Settings page, which then says so after a good removal.
		wp_send_json_success();
	}

	/**
	 * Verify and save the YouTube API key.
	 * Always replies with wp_send_json_success, so callers must read data.status.
	 * A key Google rejects keeps the old key and returns status false. A key that could not be
	 * verified (quota, 429, 5xx, network) is saved and also returns status false, with response.code showing why,
	 * plus saved true and a message saying the key was saved but not verified.
	 */
	public function ajax_verify_api_key() {
		Util::ajaxPreflightChecks();

		$settings = $this->settings->get_settings();
		$api_key = sanitize_text_field($_POST['api_key']);

		if ( empty( $api_key ) ) {
			$this->respond_to_api_update($settings, $api_key);
		}

		$this->connect->set_url(null, null, ['username' => 'smashballoon'], $api_key);
		$response = wp_remote_get($this->connect->get_url(), $this->connect->get_args());

		if ( is_wp_error( $response ) ) {
			// Network failure: Google never judged the key, so it is saved, flagged unverified.
			$this->api_verification_data->response = array( 'code' => 0, 'message' => $response->get_error_message() );
			$this->api_verification_data->data     = null;
			$this->api_verification_data->status   = false;
		} else {
			$this->api_verification_data->response = $response['response'];
			$this->api_verification_data->data     = json_decode( $response['body'] );
			$this->api_verification_data->status   = $response['response']['code'] === 200;
		}

		$this->respond_to_api_update($settings, $api_key, self::key_rejected( $response ));

		wp_send_json_error();
	}

	/**
	 * Whether Google definitely rejected the key itself (400/403 keyInvalid or "API key not valid").
	 * Quota (429, 403 quotaExceeded), 5xx and network errors say nothing about the key.
	 *
	 * @param array|\WP_Error $response wp_remote_get() result.
	 * @return bool
	 */
	public static function key_rejected( $response ) {
		if ( is_wp_error( $response ) || ! in_array( (int) $response['response']['code'], array( 400, 403 ), true ) ) {
			return false;
		}
		$body   = json_decode( $response['body'], true );
		$error  = isset( $body['error'] ) && is_array( $body['error'] ) ? $body['error'] : array();
		$reason = isset( $error['errors'][0]['reason'] ) ? $error['errors'][0]['reason'] : '';
		if ( isset( $error['details'] ) && is_array( $error['details'] ) ) {
			foreach ( $error['details'] as $detail ) {
				if ( isset( $detail['reason'] ) && 'API_KEY_INVALID' === $detail['reason'] ) {
					return true;
				}
			}
		}
		$message = isset( $error['message'] ) ? (string) $error['message'] : '';
		return 'keyInvalid' === $reason || false !== stripos( $message, 'API key not valid' );
	}

	private function respond_to_api_update($settings, $api_key, $rejected = false) {
		// A key Google rejects does not overwrite the stored key or its verification record; an empty key always clears them.
		if ( empty( $api_key ) || ! $rejected ) {
			update_option( 'sby_api_key_verification', $this->api_verification_data );
			$settings['api_key'] = $api_key;
			$this->settings->update_settings( $settings );
		}

		$reply = (object) get_object_vars( $this->api_verification_data ); // stdClass: the struct has no saved/message properties
		if ( ! empty( $api_key ) && ! $rejected && ! $reply->status ) {
			// Saved but Google could not judge it (quota, 5xx, network): say so, not a generic failure.
			$reply->saved   = true;
			$reply->message = __( 'API key saved, but it could not be verified right now. Reload the page to see it, and check it again later.', 'feeds-for-youtube' );
		}

		wp_send_json_success( $reply );
	}
}