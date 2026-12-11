<?php
/**
 * Unit tests for SSRF-safe LocalHostGuard.
 *
 * @package OpenBridgeAiConnector
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Tests\Unit;

use OpenBridgeAiConnector\Config\EndpointStore;
use OpenBridgeAiConnector\Http\LocalHostGuard;
use OpenBridgeAiConnector\Tests\TestCase;

final class LocalHostGuardTest extends TestCase {

	public function test_allows_only_configured_local_server_origin(): void {
		EndpointStore::save_slot(
			1,
			array(
				'name'          => 'Ollama',
				'id'            => 'ollama-local',
				'base_url'      => 'http://localhost:11434/v1',
				'provider_type' => 'server',
				'enabled'       => true,
			)
		);

		$this->assertTrue(
			LocalHostGuard::allow_configured_local_servers( false, 'localhost', 'http://localhost:11434/v1/chat/completions' )
		);

		// Different port on localhost must stay blocked.
		$this->assertFalse(
			LocalHostGuard::allow_configured_local_servers( false, 'localhost', 'http://localhost:6379/' )
		);

		// Arbitrary internal IP must stay blocked.
		$this->assertFalse(
			LocalHostGuard::allow_configured_local_servers( false, '169.254.169.254', 'http://169.254.169.254/latest/meta-data/' )
		);
	}
}
