<?php
/**
 * tourMap: on the form of a tour, a map of its stops, numbered in the order of the visit and joined by
 * dashed straight lines. The map is drawn by the MapLibreIDC mapping plugin (plans of floors as layers).
 */
class tourMapPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		self::loadTranslations($ps_plugin_path);
		$this->description = IdC::_t('Map of the stops of a tour, numbered and joined in the order of the visit.');
		parent::__construct();
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('tourMap')) { IdC::registerFile('tourMap', $plugin_path.'/conf/tourMap_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/tourMap.conf overrides conf/tourMap.conf key by key */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/tourMap.conf');
		$local = file_exists($path.'/conf/local/tourMap.conf') ? Configuration::load($path.'/conf/local/tourMap.conf') : null;
		$scalar = fn($key) => ($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key);
		return $settings[$path] = [
			'enabled' => (bool)$scalar('enabled'), 'georeference_element' => (string)$scalar('georeference_element'),
			'after_bundle' => (string)$scalar('after_bundle'), 'height' => (string)($scalar('height') ?: '460px')
		];
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	/** Adds the map to the form of a tour, after the list of its stops */
	public function hookBundleFormHTML($pa_params) {
		$settings = self::settings($this->ops_plugin_path);
		$t_subject = $pa_params['subject'] ?? null;
		if (!$settings['enabled'] || !($t_subject instanceof ca_tours) || !$t_subject->getPrimaryKey() || !is_array($pa_params['bundles'] ?? null)) { return $pa_params; }
		// the map goes with the list of stops: other screens of the form are left alone
		$after = null;
		// bundles are keyed by placement code, which starts with the name of the bundle
		foreach(array_keys($pa_params['bundles']) as $key) {
			if ($settings['after_bundle'] && (strpos((string)$key, $settings['after_bundle']) === 0)) { $after = $key; }
		}
		if ($settings['after_bundle'] && ($after === null)) { return $pa_params; }
		try {
			$html = $this->mapHTML($t_subject, $settings);
		} catch (Throwable $e) {
			caLogEvent('ERR', 'tourMap: '.$e->getMessage(), 'tourMapPlugin::hookBundleFormHTML');
			return $pa_params;
		}
		if ($html === null) { return $pa_params; }
		$bundles = [];
		foreach($pa_params['bundles'] as $key => $bundle) {
			$bundles[$key] = $bundle;
			if ($key === $after) { $bundles['tourMap'] = $html; }
		}
		if ($after === null) { $bundles['tourMap'] = $html; }
		$pa_params['bundles'] = $bundles;
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Stops of a tour in the order of the visit, with the first point of their georeference */
	public static function stops(ca_tours $t_tour, string $element_code) : array {
		$t_stop = new ca_tour_stops();
		$o_db = $t_tour->getDb();
		$stops = [];
		$qr = $o_db->query("SELECT stop_id, idno, color FROM ca_tour_stops WHERE tour_id = ? AND deleted = 0 ORDER BY `rank`, stop_id", [(int)$t_tour->getPrimaryKey()]);
		while($qr->nextRow()) { $stops[(int)$qr->get('stop_id')] = ['stop_id' => (int)$qr->get('stop_id'), 'idno' => (string)$qr->get('idno'), 'color' => trim((string)$qr->get('color')), 'name' => '', 'lat' => null, 'lng' => null, 'place' => '']; }
		if (!sizeof($stops)) { return []; }
		$labels = $t_stop->getPreferredDisplayLabelsForIDs(array_keys($stops));
		foreach($stops as $id => $stop) { $stops[$id]['name'] = (string)($labels[$id] ?? $stop['idno']); }
		if ($element_id = (int)ca_metadata_elements::getElementID($element_code)) {
			$qr = $o_db->query("
				SELECT ca.row_id, cav.value_longtext1, cav.value_decimal1, cav.value_decimal2
				FROM ca_attributes ca
				INNER JOIN ca_attribute_values AS cav ON cav.attribute_id = ca.attribute_id
				WHERE ca.table_num = ? AND ca.element_id = ? AND cav.element_id = ? AND ca.row_id IN (?)
				ORDER BY ca.attribute_id
			", [(int)$t_stop->tableNum(), $element_id, $element_id, array_keys($stops)]);
			while($qr->nextRow()) {
				$id = (int)$qr->get('row_id');
				if (!isset($stops[$id]) || ($stops[$id]['lat'] !== null) || !strlen((string)$qr->get('value_decimal1'))) { continue; }
				$stops[$id]['lat'] = (float)$qr->get('value_decimal1'); $stops[$id]['lng'] = (float)$qr->get('value_decimal2');
				$stops[$id]['place'] = trim((string)$qr->get('value_longtext1'));
			}
		}
		$n = 0;
		foreach($stops as $id => $stop) { $stops[$id]['number'] = ++$n; }
		return array_values($stops);
	}
	# -------------------------------------------------------
	/** Block shown in the form; null when the mapping plugin cannot draw a route */
	private function mapHTML(ca_tours $t_tour, array $settings) : ?string {
		$o_request = $this->getRequest();
		$o_map = new GeographicMap();
		$o_engine = method_exists($o_map, 'getPlugin') ? $o_map->getPlugin() : null;
		if (!$o_engine) {
			// GeographicMap keeps its plugin private: the class named by the configuration is used directly
			$class = 'WLPlugGeographicMap'.preg_replace('![^A-Za-z0-9_]!', '', (string)Configuration::load()->get('mapping_plugin'));
			if (!class_exists($class)) { return null; }
			$o_engine = new $class();
		}
		if (!method_exists($o_engine, 'renderPoints')) { return null; }

		$stops = self::stops($t_tour, $settings['georeference_element']);
		$points = []; $missing = [];
		foreach($stops as $stop) {
			$title = $stop['number'].'. '.$stop['name'];
			if ($stop['lat'] === null) { $missing[] = $title; continue; }
			$url = $o_request ? caEditorUrl($o_request, 'ca_tour_stops', $stop['stop_id']) : '';
			// the popup shows the label of the point, then this content
			$content = (strlen($stop['place']) ? htmlspecialchars($stop['place'], ENT_QUOTES, 'UTF-8').'<br/>' : '')
				.($url ? '<a href="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'">'.htmlspecialchars(IdC::_t('Open the stop'), ENT_QUOTES, 'UTF-8').'</a>' : '');
			$points[] = ['lat' => $stop['lat'], 'lng' => $stop['lng'], 'number' => $stop['number'], 'label' => '<strong>'.htmlspecialchars($title, ENT_QUOTES, 'UTF-8').'</strong>', 'content' => $content, 'layerLabel' => $stop['place'], 'color' => $stop['color'] ?: null];
		}
		$body = sizeof($points)
			? $o_engine->renderPoints($points, ['id' => 'tourMap'.(int)$t_tour->getPrimaryKey(), 'width' => '100%', 'height' => $settings['height'], 'route' => true, 'request' => $o_request])
				.'<div class="tourMapNote" style="margin: 6px 2px 0 2px; font-size: 11px; color: #555;">'.htmlspecialchars(IdC::_t('Numbers follow the order of the stops in the tour. On a plan, the line is drawn between consecutive stops of that plan.'), ENT_QUOTES, 'UTF-8').'</div>'
			: '<div class="tourMapNote" style="margin: 6px 2px; font-size: 12px; color: #555;">'.htmlspecialchars(IdC::_t('No stop of this tour has a position yet: place them on the map from the form of each stop.'), ENT_QUOTES, 'UTF-8').'</div>';
		if (sizeof($points) && sizeof($missing)) {
			$body .= '<div class="tourMapNote" style="margin: 4px 2px 0 2px; font-size: 11px; color: #555;">'.htmlspecialchars(IdC::_t('Without a position: %1', join(' ; ', $missing)), ENT_QUOTES, 'UTF-8').'</div>';
		}
		return '<div class="bundleLabel tourMapBundle"><span class="formLabelText">'.htmlspecialchars(IdC::_t('Map of the tour'), ENT_QUOTES, 'UTF-8').'</span>'
			.'<div class="bundleContainer"><div class="caItemList"><div class="labelInfo" style="padding: 8px;">'.$body.'</div></div></div></div>';
	}
	# -------------------------------------------------------
	static public function getRoleActionList() {
		return [];
	}
	# -------------------------------------------------------
}
