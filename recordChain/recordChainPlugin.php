<?php
/**
 * recordChain: from a record, a button creates the next records of the process, already linked and
 * prefilled: from a loan or an exhibition, the condition reports of every object, one per object.
 * Which record leads to which is declared in the configuration; no type is written in the code.
 */
require_once(__DIR__.'/lib/RecordChain.php');

/**
 * Settings of the plugin: the base file, and the local one for the keys it holds
 */
class RecordChainConfig {
	# -------------------------------------------------------
	private $base;
	private $local;
	# -------------------------------------------------------
	public function __construct(string $plugin_path) {
		$this->base = Configuration::load($plugin_path.'/conf/recordChain.conf');
		$this->local = file_exists($plugin_path.'/conf/local/recordChain.conf') ? Configuration::load($plugin_path.'/conf/local/recordChain.conf') : null;
	}
	# -------------------------------------------------------
	public function get(string $key) {
		if ($this->local && in_array($key, $this->local->getScalarKeys() ?: [], true)) { return $this->local->get($key); }
		return $this->base->get($key);
	}
	# -------------------------------------------------------
	public function getAssoc(string $key) : array {
		if ($this->local && is_array($v = $this->local->getAssoc($key)) && sizeof($v)) { return $v; }
		return is_array($v = $this->base->getAssoc($key)) ? $v : [];
	}
	# -------------------------------------------------------
}

class recordChainPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	/** Texts of the buttons and messages, by code */
	const MESSAGES = [
		'inspector_title' => 'Records to create',
		'create' => 'Create',
		'done' => 'done',
		'to_create_one' => '1 to create',
		'to_create_many' => '%1 to create',
		'nothing_to_create' => 'nothing to create',
		'created' => '%1: %2 record(s) created',
		'nothing_created' => '%1: nothing to create',
		'too_many' => '%1 records would be created, more than the %2 allowed at once'
	];
	# -------------------------------------------------------
	/** @var Configuration */
	private $opo_config;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->description = _t('Creates the next records of a process from a record, linked and prefilled (for instance one condition report per object of a loan).');
		parent::__construct();
		$this->opo_config = self::loadConfig($ps_plugin_path);
	}
	# -------------------------------------------------------
	/** conf/local/recordChain.conf overrides conf/recordChain.conf key by key ("chains" and "messages" as a whole) */
	public static function loadConfig(string $plugin_path) : RecordChainConfig {
		return new RecordChainConfig($plugin_path);
	}
	# -------------------------------------------------------
	/** Text of a message of the configuration, with its %1, %2… replaced */
	public static function message($config, string $key, ...$args) : string {
		self::loadTranslations(__DIR__);
		$messages = $config->getAssoc('messages');
		// a text of the "messages" key of the configuration wins; otherwise the text of the plugin, translated
		if (strlen($text = (string)($messages[$key] ?? ''))) {
			foreach($args as $i => $arg) { $text = str_replace('%'.($i + 1), (string)$arg, $text); }
			return $text;
		}
		return isset(self::MESSAGES[$key]) ? IdC::_t(self::MESSAGES[$key], ...$args) : $key;
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('recordChain')) { IdC::registerFile('recordChain', $plugin_path.'/conf/recordChain_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return [
			'description' => $this->getDescription(),
			'errors' => [],
			'warnings' => [],
			'available' => (bool)$this->opo_config->get('enabled')
		];
	}
	# -------------------------------------------------------
	/** A record saved by hand is filed with its origin when there is only one possible (see auto_origins) */
	public function hookSaveItem(array $pa_params = []) {
		try {
			if (!(bool)$this->opo_config->get('enabled') || (PHP_SAPI === 'cli')) { return $pa_params; }
			$t_item = $pa_params['instance'] ?? null;
			if (!($t_item instanceof BaseModel) || !$t_item->getPrimaryKey() || !method_exists($t_item, 'getTypeCode')) { return $pa_params; }
			foreach($this->opo_config->getAssoc('auto_origins') as $rule) {
				if (!is_array($rule) || ((string)($rule['table'] ?? '') !== $t_item->tableName()) || ((string)($rule['type'] ?? '') !== (string)$t_item->getTypeCode())) { continue; }
				$found = self::originsFor($t_item, $rule);
				if ($found === null) { continue; }
				self::loadTranslations(__DIR__);
				$o_notification = ($o_request = $this->getRequest()) ? new NotificationManager($o_request) : null;
				if (sizeof($found) === 1) {
					$origin_table = (string)$rule['origin_table']; $origin_id = (int)array_key_first($found);
					$t_item->addRelationship($origin_table, $origin_id, (string)$rule['origin_relationship']);
					if (!$t_item->numErrors() && $o_notification) { $o_notification->addNotification(IdC::_t('This record was linked to %1.', reset($found)), __NOTIFICATION_TYPE_INFO__); }
				} elseif ((sizeof($found) > 1) && $o_notification) {
					$o_notification->addNotification(IdC::_t('Several files in progress concern the object of this record (%1): link the right one by hand.', join(', ', $found)), __NOTIFICATION_TYPE_WARNING__);
				}
			}
		} catch (Throwable $e) {
			caLogEvent('ERR', 'recordChain: '.$e->getMessage(), 'recordChainPlugin::hookSaveItem');
		}
		return $pa_params;
	}
	# -------------------------------------------------------
	/**
	 * Origins in progress a record could be filed with: [id => "title (number)"]. Null when the rule does not
	 * apply to the record (other value, no object, already linked to an origin of that table).
	 */
	private static function originsFor(BaseModel $t_item, array $rule) : ?array {
		$table = $t_item->tableName(); $origin_table = (string)($rule['origin_table'] ?? '');
		$element = (string)($rule['element'] ?? ''); $values = array_values(array_filter(array_map('strval', (array)($rule['values'] ?? [])), 'strlen'));
		if (!($t_origin = Datamodel::getInstance($origin_table, true)) || ($element === '') || !ca_metadata_elements::getElementID($element)) { return null; }
		if (!sizeof(array_intersect((array)$t_item->get("{$table}.{$element}", ['returnAsArray' => true, 'convertCodesToIdno' => true]), $values))) { return null; }
		$linked = $t_item->getRelatedItems($origin_table, ['returnAs' => 'ids']);
		if (is_array($linked) && sizeof($linked)) { return null; }
		$options = ['returnAs' => 'ids'];
		if (sizeof($through = array_values(array_filter((array)($rule['object_relationship'] ?? []), 'strlen')))) { $options['restrictToRelationshipTypes'] = $through; }
		$object_ids = $t_item->getRelatedItems('ca_objects', $options);
		if (!is_array($object_ids) || !sizeof($object_ids)) { return null; }
		$status = (string)($rule['origin_status_element'] ?? ''); $statuses = array_values(array_filter(array_map('strval', (array)($rule['origin_statuses'] ?? [])), 'strlen'));
		$options = ['returnAs' => 'ids'];
		if (sizeof($through = array_values(array_filter((array)($rule['objects_through'] ?? []), 'strlen')))) { $options['restrictToRelationshipTypes'] = $through; }
		if (sizeof($types = array_values(array_filter((array)($rule['origin_types'] ?? []), 'strlen')))) { $options['restrictToTypes'] = $types; }
		$found = [];
		foreach($object_ids as $object_id) {
			$t_object = new ca_objects((int)$object_id);
			foreach((array)$t_object->getRelatedItems($origin_table, $options) as $origin_id) {
				if (isset($found[(int)$origin_id]) || !$t_origin->load((int)$origin_id)) { continue; }
				if (($status !== '') && sizeof($statuses) && !sizeof(array_intersect((array)$t_origin->get("{$origin_table}.{$status}", ['returnAsArray' => true, 'convertCodesToIdno' => true]), $statuses))) { continue; }
				$found[(int)$origin_id] = trim((string)$t_origin->getLabelForDisplay().' ('.(string)$t_origin->get("{$origin_table}.idno").')');
			}
		}
		return $found;
	}
	# -------------------------------------------------------
	/** One button per chain that starts from the record shown, with what a press would create */
	public function hookAppendToEditorInspector(array $pa_params = []) {
		if (!(bool)$this->opo_config->get('enabled')) { return $pa_params; }
		$t_item = $pa_params['t_item'] ?? null;
		$o_request = $this->getRequest();
		if (!$t_item || !$t_item->getPrimaryKey() || !$o_request || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_use_record_chains')) { return $pa_params; }

		$o_chain = new RecordChain($this->opo_config);
		$chains = $o_chain->chainsFor($t_item, $o_request->user);	// only what the user may create
		if (!sizeof($chains)) { return $pa_params; }

		$buf = (string)($pa_params['caEditorInspectorAppend'] ?? '');
		// folded by default: one line with the number of records still to create, the buttons one click away
		$inner = ''; $pending = 0;
		foreach($chains as $code => $chain) {
			$plan = $o_chain->plan($t_item, $chain);
			$todo = empty($chain['per_object']) ? ($plan['single_missing'] ? 1 : 0) : sizeof($plan['missing']);
			$form_id = 'recordChain_'.preg_replace('/[^a-z0-9_]/i', '', $code);
			$label = htmlspecialchars((string)($chain['label'] ?? $code), ENT_QUOTES);
			$pending += $todo;
			// one line per kind of record: its name, how many are missing, and a small button, as in the Documents block
			$row = "display:flex;align-items:center;justify-content:space-between;gap:6px;margin:4px 0;padding:5px 8px;border:0;border-radius:3px;font-size:12px;line-height:1.3;";
			if ($todo > 0) {
				$inner .= caFormTag($o_request, 'Run', $form_id, 'recordChain/Chain', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]);
				$inner .= caHTMLHiddenInput('chain', ['value' => $code]).caHTMLHiddenInput('table', ['value' => $t_item->tableName()]).caHTMLHiddenInput('id', ['value' => $t_item->getPrimaryKey()]);
				$inner .= "<div style='{$row}'><span>{$label} <span style='opacity:.7'>(".(($todo > 1) ? self::message($this->opo_config, 'to_create_many', $todo) : self::message($this->opo_config, 'to_create_one')).")</span></span>"
					."<button type='submit' style='display:inline-block;flex:none;margin:0;padding:2px 8px;border:0;border-radius:3px;background:#1b6f7a;color:#fff;font-size:11px;line-height:inherit;cursor:pointer;width:auto !important;min-width:0;height:auto;'>".htmlspecialchars(self::message($this->opo_config, 'create'), ENT_QUOTES)."</button></div>";
				$inner .= "</form>";
			} else {
				$inner .= "<div style='{$row}color:#777;'><span>{$label}</span><span style='white-space:nowrap;'>".htmlspecialchars(self::message($this->opo_config, 'done'), ENT_QUOTES)."</span></div>";
			}
		}
		$buf .= "<details class='recordChain' data-idc-fold='recordChain' style='margin:4px 0;'>"
			."<summary style='cursor:pointer;font-size:12px;line-height:1.3;padding:5px 8px;border:0;border-radius:3px;background:#fff;color:#222;'>".htmlspecialchars(self::message($this->opo_config, 'inspector_title'), ENT_QUOTES)."<span style='float:right;min-width:16px;padding:0 6px;border-radius:9px;background:".($pending ? '#1b6f7a' : '#9aa3a9').";color:#fff;font-size:11px;text-align:center;'>".$pending."</span></summary>"
			.$inner."</details>";
		$pa_params['caEditorInspectorAppend'] = $buf;
		return $pa_params;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_use_record_chains' => [
				'label' => IdC::_t('Can create the next records of a process'),
				'description' => IdC::_t('User can create, from a record, the records that follow it in a process (for instance the condition reports of a loan).')
			]
		];
	}
	# -------------------------------------------------------
}
