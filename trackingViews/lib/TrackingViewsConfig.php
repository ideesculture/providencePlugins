<?php
/**
 * Settings of the plugin. conf/local/trackingViews.conf overrides conf/trackingViews.conf key by key;
 * the key "views" is replaced as a whole. Nothing here touches the models.
 */
class TrackingViewsConfig {
	# -------------------------------------------------------
	private $base;
	private $local;
	private static $instances = [];
	# -------------------------------------------------------
	public function __construct(string $plugin_path) {
		$path = rtrim($plugin_path, '/');
		$this->base = Configuration::load($path.'/conf/trackingViews.conf');
		$local = $path.'/conf/local/trackingViews.conf';
		$this->local = file_exists($local) ? Configuration::load($local) : null;
	}
	# -------------------------------------------------------
	public static function instance(?string $plugin_path=null) : TrackingViewsConfig {
		$plugin_path = $plugin_path ?: dirname(__DIR__);
		return self::$instances[$plugin_path] ?? (self::$instances[$plugin_path] = new TrackingViewsConfig($plugin_path));
	}
	# -------------------------------------------------------
	public function get(string $key) {
		if ($this->local && in_array($key, $this->local->getScalarKeys() ?: [], true)) { return $this->local->get($key); }
		return $this->base->get($key);
	}
	# -------------------------------------------------------
	public function enabled() : bool { return (bool)$this->get('enabled'); }
	# -------------------------------------------------------
	/** A list setting: the local file replaces the list as a whole when it holds one */
	public function getList(string $key) : array {
		if ($this->local && is_array($list = $this->local->getList($key)) && sizeof($list)) { return $list; }
		return is_array($list = $this->base->getList($key)) ? $list : [];
	}
	# -------------------------------------------------------
	public function views() : array {
		if ($this->local && is_array($v = $this->local->getAssoc('views')) && sizeof($v)) { return $v; }
		return is_array($v = $this->base->getAssoc('views')) ? $v : [];
	}
	# -------------------------------------------------------
}
