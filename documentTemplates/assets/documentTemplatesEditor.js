/**
 * Visual editor of a document template.
 *
 * The Word file is rendered in the page by docx-preview. A place of the document is named to the
 * server by the rank of its paragraph and a number of characters, spaces left out (see DocxEditor.php):
 * the list of characters counted as spaces must stay the same on both sides.
 */
(function() {
	var S = window.documentTemplatesEditorSettings, T = S.texts;
	var SPACES = " \t\n\r\u00A0\u202F\u2009\u200B\u2002\u2003\uFEFF";
	var TAG = /\{\{(.+?)\}\}/g;
	var REPEAT = ['repeat', 'repeter', 'répéter'];
	// without this header CollectiveAccess wraps the answer in the page frame
	var AJAX = { 'X-Requested-With': 'XMLHttpRequest' };
	var $ = function(id) { return document.getElementById(id); };
	var page = $('dtePage'), stage = $('dteStage');
	var catalogues = {}, labels = {}, tableLabels = {};
	var paragraphs = [], blocks = [];
	var state = { field: null, place: null, chip: null, token: S.token, changes: S.changes, canUndo: S.canUndo, busy: false };

	function strip(text) { var out = ''; for (var i = 0; i < text.length; i++) { if (SPACES.indexOf(text[i]) < 0) { out += text[i]; } } return out; }
	function isSpace(c) { return !!c && SPACES.indexOf(c) >= 0; }
	function text(template, value) { return template.replace('%1', value); }
	function say(message) { var m = $('dteMessage'); m.textContent = message; m.style.display = 'block'; clearTimeout(say.t); say.t = setTimeout(function() { m.style.display = 'none'; }, 6000); }

	function learn(catalogue) {
		catalogues[catalogue.table] = catalogue;
		catalogue.groups.forEach(function(g) { g.fields.forEach(function(f) { if (!labels[f.tag]) { labels[f.tag] = f.label; } }); });
		(catalogue.repeatable || []).forEach(function(r) { tableLabels[r.table] = r.label; });
	}
	learn(S.catalogue);

	function parse(spec) {
		spec = spec.replace(/[\u201C\u201D\u00AB\u00BB]/g, '"').replace(/\s+/g, ' ').trim();
		var word = spec.split(' ')[0].toLowerCase(), rest = spec.substr(word.length).trim();
		if (REPEAT.indexOf(word) >= 0) { return { kind: 'repeat', spec: rest, table: rest.split(' ')[0] }; }
		if (word[0] === '/' && REPEAT.indexOf(word.substr(1)) >= 0) { return { kind: 'end', spec: '' }; }
		if (word === 'image') { return { kind: 'image', spec: spec }; }
		return { kind: 'field', spec: spec };
	}
	function chipLabel(parsed) {
		if (parsed.kind === 'repeat') { return '⟳ ' + text(T.repeatedFor, tableLabels[parsed.table] || parsed.table); }
		if (parsed.kind === 'end') { return '⟳ ' + T.end; }
		if (parsed.kind === 'image') { return '▣ ' + (labels[parsed.spec] || labels['image medium width=4cm'] || 'image'); }
		return labels[parsed.spec] || unitLabel(parsed.spec) || parsed.spec;
	}
	/** Name of a display template that reads related records: "people (borrower): name" in place of its markup */
	function unitLabel(spec) {
		var m = /<unit\b[^>]*relativeTo\s*=\s*["']([A-Za-z_.]+)["'][^>]*>([\s\S]*)<\/unit>/i.exec(spec);
		if (!m) { return ''; }
		var table = m[1].split('.')[0], types = /restrictToRelationshipTypes\s*=\s*["']([^"']+)["']/i.exec(spec);
		var fields = [], re = /\^([A-Za-z_]+(?:\.[A-Za-z0-9_]+)+)/g, f;
		var own = (tableLabels[table] || table) + ' : ';
		while ((f = re.exec(m[2]))) { var name = labels[f[1]] || f[1].split('.').pop(); if (name.indexOf(own) === 0) { name = name.substr(own.length); } if (fields.indexOf(name) < 0) { fields.push(name); } }
		return (tableLabels[table] || table) + (types ? ' (' + types[1].replace(/,/g, ', ') + ')' : '') + (fields.length ? ' : ' + fields.join(', ') : '');
	}

	/** Tags of the rendered document become chips; their text stays in place, so that counting characters still works */
	function decorate() {
		paragraphs = Array.prototype.slice.call(page.querySelectorAll('article p'));
		var walker = document.createTreeWalker(page, NodeFilter.SHOW_TEXT, null), nodes = [], node;
		while ((node = walker.nextNode())) { if (node.nodeValue.indexOf('{{') >= 0) { nodes.push(node); } }
		nodes.forEach(function(n) {
			var value = n.nodeValue, last = 0, match, fragment = document.createDocumentFragment(), found = false;
			TAG.lastIndex = 0;
			while ((match = TAG.exec(value))) {
				found = true;
				if (match.index > last) { fragment.appendChild(document.createTextNode(value.substring(last, match.index))); }
				var parsed = parse(match[1]), chip = document.createElement('span');
				chip.className = 'dtChip dtChip' + parsed.kind.charAt(0).toUpperCase() + parsed.kind.substr(1);
				chip.setAttribute('contenteditable', 'false');
				chip.setAttribute('data-kind', parsed.kind);
				chip.setAttribute('data-spec', parsed.spec);
				if (parsed.table) { chip.setAttribute('data-table', parsed.table); }
				chip.textContent = match[0];
				fragment.appendChild(chip);
				last = match.index + match[0].length;
			}
			if (!found) { return; }
			if (last < value.length) { fragment.appendChild(document.createTextNode(value.substring(last))); }
			n.parentNode.replaceChild(fragment, n);
		});
		// repeated parts, from their markers
		blocks = [];
		var open = null;
		Array.prototype.forEach.call(page.querySelectorAll('article .dtChip'), function(chip) {
			var kind = chip.getAttribute('data-kind');
			if (kind === 'repeat') { open = chip; return; }
			if (kind !== 'end' || !open) { return; }
			var p1 = open.closest('p'), p2 = chip.closest('p'), r1 = open.closest('tr'), r2 = chip.closest('tr');
			var block = { table: open.getAttribute('data-table'), start: open, end: chip, from: paragraphs.indexOf(p1), to: paragraphs.indexOf(p2) };
			if (r1 && r2 && r1.parentNode === r2.parentNode) {
				for (var r = r1; r; r = r.nextElementSibling) { r.classList.add('dtBlockRow'); if (r === r2) { break; } }
			} else {
				for (var i = block.from; i <= block.to; i++) {
					paragraphs[i].classList.add('dtBlockPara');
					if (i === block.from) { paragraphs[i].classList.add('dtBlockFirst'); }
					if (i === block.to) { paragraphs[i].classList.add('dtBlockLast'); }
				}
			}
			blocks.push(block);
			open = null;
		});
		relabel();
		// fields of the related kinds of records, for the names shown on chips and the list of a repeated part
		var wanted = {};
		blocks.forEach(function(b) { if (b.table && !catalogues[b.table]) { wanted[b.table] = true; } });
		Object.keys(wanted).forEach(loadCatalogue);
	}
	function relabel() {
		Array.prototype.forEach.call(page.querySelectorAll('.dtChip'), function(chip) {
			var parsed = { kind: chip.getAttribute('data-kind'), spec: chip.getAttribute('data-spec'), table: chip.getAttribute('data-table') };
			var label = chipLabel(parsed);
			chip.setAttribute('data-label', label);
			chip.classList.toggle('dtChipUnknown', parsed.kind === 'field' && label === parsed.spec);
			chip.title = '{{' + (parsed.kind === 'repeat' ? 'repeat ' : (parsed.kind === 'end' ? '/repeat' : '')) + parsed.spec + '}}';
		});
	}
	function loadCatalogue(table, then) {
		if (catalogues[table]) { if (then) { then(); } return; }
		fetch(S.urls.fields + '/table/' + encodeURIComponent(table), { credentials: 'same-origin', headers: AJAX }).then(function(r) { return r.json(); }).then(function(data) {
			if (data && data.ok) { learn(data); relabel(); showFields(); }
			if (then) { then(); }
		}).catch(function() {});
	}

	function render(keepScroll) {
		var top = stage.scrollTop;
		state.place = null; state.chip = null;
		if (!keepScroll) { page.textContent = T.loading; }
		return fetch(S.urls.draft + '/t/' + Date.now(), { credentials: 'same-origin' }).then(function(r) { return r.arrayBuffer(); }).then(function(buffer) {
			var holder = document.createElement('div');
			return docx.renderAsync(buffer, holder, null, { renderAltChunks: false, inWrapper: true, breakPages: false, ignoreLastRenderedPageBreak: true, renderHeaders: true, renderFooters: true }).then(function() {
				page.innerHTML = '';
				while (holder.firstChild) { page.appendChild(holder.firstChild); }
				decorate();
				stage.scrollTop = top;
				refresh();
			});
		}).catch(function() { page.textContent = T.failed; });
	}

	/** Block the cursor stands in, null outside any */
	function blockAt(p) {
		var index = paragraphs.indexOf(p), row = p.closest('tr');
		for (var i = 0; i < blocks.length; i++) {
			if (row && row.classList.contains('dtBlockRow')) {
				var r1 = blocks[i].start.closest('tr'), r2 = blocks[i].end.closest('tr');
				if (r1 && r2) { for (var r = r1; r; r = r.nextElementSibling) { if (r === row) { return blocks[i]; } if (r === r2) { break; } } }
			} else if (index >= blocks[i].from && index <= blocks[i].to) { return blocks[i]; }
		}
		return null;
	}
	/** Part of the document a paragraph belongs to (body, header or footer) and its rank in that part */
	function whereIs(p) {
		if (!p) { return null; }
		var holder = p.closest('header, footer');
		if (holder) { return { part: holder.tagName.toLowerCase(), p: Array.prototype.indexOf.call(holder.querySelectorAll('p'), p) }; }
		var index = paragraphs.indexOf(p);
		return (index < 0) ? null : { part: 'body', p: index };
	}
	/** Where an offset of a paragraph stands for the server */
	function offsetOf(p, container, offset) {
		var range = document.createRange();
		range.selectNodeContents(p);
		range.setEnd(container, offset);
		var before = range.toString();
		return { count: strip(before).length, afterSpace: isSpace(before.charAt(before.length - 1)) };
	}
	function readSelection() {
		var selection = window.getSelection();
		state.place = null; state.problem = null;
		if (!selection.rangeCount) { return; }
		var range = selection.getRangeAt(0);
		var node = range.startContainer.nodeType === 1 ? range.startContainer : range.startContainer.parentNode;
		if (!node || !page.contains(node)) { return; }
		var p1 = node.closest('p'), endNode = range.endContainer.nodeType === 1 ? range.endContainer : range.endContainer.parentNode, p2 = endNode ? endNode.closest('p') : null;
		var where = whereIs(p1);
		if (!p1 || !where) { return; }
		if (p1 !== p2) { state.problem = T.severalParagraphs; return; }
		var from = offsetOf(p1, range.startContainer, range.startOffset), to = offsetOf(p1, range.endContainer, range.endOffset);
		var inBody = (where.part === 'body');
		state.place = { part: where.part, p: where.p, element: p1, start: from.count, end: to.count, afterSpace: from.afterSpace, check: strip(p1.textContent), collapsed: range.collapsed || from.count === to.count, block: inBody ? blockAt(p1) : null, row: inBody ? p1.closest('tr') : null, body: inBody };
	}

	function showFields() {
		var block = state.place ? state.place.block : ((state.chip && !state.chip.closest('header, footer')) ? blockAt(state.chip.closest('p')) : null);
		var table = block ? block.table : S.table, catalogue = catalogues[table];
		if (block && !catalogue) { loadCatalogue(table); catalogue = { groups: [] }; }
		$('dteFieldsTitle').textContent = text(block ? T.fieldsOfBlock : T.fieldsOf, tableLabels[table] || (catalogue.groups[0] ? catalogue.groups[0].label : table));
		var list = $('dteFieldList'), filter = $('dteSearch').value.toLowerCase().trim();
		list.innerHTML = '';
		catalogue.groups.forEach(function(group) {
			var fields = group.fields.filter(function(f) { return !filter || (f.label + ' ' + f.tag).toLowerCase().indexOf(filter) >= 0; });
			if (!fields.length) { return; }
			var title = document.createElement('div'); title.className = 'dteGroup'; title.textContent = group.label; list.appendChild(title);
			fields.forEach(function(f) {
				var item = document.createElement('div');
				item.className = 'dteField' + (state.field === f.tag ? ' dteOn' : '');
				item.textContent = f.label;
				var code = document.createElement('small'); code.textContent = f.tag; item.appendChild(code);
				item.setAttribute('draggable', 'true');
				item.addEventListener('dragstart', function(event) { state.dragged = f.tag; event.dataTransfer.setData('text/plain', f.label); event.dataTransfer.effectAllowed = 'copy'; });
				item.addEventListener('dragend', function() { state.dragged = null; });
				item.addEventListener('click', function() { state.field = f.tag; refresh(); });
				item.addEventListener('dblclick', function() { state.field = f.tag; insert(); });
				list.appendChild(item);
			});
		});
		// repeated parts are offered on the related kinds of records of the main one
		var select = $('dteRepeatTable');
		if (!select.options.length) {
			(S.catalogue.repeatable || []).forEach(function(r) { var o = document.createElement('option'); o.value = r.table; o.textContent = r.label.toLowerCase(); select.appendChild(o); });
		}
	}

	/** Options written after the table of a repeated part: { relation, type, sort, direction, where, children } */
	function blockOptions(spec) {
		var out = {}, re = /([A-Za-z_]+)\s*=\s*(?:"([^"]*)"|'([^']*)'|(\S+))/g, m;
		while ((m = re.exec(spec))) { out[m[1].toLowerCase()] = m[2] || m[3] || m[4] || ''; }
		return out;
	}
	function fillSelect(select, items, empty, value) {
		select.innerHTML = '';
		var first = document.createElement('option'); first.value = ''; first.textContent = empty; select.appendChild(first);
		var found = !value;
		items.forEach(function(item) { var o = document.createElement('option'); o.value = item.code; o.textContent = item.label; if (item.code === value) { found = true; } select.appendChild(o); });
		// a value written by hand in Word (several codes, a code this list does not have) is kept as it is
		if (!found) { var kept = document.createElement('option'); kept.value = value; kept.textContent = value; select.appendChild(kept); }
		select.value = value || '';
	}
	/** The options of the repeated part whose marker is selected, in the left column */
	function showOptions() {
		var panel = $('dteOptions'), chip = state.chip, kind = chip ? chip.getAttribute('data-kind') : '';
		var block = (kind === 'repeat' || kind === 'end') ? blocks.filter(function(b) { return b.start === chip || b.end === chip; })[0] : null;
		if (!block || !block.start || block.start.closest('header, footer')) { panel.style.display = 'none'; state.optionsOf = null; return; }
		if (state.optionsOf === block.start) { panel.style.display = 'block'; return; }	// keep what the user is typing
		state.optionsOf = block.start;
		var raw = (block.start.getAttribute('data-spec') || '').trim(), parsed = { spec: raw, table: raw.split(' ')[0] }, options = blockOptions(raw);
		var info = (S.catalogue.repeatable || []).filter(function(r) { return r.table === parsed.table; })[0] || { relations: [], types: [] };
		fillSelect($('dteOptRelation'), info.relations || [], T.all, options.relation || '');
		fillSelect($('dteOptType'), info.types || [], T.all, options.type || '');
		var fields = [];
		function sortable() {
			var catalogue = catalogues[parsed.table];
			fields = catalogue ? (catalogue.groups[0] ? catalogue.groups[0].fields.filter(function(f) { return f.tag.indexOf(parsed.table + '.') === 0; }).map(function(f) { return { code: f.tag, label: f.label }; }) : []) : [];
			fillSelect($('dteOptSort'), fields, T.asInDatabase, options.sort || '');
		}
		sortable();
		if (!catalogues[parsed.table]) { loadCatalogue(parsed.table, function() { if (state.optionsOf === block.start) { sortable(); } }); }
		$('dteOptDirection').value = ((options.direction || '').toLowerCase() === 'desc') ? 'desc' : '';
		$('dteOptWhere').value = options.where || '';
		$('dteOptChildren').checked = !!options.children && options.children !== '0';
		$('dteOptChildrenLabel').style.display = S.catalogue.hierarchical ? 'block' : 'none';
		panel.style.display = 'block';
	}
	/** Rewrites the opening marker of the part with the options chosen */
	function applyOptions() {
		var start = state.optionsOf;
		if (!start || state.busy) { return; }
		var spec = (start.getAttribute('data-spec') || '').trim().split(' ')[0];
		var where = $('dteOptWhere').value.trim();
		if (where && !/^[A-Za-z0-9_.]+:[^\s{}"']+$/.test(where)) { say(T.badWhere); return; }
		[['relation', $('dteOptRelation').value], ['type', $('dteOptType').value], ['sort', $('dteOptSort').value], ['direction', $('dteOptSort').value ? $('dteOptDirection').value : ''], ['where', where],
			['children', ($('dteOptChildren').checked && S.catalogue.hierarchical) ? '1' : '']].forEach(function(o) { if (o[1]) { spec += ' ' + o[0] + '=' + o[1]; } });
		var edit = removal(start);
		edit.text = '{{repeat ' + spec + '}}';
		state.optionsOf = null; state.chip = null;
		send([edit]);
	}

	function refresh() {
		showFields();
		showOptions();
		var place = state.place, insertButton = $('dteInsert'), removeButton = $('dteRemove'), status;
		insertButton.textContent = (place && !place.collapsed) ? T.replace : T.insert;
		insertButton.disabled = state.busy || !place || !state.field;
		// the buttons keep their place whatever is selected: nothing moves under the pointer
		var kind = state.chip ? state.chip.getAttribute('data-kind') : '';
		removeButton.textContent = (kind === 'repeat' || kind === 'end') ? T.removeBlock : T.remove;
		removeButton.disabled = state.busy || !state.chip;
		if (state.chip) {
			status = text(T.chip, state.chip.getAttribute('data-label'));
		} else {
			if (state.problem) { status = state.problem; }
			else if (!place) { status = T.noCaret; }
			else if (!place.collapsed) { status = T.selection; }
			else if (place.block) { status = text(T.inBlock, tableLabels[place.block.table] || place.block.table); }
			else if (!place.body) { status = T.inHeaderFooter; }
			else { status = T.inText; }
			if (place && !state.field) { status += ' ' + T.noField; }
		}
		$('dteStatus').textContent = status;
		$('dteRepeatRow').disabled = state.busy || !place || !place.body || !place.row || !!place.block || !$('dteRepeatTable').value;
		$('dteRepeatBlock').disabled = state.busy || !place || !place.body || !!place.block || !$('dteRepeatTable').value;
		var whyRow = !place ? T.noCaret : (place.block ? T.repeatInBlock : (!place.body ? T.inHeaderFooter : (!place.row ? T.repeatNeedsRow : '')));
		var whyBlock = !place ? T.noCaret : (place.block ? T.repeatInBlock : (!place.body ? T.inHeaderFooter : ''));
		$('dteRepeatRow').title = $('dteRepeatRow').disabled ? whyRow : '';
		$('dteRepeatBlock').title = $('dteRepeatBlock').disabled ? whyBlock : '';
		$('dteUndo').disabled = state.busy || !state.canUndo;
		$('dteChanges').textContent = state.changes ? text(T.changes, state.changes) : T.noChanges;
		$('dtePublish').disabled = !state.changes;
		$('dteDiscard').disabled = !state.changes;
		Array.prototype.forEach.call(page.querySelectorAll('.dtChipOn'), function(c) { c.classList.remove('dtChipOn'); });
		if (state.chip) { state.chip.classList.add('dtChipOn'); }
	}

	function post(url, fields) {
		var data = new FormData();
		data.append('csrfToken', state.token);
		Object.keys(fields || {}).forEach(function(k) { data.append(k, fields[k]); });
		state.busy = true; refresh();
		return fetch(url, { method: 'POST', body: data, credentials: 'same-origin', headers: AJAX }).then(function(r) { return r.json(); }).then(function(answer) {
			state.busy = false;
			if (answer.token) { state.token = answer.token; }
			return answer;
		}).catch(function() { state.busy = false; refresh(); return { ok: false }; });
	}
	function send(edits) {
		return post(S.urls.edit, { edits: JSON.stringify(edits) }).then(function(answer) {
			if (!answer.ok) { if (answer.message) { say(answer.message); } refresh(); return; }
			state.changes++; state.canUndo = true;
			return render(true);
		});
	}

	function insert() {
		var place = state.place;
		if (!place || !state.field || state.busy) { return; }
		send([{ kind: 'text', part: place.part, p: place.p, start: place.start, end: place.end, after_space: place.afterSpace, check: place.check, text: '{{' + state.field + '}}' }]);
	}
	/** Edit removing a chip from its paragraph */
	function removal(chip) {
		var p = chip.closest('p'), range = document.createRange();
		range.selectNodeContents(p); range.setEndBefore(chip);
		var before = range.toString(), start = strip(before).length;
		var where = whereIs(p);
		return { kind: 'text', part: where.part, p: where.p, start: start, end: start + strip(chip.textContent).length, after_space: isSpace(before.charAt(before.length - 1)), check: strip(p.textContent), text: '' };
	}
	function remove() {
		var chip = state.chip;
		if (!chip || state.busy) { return; }
		var kind = chip.getAttribute('data-kind'), edits = [removal(chip)];
		if (kind === 'repeat' || kind === 'end') {
			var block = blocks.filter(function(b) { return b.start === chip || b.end === chip; })[0];
			if (block) { edits = [removal(block.start), removal(block.end)]; }
		}
		send(edits);
	}
	function repeatRow() {
		var place = state.place, table = $('dteRepeatTable').value;
		if (!place || !place.row) { say(T.rowNeedsTable); return; }
		if (place.block) { say(T.notInBlock); return; }
		var inRow = paragraphs.filter(function(p) { return p.closest('tr') === place.row; });
		var first = inRow[0], last = inRow[inRow.length - 1];
		send([
			{ kind: 'text', p: paragraphs.indexOf(first), start: 0, end: 0, after_space: false, check: strip(first.textContent), text: '{{repeat ' + table + '}}' },
			{ kind: 'text', p: paragraphs.indexOf(last), start: strip(last.textContent).length, end: strip(last.textContent).length, after_space: true, check: strip(last.textContent), text: '{{/repeat}}' }
		]);
	}
	function repeatBlock() {
		var place = state.place, table = $('dteRepeatTable').value;
		if (!place) { return; }
		if (place.block) { say(T.notInBlock); return; }
		send([{ kind: 'block', p: place.p, check: place.check, spec: table }]);
	}

	// the document shows a cursor and a selection, and refuses everything that would change it
	['beforeinput', 'paste', 'cut', 'dragstart'].forEach(function(name) { page.addEventListener(name, function(event) { event.preventDefault(); }); });
	// a field dragged from the list is dropped where the pointer stands
	page.addEventListener('dragover', function(event) { if (state.dragged) { event.preventDefault(); event.dataTransfer.dropEffect = 'copy'; } });
	page.addEventListener('drop', function(event) {
		event.preventDefault();
		if (!state.dragged || state.busy) { return; }
		var range = document.caretRangeFromPoint ? document.caretRangeFromPoint(event.clientX, event.clientY) : null;
		if (!range && document.caretPositionFromPoint) {
			var position = document.caretPositionFromPoint(event.clientX, event.clientY);
			if (position) { range = document.createRange(); range.setStart(position.offsetNode, position.offset); }
		}
		if (!range) { return; }
		range.collapse(true);
		var selection = window.getSelection();
		selection.removeAllRanges(); selection.addRange(range);
		state.field = state.dragged; state.dragged = null; state.chip = null;
		readSelection();
		if (state.place) { insert(); } else { refresh(); }
	});
	page.addEventListener('keydown', function(event) {
		if (event.ctrlKey || event.metaKey || event.key.indexOf('Arrow') === 0 || ['Home', 'End', 'PageUp', 'PageDown', 'Shift', 'Tab'].indexOf(event.key) >= 0) { return; }
		event.preventDefault();
	});
	// The place is read when the user has just clicked or moved the cursor in the document, never from
	// the selection events of the browser: those also fire when the document loses or regains the focus.
	page.addEventListener('mouseup', function(event) {
		var chip = event.target.closest ? event.target.closest('.dtChip') : null;
		if (chip) {
			state.chip = chip; state.place = null; state.problem = null;
			refresh();
			return;
		}
		setTimeout(function() { state.chip = null; readSelection(); refresh(); }, 0);
	});
	page.addEventListener('keyup', function() { state.chip = null; readSelection(); refresh(); });
	$('dteSearch').addEventListener('input', showFields);
	Array.prototype.forEach.call(document.querySelectorAll('#dtEditor .dteBottom button, #dtEditor .dteTop button'), function(button) {
		button.addEventListener('mousedown', function(event) { event.preventDefault(); });	// the cursor stays in the document
	});
	$('dteInsert').addEventListener('click', insert);
	$('dteRemove').addEventListener('click', remove);
	$('dteRepeatRow').addEventListener('click', repeatRow);
	$('dteRepeatBlock').addEventListener('click', repeatBlock);
	$('dteOptApply').addEventListener('click', applyOptions);
	$('dteUndo').addEventListener('click', function() {
		post(S.urls.undo, {}).then(function(answer) { if (answer.ok) { state.changes = Math.max(0, state.changes - 1); state.canUndo = !!answer.can_undo; render(true); } else { refresh(); } });
	});
	$('dtePreview').addEventListener('click', function() {
		var record = $('dteRecord').value;
		if (!record) { say(T.chooseRecord); return; }
		window.open(S.urls.preview + '/record/' + encodeURIComponent(record), '_blank');
	});
	$('dteDiscardForm').addEventListener('submit', function(event) { if (!window.confirm(T.confirmDiscard)) { event.preventDefault(); } });
	$('dtePublishForm').addEventListener('submit', function() { var note = window.prompt(T.notePrompt, ''); $('dteNote').value = note || ''; });

	render(false);
})();
