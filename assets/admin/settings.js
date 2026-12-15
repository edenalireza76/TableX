/* Tablix settings page — everything saved via REST (AJAX), no page reloads. */
(function () {
	'use strict';
	var cfg = window.TablixEditor || {};
	var root = document.getElementById('tablix-settings');
	if (!root) { return; }
	var D = window.TablixDesignStudio;

	function api(path, method, body) {
		return fetch(cfg.root + path, {
			method: method || 'GET', credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' },
			body: body ? JSON.stringify(body) : undefined
		}).then(function (res) { return res.json().catch(function () { return {}; }).then(function (data) { return { ok: res.ok, status: res.status, data: data }; }); });
	}
	function ref(n) { return root.querySelector('[data-ref="' + n + '"]'); }
	function flash(text, ok) {
		var s = ref('status');
		s.textContent = text;
		s.className = 'tx-settings-status ' + (ok ? 'is-ok' : 'is-error');
	}
	var save = D.debounce(function (patch) {
		flash('Saving…', true);
		api('settings', 'PUT', patch).then(function (r) { flash(r.ok ? 'Settings saved ✓' : (r.data.message || 'Error'), r.ok); });
	}, 600);

	var design = null;
	var preview = D.debounce(function () {
		api('design/sample', 'POST', { design: design }).then(function (r) { if (r.ok) { ref('preview').innerHTML = r.data.html; } });
	}, 200);

	function load() {
		Promise.all([api('settings'), api('design/schema'), api('design/preset-previews')]).then(function (res) {
			if (!res[0].ok) { flash(res[0].data.message || 'Error', false); return; }
			var st = res[0].data;
			design = st.design_defaults;
			Array.prototype.forEach.call(root.querySelectorAll('[data-opt]'), function (input) {
				var k = input.getAttribute('data-opt');
				if (input.type === 'checkbox') { input.checked = !!st[k]; } else { input.value = st[k]; }
			});
			D.mount(ref('studio'), {
				schema: res[1].data, previews: res[2].data, value: design, allowSitePreset: false, api: api,
				reload: load,
				onChange: function (v) { design = v; preview(); save({ design_defaults: v }); }
			});
			preview();
		});
	}
	Array.prototype.forEach.call(root.querySelectorAll('[data-opt]'), function (input) {
		input.addEventListener('change', function () {
			var patch = {};
			patch[input.getAttribute('data-opt')] = input.type === 'checkbox' ? input.checked : parseInt(input.value, 10);
			save(patch);
		});
	});
	Array.prototype.forEach.call(root.querySelectorAll('[data-device]'), function (b) {
		b.addEventListener('click', function () {
			Array.prototype.forEach.call(root.querySelectorAll('[data-device]'), function (x) { x.classList.toggle('is-active', x === b); });
			ref('preview').style.width = b.getAttribute('data-device');
		});
	});
	load();
})();
