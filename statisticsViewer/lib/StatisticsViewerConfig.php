<?php
/**
 * Settings of the plugin. conf/local/statisticsViewer.conf overrides conf/statisticsViewer.conf
 * key by key; lists and associative keys are replaced as a whole. Nothing here touches the models.
 */
class StatisticsViewerConfig {
	# -------------------------------------------------------
	private $base;
	private $local;
	private $path;
	private static $instances = [];
	# -------------------------------------------------------
	public function __construct(string $plugin_path) {
		$this->path = rtrim($plugin_path, '/');
		$this->base = Configuration::load($this->path.'/conf/statisticsViewer.conf');
		$local = $this->path.'/conf/local/statisticsViewer.conf';
		$this->local = file_exists($local) ? Configuration::load($local) : null;
	}
	# -------------------------------------------------------
	public static function instance(?string $plugin_path=null) : StatisticsViewerConfig {
		$plugin_path = rtrim($plugin_path ?: dirname(__DIR__), '/');
		return self::$instances[$plugin_path] ?? (self::$instances[$plugin_path] = new StatisticsViewerConfig($plugin_path));
	}
	# -------------------------------------------------------
	public function get(string $key) {
		if ($this->local && in_array($key, $this->local->getScalarKeys() ?: [], true)) { return $this->local->get($key); }
		return $this->base->get($key);
	}
	# -------------------------------------------------------
	public function enabled() : bool { return (bool)$this->get('enabled'); }
	# -------------------------------------------------------
	public function getList(string $key) : array {
		if ($this->local && in_array($key, $this->local->getListKeys() ?: [], true)) { return $this->local->getList($key) ?: []; }
		return is_array($list = $this->base->getList($key)) ? $list : [];
	}
	# -------------------------------------------------------
	public function getAssoc(string $key) : array {
		if ($this->local && in_array($key, $this->local->getAssocKeys() ?: [], true)) { return $this->local->getAssoc($key) ?: []; }
		return is_array($assoc = $this->base->getAssoc($key)) ? $assoc : [];
	}
	# -------------------------------------------------------
	/**
	 * Folders holding the report files, in reading order: the plugin's own, then the local one.
	 * A file of the local folder replaces the file of the same name shipped with the plugin.
	 */
	public function reportFolders() : array {
		$folders = [$this->path.'/'.trim((string)($this->get('reports_folder') ?: 'xml/SqlRequests'), '/')];
		$local = (string)($this->get('local_reports_folder') ?: 'conf/local/reports');
		$folders[] = ($local[0] === '/') ? rtrim($local, '/') : $this->path.'/'.trim($local, '/');
		return $folders;
	}
	# -------------------------------------------------------
}
