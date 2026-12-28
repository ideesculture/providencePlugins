<?php
/**
 * TopEditorPreview: a summary of the record shown at the top of its editor.
 *
 * For each table named in the configuration, a list of "label = display template" pairs is evaluated
 * on the record being edited and shown above the form, whatever the screen of the editor.
 */
class TopEditorPreviewPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $opo_config;
	private $opo_local_config = null;
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Summary of the record at the top of its editor');
		parent::__construct();
		// conf/local/TopEditorPreview.conf (not versioned) overrides conf/TopEditorPreview.conf key by key
		$this->opo_config = Configuration::load($ps_plugin_path.'/conf/TopEditorPreview.conf');
		if (is_readable($ps_plugin_path.'/conf/local/TopEditorPreview.conf')) { $this->opo_local_config = Configuration::load($ps_plugin_path.'/conf/local/TopEditorPreview.conf'); }
	}
	# -------------------------------------------------------
	/** A setting: the local one when the local file holds the key */
	private function setting(string $key) {
		if ($this->opo_local_config) {
			$value = $this->opo_local_config->get($key);
			if (($value !== null) && ($value !== false)) { return $value; }
		}
		return $this->opo_config->get($key);
	}
	# -------------------------------------------------------
	public function checkStatus() {
		return [
			'description' => $this->getDescription(),
			'errors' => [],
			'warnings' => [],
			'available' => (bool)$this->setting('enabled')
		];
	}
	# -------------------------------------------------------
	/**
	 * The summary is built with the inspector of the editor (left column) and moved by the page to the
	 * top of the form. Whatever other plugins already appended to the inspector is kept.
	 */
	public function hookAppendToEditorInspector(array $pa_params=[]) {
		$t_item = $pa_params['t_item'] ?? null;
		if (!is_object($t_item) || !$t_item->getPrimaryKey() || !($o_request = $this->getRequest())) { return $pa_params; }

		$va_templates = $this->setting($t_item->tableName());
		if (!is_array($va_templates) || !sizeof($va_templates)) { return $pa_params; }
		$vs_action = (string)$o_request->getAction();
		if (($vs_action === 'Summary') && !(bool)$this->setting('display_in_summary')) { return $pa_params; }
		if (($vs_action === 'Log') && !(bool)$this->setting('display_in_log')) { return $pa_params; }

		$vs_rows = '';
		foreach ($va_templates as $vs_label => $vs_template) {
			// the value is shown as text: tags a template may bring are taken off, the rest is escaped
			$vs_value = trim(html_entity_decode(strip_tags((string)$t_item->getWithTemplate((string)$vs_template)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
			if (($vs_value === '') && !(bool)$this->setting('show_empty_values')) { continue; }
			// a label may be written with entities ("&nbsp;" for a line left blank): read as text, then escaped
			$vs_label = html_entity_decode((string)$vs_label, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			$vs_rows .= "<span class='field'>".htmlspecialchars($vs_label, ENT_QUOTES, 'UTF-8')."</span><span class='value' title='".htmlspecialchars($vs_value, ENT_QUOTES, 'UTF-8')."'>".htmlspecialchars($vs_value, ENT_QUOTES, 'UTF-8')."</span>";
		}
		if ($vs_rows === '') { return $pa_params; }

		$vs_css = $this->ops_plugin_path.'/css/TopEditorPreview.css';
		MetaTagManager::addLink('stylesheet', __CA_URL_ROOT__.'/app/plugins/'.basename($this->ops_plugin_path).'/css/TopEditorPreview.css?v='.(int)@filemtime($vs_css), 'text/css');

		// the block goes through json_encode: no value of the record can break out of the script
		$vs_block = "<div id='topEditorPreview'>".$vs_rows."</div>";
		$vs_script = "<script>jQuery(function() { if (!document.getElementById('topEditorPreview')) { jQuery('#mainContent').prepend(".json_encode($vs_block, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)."); } });</script>";

		$vs_buf = (string)($pa_params['caEditorInspectorAppend'] ?? ($pa_params['vs_buf_append'] ?? '')).$vs_script;
		$pa_params['caEditorInspectorAppend'] = $vs_buf;
		$pa_params['vs_buf_append'] = $vs_buf;
		return $pa_params;
	}
	# -------------------------------------------------------
	static public function getRoleActionList() {
		return [];
	}
	# -------------------------------------------------------
}
