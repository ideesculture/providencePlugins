<?php
/**
 * occupation: how full the storage locations are, in linear metres or in cubic metres, from the
 * measures of the containers kept in them. Capacity and unit are typed on the locations; the
 * computation runs in the background and never saves a location record.
 */
class occupationPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	/** @var bool the flagged locations are already set to be recomputed at the end of this request */
	private static $s_after_response = false;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Occupation of the storage locations, in linear metres or cubic metres');
		parent::__construct();
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('occupation')) { IdC::registerFile('occupation', $plugin_path.'/conf/occupation_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/occupation.conf overrides conf/occupation.conf key by key, lists and blocks as a whole */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/occupation.conf');
		$local = file_exists($path.'/conf/local/occupation.conf') ? Configuration::load($path.'/conf/local/occupation.conf') : null;
		$scalar = fn($key) => trim((string)(($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key)));
		$list = fn($key) => array_values(array_filter(array_map('strval', ($local && is_array($v = $local->getList($key)) && sizeof($v)) ? $v : ($base->getList($key) ?: [])), 'strlen'));
		$assoc = fn($key) => ($local && is_array($v = $local->getAssoc($key)) && sizeof($v)) ? $v : ($base->getAssoc($key) ?: []);
		$units = array_map('strval', $assoc('unit_codes'));
		return $settings[$path] = [
			'enabled' => (bool)$scalar('enabled'),
			'container_types' => $list('container_types'), 'content_relationship' => $scalar('content_relationship'), 'location_relationship' => $scalar('location_relationship'),
			'dimension_elements' => array_map('strval', $assoc('dimension_elements')), 'spine_element' => $scalar('spine_element'),
			'exclusion_element' => $scalar('exclusion_element'), 'exclusion_values' => $list('exclusion_values'),
			'loose_element' => $scalar('loose_element'), 'loose_types' => $list('loose_types'),
			'capacity_element' => $scalar('capacity_element'), 'unit_element' => $scalar('unit_element'),
			'unit_codes' => ['ml' => $units['ml'] ?? 'ml', 'm3' => $units['m3'] ?? 'm3'],
			'forecast_days' => max(1, (int)($scalar('forecast_days') ?: 365)), 'planned_exits' => array_filter($assoc('planned_exits'), 'is_array'),
			'warning_threshold' => (float)($scalar('warning_threshold') ?: 75), 'alert_threshold' => (float)($scalar('alert_threshold') ?: 90),
			'dirty_after_save' => (int)$scalar('dirty_after_save'), 'dirty_per_run' => (int)($scalar('dirty_per_run') ?: 500),
			'full_run_hour' => min(23, max(0, (int)$scalar('full_run_hour'))), 'check_each_run' => (bool)$scalar('check_each_run')
		];
	}
	# -------------------------------------------------------
	private function engine() : Occupation {
		require_once($this->ops_plugin_path.'/lib/Occupation.php');
		return new Occupation(self::settings($this->ops_plugin_path));
	}
	# -------------------------------------------------------
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	# What changes the occupation of a location
	# -------------------------------------------------------
	/** Nothing is computed here: the locations concerned are flagged, and recomputed after the response or by the periodic task */
	private function changed($instance) : void {
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !($instance instanceof BaseModel) || !$instance->getPrimaryKey()) { return; }
		try {
			require_once($this->ops_plugin_path.'/lib/Occupation.php');
			if (!Occupation::installed()) { return; }
			$o_engine = new Occupation($settings);
			$table = $instance->tableName();
			$locations = [];
			// containers, and the records that may carry linear metres kept out of boxes
			$container = function(int $object_id) use ($o_engine) : bool {
				$qr = (new Db())->query("SELECT type_id FROM ca_objects WHERE object_id = ?", [$object_id]);
				return $qr->nextRow() && ($o_engine->isContainerType((int)$qr->get('type_id')) || $o_engine->isLooseType((int)$qr->get('type_id')));
			};
			if ($table === 'ca_objects_x_storage_locations') {
				// a container arrives: the location it comes from and the one it goes to
				if ($container((int)$instance->get('object_id'))) { $locations = array_merge([(int)$instance->get('location_id')], $o_engine->lastLocations((int)$instance->get('object_id'))); }
			} elseif ($table === 'ca_objects_x_objects') {
				// a container goes into another one, or leaves it
				if ((int)$instance->get('type_id') === $o_engine->contentTypeId()) {
					foreach ([(int)$instance->get('object_left_id'), (int)$instance->get('object_right_id')] as $id) { if ($container($id)) { $locations = array_merge($locations, array_slice($o_engine->lastLocations($id), 0, 1)); } }
				}
			} elseif ($table === 'ca_storage_locations') {
				// a location just created, or edited: its row is brought up to date
				$locations = [(int)$instance->getPrimaryKey()];
			} elseif ($table === 'ca_objects') {
				// its measures may have been edited
				if ($o_engine->isContainerType((int)$instance->get('type_id')) || $o_engine->isLooseType((int)$instance->get('type_id'))) { $locations = array_slice($o_engine->lastLocations((int)$instance->getPrimaryKey()), 0, 1); }
			}
			if (sizeof($locations)) { Occupation::flag($locations); $this->afterResponse(); }
		} catch (Throwable $e) {
			caLogEvent('ERR', 'occupation: '.$e->getMessage(), 'occupationPlugin::changed');
		}
	}
	# -------------------------------------------------------
	public function hookSaveItem(array $pa_params = []) { $this->changed($pa_params['instance'] ?? null); return $pa_params; }
	public function hookInsertItem(array $pa_params = []) { $this->changed($pa_params['instance'] ?? null); return $pa_params; }
	public function hookAfterBundleUpdate(array $pa_params = []) { $this->changed($pa_params['instance'] ?? null); return $pa_params; }
	# -------------------------------------------------------
	/** Recomputes the flagged locations once the response has been sent, or at the end of a command-line run */
	private function afterResponse() : void {
		$settings = self::settings($this->ops_plugin_path);
		if (self::$s_after_response || (($limit = (int)$settings['dirty_after_save']) <= 0)) { return; }
		self::$s_after_response = true;
		$path = $this->ops_plugin_path;
		register_shutdown_function(static function() use ($settings, $limit, $path) {
			try {
				if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
				ignore_user_abort(true);
				require_once($path.'/lib/Occupation.php');
				(new Occupation($settings))->runDirty($limit);
			} catch (Throwable $e) {
				caLogEvent('ERR', 'occupation: '.$e->getMessage(), 'occupationPlugin::afterResponse');
			} finally {
				self::$s_after_response = false;
			}
		});
	}
	# -------------------------------------------------------
	/** Background task: flagged locations, check of the numbers of containers, and the full pass once a day */
	public function hookPeriodicTask(&$pa_params) {
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled']) { return true; }
		try {
			require_once($this->ops_plugin_path.'/lib/Occupation.php');
			if (!Occupation::installed()) { Occupation::install(); }
			$o_engine = new Occupation($settings);
			$last = $o_engine->lastFullRun();
			// once a day, from the configured hour on; at once when it has never run
			if (!$last || ((date('Y-m-d', $last) !== date('Y-m-d')) && ((int)date('G') >= $settings['full_run_hour']))) {
				$o_engine->runAll();
			} else {
				if ($settings['check_each_run']) { $o_engine->check(); }
				$o_engine->runDirty($settings['dirty_per_run']);
			}
		} catch (Throwable $e) {
			caLogEvent('ERR', 'occupation: '.$e->getMessage(), 'occupationPlugin::hookPeriodicTask');
		}
		return true;
	}
	# -------------------------------------------------------
	# Left column of a storage location
	# -------------------------------------------------------
	public function hookAppendToEditorInspector(array $pa_params = []) {
		$t_item = $pa_params['t_item'] ?? null;
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !($t_item instanceof BaseModel) || ($t_item->tableName() !== 'ca_storage_locations') || !($id = (int)$t_item->getPrimaryKey())) { return $pa_params; }
		if (!($o_request = $this->getRequest()) || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_view_occupation')) { return $pa_params; }
		try {
			$o_engine = $this->engine();
			if (!Occupation::installed()) { return $pa_params; }
			$nodes = $o_engine->tree();
			if (!isset($nodes[$id])) { return $pa_params; }
			require_once($this->ops_plugin_path.'/lib/OccupationView.php');
			$pa_params['caEditorInspectorAppend'] = ($pa_params['caEditorInspectorAppend'] ?? '').OccupationView::inspector($o_request, $o_engine, $nodes[$id]);
		} catch (Throwable $e) {
			caLogEvent('ERR', 'occupation: '.$e->getMessage(), 'occupationPlugin::hookAppendToEditorInspector');
		}
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Entry of the shared menu "Outils" (created by the first plugin that needs it) */
	public function hookRenderMenuBar($pa_menu_bar) {
		if (!(self::settings($this->ops_plugin_path)['enabled']) || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn()) { return $pa_menu_bar; }
		if (!$o_request->user->canDoAction('can_view_occupation')) { return $pa_menu_bar; }
		if (!isset($pa_menu_bar['idc_tools'])) { $pa_menu_bar['idc_tools'] = ['displayName' => IdC::_t('Tools'), 'navigation' => []]; }
		if (!is_array($pa_menu_bar['idc_tools']['navigation'] ?? null)) { $pa_menu_bar['idc_tools']['navigation'] = []; }
		$pa_menu_bar['idc_tools']['navigation']['occupation'] = [
			'displayName' => IdC::_t('Occupation of the stores'),
			'default' => ['module' => 'occupation', 'controller' => 'Occupation', 'action' => 'Index']
		];
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_view_occupation' => ['label' => IdC::_t('Can see the occupation of the stores'), 'description' => IdC::_t('User can see how full the storage locations are.')],
			'can_recompute_occupation' => ['label' => IdC::_t('Can recompute the occupation of the stores'), 'description' => IdC::_t('User can start the full computation of the occupation on demand.')]
		];
	}
	# -------------------------------------------------------
	/** Left column of the screens of the plugin (action Info of their controller) */
	public function hookRenderWidgets($pa_widgets_config) {
		$pa_widgets_config['occupationInfo'] = [
			'domain' => ['module' => 'occupation', 'controller' => 'Occupation'],
			'handler' => ['module' => 'occupation', 'controller' => 'Occupation', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
}
