<?php
/**
 * Unit tests for EndpointsController REST API endpoints.
 *
 * @package OpenBridgeAiConnector
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Tests\Unit;

use Brain\Monkey\Functions;
use OpenBridgeAiConnector\Api\EndpointsController;
use OpenBridgeAiConnector\Config\EndpointStore;
use OpenBridgeAiConnector\Tests\TestCase;
use WP_Error;
use WP_REST_Request;

final class EndpointsControllerTest extends TestCase {

	public function test_permission_check_blocks_non_admins(): void {
		Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( false );

		$controller = new EndpointsController();
		$result     = $controller->check_admin_permission();

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'openbridge_forbidden', $result->get_error_code() );
	}

	public function test_save_item_stores_masked_api_key_in_native_connector_option(): void {
		$controller = new EndpointsController();
		$request    = new WP_REST_Request(
			array( 'slot' => 1 ),
			array(
				'preset'           => 'token-harbor',
				'name'             => 'Token Harbor',
				'id'               => 'token-harbor',
				'base_url'         => 'https://tokenharbor.ai/v1',
				'provider_type'    => 'cloud',
				'requires_api_key' => true,
				'api_key'          => 'thk_live_abcdefghijklmnop1234',
			)
		);

		$response = $controller->save_item( $request );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( 'thk_live_abcdefghijklmnop1234', $this->options['connectors_ai_token_harbor_api_key'] );
		$this->assertStringEndsWith( '1234', $data['endpoint']['api_key']['masked'] );
		$this->assertStringNotContainsString( 'thk_live_', $data['endpoint']['api_key']['masked'] );
	}

	public function test_test_connection_returns_grouped_model_counts(): void {
		Functions\expect( 'wp_safe_remote_get' )
			->once()
			->andReturn(
				array(
					'response' => array( 'code' => 200 ),
					'body'     => (string) json_encode(
						array(
							'data' => array(
								array( 'id' => 'gpt-4o' ),
								array( 'id' => 'claude-sonnet-4' ),
								array( 'id' => 'gpt-image-1' ),
								array( 'id' => 'text-embedding-3-small' ),
							),
						)
					),
				)
			);
		Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 200 );
		Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturnUsing( static fn( array $res ): string => $res['body'] );

		$controller = new EndpointsController();
		$request    = new WP_REST_Request(
			array(),
			array(
				'base_url'      => 'https://tokenharbor.ai/v1',
				'provider_type' => 'cloud',
				'api_key'       => 'thk_live_test_key',
			)
		);

		$response = $controller->test_connection( $request );
		$data     = $response->get_data();

		$this->assertTrue( $data['ok'] );
		$this->assertSame( 4, $data['counts']['total'] );
		$this->assertSame( 2, $data['counts']['text'] );
		$this->assertSame( 1, $data['counts']['image'] );
		$this->assertSame( 1, $data['counts']['embedding'] );
	}
}
