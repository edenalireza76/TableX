/* TableX admin — vanilla JS, no build step. All user/source text is inserted via textContent. */
(function () {
	'use strict';
	var __ = (window.wp && window.wp.i18n) ? window.wp.i18n.__ : function (s) { return s; };
	var sprintf = (window.wp && window.wp.i18n) ? window.wp.i18n.sprintf : function (s) { var a = arguments, i = 1; return String(s).replace(/%(\d\$)?[sd]/g, function () { return a[i++]; }); };

	var cfg = window.TableXAdmin || {};
	var t = cfg.i18n || {};

	/** REST URL that works with pretty and plain permalinks and asks for the user's language. */
	function restUrl(path) {
		var u = cfg.root + path, i = u.indexOf('?');
		if (i !== -1) { u = u.slice(0, i + 1) + u.slice(i + 1).replace(/\?/g, '&'); }
		return u + (u.indexOf('?') === -1 ? '?' : '&') + '_locale=user';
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
	function show(node, yes) { node.classList.toggle('tablex-hidden', !yes); }
	function bytes(n) { return n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : n > 1024 ? (n / 1024).toFixed(1) + ' KB' : n + ' B'; }

	function badge(result) {
		var map = { verified: 'ok', warning: 'warn', partial: 'error', failed: 'error' };
		return el('span', { class: 'tablex-badge tablex-badge-' + (map[result] || 'muted'), text: t[result] || result });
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
		var wrap = el('div', { class: 'tablex-report' });
		/* translators: %d: import job number */
		wrap.appendChild(el('h2', { text: (report.source && report.source.title) || sprintf(__('Job #%d', 'tablex'), job.id) }));
		wrap.appendChild(el('p', {}, [badge(job.result || job.status)]));
		if (job.error) { wrap.appendChild(el('p', { class: 'tablex-error', text: job.error })); }
		if (report.source_checksum) {
			/* translators: %s: checksum */
			wrap.appendChild(el('p', { class: 'tablex-mono', text: sprintf(__('Source SHA-256: %s', 'tablex'), report.source_checksum) }));
			/* translators: %s: checksum */
			wrap.appendChild(el('p', { class: 'tablex-mono', text: sprintf(__('TableX SHA-256: %s', 'tablex'), report.target_checksum) }));
		}
		var checks = report.checks || {};
		var list = el('ul', { class: 'tablex-checks' });
		Object.keys(checks).forEach(function (name) {
			var c = checks[name];
			var line = (c.ok ? '✔ ' : '✘ ') + name;
			if (!c.ok && c.expected !== undefined) { line += ' (expected ' + c.expected + ', got ' + c.actual + ')'; }
			/* translators: %d: number of cells */
			if (!c.ok && c.bad_cells) { line += ' ' + sprintf(__('(%d cells differ)', 'tablex'), c.bad_cells); }
			list.appendChild(el('li', { class: c.ok ? 'ok' : 'bad', text: line }));
			if (!c.ok && c.mismatches) {
				c.mismatches.forEach(function (m) {
					/* translators: %1$d: row number, %2$d: column number */
					var rowCol = __('Row %1$d, column %2$d', 'tablex');
					/* translators: %d: row number */
					var rowOnly = __('Row %d', 'tablex');
					var where = m.col ? sprintf(rowCol, m.row, m.col) : sprintf(rowOnly, m.row);
					list.appendChild(el('li', { class: 'bad sub', text: where + ': ' + m.reason }));
				});
			}
		});
		wrap.appendChild(list);
		if (checks.stats && checks.stats.source) {
			var s = checks.stats.source;
			wrap.appendChild(el('p', { text: Object.keys(s).map(function (k) { return k + ': ' + s[k]; }).join(' · ') }));
		}
		(report.warnings || []).forEach(function (w) { wrap.appendChild(el('p', { class: 'tablex-warn', text: '⚠ ' + w })); });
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
				return el('div', { class: 'tablex-progress' }, [
					el('div', { class: 'tablex-progress-bar' }, [el('span', { style: 'width:' + p.progress + '%' })]),
					el('span', { text: p.stage + ' ' + p.progress + '%' })
				]);
			}
			if (p && p.status) {
				// Finished during the current queue: show the result now, not after the whole queue.
				return el('div', {}, [badge(p.result || p.status), p.target_table_id ? ' → #' + p.target_table_id : '']);
			}
			if (tb.tablex_table_id) {
				var res = tb.last_job && tb.last_job.result ? tb.last_job.result : 'verified';
				/* translators: %s: sync mode */
				return el('div', {}, [badge(res), ' → #' + tb.tablex_table_id + (tb.sync_mode && tb.sync_mode !== 'none' ? ' ' + sprintf(__('(%s sync)', 'tablex'), tb.sync_mode) : '')]);
			}
			if (tb.last_job && tb.last_job.status === 'failed') {
				return el('div', { title: tb.last_job.error || '' }, [badge(tb.last_job.result || 'failed')]);
			}
			return el('span', { class: 'tablex-muted', text: t.notImported });
		}

		function actions(tb) {
			var box = el('div', { class: 'tablex-actions' });
			box.appendChild(el('button', { type: 'button', class: 'button button-small', text: __('Preview', 'tablex'), onclick: function () { preview(tb.id); } }));
			if (tb.last_job && tb.last_job.id) {
				box.appendChild(el('button', { type: 'button', class: 'button button-small', text: __('Report', 'tablex'), onclick: function () { report(tb.last_job.id); } }));
			}
			if (tb.tablex_table_id) {
				box.appendChild(el('button', { type: 'button', class: 'button button-small', text: __('Sync now', 'tablex'), disabled: state.busy ? 'disabled' : null, onclick: function () { syncTable(tb.tablex_table_id).then(load); } }));
			} else {
				box.appendChild(el('button', { type: 'button', class: 'button button-small button-primary', text: tb.last_job && tb.last_job.status === 'failed' ? __('Retry', 'tablex') : __('Import', 'tablex'), onclick: function () { queue([tb.id]); } }));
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
				el('strong', { text: __('TablePress:', 'tablex') + ' ' }),
				/* translators: %1$d: number of tables, %2$s: TablePress version, %3$s: table scheme version, %4$s: how TablePress is read */
				env.available ? sprintf(__('%1$d tables · v%2$s · scheme %3$s · %4$s', 'tablex'), env.table_count, env.version, env.table_scheme, env.plugin_active ? __('active (official API)', 'tablex') : __('inactive (read-only direct adapter)', 'tablex')) : t.noTablePress
			]));
		}

		function load() {
			return api('sources/tablepress').then(function (r) {
				if (!r.ok) { ref(root, 'rows').textContent = (r.data && r.data.message) || __('Something went wrong. Reload the page and try again.', 'tablex'); return; }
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
				/* translators: %d: number of jobs */
				ref(root, 'resume-text').textContent = sprintf(__('%d unfinished import job(s).', 'tablex'), jobs.length) + ' ';
				box.querySelector('[data-action="resume"]').onclick = function () {
					runQueue(jobs.map(function (j) { return { sourceId: j.source_id, jobId: j.id }; }));
				};
			});
		}

		function preview(id) {
			api('sources/tablepress/' + encodeURIComponent(id) + '/preview').then(function (r) {
				if (!r.ok) { openDialog(el('p', { class: 'tablex-error', text: r.data.message || __('Something went wrong. Reload the page and try again.', 'tablex') })); return; }
				var d = r.data;
				var table = el('table', { class: 'widefat tablex-preview' });
				d.sample.forEach(function (row, i) {
					table.appendChild(el('tr', {}, row.map(function (cell) { return el(i === 0 ? 'th' : 'td', { text: cell }); })));
				});
				var box = el('div', {}, [
					el('h2', { text: d.title || id }),
					el('p', { text: d.rows + ' × ' + d.cols + ' · ' + d.meta.shortcode + ' · ' + d.meta.read_method }),
					d.description ? el('p', { text: d.description }) : null,
					el('div', { class: 'tablex-preview-scroll' }, [table]),
					/* translators: %d: number of rows */
					el('p', { class: 'tablex-muted', text: sprintf(__('Showing the first %d rows (raw cell content shown as text).', 'tablex'), d.sample.length) }),
					el('pre', { class: 'tablex-mono', text: JSON.stringify(d.settings, null, 2) })
				]);
				/* translators: %s: list of option names */
				if (d.unmapped.length) { box.appendChild(el('p', { class: 'tablex-warn', text: sprintf(__('Kept verbatim, not yet mapped: %s', 'tablex'), d.unmapped.join(', ')) })); }
				d.warnings.forEach(function (w) { box.appendChild(el('p', { class: 'tablex-warn', text: '⚠ ' + w })); });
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
			ids = ids.filter(function (id) { var tb = state.tables.filter(function (x) { return x.id === id; })[0]; return tb && !tb.tablex_table_id; });
			queue(ids);
		});
		root.querySelector('[data-action="stop"]').addEventListener('click', function () { state.stop = true; });

		load();
	}

	/* ---------------------------------------------------------------- Sync helper */
	function syncTable(tableId, resolution) {
		return api('tables/' + tableId + '/sync', 'POST', { resolution: resolution || '' }).then(function (r) {
			if (r.status === 409 && r.data.code === 'tablex_sync_conflict') {
				var choice = window.confirm(t.conflict) ? 'take_source' : 'keep_tablex';
				return syncTable(tableId, choice);
			}
			if (!r.ok) { window.alert((r.data && r.data.message) || __('Something went wrong. Reload the page and try again.', 'tablex')); return null; }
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
				if (!r.ok) { tbody.appendChild(el('tr', {}, [el('td', { colspan: '6', text: r.data.message || __('Something went wrong. Reload the page and try again.', 'tablex') })])); return; }
				if (!r.data.length) { tbody.appendChild(el('tr', {}, [el('td', { colspan: '6', text: '—' })])); return; }
				r.data.forEach(function (tb) {
					var src = el('td', {});
					if (tb.source) {
						var select = el('select', { 'aria-label': __('Sync mode', 'tablex') }, ['none', 'manual', 'auto'].map(function (m) {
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
					var acts = el('td', { class: 'tablex-actions' });
					acts.appendChild(el('a', { class: 'button button-small button-primary', href: cfg.editUrl + tb.id, text: __('Edit', 'tablex') }));
					if (tb.source && tb.source.status !== 'orphaned') {
						acts.appendChild(el('button', { type: 'button', class: 'button button-small', text: __('Sync now', 'tablex'), onclick: function () { syncTable(tb.id).then(load); } }));
					}
					acts.appendChild(el('button', {
						type: 'button', class: 'button button-small button-link-delete', text: __('Delete', 'tablex'),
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
		var imp = document.getElementById('tablex-import');
		var tbl = document.getElementById('tablex-tables');
		if (imp) { importPage(imp); }
		if (tbl) { tablesPage(tbl); }
	});
})();
