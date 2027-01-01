<?php
/**
 * Settings of SimpleZ3950: conf/SimpleZ3950.conf, with conf/local/SimpleZ3950.conf read over it.
 *
 * The local file only has to hold what differs from the delivered one:
 *  - a simple key of the local file replaces the delivered one;
 *  - servers and sru_servers are merged server by server, and each server key by key (a local file may
 *    change the preview of one delivered server and nothing else); "enabled = 0" in a server hides it;
 *  - mappings is merged format by format: a format written locally replaces the delivered one as a whole
 *    (a mapping follows the data model of the instance, rules of two models are not to be mixed);
 *  - any other block or list written locally replaces the delivered one.
 */
class SimpleZ3950Settings {
	# -------------------------------------------------------
	const ACTION = 'can_use_simple_z3950_plugin';
	private $shipped;
	private $local = null;
	private static $instances = [];
	# -------------------------------------------------------
	public static function load(string $plugin_path) : SimpleZ3950Settings {
		if (!isset(self::$instances[$plugin_path])) { self::$instances[$plugin_path] = new SimpleZ3950Settings($plugin_path); }
		return self::$instances[$plugin_path];
	}
	# -------------------------------------------------------
	private function __construct(string $plugin_path) {
		$this->shipped = Configuration::load($plugin_path.'/conf/SimpleZ3950.conf');
		if (is_readable($plugin_path.'/conf/local/SimpleZ3950.conf')) { $this->local = Configuration::load($plugin_path.'/conf/local/SimpleZ3950.conf'); }
	}
	# -------------------------------------------------------
	/** True when the local file holds the key (Configuration::exists() fails on a file without scalar values) */
	private function localHas(string $key) : bool {
		if (!$this->local) { return false; }
		$value = $this->local->get($key);
		return ($value !== null) && ($value !== false);
	}
	# -------------------------------------------------------
	/** A simple value: the local one when the local file has the key */
	public function get(string $key) {
		if ($this->localHas($key)) { return $this->local->get($key); }
		return $this->shipped->get($key);
	}
	# -------------------------------------------------------
	/**
	 * Address of the scan-books application (reading of the bar code of a book with a phone), or '' when the link
	 * is off. Off by default: "scan_books_enabled = 1" and "scan_books_url" (a path on the same server, or a full
	 * http(s) address) turn it on.
	 */
	public function scanBooksUrl() : string {
		if (!(bool)$this->get('scan_books_enabled')) { return ''; }
		$url = trim((string)$this->get('scan_books_url'));
		return preg_match('~^(/(?!/)|https?://)[^\s"\'<>]*$~i', $url) ? $url : '';
	}

	/** A list: the local one when the local file has the key */
	public function getList(string $key) : array {
		$list = ($this->localHas($key)) ? $this->local->getList($key) : $this->shipped->getList($key);
		return is_array($list) ? $list : [];
	}
	# -------------------------------------------------------
	/** A block, merged as said at the top of this file */
	public function getAssoc(string $key) : array {
		$shipped = $this->shipped->getAssoc($key); if (!is_array($shipped)) { $shipped = []; }
		$local = ($this->localHas($key)) ? $this->local->getAssoc($key) : null;
		if (!is_array($local)) { $local = null; }
		if (in_array($key, ['servers', 'sru_servers'], true)) {
			$out = $shipped;
			foreach (($local ?? []) as $code => $server) {
				if (!is_array($server)) { continue; }
				$out[$code] = (isset($out[$code]) && is_array($out[$code])) ? array_merge($out[$code], $server) : $server;
			}
			return array_filter($out, fn($server) => is_array($server) && (!array_key_exists('enabled', $server) || (bool)$server['enabled']));
		}
		if ($key === 'mappings') { return ($local === null) ? $shipped : array_merge($shipped, $local); }
		return ($local === null) ? $shipped : $local;
	}
	# -------------------------------------------------------
	/**
	 * May this user use the plugin? Key "access":
	 *   right     only the users whose role holds the action can_use_simple_z3950_plugin
	 *   everyone  every logged in user
	 *   auto      (default) as "right" once at least one role of the base holds the action; until then every
	 *             logged in user, so that an instance where the action was never given keeps the function
	 *             after an update
	 */
	public function allowed($request) : bool {
		if (!(bool)$this->get('enabled') || !$request || !$request->isLoggedIn()) { return false; }
		$mode = strtolower(trim((string)$this->get('access')));
		if ($mode === 'everyone') { return true; }
		if ($request->user->canDoAction(self::ACTION)) { return true; }
		return ($mode !== 'right') && !self::actionIsGiven();
	}
	# -------------------------------------------------------
	/** True when at least one role of the base holds the action of the plugin */
	public static function actionIsGiven() : bool {
		static $given = null;
		if ($given !== null) { return $given; }
		$given = false;
		$qr = (new Db())->query("SELECT vars FROM ca_user_roles");
		while ($qr->nextRow()) {
			$vars = $qr->getVars('vars');
			if (is_array($vars) && is_array($vars['actions'] ?? null) && in_array(self::ACTION, $vars['actions'], true)) { $given = true; break; }
		}
		return $given;
	}
	# -------------------------------------------------------
}
