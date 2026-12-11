<?php
/**
 * PHPUnit bootstrap for OpenBridge AI Connector unit tests.
 *
 * @package OpenBridgeAiConnector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 4 ) . '/' );
}

if ( ! defined( 'OPENBRIDGE_AI_CONNECTOR_DIR' ) ) {
	define( 'OPENBRIDGE_AI_CONNECTOR_DIR', dirname( __DIR__ ) . '/' );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

$wp_ai_client_autoload = dirname( __DIR__, 4 ) . '/wp-includes/php-ai-client/autoload.php';
if ( file_exists( $wp_ai_client_autoload ) ) {
	require_once $wp_ai_client_autoload;
}

if ( ! class_exists( 'WP_REST_Controller' ) ) {
	/**
	 * Minimal WP_REST_Controller stub for unit testing.
	 */
	class WP_REST_Controller {
		protected $namespace = '';
		protected $rest_base = '';
	}
}

if ( ! class_exists( 'WP_REST_Server' ) ) {
	/**
	 * Minimal WP_REST_Server stub.
	 */
	class WP_REST_Server {
		public const READABLE  = 'GET';
		public const CREATABLE = 'POST';
		public const DELETABLE = 'DELETE';
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal WP_Error stub.
	 */
	class WP_Error {
		public function __construct(
			private string $code = '',
			private string $message = '',
			private mixed $data = ''
		) {}

		public function get_error_code(): string {
			return $this->code;
		}

		public function get_error_message(): string {
			return $this->message;
		}

		public function get_error_data(): mixed {
			return $this->data;
		}
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	/**
	 * Minimal WP_REST_Request stub.
	 */
	class WP_REST_Request {
		/** @param array<string, mixed> $params */
		public function __construct(
			private array $params = array(),
			private array $json = array()
		) {}

		public function get_param( string $key ): mixed {
			return $this->params[ $key ] ?? $this->json[ $key ] ?? null;
		}

		/** @return array<string, mixed> */
		public function get_json_params(): array {
			return $this->json;
		}

		/** @return array<string, mixed> */
		public function get_body_params(): array {
			return $this->params;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/**
	 * Minimal WP_REST_Response stub.
	 */
	class WP_REST_Response {
		public function __construct(
			private mixed $data = null,
			private int $status = 200
		) {}

		public function get_data(): mixed {
			return $this->data;
		}

		public function get_status(): int {
			return $this->status;
		}
	}
}
