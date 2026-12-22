<?php
/**
 * objectSituation: each object carries its current situation (in storage, on display, on loan, being
 * treated, in transit), derived from the object history. The value is stored on the object so that the
 * native tools (search, facets, sets, displays) can use it without further development.
 *
 * The situation is recomputed when an object, or a record its history depends on, is saved, and by the
 * periodic task, which also catches situations that change with time alone (an exhibition that ends).
 */
require_once(__DIR__.'/lib/ObjectSituation.php');

class objectSituationPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	/** @var Configuration */
	private $opo_config;
	/** Application variable remembering where the periodic task stopped */
	const CURSOR_VAR = 'objectSituation_cursor';
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->description = _t('Keeps the current situation of each object (in storage, on display, on loan, being treated, in transit) up to date from its history.');
		parent::__construct();
		$this->opo_config = self::loadConfig($ps_plugin_path);
	}
	# -------------------------------------------------------
	/** conf/local/objectSituation.conf replaces conf/objectSituation.conf when present */
	public static function loadConfig(string $plugin_path) : Configuration {
		$conf = $plugin_path.'/conf/local/objectSituation.conf';
		if (!file_exists($conf)) { $conf = $plugin_path.'/conf/objectSituation.conf'; }
		return Configuration::load($conf);
	}
	# -------------------------------------------------------
	/**
	 * Called while the application loads its plugins: it must not touch the models, which are not usable yet
	 * (doing so sends the plugin manager into an endless loop). Missing elements or a missing policy are
	 * handled where they are used: the plugin then does nothing.
	 */
	public function checkStatus() {
		return [
			'description' => $this->getDescription(),
			'errors' => [],
			'warnings' => [],
			'available' => (bool)$this->opo_config->get('enabled')
		];
	}
	# -------------------------------------------------------
	/** A record was saved: recompute the objects it concerns */
	public function hookSaveItem(array $pa_params = []) {
		if (!(bool)$this->opo_config->get('enabled') || ObjectSituation::isWriting()) { return $pa_params; }
		$table = $pa_params['table_name'] ?? null;
		$id = (int)($pa_params['id'] ?? 0);
		if (!$table || !$id) { return $pa_params; }

		$o_situation = new ObjectSituation($this->opo_config);
		try {
			if ($table === 'ca_objects') {
				$o_situation->update($id);
			} elseif (in_array($table, $o_situation->trackedTables(), true)) {
				$max = max(1, (int)$this->opo_config->get('max_objects_on_save'));
				$object_ids = $o_situation->objectsLinkedTo($table, $id, $max);
				if (sizeof($object_ids) <= $max) {		// larger sets wait for the periodic task
					foreach($object_ids as $object_id) { $o_situation->update($object_id); }
				}
			}
		} catch (Exception $e) {
			// The situation is a convenience: it must never prevent a record from being saved
			caLogEvent('ERR', 'objectSituation: '.$e->getMessage(), 'objectSituationPlugin::hookSaveItem');
		}
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Recompute a slice of the objects at each run, and start over once the end is reached */
	public function hookPeriodicTask(&$pa_params) {
		if (!(bool)$this->opo_config->get('enabled')) { return true; }
		$count = (int)$this->opo_config->get('objects_per_periodic_run');
		if ($count <= 0) { return true; }
		try {
			$o_vars = new ApplicationVars();
			$o_situation = new ObjectSituation($this->opo_config);
			$result = $o_situation->updateSlice((int)$o_vars->getVar(self::CURSOR_VAR), $count);
			$o_vars->setVar(self::CURSOR_VAR, $result['last_id']);
			$o_vars->save();
		} catch (Exception $e) {
			caLogEvent('ERR', 'objectSituation: '.$e->getMessage(), 'objectSituationPlugin::hookPeriodicTask');
		}
		return true;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		return [
			'can_recompute_object_situations' => [
				'label' => _t('Can recompute object situations'),
				'description' => _t('User can ask for the current situation of all objects to be recomputed.')
			]
		];
	}
	# -------------------------------------------------------
}
