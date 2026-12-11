<?php
/**
 * Unit tests for EndpointStore validation and persistence.
 *
 * @package OpenBridgeAiConnector
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Tests\Unit;

use InvalidArgumentException;
use OpenBridgeAiConnector\Config\EndpointStore;
use OpenBridgeAiConnector\Tests\TestCase;

final class EndpointStoreTest extends TestCase {

	public function test_save_and_retrieve_multiple_simultaneous_slots(): void {
		$slot1 = EndpointStore::save_slot(
			1,
			array(
				'preset'           => 'token-harbor',
				'name'             => 'Token Harbor',
				'id'               => 'token-harbor',
				'base_url'         => 'https://tokenharbor.ai/v1/',
				'provider_type'    => 'cloud',
				'requires_api_key' => true,
				'supports_vision'  => true,
				'enabled'          => true,
			)
		);

		$slot2 = EndpointStore::save_slot(
			2,
			array(
				'preset'           => 'ollama',
				'name'             => 'Ollama Local',
				'id'               => 'ollama-local',
				'base_url'         => 'http://localhost:11434/v1',
				'provider_type'    => 'server',
				'requires_api_key' => false,
				'supports_vision'  => true,
				'enabled'          => true,
			)
		);

		$this->assertSame( 'https://tokenharbor.ai/v1', $slot1->base_url );
		$this->assertSame( 'connectors_ai_token_harbor_api_key', $slot1->get_api_key_option_name() );
		$this->assertSame( 'TOKEN_HARBOR_API_KEY', $slot1->get_api_key_env_name() );
		$this->assertSame( 'http://localhost:11434/v1', $slot2->base_url );
		$this->assertCount( 2, EndpointStore::all() );
	}

	public function test_cloud_endpoint_rejects_http_scheme(): void {
		$this->expectException( InvalidArgumentException::class );

		EndpointStore::save_slot(
			1,
			array(
				'name'          => 'Insecure Cloud',
				'id'            => 'insecure-cloud',
				'base_url'      => 'http://tokenharbor.ai/v1',
				'provider_type' => 'cloud',
			)
		);
	}

	public function test_reserved_core_connector_ids_are_blocked(): void {
		$this->expectException( InvalidArgumentException::class );

		EndpointStore::save_slot(
			1,
			array(
				'name'          => 'OpenAI Clone',
				'id'            => 'openai',
				'base_url'      => 'https://example.com/v1',
				'provider_type' => 'cloud',
			)
		);
	}

	public function test_duplicate_provider_id_across_slots_is_rejected(): void {
		EndpointStore::save_slot(
			1,
			array(
				'name'          => 'Token Harbor',
				'id'            => 'token-harbor',
				'base_url'      => 'https://tokenharbor.ai/v1',
				'provider_type' => 'cloud',
			)
		);

		$this->expectException( InvalidArgumentException::class );

		EndpointStore::save_slot(
			2,
			array(
				'name'          => 'Token Harbor Duplicate',
				'id'            => 'token-harbor',
				'base_url'      => 'https://tokenharbor.ai/v1',
				'provider_type' => 'cloud',
			)
		);
	}

	public function test_delete_slot_cleans_up_stored_api_key(): void {
		$config = EndpointStore::save_slot(
			3,
			array(
				'name'          => 'Groq',
				'id'            => 'groq',
				'base_url'      => 'https://api.groq.com/openai/v1',
				'provider_type' => 'cloud',
			)
		);

		$this->options[ $config->get_api_key_option_name() ] = 'gsk_secret_123456';

		$this->assertTrue( EndpointStore::delete_slot( 3 ) );
		$this->assertNull( EndpointStore::get_slot( 3 ) );
		$this->assertArrayNotHasKey( $config->get_api_key_option_name(), $this->options );
	}
}
