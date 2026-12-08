(function () {
	'use strict';

	var root = document.querySelector('.eosite-mcp-studio');
	if (!root) {
		return;
	}

	var cfg = typeof EOSITE_MCP_ADMIN !== 'undefined' ? EOSITE_MCP_ADMIN : null;
	var toast = document.getElementById('eosite-mcp-toast');

	function showToast(msg) {
		if (!toast || !msg) {
			return;
		}
		toast.textContent = msg;
		toast.classList.add('is-visible');
		setTimeout(function () {
			toast.classList.remove('is-visible');
		}, 3200);
	}

	if (toast && toast.classList.contains('is-visible') && toast.textContent.trim()) {
		setTimeout(function () {
			toast.classList.remove('is-visible');
		}, 3400);
	}

	var tabs = Array.prototype.slice.call(root.querySelectorAll('.eosite-mcp-tab'));
	var panes = Array.prototype.slice.call(root.querySelectorAll('.eosite-mcp-tab-pane'));

	function activateTab(btn) {
		var target = btn.getAttribute('data-tab');
		tabs.forEach(function (t) {
			var active = t === btn;
			t.classList.toggle('is-active', active);
			t.setAttribute('aria-selected', active ? 'true' : 'false');
		});
		panes.forEach(function (p) {
			p.classList.toggle('is-active', p.getAttribute('data-pane') === target);
		});
	}

	tabs.forEach(function (btn, idx) {
		btn.addEventListener('click', function () {
			activateTab(btn);
		});
		btn.addEventListener('keydown', function (ev) {
			if (ev.key === 'ArrowRight') {
				var next = tabs[(idx + 1) % tabs.length];
				next.focus();
				activateTab(next);
			} else if (ev.key === 'ArrowLeft') {
				var prev = tabs[(idx - 1 + tabs.length) % tabs.length];
				prev.focus();
				activateTab(prev);
			}
		});
	});

	root.querySelectorAll('.eosite-mcp-copy-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			if (!navigator.clipboard) {
				return;
			}
			var targetId = btn.getAttribute('data-copy-target');
			var el = targetId ? document.getElementById(targetId) : null;
			var text = el ? el.textContent : (btn.getAttribute('data-text') || '');
			navigator.clipboard.writeText(text).then(function () {
				showToast(cfg ? cfg.i18n.copied : 'Copied.');
			});
		});
	});

	var toolSelect = document.getElementById('eosite-mcp-tool-select');
	var argInput = document.getElementById('eosite-mcp-arg-input');
	var runBtn = document.getElementById('eosite-mcp-run-btn');
	var outPre = document.getElementById('eosite-mcp-output');
	var latencyEl = document.getElementById('eosite-mcp-latency');

	function buildRpcPayload() {
		var mode = toolSelect ? toolSelect.value : 'tools/list';
		var rawArg = argInput ? argInput.value.trim() : '';

		if (mode === 'initialize') {
			return { jsonrpc: '2.0', id: 1, method: 'initialize' };
		}
		if (mode === 'tools/list') {
			return { jsonrpc: '2.0', id: 1, method: 'tools/list' };
		}
		if (mode === 'get_page_markdown') {
			var args = {};
			if (/^\d+$/.test(rawArg)) {
				args.post_id = parseInt(rawArg, 10);
			} else {
				args.url = rawArg || window.location.origin + '/';
			}
			return { jsonrpc: '2.0', id: 2, method: 'tools/call', params: { name: 'get_page_markdown', arguments: args } };
		}
		if (mode === 'list_site_topics') {
			return { jsonrpc: '2.0', id: 3, method: 'tools/call', params: { name: 'list_site_topics', arguments: { taxonomy: rawArg || 'category', limit: 12 } } };
		}
		if (mode === 'get_woocommerce_catalog') {
			return { jsonrpc: '2.0', id: 4, method: 'tools/call', params: { name: 'get_woocommerce_catalog', arguments: { query: rawArg, limit: 8 } } };
		}
		return { jsonrpc: '2.0', id: 5, method: 'tools/call', params: { name: 'search_site_content', arguments: { query: rawArg || 'WordPress', limit: 8 } } };
	}

	if (runBtn && outPre && cfg) {
		runBtn.addEventListener('click', async function () {
			outPre.textContent = cfg.i18n.running;
			if (latencyEl) {
				latencyEl.textContent = '...';
			}
			try {
				var res = await fetch(cfg.restRoot + 'admin/mcp-test', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cfg.nonce
					},
					body: JSON.stringify(buildRpcPayload())
				});
				var data = await res.json();
				if (latencyEl && typeof data.duration_ms !== 'undefined') {
					latencyEl.textContent = data.duration_ms + ' ms';
				}
				outPre.textContent = JSON.stringify(data.rpc || data, null, 2);
			} catch (err) {
				if (latencyEl) {
					latencyEl.textContent = 'Error';
				}
				outPre.textContent = cfg.i18n.errorPrefix + ' ' + err.message;
			}
		});
	}

	var previewPre = document.getElementById('eosite-mcp-llms-preview');
	var viewShortBtn = document.getElementById('eosite-mcp-view-short');
	var viewFullBtn = document.getElementById('eosite-mcp-view-full');
	var rebuildBtn = document.getElementById('eosite-mcp-rebuild-btn');

	if (previewPre && viewShortBtn && viewFullBtn) {
		viewShortBtn.addEventListener('click', function () {
			viewShortBtn.classList.add('is-active');
			viewFullBtn.classList.remove('is-active');
			previewPre.textContent = previewPre.getAttribute('data-short') || '';
		});
		viewFullBtn.addEventListener('click', function () {
			viewFullBtn.classList.add('is-active');
			viewShortBtn.classList.remove('is-active');
			previewPre.textContent = previewPre.getAttribute('data-full') || '';
		});
	}

	if (rebuildBtn && previewPre && cfg) {
		rebuildBtn.addEventListener('click', async function () {
			rebuildBtn.disabled = true;
			try {
				var res = await fetch(cfg.restRoot + 'admin/purge-cache', {
					method: 'POST',
					headers: { 'X-WP-Nonce': cfg.nonce }
				});
				var data = await res.json();
				if (data.short) {
					previewPre.setAttribute('data-short', data.short);
					previewPre.setAttribute('data-full', data.full || data.short);
					var isFull = viewFullBtn && viewFullBtn.classList.contains('is-active');
					previewPre.textContent = isFull ? (data.full || data.short) : data.short;
					var bytesEl = document.getElementById('eosite-mcp-kpi-bytes');
					if (bytesEl && typeof data.bytes === 'number') {
						bytesEl.textContent = (data.bytes / 1024).toFixed(1);
						var unitSpan = document.createElement('span');
						unitSpan.textContent = ' KB';
						bytesEl.appendChild(unitSpan);
					}
					showToast(cfg.i18n.rebuilt);
				}
			} finally {
				rebuildBtn.disabled = false;
			}
		});
	}

	var resetBotsBtn = document.getElementById('eosite-mcp-reset-bots-btn');
	if (resetBotsBtn && cfg) {
		resetBotsBtn.addEventListener('click', async function () {
			if (!window.confirm(cfg.i18n.confirmReset)) {
				return;
			}
			await fetch(cfg.restRoot + 'admin/reset-bots', {
				method: 'POST',
				headers: { 'X-WP-Nonce': cfg.nonce }
			});
			var kpiBots = document.getElementById('eosite-mcp-kpi-bots');
			if (kpiBots) {
				kpiBots.textContent = '0';
			}
			root.querySelectorAll('#eosite-mcp-bot-bars strong').forEach(function (el) {
				el.textContent = '0';
			});
			root.querySelectorAll('.eosite-mcp-bar-fill').forEach(function (el) {
				el.style.width = '0%';
			});
			showToast(cfg.i18n.botsCleared);
		});
	}
})();
