<?php
/**
 * Base TestCase using Brain Monkey and in-memory WordPress option storage.
 *
 * @package OpenBridgeAiConnector
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase as PhpUnitTestCase;

abstract class TestCase extends PhpUnitTestCase {
	use MockeryPHPUnitIntegration;

	/**
	 * In-memory WordPress options table for tests.
	 *
	 * @var array<string, mixed>
	 */
	protected array $options = array();

	/**
	 * In-memory transients table for tests.
	 *
	 * @var array<string, mixed>
	 */
	protected array $transients = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		$this->options    = array();
		$this->transients = array();

		$options    = &$this->options;
		$transients = &$this->transients;

		Functions\stubs(
			array(
				'__'                  => static fn( string $text ): string => $text,
				'esc_html__'          => static fn( string $text ): string => $text,
				'esc_html'            => static fn( string $text ): string => $text,
				'absint'              => static fn( mixed $val ): int => abs( (int) $val ),
				'sanitize_text_field' => static fn( string $text ): string => trim( strip_tags( $text ) ),
				'sanitize_key'        => static fn( string $key ): string => strtolower( (string) preg_replace( '/[^a-z0-9_\-]/i', '', $key ) ),
				'sanitize_title'      => static fn( string $title ): string => strtolower( trim( (string) preg_replace( '/[^a-z0-9]+/i', '-', $title ), '-' ) ),
				'esc_url_raw'         => static fn( string $url ): string => filter_var( $url, FILTER_VALIDATE_URL ) ? $url : '',
				'wp_parse_url'        => static fn( string $url, int $component = -1 ) => parse_url( $url, $component ),
				'wp_json_encode'      => static fn( mixed $data ): string|false => json_encode( $data ),
				'wp_get_connectors'   => static fn(): array => array(),
				'is_wp_error'         => static fn( mixed $thing ): bool => $thing instanceof \WP_Error,
				'get_option'          => static function ( string $name, mixed $default = false ) use ( &$options ): mixed {
					return array_key_exists( $name, $options ) ? $options[ $name ] : $default;
				},
				'update_option'       => static function ( string $name, mixed $value ) use ( &$options ): bool {
					$options[ $name ] = $value;
					return true;
				},
				'delete_option'       => static function ( string $name ) use ( &$options ): bool {
					unset( $options[ $name ] );
					return true;
				},
				'delete_transient'    => static function ( string $name ) use ( &$transients ): bool {
					unset( $transients[ $name ] );
					return true;
				},
			)
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}
}

