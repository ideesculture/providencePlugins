<?php
/** Display fragments shared by the screens of the plugin */
class ImportMobilierNationalView {
	# -------------------------------------------------------
	public static function e($text) : string { return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'); }
	# -------------------------------------------------------
	public static function style() : string {
		return "<style>
			.imnPage { padding: 6px 4px 60px 4px; font-size: 13px; line-height: 1.45; }
			.imnPage h1 { font-size: 20px; margin: 4px 0 12px 0; }
			.imnPage h2 { font-size: 15px; margin: 18px 0 6px 0; }
			.imnPage table { border-collapse: collapse; margin: 6px 0 14px 0; width: 100%; }
			.imnPage th, .imnPage td { border-bottom: 1px solid #ddd; padding: 6px 8px; text-align: left; vertical-align: top; overflow-wrap: break-word; }
			.imnPage th { background: #f2f2f2; font-weight: 600; }
			.imnMessage { padding: 8px 10px; margin: 10px 0; border: 1px solid #ccc; border-left-width: 4px; background: #fafafa; }
			.imnError { border-color: #b3261e; background: #fbeaea; }
			.imnWarning { border-color: #a15c00; background: #fff6e0; }
			.imnOk { border-color: #2e7d32; background: #eaf6ea; }
			.imnMuted { color: #555; }
			.imnSearch input[type=text] { width: min(360px, 100%); padding: 6px 8px; border: 1px solid #999; border-radius: 3px; box-sizing: border-box; }
			.imnButton { display: inline-block; padding: 7px 14px; border: 0; border-radius: 3px; background: #1b6f7a; color: #fff; font-size: 13px; cursor: pointer; text-decoration: none; }
			.imnButton:hover, .imnButton:focus { background: #14545d; color: #fff; }
			.imnThumb { width: 50px; height: auto; }
			.imnHead { display: flex; gap: 20px; align-items: flex-start; justify-content: space-between; }
			.imnPicture { width: auto; max-width: 220px; max-height: 180px; height: auto; flex: none; }
			.imnScroll { overflow-x: auto; }
			@media screen and (max-width: 640px) { .imnNarrowHide { display: none; } .imnHead { flex-direction: column; } }
		</style>";
	}
	# -------------------------------------------------------
	public static function searchForm($request, string $search, string $help) : string {
		return "<form method='get' action='".self::e(caNavUrl($request, 'ImportMobilierNational', 'Import', 'Search'))."' class='imnSearch'>"
			."<p class='imnMuted'><label for='imnSearchField'>".self::e($help)."</label></p>"
			."<input type='text' id='imnSearchField' name='search' value='".self::e($search)."'> "
			."<button type='submit' class='imnButton'>".self::e(IdC::_t('Search'))."</button></form>";
	}
	# -------------------------------------------------------
	public static function pagination($request, string $search, array $results, int $per_page) : string {
		$pages = max(1, (int)ceil($results['total'] / $per_page));
		$url = fn($page) => self::e(caNavUrl($request, 'ImportMobilierNational', 'Import', 'Search', ['search' => $search, 'page' => $page]));
		$s = "<p class='imnMuted'>".self::e(IdC::_t('%1 notice(s), page %2 of %3', (int)$results['total'], (int)$results['page'], $pages));
		if ($results['page'] > 1) { $s .= " · <a href='".$url($results['page'] - 1)."'>&larr; ".self::e(IdC::_t('previous page'))."</a>"; }
		if ($results['more']) { $s .= " · <a href='".$url($results['page'] + 1)."'>".self::e(IdC::_t('next page'))." &rarr;</a>"; }
		return $s.'</p>';
	}
	# -------------------------------------------------------
	public static function recordLink($request, int $object_id, ?string $text=null) : string {
		return "<a href='".self::e(caEditorUrl($request, 'ca_objects', $object_id))."'>".self::e($text ?: IdC::_t('record %1', $object_id))."</a>";
	}
	# -------------------------------------------------------
	/** Records named by a report (duplicate, elements of the same set), as links */
	public static function recordList($request, array $records) : string {
		return join(', ', array_map(fn($r) => self::recordLink($request, (int)$r['object_id'], (string)$r['number']), $records));
	}
	# -------------------------------------------------------
	/** Tables "taken" and "not taken" of a preview or of an import */
	public static function report($request, array $report, bool $imported) : string {
		$s = '';
		foreach ((array)$report['warnings'] as $warning) { $s .= "<div class='imnMessage imnWarning'>".self::e($warning)."</div>"; }
		if (sizeof($report['siblings'])) { $s .= "<p>".self::e(IdC::_t('Records of the same set:'))." ".self::recordList($request, $report['siblings'])."</p>"; }
		if ($imported && sizeof($created = (array)$report['created_entities'])) {
			$s .= "<h2>".self::e(IdC::_t('Entities created by the import (%1)', sizeof($created)))."</h2><p class='imnMuted'>".self::e(IdC::_t('Authors missing from the base.'))."</p><ul>";
			foreach ($created as $entity) { $s .= "<li><a href='".self::e(caEditorUrl($request, 'ca_entities', (int)$entity[0]))."'>".self::e($entity[1])."</a></li>"; }
			$s .= "</ul>";
		}
		if (sizeof($report['taken'])) {
			$s .= "<h2>".self::e($imported ? IdC::_t('Fields filled in the record') : IdC::_t('Fields that will be filled'))."</h2><table><tr><th>".self::e(IdC::_t('Field of the object record'))."</th><th>".self::e(IdC::_t('Value'))."</th></tr>";
			foreach ($report['taken'] as $row) { $s .= "<tr><td>".self::e($row[0])."</td><td>".self::e($row[1])."</td></tr>"; }
			$s .= "</table>";
		}
		if (sizeof($report['not_taken'])) {
			$s .= "<h2>".self::e($imported ? IdC::_t('Information of the source not taken (%1)', sizeof($report['not_taken'])) : IdC::_t('Information of the source that will not be taken (%1)', sizeof($report['not_taken'])))."</h2>"
				."<p class='imnMuted'>".self::e(IdC::_t('To copy by hand if useful.'))."</p><div class='imnScroll'><table><tr><th>".self::e(IdC::_t('Source field'))."</th><th>".self::e(IdC::_t('Value'))."</th><th>".self::e(IdC::_t('Reason'))."</th></tr>";
			foreach ($report['not_taken'] as $row) { $s .= "<tr><td>".self::e($row[0])."</td><td>".self::e($row[1])."</td><td>".self::e($row[2])."</td></tr>"; }
			$s .= "</table></div>";
		}
		return $s;
	}
	# -------------------------------------------------------
}
