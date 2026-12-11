<?php
/**
 * Admin REST API controller for managing and testing OpenBridge AI endpoints.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Api;

use InvalidArgumentException;
use OpenBridgeAiConnector\Config\EndpointConfig;
use OpenBridgeAiConnector\Config\EndpointStore;
use OpenBridgeAiConnector\Config\PresetCatalog;
use OpenBridgeAiConnector\Http\LocalHostGuard;
use OpenBridgeAiConnector\Metadata\CompatibleModelMetadataDirectory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST endpoints for listing, saving, deleting, and testing OpenAI-compatible endpoints.
 *
 * @since 1.0.0
 */
final class EndpointsController extends WP_REST_Controller {

	/**
	 * REST API namespace.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected $namespace = 'openbridge-ai-connector/v1';

	/**
	 * REST API resource base.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	protected $rest_base = 'endpoints';

	/**
	 * Register REST API routes.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_items' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);

		$max_slots = EndpointStore::get_max_slots();

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<slot>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_item' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
					'args'                => array(
						'slot' => array(
							'required'          => true,
							'type'              => 'integer',
							'minimum'           => 1,
							'maximum'           => $max_slots,
							'sanitize_callback' => 'absint',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
					'args'                => array(
						'slot' => array(
							'required'          => true,
							'type'              => 'integer',
							'minimum'           => 1,
							'maximum'           => $max_slots,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'test_connection' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);
	}

	/**
	 * Permission callback enforcing `manage_options`.
	 *
	 * @since 1.0.0
	 *
	 * @return bool|WP_Error True if allowed, WP_Error otherwise.
	 */
	public function check_admin_permission(): bool|WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'openbridge_forbidden',
				__( 'You do not have permission to manage OpenBridge AI endpoints.', 'openbridge-ai-connector' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Return all saved endpoint slots and available presets.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function get_items( $request ): WP_REST_Response {
		$items = array();
		foreach ( EndpointStore::all() as $config ) {
			$items[] = self::format_endpoint_for_response( $config );
		}

		return new WP_REST_Response(
			array(
				'endpoints' => $items,
				'max_slots' => EndpointStore::get_max_slots(),
				'presets'   => array_values( PresetCatalog::all() ),
			),
			200
		);
	}

	/**
	 * Create or update an endpoint in a specific slot (1..5).
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$slot = absint( $request->get_param( 'slot' ) );
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = $request->get_body_params();
		}
		if ( ! is_array( $body ) ) {
			$body = array();
		}

		try {
			$config = EndpointStore::save_slot( $slot, $body );
		} catch ( InvalidArgumentException $e ) {
			return new WP_Error(
				'openbridge_invalid_endpoint',
				$e->getMessage(),
				array( 'status' => 400 )
			);
		}

		$key_status    = EndpointStore::get_api_key_status( $config );
		$is_external   = in_array( $key_status['source'], array( 'env', 'constant' ), true );
		$clear_api_key = ! empty( $body['clear_api_key'] );
		$submitted_key = isset( $body['api_key'] ) && is_string( $body['api_key'] )
			? sanitize_text_field( trim( $body['api_key'] ) )
			: '';

		if ( ! $is_external ) {
			if ( $clear_api_key ) {
				delete_option( $config->get_api_key_option_name() );
			} elseif ( '' !== $submitted_key ) {
				update_option( $config->get_api_key_option_name(), $submitted_key, false );
			}
		}

		return new WP_REST_Response(
			array(
				'endpoint' => self::format_endpoint_for_response( $config ),
				'message'  => __( 'Endpoint saved. It is now available in Settings → Connectors and the WordPress AI Client.', 'openbridge-ai-connector' ),
			),
			200
		);
	}

	/**
	 * Delete an endpoint slot and its stored key.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ): WP_REST_Response|WP_Error {
		$slot = absint( $request->get_param( 'slot' ) );

		if ( ! EndpointStore::delete_slot( $slot ) ) {
			return new WP_Error(
				'openbridge_slot_not_found',
				__( 'Endpoint slot was not found.', 'openbridge-ai-connector' ),
				array( 'status' => 404 )
			);
		}

		return new WP_REST_Response(
			array(
				'deleted' => true,
				'slot'    => $slot,
			),
			200
		);
	}

	/**
	 * Perform a live connection & model discovery test against an OpenAI-compatible endpoint.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function test_connection( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = $request->get_body_params();
		}
		if ( ! is_array( $body ) ) {
			$body = array();
		}

		$slot          = isset( $body['slot'] ) ? absint( $body['slot'] ) : 0;
		$saved_config  = $slot >= 1 && $slot <= EndpointStore::get_max_slots() ? EndpointStore::get_slot( $slot ) : null;
		$provider_type = isset( $body['provider_type'] )
			? ( 'server' === $body['provider_type'] ? 'server' : 'cloud' )
			: ( $saved_config ? $saved_config->provider_type : 'cloud' );
		$raw_url       = isset( $body['base_url'] ) && is_string( $body['base_url'] ) && '' !== trim( $body['base_url'] )
			? $body['base_url']
			: ( $saved_config ? $saved_config->base_url : '' );

		try {
			$base_url = EndpointStore::validate_base_url( $raw_url, $provider_type );
		} catch ( InvalidArgumentException $e ) {
			return new WP_Error(
				'openbridge_invalid_url',
				$e->getMessage(),
				array( 'status' => 400 )
			);
		}

		$api_key = isset( $body['api_key'] ) && is_string( $body['api_key'] )
			? sanitize_text_field( trim( $body['api_key'] ) )
			: '';

		if ( '' === $api_key && null !== $saved_config ) {
			$api_key = EndpointStore::resolve_api_key( $saved_config );
		}

		$headers = array(
			'Accept' => 'application/json',
		);
		if ( '' !== $api_key ) {
			$headers['Authorization'] = 'Bearer ' . $api_key;
		}

		$models_url  = $base_url . '/models';
		$test_origin = 'server' === $provider_type ? LocalHostGuard::extract_origin( $base_url ) : null;
		$host_filter = null;

		if ( null !== $test_origin ) {
			$host_filter = static function ( bool $is_external, string $host, string $url ) use ( $test_origin ): bool {
				if ( $is_external ) {
					return true;
				}
				return LocalHostGuard::extract_origin( $url ) === $test_origin;
			};
			add_filter( 'http_request_host_is_external', $host_filter, 20, 3 );
		}

		$started_at = microtime( true );
		try {
			$response = wp_safe_remote_get(
				$models_url,
				array(
					'timeout' => 15,
					'headers' => $headers,
				)
			);
		} finally {
			if ( null !== $host_filter ) {
				remove_filter( 'http_request_host_is_external', $host_filter, 20 );
			}
		}

		$latency_ms = (int) round( ( microtime( true ) - $started_at ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return new WP_REST_Response(
				array(
					'ok'          => false,
					'status_code' => 0,
					'latency_ms'  => $latency_ms,
					'message'     => sprintf(
						/* translators: %s: WP_Error message */
						__( 'Connection failed: %s', 'openbridge-ai-connector' ),
						$response->get_error_message()
					),
					'counts'      => array(
						'total'     => 0,
						'text'      => 0,
						'image'     => 0,
						'embedding' => 0,
					),
					'models'      => array(
						'text'      => array(),
						'image'     => array(),
						'embedding' => array(),
					),
				),
				200
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = (string) wp_remote_retrieve_body( $response );
		$decoded     = json_decode( $raw_body, true );

		if ( $status_code < 200 || $status_code >= 300 ) {
			$api_error = '';
			if ( is_array( $decoded ) && isset( $decoded['error'] ) ) {
				if ( is_array( $decoded['error'] ) && isset( $decoded['error']['message'] ) && is_string( $decoded['error']['message'] ) ) {
					$api_error = $decoded['error']['message'];
				} elseif ( is_string( $decoded['error'] ) ) {
					$api_error = $decoded['error'];
				}
			} elseif ( is_array( $decoded ) && isset( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
				$api_error = $decoded['message'];
			}

			$message = '' !== $api_error
				? sprintf(
					/* translators: 1: HTTP status code, 2: error message from remote server */
					__( 'Endpoint returned HTTP %1$d: %2$s', 'openbridge-ai-connector' ),
					$status_code,
					$api_error
				)
				: sprintf(
					/* translators: %d: HTTP status code */
					__( 'Endpoint returned HTTP %d. Verify your Base URL and API key.', 'openbridge-ai-connector' ),
					$status_code
				);

			return new WP_REST_Response(
				array(
					'ok'          => false,
					'status_code' => $status_code,
					'latency_ms'  => $latency_ms,
					'message'     => $message,
					'counts'      => array(
						'total'     => 0,
						'text'      => 0,
						'image'     => 0,
						'embedding' => 0,
					),
					'models'      => array(
						'text'      => array(),
						'image'     => array(),
						'embedding' => array(),
					),
				),
				200
			);
		}

		$rows = array();
		if ( is_array( $decoded ) && isset( $decoded['data'] ) && is_array( $decoded['data'] ) ) {
			$rows = $decoded['data'];
		} elseif ( is_array( $decoded ) && array_is_list( $decoded ) ) {
			$rows = $decoded;
		}

		$grouped = array(
			'text'      => array(),
			'image'     => array(),
			'embedding' => array(),
		);
		$seen    = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['id'] ) || ! is_string( $row['id'] ) ) {
				continue;
			}
			$model_id = trim( $row['id'] );
			if ( '' === $model_id || isset( $seen[ $model_id ] ) ) {
				continue;
			}
			$seen[ $model_id ] = true;

			$kind = CompatibleModelMetadataDirectory::classify_model_id( $model_id );
			if ( isset( $grouped[ $kind ] ) ) {
				$grouped[ $kind ][] = $model_id;
			}
		}

		$counts = array(
			'text'      => count( $grouped['text'] ),
			'image'     => count( $grouped['image'] ),
			'embedding' => count( $grouped['embedding'] ),
			'total'     => count( $grouped['text'] ) + count( $grouped['image'] ) + count( $grouped['embedding'] ),
		);

		$sample_models = array(
			'text'      => array_slice( $grouped['text'], 0, 30 ),
			'image'     => array_slice( $grouped['image'], 0, 20 ),
			'embedding' => array_slice( $grouped['embedding'], 0, 20 ),
		);

		return new WP_REST_Response(
			array(
				'ok'          => true,
				'status_code' => $status_code,
				'latency_ms'  => $latency_ms,
				'message'     => sprintf(
					/* translators: 1: total model count, 2: latency in milliseconds */
					__( 'Connected successfully! Discovered %1$d models in %2$d ms.', 'openbridge-ai-connector' ),
					$counts['total'],
					$latency_ms
				),
				'counts'      => $counts,
				'models'      => $sample_models,
			),
			200
		);
	}

	/**
	 * Format an EndpointConfig with masked key status for REST responses.
	 *
	 * @since 1.0.0
	 *
	 * @param EndpointConfig $config Endpoint configuration.
	 * @return array<string, mixed>
	 */
	public static function format_endpoint_for_response( EndpointConfig $config ): array {
		$data             = $config->to_array();
		$data['api_key']  = EndpointStore::get_api_key_status( $config );
		$data['is_ready'] = $config->enabled && ( ! $config->requires_api_key || $data['api_key']['has_key'] );

		return $data;
	}
}
