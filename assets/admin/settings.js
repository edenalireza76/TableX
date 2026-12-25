/* TableX settings page: every change is saved via the REST API (AJAX). */
(function () {
	'use strict';
	var cfg = window.TableXEditor || {};
	var root = document.getElementById('tablex-settings');
	if (!root) { return; }
	var D = window.TableXDesignStudio;
	var i18n = window.wp && window.wp.i18n;
	var __ = i18n ? i18n.__ : function (s) { return s; };
	var sprintf = i18n ? i18n.sprintf : function (s) { var a = arguments, i = 1; return s.replace(/%(\d\$)?[sd]/g, function () { return a[i++]; }); };

	/** REST URL that works with pretty and plain permalinks and asks for the user's language. */
	function restUrl(path) {
		var u = cfg.root + path, i = u.indexOf('?');
		if (i !== -1) { u = u.slice(0, i + 1) + u.slice(i + 1).replace(/\?/g, '&'); }
		return u + (u.indexOf('?') === -1 ? '?' : '&') + '_locale=user';
	}
	/** Inject the custom CSS that came with a preview (custom CSS is never printed inside table markup). */
	function previewCss(css) {
		var tag = document.getElementById('tbx-preview-css');
		if (!tag) { tag = document.createElement('style'); tag.id = 'tbx-preview-css'; document.head.appendChild(tag); }
		tag.textContent = css || '';
	}
	function api(path, method, body) {
		return fetch(restUrl(path), {
			method: method || 'GET', credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' },
			body: body ? JSON.stringify(body) : undefined
		}).then(function (res) { return res.json().catch(function () { return {}; }).then(function (data) { return { ok: res.ok, status: res.status, data: data }; }); });
	}
	function ref(n) { return root.querySelector('[data-ref="' + n + '"]'); }
	function flash(text, ok) {
		var s = ref('status');
		s.textContent = text;
		s.className = 'tbx-settings-status ' + (ok ? 'is-ok' : 'is-error');
	}
	var save = D.debounce(function (patch) {
		flash(__('Saving…', 'tablex'), true);
		api('settings', 'PUT', patch).then(function (r) { flash(r.ok ? __('Settings saved', 'tablex') : (r.data.message || __('Could not save. Reload the page and try again.', 'tablex')), r.ok); });
	}, 500);

	/* Tabs */
	function showTab(name) {
		Array.prototype.forEach.call(root.querySelectorAll('.tbx-tab'), function (t) {
			var on = t.getAttribute('data-tab') === name;
			t.classList.toggle('is-active', on); t.setAttribute('aria-selected', on ? 'true' : 'false');
		});
		Array.prototype.forEach.call(root.querySelectorAll('.tbx-pane'), function (p) { p.hidden = p.getAttribute('data-pane') !== name; });
		try { window.sessionStorage.setItem('tablexSettingsTab', name); } catch (e) { /* storage unavailable */ }
	}
	Array.prototype.forEach.call(root.querySelectorAll('.tbx-tab'), function (t) { t.addEventListener('click', function () { showTab(t.getAttribute('data-tab')); }); });
	try { var last = window.sessionStorage.getItem('tablexSettingsTab'); if (last && root.querySelector('[data-pane="' + last + '"]')) { showTab(last); } } catch (e) { /* storage unavailable */ }

	/* Default design */
	var design = null;
	var preview = D.debounce(function () {
		api('design/sample', 'POST', { design: design }).then(function (r) { if (r.ok) { ref('preview').innerHTML = r.data.html; previewCss(r.data.css); } }); // Output of the shared renderer.
	}, 200);

	function renderSystem(sys) {
		var dl = ref('system');
		dl.textContent = '';
		[
			[__('Version', 'tablex'), sys.version],
			[__('Database version', 'tablex'), String(sys.db_version)],
			[__('WordPress', 'tablex'), sys.wp],
			[__('PHP', 'tablex'), sys.php],
			[__('Tables', 'tablex'), String(sys.tables)],
			[__('TablePress', 'tablex'), sys.tablepress ? __('Active', 'tablex') : __('Not active', 'tablex')],
			[__('Elementor', 'tablex'), sys.elementor ? __('Active (TableX widget available)', 'tablex') : __('Not active', 'tablex')]
		].forEach(function (row) {
			dl.appendChild(D.el('dt', { text: row[0] }));
			dl.appendChild(D.el('dd', { text: row[1] }));
		});
	}

	function load() {
		Promise.all([api('settings'), api('design/schema'), api('design/preset-previews')]).then(function (res) {
			if (!res[0].ok) { flash(res[0].data.message || __('Could not load settings.', 'tablex'), false); return; }
			var st = res[0].data;
			design = st.design_defaults;
			Array.prototype.forEach.call(root.querySelectorAll('[data-opt]'), function (input) {
				var k = input.getAttribute('data-opt');
				if (input.type === 'checkbox') { input.checked = !!st[k]; } else { input.value = st[k]; }
			});
			renderSystem(st.system);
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

	/* Actions */
	root.addEventListener('click', function (e) {
		var b = e.target.closest('[data-action]');
		if (!b) { return; }
		if (b.getAttribute('data-action') === 'clear-cache') {
			b.disabled = true;
			api('settings/clear-cache', 'POST').then(function (r) {
				b.disabled = false;
				/* translators: %d: number of cache entries */
				flash(r.ok ? sprintf(__('Cache cleared (%d entries removed).', 'tablex'), Math.round(r.data.entries / 2)) : (r.data.message || __('Could not clear the cache.', 'tablex')), r.ok);
			});
		}
		if (b.getAttribute('data-action') === 'import-html') {
			var html = ref('html-code').value;
			if (html.toLowerCase().indexOf('<table') === -1) { flash(__('Paste HTML that contains a <table> element.', 'tablex'), false); return; }
			b.disabled = true;
			flash(__('Creating table…', 'tablex'), true);
			api('tables/import-html', 'POST', { html: html, title: ref('html-title').value }).then(function (r) {
				b.disabled = false;
				if (!r.ok) { flash(r.data.message || __('Could not create the table.', 'tablex'), false); return; }
				window.location.href = cfg.editUrl + r.data.id;
			});
		}
	});

	load();
})();
