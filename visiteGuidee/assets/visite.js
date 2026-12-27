/* Guided tour of CollectiveAccess: the player. Providence runs in a frame; the banner, the fake pointer and the
   progress live around it and survive every page load of the application. No dependency.
   The lesson is data (a JSON file of the plugin, embedded in the page): this script knows gestures, not lessons.
   Query string: ?auto=1 plays the lesson by itself, &fast=1 without pauses (checks), ?debug=1 shows the log,
   ?shoot=1 hides the buttons (recording). */
(function () {
	'use strict';
	var FRAME_W = 1280, FRAME_H = 576, BANNER = 0.2;
	var base = document.body.dataset.base, q = new URLSearchParams(location.search);
	var app = document.getElementById('app'), stage = document.getElementById('stage'), pointer = document.getElementById('pointer'),
		ripple = document.getElementById('ripple'), halo = document.getElementById('halo'), fake = document.getElementById('fakeList'), drag = document.getElementById('drag'),
		line = document.getElementById('line'), meta = document.getElementById('meta'), log = document.getElementById('log');
	var scale = 1, zoom = { z: 1, tx: 0, ty: 0 }, pos = { x: 200, y: 200 }, results = [], reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	if (q.get('debug')) { document.body.classList.add('debug'); }
	if (q.get('shoot')) { document.body.classList.add('shooting'); }
	var stamp = new Date().toISOString().slice(11, 19).replace(/:/g, '');

	// ---- layout ------------------------------------------------------------------------------
	function layout() {
		var W = window.innerWidth, H = window.innerHeight, bannerH = Math.round(H * BANNER), stageH = H - bannerH;
		document.body.classList.toggle('tooSmall', W < 1280);
		scale = Math.min(W / FRAME_W, stageH / FRAME_H);
		stage.style.width = W + 'px'; stage.style.height = stageH + 'px';
		document.getElementById('banner').style.height = bannerH + 'px';
		line.style.fontSize = (30 * H / 1080) + 'px'; meta.style.fontSize = (20 * H / 1080) + 'px';
		pointer.style.width = pointer.style.height = (44 * H / 1080) + 'px';
		applyZoom();
	}
	function applyZoom() { app.style.transform = 'translate(' + zoom.tx + 'px,' + zoom.ty + 'px) scale(' + (scale * zoom.z) + ')'; }
	window.addEventListener('resize', layout);

	// ---- helpers -----------------------------------------------------------------------------
	var FAST = !!q.get('fast');
	var sleep = function (ms) { return new Promise(function (r) { setTimeout(r, FAST ? Math.min(ms, 60) : ms); }); };
	function win() { return app.contentWindow; }
	function doc() { return app.contentDocument; }
	function $(sel, root) { return (root || doc()).querySelector(sel); }
	function visible(el) { if (!el) { return false; } var r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0 && win().getComputedStyle(el).visibility !== 'hidden'; }
	/** Waits until fn() returns something truthy: no fixed delay */
	async function until(fn, what, timeout) {
		var t0 = Date.now(), v;
		while (Date.now() - t0 < (timeout || 15000)) { try { v = fn(); } catch (e) { v = null; } if (v) { return v; } await sleep(80); }
		throw new Error('introuvable : ' + what);
	}
	function loaded() {
		return new Promise(function (resolve, reject) {
			var timer = setTimeout(function () { reject(new Error('la page ne se charge pas')); }, 30000);
			app.addEventListener('load', function once() { app.removeEventListener('load', once); clearTimeout(timer); prepare(); resolve(); });
		});
	}
	/** After each page load of the frame: native dialogs redrawn as log lines, unsaved-changes warning off */
	function prepare() {
		var w = win();
		w.alert = function (m) { note('alerte interceptée : ' + m); };
		w.confirm = function (m) { note('confirmation interceptée : ' + m); return true; };
		try { if (w.caUI && w.caUI.utils && w.caUI.utils.disableUnsavedChangesWarning) { w.caUI.utils.disableUnsavedChangesWarning(true); } } catch (e) {}
		w.onbeforeunload = null;
		keepInFrame();
	}
	/** Providence posts its forms to the top window: inside the player they must stay in the frame */
	function keepInFrame() {
		doc().querySelectorAll('form[target], a[target], base[target]').forEach(function (el) {
			if (['_top', '_parent'].indexOf((el.getAttribute('target') || '').toLowerCase()) >= 0) { el.setAttribute('target', '_self'); }
		});
	}
	function note(text) { log.textContent += text + '\n'; }
	/** Comparison of labels: case, accents and spaces set aside */
	function norm(t) { return String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[»›]/g, '').replace(/\s+/g, ' ').trim().toLowerCase(); }
	/** Bundle of the form by the text of its label */
	function bundle(label) {
		var exact = null, prefix = null, want = norm(label);
		doc().querySelectorAll('.bundleLabel').forEach(function (b) {
			var s = b.querySelector('.formLabelText') || b.querySelector('span'); if (!s || !visible(b)) { return; }
			var t = norm(s.textContent);
			if (!exact && t === want) { exact = b; } else if (!prefix && t.indexOf(want) === 0) { prefix = b; }
		});
		return exact || prefix;
	}
	/** Centre of an element of the frame, in the coordinates of the player page */
	function centre(el, where) {
		var fr = app.getBoundingClientRect(), k = fr.width / FRAME_W, r = el.getBoundingClientRect();
		return { x: fr.left + (r.left + (where === 'left' ? Math.min(40, r.width / 2) : r.width / 2)) * k, y: fr.top + (r.top + r.height / 2) * k,
			left: fr.left + r.left * k, top: fr.top + r.top * k, width: r.width * k, height: r.height * k, k: k };
	}
	async function bring(el) {
		el.scrollIntoView({ block: 'center', inline: 'nearest' });
		// some pages scroll inside a container of their own: when the element is still out of the frame, the page itself is moved
		var r = el.getBoundingClientRect(), se = doc().scrollingElement || doc().documentElement;
		if (r.bottom > FRAME_H || r.top < 0) { se.scrollTop += (r.top + r.height / 2) - FRAME_H / 2; }
		await sleep(250);
	}

	// ---- pointer, halo, magnifier -------------------------------------------------------------
	async function moveTo(x, y) {
		var d = Math.hypot(x - pos.x, y - pos.y), ms = (reduced || FAST) ? 0 : Math.max(400, Math.min(1200, d * 1.1));
		pointer.style.transitionDuration = ms + 'ms'; pointer.style.transform = 'translate(' + x + 'px,' + y + 'px)';
		pos = { x: x, y: y }; await sleep(ms + 60);
	}
	async function pointAt(el, where) {
		await bring(el);
		var c = centre(el, where), sh = stage.clientHeight;
		// an element that cannot be brought into the frame (fixed column longer than the window) is not circled over the banner
		if (c.top + c.height > sh + 4 || c.top < -4) { unhalo(); await moveTo(Math.max(10, Math.min(stage.clientWidth - 10, c.x)), Math.max(10, Math.min(sh - 24, c.y))); return c; }
		halo.style.display = 'block'; halo.style.left = (c.left - 6) + 'px'; halo.style.top = (c.top - 6) + 'px'; halo.style.width = (c.width + 6) + 'px'; halo.style.height = (c.height + 6) + 'px';
		await moveTo(c.x, c.y);
		return c;
	}
	async function clickFx() {
		ripple.style.left = pos.x + 'px'; ripple.style.top = pos.y + 'px'; ripple.classList.remove('go'); void ripple.offsetWidth; ripple.classList.add('go'); await sleep(260);
	}
	function unhalo() { halo.style.display = 'none'; }
	/** Zooms on an element of the frame (factor up to 2.5), or back with no element.
	    The left edge of the element is brought to the left edge of the page, with a margin: a field is read from its start. */
	async function magnify(el, factor) {
		unhalo();
		if (!el) { zoom = { z: 1, tx: 0, ty: 0 }; applyZoom(); await sleep(reduced ? 0 : 650); return; }
		await bring(el);
		var z = Math.min(2.5, factor || 2), S = scale * z, r = el.getBoundingClientRect(), sw = stage.clientWidth, sh = stage.clientHeight, margin = sw * 0.03;
		var tx = margin - r.left * S, ty = sh / 2 - (r.top + r.height / 2) * S;
		zoom = { z: z, tx: Math.max(sw - FRAME_W * S, Math.min(0, tx)), ty: Math.max(sh - FRAME_H * S, Math.min(0, ty)) };
		applyZoom(); await sleep(reduced ? 0 : 650);
	}

	// ---- the gestures -------------------------------------------------------------------------
	/** Top menu: opened by hover events, entry after entry, then the last entry is clicked */
	async function menu(path) {
		var w = win(), jq = w.jQuery, list = doc().querySelector('ul.sf-menu'), li = null;
		for (var i = 0; i < path.length; i++) {
			var scope = li ? li.querySelector(':scope > ul') : list, found = null;
			for (var c of scope.children) { var a = c.querySelector(':scope > a'); if (a && norm(a.textContent) === norm(path[i])) { found = c; break; } }
			if (!found) { throw new Error('menu introuvable : ' + path[i]); }
			li = found;
			var link = li.querySelector(':scope > a');
			await until(function () { return visible(link); }, 'menu ' + path[i], 4000);
			await pointAt(link);
			jq(li).trigger('mouseenter').trigger('mouseover'); jq(link).trigger('mouseenter').trigger('mouseover');
			await sleep(350);
		}
		var last = li.querySelector(':scope > a'), nav = loaded();
		await clickFx(); unhalo(); last.click(); await nav;
	}
	/** Typing letter by letter, with the events a real keyboard sends */
	async function type(el, text) {
		var c = await pointAt(el, 'left'); await clickFx(); el.focus();
		// the pointer steps just under the field, so that it does not hide what is being typed
		await moveTo(c.left + Math.min(40, c.width / 2), c.top + c.height + 4);
		var previous = el.value; el.value = '';
		for (var ch of text) {
			el.value += ch;
			el.dispatchEvent(new (win().KeyboardEvent)('keydown', { key: ch, bubbles: true }));
			el.dispatchEvent(new (win().Event)('input', { bubbles: true }));
			el.dispatchEvent(new (win().KeyboardEvent)('keyup', { key: ch, bubbles: true }));
			await sleep((reduced || FAST) ? 0 : 38);
		}
		el.dispatchEvent(new (win().Event)('change', { bubbles: true }));
		return previous;
	}
	/** Autocomplete: letters typed, the proposals of the server awaited, the right one clicked */
	async function lookup(el, letters, wanted) {
		var jq = win().jQuery;
		await type(el, letters);
		// the typed letters start the search by themselves; when the widget is there it is asked once more, in case it missed them
		try { if (jq(el).data('ui-autocomplete') || jq(el).data('autocomplete')) { jq(el).autocomplete('search', letters); } } catch (e) {}
		var item = await until(function () {
			var items = Array.prototype.filter.call(doc().querySelectorAll('ul.ui-autocomplete li'), visible);
			if (!items.length) { return null; }
			return items.find(function (li) { return !wanted || li.textContent.toLowerCase().indexOf(wanted.toLowerCase()) >= 0; }) || null;
		}, 'proposition « ' + (wanted || letters) + ' »', 12000);
		var label = item.textContent.trim();
		if (/ERREUR|invalide/i.test(label)) { throw new Error('le service de recherche répond : ' + label); }
		await pointAt(item, 'left'); await clickFx(); unhalo();
		var target = item.querySelector('a, div') || item;
		jq(target).trigger('mouseenter').trigger('click');
		await sleep(300);
		return label;
	}
	/** Drop-down list: a script cannot open a native list, so a fake one is drawn, then the value is set */
	async function choose(select, text) {
		var c = await pointAt(select); await clickFx();
		var options = Array.prototype.slice.call(select.options), index = options.findIndex(function (o) { return norm(o.textContent) === norm(text); });
		// the exact value first; failing that, the first one containing the text
		if (index < 0) { index = options.findIndex(function (o) { return norm(o.textContent).indexOf(norm(text)) >= 0; }); }
		if (index < 0) { throw new Error('valeur absente de la liste : ' + text); }
		fake.innerHTML = '';
		options.forEach(function (o, i) { var d = document.createElement('div'); d.textContent = o.textContent.trim() || '—'; if (i === select.selectedIndex) { d.className = 'on'; } fake.appendChild(d); });
		fake.style.display = 'block'; fake.style.left = c.left + 'px'; fake.style.top = (c.top + c.height) + 'px'; fake.style.minWidth = c.width + 'px'; fake.style.fontSize = (13 * c.k) + 'px';
		unhalo(); await sleep(250);
		var row = fake.children[index], r = row.getBoundingClientRect();
		await moveTo(r.left + Math.min(60, r.width / 2), r.top + r.height / 2);
		Array.prototype.forEach.call(fake.children, function (d) { d.className = ''; }); row.className = 'on';
		await clickFx();
		select.selectedIndex = index; select.dispatchEvent(new (win().Event)('change', { bubbles: true }));
		fake.style.display = 'none';
		return options[index].textContent.trim();
	}
	/** Image: a file supplied by the demo is given to the file control, as a drop would */
	/** A picture file is dragged from the edge of the screen, as from a folder of the computer, and dropped on the media area */
	async function addImage(input, zone, url, name, thumb) {
		await bring(zone || input);
		var blob = await (await fetch(url)).blob();
		var c = centre(zone || input), sw = stage.clientWidth, sh = stage.clientHeight, w = Math.round(sw * 0.075);
		// the file appears at the right edge of the screen, with its name
		drag.innerHTML = ''; var img = new Image(); img.src = thumb || url; img.alt = '';
		drag.appendChild(img); drag.appendChild(document.createElement('span')).textContent = name;
		drag.style.width = w + 'px'; drag.style.transitionDuration = '0ms'; drag.className = '';
		var x0 = sw - w * 1.5, y0 = sh * 0.3;
		drag.style.transform = 'translate(' + x0 + 'px,' + y0 + 'px)'; drag.style.display = 'block'; void drag.offsetWidth; drag.classList.add('shown');
		await sleep(reduced ? 0 : 500);
		// taken with the pointer, carried over the media area, dropped
		await moveTo(x0 + w / 2, y0 + w / 2); await clickFx(); drag.classList.add('held');
		halo.style.display = 'block'; halo.style.left = (c.left - 6) + 'px'; halo.style.top = (c.top - 6) + 'px'; halo.style.width = (c.width + 6) + 'px'; halo.style.height = (c.height + 6) + 'px';
		var d = Math.hypot(c.x - pos.x, c.y - pos.y), ms = (reduced || FAST) ? 0 : Math.max(900, Math.min(1600, d * 1.4));
		drag.style.transitionDuration = ms + 'ms'; drag.style.transform = 'translate(' + (c.x - w / 2) + 'px,' + (c.y - w / 2) + 'px)';
		pointer.style.transitionDuration = ms + 'ms'; pointer.style.transform = 'translate(' + c.x + 'px,' + c.y + 'px)'; pos = { x: c.x, y: c.y };
		await sleep(ms + 200);
		drag.classList.remove('held'); drag.classList.add('dropped'); await clickFx(); await sleep(reduced ? 0 : 350); drag.style.display = 'none';
		var file = new (win().File)([blob], name, { type: 'image/jpeg' }), dt = new (win().DataTransfer)();
		dt.items.add(file); input.files = dt.files;
		input.dispatchEvent(new (win().Event)('change', { bubbles: true }));
		unhalo();
		return input.files.length + ' fichier, ' + Math.round(blob.size / 1024) + ' Ko';
	}
	async function save() {
		var button = await until(function () { return Array.prototype.find.call(doc().querySelectorAll('a.form-button, .idcSaveBar a'), function (a) { return visible(a) && /Enregistrer/.test(a.textContent); }); }, 'bouton Enregistrer');
		await pointAt(button); keepInFrame(); var nav = loaded(); await clickFx(); unhalo(); button.click(); await nav;
		var box = await until(function () { return doc().querySelector('.notification-info-box, .notification-error-box'); }, 'message après enregistrement', 10000);
		var error = doc().querySelector('.notification-error-box');
		if (error) { throw new Error('message d\'erreur : ' + error.textContent.trim().slice(0, 160)); }
		return box.textContent.trim().split('\n')[0];
	}


	// ---- targets: named, never by position ----------------------------------------------------
	/** Fields of a bundle a user can act on: the hidden templates of Providence are left out */
	function fields(b, kinds) {
		var root = b.parentNode || b;
		return Array.prototype.filter.call(root.querySelectorAll(kinds || 'input[type=text], textarea, select'), function (f) { return visible(f) && (f.name || '').indexOf('{') < 0 && !f.disabled; });
	}
	/**
	 * Element named by a target, null when it is not on the page (yet).
	 *   champ:Label            first field of the bundle with this label ; champ:Label#2 the second ; champ:Label|select a list
	 *   bloc:Label             the bundle itself
	 *   bouton:Text            button of the application (Enregistrer, Recherche...)
	 *   lien:Text              link with exactly this text ; lien~Text containing it
	 *   onglet:Text            screen of the editor, in the left column
	 *   menu:Text              entry of the top menu
	 *   texte:Text             smallest element showing this text
	 *   nom:name               field by its name attribute ; css:selector as a last resort
	 */
	function find(target) {
		var m = /^([a-z]+)([:~])(.*)$/.exec(fill(target || '')); if (!m) { return null; }
		var kind = m[1], contains = (m[2] === '~'), value = m[3], d = doc(), all;
		var textIs = function (el, v) { var t = norm(el.textContent); return contains ? t.indexOf(norm(v)) >= 0 : t === norm(v); };
		if (kind === 'champ' || kind === 'bloc') {
			var parts = /^(.*?)(?:#(\d+))?(?:\|(.+))?$/.exec(value), b = bundle(parts[1]); if (!b) { return null; }
			if (kind === 'bloc') { return b.parentNode || b; }
			var list = fields(b, parts[3] === 'select' ? 'select' : (parts[3] === 'recherche' ? 'input.lookupBg, input.ui-autocomplete-input' : (parts[3] === 'fichier' ? null : 'input[type=text], textarea, select')));
			return list[(parseInt(parts[2], 10) || 1) - 1] || null;
		}
		if (kind === 'bouton') {
			all = d.querySelectorAll('a.form-button, button, input[type=submit], input[type=button], a.button, .idcSaveBar a, a.exSubmit, a.acButton, .acButton, .exSubmit');
			return Array.prototype.find.call(all, function (el) { return visible(el) && (textIs(el, value) || norm(el.value) === norm(value)); }) || null;
		}
		if (kind === 'lien') { return Array.prototype.find.call(d.querySelectorAll('a'), function (el) { return visible(el) && textIs(el, value); }) || null; }
		if (kind === 'onglet') { return Array.prototype.find.call(d.querySelectorAll('#leftNav a, #leftNavSidebar a, .sf-vertical a'), function (el) { return visible(el) && textIs(el, value); }) || null; }
		if (kind === 'menu') { return Array.prototype.find.call(d.querySelectorAll('ul.sf-menu > li > a'), function (el) { return visible(el) && textIs(el, value); }) || null; }
		if (kind === 'ligne') {
			// ligne:Text      the table row (or labelled line) whose heading cell says this text ; ligne:Text|select its list
			var lp = /^(.*?)(?:\|(.+))?$/.exec(value);
			var cell = Array.prototype.find.call(d.querySelectorAll('td, th, label, dt'), function (el) { return visible(el) && norm(el.textContent) === norm(lp[1]); });
			if (!cell) { return null; }
			var row = cell.closest('tr') || cell.parentNode;
			if (!lp[2]) { return row; }
			return Array.prototype.find.call(row.querySelectorAll(lp[2] === 'select' ? 'select' : (lp[2] === 'case' ? 'input[type=checkbox]' : 'input[type=text], textarea')), visible) || null;
		}
		if (kind === 'nom') { return Array.prototype.find.call(d.querySelectorAll('[name="' + value + '"]'), visible) || null; }
		if (kind === 'css') { return Array.prototype.find.call(d.querySelectorAll(value), visible) || null; }
		if (kind === 'texte') {
			// the element that says this text and the least besides
			var best = null, size = 0, want = norm(value);
			d.querySelectorAll('body *').forEach(function (el) {
				if (!visible(el) || /^(SCRIPT|STYLE|OPTION|SELECT)$/.test(el.tagName)) { return; }
				var t = norm(el.textContent);
				if (t.indexOf(want) >= 0 && (!best || t.length < size || (t.length === size && best.contains(el)))) { best = el; size = t.length; }
			});
			return best;
		}
		return null;
	}
	function target(name, timeout) { return until(function () { return find(name); }, name, timeout || 15000); }

	// ---- the actions a lesson may ask for -----------------------------------------------------
	function fill(text) { return String(text == null ? '' : text).replace(/\{\{n\}\}/g, stamp).replace(/\{\{annee\}\}/g, String(new Date().getFullYear())); }
	/** A click that leaves the page: the next page is awaited, whichever way it comes */
	async function clickEl(el, navigates, where) {
		await pointAt(el, where); keepInFrame();
		var nav = navigates ? loaded() : null;
		await clickFx(); unhalo();
		if (el.tagName === 'A' && navigates && el.getAttribute('href') && el.getAttribute('href').charAt(0) !== '#' && !el.getAttribute('onclick')) { win().location.href = el.href; } else { el.click(); }
		if (nav) { await nav; }
	}
	var actions = {
		expliquer: async function () { return ''; },
		montrer: async function (g) { var el = await target(g.cible); await pointAt(el, g.ou); await sleep(900); if (!g.garder) { unhalo(); } return shown(el); },
		cliquer: async function (g) { var el = await target(g.cible); await clickEl(el, !!g.navigue, g.ou); if (g.attend) { await target(g.attend); } return 'clic : ' + shown(el); },
		menu: async function (g) { await menu(g.chemin); if (g.attend) { await target(g.attend); } return doc().title.slice(0, 50); },
		aller: async function (g) { var nav = loaded(); win().location.href = base + '/index.php/' + fill(g.page); await nav; if (g.attend) { await target(g.attend); } return doc().title.slice(0, 50); },
		saisir: async function (g) {
			var el = await target(g.cible);
			if (g.loupe) { await magnify(el, 2); }
			await type(el, fill(g.valeur)); await sleep(350);
			if (g.loupe) { await magnify(null); }
			unhalo(); return el.value;
		},
		/** Return key in a field: its form is sent */
		valider: async function (g) {
			var el = await target(g.cible), nav = loaded(); keepInFrame();
			var form = el.form || el.closest('form');
			if (win().jQuery && form) { win().jQuery(form).trigger('submit'); } else if (form) { form.submit(); }
			await nav; if (g.attend) { await target(g.attend); }
			return 'envoyé';
		},
		choisir: async function (g) { var el = await target(g.cible); var v = await choose(el, fill(g.valeur)); return 'choisi : ' + v; },
		/** A record found by its first letters and linked; its relationship type chosen when asked for */
		lier: async function (g) {
			var b = await until(function () { return bundle(g.bloc); }, 'bloc ' + g.bloc), root = b.parentNode || b;
			var input = function () { return Array.prototype.find.call(root.querySelectorAll('input.lookupBg, input.ui-autocomplete-input'), function (i) { return visible(i) && !i.value; }); };
			if (!input()) {
				var add = Array.prototype.find.call(root.querySelectorAll('a'), function (a) { return visible(a) && /Ajouter/.test(a.textContent); });
				if (add) { await pointAt(add, 'left'); await clickFx(); add.click(); }
			}
			var f = await until(input, 'champ de recherche de « ' + g.bloc + ' »');
			if (g.loupe) { await magnify(f, 2); }
			var picked = await lookup(f, fill(g.lettres), fill(g.choix || g.lettres));
			if (g.loupe) { await magnify(null); }
			if (g.type) {
				var sel = await until(function () { return Array.prototype.find.call(root.querySelectorAll('select'), function (x) { return visible(x) && Array.prototype.some.call(x.options, function (o) { return norm(o.textContent).indexOf(norm(g.type)) >= 0; }); }); }, 'type de relation « ' + g.type + ' »', 8000);
				await choose(sel, g.type);
			}
			return 'lié : ' + picked;
		},
		media: async function (g) {
			var b = await until(function () { return bundle(g.bloc || 'Médias'); }, 'bloc des médias'), root = b.parentNode || b;
			var out = await addImage(root.querySelector('input[type=file]'), root.querySelector('.mediaUploadArea'), base + '/app/plugins/visiteGuidee/assets/img/' + g.fichier, g.fichier, base + '/app/plugins/visiteGuidee/assets/img/' + (g.vignette || g.fichier));
			await sleep(1200); return out;
		},
		/** A lookup field outside a record form (a reader at the desk, a document in the reading room) */
		proposer: async function (g) {
			var el = await target(g.cible);
			if (g.loupe) { await magnify(el, 2); }
			var picked = await lookup(el, fill(g.lettres), fill(g.choix || g.lettres));
			if (g.loupe) { await magnify(null); }
			return 'choisi : ' + picked;
		},
		cocher: async function (g) { var el = await target(g.cible); await pointAt(el); await clickFx(); unhalo(); if (!el.checked) { el.click(); } return 'coché'; },
		enregistrer: async function () { return await save(); },
		attendre: async function (g) { if (g.cible) { await target(g.cible, g.delai || 20000); } else { await sleep(g.ms || 800); } return ''; },
		loupe: async function (g) { await magnify(g.cible ? await target(g.cible) : null, g.facteur || 2); return ''; }
	};
	function shown(el) { return norm(el.value || el.textContent).slice(0, 60); }

	// ---- player -------------------------------------------------------------------------------
	var lesson = JSON.parse(document.getElementById('lecon').textContent), steps = lesson.etapes || [];
	var current = -1, busy = false, next_button = document.getElementById('next');
	function show(i) {
		var s = steps[i];
		line.innerHTML = fill(s.texte).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/\*\*(.+?)\*\*/g, '<b>$1</b>');
		meta.classList.remove('bad');
		meta.textContent = (lesson.metier ? lesson.metier + ' · ' : '') + lesson.titre + ' · étape ' + (i + 1) + ' sur ' + steps.length;
		if (fill(s.texte).replace(/\*\*/g, '').length > 150) { note('ATTENTION étape ' + (i + 1) + ' : texte de plus de 150 caractères'); }
		document.getElementById('prev').disabled = true;	// going back comes with the reset of the demonstration data
	}
	async function next() {
		if (busy) { return; }
		if (current >= steps.length - 1) { finish(); return; }
		busy = true; next_button.disabled = true; current++; show(current);
		var s = steps[current], g = s.geste || { action: 'expliquer' }, t0 = performance.now(), r = { step: current + 1, gesture: g.action + (g.cible ? ' ' + g.cible : (g.chemin ? ' ' + g.chemin.join(' > ') : (g.bloc ? ' ' + g.bloc : ''))), ok: true };
		try {
			if (!actions[g.action]) { throw new Error('action inconnue : ' + g.action); }
			r.detail = String(await actions[g.action](g));
		} catch (e) {
			r.ok = false; r.detail = e.message; unhalo(); fake.style.display = 'none'; drag.style.display = 'none';
			try { await magnify(null); } catch (x) {}
			meta.classList.add('bad'); meta.textContent = 'Étape ' + (current + 1) + ' : ' + e.message;
		}
		r.ms = Math.round(performance.now() - t0); results.push(r);
		note((r.ok ? 'OK    ' : 'ECHEC ') + r.step + ' ' + r.gesture + ' (' + r.ms + ' ms) ' + r.detail);
		window.__results = results; window.__done = (current >= steps.length - 1);
		busy = false; next_button.disabled = false;
		if (window.__done) { next_button.title = 'Revenir à la liste des leçons'; }
	}
	function finish() { window.location.href = base + '/index.php/visiteGuidee/Visite/Index'; }
	next_button.addEventListener('click', next);
	document.getElementById('prev').disabled = true;
	// leaves the player: the application opens in the whole window, on the page the frame is showing
	// The visitor's own pointer is hidden over the application: a greyed "no action" pointer shows where it is
	(function () {
		var ghost = document.getElementById('ghost'), veil = document.getElementById('veil');
		veil.addEventListener('mousemove', function (e) { ghost.style.display = 'block'; ghost.style.transform = 'translate(' + e.clientX + 'px,' + e.clientY + 'px)'; });
		veil.addEventListener('mouseleave', function () { ghost.style.display = 'none'; });
	})();
	// Full screen, on request: the label follows the state, whichever way full screen is left (button or Escape key)
	(function () {
		var full = document.getElementById('full'), root = document.documentElement;
		if (!root.requestFullscreen) { full.style.display = 'none'; return; }
		full.addEventListener('click', function () { if (document.fullscreenElement) { document.exitFullscreen(); } else { root.requestFullscreen().catch(function () {}); } });
		document.addEventListener('fullscreenchange', function () {
			var on = !!document.fullscreenElement;
			// in full screen the button keeps its icon only: its label stays in the tooltip and for screen readers
			document.getElementById('fullLabel').style.display = on ? 'none' : ''; full.setAttribute('aria-label', on ? 'Quitter le plein écran' : 'Plein écran');
			full.querySelector('svg').style.marginRight = on ? '0' : '.4em';
			full.title = on ? 'Quitter le plein écran' : 'Afficher la visite en plein écran';
		});
	})();
	document.getElementById('quit').addEventListener('click', function () {
		var here = '';
		try { here = win().location.href; } catch (e) {}
		window.location.href = (here && here.indexOf('about:') !== 0) ? here : base + '/index.php/Dashboard/Index';
	});
	window.addEventListener('keydown', function (e) { if (['ArrowRight', 'PageDown', ' '].indexOf(e.key) >= 0) { e.preventDefault(); next(); } });
	// every page the frame loads is prepared, whether a gesture awaited it or the application moved by itself
	app.addEventListener('load', function () { try { prepare(); } catch (e) {} });
	layout(); pointer.style.transform = 'translate(' + pos.x + 'px,' + pos.y + 'px)';
	line.textContent = 'Chargement de l\'application…'; meta.textContent = lesson.titre;
	var first = loaded(); app.src = base + '/index.php/' + (lesson.depart || 'Dashboard/Index');
	first.then(async function () {
		if (q.get('auto')) {
			while (current < steps.length - 1) {
				await next();
				// time to read the banner: on the length of its text
				var read = Math.max(1800, fill(steps[current].texte).length * 55);
				await new Promise(function (r) { setTimeout(r, FAST ? 80 : read); });
			}
		} else { next(); }
	}).catch(function (e) { line.textContent = 'Erreur : ' + e.message; });
})();
