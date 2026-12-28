<?php
/**
 * Stands in front of the stock lending desk: when the loans of a reader are opened (library/CheckOut/Items),
 * what the desk should know about that reader is shown as a warning. Nothing is refused.
 */
class ReadersDeskPlugin extends AppControllerPlugin {
	# -------------------------------------------------------
	private $plugin_path;
	# -------------------------------------------------------
	public function __construct(string $plugin_path) { $this->plugin_path = $plugin_path; }
	# -------------------------------------------------------
	public function preDispatch() {
		try {
			$o_request = $this->getRequest();
			if (!$o_request || (strtolower(trim((string)$o_request->getModulePath(), '/')) !== 'library') || (strtolower((string)$o_request->getController()) !== 'checkout') || (strtolower((string)$o_request->getAction()) !== 'items')) { return; }
			if (!($user_id = (int)$o_request->getParameter('user_id', pInteger))) { return; }
			require_once($this->plugin_path.'/lib/Readers.php');
			exemplairesPlugin::loadTranslations($this->plugin_path);
			$warnings = (new Readers(exemplairesPlugin::settings($this->plugin_path)))->warnings($user_id, true);
			if (sizeof($warnings)) { (new NotificationManager($o_request))->addNotification(join(' ', $warnings), __NOTIFICATION_TYPE_WARNING__); }
		} catch (Throwable $e) {
			caLogEvent('ERR', 'exemplaires: '.$e->getMessage(), 'ReadersDeskPlugin::preDispatch');
		}
	}
	# -------------------------------------------------------
}
