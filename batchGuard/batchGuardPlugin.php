<?php
/**
 * batchGuard: a right of its own for changing the type of a whole selection of records.
 * CollectiveAccess has one right (can_change_type_<table>) for both the type of one record and the
 * type of every record of a set; this plugin asks for can_batch_change_type on top of it for the
 * second case, so that a role can keep the first without the second.
 */
require_once(__CA_LIB_DIR__.'/Controller/AppController/AppControllerPlugin.php');

class batchGuardPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('A right of its own for changing the type of a whole selection of records.');
		parent::__construct();
	}
	# -------------------------------------------------------
	/**
	 * The application controller does not exist yet when plugins are built. This hook is the one
	 * index.php calls on every web request once the controller exists and before the request is
	 * dispatched: the guard is registered from here. Nothing is added to the security policy.
	 */
	public function hookAddDomainSecurityPolicy($pa_params=null) {
		static $registered = false;
		if (!$registered && (php_sapi_name() !== 'cli') && self::enabled($this->ops_plugin_path) && class_exists('AppController', false) && AppController::instanceExists()) {
			$registered = true;
			AppController::getInstance()->registerPlugin(new batchGuardDispatchPlugin());
		}
		// a hook that returns an empty value stops the chain: the plugins loaded after this one would never be called
		return is_array($pa_params) ? $pa_params : true;
	}
	# -------------------------------------------------------
	/** conf/local/batchGuard.conf overrides conf/batchGuard.conf */
	public static function enabled(?string $plugin_path=null) : bool {
		$path = rtrim($plugin_path ?: __DIR__, '/');
		$local = file_exists($path.'/conf/local/batchGuard.conf') ? Configuration::load($path.'/conf/local/batchGuard.conf') : null;
		if ($local && in_array('enabled', $local->getScalarKeys() ?: [], true)) { return (bool)$local->get('enabled'); }
		return (bool)Configuration::load($path.'/conf/batchGuard.conf')->get('enabled');
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('batchGuard')) { IdC::registerFile('batchGuard', $plugin_path.'/conf/batchGuard_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::enabled($this->ops_plugin_path)];
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_batch_change_type' => [
				'label' => IdC::_t('Can change the type of a selection of records'),
				'description' => IdC::_t('User can set the type of every record of a set at once. Without this right, the type is changed one record at a time.')
			]
		];
	}
	# -------------------------------------------------------
}

/**
 * Stops the request that changes the type of a selection when the user lacks the right
 */
class batchGuardDispatchPlugin extends AppControllerPlugin {
	# -------------------------------------------------------
	public function preDispatch() {
		$o_request = $this->getRequest();
		if (!$o_request) { return; }
		if ((strtolower(trim((string)$o_request->getModulePath(), '/')) !== 'batch') || (strtolower((string)$o_request->getController()) !== 'editor') || (strtolower((string)$o_request->getAction()) !== 'changetype')) { return; }
		if ($o_request->isLoggedIn() && $o_request->user->canDoAction('can_batch_change_type')) { return; }
		batchGuardPlugin::loadTranslations(__DIR__);
		throw new ApplicationException(IdC::_t('Your access rights do not allow changing the type of a whole selection of records.'), 403);
	}
	# -------------------------------------------------------
}
