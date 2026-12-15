/* Tablix admin — vanilla JS, no build step. All user/source text is inserted via textContent. */
(function () {
	'use strict';

	var cfg = window.TablixAdmin || {};
	var t = cfg.i18n || {};

	function api(path, method, body) {
		return fetch(cfg.root + path, {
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

	function el(tag, attrs, children) {
		var node = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			if (attrs[k] === null || attrs[k] === undefined) { return; }
			if (k === 'text') { node.textContent = attrs[k]; }
			else if (k === 'class') { node.className = attrs[k]; }
			else if (k.indexOf('on') === 0) { node.addEventListener(k.slice(2), attrs[k]); }
			else { node.setAttribute(k, attrs[k]); }
		});
		(children || []).forEach(function (c) { if (c) { node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); } });
		return node;
	}

	function ref(root, name) { return root.querySelector('[data-ref="' + name + '"]'); }
	function show(node, yes) { node.classList.toggle('tablix-hidden', !yes); }
	function bytes(n) { return n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : n > 1024 ? (n / 1024).toFixed(1) + ' KB' : n + ' B'; }

	function badge(result) {
		var map = { verified: 'ok', warning: 'warn', partial: 'error', failed: 'error' };
		return el('span', { class: 'tablix-badge tablix-badge-' + (map[result] || 'muted'), text: t[result] || result });
	}

	/** Run a job step by step until it finishes, or until shouldStop() returns true. */
	function runJob(jobId, onProgress, shouldStop) {
		return new Promise(function (resolve) {
			function tick() {
				if (shouldStop && shouldStop()) { resolve(null); return; }
				api('jobs/' + jobId + '/step', 'POST').then(function (r) {
					if (!r.ok) { resolve({ status: 'failed', error: (r.data && r.data.message) || 'HTTP ' + r.status }); return; }
					onProgress(r.data);
					if (['completed', 'failed', 'cancelled'].indexOf(r.data.status) !== -1) { resolve(r.data); return; }
					setTimeout(tick, 50);
				}).catch(function (e) { resolve({ status: 'failed', error: String(e) }); });
			}
			tick();
		});
	}

	function reportView(job) {
		var report = job.report || {};
		var wrap = el('div', { class: 'tablix-report' });
		wrap.appendChild(el('h2', { text: (report.source && report.source.title) || ('Job #' + job.id) }));
		wrap.appendChild(el('p', {}, [badge(job.result || job.status)]));
		if (job.error) { wrap.appendChild(el('p', { class: 'tablix-error', text: job.error })); }
		if (report.source_checksum) {
			wrap.appendChild(el('p', { class: 'tablix-mono', text: 'source sha256: ' + report.source_checksum }));
			wrap.appendChild(el('p', { class: 'tablix-mono', text: 'tablix sha256: ' + report.target_checksum }));
		}
		var checks = report.checks || {};
		var list = el('ul', { class: 'tablix-checks' });
		Object.keys(checks).forEach(function (name) {
			var c = checks[name];
			var line = (c.ok ? '✔ ' : '✘ ') + name;
			if (!c.ok && c.expected !== undefined) { line += ' (expected ' + c.expected + ', got ' + c.actual + ')'; }
			if (!c.ok && c.bad_cells) { line += ' (' + c.bad_cells + ' cells differ)'; }
			list.appendChild(el('li', { class: c.ok ? 'ok' : 'bad', text: line }));
			if (!c.ok && c.mismatches) {
				c.mismatches.forEach(function (m) {
					list.appendChild(el('li', { class: 'bad sub', text: 'row ' + m.row + (m.col ? ', col ' + m.col : '') + ': ' + m.reason }));
				});
			}
		});
		wrap.appendChild(list);
		if (checks.stats && checks.stats.source) {
			var s = checks.stats.source;
			wrap.appendChild(el('p', { text: Object.keys(s).map(function (k) { return k + ': ' + s[k]; }).join(' · ') }));
		}
		(report.warnings || []).forEach(function (w) { wrap.appendChild(el('p', { class: 'tablix-warn', text: '⚠ ' + w })); });
		return wrap;
	}

	/* ---------------------------------------------------------------- Import page */
	function importPage(root) {
		var state = { tables: [], env: null, stop: false, busy: false, progress: {} };
		var dialog = ref(root, 'dialog');

		function openDialog(content) {
			var body = ref(root, 'dialog-body');
			body.textContent = '';
			body.appendChild(content);
			if (dialog.showModal) { dialog.showModal(); } else { dialog.setAttribute('open', ''); }
		}

		function statusCell(tb) {
			var p = state.progress[tb.id];
			if (p && ['completed', 'failed', 'cancelled'].indexOf(p.status) === -1) {
				return el('div', { class: 'tablix-progress' }, [
					el('div', { class: 'tablix-progress-bar' }, [el('span', { style: 'width:' + p.progress + '%' })]),
					el('span', { text: p.stage + ' ' + p.progress + '%' })
				]);
			}
			if (p && p.status) {
				// Finished during the current queue: show the result now, not after the whole queue.
				return el('div', {}, [badge(p.result || p.status), p.target_table_id ? ' → #' + p.target_table_id : '']);
			}
			if (tb.tablix_table_id) {
				var res = tb.last_job && tb.last_job.result ? tb.last_job.result : 'verified';
				return el('div', {}, [badge(res), ' → #' + tb.tablix_table_id + (tb.sync_mode && tb.sync_mode !== 'none' ? ' (' + tb.sync_mode + ' sync)' : '')]);
			}
			if (tb.last_job && tb.last_job.status === 'failed') {
				return el('div', { title: tb.last_job.error || '' }, [badge(tb.last_job.result || 'failed')]);
			}
			return el('span', { class: 'tablix-muted', text: t.notImported });
		}

		function actions(tb) {
			var box = el('div', { class: 'tablix-actions' });
			box.appendChild(el('button', { type: 'button', class: 'button button-small', text: 'Preview', onclick: function () { preview(tb.id); } }));
			if (tb.last_job && tb.last_job.id) {
				box.appendChild(el('button', { type: 'button', class: 'button button-small', text: 'Report', onclick: function () { report(tb.last_job.id); } }));
			}
			if (tb.tablix_table_id) {
				box.appendChild(el('button', { type: 'button', class: 'button button-small', text: 'Sync now', disabled: state.busy ? 'disabled' : null, onclick: function () { syncTable(tb.tablix_table_id).then(load); } }));
			} else {
				box.appendChild(el('button', { type: 'button', class: 'button button-small button-primary', text: tb.last_job && tb.last_job.status === 'failed' ? 'Retry' : 'Import', onclick: function () { queue([tb.id]); } }));
			}
			return box;
		}

		function render() {
			var tbody = ref(root, 'rows');
			var q = (ref(root, 'search').value || '').toLowerCase();
			tbody.textContent = '';
			var rows = state.tables.filter(function (tb) { return !q || tb.id.toLowerCase().indexOf(q) !== -1 || (tb.name || '').toLowerCase().indexOf(q) !== -1; });
			if (!rows.length) {
				tbody.appendChild(el('tr', {}, [el('td', { colspan: '7', text: state.tables.length ? '—' : t.noTablePress })]));
				return;
			}
			rows.forEach(function (tb) {
				tbody.appendChild(el('tr', { 'data-id': tb.id }, [
					el('th', { class: 'check-column' }, [el('input', { type: 'checkbox', value: tb.id, 'data-select': '1' })]),
					el('td', { text: tb.id }),
					el('td', { text: tb.name || '(untitled)' }),
					el('td', {}, [el('bdi', { dir: 'ltr', text: tb.rows + ' × ' + tb.cols })]),
					el('td', { text: bytes(tb.bytes) + (tb.error ? ' — ' + tb.error : '') }),
					el('td', {}, [statusCell(tb)]),
					el('td', {}, [actions(tb)])
				]));
			});
		}

		function renderEnv(env) {
			var box = ref(root, 'env');
			box.textContent = '';
			box.appendChild(el('p', {}, [
				el('strong', { text: 'TablePress: ' }),
				env.available ? env.table_count + ' tables · v' + env.version + ' · scheme ' + env.table_scheme + ' · ' + (env.plugin_active ? 'active (official API)' : 'inactive (read-only direct adapter)') : t.noTablePress
			]));
		}

		function load() {
			return api('sources/tablepress').then(function (r) {
				if (!r.ok) { ref(root, 'rows').textContent = (r.data && r.data.message) || 'Error'; return; }
				state.env = r.data.environment;
				state.tables = r.data.tables;
				renderEnv(state.env);
				render();
			}).then(checkResume);
		}

		function checkResume() {
			return api('jobs').then(function (r) {
				var jobs = (r.ok && r.data) || [];
				var box = ref(root, 'resume');
				show(box, jobs.length > 0 && !state.busy);
				ref(root, 'resume-text').textContent = jobs.length + ' unfinished import job(s). ';
				box.querySelector('[data-action="resume"]').onclick = function () {
					runQueue(jobs.map(function (j) { return { sourceId: j.source_id, jobId: j.id }; }));
				};
			});
		}

		function preview(id) {
			api('sources/tablepress/' + encodeURIComponent(id) + '/preview').then(function (r) {
				if (!r.ok) { openDialog(el('p', { class: 'tablix-error', text: r.data.message || 'Error' })); return; }
				var d = r.data;
				var table = el('table', { class: 'widefat tablix-preview' });
				d.sample.forEach(function (row, i) {
					table.appendChild(el('tr', {}, row.map(function (cell) { return el(i === 0 ? 'th' : 'td', { text: cell }); })));
				});
				var box = el('div', {}, [
					el('h2', { text: d.title || id }),
					el('p', { text: d.rows + ' × ' + d.cols + ' · ' + d.meta.shortcode + ' · ' + d.meta.read_method }),
					d.description ? el('p', { text: d.description }) : null,
					el('div', { class: 'tablix-preview-scroll' }, [table]),
					el('p', { class: 'tablix-muted', text: 'Showing first ' + d.sample.length + ' rows (raw cell content shown as text).' }),
					el('pre', { class: 'tablix-mono', text: JSON.stringify(d.settings, null, 2) })
				]);
				if (d.unmapped.length) { box.appendChild(el('p', { class: 'tablix-warn', text: 'Kept verbatim, not yet mapped: ' + d.unmapped.join(', ') })); }
				d.warnings.forEach(function (w) { box.appendChild(el('p', { class: 'tablix-warn', text: '⚠ ' + w })); });
				openDialog(box);
			});
		}

		function report(jobId) {
			api('jobs/' + jobId).then(function (r) { if (r.ok) { openDialog(reportView(r.data)); } });
		}

		function queue(ids) {
			var syncMode = ref(root, 'sync-mode').value;
			runQueue(ids.map(function (id) { return { sourceId: id, jobId: null, syncMode: syncMode }; }));
		}

		function runQueue(items) {
			if (state.busy || !items.length) { if (!items.length) { window.alert(t.noSelection); } return; }
			state.busy = true;
			state.stop = false;
			show(root.querySelector('[data-action="stop"]'), true);
			show(ref(root, 'resume'), false);
			var overall = ref(root, 'overall');
			show(overall, true);
			var done = 0;
			var summary = { verified: 0, warning: 0, partial: 0, failed: 0 };

			function updateOverall() {
				ref(root, 'overall-bar').style.width = Math.round((done / items.length) * 100) + '%';
				ref(root, 'overall-text').textContent = done + ' / ' + items.length + ' — ✔ ' + summary.verified + ' · ⚠ ' + summary.warning + ' · ✘ ' + (summary.partial + summary.failed);
			}
			updateOverall();

			var chain = Promise.resolve();
			items.forEach(function (item) {
				chain = chain.then(function () {
					if (state.stop) { return; }
					var start = item.jobId
						? Promise.resolve({ ok: true, data: { id: item.jobId } })
						: (function () {
							var tb = state.tables.filter(function (x) { return x.id === item.sourceId; })[0];
							if (tb && tb.last_job && tb.last_job.status === 'failed') { return api('jobs/' + tb.last_job.id + '/retry', 'POST'); }
							return api('jobs', 'POST', { source_type: 'tablepress', source_id: item.sourceId, sync_mode: item.syncMode || 'none' });
						})();
					return start.then(function (r) {
						if (!r.ok) {
							summary.failed++;
							state.progress[item.sourceId] = { status: 'failed' };
							return;
						}
						return runJob(r.data.id, function (job) {
							state.progress[item.sourceId] = job;
							render();
						}, function () { return state.stop; }).then(function (job) {
							if (job) { summary[job.result] = (summary[job.result] || 0) + 1; }
						});
					}).then(function () { done++; updateOverall(); });
				});
			});

			chain.then(function () {
				state.busy = false;
				show(root.querySelector('[data-action="stop"]'), false);
				if (state.stop) { ref(root, 'overall-text').textContent += ' — ' + t.stopped; }
				state.progress = {};
				return load();
			});
		}

		ref(root, 'search').addEventListener('input', render);
		root.querySelector('[data-action="select-all"]').addEventListener('change', function (e) {
			Array.prototype.forEach.call(root.querySelectorAll('[data-select]'), function (cb) { cb.checked = e.target.checked; });
		});
		root.querySelector('[data-action="import-selected"]').addEventListener('click', function () {
			var ids = Array.prototype.map.call(root.querySelectorAll('[data-select]:checked'), function (cb) { return cb.value; });
			ids = ids.filter(function (id) { var tb = state.tables.filter(function (x) { return x.id === id; })[0]; return tb && !tb.tablix_table_id; });
			queue(ids);
		});
		root.querySelector('[data-action="stop"]').addEventListener('click', function () { state.stop = true; });

		load();
	}

	/* ---------------------------------------------------------------- Sync helper */
	function syncTable(tableId, resolution) {
		return api('tables/' + tableId + '/sync', 'POST', { resolution: resolution || '' }).then(function (r) {
			if (r.status === 409 && r.data.code === 'tablix_sync_conflict') {
				var choice = window.confirm(t.conflict) ? 'take_source' : 'keep_tablix';
				return syncTable(tableId, choice);
			}
			if (!r.ok) { window.alert((r.data && r.data.message) || 'Error'); return null; }
			if (r.data.action === 'none') { window.alert(t.upToDate); return null; }
			if (r.data.action === 'job') {
				return runJob(r.data.job.id, function () {}).then(function (job) {
					if (job && job.status !== 'completed') { window.alert((job.error || job.result || 'failed')); }
					return job;
				});
			}
			return null;
		});
	}

	/* ---------------------------------------------------------------- Tables page */
	function tablesPage(root) {
		function load() {
			api('tables').then(function (r) {
				var tbody = ref(root, 'rows');
				tbody.textContent = '';
				if (!r.ok) { tbody.appendChild(el('tr', {}, [el('td', { colspan: '6', text: r.data.message || 'Error' })])); return; }
				if (!r.data.length) { tbody.appendChild(el('tr', {}, [el('td', { colspan: '6', text: '—' })])); return; }
				r.data.forEach(function (tb) {
					var src = el('td', {});
					if (tb.source) {
						var select = el('select', { 'aria-label': 'Sync mode' }, ['none', 'manual', 'auto'].map(function (m) {
							var o = el('option', { value: m, text: m === 'none' ? 'one-time' : m });
							if (m === tb.source.sync_mode) { o.selected = true; }
							return o;
						}));
						select.addEventListener('change', function () { api('tables/' + tb.id + '/sync-mode', 'POST', { mode: select.value }); });
						src.appendChild(el('div', { text: tb.source.type + ' #' + tb.source.id + ' · ' + tb.source.status }));
						src.appendChild(select);
					} else {
						src.textContent = '—';
					}
					var acts = el('td', { class: 'tablix-actions' });
					acts.appendChild(el('a', { class: 'button button-small button-primary', href: cfg.editUrl + tb.id, text: 'Edit' }));
					if (tb.source && tb.source.status !== 'orphaned') {
						acts.appendChild(el('button', { type: 'button', class: 'button button-small', text: 'Sync now', onclick: function () { syncTable(tb.id).then(load); } }));
					}
					acts.appendChild(el('button', {
						type: 'button', class: 'button button-small button-link-delete', text: 'Delete',
						onclick: function () {
							if (!window.confirm(t.confirmDelete)) { return; }
							api('tables/' + tb.id + '?confirm=true', 'DELETE').then(load);
						}
					}));
					tbody.appendChild(el('tr', {}, [
						el('td', { text: String(tb.id) }),
						el('td', {}, [el('a', { href: cfg.editUrl + tb.id, text: tb.title || '(untitled)' })]),
						el('td', {}, [el('bdi', { dir: 'ltr', text: tb.rows + ' × ' + tb.cols })]),
						el('td', {}, [el('code', { text: tb.shortcode })]),
						src,
						acts
					]));
				});
			});
		}
		load();
	}

	document.addEventListener('DOMContentLoaded', function () {
		var imp = document.getElementById('tablix-import');
		var tbl = document.getElementById('tablix-tables');
		if (imp) { importPage(imp); }
		if (tbl) { tablesPage(tbl); }
	});
})();
