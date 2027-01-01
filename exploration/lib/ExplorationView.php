<?php
/**
 * exploration: the map of the rooms, shared by the page of the menu, the dashboard widget and the record of a
 * storage location. The map library is the one the fork delivers with its mapping plugin (assets/idcmap).
 */
class ExplorationView {
	# -------------------------------------------------------
	/**
	 * @param array $options id (unique on the page), height (CSS), focus (location id opened first), compact (bool:
	 *        no list of rooms, for a widget)
	 */
	public static function map($o_request, Exploration $o_engine, array $settings, array $options=[]) : string {
		$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
		$base = $o_request->getBaseUrlPath();
		$layers = $o_engine->layers($base);
		if (!sizeof($layers)) { return "<p class='exMessage'>".$e(IdC::_t('The map needs the MapLibreIDC mapping plugin (mapping_plugin in app.conf).'))."</p>"; }
		$rooms = $o_engine->mapData($layers);
		$id = preg_replace('![^A-Za-z0-9_]+!', '_', (string)($options['id'] ?? 'exMap'));
		$compact = !empty($options['compact']);
		$data = [
			'id' => $id, 'dir' => rtrim($base, '/').'/assets/idcmap/', 'layers' => $layers, 'rooms' => $rooms,
			'focus' => (int)($options['focus'] ?? 0), 'compact' => $compact,
			'roomUrl' => caNavUrl($o_request, 'exploration', 'Exploration', 'Room'),
			'pageUrl' => caNavUrl($o_request, 'exploration', 'Exploration', 'Index'),
			'colors' => ['ok' => '#2e7d32', 'warning' => '#b26a00', 'alert' => '#b3261e', 'none' => '#7a7a7a'],
			'strings' => [
				'objects' => IdC::_t('object(s)'), 'watched' => IdC::_t('to watch'), 'occupation' => IdC::_t('Occupation'), 'no_rate' => IdC::_t('no occupation rate'),
				'open_list' => IdC::_t('Open the list in the search'), 'inner' => IdC::_t('Open the inner plan'), 'record' => IdC::_t('Record of the location'),
				'to_watch' => IdC::_t('Objects to watch'), 'none_watch' => IdC::_t('No object to watch.'), 'thumbs' => IdC::_t('Objects'), 'no_object' => IdC::_t('No object in this room.'),
				'more' => IdC::_t('and %1 more'), 'without_image' => IdC::_t('%1 object(s) without image'), 'loading' => IdC::_t('Loading…'), 'error' => IdC::_t('The room could not be read.'),
				'background' => IdC::_t('Map'), 'no_webgl' => IdC::_t('This browser cannot draw the map.'), 'pick' => IdC::_t('Click a room on the plan, or choose it in the list.'),
				'full_page' => IdC::_t('Open the visual exploration')
			]
		];
		$unlocated = $o_engine->unlocated($layers);
		$mode_text = ($settings['mode'] === 'contour') ? IdC::_t('Objects counted: those whose georeference falls inside the outline of the room, on the same plan.') : IdC::_t('Objects counted: those kept in the room and in the locations under it.');
		$unlocated_text = ($settings['mode'] === 'contour') ? IdC::_t('%1 object(s) without georeference', number_format($unlocated, 0, ',', ' ')) : IdC::_t('%1 object(s) without location', number_format($unlocated, 0, ',', ' '));

		$html = self::style();
		$html .= "<div class='exWrap".($compact ? " exCompact" : "")."' id='{$id}_wrap'>";
		if (!sizeof($rooms)) {
			$html .= "<p class='exMessage'>".$e(IdC::_t('No room yet: a room is a storage location whose georeference is an outline. Draw the outline in the record of the location.'))."</p>";
		}
		$html .= "<div class='exMain'><div class='exMap' id='{$id}' style='height:".$e($options['height'] ?? $settings['height']).";' role='application' aria-label='".$e(IdC::_t('Plan of the rooms'))."'></div>";
		$html .= "<div class='exLegend'><span><i style='background:#2e7d32'></i>".$e(IdC::_t('room available'))."</span><span><i style='background:#b26a00'></i>".$e(IdC::_t('filling up'))."</span><span><i style='background:#b3261e'></i>".$e(IdC::_t('saturated'))."</span><span><i style='background:#7a7a7a'></i>".$e(IdC::_t('no occupation rate'))."</span></div>";
		$html .= "<p class='exNote'>".$e($mode_text)." <b>".$e($unlocated_text).".</b></p></div>";
		$html .= "<div class='exSide'>";
		if (!$compact) { $html .= "<div class='exRooms' id='{$id}_rooms'></div>"; }
		$html .= "<div class='exPanel' id='{$id}_panel' aria-live='polite'><p class='exHint'>".$e($data['strings']['pick'])."</p></div>";
		if ($compact) { $html .= "<p><a class='exButton' href='".$e($data['pageUrl'])."'>".$e($data['strings']['full_page'])."</a></p>"; }
		$html .= "</div></div>";
		$html .= "<script>(function(){ var D = ".json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP).";\n".self::script()."\n})();</script>";
		return $html;
	}
	# -------------------------------------------------------
	private static function style() : string {
		static $done = false;
		if ($done) { return ''; }
		$done = true;
		return "<style>
			.exWrap { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-start; }
			.exWrap.exCompact { display: block; }
			.exMain { flex: 1 1 520px; min-width: 0; }
			.exSide { flex: 0 1 340px; min-width: 260px; }
			.exCompact .exSide { margin-top: 8px; }
			.exMap { width: 100%; border: 1px solid #bbb; background: #f2f2f2; }
			.exLegend { margin: 6px 0; font-size: 12px; color: #333; }
			.exLegend span { display: inline-block; margin-right: 14px; }
			.exLegend i { display: inline-block; width: 12px; height: 12px; margin-right: 5px; border: 1px solid #555; vertical-align: -2px; }
			.exNote { font-size: 12px; color: #444; margin: 4px 0; }
			.exMessage { padding: 8px 10px; margin: 0 0 10px; border: 1px solid #ccc; border-left: 4px solid #a15c00; background: #fff6e0; flex: 1 1 100%; }
			.exRooms { max-height: 240px; overflow-y: auto; overflow-x: hidden; border: 1px solid #ddd; padding: 6px 8px; margin-bottom: 12px; }
			.exRooms h4 { margin: 6px 0 2px; font-size: 12px; color: #555; }
			.exRooms button { display: block; width: 100%; box-sizing: border-box; text-align: left; white-space: normal; padding: 3px 4px; border: 0; background: none; font-size: 13px; color: #14545d; cursor: pointer; }
			.exRooms button:hover, .exRooms button:focus, .exRooms button.on { background: #e3f1f3; }
			.exRooms button small { color: #333; }
			.exPanel h3 { margin: 0 0 4px; font-size: 16px; }
			.exPanel h4 { margin: 12px 0 4px; font-size: 13px; }
			.exPanel p { margin: 4px 0; font-size: 13px; }
			.exHint { color: #555; }
			.exTag { display: inline-block; padding: 0 6px; border-radius: 3px; font-size: 12px; font-weight: 600; color: #fff; }
			.exThumbs { display: flex; flex-wrap: wrap; gap: 4px; }
			.exThumbs a { display: block; width: 62px; height: 62px; border: 1px solid #ccc; background: #fafafa; overflow: hidden; }
			.exThumbs img { width: 100%; height: 100%; object-fit: cover; display: block; }
			.exWatch { margin: 0; padding-left: 18px; font-size: 13px; }
			.exWatch small { color: #444; }
			a.exButton, a.exButton:link, a.exButton:visited, button.exButton { display: inline-block; margin: 8px 6px 0 0; padding: 6px 12px; border: 0; border-radius: 3px; background: #1b6f7a; color: #fff; font-size: 13px; cursor: pointer; text-decoration: none; }
			a.exButton:hover, a.exButton:focus, button.exButton:hover, button.exButton:focus { background: #14545d; color: #fff; }
			.exLabel { padding: 1px 5px; border-radius: 3px; background: rgba(255,255,255,.92); border: 1px solid #555; font: 600 11px/1.25 sans-serif; color: #111; white-space: normal; cursor: pointer; text-align: center; box-sizing: border-box; }
			.exLabel small { display: block; font-weight: 400; }
			.exPlans { background: #fff; border-radius: 4px; box-shadow: 0 0 0 2px rgba(0,0,0,.1); }
			.exPlans button { display: block; width: 100%; padding: 4px 8px; border: 0; border-bottom: 1px solid #ddd; background: #fff; font-size: 12px; cursor: pointer; }
			.exPlans button:last-child { border-bottom: 0; }
			.exPlans button.on { background: #1b6f7a; color: #fff; }
		</style>";
	}
	# -------------------------------------------------------
	private static function script() : string {
		return <<<'JS'
	var S = D.strings, holder = document.getElementById(D.id), panel = document.getElementById(D.id + '_panel'), list = document.getElementById(D.id + '_rooms');
	if (!holder) { return; }
	function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text !== undefined && text !== null) { n.textContent = text; } return n; }
	function color(room) { return D.colors[room.level || 'none']; }
	function percent(p) { return String(p).replace('.', ',') + ' %'; }
	function planCodes() { return Object.keys(D.layers).filter(function(c) { return D.layers[c].type === 'image'; }); }
	function boot(fn) {
		if (window.IdcMap) { window.IdcMap.load(D.dir).then(fn); return; }
		var css = document.createElement('link'); css.rel = 'stylesheet'; css.href = D.dir + 'maplibre-gl.css'; document.head.appendChild(css);
		var s = document.createElement('script'); s.src = D.dir + 'idcmap.js';
		s.onload = function() { window.IdcMap.load(D.dir).then(fn); };
		document.head.appendChild(s);
	}
	boot(function(lib) {
		var tiles = null; Object.keys(D.layers).forEach(function(c) { if (D.layers[c].type === 'tiles') { tiles = D.layers[c]; } });
		var style = { version: 8, sources: {}, layers: [{ id: 'ex-bg', type: 'background', paint: { 'background-color': '#f2f2f2' } }] };
		if (tiles) {
			style.sources['ex-tiles'] = { type: 'raster', tiles: [tiles.url.replace('{s}', 'a').replace('{r}', '')], tileSize: 256, maxzoom: 19, attribution: tiles.attribution || '' };
			style.layers.push({ id: 'ex-tiles', type: 'raster', source: 'ex-tiles' });
		}
		var map;
		try { map = new lib.Map({ container: holder, style: style, center: [0, 20], zoom: 1, maxZoom: 24, attributionControl: false, pitchWithRotate: false, maxPitch: 0 }); }
		catch (e) { holder.textContent = S.no_webgl; return; }
		if (tiles && tiles.attribution) { map.addControl(new lib.AttributionControl({ compact: true })); }
		map.addControl(new lib.NavigationControl({ showCompass: false }), 'top-left');

		var current = null, selected = 0, markers = [], buttons = {};
		function bounds(points) { var b = new lib.LngLatBounds(); points.forEach(function(p) { b.extend(p); }); return b; }
		function bearing(layer) {
			var tl = layer.corners[0], tr = layer.corners[1], k = Math.cos(((tl[1] + tr[1]) / 2) * Math.PI / 180);
			return -Math.atan2(tr[1] - tl[1], (tr[0] - tl[0]) * k) * 180 / Math.PI;
		}
		function points(room) { var all = []; room.rings.forEach(function(r) { all = all.concat(r); }); return all; }
		function centre(room) { var r = room.rings[0], x = 0, y = 0; r.forEach(function(p) { x += p[0]; y += p[1]; }); return [x / r.length, y / r.length]; }
		function roomsOf(code) { return D.rooms.filter(function(r) { return (r.plan || null) === (code || null); }); }

		// a label is never wider than its room on the screen, so that two neighbours do not cover each other
		function fitLabels() {
			markers.forEach(function(m) {
				var min = Infinity, max = -Infinity;
				points(m.exRoom).forEach(function(p) { var x = map.project(p).x; min = Math.min(min, x); max = Math.max(max, x); });
				m.getElement().style.maxWidth = Math.max(64, Math.round(max - min) - 8) + 'px';
			});
		}
		function show(code, fit) {
			current = code || null;
			planCodes().forEach(function(c) { map.setLayoutProperty('ex-plan-' + c, 'visibility', (c === current) ? 'visible' : 'none'); });
			if (map.getLayer('ex-tiles')) { map.setPaintProperty('ex-tiles', 'raster-opacity', current ? 0.3 : 1); }
			var filter = ['==', ['get', 'plan'], current || ''];
			map.setFilter('ex-rooms-fill', filter); map.setFilter('ex-rooms-line', filter);
			markers.forEach(function(m) { m.remove(); }); markers = [];
			roomsOf(current).forEach(function(room) {
				var b = el('div', 'exLabel', room.name);
				b.appendChild(el('small', null, (room.percent !== null ? percent(room.percent) + ' · ' : '') + room.count + ' ' + S.objects));
				b.addEventListener('click', function(e) { e.stopPropagation(); select(room.id); });
				var m = new lib.Marker({ element: b }).setLngLat(centre(room)).addTo(map); m.exRoom = room; markers.push(m);
			});
			Object.keys(buttons).forEach(function(k) { buttons[k].classList.toggle('on', k === (current || '')); });
			fitLabels();
			if (fit) {
				var here = roomsOf(current), all = [];
				here.forEach(function(r) { all = all.concat(points(r)); });
				if (current) { map.fitBounds(bounds(D.layers[current].corners), { bearing: bearing(D.layers[current]), padding: 20, animate: false }); }
				else if (all.length) { map.setBearing(0); map.fitBounds(bounds(all), { padding: 60, maxZoom: 19, animate: false }); }
			}
		}
		function select(id) {
			var room = null; D.rooms.forEach(function(r) { if (r.id === id) { room = r; } });
			if (!room) { return; }
			if ((room.plan || null) !== current) { show(room.plan, false); }
			selected = id;
			map.setFilter('ex-rooms-selected', ['==', ['get', 'id'], id]);
			map.fitBounds(bounds(points(room)), { padding: Math.round(Math.min(holder.clientWidth, holder.clientHeight) / 4), maxZoom: 22, bearing: map.getBearing(), duration: 500 });
			if (list) { Array.prototype.forEach.call(list.querySelectorAll('button'), function(b) { b.classList.toggle('on', b.getAttribute('data-id') === String(id)); }); }
			detail(room);
		}
		function detail(room) {
			panel.textContent = '';
			panel.appendChild(el('h3', null, room.name));
			var line = el('p');
			if (room.percent !== null) {
				var tag = el('span', 'exTag', percent(room.percent)); tag.style.background = color(room); line.appendChild(tag);
				line.appendChild(document.createTextNode(' ' + S.occupation + ' : ' + room.occupation));
			} else { line.textContent = S.no_rate; line.className = 'exHint'; }
			panel.appendChild(line);
			panel.appendChild(el('p', null, room.count + ' ' + S.objects + (room.watched ? ' · ' + room.watched + ' ' + S.watched : '')));
			var wait = el('p', 'exHint', S.loading); panel.appendChild(wait);
			fetch(D.roomUrl + '/id/' + room.id, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
				.then(function(r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
				.then(function(d) {
					if (selected !== room.id) { return; }
					wait.remove();
					panel.appendChild(el('h4', null, S.to_watch));
					if (!d.watched.length) { panel.appendChild(el('p', 'exHint', S.none_watch)); }
					else {
						var ul = el('ul', 'exWatch');
						d.watched.forEach(function(o) { var li = el('li'), a = el('a', null, o.label); a.href = o.url; li.appendChild(a); li.appendChild(el('small', null, ' — ' + o.reasons.join(', '))); ul.appendChild(li); });
						panel.appendChild(ul);
						if (d.watched_more > 0) { panel.appendChild(el('p', 'exHint', S.more.replace('%1', d.watched_more))); }
					}
					panel.appendChild(el('h4', null, S.thumbs));
					if (!d.count) { panel.appendChild(el('p', 'exHint', S.no_object)); }
					if (d.thumbs.length) {
						var box = el('div', 'exThumbs');
						d.thumbs.forEach(function(o) { var a = el('a'); a.href = o.url; a.title = o.label; var i = el('img'); i.src = o.src; i.alt = o.label; i.loading = 'lazy'; a.appendChild(i); box.appendChild(a); });
						panel.appendChild(box);
					}
					if (d.without_image > 0) { panel.appendChild(el('p', 'exHint', S.without_image.replace('%1', d.without_image))); }
					var actions = el('p');
					if (d.count) { var l = el('a', 'exButton', S.open_list); l.href = d.list_url; actions.appendChild(l); }
					if (room.inner) { var p = el('button', 'exButton', S.inner + ' (' + D.layers[room.inner].alias + ')'); p.type = 'button'; p.addEventListener('click', function() { show(room.inner, true); }); actions.appendChild(p); }
					var rec = el('a', 'exButton', S.record); rec.href = d.record_url; actions.appendChild(rec);
					panel.appendChild(actions);
				})
				.catch(function() { wait.textContent = S.error; });
		}

		map.on('zoom', fitLabels); map.on('moveend', fitLabels);
		map.on('load', function() {
			planCodes().forEach(function(c) {
				map.addSource('ex-plan-' + c, { type: 'image', url: D.layers[c].url, coordinates: D.layers[c].corners });
				map.addLayer({ id: 'ex-plan-' + c, type: 'raster', source: 'ex-plan-' + c, layout: { visibility: 'none' }, paint: { 'raster-fade-duration': 0 } });
			});
			var features = [];
			D.rooms.forEach(function(room) {
				room.rings.forEach(function(ring) {
					features.push({ type: 'Feature', properties: { id: room.id, plan: room.plan || '', color: color(room) }, geometry: { type: 'Polygon', coordinates: [ring.concat([ring[0]])] } });
				});
			});
			map.addSource('ex-rooms', { type: 'geojson', data: { type: 'FeatureCollection', features: features } });
			map.addLayer({ id: 'ex-rooms-fill', type: 'fill', source: 'ex-rooms', paint: { 'fill-color': ['get', 'color'], 'fill-opacity': 0.45 } });
			map.addLayer({ id: 'ex-rooms-line', type: 'line', source: 'ex-rooms', paint: { 'line-color': ['get', 'color'], 'line-width': 2 } });
			map.addLayer({ id: 'ex-rooms-selected', type: 'line', source: 'ex-rooms', filter: ['==', ['get', 'id'], -1], paint: { 'line-color': '#111', 'line-width': 4 } });
			map.on('click', 'ex-rooms-fill', function(e) { if (e.features && e.features.length) { select(e.features[0].properties.id); } });
			map.on('mouseenter', 'ex-rooms-fill', function() { map.getCanvas().style.cursor = 'pointer'; });
			map.on('mouseleave', 'ex-rooms-fill', function() { map.getCanvas().style.cursor = ''; });

			// plan switcher: only the plans that carry rooms, and the background when rooms are drawn on it
			var used = planCodes().filter(function(c) { return roomsOf(c).length; });
			var onBackground = roomsOf(null).length > 0;
			if (used.length + (onBackground ? 1 : 0) > 1) {
				var box = el('div', 'maplibregl-ctrl exPlans');
				var add = function(code, text, title) {
					var b = el('button', null, text); b.type = 'button'; b.title = title;
					b.addEventListener('click', function() { show(code, true); }); box.appendChild(b); buttons[code || ''] = b;
				};
				if (onBackground) { add(null, tiles ? tiles.alias : S.background, tiles ? tiles.label : S.background); }
				used.forEach(function(c) { add(c, D.layers[c].alias, D.layers[c].label); });
				map.addControl({ onAdd: function() { return box; }, onRemove: function() { box.remove(); } }, 'top-right');
			}
			// list of the rooms, plan by plan: the same choice as a click on the plan, for the keyboard
			if (list) {
				(onBackground ? [null] : []).concat(used).forEach(function(code) {
					list.appendChild(el('h4', null, code ? D.layers[code].label : (tiles ? tiles.label : S.background)));
					roomsOf(code).forEach(function(room) {
						var b = el('button', null, room.name + ' '); b.type = 'button'; b.setAttribute('data-id', room.id);
						b.appendChild(el('small', null, (room.percent !== null ? percent(room.percent) + ' · ' : '') + room.count + ' ' + S.objects));
						b.addEventListener('click', function() { select(room.id); }); list.appendChild(b);
					});
				});
			}
			var first = null; D.rooms.forEach(function(r) { if (r.id === D.focus) { first = r; } });
			// first view: the plan that carries the most rooms
			var start = used.slice().sort(function(a, b) { return roomsOf(b).length - roomsOf(a).length; })[0] || null;
			show(first ? first.plan : start, true);
			if (first) { select(first.id); }
		});
	});
JS;
	}
	# -------------------------------------------------------
}
