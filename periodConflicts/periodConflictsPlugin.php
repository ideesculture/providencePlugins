<?php
/**
 * periodConflicts: warns when an object is booked twice over the same period (reservation, loan,
 * exhibition, treatment), in the inspector of the record and when it is saved. It never blocks.
 * What a booking is comes from the configuration; no type or element is written in the code.
 */
class periodConflictsPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	/** Lines shown in the inspector before "and N more" */
	const SHOWN = 12;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Warns when an object is booked twice over the same period (reservation, loan, exhibition, treatment).');
		parent::__construct();
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('periodConflicts')) { IdC::registerFile('periodConflicts', $plugin_path.'/conf/periodConflicts_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/periodConflicts.conf overrides conf/periodConflicts.conf key by key, "sources" as a whole */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/periodConflicts.conf');
		$local = file_exists($path.'/conf/local/periodConflicts.conf') ? Configuration::load($path.'/conf/local/periodConflicts.conf') : null;
		$scalar = fn($key) => ($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key);
		$sources = ($local && is_array($s = $local->getAssoc('sources')) && sizeof($s)) ? $s : ($base->getAssoc('sources') ?: []);
		return $settings[$path] = ['enabled' => (bool)$scalar('enabled'), 'max_records' => (int)($scalar('max_records') ?: 300), 'sources' => array_filter($sources, 'is_array')];
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	private function engine() : PeriodConflictsEngine {
		require_once($this->ops_plugin_path.'/lib/PeriodConflictsEngine.php');
		$settings = self::settings($this->ops_plugin_path);
		return new PeriodConflictsEngine($settings['sources'], $settings['max_records']);
	}
	# -------------------------------------------------------
	private function allowed() : ?RequestHTTP {
		$o_request = $this->getRequest();
		return ($o_request && $o_request->isLoggedIn() && $o_request->user->canDoAction('can_see_period_conflicts')) ? $o_request : null;
	}
	# -------------------------------------------------------
	/** In the inspector of a booking: the objects booked elsewhere over the same period */
	public function hookAppendToEditorInspector(array $pa_params = []) {
		$t_item = $pa_params['t_item'] ?? null;
		if (!self::settings($this->ops_plugin_path)['enabled'] || !($t_item instanceof BaseModel) || !$t_item->getPrimaryKey() || !($o_request = $this->allowed())) { return $pa_params; }
		try {
			$engine = $this->engine();
			if (is_null($found = $engine->conflicts($t_item))) { return $pa_params; }
		} catch (Throwable $e) {
			caLogEvent('ERR', 'periodConflicts: '.$e->getMessage(), 'periodConflictsPlugin::hookAppendToEditorInspector');
			return $pa_params;
		}
		$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES);
		$box = "margin:10px 0;padding:8px 10px;border-radius:3px;font-size:12px;line-height:1.4;";
		$buf = '';
		if (!$found['period']) {
			if ($found['objects']) { $buf = "<div class='periodConflicts' style='margin:4px 0;padding:5px 8px;border:1px solid #cfd4d8;border-radius:3px;font-size:12px;line-height:1.3;color:#666;' title='".$e(IdC::_t('No period entered: conflicts cannot be checked.'))."'>".$e(IdC::_t('Period conflicts'))."<span style='float:right;'>".$e(IdC::_t('none'))."</span></div>"; }
		} elseif (!sizeof($found['conflicts'])) {
			if ($found['objects']) { $buf = "<div class='periodConflicts' style='margin:4px 0;padding:5px 8px;border:1px solid #cfd4d8;border-radius:3px;font-size:12px;line-height:1.3;color:#666;' title='".$e(IdC::_t('No other booking of these objects over this period.'))."'>".$e(IdC::_t('Period conflicts'))."<span style='float:right;'>".$e(IdC::_t('none'))."</span></div>"; }
		} else {
			// folded by default: the count is on the line, the detail one click away
			$buf = "<details class='periodConflicts' data-idc-fold='periodConflicts' style='margin:4px 0;'>"
				."<summary style='cursor:pointer;font-size:12px;line-height:1.3;padding:5px 8px;border:1px solid #e0a800;border-radius:3px;background:#fff8e1;color:#5d4200;'>".$e(IdC::_t('Period conflicts'))."<span style='float:right;min-width:16px;padding:0 6px;border-radius:9px;background:#b26a00;color:#fff;font-size:11px;text-align:center;'>".sizeof($found['conflicts'])."</span></summary>"
				."<div style='padding:6px 8px;border:1px solid #e0a800;border-top:0;border-radius:0 0 3px 3px;background:#fff8e1;color:#5d4200;font-size:12px;line-height:1.4;'>"
				.$e(IdC::_t('%1 object(s) booked elsewhere over this period', sizeof($found['conflicts'])))."<div style='margin-top:6px;'>";
			$shown = 0; $more = 0;
			foreach($found['conflicts'] as $conflict) {
				foreach($conflict['with'] as $with) {
					if ($shown >= self::SHOWN) { $more++; continue; }
					$shown++;
					$url = caEditorUrl($o_request, $with['table'], $with['id']);
					$buf .= "<div style='margin:0 0 6px 0;padding-left:8px;border-left:2px solid #e0a800;'><strong>".$e($conflict['object'] ?? '')."</strong><br/>".$e($with['source'])." : <a href='".$e($url)."'>".$e($with['label'])."</a><br/>".$e($with['period']).(strlen($with['detail']) ? ' · '.$e($with['detail']) : '')."</div>";
				}
			}
			$buf .= "</div>".($more ? "<div>".$e(IdC::_t('and %1 more', $more))."</div>" : '');
			if ($engine->truncated) { $buf .= "<div>".$e(IdC::_t('Only the first %1 records were compared.', self::settings($this->ops_plugin_path)['max_records']))."</div>"; }
			$buf .= "</div></details>";
		}
		if ($buf !== '') { $pa_params['caEditorInspectorAppend'] = (string)($pa_params['caEditorInspectorAppend'] ?? '').$buf; }
		return $pa_params;
	}
	# -------------------------------------------------------
	/** When a booking is saved from its editor: a warning, never a refusal */
	public function hookSaveItem(array $pa_params = []) {
		static $done = [];
		$t_item = $pa_params['instance'] ?? null;
		if (!self::settings($this->ops_plugin_path)['enabled'] || !($t_item instanceof BaseModel) || !$t_item->getPrimaryKey() || !($o_request = $this->allowed())) { return $pa_params; }
		$key = $t_item->tableName().'/'.$t_item->getPrimaryKey();
		if (isset($done[$key])) { return $pa_params; }
		$done[$key] = true;
		try {
			$found = $this->engine()->conflicts($t_item);
			if (is_array($found) && sizeof($found['conflicts'])) {
				$o_notification = new NotificationManager($o_request);
				$o_notification->addNotification(IdC::_t('%1 object(s) of this record are booked elsewhere over the same period. See « Period conflicts » in the left column.', sizeof($found['conflicts'])), __NOTIFICATION_TYPE_WARNING__);
			}
		} catch (Throwable $e) {
			caLogEvent('ERR', 'periodConflicts: '.$e->getMessage(), 'periodConflictsPlugin::hookSaveItem');
		}
		return $pa_params;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_see_period_conflicts' => [
				'label' => IdC::_t('Can see period conflicts'),
				'description' => IdC::_t('User is warned when an object is booked twice over the same period (reservation, loan, exhibition, treatment).')
			]
		];
	}
	# -------------------------------------------------------
}
