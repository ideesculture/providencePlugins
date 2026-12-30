<?php
/**
 * trackingViews: follow-up views of the registrar (works not returned, late returns, condition reports
 * to do, workload of each conservator...), declared in the configuration.
 */
require_once(__DIR__.'/lib/TrackingViewsConfig.php');
require_once(__DIR__.'/lib/TrackingViewsEngine.php');

class trackingViewsPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	/** @var TrackingViewsConfig */
	private $opo_config;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->description = _t('Follow-up views of the registrar: works not returned, late returns, condition reports to do.');
		parent::__construct();
		$this->opo_config = TrackingViewsConfig::instance($ps_plugin_path);
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('trackingViews')) { IdC::registerFile('trackingViews', $plugin_path.'/conf/trackingViews_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => $this->opo_config->enabled()];
	}
	# -------------------------------------------------------
	public function hookRenderMenuBar($pa_menu_bar) {
		if (!$this->opo_config->enabled() || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_use_tracking_views')) { return $pa_menu_bar; }
		$menu = (string)($this->opo_config->get('menu') ?: 'idc_tools');
		// The menu shared by the plugins is created by the first one that needs it
		if (!isset($pa_menu_bar[$menu])) { $pa_menu_bar[$menu] = ['displayName' => (string)($this->opo_config->get('menu_label') ?: IdC::_t('Tools')), 'navigation' => []]; }
		if (!is_array($pa_menu_bar[$menu]['navigation'] ?? null)) { $pa_menu_bar[$menu]['navigation'] = []; }
		$pa_menu_bar[$menu]['navigation']['trackingViews'] = [
			'displayName' => IdC::_t('Follow-up'),
			'default' => ['module' => 'trackingViews', 'controller' => 'Views', 'action' => 'Index']
		];
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	/**
	 * Late rows of the views named in "alert_views" are written, once each, to the notification inbox
	 * of the members of the groups named in "alert_user_groups". Unlike the date alerts of
	 * CollectiveAccess, a view knows whether the loan has come back or the date is missing.
	 */
	public function hookPeriodicTask(&$pa_params) {
		if (!$this->opo_config->enabled()) { return true; }
		try {
			self::notifyLateRows($this->opo_config);
		} catch (Throwable $e) {
			caLogEvent('ERR', 'trackingViews: '.$e->getMessage(), 'trackingViewsPlugin::hookPeriodicTask');
		}
		return true;
	}
	# -------------------------------------------------------
	const ALERT_VAR = 'trackingViews_alerts_last_run';
	# -------------------------------------------------------
	/** One pass of the alerts; returns the number of notifications written. $force skips the waiting time. */
	public static function notifyLateRows(TrackingViewsConfig $config, bool $force=false) : int {
		$views = array_values(array_filter($config->getList('alert_views'), 'strlen'));
		$groups = array_values(array_filter($config->getList('alert_user_groups'), 'strlen'));
		if (!sizeof($views) || !sizeof($groups)) { return 0; }
		$o_vars = new ApplicationVars();
		$every = max(1, (int)($config->get('alert_every_hours') ?: 6)) * 3600;
		if (!$force && ((int)$o_vars->getVar(self::ALERT_VAR) > (time() - $every))) { return 0; }
		$o_vars->setVar(self::ALERT_VAR, time()); $o_vars->save();

		require_once(__DIR__.'/lib/TrackingViewsEngine.php');
		require_once(__CA_MODELS_DIR__.'/ca_notifications.php');
		// who receives: the members of the groups, once each
		$recipients = [];
		foreach($groups as $code) {
			$t_group = new ca_user_groups();
			if (!$t_group->load(['code' => $code])) { continue; }
			foreach(($t_group->getGroupUsers() ?: []) as $member) { $recipients[(int)$member['user_id']] = true; }
		}
		if (!sizeof($recipients)) { return 0; }
		$all_views = $config->views();
		$written = 0;
		// one engine per recipient: a view only lists the record types that user may read
		foreach(array_keys($recipients) as $user_id) {
			$t_user = new ca_users($user_id);
			if (!$t_user->getPrimaryKey() || !$t_user->get('active')) { continue; }
			$o_engine = new TrackingViewsEngine($all_views, $t_user);
			foreach($views as $code) {
				if (!isset($all_views[$code]) || !($table = $o_engine->table($code, (int)($config->get('max_rows') ?: 300)))) { continue; }
				foreach($table['lines'] as $line) {
					if (empty($line['late'])) { continue; }
					// the key of a notification is 32 characters at most
					$key = md5('trackingViews|'.$code.'|'.$line['table'].'|'.$line['id'].'|'.(string)($line['related_table'] ?? '').'|'.(string)($line['related_id'] ?? '').'|'.(string)$line['due']);
					if ($t_user->notificationExists(__CA_NOTIFICATION_TYPE_GENERIC__, $key)) { continue; }
					$message = IdC::_t('%1: %2', (string)($all_views[$code]['label'] ?? $code), join(' · ', array_filter($line['cells'], 'strlen')));
					if (!is_null($line['days'])) { $message .= ' ('.IdC::_t('%1 day(s) late', (int)$line['days']).')'; }
					if ($t_user->addNotification(__CA_NOTIFICATION_TYPE_GENERIC__, $message, false, ['key' => $key, 'datetime' => date('Y-m-d H:i:s')])) { $written++; }	// a dated notification: the default ("now", translated) is not understood outside a web request
				}
			}
		}
		return $written;
	}
	# -------------------------------------------------------
	/** Left column of the screens of the plugin: figures and the next due dates (ViewsController::Info) */
	public function hookRenderWidgets($pa_widgets_config) {
		if (!$this->opo_config->enabled()) { return $pa_widgets_config; }
		$pa_widgets_config['trackingViewsInfo'] = [
			'domain' => ['module' => 'trackingViews', 'controller' => 'Views'],
			'handler' => ['module' => 'trackingViews', 'controller' => 'Views', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_use_tracking_views' => [
				'label' => IdC::_t('Can use the follow-up views'),
				'description' => IdC::_t('User can open the follow-up views (works not returned, late returns, condition reports to do...) and export them.')
			]
		];
	}
	# -------------------------------------------------------
}
