( function () {
	'use strict';

	const config = window.openbridgeAdminData || {};
	const apiFetch = window.wp && window.wp.apiFetch;
	const { __, sprintf } = ( window.wp && window.wp.i18n ) || {
		__: ( text ) => text,
		sprintf: ( text ) => text,
	};

	let endpoints = Array.isArray( config.endpoints ) ? config.endpoints : [];
	const presets = Array.isArray( config.presets ) ? config.presets : [];
	const maxSlots = Number( config.maxSlots || 5 );
	const restPath = config.restPath || '/openbridge-ai-connector/v1/endpoints';

	let activePreset = 'custom';
	let clearKeyRequested = false;

	const elList = document.getElementById( 'openbridge-endpoint-list' );
	const elCounter = document.getElementById( 'openbridge-slot-counter' );
	const elAddBtn = document.getElementById( 'openbridge-add-btn' );
	const elNotice = document.getElementById( 'openbridge-notice' );
	const elEditorPanel = document.getElementById( 'openbridge-editor-panel' );
	const elEditorHeading = document.getElementById( 'openbridge-editor-heading' );
	const elCloseEditor = document.getElementById( 'openbridge-close-editor' );
	const elForm = document.getElementById( 'openbridge-endpoint-form' );
	const elPresets = document.getElementById( 'openbridge-presets' );
	const elTestBtn = document.getElementById( 'openbridge-test-btn' );
	const elSaveBtn = document.getElementById( 'openbridge-save-btn' );
	const elTestResult = document.getElementById( 'openbridge-test-result' );
	const elModelsDetails = document.getElementById( 'openbridge-models-details' );
	const elClearKeyBtn = document.getElementById( 'openbridge-clear-key-btn' );
	const elApiKeyHelp = document.getElementById( 'openbridge-api-key-help' );

	const fields = {
		slot: document.getElementById( 'openbridge-slot' ),
		name: document.getElementById( 'openbridge-name' ),
		id: document.getElementById( 'openbridge-id' ),
		baseUrl: document.getElementById( 'openbridge-base-url' ),
		providerType: document.getElementById( 'openbridge-provider-type' ),
		credentialsUrl: document.getElementById( 'openbridge-credentials-url' ),
		description: document.getElementById( 'openbridge-description' ),
		requiresApiKey: document.getElementById( 'openbridge-requires-api-key' ),
		supportsVision: document.getElementById( 'openbridge-supports-vision' ),
		enabled: document.getElementById( 'openbridge-enabled' ),
		apiKey: document.getElementById( 'openbridge-api-key' ),
		manualText: document.getElementById( 'openbridge-manual-text' ),
		manualImage: document.getElementById( 'openbridge-manual-image' ),
		manualEmbedding: document.getElementById( 'openbridge-manual-embedding' ),
	};

	if ( ! elList || ! elForm || ! apiFetch ) {
		return;
	}

	function escapeHtml( value ) {
		const div = document.createElement( 'div' );
		div.textContent = String( value ?? '' );
		return div.innerHTML;
	}

	function showNotice( message, type = 'success' ) {
		elNotice.textContent = message;
		elNotice.className = 'openbridge-notice ' + ( type === 'error' ? 'is-error' : 'is-success' );
		elNotice.hidden = false;
	}

	function hideNotice() {
		elNotice.hidden = true;
		elNotice.textContent = '';
	}

	function findNextFreeSlot() {
		const used = new Set( endpoints.map( ( item ) => Number( item.slot ) ) );
		for ( let i = 1; i <= maxSlots; i++ ) {
			if ( ! used.has( i ) ) {
				return i;
			}
		}
		return null;
	}

	function renderList() {
		elCounter.textContent = sprintf(
			/* translators: 1: active slot count, 2: maximum slot count */
			__( '%1$d of %2$d slots configured', 'openbridge-ai-connector' ),
			endpoints.length,
			maxSlots
		);

		const nextSlot = findNextFreeSlot();
		elAddBtn.disabled = nextSlot === null;

		if ( endpoints.length === 0 ) {
			elList.innerHTML =
				'<div class="openbridge-empty">' +
				'<p><strong>' + escapeHtml( __( 'No OpenAI-compatible endpoints configured yet.', 'openbridge-ai-connector' ) ) + '</strong></p>' +
				'<p class="openbridge-muted">' + escapeHtml( __( 'Click "+ Add Endpoint" to connect Token Harbor, OpenRouter, Groq, DeepSeek, Ollama, or any custom /v1 API.', 'openbridge-ai-connector' ) ) + '</p>' +
				'</div>';
			return;
		}

		elList.innerHTML = endpoints
			.slice()
			.sort( ( a, b ) => Number( a.slot ) - Number( b.slot ) )
			.map( ( ep ) => {
				let badgeClass = 'is-off';
				let badgeLabel = __( 'Disabled', 'openbridge-ai-connector' );
				if ( ep.enabled ) {
					if ( ep.is_ready ) {
						badgeClass = 'is-ready';
						badgeLabel = ep.requires_api_key
							? __( 'Ready (API Key Set)', 'openbridge-ai-connector' )
							: __( 'Ready (Keyless)', 'openbridge-ai-connector' );
					} else {
						badgeClass = 'is-warn';
						badgeLabel = __( 'Needs API Key', 'openbridge-ai-connector' );
					}
				}

				const keyInfo = ep.api_key && ep.api_key.has_key
					? sprintf(
						/* translators: 1: masked key, 2: key source */
						__( 'Key: %1$s (%2$s)', 'openbridge-ai-connector' ),
						ep.api_key.masked,
						ep.api_key.source
					)
					: ( ep.requires_api_key
						? __( 'No API key saved yet', 'openbridge-ai-connector' )
						: __( 'No API key required', 'openbridge-ai-connector' ) );

				return (
					'<div class="openbridge-endpoint-card" data-slot="' + Number( ep.slot ) + '">' +
						'<div class="openbridge-endpoint-meta">' +
							'<h3>' +
								'<span class="openbridge-badge is-slot">Slot ' + Number( ep.slot ) + '</span>' +
								escapeHtml( ep.name ) +
								' <span class="openbridge-badge ' + badgeClass + '">' + escapeHtml( badgeLabel ) + '</span>' +
							'</h3>' +
							'<div class="openbridge-endpoint-url">' + escapeHtml( ep.base_url ) + '</div>' +
							'<div class="openbridge-endpoint-sub">' +
								'ID: <code>' + escapeHtml( ep.id ) + '</code> &middot; ' +
								escapeHtml( keyInfo ) +
							'</div>' +
						'</div>' +
						'<div class="openbridge-endpoint-actions">' +
							'<button type="button" class="button" data-action="edit" data-slot="' + Number( ep.slot ) + '">' + escapeHtml( __( 'Edit', 'openbridge-ai-connector' ) ) + '</button>' +
							'<button type="button" class="button button-link-delete" data-action="delete" data-slot="' + Number( ep.slot ) + '">' + escapeHtml( __( 'Delete', 'openbridge-ai-connector' ) ) + '</button>' +
						'</div>' +
					'</div>'
				);
			} )
			.join( '' );
	}

	function renderPresets() {
		elPresets.innerHTML = presets
			.map( ( preset ) => {
				const isActive = preset.key === activePreset ? ' is-active' : '';
				return (
					'<button type="button" class="openbridge-preset-btn' + isActive + '" data-preset="' + escapeHtml( preset.key ) + '">' +
						escapeHtml( preset.name || __( 'Custom', 'openbridge-ai-connector' ) ) +
					'</button>'
				);
			} )
			.join( '' );
	}

	function applyPreset( presetKey ) {
		const preset = presets.find( ( item ) => item.key === presetKey );
		if ( ! preset ) {
			return;
		}
		activePreset = preset.key;
		renderPresets();

		if ( preset.key !== 'custom' ) {
			fields.name.value = preset.name || '';
			fields.id.value = preset.id || '';
			fields.baseUrl.value = preset.base_url || '';
			fields.providerType.value = preset.provider_type || 'cloud';
			fields.credentialsUrl.value = preset.credentials_url || '';
			fields.description.value = preset.description || '';
			fields.requiresApiKey.checked = Boolean( preset.requires_api_key );
			fields.supportsVision.checked = Boolean( preset.supports_vision );
		}

		if ( preset.key_placeholder ) {
			fields.apiKey.placeholder = preset.key_placeholder;
		}
	}

	function openEditor( slot, existing = null ) {
		hideNotice();
		elTestResult.hidden = true;
		elTestResult.innerHTML = '';
		clearKeyRequested = false;

		fields.slot.value = String( slot );
		fields.apiKey.value = '';
		fields.apiKey.disabled = false;
		elClearKeyBtn.hidden = true;

		if ( existing ) {
			elEditorHeading.textContent = sprintf(
				/* translators: 1: slot number, 2: endpoint name */
				__( 'Edit Slot %1$d — %2$s', 'openbridge-ai-connector' ),
				slot,
				existing.name
			);
			activePreset = existing.preset || 'custom';
			fields.name.value = existing.name || '';
			fields.id.value = existing.id || '';
			fields.baseUrl.value = existing.base_url || '';
			fields.providerType.value = existing.provider_type || 'cloud';
			fields.credentialsUrl.value = existing.credentials_url || '';
			fields.description.value = existing.description || '';
			fields.requiresApiKey.checked = Boolean( existing.requires_api_key );
			fields.supportsVision.checked = Boolean( existing.supports_vision );
			fields.enabled.checked = Boolean( existing.enabled );

			const manual = existing.manual_models || {};
			fields.manualText.value = ( manual.text || [] ).join( ', ' );
			fields.manualImage.value = ( manual.image || [] ).join( ', ' );
			fields.manualEmbedding.value = ( manual.embedding || [] ).join( ', ' );
			if ( elModelsDetails ) {
				elModelsDetails.open = Boolean(
					( manual.text && manual.text.length ) ||
					( manual.image && manual.image.length ) ||
					( manual.embedding && manual.embedding.length )
				);
			}

			const keyInfo = existing.api_key || {};
			if ( keyInfo.source === 'env' || keyInfo.source === 'constant' ) {
				fields.apiKey.disabled = true;
				fields.apiKey.placeholder = keyInfo.masked || '••••••••••••••••';
				elApiKeyHelp.textContent = sprintf(
					/* translators: 1: env/constant name, 2: source type */
					__( 'Configured via %1$s (%2$s). Update or unset it in your environment/wp-config.php to manage it here.', 'openbridge-ai-connector' ),
					keyInfo.env_name || '',
					keyInfo.source
				);
			} else if ( keyInfo.has_key ) {
				fields.apiKey.placeholder = keyInfo.masked || '••••••••••••••••';
				elClearKeyBtn.hidden = false;
				elApiKeyHelp.textContent = sprintf(
					/* translators: %s: masked key */
					__( 'A key is saved (%s) and synced with Settings → Connectors. Leave blank to keep it, or enter a new key to replace it.', 'openbridge-ai-connector' ),
					keyInfo.masked || ''
				);
			} else {
				fields.apiKey.placeholder = 'thk_live_...';
				elApiKeyHelp.textContent = sprintf(
					/* translators: %s: env variable name */
					__( 'Stored in WordPress native Connectors option (or set %s as an environment variable / constant).', 'openbridge-ai-connector' ),
					keyInfo.env_name || 'PROVIDER_API_KEY'
				);
			}
		} else {
			elEditorHeading.textContent = sprintf(
				/* translators: %d: slot number */
				__( 'Add Endpoint (Slot %d)', 'openbridge-ai-connector' ),
				slot
			);
			activePreset = 'token-harbor';
			fields.enabled.checked = true;
			fields.manualText.value = '';
			fields.manualImage.value = '';
			fields.manualEmbedding.value = '';
			applyPreset( 'token-harbor' );
			elApiKeyHelp.textContent = __( 'Stored securely in WordPress Connectors settings and synced automatically.', 'openbridge-ai-connector' );
		}

		renderPresets();
		elEditorPanel.hidden = false;
		elEditorPanel.scrollIntoView( { behavior: 'smooth', block: 'start' } );
	}

	function closeEditor() {
		elEditorPanel.hidden = true;
	}

	function collectFormPayload() {
		return {
			slot: Number( fields.slot.value ),
			preset: activePreset,
			name: fields.name.value.trim(),
			id: fields.id.value.trim(),
			base_url: fields.baseUrl.value.trim(),
			provider_type: fields.providerType.value,
			credentials_url: fields.credentialsUrl.value.trim(),
			description: fields.description.value.trim(),
			requires_api_key: fields.requiresApiKey.checked,
			supports_vision: fields.supportsVision.checked,
			enabled: fields.enabled.checked,
			api_key: fields.apiKey.disabled ? '' : fields.apiKey.value.trim(),
			clear_api_key: clearKeyRequested,
			manual_models: {
				text: fields.manualText.value,
				image: fields.manualImage.value,
				embedding: fields.manualEmbedding.value,
			},
		};
	}

	async function refreshEndpoints() {
		const res = await apiFetch( { path: restPath } );
		endpoints = Array.isArray( res.endpoints ) ? res.endpoints : [];
		renderList();
	}

	elAddBtn.addEventListener( 'click', () => {
		const nextSlot = findNextFreeSlot();
		if ( nextSlot !== null ) {
			openEditor( nextSlot, null );
		}
	} );

	elCloseEditor.addEventListener( 'click', closeEditor );

	elPresets.addEventListener( 'click', ( event ) => {
		const btn = event.target.closest( '[data-preset]' );
		if ( btn ) {
			applyPreset( btn.getAttribute( 'data-preset' ) );
		}
	} );

	elClearKeyBtn.addEventListener( 'click', () => {
		clearKeyRequested = true;
		fields.apiKey.value = '';
		fields.apiKey.placeholder = __( 'Will be removed on save', 'openbridge-ai-connector' );
		elClearKeyBtn.hidden = true;
		elApiKeyHelp.textContent = __( 'Saved API key will be deleted when you click Save Endpoint.', 'openbridge-ai-connector' );
	} );

	elList.addEventListener( 'click', async ( event ) => {
		const btn = event.target.closest( '[data-action]' );
		if ( ! btn ) {
			return;
		}
		const action = btn.getAttribute( 'data-action' );
		const slot = Number( btn.getAttribute( 'data-slot' ) );
		const target = endpoints.find( ( item ) => Number( item.slot ) === slot );

		if ( action === 'edit' && target ) {
			openEditor( slot, target );
			return;
		}

		if ( action === 'delete' && target ) {
			const confirmed = window.confirm(
				sprintf(
					/* translators: %s: endpoint name */
					__( 'Delete endpoint "%s" and remove its saved API key?', 'openbridge-ai-connector' ),
					target.name
				)
			);
			if ( ! confirmed ) {
				return;
			}
			try {
				await apiFetch( {
					path: restPath + '/' + slot,
					method: 'DELETE',
				} );
				if ( ! elEditorPanel.hidden && Number( fields.slot.value ) === slot ) {
					closeEditor();
				}
				await refreshEndpoints();
				showNotice( __( 'Endpoint deleted.', 'openbridge-ai-connector' ), 'success' );
			} catch ( err ) {
				showNotice( err && err.message ? err.message : __( 'Failed to delete endpoint.', 'openbridge-ai-connector' ), 'error' );
			}
		}
	} );

	elTestBtn.addEventListener( 'click', async () => {
		const payload = collectFormPayload();
		elTestBtn.disabled = true;
		elTestResult.hidden = false;
		elTestResult.className = 'openbridge-test-result';
		elTestResult.textContent = __( 'Testing connection and querying /models…', 'openbridge-ai-connector' );

		try {
			const res = await apiFetch( {
				path: restPath + '/test',
				method: 'POST',
				data: {
					slot: payload.slot,
					base_url: payload.base_url,
					provider_type: payload.provider_type,
					api_key: payload.api_key,
				},
			} );

			elTestResult.className = 'openbridge-test-result ' + ( res.ok ? 'is-ok' : 'is-fail' );

			let html = '<strong>' + escapeHtml( res.message || '' ) + '</strong>';
			if ( res.ok && res.counts ) {
				html +=
					'<div style="margin-top:6px;">' +
					escapeHtml(
						sprintf(
							/* translators: 1: text count, 2: image count, 3: embedding count */
							__( 'Text/Chat: %1$d  |  Image: %2$d  |  Embeddings: %3$d', 'openbridge-ai-connector' ),
							res.counts.text || 0,
							res.counts.image || 0,
							res.counts.embedding || 0
						)
					) +
					'</div>';

				const textModels = ( res.models && res.models.text ) || [];
				const imageModels = ( res.models && res.models.image ) || [];
				const embeddingModels = ( res.models && res.models.embedding ) || [];

				const renderChipGroup = ( kind, list ) =>
					list.slice( 0, 18 ).map( ( id ) =>
						'<button type="button" class="openbridge-model-chip" data-pin-kind="' + kind + '" data-pin-model="' + escapeHtml( id ) + '" title="' + escapeHtml( __( 'Click to add to Allowed Model IDs', 'openbridge-ai-connector' ) ) + '">+ ' + escapeHtml( id ) + '</button>'
					).join( '' );

				const chipsHtml = renderChipGroup( 'text', textModels ) +
					renderChipGroup( 'image', imageModels.slice( 0, 6 ) ) +
					renderChipGroup( 'embedding', embeddingModels.slice( 0, 6 ) );

				if ( chipsHtml ) {
					html += '<div class="openbridge-muted" style="margin-top:8px;">' +
						escapeHtml( __( 'Click any model below to pin it into Allowed Model IDs:', 'openbridge-ai-connector' ) ) +
						'</div>' +
						'<div class="openbridge-model-chips">' + chipsHtml + '</div>';
				}
			}

			elTestResult.innerHTML = html;
		} catch ( err ) {
			elTestResult.className = 'openbridge-test-result is-fail';
			elTestResult.textContent = err && err.message ? err.message : __( 'Connection test failed.', 'openbridge-ai-connector' );
		} finally {
			elTestBtn.disabled = false;
		}
	} );

	elTestResult.addEventListener( 'click', ( event ) => {
		const chip = event.target.closest( '[data-pin-model]' );
		if ( ! chip ) {
			return;
		}
		const kind = chip.getAttribute( 'data-pin-kind' );
		const modelId = chip.getAttribute( 'data-pin-model' );
		const targetField = kind === 'image'
			? fields.manualImage
			: ( kind === 'embedding' ? fields.manualEmbedding : fields.manualText );

		if ( ! targetField || ! modelId ) {
			return;
		}

		const current = targetField.value
			.split( /[\r\n,]+/ )
			.map( ( item ) => item.trim() )
			.filter( Boolean );

		if ( ! current.includes( modelId ) ) {
			current.push( modelId );
			targetField.value = current.join( ', ' );
		}

		if ( elModelsDetails ) {
			elModelsDetails.open = true;
		}
		chip.classList.add( 'is-pinned' );
	} );

	elForm.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		hideNotice();

		const payload = collectFormPayload();
		elSaveBtn.disabled = true;

		try {
			const res = await apiFetch( {
				path: restPath + '/' + payload.slot,
				method: 'POST',
				data: payload,
			} );
			await refreshEndpoints();
			closeEditor();
			showNotice( res.message || __( 'Endpoint saved.', 'openbridge-ai-connector' ), 'success' );
		} catch ( err ) {
			showNotice( err && err.message ? err.message : __( 'Failed to save endpoint.', 'openbridge-ai-connector' ), 'error' );
		} finally {
			elSaveBtn.disabled = false;
		}
	} );

	renderList();
	renderPresets();
} )();
