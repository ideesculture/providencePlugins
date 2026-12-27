// Timeline of the state machine. Runs inside a closure opened by the plugin, which provides
// "settings" (URLs and texts) and "css". The room of the timeline is reserved at once, above the
// editing form; the position of the record is then fetched and drawn.
if (!window.jQuery || document.getElementById('smTimeline')) { return; }
var $ = window.jQuery;

if (!document.getElementById('smStyle')) {
	$('<style id="smStyle"></style>').text(css).appendTo('head');
}
function esc(text) { return $('<div></div>').text(text == null ? '' : String(text)).html(); }
function fill(text, value) { return String(text).replace('%1', value); }

var $box = $('<div id="smTimeline" class="smLoading"></div>');
function place() {
	var $form = $('#mainContent .sectionBox').first();
	if (!$form.length) { return false; }
	$form.before($box);
	return true;
}
if (!place()) { $(function() { if (place()) { load(); } }); } else { load(); }

// While the record waits for its recalculation the position is asked again, often at first (the
// queue is worked through right after the save), then at the pace of the periodic task.
var polls = 0;
function load() {
	$.getJSON(settings.position).done(function(data) {
		if (!data || !data.ok) { $box.remove(); return; }
		if (data.kind === 'manual') { $box.remove(); } else { draw(data); }
		history(data.history || [], polls > 0);
		if (data.locked) { lock(); }
		if (data.pending && polls < 60) {
			polls++;
			window.setTimeout(load, polls <= 10 ? 2000 : 10000);
		}
	}).fail(function() { if (!polls) { $box.remove(); } });
}

// The status history is a read-only container: CollectiveAccess shows it as a greyed form. It is shown
// here as a table instead; the form stays in the page, hidden, and is ignored when the record is saved.
function history(rows, refresh) {
	if (!settings.history_element) { return; }
	var $label = $('[id^="ca_attribute_"]').filter(function() { return this.id.slice(-settings.history_element.length - 1) === '_' + settings.history_element; }).first();
	var $bundle = $label.closest('span[id$="_bundle"]');
	if (!$bundle.length) { return; }
	if ($bundle.find('.smHistory').length) { if (!refresh) { return; } $bundle.find('.smHistory').remove(); }
	var t = settings.texts, html = '<div class="smHistory"><table><thead><tr><th>' + esc(t.h_date) + '</th><th>' + esc(t.h_from) + '</th><th>' + esc(t.h_to) + '</th><th>' + esc(t.h_reason) + '</th><th>' + esc(t.h_origin) + '</th></tr></thead><tbody>';
	if (!rows.length) { html += '<tr><td colspan="5" class="smHistoryEmpty">' + esc(t.h_empty) + '</td></tr>'; }
	for (var i = 0; i < rows.length; i++) {
		html += '<tr><td class="smHistoryDate">' + esc(rows[i].date) + '</td><td>' + esc(rows[i].from) + '</td><td><b>' + esc(rows[i].to) + '</b></td><td>' + esc(rows[i].reason) + '</td><td>' + esc(rows[i].origin) + '</td></tr>';
	}
	html += '</tbody></table></div>';
	// the greyed form lives beside the label, inside the label block or after it, according to the theme
	$bundle.children().not('.bundleLabel').hide();
	$label.siblings().not('script').hide();
	$bundle.find('.bundleLabel').first().after(html);
}

// A state that closes the form: nothing can be typed or saved until the record leaves it (by a
// button of the timeline, which stays usable). This is a guard of the screen, not of the server.
function lock() {
	var $form = $('#mainContent .sectionBox form').first();
	if (!$form.length || $form.hasClass('smLocked')) { return; }
	$form.addClass('smLocked').attr('inert', '');
	$('#mainContent .control-box').hide();
	$box.append('<div class="smLockNote">' + esc(settings.texts.locked) + '</div>');
}

function draw(data) {
	var html = '', stopped = !!data.exit, at = data.at, reached = false, i, state, cls;
	$box.removeClass('smLoading').toggleClass('smStopped', stopped).toggleClass('smSet', data.layout === 'set');

	html += '<div class="smHead"><b>' + esc(data.label) + '</b>';
	if (stopped) { html += '<span class="smTag">' + esc(data.exit.label) + '</span>'; }
	for (i = 0; i < data.mentions.length; i++) { html += '<span class="smTag smSoft">' + esc(data.mentions[i]) + '</span>'; }
	if (data.pending) { html += '<span class="smTag smPending">' + esc(settings.texts.pending) + '</span>'; }
	if (data.detail) { html += '<span>' + esc(data.detail) + '</span>'; }
	html += '</div><a class="smHelp" title="' + esc(settings.texts.schema) + '">?</a>';

	html += '<div class="smSteps">';
	for (i = 0; i < data.states.length; i++) {
		state = data.states[i];
		if (data.layout === 'set') {
			cls = (state.code === data.current) ? 'smCurrent' : 'smTodo';
		} else if (state.code === at) {
			cls = 'smCurrent'; reached = true;
		} else {
			cls = (reached || at === null || at === '') ? 'smTodo' : 'smDone';
		}
		var asks = !!(state.how || state.action);
		html += '<div class="smStep ' + cls + (asks ? ' smAsk' : '') + '" data-state="' + esc(state.code) + '" style="background:#' + esc(state.color) + '" title="' + esc(asks ? settings.texts.how_title : state.label) + '"' + (asks ? ' role="button" tabindex="0"' : '') + '><span>' + esc(state.label);
		if (cls === 'smCurrent' && !stopped && data.next) { html += counter(data.next.tests); }
		html += '</span></div>';
	}
	html += '</div>';

	html += '<div class="smFoot">';
	if (!stopped && data.next) {
		html += '<span>' + esc(fill(settings.texts.waiting, data.next.to_label)) + '</span>';
		for (i = 0; i < data.next.tests.length; i++) {
			var test = data.next.tests[i];
			var names = (!test.ok && test.missing && test.missing.length) ? test.missing.join(', ') + (test.missing_more ? ' ' + fill(settings.texts.more, test.missing_more) : '') : '';
			html += '<span class="smCheck ' + (test.ok ? 'smOk' : (test.advisory ? 'smAdvice' : 'smKo')) + '"' + (test.advisory && !test.ok ? ' title="' + esc(settings.texts.advisory) + '"' : '') + '><i>' + (test.ok ? '✓' : (test.advisory ? '!' : '✗')) + '</i>' + esc(test.label)
				+ (test.total !== null ? ' ' + test.count + ' / ' + test.total : '')
				+ (names ? ' <a href="#" class="smNames" data-names="' + esc(names) + '">' + esc(settings.texts.which) + '</a>' : '')
				+ ((!test.ok && test.where && test.where.length) ? ' <em class="smWhere">' + esc(fill(settings.texts.where, test.where.join(', '))) + '</em>' : '') + '</span>';
		}
	}
	if (data.buttons.length) {
		html += '<span class="smButtons">';
		for (i = 0; i < data.buttons.length; i++) {
			var b = data.buttons[i];
			html += '<form method="post" action="' + esc(settings.decide) + '" data-label="' + esc(b.label) + '">'
				+ '<input type="hidden" name="csrfToken" value="' + esc(data.token) + '"/>'
				+ '<input type="hidden" name="table" value="' + esc(data.table) + '"/><input type="hidden" name="id" value="' + esc(data.id) + '"/>'
				+ '<input type="hidden" name="transition" value="' + esc(b.code) + '"/>'
				+ '<button type="submit" class="smButton' + (b.style === 'danger' ? ' smDanger' : '') + '"' + (b.enabled ? '' : ' disabled title="' + esc(fill(settings.texts.missing, b.missing.join(', '))) + '"') + '>' + esc(b.label) + '</button></form>';
		}
		html += '</span>';
		// a button that cannot be used yet says why in plain sight: a tooltip on a disabled button is easy to miss
		for (i = 0; i < data.buttons.length; i++) {
			if (!data.buttons[i].enabled && data.buttons[i].missing && data.buttons[i].missing.length) {
				html += '<div class="smWhy">' + esc(data.buttons[i].label) + ' — ' + esc(fill(settings.texts.missing, data.buttons[i].missing.join(', '))) + '</div>';
			}
		}
	}
	html += '</div>';
	$box.html(html);
	// narrow screens: the steps scroll sideways (stateMachine.css), the current one is brought into view
	var strip = $box.find('.smSteps')[0], cur = $box.find('.smStep.smCurrent')[0];
	if (strip && cur && strip.scrollWidth > strip.clientWidth) { strip.scrollLeft = Math.max(0, cur.offsetLeft - (strip.clientWidth - cur.offsetWidth) / 2); }

	$box.find('.smButtons form').on('submit', function() {
		return window.confirm(fill(settings.texts.confirm, $(this).attr('data-label')));
	});
	$box.find('.smHelp').on('click', function() { schema(data); return false; });
	// a state that is not chosen but deduced says, on a click, how a record gets there and offers the way
	$box.find('.smStep.smAsk').on('click keydown', function(e) {
		if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') { return; }
		var code = $(this).attr('data-state'), state = null;
		for (var k = 0; k < data.states.length; k++) { if (data.states[k].code === code) { state = data.states[k]; } }
		if (state) { how(data, state); }
		return false;
	});
	// the objects a count is waiting for, shown under the timeline on request
	$box.find('.smNames').on('click', function() {
		var $list = $box.find('.smNamesList');
		if (!$list.length) { $list = $('<div class="smNamesList"></div>').appendTo($box); }
		var text = $(this).attr('data-names');
		if ($list.is(':visible') && $list.text() === text) { $list.hide(); } else { $list.text(text).show(); }
		return false;
	});
}

// Panel under the states: how a record reaches the state that was clicked, and what to do for it
function how(data, state) {
	var $old = $box.find('.smHow');
	if ($old.length && $old.attr('data-state') === state.code) { $old.remove(); return; }
	$old.remove();
	var t = settings.texts, a = state.action;
	var $panel = $('<div class="smHow"></div>').attr('data-state', state.code).css('border-left-color', '#' + state.color);
	$panel.append($('<b></b>').text(state.label));
	if (state.how) { $panel.append($('<p></p>').text(state.how)); }
	if (a && a.kind === 'bundle') {
		$panel.append($('<a class="smButton"></a>').attr('href', a.url).text(a.label));
	} else if (a && a.kind === 'link') {
		var $line = $('<div class="smHowLine"></div>').appendTo($panel);
		var $input = $('<input type="text" class="smHowSearch"/>').attr({ placeholder: t.search, 'aria-label': a.label });
		$line.append($('<label></label>').text(a.label + ' '), $input);
		if (a['new']) { $line.append($('<span class="smHowOr"></span>').text(t.or), $('<a></a>').attr('href', a['new']).text(a.new_label || '')); }
		var $status = $('<div class="smHowStatus" role="status"></div>').appendTo($panel);
		if ($.fn.autocomplete) {
			$input.autocomplete({
				minLength: 2, delay: 400, html: false,
				source: function(request, respond) {
					$.getJSON(a.lookup, { term: request.term, types: a.types, noInline: 1, quiet: 1 }).done(function(rows) {
						respond($.map(rows || [], function(row) { return (row && parseInt(row.id, 10) > 0) ? { label: $('<div></div>').html(row.label).text(), value: $('<div></div>').html(row.label).text(), id: row.id } : null; }));
					}).fail(function() { respond([]); });
				},
				select: function(e, ui) {
					$input.prop('disabled', true); $status.text(t.linking);
					$.ajax({ url: settings.link, method: 'POST', dataType: 'json', data: { csrfToken: data.token, table: data.table, id: data.id, state: state.code, related_id: ui.item.id } })
						.done(function(resp) {
							if (resp && resp.ok) { window.location.reload(); return; }
							$input.prop('disabled', false); $status.text((resp && resp.errors) ? resp.errors.join(' ; ') : t.failed);
						}).fail(function() { $input.prop('disabled', false); $status.text(t.failed); });
				}
			});
		}
	}
	$box.append($panel);
	$panel.find('input').first().trigger('focus');
}

// A counter inside the current step when its next transition counts objects (32 / 40)
function counter(tests) {
	for (var i = 0; i < tests.length; i++) {
		if (tests[i].total !== null && !tests[i].ok && !tests[i].advisory) { return ' · ' + tests[i].count + ' / ' + tests[i].total; }
	}
	return '';
}

// The complete diagram, in a modal window, with the position of the record marked on it
function schema(data) {
	var $overlay = $('<div id="smOverlay"><div class="smPanel"><button type="button" class="smClose" title="' + esc(settings.texts.close) + '">×</button>'
		+ '<h3>' + esc(data.label) + '</h3><p>' + esc(settings.texts.legend) + '</p><div class="smDrawing"></div></div></div>').appendTo('body');
	function close() { $overlay.remove(); $(document).off('keydown.smOverlay'); }
	$overlay.on('click', function(e) { if (e.target === this) { close(); } });
	$overlay.find('.smClose').on('click', close);
	$(document).on('keydown.smOverlay', function(e) { if (e.key === 'Escape') { close(); } });

	$.get(settings.schema + '/machine/' + encodeURIComponent(data.machine), null, null, 'text').done(function(svg) {
		var $drawing = $overlay.find('.smDrawing').html(svg);
		var $svg = $drawing.find('svg').addClass('smSituated');
		$svg.find('.sm-node').each(function() {
			var code = this.getAttribute('data-state');
			if (data.visited.indexOf(code) !== -1) { this.classList.add('smVisited'); }
			if (code === data.current) { this.classList.add('smHere'); this.classList.add('smVisited'); }
		});
	});
}
