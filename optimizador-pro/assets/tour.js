/* Optimizador Pro – recorridos guiados (sin dependencias) */
(function () {
	'use strict';
	if (typeof OPRO_TOUR === 'undefined') { return; }

	var cfg = OPRO_TOUR;
	var t = cfg.i18n;
	var steps = [];
	var idx = 0;
	var ui = null;
	var lastFocus = null;
	var autoRun = false;
	var target = null;

	function visible(el) {
		if (!el) { return false; }
		var r = el.getBoundingClientRect();
		if (r.width === 0 && r.height === 0) { return false; }
		var s = window.getComputedStyle(el);
		return s.visibility !== 'hidden' && s.display !== 'none';
	}

	function resolve(sel) {
		var list;
		try { list = document.querySelectorAll('.opro-wrap ' + sel.split(',').join(', .opro-wrap ')); } catch (e) { return null; }
		for (var i = 0; i < list.length; i++) {
			if (visible(list[i])) { return list[i]; }
		}
		return null;
	}

	function build() {
		// Pasos con elemento que existe (o sin elemento: centrados).
		return (cfg.steps || []).filter(function (s) {
			return !s.el || resolve(s.el);
		});
	}

	function send(tab) {
		var body = new URLSearchParams();
		body.append('action', 'opro_onboard');
		body.append('nonce', cfg.nonce);
		body.append('op', 'tour_seen');
		body.append('step', tab);
		fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body }).catch(function () {});
	}

	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) { n.className = cls; }
		if (text) { n.textContent = text; }
		return n;
	}

	function createUI() {
		var root = el('div', 'opro-tour');
		var block = el('div', 'opro-tour-block');
		var spot = el('div', 'opro-tour-spot');
		var pop = el('div', 'opro-tour-pop');
		pop.setAttribute('role', 'dialog');
		pop.setAttribute('aria-modal', 'true');
		pop.setAttribute('aria-labelledby', 'opro-tour-title');
		pop.setAttribute('aria-describedby', 'opro-tour-text');
		pop.tabIndex = -1;

		var close = el('button', 'opro-tour-close', '×');
		close.type = 'button';
		close.setAttribute('aria-label', t.close);
		var count = el('p', 'opro-tour-count');
		var title = el('h3', 'opro-tour-title');
		title.id = 'opro-tour-title';
		var text = el('p', 'opro-tour-text');
		text.id = 'opro-tour-text';
		var dots = el('div', 'opro-tour-dots');
		dots.setAttribute('aria-hidden', 'true');
		var foot = el('div', 'opro-tour-foot');
		var never = el('button', 'button-link opro-tour-never', t.never);
		never.type = 'button';
		var nav = el('div', 'opro-tour-nav');
		var prev = el('button', 'button', t.prev);
		prev.type = 'button';
		var next = el('button', 'button button-primary', t.next);
		next.type = 'button';
		nav.appendChild(prev);
		nav.appendChild(next);
		foot.appendChild(never);
		foot.appendChild(nav);
		pop.appendChild(close);
		pop.appendChild(count);
		pop.appendChild(title);
		pop.appendChild(text);
		pop.appendChild(dots);
		pop.appendChild(foot);
		root.appendChild(block);
		root.appendChild(spot);
		root.appendChild(pop);
		document.body.appendChild(root);

		close.addEventListener('click', function () { end(false); });
		prev.addEventListener('click', function () { go(idx - 1); });
		next.addEventListener('click', function () {
			if (idx >= steps.length - 1) { end(true); } else { go(idx + 1); }
		});
		never.addEventListener('click', function () { send('all'); end(false, true); });
		block.addEventListener('click', function () { pop.focus(); });

		return { root: root, spot: spot, pop: pop, count: count, title: title, text: text, dots: dots, prev: prev, next: next, never: never };
	}

	function place() {
		if (!ui) { return; }
		var pop = ui.pop;
		var gap = 12;
		var vw = document.documentElement.clientWidth;
		var vh = window.innerHeight;
		pop.style.maxWidth = Math.min(380, vw - 32) + 'px';
		if (!target) {
			ui.spot.style.display = 'none';
			ui.root.classList.add('is-centered');
			pop.style.left = Math.max(16, (vw - pop.offsetWidth) / 2) + 'px';
			pop.style.top = Math.max(16, (vh - pop.offsetHeight) / 2) + 'px';
			pop.removeAttribute('data-side');
			return;
		}
		ui.root.classList.remove('is-centered');
		var r = target.getBoundingClientRect();
		var pad = 6;
		ui.spot.style.display = 'block';
		ui.spot.style.left = (r.left - pad) + 'px';
		ui.spot.style.top = (r.top - pad) + 'px';
		ui.spot.style.width = (r.width + pad * 2) + 'px';
		ui.spot.style.height = (r.height + pad * 2) + 'px';

		var pw = pop.offsetWidth;
		var ph = pop.offsetHeight;
		var side = 'bottom';
		var top = r.bottom + pad + gap;
		if (top + ph > vh - 8) {
			if (r.top - pad - gap - ph >= 8) {
				side = 'top';
				top = r.top - pad - gap - ph;
			} else {
				// No entra arriba ni abajo: dentro de la pantalla, abajo a la derecha del elemento.
				side = 'inside';
				top = Math.max(8, Math.min(vh - ph - 8, r.top + 16));
			}
		}
		var left = r.left + r.width / 2 - pw / 2;
		left = Math.max(16, Math.min(vw - pw - 16, left));
		pop.style.left = left + 'px';
		pop.style.top = top + 'px';
		pop.setAttribute('data-side', side);
		var arrowX = Math.max(18, Math.min(pw - 18, r.left + r.width / 2 - left));
		pop.style.setProperty('--opro-arrow-x', arrowX + 'px');
	}

	function go(i) {
		if (i < 0 || i >= steps.length) { return; }
		idx = i;
		var s = steps[i];
		target = s.el ? resolve(s.el) : null;
		ui.count.textContent = t.count.replace('%1$d', i + 1).replace('%2$d', steps.length);
		ui.title.textContent = s.title;
		ui.text.textContent = s.text;
		ui.prev.disabled = i === 0;
		ui.next.textContent = i === steps.length - 1 ? t.done : t.next;
		ui.never.hidden = !autoRun;
		ui.dots.innerHTML = '';
		for (var d = 0; d < steps.length; d++) {
			ui.dots.appendChild(el('span', d === i ? 'is-active' : ''));
		}
		if (target) {
			var r = target.getBoundingClientRect();
			if (r.top < 40 || r.bottom > window.innerHeight - 40) {
				target.scrollIntoView({ block: 'center' });
			}
		}
		place();
		// Segundo cálculo: el alto del popover cambia con el texto.
		window.requestAnimationFrame(place);
		ui.pop.focus();
	}

	function onKey(e) {
		if (!ui) { return; }
		if (e.key === 'Escape') { e.preventDefault(); end(false); return; }
		if (e.key === 'ArrowRight' && !/INPUT|TEXTAREA|SELECT/.test(e.target.tagName)) { e.preventDefault(); ui.next.click(); return; }
		if (e.key === 'ArrowLeft' && !/INPUT|TEXTAREA|SELECT/.test(e.target.tagName)) { e.preventDefault(); go(idx - 1); return; }
		if (e.key === 'Tab') {
			var f = Array.prototype.filter.call(ui.pop.querySelectorAll('button'), function (b) { return !b.disabled && !b.hidden; });
			if (!f.length) { return; }
			var first = f[0];
			var last = f[f.length - 1];
			if (e.shiftKey && (document.activeElement === first || document.activeElement === ui.pop)) { e.preventDefault(); last.focus(); }
			else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
		}
	}

	function start(auto) {
		if (ui) { return; }
		steps = build();
		if (!steps.length) {
			var toast = document.getElementById('opro-toast');
			if (toast && !auto) {
				toast.textContent = t.nothing;
				toast.className = 'opro-toast is-visible';
				setTimeout(function () { toast.className = 'opro-toast'; }, 4000);
			}
			return;
		}
		autoRun = !!auto;
		lastFocus = document.activeElement;
		ui = createUI();
		document.addEventListener('keydown', onKey, true);
		window.addEventListener('resize', place);
		window.addEventListener('scroll', place, true);
		go(0);
	}

	function end(completed, silent) {
		if (!ui) { return; }
		document.removeEventListener('keydown', onKey, true);
		window.removeEventListener('resize', place);
		window.removeEventListener('scroll', place, true);
		ui.root.parentNode.removeChild(ui.root);
		ui = null;
		target = null;
		if (!silent) { send(cfg.tab); }
		if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
	}

	var btn = document.getElementById('opro-tour-btn');
	if (btn) {
		btn.addEventListener('click', function () { start(false); });
	}
	if (cfg.auto) {
		window.setTimeout(function () { start(true); }, 700);
	}
	window.OPRO_TOUR_API = { start: start, end: end };
})();
