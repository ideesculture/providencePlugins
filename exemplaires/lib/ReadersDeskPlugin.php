<?php
/**
 * Stands in front of the stock lending desk.
 *  - An account that was closed (a reader removed from the file) or disabled borrows nothing: the stock desk
 *    does not propose a closed account, but still accepts it by its address, and proposes a disabled one.
 *  - When the loans of a reader are opened, what the desk should know about that reader (blocked,
 *    subscription ended, limit reached) is shown as a warning; that never refuses the loan.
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
			if (!$o_request || (strtolower(trim((string)$o_request->getModulePath(), '/')) !== 'library') || (strtolower((string)$o_request->getController()) !== 'checkout')) { return; }
			$action = strtolower((string)$o_request->getAction());
			if (!in_array($action, ['items', 'getobjectinfo', 'savetransaction'], true)) { return; }
			if (!($user_id = (int)$o_request->getParameter('user_id', pInteger))) { return; }
			exemplairesPlugin::loadTranslations($this->plugin_path);
			$t_user = new ca_users($user_id);
			if (!$t_user->getPrimaryKey() || ((int)$t_user->get('userclass') === 255) || !(int)$t_user->get('active')) {
				$message = IdC::_t('The account of this reader is closed or disabled: nothing can be lent to it.');
				if ($action === 'items') {
					(new NotificationManager($o_request))->addNotification($message, __NOTIFICATION_TYPE_ERROR__);
					$this->getResponse()->setRedirect(caNavUrl($o_request, 'library', 'CheckOut', 'Index'));
				} else {
					// the desk reads its answers as JSON: the refusal is told in the form it shows
					$this->getResponse()->setContentType('application/json');
					$this->getResponse()->addContent(json_encode(['status' => 'ERR', 'errors' => [$message], 'checkouts' => [], 'reservations' => [], 'message' => $message]));
				}
				return ['dont_dispatch' => true];
			}
			if (($action !== 'items') || !exemplairesPlugin::settings($this->plugin_path)['reader_warn_at_checkout']) { return; }
			require_once($this->plugin_path.'/lib/Readers.php');
			$warnings = (new Readers(exemplairesPlugin::settings($this->plugin_path)))->warnings($user_id);
			if (sizeof($warnings)) { (new NotificationManager($o_request))->addNotification(join(' ', $warnings), __NOTIFICATION_TYPE_WARNING__); }
		} catch (Throwable $e) {
			caLogEvent('ERR', 'exemplaires: '.$e->getMessage(), 'ReadersDeskPlugin::preDispatch');
		}
	}
	# -------------------------------------------------------
}
