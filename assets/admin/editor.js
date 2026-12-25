/* TableX table editor — vanilla JS, no build step. Cell text is always inserted via textContent. */
(function () {
	'use strict';
	var __ = (window.wp && window.wp.i18n) ? window.wp.i18n.__ : function (s) { return s; };
	var sprintf = (window.wp && window.wp.i18n) ? window.wp.i18n.sprintf : function (s) { var a = arguments, i = 1; return String(s).replace(/%(\d\$)?[sd]/g, function () { return a[i++]; }); };

	var cfg = window.TableXEditor || {};
	var root = document.getElementById('tablex-editor');
	if (!root) { return; }

	var MARKERS = { '#colspan#': '⇠', '#rowspan#': '⇡', '#span#': '⇖' };

	/* ------------------------------------------------------------ helpers */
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
			method: method || 'GET',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' },
			body: body ? JSON.stringify(body) : undefined
		}).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (data) {
				return { ok: res.ok, status: res.status, data: data };
			});
		});
	}
	function ref(name) { return root.querySelector('[data-ref="' + name + '"]'); }
	function el(tag, attrs, children) {
		var node = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			var v = attrs[k];
			if (v === null || v === undefined) { return; }
			if (k === 'text') { node.textContent = v; } else if (k === 'class') { node.className = v; } else if (k.indexOf('on') === 0) { node.addEventListener(k.slice(2), v); } else { node.setAttribute(k, v); }
		});
		(children || []).forEach(function (c) { if (c) { node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); } });
		return node;
	}
	function colName(i) { var s = ''; i += 1; while (i > 0) { var m = (i - 1) % 26; s = String.fromCharCode(65 + m) + s; i = Math.floor((i - 1) / 26); } return s; }
	function clone(v) { return JSON.parse(JSON.stringify(v)); }

	/** RFC 4180-style parser for CSV (delim ",") and spreadsheet clipboard TSV (delim "\t"). */
	function parseDelimited(text, delim) {
		var rows = [], row = [], field = '', i = 0, q = false, ch;
		text = text.replace(/^﻿/, '');
		while (i < text.length) {
			ch = text[i];
			if (q) {
				if (ch === '"') {
					if (text[i + 1] === '"') { field += '"'; i += 2; continue; }
					q = false; i++; continue;
				}
				field += ch; i++; continue;
			}
			if (ch === '"' && field === '') { q = true; i++; continue; }
			if (ch === delim) { row.push(field); field = ''; i++; continue; }
			if (ch === '\r' || ch === '\n') {
				row.push(field); rows.push(row); row = []; field = '';
				i += (ch === '\r' && text[i + 1] === '\n') ? 2 : 1; continue;
			}
			field += ch; i++;
		}
		if (field !== '' || row.length) { row.push(field); rows.push(row); }
		return rows;
	}
	function rect(rows) {
		var w = 0;
		rows.forEach(function (r) { w = Math.max(w, r.length); });
		return rows.map(function (r) { while (r.length < w) { r.push(''); } return r; });
	}
	function toTSV(rows) {
		return rows.map(function (r) {
			return r.map(function (c) { return /[\t\n\r"]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c; }).join('\t');
		}).join('\r\n');
	}

	/* ------------------------------------------------------------ create page */
	if (!cfg.tableId) {
		var D = window.TableXDesignStudio;
		var TEMPLATES = [
			{ key: 'blank', icon: '▦', label: __('Blank table', 'tablex'), desc: __('Start empty with any size', 'tablex') },
			{ key: 'comparison', icon: '⚖', label: __('Comparison', 'tablex'), desc: __('Compare products or services', 'tablex'), data: [['Feature', 'Product A', 'Product B', 'Product C'], ['Price', '$10', '$20', '$30'], ['Free trial', '✓', '✓', '✗'], ['Support', 'Email', '24/7 chat', 'Phone'], ['Rating', '4.5 ★', '4.8 ★', '4.2 ★']], preset: 'rose' },
			{ key: 'pricing', icon: '$', label: __('Pricing', 'tablex'), desc: __('Plans, prices and features', 'tablex'), data: [['Plan', 'Price / month', 'Storage', 'Best for'], ['Starter', '$5', '10 GB', 'Personal sites'], ['Business', '$15', '100 GB', 'Small business'], ['Enterprise', '$49', '1 TB', 'High traffic']], preset: 'ocean' },
			{ key: 'specs', icon: '≡', label: __('Specifications', 'tablex'), desc: __('Two-column spec sheet', 'tablex'), data: [['Specification', 'Value'], ['Brand', ''], ['Model', ''], ['Weight', ''], ['Dimensions', ''], ['Warranty', '']], preset: 'minimal' },
			{ key: 'schedule', icon: '◷', label: __('Schedule', 'tablex'), desc: __('Weekly timetable', 'tablex'), data: [['Time', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri'], ['09:00', '', '', '', '', ''], ['11:00', '', '', '', '', ''], ['14:00', '', '', '', '', ''], ['16:00', '', '', '', '', '']], preset: 'emerald' },
			{ key: 'csv', icon: '⇪', label: __('Import CSV', 'tablex'), desc: __('UTF-8 CSV or TSV file', 'tablex') },
			{ key: 'paste', icon: '⎘', label: __('Paste from Excel', 'tablex'), desc: __('Paste cells from Excel or Sheets', 'tablex') },
			{ key: 'html', icon: '</>', label: __('From HTML', 'tablex'), desc: __('Paste the code of an HTML table', 'tablex') }
		];
		var chosen = TEMPLATES[0], chosenPreset = '', fileData = null;
		var tplBox = ref('templates'), extra = ref('template-extra'), status = ref('create-status');

		function renderExtra() {
			extra.textContent = '';
			if (chosen.key === 'blank') {
				extra.appendChild(D.el('div', { class: 'tbx-new-size' }, [
					D.el('label', {}, [__('Rows', 'tablex') + ' ', D.el('input', { type: 'number', min: 1, max: 1000, value: 5, 'data-ref': 'rows', class: 'small-text' })]),
					D.el('label', {}, [__('Columns', 'tablex') + ' ', D.el('input', { type: 'number', min: 1, max: 100, value: 4, 'data-ref': 'cols', class: 'small-text' })])
				]));
			} else if (chosen.key === 'csv') {
				var input = D.el('input', { type: 'file', accept: '.csv,text/csv,.tsv,text/tab-separated-values' });
				var info = D.el('span', { class: 'tbx-muted' });
				input.addEventListener('change', function () {
					var file = input.files[0];
					if (!file) { return; }
					var reader = new FileReader();
					reader.onload = function () {
						var text = String(reader.result), first = text.split(/\r?\n/)[0] || '';
						var delim = /\.tsv$/i.test(file.name) || (first.indexOf('\t') !== -1 && first.indexOf(',') === -1) ? '\t' : ',';
						fileData = rect(parseDelimited(text, delim)).filter(function (r, i, all) { return !(i === all.length - 1 && r.join('') === ''); });
						/* translators: %1$d: rows, %2$d: columns */
						info.textContent = sprintf(__('%1$d rows × %2$d columns', 'tablex'), fileData.length, fileData[0] ? fileData[0].length : 0);
						if (!ref('new-title').value) { ref('new-title').value = file.name.replace(/\.[^.]+$/, ''); }
					};
					reader.readAsText(file, 'UTF-8');
				});
				extra.appendChild(D.el('div', { class: 'tbx-new-file' }, [input, info]));
			} else if (chosen.key === 'html') {
				extra.appendChild(D.el('textarea', { rows: 8, class: 'large-text code', dir: 'ltr', 'data-ref': 'html', placeholder: __('<table><thead><tr><th>…</th></tr></thead><tbody><tr><td>…</td></tr></tbody></table>', 'tablex') }));
			} else if (chosen.key === 'paste') {
				var ta = D.el('textarea', { rows: 6, class: 'large-text code', 'data-ref': 'paste', placeholder: __('Copy cells in Excel / Google Sheets and paste here (Ctrl+V)', 'tablex') });
				extra.appendChild(ta);
			} else {
				var preview = D.el('table', { class: 'tbx-mini-table' });
				chosen.data.slice(0, 4).forEach(function (r, i) { preview.appendChild(D.el('tr', {}, r.map(function (c) { return D.el(i ? 'td' : 'th', { text: c }); }))); });
				extra.appendChild(preview);
			}
		}
		TEMPLATES.forEach(function (t) {
			var b = D.el('button', {
				type: 'button', role: 'radio', class: 'tbx-template' + (t === chosen ? ' is-active' : ''), 'aria-checked': t === chosen ? 'true' : 'false',
				onclick: function () {
					chosen = t;
					Array.prototype.forEach.call(tplBox.children, function (n) { n.classList.remove('is-active'); n.setAttribute('aria-checked', 'false'); });
					b.classList.add('is-active'); b.setAttribute('aria-checked', 'true');
					if (t.preset) { selectPreset(t.preset); }
					renderExtra();
				}
			}, [D.el('span', { class: 'tbx-template-icon', text: t.icon }), D.el('strong', { text: t.label }), D.el('span', { text: t.desc })]);
			tplBox.appendChild(b);
		});
		renderExtra();

		var presetBox = ref('new-presets');
		function selectPreset(slug) {
			chosenPreset = slug;
			Array.prototype.forEach.call(presetBox.querySelectorAll('.tbx-preset'), function (n) { n.classList.toggle('is-active', n.getAttribute('data-slug') === slug); });
		}
		Promise.all([api('design/schema'), api('design/preset-previews')]).then(function (res) {
			presetBox.textContent = '';
			if (!res[0].ok) { presetBox.textContent = res[0].data.message || __('Something went wrong. Reload the page and try again.', 'tablex'); return; }
			chosenPreset = res[0].data.site.preset;
			res[0].data.presets.forEach(function (p) {
				var thumb = D.el('div', { class: 'tbx-preset-thumb', 'aria-hidden': 'true' });
				thumb.innerHTML = res[1].data[p.slug] || ''; // Shared renderer output for a fixed sample.
				presetBox.appendChild(D.el('button', { type: 'button', class: 'tbx-preset' + (p.slug === chosenPreset ? ' is-active' : ''), 'data-slug': p.slug, onclick: function () { selectPreset(p.slug); } }, [thumb, D.el('span', { class: 'tbx-preset-label', text: p.label })]));
			});
		});

		ref('create-btn').addEventListener('click', function () {
			var body = { title: ref('new-title').value, preset: chosenPreset };
			if (chosen.key === 'blank') {
				body.rows = parseInt(extra.querySelector('[data-ref="rows"]').value, 10) || 5;
				body.cols = parseInt(extra.querySelector('[data-ref="cols"]').value, 10) || 4;
			} else if (chosen.key === 'csv') {
				if (!fileData || !fileData.length) { status.textContent = __('Choose a CSV file first.', 'tablex'); return; }
				body.data = fileData;
			} else if (chosen.key === 'paste') {
				var text = extra.querySelector('[data-ref="paste"]').value;
				var rows = rect(parseDelimited(text, text.indexOf('\t') !== -1 ? '\t' : ','));
				if (rows.length && rows[rows.length - 1].join('') === '') { rows.pop(); }
				if (!rows.length) { status.textContent = __('Paste some cells first.', 'tablex'); return; }
				body.data = rows;
			} else {
				body.data = clone(chosen.data);
			}
			if (!body.title) { body.title = chosen.label; }
			status.textContent = __('Creating…', 'tablex');
			var endpoint = 'tables';
			if (chosen.key === 'html') {
				var code = extra.querySelector('[data-ref="html"]').value;
				if (code.toLowerCase().indexOf('<table') === -1) { status.textContent = __('Paste HTML that contains a <table> element.', 'tablex'); return; }
				endpoint = 'tables/import-html';
				body = { html: code, title: body.title, preset: body.preset };
			}
			api(endpoint, 'POST', body).then(function (r) {
				if (!r.ok) { status.textContent = r.data.message || __('Something went wrong. Reload the page and try again.', 'tablex'); return; }
				window.location.href = cfg.editUrl + r.data.id;
			});
		});
		return;
	}

	/* ------------------------------------------------------------ state */
	var S = {
		data: [[]], settings: {}, title: '', description: '', caption: '', version: '',
		dirty: false, undo: [], redo: [],
		anchor: { r: 0, c: 0 }, cursor: { r: 0, c: 0 }, editing: null, dragging: false
	};
	var grid = ref('grid'), wrap = ref('grid-wrap'), editor = ref('cell-editor'), dialog = ref('dialog'), kbd = ref('kbd');
	var SINK = '​';
	/** Keyboard focus lives in a hidden textarea: reliable typing (incl. IME/Persian), paste and copy. */
	function focusGrid() {
		kbd.value = SINK;
		kbd.focus({ preventScroll: true });
		kbd.select();
	}
	wrap.addEventListener('focus', function (e) { if (e.target === wrap) { focusGrid(); } });

	function rows() { return S.data.length; }
	function cols() { return S.data[0] ? S.data[0].length : 0; }
	function range() {
		return {
			r1: Math.min(S.anchor.r, S.cursor.r), r2: Math.max(S.anchor.r, S.cursor.r),
			c1: Math.min(S.anchor.c, S.cursor.c), c2: Math.max(S.anchor.c, S.cursor.c)
		};
	}
	function setStatus(text, cls) {
		var s = ref('status');
		s.textContent = text || '';
		s.className = 'tbx-status' + (cls ? ' tbx-status-' + cls : '');
	}
	function markDirty() { S.dirty = true; setStatus(__('● unsaved changes', 'tablex'), 'dirty'); }

	/* ------------------------------------------------------------ history */
	function snapshot() { return JSON.stringify({ d: S.data, s: S.settings }); }
	function pushHistory() {
		S.undo.push(snapshot());
		if (S.undo.length > 100) { S.undo.shift(); }
		S.redo = [];
	}
	function restoreSnap(json) {
		var o = JSON.parse(json);
		S.data = o.d; S.settings = o.s;
		clampSelection(); fillSettings(); renderGrid(); markDirty();
	}
	function undo() { if (S.undo.length) { S.redo.push(snapshot()); restoreSnap(S.undo.pop()); } }
	function redo() { if (S.redo.length) { S.undo.push(snapshot()); restoreSnap(S.redo.pop()); } }
	function mutate(fn, structural) {
		pushHistory();
		fn();
		syncVisibility();
		markDirty();
		if (structural) { clampSelection(); renderGrid(); }
	}

	/* ------------------------------------------------------------ model ops */
	function syncVisibility() {
		var v = S.settings.visibility || (S.settings.visibility = { rows: [], columns: [] });
		while (v.rows.length < rows()) { v.rows.push(1); }
		v.rows.length = rows();
		while (v.columns.length < cols()) { v.columns.push(1); }
		v.columns.length = cols();
		S.settings.header_rows = Math.min(S.settings.header_rows || 0, rows());
		S.settings.footer_rows = Math.min(S.settings.footer_rows || 0, Math.max(0, rows() - S.settings.header_rows));
	}
	function emptyRow() { var r = []; for (var i = 0; i < cols(); i++) { r.push(''); } return r; }
	function clampSelection() {
		[S.anchor, S.cursor].forEach(function (p) {
			p.r = Math.max(0, Math.min(p.r, rows() - 1));
			p.c = Math.max(0, Math.min(p.c, cols() - 1));
		});
	}
	function insertRows(at, n) {
		mutate(function () {
			for (var i = 0; i < n; i++) { S.data.splice(at, 0, emptyRow()); S.settings.visibility.rows.splice(at, 0, 1); }
		}, true);
	}
	function insertCols(at, n) {
		mutate(function () {
			S.data.forEach(function (r) { for (var i = 0; i < n; i++) { r.splice(at, 0, ''); } });
			for (var i = 0; i < n; i++) { S.settings.visibility.columns.splice(at, 0, 1); }
		}, true);
	}
	function moveBlock(arr, from, to, n) { var block = arr.splice(from, n); Array.prototype.splice.apply(arr, [to, 0].concat(block)); }

	var actions = {
		undo: undo,
		redo: redo,
		'row-above': function () { var g = range(); insertRows(g.r1, g.r2 - g.r1 + 1); },
		'row-below': function () { var g = range(); insertRows(g.r2 + 1, g.r2 - g.r1 + 1); S.anchor.r = S.cursor.r = g.r2 + 1; paintSelection(); },
		'row-delete': function () {
			var g = range(), n = g.r2 - g.r1 + 1;
			if (n >= rows()) { window.alert(__('A table needs at least one row.', 'tablex')); return; }
			mutate(function () { S.data.splice(g.r1, n); S.settings.visibility.rows.splice(g.r1, n); }, true);
		},
		'row-up': function () {
			var g = range(), n = g.r2 - g.r1 + 1;
			if (g.r1 === 0) { return; }
			mutate(function () { moveBlock(S.data, g.r1, g.r1 - 1, n); moveBlock(S.settings.visibility.rows, g.r1, g.r1 - 1, n); S.anchor.r--; S.cursor.r--; }, true);
		},
		'row-down': function () {
			var g = range(), n = g.r2 - g.r1 + 1;
			if (g.r2 >= rows() - 1) { return; }
			mutate(function () { moveBlock(S.data, g.r1, g.r1 + 1, n); moveBlock(S.settings.visibility.rows, g.r1, g.r1 + 1, n); S.anchor.r++; S.cursor.r++; }, true);
		},
		'col-left': function () { var g = range(); insertCols(g.c1, g.c2 - g.c1 + 1); },
		'col-right': function () { var g = range(); insertCols(g.c2 + 1, g.c2 - g.c1 + 1); },
		'col-delete': function () {
			var g = range(), n = g.c2 - g.c1 + 1;
			if (n >= cols()) { window.alert(__('A table needs at least one column.', 'tablex')); return; }
			mutate(function () { S.data.forEach(function (r) { r.splice(g.c1, n); }); S.settings.visibility.columns.splice(g.c1, n); }, true);
		},
		'col-move-left': function () {
			var g = range(), n = g.c2 - g.c1 + 1;
			if (g.c1 === 0) { return; }
			mutate(function () { S.data.forEach(function (r) { moveBlock(r, g.c1, g.c1 - 1, n); }); moveBlock(S.settings.visibility.columns, g.c1, g.c1 - 1, n); S.anchor.c--; S.cursor.c--; }, true);
		},
		'col-move-right': function () {
			var g = range(), n = g.c2 - g.c1 + 1;
			if (g.c2 >= cols() - 1) { return; }
			mutate(function () { S.data.forEach(function (r) { moveBlock(r, g.c1, g.c1 + 1, n); }); moveBlock(S.settings.visibility.columns, g.c1, g.c1 + 1, n); S.anchor.c++; S.cursor.c++; }, true);
		},
		'toggle-row-vis': function () {
			var g = range();
			mutate(function () {
				var v = S.settings.visibility.rows, allVisible = true, i;
				for (i = g.r1; i <= g.r2; i++) { if (v[i] === 0) { allVisible = false; } }
				for (i = g.r1; i <= g.r2; i++) { v[i] = allVisible ? 0 : 1; }
			}, true);
		},
		'toggle-col-vis': function () {
			var g = range();
			mutate(function () {
				var v = S.settings.visibility.columns, allVisible = true, i;
				for (i = g.c1; i <= g.c2; i++) { if (v[i] === 0) { allVisible = false; } }
				for (i = g.c1; i <= g.c2; i++) { v[i] = allVisible ? 0 : 1; }
			}, true);
		},
		merge: function () {
			var g = range(), r, c, lost = false;
			if (g.r1 === g.r2 && g.c1 === g.c2) { return; }
			for (r = g.r1; r <= g.r2; r++) { for (c = g.c1; c <= g.c2; c++) { if ((r !== g.r1 || c !== g.c1) && S.data[r][c] !== '' && !MARKERS[S.data[r][c]]) { lost = true; } } }
			if (lost && !window.confirm(__('Merging keeps only the top-left cell content. Continue?', 'tablex'))) { return; }
			mutate(function () {
				for (r = g.r1; r <= g.r2; r++) {
					for (c = g.c1; c <= g.c2; c++) {
						if (r === g.r1 && c === g.c1) { continue; }
						S.data[r][c] = r === g.r1 ? '#colspan#' : (c === g.c1 ? '#rowspan#' : '#span#');
					}
				}
			}, true);
		},
		unmerge: function () {
			var g = range();
			mutate(function () {
				for (var r = g.r1; r <= g.r2; r++) { for (var c = g.c1; c <= g.c2; c++) { if (MARKERS[S.data[r][c]]) { S.data[r][c] = ''; } } }
			}, true);
		},
		save: save,
		preview: preview,
		revisions: revisions,
		export: exportCsv,
		'export-html': exportHtml,
		duplicate: duplicate
	};

	/* ------------------------------------------------------------ rendering */
	function cellText(v) {
		if (MARKERS[v]) { return MARKERS[v]; }
		return v.length > 300 ? v.slice(0, 300) + '…' : v;
	}
	function cellClass(v) {
		if (MARKERS[v]) { return 'tbx-marker'; }
		return v.indexOf('<') !== -1 ? 'tbx-html' : '';
	}
	function renderGrid() {
		var frag = document.createDocumentFragment();
		var head = el('thead'), htr = el('tr'), vis = S.settings.visibility, h = S.settings.header_rows || 0, f = S.settings.footer_rows || 0;
		htr.appendChild(el('th', { class: 'tbx-corner', text: '' }));
		for (var c = 0; c < cols(); c++) {
			htr.appendChild(el('th', { class: 'tbx-colhead' + (vis.columns[c] === 0 ? ' tbx-hidden-col' : ''), 'data-c': c, text: colName(c) + (vis.columns[c] === 0 ? ' ⦸' : '') }));
		}
		head.appendChild(htr);
		frag.appendChild(head);
		var body = el('tbody');
		for (var r = 0; r < rows(); r++) {
			var kind = r < h ? ' tbx-row-head' : (r >= rows() - f ? ' tbx-row-foot' : '');
			var tr = el('tr', { class: (vis.rows[r] === 0 ? 'tbx-hidden-row' : '') + kind });
			tr.appendChild(el('th', { class: 'tbx-rowhead', 'data-r': r, text: String(r + 1) + (vis.rows[r] === 0 ? ' ⦸' : '') }));
			for (c = 0; c < cols(); c++) {
				var v = S.data[r][c];
				tr.appendChild(el('td', { 'data-r': r, 'data-c': c, class: cellClass(v) + (vis.columns[c] === 0 ? ' tbx-hidden-col' : ''), text: cellText(v) }));
			}
			body.appendChild(tr);
		}
		frag.appendChild(body);
		grid.textContent = '';
		grid.appendChild(frag);
		paintSelection();
	}
	function td(r, c) { var tr = grid.tBodies[0] && grid.tBodies[0].rows[r]; return tr ? tr.cells[c + 1] : null; }
	function updateCell(r, c) {
		var cell = td(r, c);
		if (!cell) { return; }
		var v = S.data[r][c];
		cell.textContent = cellText(v);
		cell.className = cellClass(v) + (S.settings.visibility.columns[c] === 0 ? ' tbx-hidden-col' : '') + (cell.classList.contains('tbx-sel') ? ' tbx-sel' : '');
	}
	var painted = [];
	function paintSelection() {
		painted.forEach(function (n) { n.classList.remove('tbx-sel', 'tbx-cursor'); });
		painted = [];
		var g = range();
		for (var r = g.r1; r <= g.r2; r++) {
			for (var c = g.c1; c <= g.c2; c++) { var n = td(r, c); if (n) { n.classList.add('tbx-sel'); painted.push(n); } }
		}
		var cur = td(S.cursor.r, S.cursor.c);
		if (cur) {
			cur.classList.add('tbx-cursor'); painted.push(cur);
			if (cur.scrollIntoView && !S.dragging) { cur.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
		}
	}
	function moveCursor(dr, dc, extend) {
		S.cursor.r = Math.max(0, Math.min(rows() - 1, S.cursor.r + dr));
		S.cursor.c = Math.max(0, Math.min(cols() - 1, S.cursor.c + dc));
		if (!extend) { S.anchor.r = S.cursor.r; S.anchor.c = S.cursor.c; }
		paintSelection();
	}

	/* ------------------------------------------------------------ cell editing */
	function startEdit(initial) {
		var cell = td(S.cursor.r, S.cursor.c);
		if (!cell) { return; }
		S.editing = { r: S.cursor.r, c: S.cursor.c };
		editor.value = initial !== undefined ? initial : S.data[S.cursor.r][S.cursor.c];
		editor.style.top = cell.offsetTop + 'px';
		editor.style.left = cell.offsetLeft + 'px';
		editor.style.minWidth = Math.max(cell.offsetWidth, 160) + 'px';
		editor.style.minHeight = Math.max(cell.offsetHeight, 60) + 'px';
		editor.classList.remove('tablex-hidden');
		editor.focus();
		editor.setSelectionRange(editor.value.length, editor.value.length);
	}
	function commitEdit() {
		if (!S.editing) { return; }
		var e = S.editing, v = editor.value;
		S.editing = null;
		editor.classList.add('tablex-hidden');
		if (v !== S.data[e.r][e.c]) {
			mutate(function () { S.data[e.r][e.c] = v; }, false);
			updateCell(e.r, e.c);
		}
		focusGrid();
	}
	function cancelEdit() { S.editing = null; editor.classList.add('tablex-hidden'); focusGrid(); }

	editor.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') { e.preventDefault(); cancelEdit(); }
		else if (e.key === 'Enter' && !e.shiftKey && !e.altKey) { e.preventDefault(); commitEdit(); moveCursor(1, 0, false); }
		else if (e.key === 'Tab') { e.preventDefault(); commitEdit(); moveCursor(0, e.shiftKey ? -1 : 1, false); }
	});
	editor.addEventListener('blur', function () { if (S.editing) { commitEdit(); } });

	/* ------------------------------------------------------------ grid events */
	grid.addEventListener('mousedown', function (e) {
		var t = e.target.closest('td,th');
		if (!t) { return; }
		if (S.editing) { commitEdit(); }
		if (t.classList.contains('tbx-colhead')) {
			var c = +t.getAttribute('data-c');
			S.anchor = { r: 0, c: e.shiftKey ? S.anchor.c : c }; S.cursor = { r: rows() - 1, c: c };
		} else if (t.classList.contains('tbx-rowhead')) {
			var r = +t.getAttribute('data-r');
			S.anchor = { r: e.shiftKey ? S.anchor.r : r, c: 0 }; S.cursor = { r: r, c: cols() - 1 };
		} else if (t.tagName === 'TD') {
			S.cursor = { r: +t.getAttribute('data-r'), c: +t.getAttribute('data-c') };
			if (!e.shiftKey) { S.anchor = { r: S.cursor.r, c: S.cursor.c }; }
			S.dragging = true;
		} else { return; }
		e.preventDefault();
		focusGrid();
		paintSelection();
	});
	grid.addEventListener('mouseover', function (e) {
		if (!S.dragging) { return; }
		var t = e.target.closest('td');
		if (t) { S.cursor = { r: +t.getAttribute('data-r'), c: +t.getAttribute('data-c') }; paintSelection(); }
	});
	document.addEventListener('mouseup', function () { S.dragging = false; });
	grid.addEventListener('dblclick', function (e) { if (e.target.closest('td')) { startEdit(); } });

	kbd.addEventListener('input', function (e) {
		if (S.editing || e.isComposing) { return; }
		var v = kbd.value.split(SINK).join('');
		if (v !== '') { startEdit(v); }
	});
	kbd.addEventListener('compositionend', function () {
		var v = kbd.value.split(SINK).join('');
		if (!S.editing && v !== '') { startEdit(v); }
	});
	kbd.addEventListener('keydown', function (e) {
		if (S.editing || e.isComposing) { return; }
		var mod = e.ctrlKey || e.metaKey;
		var k = e.key;
		if (k === 'ArrowUp') { moveCursor(-1, 0, e.shiftKey); }
		else if (k === 'ArrowDown') { moveCursor(1, 0, e.shiftKey); }
		else if (k === 'ArrowLeft') { moveCursor(0, document.dir === 'rtl' ? 1 : -1, e.shiftKey); }
		else if (k === 'ArrowRight') { moveCursor(0, document.dir === 'rtl' ? -1 : 1, e.shiftKey); }
		else if (k === 'Tab') { moveCursor(0, e.shiftKey ? -1 : 1, false); }
		else if (k === 'Enter' || k === 'F2') { startEdit(); }
		else if (k === 'Delete' || k === 'Backspace') { clearRange(); }
		else if (mod && (k === 'z' || k === 'Z') && !e.shiftKey) { undo(); }
		else if (mod && (k === 'y' || k === 'Y' || ((k === 'z' || k === 'Z') && e.shiftKey))) { redo(); }
		else if (mod && (k === 'a' || k === 'A')) { S.anchor = { r: 0, c: 0 }; S.cursor = { r: rows() - 1, c: cols() - 1 }; paintSelection(); }
		else { return; }
		e.preventDefault();
	});
	function clearRange() {
		var g = range();
		mutate(function () { for (var r = g.r1; r <= g.r2; r++) { for (var c = g.c1; c <= g.c2; c++) { S.data[r][c] = ''; } } }, true);
	}
	function selectionRows() {
		var g = range(), out = [];
		for (var r = g.r1; r <= g.r2; r++) { out.push(S.data[r].slice(g.c1, g.c2 + 1)); }
		return out;
	}
	kbd.addEventListener('copy', function (e) {
		if (S.editing) { return; }
		e.clipboardData.setData('text/plain', toTSV(selectionRows()));
		e.preventDefault();
	});
	kbd.addEventListener('cut', function (e) {
		if (S.editing) { return; }
		e.clipboardData.setData('text/plain', toTSV(selectionRows()));
		e.preventDefault();
		clearRange();
	});
	kbd.addEventListener('paste', function (e) {
		if (S.editing) { return; }
		var text = (e.clipboardData || window.clipboardData).getData('text/plain');
		if (!text) { return; }
		e.preventDefault();
		var block = parseDelimited(text, '\t');
		if (block.length > 1 && block[block.length - 1].join('') === '') { block.pop(); }
		block = rect(block);
		var g = range();
		var limit = cfg.maxCells || 250000;
		var needR = g.r1 + block.length, needC = g.c1 + (block[0] ? block[0].length : 0);
		/* translators: %d: maximum number of cells */
		if (Math.max(needR, rows()) * Math.max(needC, cols()) > limit) { window.alert(sprintf(__('Pasting would exceed the editor limit of %d cells.', 'tablex'), limit)); return; }
		mutate(function () {
			while (cols() < needC) { S.data.forEach(function (r) { r.push(''); }); }
			while (rows() < needR) { S.data.push(emptyRow()); }
			block.forEach(function (row, i) { row.forEach(function (v, j) { S.data[g.r1 + i][g.c1 + j] = v; }); });
			S.anchor = { r: g.r1, c: g.c1 }; S.cursor = { r: needR - 1, c: needC - 1 };
		}, true);
		/* translators: %1$d: rows, %2$d: columns */
		setStatus(sprintf(__('Pasted %1$d × %2$d (unsaved)', 'tablex'), block.length, block[0] ? block[0].length : 0), 'dirty');
	});

	/* ------------------------------------------------------------ side panel */
	function fillSettings() {
		Array.prototype.forEach.call(root.querySelectorAll('[data-setting]'), function (input) {
			var v = S.settings[input.getAttribute('data-setting')];
			if (input.type === 'checkbox') { input.checked = !!v; } else { input.value = v === undefined ? '' : v; }
		});
	}
	Array.prototype.forEach.call(root.querySelectorAll('[data-setting]'), function (input) {
		input.addEventListener('change', function () {
			var key = input.getAttribute('data-setting');
			var v = input.type === 'checkbox' ? input.checked : (input.type === 'number' ? Math.max(0, parseInt(input.value, 10) || 0) : input.value);
			mutate(function () { S.settings[key] = v; }, true);
			fillSettings();
		});
	});
	['title', 'description', 'caption'].forEach(function (k) {
		ref(k).addEventListener('input', function () { S[k] = ref(k).value; markDirty(); });
	});
	ref('shortcode').addEventListener('click', function () {
		if (navigator.clipboard) { navigator.clipboard.writeText(ref('shortcode').textContent); setStatus(__('Shortcode copied', 'tablex')); }
	});

	/* ------------------------------------------------------------ load / save */
	function load(p) {
		S.data = p.data; S.settings = p.settings; S.version = p.version;
		S.title = p.title; S.description = p.description; S.caption = p.caption;
		ref('title').value = p.title; ref('description').value = p.description; ref('caption').value = p.caption;
		ref('shortcode').textContent = p.shortcode;
		syncVisibility(); clampSelection(); fillSettings(); renderGrid();
		var note = ref('source-note');
		if (p.source) {
			/* translators: %1$s: source plugin, %2$s: source table ID, %3$s: sync mode, %4$s: link status */
			note.querySelector('p').textContent = sprintf(__('Linked to %1$s table #%2$s (sync: %3$s, %4$s). Edits made here are detected as a conflict at the next sync; you will be asked which version to keep.', 'tablex'), p.source.type, p.source.id, p.source.sync_mode, p.source.status);
			note.classList.remove('tablex-hidden');
		} else { note.classList.add('tablex-hidden'); }
		/* translators: %d: number of cells */
		if (rows() * cols() > 60000) { setStatus(sprintf(__('Large table (%d cells): editing may be slow.', 'tablex'), rows() * cols()), 'warn'); }
	}
	function payload() {
		var p = { version: S.version, title: S.title, description: S.description, caption: S.caption, data: S.data, settings: S.settings };
		if (S.design) { p.design = S.design; }
		return p;
	}
	function save() {
		if (S.editing) { commitEdit(); }
		var sent = JSON.stringify(S.data);
		setStatus(__('Saving…', 'tablex'));
		return api('tables/' + cfg.tableId, 'PUT', payload()).then(function (r) {
			if (r.status === 409) {
				setStatus(__('Conflict: changed elsewhere', 'tablex'), 'error');
				if (window.confirm(r.data.message + '\n\nReload now? (Your unsaved changes will be lost.)')) { S.dirty = false; window.location.reload(); }
				return;
			}
			/* translators: %d: HTTP status code */
			if (!r.ok) { setStatus(r.data.message || sprintf(__('Error %d', 'tablex'), r.status), 'error'); return; }
			var undoStack = S.undo, redoStack = S.redo;
			load(r.data);
			S.undo = undoStack; S.redo = redoStack;
			S.dirty = false;
			var changed = JSON.stringify(r.data.data) !== sent;
			/* translators: %s: time */
			var savedAt = sprintf(__('Saved at %s', 'tablex'), new Date().toLocaleTimeString());
			var savedMsg = changed ? __('Saved. Some HTML was removed by the security filter.', 'tablex') : savedAt;
			setStatus(savedMsg, changed ? 'warn' : 'ok');
		});
	}
	function openDialog(node) {
		var body = ref('dialog-body');
		body.textContent = '';
		body.appendChild(node);
		if (dialog.showModal) { dialog.showModal(); } else { dialog.setAttribute('open', ''); }
	}
	function preview() {
		if (S.editing) { commitEdit(); }
		api('tables/' + cfg.tableId + '/preview', 'POST', payload()).then(function (r) {
			if (!r.ok) { setStatus(r.data.message || __('Something went wrong. Reload the page and try again.', 'tablex'), 'error'); return; }
			var box = el('div', { class: 'tbx-preview' });
			box.innerHTML = r.data.html; // Server output of the shared renderer (cells escaped with wp_kses).
			previewCss(r.data.css);
			openDialog(box);
		});
	}
	function revisions() {
		api('tables/' + cfg.tableId + '/revisions').then(function (r) {
			if (!r.ok) { setStatus(r.data.message || __('Something went wrong. Reload the page and try again.', 'tablex'), 'error'); return; }
			var list = el('table', { class: 'widefat striped' });
			list.appendChild(el('thead', {}, [el('tr', {}, [el('th', { text: __('Date (UTC)', 'tablex') }), el('th', { text: __('Reason', 'tablex') }), el('th', { text: __('Author', 'tablex') }), el('th', { text: __('Size', 'tablex') }), el('th', { text: '' })])]));
			var tb = el('tbody');
			if (!r.data.length) { tb.appendChild(el('tr', {}, [el('td', { colspan: '5', text: __('No revisions yet. A revision is stored before every save and sync.', 'tablex') })])); }
			r.data.forEach(function (rev) {
				tb.appendChild(el('tr', {}, [
					el('td', { text: rev.created_at }), el('td', { text: rev.reason }), el('td', { text: rev.author }),
					el('td', { text: Math.round(rev.bytes / 1024) + ' KB' }),
					el('td', {}, [el('button', {
						type: 'button', class: 'button button-small', text: __('Restore', 'tablex'),
						onclick: function () {
							if (S.dirty && !window.confirm(__('You have unsaved changes that will be discarded. Continue?', 'tablex'))) { return; }
							api('tables/' + cfg.tableId + '/revisions/' + rev.id + '/restore', 'POST', { version: S.version }).then(function (res) {
								if (!res.ok) { window.alert(res.data.message || __('Something went wrong. Reload the page and try again.', 'tablex')); return; }
								load(res.data); S.dirty = false; S.undo = []; S.redo = [];
								dialog.close(); setStatus(__('Revision restored (the previous state was saved as a revision)', 'tablex'), 'ok');
							});
						}
					})])
				]));
			});
			list.appendChild(tb);
			openDialog(el('div', {}, [el('h2', { text: __('Revisions', 'tablex') }), list]));
		});
	}
	function exportCsv() {
		api('tables/' + cfg.tableId + '/export').then(function (r) {
			if (!r.ok) { setStatus(r.data.message || __('Something went wrong. Reload the page and try again.', 'tablex'), 'error'); return; }
			var a = el('a', { href: URL.createObjectURL(new Blob([r.data.csv], { type: 'text/csv;charset=utf-8' })), download: r.data.filename });
			document.body.appendChild(a); a.click(); a.remove();
			if (S.dirty) { setStatus(__('Exported the last saved version (save first to include unsaved changes)', 'tablex'), 'warn'); }
		});
	}
	function exportHtml() {
		api('tables/' + cfg.tableId + '/export-html').then(function (r) {
			if (!r.ok) { setStatus(r.data.message || __('Something went wrong. Reload the page and try again.', 'tablex'), 'error'); return; }
			var code = el('textarea', { class: 'large-text code', rows: 12, dir: 'ltr', readonly: 'readonly' });
			code.value = r.data.snippet;
			var copied = el('span', { class: 'tbx-muted', 'aria-live': 'polite' });
			openDialog(el('div', { class: 'tbx-export' }, [
				el('h2', { text: __('Export HTML', 'tablex') }),
				el('p', { text: __('Copy the code below into any page or email, or download a standalone HTML file that includes the styles.', 'tablex') }),
				code,
				el('p', {}, [
					el('button', {
						type: 'button', class: 'button button-primary', text: __('Copy code', 'tablex'),
						onclick: function () {
							code.select();
							var done = function () { copied.textContent = __('Copied', 'tablex'); };
							if (navigator.clipboard) { navigator.clipboard.writeText(code.value).then(done, function () { document.execCommand('copy'); done(); }); } else { document.execCommand('copy'); done(); }
						}
					}),
					' ',
					el('button', {
						type: 'button', class: 'button', text: __('Download .html', 'tablex'),
						onclick: function () {
							var a = el('a', { href: URL.createObjectURL(new Blob([r.data.document], { type: 'text/html;charset=utf-8' })), download: r.data.filename });
							document.body.appendChild(a); a.click(); a.remove();
						}
					}),
					' ', copied
				])
			]));
			if (S.dirty) { setStatus(__('Exported the last saved version (save first to include unsaved changes)', 'tablex'), 'warn'); }
		});
	}
	function duplicate() {
		if (S.dirty && !window.confirm(__('Duplicate the last saved version? Unsaved changes are not included.', 'tablex'))) { return; }
		api('tables/' + cfg.tableId + '/duplicate', 'POST').then(function (r) {
			if (!r.ok) { setStatus(r.data.message || __('Something went wrong. Reload the page and try again.', 'tablex'), 'error'); return; }
			S.dirty = false;
			window.location.href = cfg.editUrl + r.data.id;
		});
	}

	root.addEventListener('click', function (e) {
		var b = e.target.closest('[data-action]');
		if (!b || !actions[b.getAttribute('data-action')]) { return; }
		if (S.editing) { commitEdit(); }
		actions[b.getAttribute('data-action')]();
		if (b.getAttribute('data-action') !== 'save') { focusGrid(); }
	});
	document.addEventListener('keydown', function (e) {
		if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) { e.preventDefault(); save(); }
	});
	window.addEventListener('beforeunload', function (e) {
		if (S.dirty) { e.preventDefault(); e.returnValue = ''; }
	});

	/* ------------------------------------------------------------ tabs + Design Studio */
	var D = window.TableXDesignStudio;
	var studioLoaded = false;
	function showTab(name) {
		Array.prototype.forEach.call(root.querySelectorAll('.tbx-tab'), function (t) {
			var on = t.getAttribute('data-tab') === name;
			t.classList.toggle('is-active', on); t.setAttribute('aria-selected', on ? 'true' : 'false');
		});
		Array.prototype.forEach.call(root.querySelectorAll('.tbx-pane'), function (p) { p.hidden = p.getAttribute('data-pane') !== name; });
		if (name === 'design') { if (S.editing) { commitEdit(); } loadStudio(); refreshPreview(); }
	}
	Array.prototype.forEach.call(root.querySelectorAll('.tbx-tab'), function (t) { t.addEventListener('click', function () { showTab(t.getAttribute('data-tab')); }); });

	var designStatus = ref('design-status');
	var refreshPreview = D.debounce(function () {
		api('tables/' + cfg.tableId + '/preview', 'POST', payload()).then(function (r) {
			if (r.ok) { ref('design-preview').innerHTML = r.data.html; previewCss(r.data.css); } // Shared renderer output (cells escaped with wp_kses).
		});
	}, 250);
	var autosave = D.debounce(function () {
		designStatus.textContent = __('Saving…', 'tablex');
		api('tables/' + cfg.tableId + '/design', 'PUT', S.design).then(function (r) {
			designStatus.textContent = r.ok ? __('Design saved', 'tablex') : (r.data.message || __('Something went wrong. Reload the page and try again.', 'tablex'));
			designStatus.className = 'tbx-design-status ' + (r.ok ? 'is-ok' : 'is-error');
		});
	}, 700);
	function loadStudio(force) {
		if (studioLoaded && !force) { return; }
		studioLoaded = true;
		Promise.all([api('design/schema'), api('design/preset-previews'), api('tables/' + cfg.tableId + '/design')]).then(function (res) {
			if (!res[0].ok || !res[2].ok) { ref('studio').textContent = (res[0].data.message || res[2].data.message || __('Something went wrong. Reload the page and try again.', 'tablex')); return; }
			if (!S.design) { S.design = res[2].data.style; }
			D.mount(ref('studio'), {
				schema: res[0].data, previews: res[1].data, value: S.design, allowSitePreset: true, api: api,
				reload: function () { loadStudio(true); },
				onChange: function (v) { S.design = v; refreshPreview(); autosave(); }
			});
		});
	}
	Array.prototype.forEach.call(root.querySelectorAll('[data-device]'), function (b) {
		b.addEventListener('click', function () {
			Array.prototype.forEach.call(root.querySelectorAll('[data-device]'), function (x) { x.classList.toggle('is-active', x === b); });
			ref('design-preview').style.width = b.getAttribute('data-device');
		});
	});

	setStatus(__('Loading…', 'tablex'));
	api('tables/' + cfg.tableId).then(function (r) {
		if (!r.ok) { setStatus(r.data.message || __('Something went wrong. Reload the page and try again.', 'tablex'), 'error'); return; }
		load(r.data);
		setStatus('');
		focusGrid();
	});

	// Exposed for automated tests only.
	window.TableXEditorState = S;
})();
