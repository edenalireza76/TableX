/* TableX Design Studio — shared control panel (table design tab + site default design).
 * Controls are generated from the server schema (/design/schema), so UI, sanitization
 * and CSS all come from one definition. Text is always inserted via textContent. */
(function () {
	'use strict';
	var __ = (window.wp && window.wp.i18n) ? window.wp.i18n.__ : function (s) { return s; };
	var sprintf = (window.wp && window.wp.i18n) ? window.wp.i18n.sprintf : function (s) { var a = arguments, i = 1; return String(s).replace(/%(\d\$)?[sd]/g, function () { return a[i++]; }); };

	function el(tag, attrs, children) {
		var node = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			var v = attrs[k];
			if (v === null || v === undefined || v === false) { return; }
			if (k === 'text') { node.textContent = v; } else if (k === 'class') { node.className = v; } else if (k.indexOf('on') === 0) { node.addEventListener(k.slice(2), v); } else { node.setAttribute(k, v === true ? '' : v); }
		});
		(children || []).forEach(function (c) { if (c) { node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); } });
		return node;
	}

	/**
	 * @param {HTMLElement} container
	 * @param {Object} o { schema, previews, value:{preset,tokens}, onChange(value), api(path,method,body), allowSitePreset }
	 */
	function mount(container, o) {
		var value = { preset: o.value.preset || '', tokens: Object.assign({}, o.value.tokens || {}) };
		var schema = o.schema;
		var presetMap = {};
		schema.presets.forEach(function (p) { presetMap[p.slug] = p; });

		function basePreset() { return value.preset || (o.allowSitePreset ? schema.site.preset : 'modern'); }
		function effective(key) {
			if (Object.prototype.hasOwnProperty.call(value.tokens, key)) { return value.tokens[key]; }
			var p = presetMap[basePreset()];
			return p && p.resolved ? p.resolved[key] : schema.defaults[key];
		}
		function emit() { o.onChange({ preset: value.preset, tokens: Object.assign({}, value.tokens) }); }

		container.textContent = '';
		container.classList.add('tbx-studio');

		/* ---------- presets */
		var gallery = el('div', { class: 'tbx-presets', role: 'listbox', 'aria-label': __('Design presets', 'tablex') });
		function renderGallery() {
			gallery.textContent = '';
			if (o.allowSitePreset) {
				/* translators: %s: preset name */
				gallery.appendChild(card('', sprintf(__('Site default (%s)', 'tablex'), (presetMap[schema.site.preset] || {}).label), o.previews[schema.site.preset] || '', false));
			}
			schema.presets.forEach(function (p) { gallery.appendChild(card(p.slug, p.label, o.previews[p.slug] || '', p.custom ? p.id : false)); });
		}
		function card(slug, label, html, customId) {
			var thumb = el('div', { class: 'tbx-preset-thumb', 'aria-hidden': 'true' });
			thumb.innerHTML = html; // Server output of the shared renderer for a fixed sample table.
			var c = el('button', {
				type: 'button', role: 'option', class: 'tbx-preset' + (value.preset === slug ? ' is-active' : ''), 'aria-selected': value.preset === slug ? 'true' : 'false',
				onclick: function () {
					if (Object.keys(value.tokens).length && !window.confirm(__('Apply this preset and reset your custom changes?', 'tablex'))) { return; }
					value.preset = slug; value.tokens = {}; renderGallery(); renderControls(); emit();
				}
			}, [thumb, el('span', { class: 'tbx-preset-label', text: label })]);
			if (customId) {
				c.appendChild(el('span', {
					class: 'tbx-preset-del', role: 'button', title: __('Delete preset', 'tablex'), text: '×',
					onclick: function (e) {
						e.stopPropagation();
						/* translators: %s: preset name */
						var question = sprintf(__('Delete the preset "%s"? Tables using it fall back to the default.', 'tablex'), label);
						if (!window.confirm(question)) { return; }
						o.api('presets/' + customId, 'DELETE').then(function () { o.reload && o.reload(); });
					}
				}));
			}
			return c;
		}

		var toolbar = el('div', { class: 'tbx-studio-actions' }, [
			el('button', {
				type: 'button', class: 'button', text: __('Save as preset', 'tablex'),
				onclick: function () {
					var name = window.prompt(__('Preset name', 'tablex'));
					if (!name) { return; }
					var tokens = {};
					Object.keys(schema.defaults).forEach(function (k) { tokens[k] = effective(k); });
					o.api('presets', 'POST', { name: name, tokens: tokens }).then(function (r) { if (r.ok) { value.preset = r.data.slug; value.tokens = {}; emit(); o.reload && o.reload(); } });
				}
			}),
			el('button', {
				type: 'button', class: 'button-link', text: __('Reset customizations', 'tablex'),
				onclick: function () { value.tokens = {}; renderControls(); emit(); }
			})
		]);

		/* ---------- controls */
		var groupsBox = el('div', { class: 'tbx-groups' });
		var openGroup = 'colors';
		function renderControls() {
			groupsBox.textContent = '';
			Object.keys(schema.groups).forEach(function (gk) {
				var g = schema.groups[gk];
				var body = el('div', { class: 'tbx-group-body' });
				Object.keys(g.tokens).forEach(function (key) { body.appendChild(control(key, g.tokens[key])); });
				var details = el('details', { class: 'tbx-group', open: openGroup === gk }, [el('summary', { text: g.label }), body]);
				details.addEventListener('toggle', function () { if (details.open) { openGroup = gk; } });
				groupsBox.appendChild(details);
			});
		}
		function setToken(key, v) { value.tokens[key] = v; emit(); }
		function resetBtn(key, refresh) {
			return el('button', {
				type: 'button', class: 'tbx-reset' + (Object.prototype.hasOwnProperty.call(value.tokens, key) ? ' is-on' : ''), title: __('Reset to preset', 'tablex'), text: '↺',
				onclick: function () { delete value.tokens[key]; emit(); refresh(); }
			});
		}
		function control(key, def) {
			var row = el('div', { class: 'tbx-ctl tbx-ctl-' + def.type });
			function refresh() { var n = control(key, def); row.replaceWith(n); }
			var v = effective(key);
			var label = el('label', { class: 'tbx-ctl-label', text: def.label });
			var input;
			if (def.type === 'color') {
				var auto = v === '' || v === null || v === undefined;
				var picker = el('input', { type: 'color', value: auto ? '#888888' : v, 'aria-label': def.label });
				var autoBox = el('input', { type: 'checkbox', checked: auto });
				picker.addEventListener('input', function () { autoBox.checked = false; setToken(key, picker.value); row.querySelector('.tbx-reset').classList.add('is-on'); });
				autoBox.addEventListener('change', function () { setToken(key, autoBox.checked ? '' : picker.value); row.querySelector('.tbx-reset').classList.add('is-on'); });
				input = el('span', { class: 'tbx-color' }, [picker, el('label', { class: 'tbx-auto' }, [autoBox, ' auto'])]);
			} else if (def.type === 'range') {
				var out = el('output', { text: v + (def.unit || '') });
				var range = el('input', { type: 'range', min: def.min, max: def.max, step: def.step, value: v, 'aria-label': def.label });
				range.addEventListener('input', function () { out.textContent = range.value + (def.unit || ''); setToken(key, parseFloat(range.value)); row.querySelector('.tbx-reset').classList.add('is-on'); });
				input = el('span', { class: 'tbx-range' }, [range, out]);
			} else if (def.type === 'select') {
				input = el('select', { 'aria-label': def.label }, Object.keys(def.options).map(function (k) { return el('option', { value: k, text: def.options[k], selected: String(v) === k }); }));
				input.addEventListener('change', function () { setToken(key, input.value); row.querySelector('.tbx-reset').classList.add('is-on'); });
			} else if (def.type === 'bool') {
				input = el('input', { type: 'checkbox', class: 'tbx-switch', checked: !!v, 'aria-label': def.label });
				input.addEventListener('change', function () { setToken(key, input.checked); row.querySelector('.tbx-reset').classList.add('is-on'); });
			} else if (def.type === 'css') {
				input = el('textarea', { rows: 6, class: 'code', spellcheck: 'false', placeholder: __('selector td { font-weight: 600; }', 'tablex') });
				input.value = v || '';
				var t;
				input.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { setToken(key, input.value); }, 400); });
			}
			row.appendChild(label);
			row.appendChild(input);
			row.appendChild(resetBtn(key, refresh));
			return row;
		}

		container.appendChild(el('h3', { class: 'tbx-studio-h', text: __('Style presets', 'tablex') }));
		container.appendChild(gallery);
		container.appendChild(toolbar);
		container.appendChild(el('h3', { class: 'tbx-studio-h', text: __('Customize', 'tablex') }));
		container.appendChild(groupsBox);
		renderGallery();
		renderControls();

		return { get: function () { return { preset: value.preset, tokens: Object.assign({}, value.tokens) }; } };
	}

	/** Debounce helper shared by the pages. */
	function debounce(fn, ms) { var t; return function () { var a = arguments, s = this; clearTimeout(t); t = setTimeout(function () { fn.apply(s, a); }, ms); }; }

	window.TableXDesignStudio = { mount: mount, debounce: debounce, el: el };
})();
