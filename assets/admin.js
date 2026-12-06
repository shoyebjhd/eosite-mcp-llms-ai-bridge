(function () {
	'use strict';
	var root = document.querySelector('.ab-studio');
	if (!root) return;

	var toast = document.getElementById('ab-toast');
	function showToast(msg) {
		if (!toast) return;
		toast.textContent = msg;
		toast.classList.add('is-visible');
		setTimeout(function () { toast.classList.remove('is-visible'); }, 3200);
	}
	if (toast && toast.classList.contains('is-visible') && toast.textContent.trim()) {
		setTimeout(function () { toast.classList.remove('is-visible'); }, 3400);
	}

	root.querySelectorAll('.ab-tab').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var target = btn.getAttribute('data-tab');
			root.querySelectorAll('.ab-tab').forEach(function (t) { t.classList.toggle('is-active', t === btn); });
			root.querySelectorAll('.ab-tab-pane').forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-pane') === target); });
		});
	});

	root.querySelectorAll('.ab-copy-btn').forEach(function (b) {
		b.addEventListener('click', function () {
			if (!navigator.clipboard) return;
			navigator.clipboard.writeText(b.getAttribute('data-text') || '').then(function () {
				showToast(typeof ABRIDGE_DATA !== 'undefined' ? ABRIDGE_DATA.copied : 'Copied!');
			});
		});
	});

	var out = document.getElementById('ab-mcp-output');
	var listBtn = document.getElementById('ab-run-tools-list');
	var searchBtn = document.getElementById('ab-run-search');
	var qIn = document.getElementById('ab-mcp-query');

	async function callMcp(payload) {
		if (!out || typeof ABRIDGE_DATA === 'undefined') return;
		out.textContent = 'Sending MCP JSON-RPC request...';
		try {
			var r = await fetch(ABRIDGE_DATA.mcpUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify(payload)
			});
			var data = await r.json();
			out.textContent = JSON.stringify(data, null, 2);
		} catch (err) {
			out.textContent = 'Error: ' + err.message;
		}
	}

	if (listBtn) listBtn.addEventListener('click', function () { callMcp({ jsonrpc: '2.0', id: 1, method: 'tools/list' }); });
	if (searchBtn) searchBtn.addEventListener('click', function () {
		callMcp({ jsonrpc: '2.0', id: 2, method: 'tools/call', params: { name: 'search_site_content', arguments: { query: (qIn && qIn.value) || 'WordPress' } } });
	});
})();
