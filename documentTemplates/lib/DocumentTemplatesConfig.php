<?php
/**
 * Settings of the plugin. conf/local/documentTemplates.conf overrides conf/documentTemplates.conf key
 * by key. Nothing here touches the models: the class is used while CollectiveAccess loads its plugins.
 */
class DocumentTemplatesConfig {
	# -------------------------------------------------------
	/** @var Configuration */
	private $base;
	/** @var Configuration|null */
	private $local;
	/** @var DocumentTemplatesConfig[] one instance per plugin path */
	private static $instances = [];
	# -------------------------------------------------------
	public function __construct(string $plugin_path) {
		$path = rtrim($plugin_path, '/');
		$this->base = Configuration::load($path.'/conf/documentTemplates.conf');
		$local = $path.'/conf/local/documentTemplates.conf';
		$this->local = file_exists($local) ? Configuration::load($local) : null;
	}
	# -------------------------------------------------------
	public static function instance(?string $plugin_path=null) : DocumentTemplatesConfig {
		$plugin_path = $plugin_path ?: dirname(__DIR__);
		return self::$instances[$plugin_path] ?? (self::$instances[$plugin_path] = new DocumentTemplatesConfig($plugin_path));
	}
	# -------------------------------------------------------
	public function get(string $key) {
		if ($this->local && in_array($key, $this->local->getScalarKeys() ?: [], true)) { return $this->local->get($key); }
		return $this->base->get($key);
	}
	# -------------------------------------------------------
	public function enabled() : bool {
		return (bool)$this->get('enabled');
	}
	# -------------------------------------------------------
	/** Directory the documents are built in; created when missing */
	public function workDirectory() : string {
		$dir = __CA_APP_DIR__.'/tmp/documentTemplates';
		if (!is_dir($dir)) { @mkdir($dir, 0770, true); }
		return $dir;
	}
	# -------------------------------------------------------
}
