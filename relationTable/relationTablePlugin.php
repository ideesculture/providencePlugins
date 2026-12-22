<?php
/**
 * relationTable: endpoints used by the ideesculture Providence theme to show relationship
 * bundles as a table (linked record, relationship type, then the fields carried by the
 * relationship on the same line). The theme owns the display; this plugin only provides
 * what the core lacks: creating one relationship on its own, and rendering the
 * interstitial fields of several relationships at once.
 */
class relationTablePlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $opo_config;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->description = _t('Relationships as a table: creates single relationships and renders relationship fields inline for the ideesculture theme.');
		parent::__construct();
		$this->opo_config = self::loadConfig($ps_plugin_path);
	}
	# -------------------------------------------------------
	/** conf/local/relationTable.conf replaces conf/relationTable.conf when present */
	public static function loadConfig(string $plugin_path) : Configuration {
		$conf = $plugin_path.'/conf/local/relationTable.conf';
		if (!file_exists($conf)) { $conf = $plugin_path.'/conf/relationTable.conf'; }
		return Configuration::load($conf);
	}
	# -------------------------------------------------------
	public function checkStatus() {
		return [
			'description' => $this->getDescription(),
			'errors' => [],
			'warnings' => [],
			'available' => (bool)$this->opo_config->get('enabled')
		];
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		return [];
	}
	# -------------------------------------------------------
}
