<?php
/**
 * relationTable: endpoints used by the ideesculture Providence theme to show relationship
 * bundles as a table (linked record, relationship type, then the fields carried by the
 * relationship on the same line). The theme owns the display; this plugin only provides
 * what the core lacks: creating one relationship on its own, and rendering the
 * interstitial fields of several relationships at once.
 */
/**
 * Settings of the plugin: the base file, and the local one for the keys it holds
 */
class RelationTableConfig {
	# -------------------------------------------------------
	private $base;
	private $local;
	# -------------------------------------------------------
	public function __construct(string $plugin_path) {
		$this->base = Configuration::load($plugin_path.'/conf/relationTable.conf');
		$this->local = file_exists($plugin_path.'/conf/local/relationTable.conf') ? Configuration::load($plugin_path.'/conf/local/relationTable.conf') : null;
	}
	# -------------------------------------------------------
	public function get(string $key) {
		if ($this->local && in_array($key, $this->local->getScalarKeys() ?: [], true)) { return $this->local->get($key); }
		return $this->base->get($key);
	}
	# -------------------------------------------------------
	public function getList(string $key) : array {
		if ($this->local && is_array($v = $this->local->getList($key)) && sizeof($v)) { return $v; }
		return is_array($v = $this->base->getList($key)) ? $v : [];
	}
	# -------------------------------------------------------
	public function getAssoc(string $key) : array {
		if ($this->local && is_array($v = $this->local->getAssoc($key)) && sizeof($v)) { return $v; }
		return is_array($v = $this->base->getAssoc($key)) ? $v : [];
	}
	# -------------------------------------------------------
}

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
	/** conf/local/relationTable.conf overrides conf/relationTable.conf key by key (lists and "columns" as a whole) */
	public static function loadConfig(string $plugin_path) : RelationTableConfig {
		return new RelationTableConfig($plugin_path);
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
