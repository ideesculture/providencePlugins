<?php
/**
 * contenants: containers (archaeological crates, archive boxes...) described as object records.
 * The container carries the storage location and what it holds follows it, in the background.
 * Containers are created in series from an operation or a fonds; an object or a set of objects is
 * put into a container from its record. Types and relationship types come from the configuration.
 */
class contenantsPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	/** @var bool the queue is already set to be worked through at the end of this request */
	private static $s_after_response = false;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Containers described as object records: creation in series, content, location followed by the content.');
		parent::__construct();
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('contenants')) { IdC::registerFile('contenants', $plugin_path.'/conf/contenants_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/contenants.conf overrides conf/contenants.conf key by key, "context" as a whole */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/contenants.conf');
		$local = file_exists($path.'/conf/local/contenants.conf') ? Configuration::load($path.'/conf/local/contenants.conf') : null;
		$scalar = fn($key) => ($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key);
		$list = fn($key) => ($local && is_array($v = $local->getList($key)) && sizeof($v)) ? $v : ($base->getList($key) ?: []);
		$assoc = fn($key) => ($local && is_array($v = $local->getAssoc($key)) && sizeof($v)) ? $v : ($base->getAssoc($key) ?: []);
		return $settings[$path] = [
			'enabled' => (bool)$scalar('enabled'),
			'container_types' => array_values(array_filter(array_map('strval', $list('container_types')), 'strlen')),
			'content_relationship' => (string)$scalar('content_relationship'), 'location_relationship' => (string)$scalar('location_relationship'),
			'dimension_container' => (string)$scalar('dimension_container'), 'dimension_elements' => $assoc('dimension_elements'),
			'spine_element' => (string)$scalar('spine_element'), 'spine_types' => array_map('strval', $list('spine_types')),
			'default_unit' => (string)($scalar('default_unit') ?: 'cm'),
			'models' => array_filter($assoc('models'), 'is_array'),
			'series_max' => (int)($scalar('series_max') ?: 500), 'series_immediate' => (int)($scalar('series_immediate') ?: 25), 'series_digits' => (int)($scalar('series_digits') ?: 3),
			'context' => array_filter($assoc('context'), 'is_array'),
			'queue_after_save' => (int)$scalar('queue_after_save'), 'queue_per_run' => (int)($scalar('queue_per_run') ?: 200),
			'max_locations' => (int)($scalar('max_locations') ?: 3000)
		];
	}
	# -------------------------------------------------------
	private function engine() : Contenants {
		require_once($this->ops_plugin_path.'/lib/Contenants.php');
		return new Contenants(self::settings($this->ops_plugin_path));
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	# What changes are watched: a container that moves, a record put into a container
	# -------------------------------------------------------
	/**
	 * Nothing is computed here: the container goes in the queue, its content is brought to its
	 * location after the response, or by the periodic task.
	 */
	private function flag($instance) : void {
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !($instance instanceof BaseModel) || !$instance->getPrimaryKey()) { return; }
		require_once($this->ops_plugin_path.'/lib/Contenants.php');
		if (Contenants::isWriting() || !Contenants::installed()) { return; }
		try {
			$o_engine = new Contenants($settings);
			$table = $instance->tableName();
			if ($table === 'ca_objects_x_storage_locations') {
				if ($o_engine->isContainer((int)$instance->get('object_id'))) { Contenants::push((int)$instance->get('object_id')); $this->afterResponse(); }
			} elseif ($table === 'ca_objects_x_objects') {
				if ((int)$instance->get('type_id') === $o_engine->contentTypeId()) { Contenants::push((int)$instance->get('object_right_id')); $this->afterResponse(); }
			} elseif ($table === 'ca_objects') {
				// a save of the container itself: its location may have been edited in its form
				if ($o_engine->isContainerType((int)$instance->get('type_id'))) { Contenants::push((int)$instance->getPrimaryKey()); $this->afterResponse(); }
			}
		} catch (Throwable $e) {
			caLogEvent('ERR', 'contenants: '.$e->getMessage(), 'contenantsPlugin::flag');
		}
	}
	# -------------------------------------------------------
	public function hookSaveItem(array $pa_params = []) { $this->flag($pa_params['instance'] ?? null); return $pa_params; }
	public function hookInsertItem(array $pa_params = []) { $this->flag($pa_params['instance'] ?? null); return $pa_params; }
	public function hookAfterBundleUpdate(array $pa_params = []) { $this->flag($pa_params['instance'] ?? null); return $pa_params; }
	# -------------------------------------------------------
	/**
	 * Works through the queue once the response has been sent, or at the end of a command-line run
	 * (the periodic task of another plugin may save a container after the queue of this one was emptied).
	 */
	private function afterResponse() : void {
		$settings = self::settings($this->ops_plugin_path);
		if (self::$s_after_response || (($limit = (int)$settings['queue_after_save']) <= 0)) { return; }
		self::$s_after_response = true;
		$path = $this->ops_plugin_path;
		register_shutdown_function(static function() use ($settings, $limit, $path) {
			try {
				if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
				ignore_user_abort(true);
				require_once($path.'/lib/Contenants.php');
				(new Contenants($settings))->runQueue($limit);
			} catch (Throwable $e) {
				caLogEvent('ERR', 'contenants: '.$e->getMessage(), 'contenantsPlugin::afterResponse');
			} finally {
				// another plugin may save the container again after this point (state recomputed after the response): the queue is then worked through once more
				self::$s_after_response = false;
			}
		});
	}
	# -------------------------------------------------------
	/** Background task: the series still being created, then the queue */
	public function hookPeriodicTask(&$pa_params) {
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled']) { return true; }
		try {
			require_once($this->ops_plugin_path.'/lib/Contenants.php');
			if (!Contenants::installed()) { Contenants::install(); }
			$o_engine = new Contenants($settings);
			$o_engine->runJobs($settings['queue_per_run']);
			$o_engine->runQueue($settings['queue_per_run']);
		} catch (Throwable $e) {
			caLogEvent('ERR', 'contenants: '.$e->getMessage(), 'contenantsPlugin::hookPeriodicTask');
		}
		return true;
	}
	# -------------------------------------------------------
	# Left column of the records
	# -------------------------------------------------------
	/** One line of the left column: a text, and one or several buttons [url, label, title] */
	private static function line(string $text, string $detail, array $buttons=[]) : string {
		$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
		$links = '';
		foreach ($buttons as $button) {
			$links .= "<a href='".$e($button[0])."' title='".$e($button[2] ?? '')."' style='padding:2px 8px;border-radius:3px;background:#1b6f7a;color:#fff;font-size:11px;text-decoration:none;'>".$e($button[1])."</a>";
		}
		return "<div class='contenants' style='display:flex;align-items:center;justify-content:space-between;gap:6px;margin:4px 0;padding:5px 8px;border:0;border-radius:3px;font-size:12px;line-height:1.3;'>"
			."<span>".$e($text).($detail !== '' ? " <span style='opacity:.7'>".$detail."</span>" : '')."</span>"
			.(($links !== '') ? "<span style='flex:none;display:flex;gap:4px;'>".$links."</span>" : '')
			."</div>";
	}
	# -------------------------------------------------------
	public function hookAppendToEditorInspector(array $pa_params = []) {
		$t_item = $pa_params['t_item'] ?? null;
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !($t_item instanceof BaseModel) || !($id = (int)$t_item->getPrimaryKey())) { return $pa_params; }
		if (!($o_request = $this->getRequest()) || !$o_request->isLoggedIn()) { return $pa_params; }
		$table = $t_item->tableName();
		if (!in_array($table, ['ca_objects', 'ca_collections', 'ca_object_lots', 'ca_sets'], true)) { return $pa_params; }
		$can_create = $o_request->user->canDoAction('can_create_contenants');
		$can_fill = $o_request->user->canDoAction('can_fill_contenants');
		$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
		$buf = ''; $buttons = [];
		try {
			$o_engine = $this->engine();
			if ($table === 'ca_objects') {
				$is_container = $o_engine->isContainerType((int)$t_item->get('type_id'));
				if ($is_container) {
					$held = sizeof($o_engine->contentIds($id));
					$buf .= self::line(IdC::_t('Holds'), '('.$e(IdC::_t('%1 record(s)', $held)).($o_engine->isQueued($id) ? ', '.$e(IdC::_t('update in progress')) : '').')',
						[[caNavUrl($o_request, 'contenants', 'Contenants', 'Contenu', ['id' => $id]), IdC::_t('See'), IdC::_t('What this container holds')]]);
				}
				foreach ($o_engine->containersOf($id) as $container) {
					$buf .= self::line(IdC::_t('In'), "<a href='".$e(caEditorUrl($o_request, 'ca_objects', (int)$container['object_id']))."'>".$e($container['idno'])."</a>");
				}
				if ($can_fill) { $buttons[] = [caNavUrl($o_request, 'contenants', 'Contenants', 'Ranger', ['id' => $id]), IdC::_t('Put away'), IdC::_t('Put into a container')]; }
			} elseif (($table === 'ca_sets') && $can_fill && ((int)$t_item->get('table_num') === (int)Datamodel::getTableNum('ca_objects'))) {
				$buttons[] = [caNavUrl($o_request, 'contenants', 'Contenants', 'Ranger', ['set' => $id]), IdC::_t('Put away'), IdC::_t('Put into a container')];
			}
			if ($can_create && in_array($table, ['ca_objects', 'ca_collections', 'ca_object_lots'], true) && $o_engine->isContext($t_item)) {
				$buttons[] = [caNavUrl($o_request, 'contenants', 'Contenants', 'Index', ['context_table' => $table, 'context_id' => $id]), IdC::_t('Create'), IdC::_t('Create containers in series')];
			}
			if (sizeof($buttons)) { $buf .= self::line(IdC::_t('Containers'), '', $buttons); }
		} catch (Throwable $e2) {
			caLogEvent('ERR', 'contenants: '.$e2->getMessage(), 'contenantsPlugin::hookAppendToEditorInspector');
			return $pa_params;
		}
		// added after what other plugins already put there
		if ($buf !== '') { $pa_params['caEditorInspectorAppend'] = (string)($pa_params['caEditorInspectorAppend'] ?? '').$buf; }
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Left column of the screens of the plugin (action Info of its controller) */
	public function hookRenderWidgets($pa_widgets_config) {
		if (!(self::settings($this->ops_plugin_path)['enabled'])) { return $pa_widgets_config; }
		$pa_widgets_config['contenantsInfo'] = [
			'domain' => ['module' => 'contenants', 'controller' => 'Contenants'],
			'handler' => ['module' => 'contenants', 'controller' => 'Contenants', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
	/** Entry "Contenants" of the shared menu "Outils" (created by the first plugin that needs it) */
	public function hookRenderMenuBar($pa_menu_bar) {
		if (!(self::settings($this->ops_plugin_path)['enabled']) || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn()) { return $pa_menu_bar; }
		if (!$o_request->user->canDoAction('can_create_contenants')) { return $pa_menu_bar; }
		// The menu shared by the plugins is created by the first one that needs it
		if (!isset($pa_menu_bar['idc_tools'])) { $pa_menu_bar['idc_tools'] = ['displayName' => IdC::_t('Tools'), 'navigation' => []]; }
		if (!is_array($pa_menu_bar['idc_tools']['navigation'] ?? null)) { $pa_menu_bar['idc_tools']['navigation'] = []; }
		$pa_menu_bar['idc_tools']['navigation']['contenants'] = [
			'displayName' => IdC::_t('Containers'),
			'default' => ['module' => 'contenants', 'controller' => 'Contenants', 'action' => 'Index']
		];
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_create_contenants' => ['label' => IdC::_t('Can create containers'), 'description' => IdC::_t('User can create containers in series.')],
			'can_fill_contenants' => ['label' => IdC::_t('Can put records into containers'), 'description' => IdC::_t('User can put objects into a container and take them out, on the records they may edit.')]
		];
	}
	# -------------------------------------------------------
}
