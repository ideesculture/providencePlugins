<?php
/** Display fragments of the consultation plugin */
class ConsultationView {
	# -------------------------------------------------------
	public static function e($text) : string { return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'); }
	# -------------------------------------------------------
	public static function style() : string {
		return "<style>
			.csPage { padding: 6px 4px 60px 4px; font-size: 13px; line-height: 1.45; }
			.csPage h1 { font-size: 20px; margin: 4px 0 8px 0; }
			.csPage h2 { font-size: 16px; margin: 24px 0 6px 0; }
			.csMuted { color: #555; }
			.csScroll { overflow-x: auto; }
			.csPage table { border-collapse: collapse; width: 100%; margin: 8px 0 14px 0; }
			.csPage th, .csPage td { border-bottom: 1px solid #ddd; padding: 6px 8px; text-align: left; vertical-align: top; overflow-wrap: break-word; }
			.csPage th { background: #f2f2f2; }
			.csPage td.csDate { white-space: nowrap; overflow-wrap: normal; }
			.csPage td.csActions { white-space: nowrap; text-align: right; }
			.csPage td.csActions form { display: inline-block; margin: 0 0 4px 4px; }
			.csAlert { display: inline-block; padding: 0 6px; margin: 0 4px 2px 0; border-radius: 3px; background: #fdecea; border: 1px solid #a12a1c; color: #7a1c12; font-size: 11px; white-space: nowrap; }
			.csAlert.csSoft { background: #fff6e0; border-color: #a15c00; color: #6b3d00; }
			.csFetch { display: block; margin-top: 3px; padding: 2px 6px; border-left: 3px solid #1b6f7a; background: #eef6f7; color: #17525b; }
			.csBtn { display: inline-block; padding: 5px 11px; border: 0; border-radius: 4px; background: #1b6f7a; color: #fff; font-size: 12px; cursor: pointer; text-decoration: none; }
			.csBtn:hover { background: #17525b; color: #fff; }
			.csBtn.csSecond { background: #fff; color: #7a1c12; border: 1px solid #a12a1c; }
			.csBtn.csSecond:hover { background: #fdecea; color: #7a1c12; }
			.csForm { background: #f6f7f8; border: 1px solid #dde1e4; border-radius: 4px; padding: 12px 14px; margin: 10px 0 6px 0; }
			.csForm .csRow { display: flex; flex-wrap: wrap; gap: 14px; margin-bottom: 10px; }
			.csForm label { display: block; font-size: 11px; font-weight: bold; color: #444; margin-bottom: 3px; }
			.csForm input[type=text] { box-sizing: border-box !important; width: 100% !important; max-width: 100%; margin: 0; padding: 5px 7px; border: 1px solid #b8bfc4; border-radius: 3px; font-size: 13px; }
			.csForm .csField { flex: 1 1 260px; min-width: 0; }
			.csForm .csField.csShort { flex: 0 1 170px; }
			.csChosen { list-style: none; margin: 6px 0 0 0; padding: 0; }
			.csChosen li { display: flex; align-items: center; gap: 8px; padding: 3px 0; border-bottom: 1px dotted #ccc; }
			.csChosen button { border: 0; background: none; color: #7a1c12; cursor: pointer; font-size: 14px; }
			.csPicked { margin-top: 4px; color: #17525b; font-weight: bold; }
			.csNav { margin: 0 0 4px 0; }
			.csNav a { margin-right: 14px; }
			@media (max-width: 900px) { .csPage td.csActions { white-space: normal; } }
			.csPager { margin: 10px 0; }
			.csPager a, .csPager span { margin-right: 10px; }
		</style>";
	}
	# -------------------------------------------------------
	public static function alerts(array $alerts) : string {
		$buf = '';
		foreach ($alerts as $alert) { $buf .= "<span class='csAlert".($alert['blocking'] ? '' : ' csSoft')."'>".self::e($alert['text'])."</span>"; }
		return $buf;
	}
	# -------------------------------------------------------
	/** Link to the record, its number and its title */
	public static function document($request, array $row) : string {
		$idno = ((string)$row['idno'] !== '') ? (string)$row['idno'] : '#'.(int)$row['object_id'];
		if (!empty($row['object_deleted']) || ($row['idno'] === null)) { return self::e($idno).' <span class="csMuted">'.self::e(IdC::_t('(record deleted)')).'</span>'; }
		return "<a href='".self::e(caEditorUrl($request, 'ca_objects', (int)$row['object_id']))."'>".self::e($idno)."</a><br><span class='csMuted'>".self::e($row['name'])."</span>";
	}
	# -------------------------------------------------------
	/** Button that posts one step of a consultation */
	public static function step($request, string $action, int $id, string $label, bool $second=false, string $extra='') : string {
		return caFormTag($request, $action, 'cs'.$action.$id, 'consultation/Consultation', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true])
			."<input type='hidden' name='id' value='".$id."'>".$extra."<button type='submit' class='csBtn".($second ? ' csSecond' : '')."'>".self::e($label)."</button></form>";
	}
	# -------------------------------------------------------
	/** Lines of the left column of a record: where its consultation stands */
	public static function inspector($request, Consultation $engine, int $object_id) : string {
		$rows = $engine->rows(['requested', 'granted', 'out'], 5, 0, '', 'requested_on', false, $object_id);
		if (!sizeof($rows)) { return ''; }
		$labels = ['requested' => IdC::_t('asked for'), 'granted' => IdC::_t('granted, to take out'), 'out' => IdC::_t('in the reading room')];
		$buf = "<div style='margin: 8px 0; padding: 6px 8px; border-left: 3px solid #1b6f7a; background: #eef6f7; font-size: 12px;'><b>".self::e(IdC::_t('Reading room'))."</b>";
		foreach ($rows as $row) {
			$since = ($row['state'] === 'out') ? $row['out_on'] : $row['requested_on'];
			$buf .= "<div>".self::e($labels[$row['state']]).' · '.self::e(Consultation::person($row)).' · '.self::e(Consultation::date($since))."</div>";
		}
		return $buf."<div><a href='".self::e(caNavUrl($request, 'consultation', 'Consultation', 'Index'))."'>".self::e(IdC::_t('Open the reading room'))."</a></div></div>";
	}
	# -------------------------------------------------------
}
