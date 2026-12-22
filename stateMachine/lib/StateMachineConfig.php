<?php
/**
 * Settings of the plugin and definitions of its machines.
 *
 * conf/local/stateMachine.conf overrides conf/stateMachine.conf key by key. A machine file found in
 * conf/local/machines/ replaces, as a whole, the file of the same name in conf/machines/.
 *
 * Nothing here touches the models: the class is used while CollectiveAccess loads its plugins.
 */
class StateMachineConfig {
	# -------------------------------------------------------
	/** @var string */
	private $path;
	/** @var Configuration */
	private $base;
	/** @var Configuration|null */
	private $local;
	/** @var array|null machine definitions keyed by code */
	private $machines = null;
	/** @var StateMachineConfig[] one instance per plugin path */
	private static $instances = [];
	# -------------------------------------------------------
	public function __construct(string $plugin_path) {
		$this->path = rtrim($plugin_path, '/');
		$this->base = Configuration::load($this->path.'/conf/stateMachine.conf');
		$local = $this->path.'/conf/local/stateMachine.conf';
		$this->local = file_exists($local) ? Configuration::load($local) : null;
	}
	# -------------------------------------------------------
	public static function instance(?string $plugin_path=null) : StateMachineConfig {
		$plugin_path = $plugin_path ?: dirname(__DIR__);
		return self::$instances[$plugin_path] ?? (self::$instances[$plugin_path] = new StateMachineConfig($plugin_path));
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
	public function enabled() : bool {
		return (bool)$this->get('enabled');
	}
	# -------------------------------------------------------
	/** File a machine is read from, null when there is none */
	public function machineFile(string $code) : ?string {
		if (!preg_match('/^[a-z0-9_]+$/i', $code)) { return null; }
		foreach(['/conf/local/machines/', '/conf/machines/'] as $dir) {
			if (file_exists($file = $this->path.$dir.'stateMachine_'.$code.'.conf')) { return $file; }
		}
		return null;
	}
	# -------------------------------------------------------
	/**
	 * Definitions of the machines, keyed by code. Each is the content of its file, normalised:
	 * states and transitions always arrays, each transition with its 'from' as a list.
	 */
	public function machines() : array {
		if (is_array($this->machines)) { return $this->machines; }
		$this->machines = [];
		foreach($this->getList('machines') as $code) {
			if (!($file = $this->machineFile((string)$code))) { continue; }
			$o_conf = Configuration::load($file);
			$machine = [
				'code' => (string)$code,
				'file' => $file,
				'label' => (string)($o_conf->get('label') ?: $code),
				'table' => (string)$o_conf->get('table'),
				'types' => $o_conf->getList('types') ?: [],
				'status_element' => (string)$o_conf->get('status_element'),
				'initial' => (string)$o_conf->get('initial'),
				'kind' => (string)($o_conf->get('kind') ?: 'rules'),
				'layout' => (string)($o_conf->get('layout') ?: 'trunk'),
				'policy' => (string)$o_conf->get('policy'),
				'outputs' => $o_conf->getAssoc('outputs') ?: [],
				'rules' => $o_conf->getAssoc('rules') ?: [],
				'states' => [],
				'transitions' => [],
				'watch' => $o_conf->getAssoc('watch') ?: []
			];
			if (!$machine['table'] || !$machine['status_element']) { continue; }
			foreach($o_conf->getAssoc('states') ?: [] as $state => $info) {
				$machine['states'][(string)$state] = is_array($info) ? $info : [];
			}
			foreach($o_conf->getAssoc('transitions') ?: [] as $t_code => $t) {
				if (!is_array($t) || !isset($t['to']) || !isset($machine['states'][(string)$t['to']])) { continue; }
				$from = $t['from'] ?? array_keys($machine['states']);
				$t['from'] = array_values(array_filter(is_array($from) ? $from : [$from], fn($s) => isset($machine['states'][(string)$s])));
				$t['when'] = is_array($t['when'] ?? null) ? $t['when'] : [];
				$machine['transitions'][(string)$t_code] = $t;
			}
			$this->machines[(string)$code] = $machine;
		}
		return $this->machines;
	}
	# -------------------------------------------------------
	public function machine(string $code) : ?array {
		return $this->machines()[$code] ?? null;
	}
	# -------------------------------------------------------
	/** States of the normal path, in order: those that are not exits */
	public static function trunk(array $machine) : array {
		return array_keys(array_filter($machine['states'], fn($s) => empty($s['exit'])));
	}
	# -------------------------------------------------------
	/** Tables the hooks have to look at: those of the machines and those they watch */
	public function concernedTables() : array {
		$tables = [];
		foreach($this->machines() as $machine) {
			$tables[$machine['table']] = true;
			foreach($machine['watch'] as $watch) {
				if (is_array($watch) && !empty($watch['table'])) { $tables[(string)$watch['table']] = true; }
			}
		}
		return array_keys($tables);
	}
	# -------------------------------------------------------
	/** Signature of a machine file, used as a cache key for what is drawn from it */
	public function signature(array $machine) : string {
		return md5($machine['code'].'|'.@filemtime($machine['file']).'|'.@filesize($machine['file']));
	}
	# -------------------------------------------------------
}
