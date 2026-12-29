<?php
/** Display fragments of the occupation plugin */
class OccupationView {
	# -------------------------------------------------------
	public static function e($text) : string { return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'); }
	# -------------------------------------------------------
	public static function style() : string {
		return "<style>
			.ocPage { padding: 6px 4px 60px 4px; font-size: 13px; line-height: 1.45; }
			.ocPage h1 { font-size: 20px; margin: 4px 0 8px 0; }
			.ocPage h2 { font-size: 15px; margin: 20px 0 8px 0; }
			.ocMuted { color: #555; }
			.ocTree, .ocTree ul { list-style: none; margin: 0; padding: 0; }
			.ocTree ul { margin-left: 18px; border-left: 1px solid #ddd; }
			.ocTree details > summary { cursor: pointer; list-style-position: outside; }
			.ocRow { display: flex; flex-wrap: wrap; gap: 4px 14px; align-items: center; padding: 6px 8px; border-bottom: 1px solid #eee; }
			.ocLeaf { margin-left: 16px; }
			.ocName { flex: 1 1 0; min-width: 0; overflow-wrap: anywhere; font-weight: 600; }
			.ocName a { color: #14545d; }
			.ocGauge { flex: 0 0 140px; height: 12px; border: 1px solid #777; border-radius: 3px; background: #fff; overflow: hidden; }
			.ocGauge span { display: block; height: 100%; }
			.ocNoGauge { visibility: hidden; }
			.ocFill-ok { background: #2e7d32; } .ocFill-warning { background: #b26a00; } .ocFill-alert { background: #b3261e; }
			.ocText { flex: 0 0 52%; min-width: 0; }
			.ocTag { display: inline-block; padding: 0 6px; border-radius: 3px; font-size: 11px; font-weight: 600; color: #fff; }
			.ocTag-ok { background: #2e7d32; } .ocTag-warning { background: #8a5200; } .ocTag-alert { background: #b3261e; }
			.ocPercent { font-weight: 700; }
			.ocButton { display: inline-block; padding: 7px 14px; border: 0; border-radius: 3px; background: #1b6f7a; color: #fff; font-size: 13px; cursor: pointer; text-decoration: none; }
			/* the theme colours every link: a button written as a link keeps its white text */
			a.ocButton, a.ocButton:link, a.ocButton:visited, a.ocButton:hover, a.ocButton:focus { color: #fff; text-decoration: none; }
			.ocButton:hover, .ocButton:focus { background: #14545d; color: #fff; }
			.ocPage table { border-collapse: collapse; width: 100%; margin: 6px 0 14px 0; }
			.ocPage th, .ocPage td { border-bottom: 1px solid #ddd; padding: 6px 8px; text-align: left; vertical-align: top; overflow-wrap: break-word; }
			.ocPage th { background: #f2f2f2; }
			.ocPage td.ocNumber, .ocPage th.ocNumber { text-align: right; white-space: nowrap; }
			.ocScroll { overflow-x: auto; }
			.ocForm { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: 10px 0; }
			.ocForm input[type=date] { padding: 5px 6px; font-size: 13px; }
			@media screen and (max-width: 640px) { .ocNarrowHide { display: none; } }
			.ocMessage { padding: 8px 10px; margin: 10px 0; border: 1px solid #ccc; border-left: 4px solid #a15c00; background: #fff6e0; }
			@media screen and (max-width: 900px) { .ocName, .ocText { flex-basis: 100%; } .ocGauge { flex-basis: 140px; } .ocNoGauge { display: none; } .ocTree ul { margin-left: 8px; } }
		</style>";
	}
	# -------------------------------------------------------
	/** "0,8 ml" */
	public static function quantity(float $value, string $unit) : string {
		return Occupation::number($value).' '.Occupation::unitLabel($unit);
	}
	# -------------------------------------------------------
	/** The bar of a location; empty when it has no rate */
	public static function gauge(Occupation $engine, array $node) : string {
		if ($node['percent'] === null) { return "<span class='ocGauge ocNoGauge' aria-hidden='true'></span>"; }
		$level = $engine->level($node['percent']);
		return "<span class='ocGauge' aria-hidden='true'><span class='ocFill-{$level}' style='width:".min(100, max(0, round($node['percent'])))."%'></span></span>";
	}
	# -------------------------------------------------------
	/** What is known of a location, in words and figures (HTML) */
	public static function text($request, Occupation $engine, array $node) : string {
		$e = fn($s) => self::e($s);
		if ($node['unit'] === '') {
			return "<span class='ocMuted'>".$e($node['mixed'] ? IdC::_t('gathers linear metres and cubic metres: no overall rate') : IdC::_t('unit not filled in'))."</span>";
		}
		$parts = [];
		if ($node['mixed']) {
			$parts[] = "<span class='ocMuted'>".$e(IdC::_t('gathers linear metres and cubic metres: no overall rate'))."</span>";
		} elseif ($node['percent'] !== null) {
			$level = $engine->level($node['percent']);
			$left = $node['capacity'] - $node['occupied'];
			$words = ['ok' => IdC::_t('room left'), 'warning' => IdC::_t('to watch'), 'alert' => IdC::_t('saturated')];
			$parts[] = "<span class='ocPercent'>".$e(Occupation::number(round($node['percent'], 1)))." %</span> <span class='ocTag ocTag-{$level}'>".$e($words[$level])."</span>";
			$parts[] = $e(IdC::_t('%1 taken out of %2', self::quantity($node['occupied'], $node['unit']), self::quantity($node['capacity'], $node['unit'])));
			$parts[] = $e(($left >= 0) ? IdC::_t('%1 left', self::quantity($left, $node['unit'])) : IdC::_t('%1 over the capacity', self::quantity(-$left, $node['unit'])));
		} else {
			$parts[] = $e(IdC::_t('%1 taken', self::quantity($node['occupied'], $node['unit'])));
			$parts[] = "<span class='ocMuted'>".$e(($node['capacity_state'] === 'partial') ? IdC::_t('partial capacity (%1 of the %2 levels below filled in): no rate', $node['with_capacity'], $node['of']) : IdC::_t('capacity not filled in'))."</span>";
		}
		if (($node['loose'] ?? 0) > 0) { $parts[] = self::e(IdC::_t('of which %1 out of boxes', self::quantity($node['loose'], 'ml'))); }
		if ($node['unmeasured'] > 0) {
			$parts[] = "<a href='".$e(caNavUrl($request, 'occupation', 'Occupation', 'Unmeasured', ['id' => $node['id']]))."'>".$e(IdC::_t('plus %1 container(s) without measure', $node['unmeasured']))."</a>";
		}
		return join(' · ', $parts);
	}
	# -------------------------------------------------------
	/** One level of the tree and what is below it */
	public static function branch($request, Occupation $engine, array $nodes, array $ids, int $depth=0) : string {
		$s = '';
		foreach ($ids as $id) {
			$node = $nodes[$id];
			$row = "<span class='ocName'><a href='".self::e(caEditorUrl($request, 'ca_storage_locations', $id))."'>".self::e($node['name'])."</a></span>".self::gauge($engine, $node)."<span class='ocText'>".self::text($request, $engine, $node)."</span>";
			if (sizeof($node['children']) && ($depth < 30)) {
				$s .= "<li id='ocLoc{$id}'><details".(($depth < 1) ? ' open' : '')."><summary><span class='ocRow'>{$row}</span></summary><ul>".self::branch($request, $engine, $nodes, $node['children'], $depth + 1)."</ul></details></li>";
			} else {
				$s .= "<li id='ocLoc{$id}'><span class='ocRow ocLeaf'>{$row}</span></li>";
			}
		}
		return $s;
	}
	# -------------------------------------------------------
	/** Line of the left column of a storage location */
	public static function inspector($request, Occupation $engine, array $node) : string {
		$e = fn($s) => self::e($s);
		$when = $node['computed_at'] ? IdC::_t('computed on %1', date('d/m/Y H:i', $node['computed_at'])) : IdC::_t('not computed yet');
		return "<div class='occupation' style='margin:8px 0;padding:8px;border-top:1px solid #ddd;font-size:12px;line-height:1.5;'>"
			."<div style='display:flex;justify-content:space-between;align-items:center;gap:8px;'><strong>".$e(IdC::_t('Occupation'))."</strong>"
			."<a href='".$e(caNavUrl($request, 'occupation', 'Occupation', 'Index'))."#ocLoc".(int)$node['id']."' style='padding:2px 8px;border-radius:3px;background:#1b6f7a;color:#fff;font-size:11px;text-decoration:none;'>".$e(IdC::_t('See'))."</a></div>"
			."<style>.occupation .ocGauge{display:block;height:10px;border:1px solid #777;border-radius:3px;background:#fff;overflow:hidden;margin:4px 0;}.occupation .ocGauge span{display:block;height:100%;}"
			.".occupation .ocFill-ok{background:#2e7d32;}.occupation .ocFill-warning{background:#b26a00;}.occupation .ocFill-alert{background:#b3261e;}"
			.".occupation .ocTag{display:inline-block;padding:0 6px;border-radius:3px;font-size:11px;font-weight:600;color:#fff;}.occupation .ocTag-ok{background:#2e7d32;}.occupation .ocTag-warning{background:#8a5200;}.occupation .ocTag-alert{background:#b3261e;}.occupation .ocPercent{font-weight:700;}.occupation .ocMuted{color:#555;}</style>"
			.(($node['percent'] !== null) ? self::gauge($engine, $node) : '')
			."<div>".self::text($request, $engine, $node)."</div><div style='color:#555;font-size:11px;'>".$e($when)."</div></div>";
	}
	# -------------------------------------------------------
}
