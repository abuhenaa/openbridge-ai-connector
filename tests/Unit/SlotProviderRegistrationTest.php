<?php
/**
 * Unit tests for registering multiple simultaneous provider slots into WordPress's ProviderRegistry.
 *
 * @package OpenBridgeAiConnector
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Tests\Unit;

use Mockery;
use OpenBridgeAiConnector\Config\EndpointStore;
use OpenBridgeAiConnector\Provider\ProviderRegistrar;
use OpenBridgeAiConnector\Provider\Slot1Provider;
use OpenBridgeAiConnector\Provider\Slot2Provider;
use OpenBridgeAiConnector\Tests\TestCase;
use WordPress\AiClient\Providers\Http\Contracts\HttpTransporterInterface;
use WordPress\AiClient\Providers\ProviderRegistry;

final class SlotProviderRegistrationTest extends TestCase {

	public function test_registers_multiple_simultaneous_slots_with_independent_metadata(): void {
		EndpointStore::save_slot(
			1,
			array(
				'preset'           => 'token-harbor',
				'name'             => 'Token Harbor',
				'id'               => 'token-harbor',
				'base_url'         => 'https://tokenharbor.ai/v1',
				'provider_type'    => 'cloud',
				'requires_api_key' => true,
				'enabled'          => true,
			)
		);

		EndpointStore::save_slot(
			2,
			array(
				'preset'           => 'ollama',
				'name'             => 'Ollama Local',
				'id'               => 'ollama-local',
				'base_url'         => 'http://localhost:11434/v1',
				'provider_type'    => 'server',
				'requires_api_key' => false,
				'enabled'          => true,
			)
		);

		EndpointStore::save_slot(
			3,
			array(
				'preset'        => 'groq',
				'name'          => 'Disabled Groq',
				'id'            => 'groq-disabled',
				'base_url'      => 'https://api.groq.com/openai/v1',
				'provider_type' => 'cloud',
				'enabled'       => false,
			)
		);

		$registry = new ProviderRegistry();
		$registry->setHttpTransporter( Mockery::mock( HttpTransporterInterface::class ) );

		ProviderRegistrar::register_all( $registry );

		$this->assertTrue( $registry->hasProvider( 'token-harbor' ) );
		$this->assertTrue( $registry->hasProvider( 'ollama-local' ) );
		$this->assertFalse( $registry->hasProvider( 'groq-disabled' ) );

		$this->assertSame( Slot1Provider::class, $registry->getProviderClassName( 'token-harbor' ) );
		$this->assertSame( Slot2Provider::class, $registry->getProviderClassName( 'ollama-local' ) );

		$this->assertSame( 'https://tokenharbor.ai/v1/chat/completions', Slot1Provider::url( 'chat/completions' ) );
		$this->assertSame( 'http://localhost:11434/v1/models', Slot2Provider::url( 'models' ) );

		$this->assertTrue( Slot1Provider::metadata()->getAuthenticationMethod()?->isApiKey() );
		$this->assertNull( Slot2Provider::metadata()->getAuthenticationMethod() );
	}
}
