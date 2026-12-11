<?php
/**
 * Unit tests for CompatibleModelMetadataDirectory classification and fallback.
 *
 * @package OpenBridgeAiConnector
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Tests\Unit;

use Mockery;
use OpenBridgeAiConnector\Authentication\OptionalApiKeyAuthentication;
use OpenBridgeAiConnector\Config\EndpointConfig;
use OpenBridgeAiConnector\Metadata\CompatibleModelMetadataDirectory;
use OpenBridgeAiConnector\Tests\TestCase;
use WordPress\AiClient\Providers\Http\Contracts\HttpTransporterInterface;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Exception\ClientException;

final class CompatibleModelMetadataDirectoryTest extends TestCase {

	public function test_classifies_text_image_embedding_and_unsupported_models(): void {
		$this->assertSame( 'text', CompatibleModelMetadataDirectory::classify_model_id( 'gpt-4o' ) );
		$this->assertSame( 'text', CompatibleModelMetadataDirectory::classify_model_id( 'anthropic/claude-sonnet-4' ) );
		$this->assertSame( 'text', CompatibleModelMetadataDirectory::classify_model_id( 'llama-3.3-70b-versatile' ) );
		$this->assertSame( 'image', CompatibleModelMetadataDirectory::classify_model_id( 'gpt-image-1' ) );
		$this->assertSame( 'image', CompatibleModelMetadataDirectory::classify_model_id( 'black-forest-labs/flux-schnell' ) );
		$this->assertSame( 'embedding', CompatibleModelMetadataDirectory::classify_model_id( 'text-embedding-3-small' ) );
		$this->assertSame( 'embedding', CompatibleModelMetadataDirectory::classify_model_id( 'nomic-embed-text' ) );
		$this->assertSame( 'unsupported', CompatibleModelMetadataDirectory::classify_model_id( 'whisper-1' ) );
	}

	public function test_pinned_text_models_exclusively_replace_discovered_text_models_while_preserving_other_capabilities(): void {
		$config = EndpointConfig::from_array(
			array(
				'slot'             => 1,
				'id'               => 'token-harbor',
				'name'             => 'Token Harbor',
				'base_url'         => 'https://tokenharbor.ai/v1',
				'provider_type'    => 'cloud',
				'requires_api_key' => true,
				'supports_vision'  => true,
				'manual_models'    => array(
					'text'      => array( 'deepseek-v4-flash' ),
					'image'     => array(),
					'embedding' => array(),
				),
				'enabled'          => true,
			)
		);

		$payload = json_encode(
			array(
				'object' => 'list',
				'data'   => array(
					array( 'id' => 'claude-sonnet-4.6' ),
					array( 'id' => 'gpt-4o' ),
					array( 'id' => 'deepseek-v4-flash' ),
					array( 'id' => 'gpt-image-1' ),
					array( 'id' => 'text-embedding-3-small' ),
					array( 'id' => 'whisper-1' ),
				),
			)
		);

		$transporter = Mockery::mock( HttpTransporterInterface::class );
		$transporter->shouldReceive( 'send' )
			->once()
			->andReturn( new Response( 200, array( 'Content-Type' => array( 'application/json' ) ), (string) $payload ) );

		$dir = new CompatibleModelMetadataDirectory( $config );
		$dir->setHttpTransporter( $transporter );
		$dir->setRequestAuthentication( new OptionalApiKeyAuthentication( 'thk_live_test' ) );

		$models = $dir->listModelMetadata();
		$ids    = array_map( static fn( $m ): string => $m->getId(), $models );

		// Pinned text model must come FIRST and exclude unpinned frontier text models.
		$this->assertSame( 'deepseek-v4-flash', $ids[0] );
		$this->assertNotContains( 'claude-sonnet-4.6', $ids );
		$this->assertNotContains( 'gpt-4o', $ids );
		// Non-pinned capabilities remain auto-discovered.
		$this->assertContains( 'gpt-image-1', $ids );
		$this->assertContains( 'text-embedding-3-small', $ids );
		$this->assertNotContains( 'whisper-1', $ids );
	}

	public function test_cache_key_is_isolated_per_slot_and_changes_when_pinned_models_change(): void {
		$config_a = EndpointConfig::from_array(
			array(
				'slot'          => 1,
				'id'            => 'token-harbor',
				'name'          => 'Token Harbor',
				'base_url'      => 'https://tokenharbor.ai/v1',
				'manual_models' => array( 'text' => array( 'deepseek-v4-flash' ) ),
			)
		);

		$config_b = EndpointConfig::from_array(
			array(
				'slot'          => 1,
				'id'            => 'token-harbor',
				'name'          => 'Token Harbor',
				'base_url'      => 'https://tokenharbor.ai/v1',
				'manual_models' => array( 'text' => array( 'gpt-4o-mini' ) ),
			)
		);

		$config_slot2 = EndpointConfig::from_array(
			array(
				'slot'          => 2,
				'id'            => 'groq',
				'name'          => 'Groq',
				'base_url'      => 'https://api.groq.com/openai/v1',
				'manual_models' => array( 'text' => array( 'deepseek-v4-flash' ) ),
			)
		);

		$ref = new \ReflectionMethod( CompatibleModelMetadataDirectory::class, 'getBaseCacheKey' );
		$ref->setAccessible( true );

		$key_a     = $ref->invoke( new CompatibleModelMetadataDirectory( $config_a ) );
		$key_b     = $ref->invoke( new CompatibleModelMetadataDirectory( $config_b ) );
		$key_slot2 = $ref->invoke( new CompatibleModelMetadataDirectory( $config_slot2 ) );

		$this->assertNotSame( $key_a, $key_b );
		$this->assertNotSame( $key_a, $key_slot2 );
	}

	public function test_falls_back_to_manual_models_when_models_endpoint_returns_404(): void {
		$config = EndpointConfig::from_array(
			array(
				'slot'          => 1,
				'id'            => 'custom-proxy',
				'name'          => 'Custom Proxy',
				'base_url'      => 'https://proxy.example.com/v1',
				'manual_models' => array(
					'text'      => array( 'custom-llm-v1' ),
					'image'     => array(),
					'embedding' => array(),
				),
			)
		);

		$transporter = Mockery::mock( HttpTransporterInterface::class );
		$transporter->shouldReceive( 'send' )
			->once()
			->andReturn( new Response( 404, array(), '{"error":"Not found"}' ) );

		$dir = new CompatibleModelMetadataDirectory( $config );
		$dir->setHttpTransporter( $transporter );
		$dir->setRequestAuthentication( new OptionalApiKeyAuthentication( 'key_123' ) );

		$models = $dir->listModelMetadata();
		$this->assertCount( 1, $models );
		$this->assertSame( 'custom-llm-v1', $models[0]->getId() );
	}

	public function test_does_not_swallow_401_unauthorized_even_when_manual_models_exist(): void {
		$config = EndpointConfig::from_array(
			array(
				'slot'          => 1,
				'id'            => 'token-harbor',
				'name'          => 'Token Harbor',
				'base_url'      => 'https://tokenharbor.ai/v1',
				'manual_models' => array(
					'text'      => array( 'gpt-4o' ),
					'image'     => array(),
					'embedding' => array(),
				),
			)
		);

		$transporter = Mockery::mock( HttpTransporterInterface::class );
		$transporter->shouldReceive( 'send' )
			->once()
			->andReturn( new Response( 401, array(), '{"error":{"message":"Invalid API key"}}' ) );

		$dir = new CompatibleModelMetadataDirectory( $config );
		$dir->setHttpTransporter( $transporter );
		$dir->setRequestAuthentication( new OptionalApiKeyAuthentication( 'bad_key' ) );

		$this->expectException( ClientException::class );
		$dir->listModelMetadata();
	}
}
