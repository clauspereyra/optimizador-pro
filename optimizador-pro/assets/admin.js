/* Optimizador Pro – panel */
(function () {
	'use strict';
	if (typeof OPRO === 'undefined') { return; }

	// v2.16: la pantalla Seguridad llega codificada (algunos hostings la cortan por los fragmentos de código que muestra).
	var inert = document.getElementById('opro-inert');
	if (inert) {
		var tpl = document.createElement('template');
		tpl.innerHTML = new TextDecoder().decode(Uint8Array.from(atob(inert.getAttribute('data-html')), function (c) { return c.charCodeAt(0); }));
		inert.replaceWith(tpl.content);
		var goTo = window.location.hash.length > 1 && document.getElementById(window.location.hash.slice(1));
		if (goTo) { goTo.scrollIntoView(); }
	}

	var toastTimer;
	function toast(msg, isError) {
		var t = document.getElementById('opro-toast');
		if (!t) { return; }
		t.textContent = msg;
		t.className = 'opro-toast is-visible' + (isError ? ' is-error' : '');
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () { t.className = 'opro-toast'; }, 6000);
	}

	function post(action, data) {
		var body = new URLSearchParams();
		body.append('action', action);
		body.append('nonce', OPRO.nonce);
		Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
		return fetch(OPRO.ajax, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) {
				return r.text().then(function (txt) {
					var json;
					try { json = JSON.parse(txt); } catch (e) { throw new Error(OPRO.i18n.error + ' (HTTP ' + r.status + ')'); }
					if (json === -1 || json === 0 || r.status === 403 && !json.data) { throw new Error(OPRO.i18n.expired); }
					if (!json.success) { throw new Error((json.data && json.data.message) || OPRO.i18n.error); }
					return json.data;
				});
			});
	}

	function progress(text) {
		var p = document.getElementById('opro-progress');
		if (!p) { return; }
		if (text) {
			p.hidden = false;
			p.querySelector('.opro-progress-text').textContent = text;
		} else {
			p.hidden = true;
		}
	}

	function lockButtons(lock) {
		document.querySelectorAll('#opro-run, .opro-psi').forEach(function (b) { b.disabled = lock; });
	}

	// Ejecutar auditoría.
	var run = document.getElementById('opro-run');
	if (run) {
		run.addEventListener('click', function () {
			lockButtons(true);
			progress(OPRO.i18n.running);
			post('opro_run_audit').then(function () {
				window.location.reload();
			}).catch(function (e) {
				progress(false);
				lockButtons(false);
				toast(e.message, true);
			});
		});
	}

	// PageSpeed.
	document.querySelectorAll('.opro-psi').forEach(function (btn) {
		btn.addEventListener('click', function () {
			lockButtons(true);
			progress(OPRO.i18n.psi);
			var u = document.getElementById('opro-why-url');
			post('opro_pagespeed', { strategy: btn.getAttribute('data-strategy'), url: u ? u.value : '' }).then(function () {
				if (!u) { window.location.reload(); return; }
				var to = new URL(window.location.href);
				to.searchParams.set('pagina', u.value);
				window.location.href = to.href;
			}).catch(function (e) {
				progress(false);
				lockButtons(false);
				toast(e.message, true);
			});
		});
	});

	// Arreglar.
	document.querySelectorAll('.opro-fix-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var fix = btn.getAttribute('data-fix');
			btn.disabled = true;
			btn.textContent = OPRO.i18n.applying;
			post('opro_apply_fix', { fix: fix }).then(function (data) {
				document.querySelectorAll('.opro-fix-btn[data-fix="' + fix + '"]').forEach(function (b) {
					b.disabled = true;
					b.textContent = OPRO.i18n.applied;
					b.classList.add('is-done');
				});
				toast((data && data.message) ? data.message + ' ' + OPRO.i18n.rerun : OPRO.i18n.rerun);
			}).catch(function (e) {
				btn.disabled = false;
				btn.textContent = OPRO.i18n.fix;
				toast(e.message, true);
			});
		});
	});

	// Filtros.
	var currentFilter = 'all';
	var showOk = document.getElementById('opro-showok');
	function applyFilter() {
		var showAll = showOk && showOk.checked;
		var visible = 0;
		document.querySelectorAll('.opro-finding').forEach(function (el) {
			var catOk = currentFilter === 'all' || el.getAttribute('data-cat') === currentFilter;
			var statusOk = showAll || el.getAttribute('data-status') !== 'ok';
			el.hidden = !(catOk && statusOk);
			if (!el.hidden) { visible++; }
		});
		var empty = document.getElementById('opro-empty-filter');
		if (empty) { empty.hidden = visible > 0; }
		document.querySelectorAll('.opro-chip').forEach(function (c) {
			var active = c.getAttribute('data-filter') === currentFilter;
			c.classList.toggle('is-active', active);
			c.setAttribute('aria-pressed', active ? 'true' : 'false');
		});
	}
	document.querySelectorAll('.opro-chip, .opro-score[data-filter]').forEach(function (chip) {
		chip.addEventListener('click', function () {
			currentFilter = chip.getAttribute('data-filter');
			applyFilter();
			var list = document.querySelector('.opro-filters');
			if (list && chip.classList.contains('opro-score')) { list.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
		});
	});
	if (showOk) { showOk.addEventListener('change', applyFilter); }

	// Copiar (informe, plan o un texto sugerido).
	function copyText(text, okMsg) {
		var ta = document.createElement('textarea');
		ta.value = text;
		ta.setAttribute('readonly', '');
		ta.style.position = 'fixed';
		ta.style.left = '-9999px';
		var fallback = function () {
			document.body.appendChild(ta);
			ta.select();
			var ok = false;
			try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
			document.body.removeChild(ta);
			toast(ok ? okMsg : OPRO.i18n.copyfail, !ok);
		};
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(function () { toast(okMsg); }).catch(fallback);
		} else {
			fallback();
		}
	}
	document.querySelectorAll('.opro-copy-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var src = document.getElementById(btn.getAttribute('data-target'));
			if (src) { copyText(src.value, OPRO.i18n.copied); }
		});
	});
	document.querySelectorAll('.opro-copy-text').forEach(function (btn) {
		btn.addEventListener('click', function () {
			copyText(btn.getAttribute('data-copy') || '', OPRO.i18n.copiedOne);
		});
	});

	// Plan: marcar tareas.
	document.querySelectorAll('.opro-task-check').forEach(function (cb) {
		cb.addEventListener('change', function () {
			var li = cb.closest('.opro-task');
			if (li) { li.classList.toggle('is-done', cb.checked); }
			post('opro_plan_toggle', { task: cb.getAttribute('data-task'), done: cb.checked ? '1' : '0' }).then(function (data) {
				if (data && data.progress) {
					var p = data.progress;
					var label = document.getElementById('opro-plan-progress');
					if (label) { label.textContent = p.label || (p.done + ' / ' + p.total + ' (' + p.percent + '%)'); }
					var fill = document.querySelector('.opro-progressbar-fill');
					if (fill) { fill.style.width = p.percent + '%'; }
					var bar = document.querySelector('.opro-progressbar');
					if (bar) { bar.setAttribute('aria-valuenow', p.percent); }
				}
				var details = cb.closest('.opro-phase');
				if (details) {
					var all = details.querySelectorAll('.opro-task-check');
					var done = details.querySelectorAll('.opro-task-check:checked');
					var count = details.querySelector('.opro-phase-count');
					if (count) { count.textContent = done.length + '/' + all.length; }
					details.classList.toggle('is-complete', all.length === done.length);
				}
			}).catch(function (e) {
				cb.checked = !cb.checked;
				if (li) { li.classList.toggle('is-done', cb.checked); }
				toast(e.message, true);
			});
		});
	});

	// Páginas: análisis una por una (evita los límites de tiempo del servidor).
	var pagesRun = document.getElementById('opro-pages-run');
	if (pagesRun) {
		pagesRun.addEventListener('click', function () {
			pagesRun.disabled = true;
			progress('…');
			post('opro_pages_list').then(function (data) {
				var list = (data && data.targets) || [];
				var i = 0;
				var failed = [];
				var leaving = function (e) { e.preventDefault(); e.returnValue = ''; };
				window.addEventListener('beforeunload', leaving);
				var finish = function () {
					window.removeEventListener('beforeunload', leaving);
					if (!failed.length) { window.location.reload(); return; }
					progress(false);
					toast(OPRO.i18n.pagesFailed.replace('%d', function () { return failed.length; }) + ' ' + failed.join(' · '), true);
					pagesRun.disabled = false;
					pagesRun.textContent = OPRO.i18n.pagesSee;
					pagesRun.onclick = function () { window.location.reload(); };
				};
				var next = function () {
					if (i >= list.length) { finish(); return; }
					var t = list[i];
					progress(OPRO.i18n.pages.replace('%1$d', i + 1).replace('%2$d', list.length).replace('%3$s', function () { return t.title; }));
					post('opro_page_analyze', { id: t.id }).then(function () {
						i++;
						setTimeout(next, 800);
					}, function (e) {
						if (e.message === OPRO.i18n.expired) {
							window.removeEventListener('beforeunload', leaving);
							progress(false);
							pagesRun.disabled = false;
							toast(e.message, true);
							return;
						}
						failed.push(t.title + ': ' + e.message);
						i++;
						next();
					});
				};
				next();
			}).catch(function (e) {
				progress(false);
				pagesRun.disabled = false;
				toast(e.message, true);
			});
		});
	}

	// v0.3: arreglos automáticos.
	function runAction(btn, action, data, confirmMsg, reload) {
		if (confirmMsg && !window.confirm(confirmMsg)) { return; }
		var original = btn.textContent;
		btn.disabled = true;
		btn.textContent = OPRO.i18n.applying;
		post(action, data).then(function (res) {
			var list = (res && res.changed) ? ' (' + res.changed.slice(0, 6).join(' · ') + ')' : '';
			toast(OPRO.i18n.applyDone + list);
			if (reload) {
				setTimeout(function () { window.location.reload(); }, 1400);
			} else {
				btn.textContent = btn.classList.contains('opro-apply-meta') ? OPRO.i18n.appliedMeta : OPRO.i18n.applied;
				btn.classList.add('is-done');
				btn.disabled = false;
			}
		}).catch(function (e) {
			btn.disabled = false;
			btn.textContent = original;
			toast(e.message, true);
		});
	}
	document.querySelectorAll('.opro-preset-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			runAction(btn, 'opro_apply_preset', { preset: btn.getAttribute('data-preset') }, btn.getAttribute('data-confirm') || OPRO.i18n.confirmPreset, true);
		});
	});
	document.querySelectorAll('.opro-undo-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			btn.disabled = true;
			post('opro_undo', { change: btn.getAttribute('data-change') }).then(function (res) {
				var sk = res && res.skipped ? parseInt(res.skipped, 10) : 0;
				toast(OPRO.i18n.undone + (sk ? ' ' + OPRO.i18n.skipped.replace('%d', sk) : ''), sk > 0);
				setTimeout(function () { window.location.reload(); }, 900);
			}).catch(function (e) {
				btn.disabled = false;
				toast(e.message, true);
			});
		});
	});
	document.querySelectorAll('.opro-snippet-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			runAction(btn, 'opro_snippet', { id: btn.getAttribute('data-id'), active: btn.getAttribute('data-active') }, OPRO.i18n.confirmSnippet, true);
		});
	});
	document.querySelectorAll('.opro-apply-meta').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var input = document.getElementById(btn.getAttribute('data-for'));
			if (!input || !input.value.trim()) { return; }
			runAction(btn, 'opro_apply_meta', { post_id: btn.getAttribute('data-post'), field: btn.getAttribute('data-field'), value: input.value.trim() }, '', false);
		});
	});
	var bulk = document.getElementById('opro-meta-bulk');
	if (bulk) {
		bulk.addEventListener('click', function () {
			runAction(bulk, 'opro_apply_meta_bulk', {}, OPRO.i18n.confirmBulk, true);
		});
	}
	document.querySelectorAll('.opro-sg-input').forEach(function (input) {
		input.addEventListener('input', function () {
			var c = document.querySelector('.opro-sg-count[data-for="' + input.id + '"]');
			if (c) { c.textContent = input.value.length; }
			var b = document.querySelector('.opro-apply-meta[data-for="' + input.id + '"]');
			if (b && b.classList.contains('is-done')) { b.classList.remove('is-done'); b.textContent = OPRO.i18n.apply; }
		});
	});
	document.querySelectorAll('.opro-copy-field').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var input = document.getElementById(btn.getAttribute('data-for'));
			if (input) { copyText(input.value, OPRO.i18n.copiedOne); }
		});
	});

	// v0.4: seguridad.
	function fmt(tpl, a, b, c) {
		return tpl.replace('%1$d', a).replace('%2$d', b).replace('%3$d', c).replace('%3$s', function () { return String(c); });
	}
	// Pausa entre pedidos: en hosting compartido deja respirar al servidor (evita errores 504).
	function pause(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
	function guardLeave(on) {
		var h = guardLeave._h || (guardLeave._h = function (e) { e.preventDefault(); e.returnValue = ''; });
		if (on) { window.addEventListener('beforeunload', h); } else { window.removeEventListener('beforeunload', h); }
	}
	function secFail(btn, e) {
		guardLeave(false);
		progress(false);
		if (btn) { btn.disabled = false; }
		toast(e.message, true);
	}
	function reloadTo(hash) {
		guardLeave(false);
		if (hash) { window.location.hash = hash; }
		window.location.reload();
	}
	var integ = document.getElementById('opro-sec-integrity');
	if (integ) {
		integ.addEventListener('click', function () {
			integ.disabled = true;
			guardLeave(true);
			progress(OPRO.i18n.secCore);
			post('opro_sec_core').then(function () {
				return post('opro_sec_plugins_list');
			}).then(function (data) {
				var list = (data && data.plugins) || [];
				var i = 0;
				var next = function () {
					if (i >= list.length) {
						return post('opro_sec_plugins_done').then(function () { reloadTo('opro-integrity'); });
					}
					var p = list[i];
					progress(fmt(OPRO.i18n.secPlugins, i + 1, list.length, p.name));
					return post('opro_sec_plugin', { arg: p.slug }).catch(function () { return null; }).then(function () { i++; return pause(400).then(next); });
				};
				return next();
			}).catch(function (e) { secFail(integ, e); });
		});
	}
	var repair = document.getElementById('opro-core-repair');
	if (repair) {
		repair.addEventListener('click', function () {
			if (!window.confirm(OPRO.i18n.confirmRepair)) { return; }
			repair.disabled = true;
			guardLeave(true);
			var step = function (offset) {
				return post('opro_sec_core_repair', { arg: offset }).then(function (r) {
					progress(fmt(OPRO.i18n.repairing, r.done, r.total, 0));
					if (r.finished) { reloadTo('opro-integrity'); return null; }
					return pause(500).then(function () { return step(r.done); });
				});
			};
			progress(fmt(OPRO.i18n.repairing, 0, 0, 0));
			step(0).catch(function (e) { secFail(repair, e); });
		});
	}
	var scan = document.getElementById('opro-sec-scan');
	if (scan) {
		scan.addEventListener('click', function () {
			var sib = document.getElementById('opro-scan-siblings');
			scan.disabled = true;
			guardLeave(true);
			progress(OPRO.i18n.secScanStart);
			post('opro_sec_scan_start', { arg: sib && sib.checked ? '1' : '0' }).then(function (d) {
				var total = d.total;
				var step = function (offset) {
					return post('opro_sec_scan_batch', { arg: offset }).then(function (r) {
						progress(fmt(OPRO.i18n.secScan, r.done, r.total, r.found));
						if (r.finished) { reloadTo('opro-scanner'); return null; }
						return pause(700).then(function () { return step(r.done); });
					});
				};
				progress(fmt(OPRO.i18n.secScan, 0, total, 0));
				return step(0);
			}).catch(function (e) { secFail(scan, e); });
		});
	}
	var dbBtn = document.getElementById('opro-sec-db');
	if (dbBtn) {
		dbBtn.addEventListener('click', function () {
			dbBtn.disabled = true;
			progress(OPRO.i18n.secDb);
			post('opro_sec_db').then(function () { reloadTo('opro-db'); }).catch(function (e) { secFail(dbBtn, e); });
		});
	}
	var bulkSpecs = [];
	function simple(selector, action, attr, confirmKey, hash, extra) {
		bulkSpecs.push({ sel: selector, action: action, attr: attr, confirmKey: confirmKey, hash: hash, extra: extra });
		document.querySelectorAll(selector).forEach(function (btn) {
			btn.addEventListener('click', function () {
				var ck = typeof confirmKey === 'function' ? confirmKey(btn) : confirmKey;
				if (ck && !window.confirm(OPRO.i18n[ck])) { return; }
				btn.disabled = true;
				var data = { arg: btn.getAttribute(attr) };
				if (extra) { extra(btn, data); }
				post(action, data).then(function () { toast(OPRO.i18n.applyDone); setTimeout(function () { reloadTo(hash); }, 700); }).catch(function (e) { btn.disabled = false; toast(e.message, true); });
			});
		});
	}
	simple('.opro-cron-del', 'opro_sec_cron_del', 'data-sig', 'confirmCron', 'opro-db', function (b, d) { d.hook = b.getAttribute('data-hook'); });
	simple('.opro-quar-btn', 'opro_sec_quarantine', 'data-path', 'confirmQuar', 'opro-quarantine');
	simple('.opro-ignore-btn', 'opro_sec_ignore', 'data-path', '', 'opro-scanner');
	simple('.opro-restore-btn', 'opro_sec_restore', 'data-id', '', 'opro-quarantine');
	simple('.opro-purge-btn', 'opro_sec_purge', 'data-id', 'confirmPurge', 'opro-quarantine');
	simple('.opro-dellog-btn', 'opro_sec_dellog', 'data-path', 'confirmDellog', 'opro-integrity');
	simple('.opro-red-del', 'opro_red_del', 'data-id', '', 'opro-red-list');
	simple('.opro-404-ign', 'opro_404_ign', 'data-path', '', 'opro-404');
	simple('.opro-sug-ign', 'opro_sug_ign', 'data-path', '', 'opro-red-sug');
	// v1.0.5: redirecciones.
	var redSave = function (from, to, code, btn) {
		btn.disabled = true;
		post('opro_red', { from: from, to: to, code: code }).then(function () { toast(OPRO.i18n.redDone); setTimeout(function () { reloadTo('opro-red-list'); }, 700); }).catch(function (e) { btn.disabled = false; toast(e.message, true); });
	};
	var rs = document.getElementById('opro-red-save');
	if (rs) {
		rs.addEventListener('click', function () {
			redSave(document.getElementById('opro-red-from').value, document.getElementById('opro-red-to').value, document.getElementById('opro-red-code').value, rs);
		});
	}
	document.querySelectorAll('.opro-red-quick').forEach(function (b) {
		b.addEventListener('click', function () {
			var inp = b.closest('tr').querySelector('.opro-red-to');
			if (!inp.value) { inp.focus(); toast(OPRO.i18n.redNeedTo, true); return; }
			redSave(b.getAttribute('data-from'), inp.value, '301', b);
		});
	});
	document.querySelectorAll('.opro-red-fill').forEach(function (b) {
		b.addEventListener('click', function () {
			var f = document.getElementById('opro-red-from');
			if (!f) { return; }
			f.value = b.getAttribute('data-from');
			document.getElementById('opro-red-add').scrollIntoView({ behavior: 'smooth', block: 'center' });
			setTimeout(function () { document.getElementById('opro-red-to').focus(); }, 400);
		});
	});
	var ri = document.getElementById('opro-red-import');
	if (ri) {
		ri.addEventListener('click', function () {
			ri.disabled = true;
			post('opro_red', { op: 'import' }).then(function (r) { toast(OPRO.i18n.redImported.replace('%1$d', r.imported).replace('%2$d', r.skipped)); setTimeout(function () { reloadTo('opro-red-list'); }, 1500); }).catch(function (e) { ri.disabled = false; toast(e.message, true); });
		});
	}
	var hardIdx = bulkSpecs.length;
	simple('.opro-hard-btn', 'opro_hard_set', 'data-key', function (b) { return b.getAttribute('data-on') === '1' ? 'confirmHard' : ''; }, 'opro-hardening', function (b, d) { d.on = b.getAttribute('data-on'); });
	['opro-mon-check', 'opro-mon-baseline'].forEach(function (id) {
		var b = document.getElementById(id);
		if (!b) { return; }
		b.addEventListener('click', function () {
			b.disabled = true;
			progress(OPRO.i18n.secMon);
			post(id === 'opro-mon-check' ? 'opro_mon_check' : 'opro_mon_baseline').then(function () { reloadTo('opro-monitor'); }).catch(function (e) { secFail(b, e); });
		});
	});

	// v0.5: Primeros pasos.
	document.querySelectorAll('.opro-ob-audit').forEach(function (b) {
		b.addEventListener('click', function () {
			document.querySelectorAll('.opro-ob-audit, .opro-psi').forEach(function (x) { x.disabled = true; });
			progress(OPRO.i18n.running);
			post('opro_run_audit').then(function () { window.location.reload(); }).catch(function (e) {
				progress(false);
				document.querySelectorAll('.opro-ob-audit, .opro-psi').forEach(function (x) { x.disabled = false; });
				toast(e.message, true);
			});
		});
	});
	document.querySelectorAll('.opro-ob-quick').forEach(function (b) {
		b.addEventListener('click', function () {
			if (!window.confirm(OPRO.i18n.confirmQuick)) { return; }
			b.disabled = true;
			b.textContent = OPRO.i18n.applying;
			post('opro_onboard', { op: 'quickfix' }).then(function (res) {
				var msg = OPRO.i18n.applyDone;
				if (res && res.changed && res.changed.length) { msg += ' (' + res.changed.join(' · ') + ')'; }
				if (res && res.failed && res.failed.length) { msg += ' — ' + res.failed.join(' · '); }
				toast(msg, res && res.failed && res.failed.length > 0);
				setTimeout(function () { window.location.reload(); }, 1600);
			}).catch(function (e) { b.disabled = false; toast(e.message, true); });
		});
	});
	document.querySelectorAll('.opro-ob-mark, .opro-ob-dismiss').forEach(function (b) {
		b.addEventListener('click', function () {
			var op = b.getAttribute('data-op');
			if (op === 'skip' && !window.confirm(OPRO.i18n.confirmSkip)) { return; }
			b.disabled = true;
			post('opro_onboard', { op: op, step: b.getAttribute('data-step') || '' }).then(function () {
				var u = new URL(window.location.href);
				u.searchParams.set('tab', 'inicio');
				u.hash = '';
				window.location.href = u.toString();
			}).catch(function (e) { b.disabled = false; toast(e.message, true); });
		});
	});
	// Abrir un paso enlazado (#opro-step-x) o filtrar la Auditoría (#seo).
	if (window.location.hash) {
		var h = window.location.hash.slice(1).replace(/[^a-z0-9_-]/gi, '');
		var stepEl = h.indexOf('opro-step-') === 0 ? document.getElementById(h) : null;
		if (stepEl) {
			var det = stepEl.querySelector('details');
			if (det) { det.open = true; }
			stepEl.scrollIntoView({ block: 'center' });
		}
		var chip = h ? document.querySelector('.opro-chip[data-filter="' + h + '"]') : null;
		if (chip) { chip.click(); }
	}

	// v0.6: Código.
	var codeArea = document.getElementById('opro-snip-code');
	var cmEditor = null;
	if (codeArea && OPRO.cm && window.wp && wp.codeEditor) {
		cmEditor = wp.codeEditor.initialize(codeArea, OPRO.cm).codemirror;
	}
	var typeSel = document.getElementById('opro-snip-type');
	function syncType() {
		if (!typeSel) { return; }
		var t = typeSel.value;
		if (cmEditor) { cmEditor.setOption('mode', t === 'css' ? 'css' : (t === 'js' ? 'javascript' : 'htmlmixed')); }
		var d = document.querySelector('.opro-snip-delay');
		if (d) { d.hidden = t === 'css'; }
	}
	if (typeSel) { typeSel.addEventListener('change', syncType); syncType(); }
	var scopeSel = document.getElementById('opro-snip-scope');
	function syncScope() {
		var ids = document.querySelector('.opro-snip-ids');
		if (ids && scopeSel) { ids.hidden = ['include', 'exclude'].indexOf(scopeSel.value) === -1; }
	}
	if (scopeSel) { scopeSel.addEventListener('change', syncScope); syncScope(); }
	document.querySelectorAll('.opro-rev-use').forEach(function (b) {
		b.addEventListener('click', function () {
			var src = document.getElementById(b.getAttribute('data-src'));
			if (!src) { return; }
			if (cmEditor) { cmEditor.setValue(src.value); } else if (codeArea) { codeArea.value = src.value; }
			toast(OPRO.i18n.revLoaded);
			if (codeArea) { codeArea.scrollIntoView({ block: 'center' }); }
		});
	});
	document.querySelectorAll('.opro-snip-toggle').forEach(function (c) {
		c.addEventListener('change', function () {
			c.disabled = true;
			post('opro_snip', { op: 'toggle', id: c.getAttribute('data-id'), active: c.checked ? '1' : '0' }).then(function () {
				c.disabled = false;
				toast(OPRO.i18n.applyDone);
			}).catch(function (e) { c.checked = !c.checked; c.disabled = false; toast(e.message, true); });
		});
	});
	document.querySelectorAll('.opro-snip-del').forEach(function (b) {
		b.addEventListener('click', function () {
			if (!window.confirm(OPRO.i18n.confirmDel)) { return; }
			b.disabled = true;
			post('opro_snip', { op: 'delete', id: b.getAttribute('data-id') }).then(function () { window.location.reload(); }).catch(function (e) { b.disabled = false; toast(e.message, true); });
		});
	});
	document.querySelectorAll('.opro-snip-op').forEach(function (b) {
		b.addEventListener('click', function () {
			if (b.getAttribute('data-confirm') && !window.confirm(OPRO.i18n.confirmSwap)) { return; }
			b.disabled = true;
			b.textContent = OPRO.i18n.applying;
			post('opro_snip', { op: b.getAttribute('data-op') }).then(function (res) {
				var msg = OPRO.i18n.applyDone;
				if (res && res.changed && res.changed.length) { msg += ' (' + res.changed.slice(0, 6).join(' · ') + ')'; }
				toast(msg);
				setTimeout(function () { window.location.reload(); }, 1200);
			}).catch(function (e) { b.disabled = false; toast(e.message, true); });
		});
	});

	// v0.6: Peso.
	var wRun = document.getElementById('opro-weight-run');
	if (wRun) {
		wRun.addEventListener('click', function () {
			wRun.disabled = true;
			progress(OPRO.i18n.weightStart);
			guardLeave(true);
			var fail = function (e) { guardLeave(false); progress(false); wRun.disabled = false; toast(e.message, true); };
			post('opro_weight', { op: 'start' }).then(function (res) {
				var list = res.targets || [];
				var i = 0;
				var errors = [];
				var next = function () {
					if (i >= list.length) {
						progress(OPRO.i18n.weightFinish);
						post('opro_weight', { op: 'finish' }).then(function () {
							guardLeave(false);
							if (errors.length) { toast(errors.join(' · '), true); }
							setTimeout(function () { window.location.reload(); }, errors.length ? 2500 : 0);
						}).catch(fail);
						return;
					}
					progress(OPRO.i18n.weightPage.replace('%1$d', i + 1).replace('%2$d', list.length).replace('%3$s', list[i].label));
					post('opro_weight', { op: 'page', idx: i }).then(function () { i++; setTimeout(next, 1500); }).catch(function (e) {
						if (e.message === OPRO.i18n.expired) { fail(e); return; }
						errors.push(list[i].label + ': ' + e.message); i++; next();
					});
				};
				next();
			}).catch(fail);
		});
	}

	// v1.1: Asistente.
	document.querySelectorAll('.opro-as-op').forEach(function (b) {
		b.addEventListener('click', function () {
			var c = b.getAttribute('data-confirm');
			if (c && !window.confirm(c)) { return; }
			var op = b.getAttribute('data-op');
			b.disabled = true;
			if (op === 'watchdog') { progress(OPRO.i18n.asWatch); }
			if (op === 'psi') { progress(OPRO.i18n.asPsi); }
			if (op === 'heavy3p') { progress(OPRO.i18n.as3p); }
			if (['trk_dedupe', 'url_fix', 'url_scan', 'trk_auto', 'trk_redetect', 'sk_off', 'capi_test', 'g_refresh', 'heal_run', 'phish_scan', 'domain', 'gsb', 'fw_test', 'headers_on', 'headers_off', 'headers_check', 'dns_check', 'dns_accept', 'phish_quar', 'cu_check', 'db_scan', 'cu_lock', 'su_back'].indexOf(op) > -1) { progress(OPRO.i18n.prBusy); }
			post('opro_assist', { op: op, id: b.getAttribute('data-id') || '' }).then(function (r) {
				progress(false);
				var msg = OPRO.i18n.applyDone;
				if (r && r.filled) { msg = r.filled.length ? OPRO.i18n.asFilled.replace('%s', r.filled.join(', ')) : OPRO.i18n.asNothingFilled; if (r.broken && r.broken.length) { msg += ' ' + OPRO.i18n.asBroken; } }
				else if (r && typeof r.done !== 'undefined') { msg = OPRO.i18n.asAlt.replace('%1$d', r.done).replace('%2$d', r.skipped); }
				else if (r && r.found) { msg = r.found.length ? r.found.join(' · ') : OPRO.i18n.asNothingNew; }
				else if (r && r.changed && r.changed.length) { msg = r.changed.join(' · '); }
				if (r && r.note) { msg += ' ' + r.note; }
				toast(msg);
				setTimeout(function () { var card = b.closest('.opro-card'); reloadTo(card ? card.id : ''); }, op === 'watchdog' ? 4000 : 1400);
			}).catch(function (e) { progress(false); b.disabled = false; toast(e.message, true); });
		});
	});
	// v1.5: Piloto automático (solo aplica lo que aprobás).
	function pilotRow(key) { return document.querySelector('.opro-pilot-list tr[data-key="' + key + '"]'); }
	function pilotApply(key) {
		var row = pilotRow(key);
		if (row) { row.querySelectorAll('button').forEach(function (x) { x.disabled = true; }); }
		return post('opro_assist', { op: 'pilot_apply', id: key }).then(function (r) {
			if (row) {
				var res = row.querySelector('.opro-pilot-res');
				res.hidden = false;
				res.className = 'opro-pilot-res ' + (r.rolled_back ? 'opro-bad' : (r.ok ? 'opro-good' : 'opro-warn'));
				res.textContent = (r.rolled_back ? '↺ ' : (r.ok ? '✓ ' : '! ')) + r.msg;
				row.querySelector('.opro-actions').innerHTML = '';
				if (r.ticket) {
					var box = document.createElement('div'); box.className = 'opro-ticket';
					var ta = document.createElement('textarea'); ta.readOnly = true; ta.rows = 7; ta.className = 'large-text'; ta.value = r.ticket;
					var cp = document.createElement('button'); cp.type = 'button'; cp.className = 'button opro-copy'; cp.textContent = OPRO.i18n.tkCopy;
					box.appendChild(ta); box.appendChild(cp); res.parentNode.appendChild(box); bindCopy(cp);
				}
			}
			return r;
		}).catch(function (e) {
			if (row) {
				var res = row.querySelector('.opro-pilot-res'); res.hidden = false; res.className = 'opro-pilot-res opro-bad'; res.textContent = e.message;
				row.querySelectorAll('button').forEach(function (x) { x.disabled = false; });
			}
			return { error: e.message };
		});
	}
	document.querySelectorAll('.opro-pilot-apply').forEach(function (b) {
		b.addEventListener('click', function () {
			progress(OPRO.i18n.plBusy);
			pilotApply(b.getAttribute('data-key')).then(function (r) { progress(false); if (r && r.msg) { toast(r.msg, !!r.rolled_back); } });
		});
	});
	function bindCopy(btn) {
		btn.addEventListener('click', function () {
			var ta = btn.closest('.opro-ticket').querySelector('textarea');
			ta.select();
			var done = function () { toast(OPRO.i18n.tkCopied); };
			if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(ta.value).then(done, function () { document.execCommand('copy'); done(); }); }
			else { document.execCommand('copy'); done(); }
		});
	}
	document.querySelectorAll('.opro-copy').forEach(bindCopy);
	document.querySelectorAll('.opro-ticket-btn').forEach(function (b) {
		b.addEventListener('click', function () {
			var box = b.closest('tr').querySelector('.opro-ticket');
			if (box) { box.hidden = !box.hidden; if (!box.hidden) { box.querySelector('textarea').focus(); } }
		});
	});
	document.querySelectorAll('.opro-ai-alt').forEach(function (b) {
		b.addEventListener('click', function () {
			var row = b.closest('tr'), res = row.querySelector('.opro-pilot-res'), total = 0, done = 0, samples = [];
			row.querySelectorAll('button').forEach(function (x) { x.disabled = true; });
			(function next() {
				progress(OPRO.i18n.aiBusy.replace('%d', done));
				post('opro_assist', { op: 'ai_alt_batch' }).then(function (r) {
					done += r.done; samples = samples.concat(r.sample || []).slice(0, 4);
					if (r.left > 0 && r.done > 0) { next(); return; }
					progress(false); res.hidden = false; res.className = 'opro-pilot-res opro-good';
					res.textContent = '✓ ' + OPRO.i18n.aiDone.replace('%1$d', done).replace('%2$d', r.left) + (samples.length ? ' "' + samples.join('", "') + '"' : '');
					row.querySelector('.opro-actions').innerHTML = '';
				}).catch(function (e) {
					progress(false); res.hidden = false; res.className = 'opro-pilot-res opro-bad';
					res.textContent = (done ? OPRO.i18n.aiDone.replace('%1$d', done).replace('%2$d', '?') + ' ' : '') + e.message;
					row.querySelectorAll('button').forEach(function (x) { x.disabled = false; });
				});
			})();
		});
	});
	document.querySelectorAll('.opro-pilot-ignore').forEach(function (b) {
		b.addEventListener('click', function () {
			var key = b.getAttribute('data-key');
			post('opro_assist', { op: 'pilot_ignore', id: key }).then(function (r) {
				var row = pilotRow(key); if (row) { row.remove(); }
				toast(r.changed.join(' · '));
			}).catch(function (e) { toast(e.message, true); });
		});
	});
	var plScan = document.getElementById('opro-pilot-scan');
	if (plScan) {
		plScan.addEventListener('click', function () {
			plScan.disabled = true; progress(OPRO.i18n.plScan);
			post('opro_assist', { op: 'pilot_scan' }).then(function (r) {
				progress(false); toast(r.changed.join(' · '));
				setTimeout(function () { reloadTo('opro-pilot'); }, 1200);
			}).catch(function (e) { progress(false); plScan.disabled = false; toast(e.message, true); });
		});
		if (plScan.getAttribute('data-auto') === '1') { plScan.click(); }
	}
	document.querySelectorAll('.opro-pilot-all').forEach(function (plAll) {
		plAll.addEventListener('click', function () {
			var c = plAll.getAttribute('data-confirm');
			if (c && !window.confirm(c)) { return; }
			var risk = plAll.getAttribute('data-risk');
			document.querySelectorAll('.opro-pilot-all').forEach(function (x) { x.disabled = true; });
			var keys = [];
			document.querySelectorAll('.opro-pilot-list tr[data-key]').forEach(function (tr) {
				var r = tr.getAttribute('data-risk'), btn = tr.querySelector('.opro-pilot-apply');
				if (tr.getAttribute('data-key') === 'ai_alt') { return; } // La IA se usa con su propio botón (tiene costo).
				if (!btn || btn.disabled || r === 'manual') { return; }
				if (risk === 'bajo' && (r !== 'bajo' || tr.getAttribute('data-undo') !== '1')) { return; }
				keys.push(tr.getAttribute('data-key'));
			});
			var i = 0;
			(function next() {
				if (i >= keys.length) { progress(false); toast(OPRO.i18n.applyDone); setTimeout(function () { reloadTo('opro-pilot'); }, 2500); return; }
				progress(OPRO.i18n.plAll.replace('%1$d', i + 1).replace('%2$d', keys.length));
				pilotApply(keys[i]).then(function () { i++; next(); });
			})();
		});
	});
	// v1.2: revisión automática de la home después de un cambio.
	if (OPRO.postcheck) {
		var pcBox = document.createElement('div');
		pcBox.className = 'notice notice-info opro-postcheck';
		pcBox.innerHTML = '<p><span class="spinner is-active" style="float:none;margin:0 6px 0 0"></span></p>';
		pcBox.querySelector('p').appendChild(document.createTextNode(OPRO.i18n.pcRunning));
		var pcWrap = document.querySelector('.opro-wrap') || document.querySelector('.wrap');
		if (pcWrap) { pcWrap.insertBefore(pcBox, pcWrap.children[1] || null); }
		post('opro_assist', { op: 'postcheck' }).then(function (r) {
			pcBox.innerHTML = '';
			if (r.ok) {
				pcBox.className = 'notice notice-success is-dismissible opro-postcheck';
				var p0 = document.createElement('p'); p0.textContent = OPRO.i18n.pcOk; pcBox.appendChild(p0);
				setTimeout(function () { pcBox.remove(); }, 8000);
				return;
			}
			pcBox.className = 'notice ' + (r.problems && r.problems.length ? 'notice-error' : 'notice-warning') + ' opro-postcheck';
			var p1 = document.createElement('p'); var st = document.createElement('strong');
			st.textContent = r.problems && r.problems.length ? OPRO.i18n.pcBad : (r.notes || []).join(' ');
			p1.appendChild(st); pcBox.appendChild(p1);
			if (r.problems && r.problems.length) {
				var ul = document.createElement('ul'); ul.style.listStyle = 'disc'; ul.style.marginLeft = '20px';
				r.problems.forEach(function (t) { var li = document.createElement('li'); li.textContent = t; ul.appendChild(li); });
				pcBox.appendChild(ul);
				var p2 = document.createElement('p'); var a2 = document.createElement('a');
				a2.href = OPRO.i18n.pcUndoUrl; a2.className = 'button'; a2.textContent = OPRO.i18n.pcUndo;
				p2.appendChild(a2); pcBox.appendChild(p2);
			}
		}).catch(function () { pcBox.remove(); });
	}
	var asGo = document.getElementById('opro-as-go');
	if (asGo) {
		var asQ = document.getElementById('opro-as-q');
		var asBox = document.getElementById('opro-as-results');
		var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
		var run = function () {
			asGo.disabled = true;
			asBox.innerHTML = '<p class="opro-muted">' + esc(OPRO.i18n.asSearching) + '</p>';
			post('opro_assist', { op: 'find', q: asQ.value }).then(function (r) {
				asGo.disabled = false;
				var list = r.results || [];
				if (!list.length) { asBox.innerHTML = '<p class="opro-muted">' + esc(OPRO.i18n.asNoResults) + '</p>'; return; }
				var h = '<table class="opro-suggest"><thead><tr><th>' + esc(OPRO.i18n.asWhere) + '</th><th>' + esc(OPRO.i18n.asItem) + '</th><th></th></tr></thead><tbody>';
				list.forEach(function (x) {
					h += '<tr><td>' + esc(x.where) + '</td><td><strong>' + esc(x.title) + '</strong>' + (x.detail ? '<br><span class="opro-muted">' + esc(x.detail) + '</span>' : '') + '</td><td>' + (x.url ? '<a class="button button-small" target="_blank" rel="noopener" href="' + esc(x.url) + '">' + esc(OPRO.i18n.asOpen) + '</a>' : '') + '</td></tr>';
				});
				asBox.innerHTML = h + '</tbody></table>';
			}).catch(function (e) { asGo.disabled = false; asBox.innerHTML = ''; toast(e.message, true); });
		};
		asGo.addEventListener('click', run);
		asQ.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); run(); } });
	}

	// v1.3: Protección.
	document.querySelectorAll('.opro-pr-save').forEach(function (b) {
		b.addEventListener('click', function () {
			var box = b.closest('[data-form]');
			var data = { op: b.getAttribute('data-op') };
			box.querySelectorAll('[name]').forEach(function (el) {
				if (el.name === 'action' || el.name === '_wpnonce') { return; }
				if (el.type === 'radio') { if (el.checked) { data[el.name] = el.value; } return; }
				if (el.type === 'checkbox') { data[el.name] = el.checked ? '1' : ''; return; }
				data[el.name] = el.value;
			});
			b.disabled = true;
			post('opro_assist', data).then(function (r) {
				toast(r && r.changed ? r.changed.join(' · ') : OPRO.i18n.applyDone);
				var card = b.closest('.opro-card');
				setTimeout(function () { reloadTo(card ? card.id : ''); }, 1500);
			}).catch(function (e) { b.disabled = false; toast(e.message, true); });
		});
	});
	var myIp = document.getElementById('opro-fw-myip');
	if (myIp) {
		myIp.addEventListener('click', function () {
			var ta = document.getElementById('opro-fw-ips');
			var ip = myIp.getAttribute('data-ip');
			if (ta.value.split(/\s+/).indexOf(ip) === -1) { ta.value = (ta.value.trim() ? ta.value.trim() + '\n' : '') + ip; }
		});
	}
	var vulnRun = document.getElementById('opro-vuln-run');
	if (vulnRun) {
		vulnRun.addEventListener('click', function () {
			vulnRun.disabled = true;
			guardLeave(true);
			var next = function (off) {
				post('opro_assist', { op: 'vuln_batch', id: off }).then(function (r) {
					progress(OPRO.i18n.vulnStep.replace('%1$d', r.done).replace('%2$d', r.total));
					if (r.finished) { guardLeave(false); reloadTo('opro-pr-vuln'); return; }
					next(r.done);
				}).catch(function (e) { secFail(vulnRun, e); });
			};
			progress(OPRO.i18n.prBusy);
			next(0);
		});
	}
	document.querySelectorAll('.opro-bk-run').forEach(function (b) {
		b.addEventListener('click', function () {
			var kind = b.getAttribute('data-kind');
			document.querySelectorAll('.opro-bk-run').forEach(function (x) { x.disabled = true; });
			guardLeave(true);
			var fails = 0;
			var step = function () {
				post('opro_assist', { op: kind === 'remote' ? 'rm_step' : 'bk_step' }).then(function (r) {
					fails = 0;
					if (r.finished && kind !== 'remote' && document.querySelector('#opro-pr-remote [data-op="rm_off"]')) { kind = 'remote'; setTimeout(step, 400); return; } // v2.12: sigue con el envío.
					if (r.finished) { guardLeave(false); progress(false); toast(OPRO.i18n.bkDone); setTimeout(function () { reloadTo('opro-pr-backup'); }, 1200); return; }
					progress(r.text + ' (' + r.pct + '%)');
					setTimeout(step, 400);
				}).catch(function (e) {
					fails++;
					if (e.message === OPRO.i18n.expired || fails > 4) { secFail(b, e); return; }
					setTimeout(step, 4000);
				});
			};
			progress(OPRO.i18n.prBusy);
			if (kind === 'continue' || kind === 'remote') { step(); return; }
			post('opro_assist', { op: 'bk_start', id: kind }).then(function (r) { progress(r.text); step(); }).catch(function (e) { secFail(b, e); });
		});
	});

	// v2.12: copias externas: muestra solo los datos del destino elegido.
	var rmTypes = document.querySelectorAll('input[name="rm_type"]');
	if (rmTypes.length) {
		var rmShow = function () {
			var v = document.querySelector('input[name="rm_type"]:checked').value;
			document.querySelector('.opro-rm-github').hidden = v !== 'github';
			document.querySelector('.opro-rm-s3').hidden = v !== 's3';
		};
		rmTypes.forEach(function (r) { r.addEventListener('change', rmShow); });
		rmShow();
	}

	// v1.0.4: imágenes en WebP.
	var wpRun = document.getElementById('opro-webp-run');
	if (wpRun) {
		var wpFail = function (b, e) { guardLeave(false); progress(false); if (b) { b.disabled = false; } toast(e.message, true); };
		wpRun.addEventListener('click', function () {
			wpRun.disabled = true;
			guardLeave(true);
			post('opro_webp', { op: 'start', restart: wpRun.getAttribute('data-restart') ? '1' : '' }).then(function (st) {
				var fails = 0;
				var next = function () {
					post('opro_webp', { op: 'batch' }).then(function (r) {
						fails = 0;
						progress(OPRO.i18n.webpBatch.replace('%1$d', Math.min(r.done, r.total)).replace('%2$d', r.total));
						if (r.finished) {
							// Al terminar la primera vez, se activa la entrega sola.
							progress(OPRO.i18n.webpEnable);
							post('opro_webp', { op: 'enable' }).catch(function () {}).then(function () { reloadTo('opro-webp'); });
							return;
						}
						setTimeout(next, 600);
					}).catch(function (e) {
						// Un corte (504) no frena todo: se reintenta salteando la imagen problemática.
						fails++;
						if (e.message === OPRO.i18n.expired || fails > 5) { wpFail(wpRun, e); return; }
						setTimeout(next, 3000);
					});
				};
				progress(OPRO.i18n.webpBatch.replace('%1$d', st.done).replace('%2$d', st.total));
				next();
			}).catch(function (e) { wpFail(wpRun, e); });
		});
	}
	['opro-webp-enable', 'opro-webp-disable'].forEach(function (id) {
		var b = document.getElementById(id);
		if (!b) { return; }
		b.addEventListener('click', function () {
			b.disabled = true;
			if (id === 'opro-webp-enable') { progress(OPRO.i18n.webpEnable); }
			post('opro_webp', { op: id === 'opro-webp-enable' ? 'enable' : 'disable' }).then(function () { reloadTo('opro-webp'); }).catch(function (e) { progress(false); b.disabled = false; toast(e.message, true); });
		});
	});
	var wpPurge = document.getElementById('opro-webp-purge');
	if (wpPurge) {
		wpPurge.addEventListener('click', function () {
			if (!window.confirm(OPRO.i18n.webpConfirm)) { return; }
			wpPurge.disabled = true;
			guardLeave(true);
			progress(OPRO.i18n.webpPurge);
			var step = function (after) {
				post('opro_webp', { op: 'purge', after: after }).then(function (r) {
					if (r.finished) { guardLeave(false); reloadTo('opro-webp'); return; }
					setTimeout(function () { step(r.after); }, 400);
				}).catch(function (e) { guardLeave(false); progress(false); wpPurge.disabled = false; toast(e.message, true); });
			};
			step(0);
		});
	}

	// v1.0.3: PHP de WPCode → "Funciones del sitio".
	var fnBtn = document.getElementById('opro-fn-build');
	if (fnBtn) {
		fnBtn.addEventListener('click', function () {
			var ids = Array.prototype.slice.call(document.querySelectorAll('.opro-fn-cb:checked')).map(function (c) { return c.value; });
			if (!ids.length) { toast(OPRO.i18n.bulkNone, true); return; }
			if (!window.confirm(OPRO.i18n.fnConfirm.replace('%d', ids.length))) { return; }
			fnBtn.disabled = true;
			guardLeave(true);
			var fail = function (e) {
				// Si la prueba se cortó por un error, este pedido la deshace (el sitio nunca cargó el código nuevo).
				post('opro_snip', { op: 'fn_rollback' }).catch(function () {}).then(function () {
					guardLeave(false); fnBtn.disabled = false; toast(e.message + ' ' + OPRO.i18n.fnRolled, true);
					setTimeout(function () { reloadTo('opro-functions'); }, 3500);
				});
			};
			post('opro_snip', { op: 'fn_build', ids: ids.join(',') }).then(function () {
				return post('opro_snip', { op: 'fn_activate' });
			}).then(function (r) {
				toast(OPRO.i18n.fnDone + ' ' + (r.changed || []).join(', '));
				setTimeout(function () { reloadTo('opro-functions'); }, 1500);
			}).catch(fail);
		});
	}

	// v1.0.3: widgets de Elementor por plugin.
	var wgRun = document.getElementById('opro-widgets-run');
	if (wgRun) {
		wgRun.addEventListener('click', function () {
			wgRun.disabled = true;
			guardLeave(true);
			progress(OPRO.i18n.widgetsStart);
			var fail = function (e) { guardLeave(false); progress(false); wgRun.disabled = false; toast(e.message, true); };
			post('opro_widgets', { op: 'start' }).then(function (res) {
				var total = res.batches || 0, n = 0;
				var next = function () {
					if (n >= total) {
						post('opro_widgets', { op: 'finish' }).then(function () { reloadTo('opro-widgets'); }).catch(fail);
						return;
					}
					progress(OPRO.i18n.widgetsBatch.replace('%1$d', n + 1).replace('%2$d', total));
					post('opro_widgets', { op: 'batch', n: n }).then(function () { n++; setTimeout(next, 400); }).catch(fail);
				};
				next();
			}).catch(fail);
		});
	}

	// v0.6.1: diagnóstico.
	var dl = document.getElementById('opro-diag-loop');
	if (dl) {
		dl.addEventListener('click', function () {
			var out = document.getElementById('opro-diag-out');
			dl.disabled = true;
			out.textContent = OPRO.i18n.applying;
			post('opro_diag').then(function (r) {
				var f = function (x) { return x.code ? x.ms + ' (' + x.code + ')' : x.err; };
				out.textContent = OPRO.i18n.diagOut.replace('%1$s', f(r['static'])).replace('%2$s', f(r.home));
				dl.disabled = false;
			}).catch(function (e) { out.textContent = e.message; dl.disabled = false; });
		});
	}

	// v0.9: caché de páginas.
	document.querySelectorAll('.opro-pc-op').forEach(function (b) {
		b.addEventListener('click', function () {
			var c = b.getAttribute('data-confirm');
			if (c && !window.confirm(c)) { return; }
			b.disabled = true;
			var data = { op: b.getAttribute('data-op') };
			if (b.hasAttribute('data-on')) { data.on = b.getAttribute('data-on'); }
			post('opro_pc', data).then(function (r) {
				toast((r && r.changed ? r.changed.join(' · ') : OPRO.i18n.pcDone));
				setTimeout(function () { window.location.reload(); }, 900);
			}).catch(function (e) { b.disabled = false; toast(e.message, true); });
		});
	});

	// v1.0: desbloquear IP.
	document.querySelectorAll('.opro-unlock').forEach(function (b) {
		b.addEventListener('click', function () {
			b.disabled = true;
			post('opro_login_unlock', { ip: b.getAttribute('data-ip') }).then(function () { reloadTo('opro-login'); }).catch(function (e) { b.disabled = false; toast(e.message, true); });
		});
	});

	// Usar URL sugerida.
	document.querySelectorAll('.opro-use-guess').forEach(function (b) {
		b.addEventListener('click', function () {
			var input = document.querySelector('[name="' + b.getAttribute('data-target') + '"]');
			if (input) { input.value = b.getAttribute('data-value'); input.focus(); }
		});
	});
	// v1.0.2: selección múltiple y acciones en lote en cualquier listado con botones por fila.
	bulkSpecs[hardIdx].noBulk = true; // El blindaje se aplica de a uno (cada cambio se verifica).
	bulkSpecs.push({ sel: '.opro-unlock', action: 'opro_login_unlock', attr: 'data-ip', key: 'ip', confirmKey: '', hash: 'opro-login' });
	bulkSpecs.push({ sel: '.opro-snip-del', action: 'opro_snip', attr: 'data-id', key: 'id', confirmKey: 'confirmDel', hash: '', extra: function (b, d) { d.op = 'delete'; } });
	function fmt(str) {
		var args = Array.prototype.slice.call(arguments, 1), i = 0;
		return String(str).replace(/%(\d+\$)?[sd]/g, function (m, pos) { return pos ? args[parseInt(pos, 10) - 1] : args[i++]; });
	}
	function bulkRun(specs, rows, bar, table) {
		var sel = bar.querySelector('select');
		var spec = specs[parseInt(sel.value, 10)];
		if (!spec) { toast(OPRO.i18n.bulkAction, true); return; }
		var items = [];
		rows.forEach(function (r) {
			var cb = r.querySelector('.opro-bulk-cb');
			var btn = r.querySelector(spec.sel);
			if (cb && cb.checked && btn && !btn.disabled) { items.push(btn); }
		});
		if (!items.length) { toast(OPRO.i18n.bulkNone, true); return; }
		var label = sel.options[sel.selectedIndex].text;
		var irrev = ['opro_sec_purge', 'opro_snip', 'opro_sec_dellog'].indexOf(spec.action) !== -1 ? '\n\n' + OPRO.i18n.bulkIrreversible : '';
		if (!window.confirm(fmt(OPRO.i18n.bulkConfirm, label, items.length) + irrev)) { return; }
		var applyBtn = bar.querySelector('.opro-bulk-apply');
		var status = bar.querySelector('.opro-bulk-status');
		applyBtn.disabled = true; sel.disabled = true;
		guardLeave(true);
		var ok = 0, errors = [];
		function step(i) {
			if (i >= items.length) {
				guardLeave(false);
				toast(fmt(OPRO.i18n.bulkDone, ok, errors.length) + (errors.length ? ' ' + errors[0] : ''), errors.length > 0);
				setTimeout(function () { reloadTo(spec.hash); }, errors.length ? 2500 : 900);
				return;
			}
			status.textContent = fmt(OPRO.i18n.bulkProgress, i + 1, items.length);
			var btn = items[i];
			var data = {};
			data[spec.key || 'arg'] = btn.getAttribute(spec.attr);
			if (spec.extra) { spec.extra(btn, data); }
			post(spec.action, data).then(function () {
				ok++;
				btn.disabled = true;
				var tr = btn.closest('tr'); if (tr) { tr.style.opacity = '0.4'; }
			}).catch(function (e) { errors.push(e.message); }).then(function () {
				// Pausa corta entre pedidos: amable con el hosting compartido.
				setTimeout(function () { step(i + 1); }, 250);
			});
		}
		step(0);
	}
	function bulkInit(table) {
		var tbody = table.tBodies[0];
		if (!tbody || table.classList.contains('opro-bulk-ready')) { return; }
		var rows = Array.prototype.slice.call(tbody.rows);
		var specs = bulkSpecs.filter(function (sp) { return !sp.noBulk && tbody.querySelectorAll(sp.sel).length > 0; });
		var actionable = rows.filter(function (r) { return specs.some(function (sp) { return r.querySelector(sp.sel); }); });
		if (!specs.length || actionable.length < 2) { return; }
		table.classList.add('opro-bulk-ready');
		// Columna de casillas.
		var headRow = table.tHead && table.tHead.rows[0];
		var all = document.createElement('input');
		all.type = 'checkbox';
		all.title = OPRO.i18n.bulkSelectAll;
		if (headRow) {
			var th = document.createElement('th'); th.className = 'opro-bulk-col'; th.appendChild(all);
			headRow.insertBefore(th, headRow.firstChild);
		}
		rows.forEach(function (r) {
			var td = document.createElement('td'); td.className = 'opro-bulk-col';
			if (actionable.indexOf(r) !== -1) {
				var cb = document.createElement('input'); cb.type = 'checkbox'; cb.className = 'opro-bulk-cb';
				td.appendChild(cb);
			}
			r.insertBefore(td, r.firstChild);
		});
		// Barra.
		var bar = document.createElement('div');
		bar.className = 'opro-bulk-bar';
		var lab = document.createElement('label');
		var all2 = document.createElement('input'); all2.type = 'checkbox';
		lab.appendChild(all2); lab.appendChild(document.createTextNode(' ' + OPRO.i18n.bulkSelectAll + ' (' + actionable.length + ')'));
		var sel = document.createElement('select');
		var o0 = document.createElement('option'); o0.value = ''; o0.textContent = OPRO.i18n.bulkAction; sel.appendChild(o0);
		specs.forEach(function (sp, i) {
			var b = tbody.querySelector(sp.sel);
			var o = document.createElement('option'); o.value = String(i); o.textContent = (b.textContent || '').trim(); sel.appendChild(o);
		});
		if (specs.length === 1) { sel.selectedIndex = 1; }
		var apply = document.createElement('button'); apply.type = 'button'; apply.className = 'button opro-bulk-apply'; apply.textContent = OPRO.i18n.bulkApply;
		var status = document.createElement('span'); status.className = 'opro-bulk-status opro-muted';
		bar.appendChild(lab); bar.appendChild(sel); bar.appendChild(apply); bar.appendChild(status);
		table.parentNode.insertBefore(bar, table);
		function boxes() { return Array.prototype.slice.call(tbody.querySelectorAll('.opro-bulk-cb')); }
		function refresh() {
			var n = boxes().filter(function (c) { return c.checked; }).length;
			all.checked = all2.checked = n > 0 && n === boxes().length;
			all.indeterminate = all2.indeterminate = n > 0 && n < boxes().length;
			status.textContent = n ? fmt(OPRO.i18n.bulkSelected, n) : '';
			bar.classList.toggle('has-selection', n > 0);
		}
		[all, all2].forEach(function (a) {
			a.addEventListener('change', function () { boxes().forEach(function (c) { c.checked = a.checked; }); refresh(); });
		});
		// Clic con Shift: selecciona el rango.
		var last = null;
		boxes().forEach(function (c) {
			c.addEventListener('click', function (e) {
				var list = boxes();
				if (e.shiftKey && last) {
					var a = list.indexOf(last), b = list.indexOf(c);
					list.slice(Math.min(a, b), Math.max(a, b) + 1).forEach(function (x) { x.checked = c.checked; });
				}
				last = c;
				refresh();
			});
		});
		apply.addEventListener('click', function () { bulkRun(specs, rows, bar, table); });
	}
	document.querySelectorAll('.opro-wrap table').forEach(bulkInit);

	// v2.2: Respuestas (AEO).
	function aeoRow(q, a) {
		var tpl = document.getElementById('opro-aeo-tpl');
		var n = tpl.content.firstElementChild.cloneNode(true);
		n.querySelector('.opro-aeo-q').value = q || '';
		n.querySelector('.opro-aeo-a').value = a || '';
		return n;
	}
	document.querySelectorAll('.opro-aeo-table').forEach(function (table) {
		table.addEventListener('click', function (e) {
			var b = e.target.closest('button');
			if (!b) { return; }
			if (b.classList.contains('opro-aeo-open')) {
				var id = b.closest('tr').getAttribute('data-id');
				var ed = table.querySelector('tr.opro-aeo-ed[data-id="' + id + '"]');
				ed.hidden = !ed.hidden;
				return;
			}
			var edr = b.closest('tr.opro-aeo-ed');
			if (!edr) { return; }
			var pid = edr.getAttribute('data-id');
			var list = edr.querySelector('.opro-aeo-list');
			if (b.classList.contains('opro-aeo-add')) { list.appendChild(aeoRow()); return; }
			if (b.classList.contains('opro-aeo-del')) { b.closest('.opro-aeo-qa').remove(); return; }
			var fill = function (items) {
				var has = Array.prototype.some.call(list.querySelectorAll('.opro-aeo-q'), function (x) { return x.value.trim() !== ''; });
				if (has && !window.confirm(OPRO.i18n.aeoReplace)) { return false; }
				list.innerHTML = '';
				items.forEach(function (it) { list.appendChild(aeoRow(it.q, it.a)); });
				toast(OPRO.i18n.aeoAiDone);
				return true;
			};
			var copyText = function (txt) {
				var done = function () { toast(OPRO.i18n.aeoCopied); };
				var old = function () { var t = document.createElement('textarea'); t.value = txt; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); } catch (er) {} t.remove(); done(); };
				if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(txt).then(done, old); } else { old(); }
			};
			if (b.classList.contains('opro-aeo-ai') || b.classList.contains('opro-aeo-free')) {
				var costA = b.getAttribute('data-cost');
				if (costA && !window.confirm(OPRO.i18n.aeoCost.replace('%s', costA))) { return; }
				b.disabled = true; progress(costA ? OPRO.i18n.aeoAi : OPRO.i18n.aeoFree);
				post('opro_assist', { op: b.getAttribute('data-op'), id: pid }).then(function (r) {
					progress(false); b.disabled = false;
					fill(r.items || []);
				}).catch(function (err) { progress(false); b.disabled = false; toast(err.message, true); });
				return;
			}
			if (b.classList.contains('opro-aeo-prompt')) {
				var kind = b.getAttribute('data-kind');
				b.disabled = true;
				post('opro_assist', { op: 'aeo_prompt', id: pid, kind: kind }).then(function (r) {
					b.disabled = false;
					copyText(r.text || '');
					if (kind === 'sum') {
						var sb = edr.querySelector('.opro-aeo-sumbox');
						sb.hidden = false; sb.querySelector('.opro-aeo-sumhint').hidden = false;
						sb.querySelector('textarea').value = ''; sb.querySelector('textarea').focus();
					} else {
						var pb = edr.querySelector('.opro-aeo-pastebox');
						pb.hidden = false; pb.setAttribute('data-prompt', r.text || '');
						pb.querySelector('.opro-aeo-paste').focus();
					}
				}).catch(function (err) { b.disabled = false; toast(err.message, true); });
				return;
			}
			if (b.classList.contains('opro-aeo-recopy')) {
				copyText(b.closest('.opro-aeo-pastebox').getAttribute('data-prompt') || '');
				return;
			}
			if (b.classList.contains('opro-aeo-load')) {
				var raw = b.closest('.opro-aeo-pastebox').querySelector('.opro-aeo-paste').value;
				var i0 = raw.indexOf('['), i1 = raw.lastIndexOf(']');
				var items = [];
				try { items = JSON.parse(raw.slice(i0, i1 + 1)); } catch (er) { items = []; }
				items = (Array.isArray(items) ? items : []).filter(function (it) { return it && it.q && it.a; }).map(function (it) { return { q: String(it.q), a: String(it.a) }; });
				if (!items.length || i0 < 0) { toast(OPRO.i18n.aeoBadPaste, true); return; }
				if (fill(items)) { b.closest('.opro-aeo-pastebox').hidden = true; }
				return;
			}
			if (b.classList.contains('opro-aeo-sum')) {
				var costS = b.getAttribute('data-cost');
				if (costS && !window.confirm(OPRO.i18n.aeoCost.replace('%s', costS))) { return; }
				b.disabled = true; progress(costS ? OPRO.i18n.aeoSum : OPRO.i18n.aeoFree);
				post('opro_assist', { op: b.getAttribute('data-op'), id: pid }).then(function (r) {
					progress(false); b.disabled = false;
					var box = edr.querySelector('.opro-aeo-sumbox');
					box.hidden = false; box.querySelector('.opro-aeo-sumhint').hidden = true; box.querySelector('textarea').value = r.text || '';
				}).catch(function (err) { progress(false); b.disabled = false; toast(err.message, true); });
				return;
			}
			if (b.classList.contains('opro-aeo-save')) {
				var items = [];
				list.querySelectorAll('.opro-aeo-qa').forEach(function (qa) {
					var q = qa.querySelector('.opro-aeo-q').value.trim(), a = qa.querySelector('.opro-aeo-a').value.trim();
					if (q && a) { items.push({ q: q, a: a }); }
				});
				b.disabled = true;
				post('opro_assist', { op: 'aeo_faq_save', id: pid, items: JSON.stringify(items) }).then(function (r) {
					toast(r && r.changed ? r.changed.join(' · ') : OPRO.i18n.applyDone);
					setTimeout(function () { reloadTo('opro-aeo-pages'); }, 1500);
				}).catch(function (err) { b.disabled = false; toast(err.message, true); });
			}
		});
	});

	// v2.6: tareas largas por tandas (Salud SEO).
	document.querySelectorAll('.opro-loop').forEach(function (b) {
		b.addEventListener('click', function () {
			var card = b.closest('.opro-card');
			var cf = b.getAttribute('data-confirm');
			if (cf && !window.confirm(cf)) { return; }
			var lid = b.getAttribute('data-id') || ''; // v2.8: dato para la tarea (por ejemplo, la tanda a deshacer).
			b.disabled = true;
			if (typeof guardLeave === 'function') { guardLeave(true); }
			var stop = function () { if (typeof guardLeave === 'function') { guardLeave(false); } };
			var step = function () {
				post('opro_assist', { op: b.getAttribute('data-op'), id: lid }).then(function (r) {
					progress(r && r.msg ? r.msg : '…');
					if (r && r.done) { stop(); progress(false); toast(r.msg || OPRO.i18n.applyDone); setTimeout(function () { reloadTo(card ? card.id : ''); }, 1200); return; }
					step();
				}).catch(function (e) { stop(); progress(false); b.disabled = false; toast(e.message, true); });
			};
			post('opro_assist', { op: b.getAttribute('data-start'), id: lid }).then(function (r) { progress(r && r.msg ? r.msg : '…'); step(); })
				.catch(function (e) { stop(); progress(false); b.disabled = false; toast(e.message, true); });
		});
	});
	// v2.14: complementos por página y buscador de funciones.
	var asv = document.getElementById('opro-assets-save');
	if (asv) {
		asv.addEventListener('click', function () {
			var ids = [];
			document.querySelectorAll('.opro-asset:checked').forEach(function (x) { ids.push(x.value); });
			asv.disabled = true;
			post('opro_assist', { op: 'as_test', id: ids.join(',') }).then(function (r) {
				toast(r.changed.join(' '));
				setTimeout(function () { reloadTo('opro-assets'); }, 1600);
			}).catch(function (e) { asv.disabled = false; toast(e.message, true); });
		});
	}
	var fnd = document.getElementById('opro-find');
	if (fnd) {
		var flist = document.getElementById('opro-find-list');
		var plain = function (t) { return t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
		var fitems = JSON.parse(fnd.getAttribute('data-items')).map(function (i) { return { t: i[0], u: i[1], p: plain(i[0]) }; });
		var close = function () { flist.hidden = true; };
		fnd.addEventListener('input', function () {
			var words = plain(fnd.value).split(/\s+/).filter(Boolean);
			flist.textContent = '';
			if (!words.length) { close(); return; }
			fitems.filter(function (i) { return words.every(function (w) { return i.p.indexOf(w) > -1; }); }).slice(0, 10).forEach(function (i) {
				var li = document.createElement('li'), a = document.createElement('a');
				a.href = i.u; a.textContent = i.t; li.appendChild(a); flist.appendChild(li);
			});
			flist.hidden = !flist.children.length;
		});
		fnd.addEventListener('keydown', function (e) {
			var f = flist.querySelector('a');
			if (e.key === 'Enter' && f && !flist.hidden) { e.preventDefault(); window.location.href = f.href; close(); }
			if (e.key === 'Escape') { close(); }
			if (e.key === 'ArrowDown' && f) { e.preventDefault(); f.focus(); }
		});
		document.addEventListener('click', function (e) { if (!e.target.closest('.opro-finder')) { close(); } });
	}

	/* v2.15: filtro de interruptores y cambios sin guardar. */
	var tf = document.getElementById('opro-tfilter');
	if (tf) {
		var tq = document.getElementById('opro-tfilter-q'), show = 'all';
		var tnone = tf.querySelector('.opro-tfilter-none'), tsave = document.querySelector('.opro-savebar');
		var tcards = Array.prototype.slice.call(document.querySelectorAll('.opro-tgroup .opro-toggle'));
		var flat = function (t) { return t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
		var tfilter = function () {
			var words = flat(tq.value).split(/\s+/).filter(Boolean), any = false, on = words.length || show !== 'all';
			tcards.forEach(function (c) {
				var ck = c.querySelector('input').checked, txt = flat(c.textContent);
				c.hidden = !((show === 'all' || (show === 'on') === ck) && words.every(function (w) { return txt.indexOf(w) > -1; }));
				any = any || !c.hidden;
			});
			document.querySelectorAll('.opro-tgroup').forEach(function (g) {
				g.classList.toggle('is-filtered', !!on);
				g.hidden = !!on && !g.querySelector('.opro-toggle:not([hidden])');
			});
			tnone.hidden = any;
		};
		var tcount = function () {
			var on = tcards.filter(function (c) { return c.querySelector('input').checked; }).length;
			var ch = tcards.filter(function (c) { var i = c.querySelector('input'); return i.checked !== i.defaultChecked; }).length;
			var n = { all: tcards.length, on: on, off: tcards.length - on }, tx = tsave.querySelector('.opro-savebar-text');
			tf.querySelectorAll('[data-show]').forEach(function (b) { b.querySelector('span').textContent = n[b.getAttribute('data-show')]; });
			tsave.classList.toggle('has-changes', ch > 0);
			tx.textContent = ch ? (ch === 1 ? tx.getAttribute('data-one') : tx.getAttribute('data-many').replace('%d', ch)) : '';
		};
		tf.hidden = false;
		tq.addEventListener('input', tfilter);
		tq.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
		tf.querySelectorAll('[data-show]').forEach(function (b) {
			b.addEventListener('click', function () {
				show = b.getAttribute('data-show');
				tf.querySelectorAll('[data-show]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
				tfilter();
			});
		});
		tcards.forEach(function (c) { c.querySelector('input').addEventListener('change', tcount); });
		tcount();
	}

	/* v2.16: destrabar actualizaciones y vista previa del ingreso. */
	document.querySelectorAll('.opro-up-unlock').forEach(function (b) {
		b.addEventListener('click', function () {
			var box = document.getElementById('opro-up-pass');
			box.querySelector('[name=id]').value = b.getAttribute('data-const');
			box.hidden = false;
			document.getElementById('opro-up-pwd').focus();
		});
	});
	var acForm = document.getElementById('opro-ac-form');
	if (acForm) {
		var acTimer, acShow = function () { HTMLFormElement.prototype.submit.call(acForm); };
		var acSoon = function () { clearTimeout(acTimer); acTimer = setTimeout(acShow, 350); };
		acForm.addEventListener('input', acSoon);
		acForm.addEventListener('change', acSoon);
		acForm.addEventListener('submit', function (e) { e.preventDefault(); acSoon(); });
		acForm.querySelectorAll('.opro-media').forEach(function (b) {
			b.addEventListener('click', function () {
				var f = window.wp && wp.media && wp.media({ library: { type: 'image' }, multiple: false });
				if (!f) { return; }
				f.on('select', function () {
					document.getElementById(b.getAttribute('data-to')).value = f.state().get('selection').first().get('url');
					acSoon();
				});
				f.open();
			});
		});
		acShow();
	}
})();
