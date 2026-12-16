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
use Throwable;
use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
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
 * Never reads, writes, or deletes WordPress Core connector API key options;
 * credentials are managed natively in Settings -> Connectors and queried via
 * WordPress's `AiClient::defaultRegistry()`.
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
	 * Create or update an endpoint in a specific slot (1..N).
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

		$formatted = self::format_endpoint_for_response( $config );
		$message   = ( $config->requires_api_key && empty( $formatted['is_connected'] ) )
			? __( 'Endpoint saved! Next, open Settings → Connectors to add or manage its API key.', 'openbridge-ai-connector' )
			: __( 'Endpoint saved. It is now available in Settings → Connectors and the WordPress AI Client.', 'openbridge-ai-connector' );

		return new WP_REST_Response(
			array(
				'endpoint' => $formatted,
				'message'  => $message,
			),
			200
		);
	}

	/**
	 * Delete an endpoint slot (does not alter WordPress Core connector credentials).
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
	 * For saved endpoints tested without a temporary key, delegates directly to
	 * WordPress 7.0's `AiClient::defaultRegistry()` so stored credentials are never
	 * read directly by this plugin. For unsaved endpoints or pre-save tests, uses
	 * only the request-scoped URL and optional ephemeral `test_api_key`.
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

		$ephemeral_key = isset( $body['test_api_key'] ) && is_string( $body['test_api_key'] )
			? sanitize_text_field( trim( $body['test_api_key'] ) )
			: '';

		// Path A: Test an already-saved, registered provider via WordPress Core's AI Client.
		if (
			'' === $ephemeral_key
			&& null !== $saved_config
			&& $saved_config->enabled
			&& $saved_config->base_url === $base_url
			&& class_exists( AiClient::class )
		) {
			$registry = AiClient::defaultRegistry();
			if ( $registry->hasProvider( $saved_config->id ) ) {
				return $this->test_via_ai_client( $saved_config->id );
			}
		}

		// Path B: Pre-save or ephemeral test using only request-scoped URL and optional one-time test key.
		$headers = array(
			'Accept' => 'application/json',
		);
		if ( '' !== $ephemeral_key ) {
			$headers['Authorization'] = 'Bearer ' . $ephemeral_key;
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
			return self::build_test_error_response(
				sprintf(
					/* translators: %s: WP_Error message */
					__( 'Connection failed: %s', 'openbridge-ai-connector' ),
					$response->get_error_message()
				),
				0,
				$latency_ms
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

			return self::build_test_error_response( $message, $status_code, $latency_ms );
		}

		$rows = array();
		if ( is_array( $decoded ) && isset( $decoded['data'] ) && is_array( $decoded['data'] ) ) {
			$rows = $decoded['data'];
		} elseif ( is_array( $decoded ) && array_is_list( $decoded ) ) {
			$rows = $decoded;
		}

		$model_ids = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && ! empty( $row['id'] ) && is_string( $row['id'] ) ) {
				$model_ids[] = trim( $row['id'] );
			}
		}

		return self::build_test_success_response( $model_ids, $status_code, $latency_ms );
	}

	/**
	 * Format an EndpointConfig with live WordPress AI Client connection status.
	 *
	 * Uses only public WordPress AI Client APIs and never reads raw API keys.
	 *
	 * @since 1.0.0
	 *
	 * @param EndpointConfig $config Endpoint configuration.
	 * @return array<string, mixed>
	 */
	public static function format_endpoint_for_response( EndpointConfig $config ): array {
		$is_registered = false;
		$is_connected  = false;

		if ( $config->enabled && class_exists( AiClient::class ) ) {
			try {
				$registry      = AiClient::defaultRegistry();
				$is_registered = $registry->hasProvider( $config->id );
				if ( $is_registered ) {
					$is_connected = $registry->isProviderConfigured( $config->id );
				}
			} catch ( Throwable $e ) {
				$is_connected = false;
			}
		}

		$data                  = $config->to_array();
		$data['is_registered'] = $is_registered;
		$data['is_connected']  = $is_connected;
		$data['is_ready']      = $config->enabled && ( ! $config->requires_api_key || $is_connected );

		return $data;
	}

	/**
	 * Run a live model discovery check through WordPress Core's AiClient registry.
	 *
	 * @since 1.0.0
	 *
	 * @param string $provider_id Registered provider ID.
	 * @return WP_REST_Response
	 */
	private function test_via_ai_client( string $provider_id ): WP_REST_Response {
		$started_at = microtime( true );

		try {
			$registry       = AiClient::defaultRegistry();
			$provider_class = $registry->getProviderClassName( $provider_id );
			$directory      = $provider_class::modelMetadataDirectory();

			if ( $directory instanceof CompatibleModelMetadataDirectory ) {
				$models = $directory->discover_live_models();
			} else {
				$models = $directory->listModelMetadata();
			}

			$latency_ms = (int) round( ( microtime( true ) - $started_at ) * 1000 );
			$model_ids  = array();

			foreach ( $models as $model ) {
				if ( $model instanceof ModelMetadata ) {
					$model_ids[] = $model->getId();
				}
			}

			return self::build_test_success_response( $model_ids, 200, $latency_ms );
		} catch ( Throwable $e ) {
			$latency_ms = (int) round( ( microtime( true ) - $started_at ) * 1000 );
			$raw_msg    = $e->getMessage();

			if ( str_contains( $raw_msg, 'RequestAuthenticationInterface' ) ) {
				$message = __( 'No API key is configured for this connector yet. Open Settings → Connectors to save your API key, or enter a one-time Test API Key above.', 'openbridge-ai-connector' );
			} else {
				$message = sprintf(
					/* translators: %s: error message returned by the AI Client */
					__( 'Connection test failed: %s', 'openbridge-ai-connector' ),
					$raw_msg
				);
			}

			return self::build_test_error_response( $message, (int) $e->getCode(), $latency_ms );
		}
	}

	/**
	 * Build a standardized successful test-connection REST response.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, string> $model_ids   Discovered model IDs.
	 * @param int                $status_code HTTP status code.
	 * @param int                $latency_ms  Request duration in milliseconds.
	 * @return WP_REST_Response
	 */
	private static function build_test_success_response( array $model_ids, int $status_code, int $latency_ms ): WP_REST_Response {
		$grouped = array(
			'text'      => array(),
			'image'     => array(),
			'embedding' => array(),
		);
		$seen    = array();

		foreach ( $model_ids as $raw_id ) {
			$model_id = trim( $raw_id );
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
	 * Build a standardized failed test-connection REST response.
	 *
	 * @since 1.0.0
	 *
	 * @param string $message     Human-readable error message.
	 * @param int    $status_code HTTP status code or 0.
	 * @param int    $latency_ms  Request duration in milliseconds.
	 * @return WP_REST_Response
	 */
	private static function build_test_error_response( string $message, int $status_code, int $latency_ms ): WP_REST_Response {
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
}
