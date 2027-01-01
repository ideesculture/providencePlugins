<?php
/** Display fragments of the entrees plugin */
class EntreesView {
	# -------------------------------------------------------
	public static function e($text) : string { return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'); }
	# -------------------------------------------------------
	public static function style() : string {
		return "<style>
			.enPage { padding: 6px 4px 60px 4px; font-size: 13px; line-height: 1.45; }
			.enPage h1 { font-size: 20px; margin: 4px 0 8px 0; }
			.enPage h2 { font-size: 16px; margin: 22px 0 6px 0; }
			.enMuted { color: #555; }
			.enScroll { overflow-x: auto; }
			.enPage table { border-collapse: collapse; width: 100%; margin: 8px 0 14px 0; }
			.enPage th, .enPage td { border-bottom: 1px solid #ddd; padding: 6px 8px; text-align: left; vertical-align: top; overflow-wrap: break-word; }
			.enPage th { background: #f2f2f2; }
			.enPage td.enNumber, .enPage th.enNumber { text-align: right; white-space: nowrap; }
			.enFlag { display: inline-block; padding: 0 6px; border-radius: 3px; background: #fff6e0; border: 1px solid #a15c00; color: #6b3d00; font-size: 11px; white-space: nowrap; }
			.enMessage { padding: 8px 10px; margin: 10px 0; border: 1px solid #ccc; border-left: 4px solid #a15c00; background: #fff6e0; }
			@media screen and (max-width: 640px) { .enNarrowHide { display: none; } }
		</style>";
	}
	# -------------------------------------------------------
	/** "2 m³ · 40 container(s)" from totals; '' when nothing is known */
	public static function amount(array $totals) : string {
		$parts = [];
		foreach (['m3', 'ml'] as $unit) { if (abs((float)($totals[$unit] ?? 0)) > 0.0000001) { $parts[] = Entrees::quantity((float)$totals[$unit], $unit); } }
		if ((int)($totals['containers'] ?? 0) !== 0) { $parts[] = IdC::_t('%1 container(s)', (int)$totals['containers']); }
		return join(' · ', $parts);
	}
	# -------------------------------------------------------
	/** Difference between what arrived and what was announced, in the units that were announced: "-0,2 m³ · -4 container(s)", or '' */
	public static function difference(array $announced, ?array $arrived) : string {
		if (!$arrived) { return ''; }
		$parts = [];
		foreach (['m3', 'ml'] as $unit) {
			if (abs((float)$announced[$unit]) < 0.0000001) { continue; }
			$d = round((float)$arrived[$unit] - (float)$announced[$unit], 4);
			$parts[] = (($d > 0) ? '+' : (($d < 0) ? '−' : '')).Entrees::quantity(abs($d), $unit);
		}
		if ((int)$announced['containers'] > 0) {
			$d = (int)$arrived['containers'] - (int)$announced['containers'];
			$parts[] = IdC::_t('%1 container(s)', (($d > 0) ? '+' : (($d < 0) ? '−' : '')).abs($d));
		}
		return join(' · ', $parts);
	}
	# -------------------------------------------------------
	/** What arrived, said in the units that were announced (both when none was) */
	public static function arrivedText(array $announced, array $arrived) : string {
		$totals = ['containers' => $arrived['containers']];
		$any = (abs((float)$announced['m3']) > 0) || (abs((float)$announced['ml']) > 0);
		foreach (['m3', 'ml'] as $unit) { if (!$any || (abs((float)$announced[$unit]) > 0)) { $totals[$unit] = $arrived[$unit]; } }
		$text = self::amount($totals);
		return ($text !== '') ? $text : IdC::_t('no container yet');
	}
	# -------------------------------------------------------
	/** Lines of the left column of a lot or of a record with a block of arrivals */
	public static function inspector($request, Entrees $engine, string $table, int $id) : string {
		$e = fn($s) => self::e($s);
		$summary = $engine->summary($table, $id);
		if (!sizeof($summary['entries'])) { return ''; }
		$line = fn($label, $value) => "<div><span style='color:#555;'>".$e($label)."</span> ".$e($value)."</div>";
		$s = "<div class='entrees' style='margin:8px 0;padding:8px;border-top:1px solid #ddd;font-size:12px;line-height:1.5;'>"
			."<div style='display:flex;justify-content:space-between;align-items:center;gap:8px;'><strong>".$e(($table === 'ca_object_lots') ? IdC::_t('Entry') : IdC::_t('Arrivals'))."</strong>"
			."<a href='".$e(caNavUrl($request, 'entrees', 'Entrees', 'Index'))."' style='padding:2px 8px;border-radius:3px;background:#1b6f7a;color:#fff;font-size:11px;text-decoration:none;'>".$e(IdC::_t('List'))."</a></div>";
		$arrived = $summary['arrived'];
		if ($table === 'ca_object_lots') {
			$entry = $summary['entries'][0];
			$announced = $summary[$entry['state']];
			if ($entry['state'] === 'announced') {
				$s .= "<div style='font-weight:700;'>".$e($entry['planned'] ? IdC::_t('Announced for %1', Entrees::date($entry['planned'])) : IdC::_t('Announced, no date planned'))."</div>";
				if (($amount = self::amount($announced)) !== '') { $s .= $line(IdC::_t('Announced:'), $amount); }
				if ($arrived && ($arrived['containers'] > 0)) { $s .= $line(IdC::_t('Already filed in the lot:'), self::arrivedText($announced, $arrived)); }
			} else {
				$s .= "<div style='font-weight:700;'>".$e(IdC::_t('Received on %1', Entrees::date($entry['received'])))."</div>";
				if (($amount = self::amount($announced)) !== '') { $s .= $line(IdC::_t('Announced:'), $amount); }
				if ($arrived) {
					$s .= $line(IdC::_t('Received:'), self::arrivedText($announced, $arrived));
					if (($difference = self::difference($announced, $arrived)) !== '') { $s .= $line(IdC::_t('Difference:'), $difference); }
				}
			}
		} else {
			if ($summary['announced']['lines'] > 0) { $s .= $line(IdC::_t('%1 announced:', $summary['announced']['lines']), self::amount($summary['announced']) ?: IdC::_t('no quantity')); }
			if ($summary['received']['lines'] > 0) {
				$s .= $line(IdC::_t('%1 received, announced for:', $summary['received']['lines']), self::amount($summary['received']) ?: IdC::_t('no quantity'));
				if ($arrived) {
					$s .= $line(IdC::_t('Containers of the record:'), self::arrivedText($summary['received'], $arrived));
					if (($difference = self::difference($summary['received'], $arrived)) !== '') { $s .= $line(IdC::_t('Difference:'), $difference); }
				}
			}
		}
		if ($arrived) {
			// only in the units that were announced: a crate has no spine, a box of archives may have no volume
			$reference = ($table === 'ca_object_lots') ? $summary[$summary['entries'][0]['state']] : $summary['received'];
			$units = array_values(array_filter(['m3', 'ml'], fn($unit) => abs((float)$reference[$unit]) > 0));
			$unmeasured = sizeof($units) ? max(array_map(fn($unit) => $arrived['unmeasured'][$unit], $units)) : min($arrived['unmeasured']['m3'], $arrived['unmeasured']['ml']);
			if ($unmeasured > 0) { $s .= "<div style='color:#6b3d00;'>".$e(IdC::_t('%1 container(s) without measure are not counted.', $unmeasured))."</div>"; }
		} else {
			$s .= "<div style='color:#555;'>".$e(IdC::_t('The occupation plugin, which measures the containers, is not enabled: nothing is compared.'))."</div>";
		}
		return $s."</div>";
	}
	# -------------------------------------------------------
}
