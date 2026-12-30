<?php
/**
 * documentTemplates: documents produced from Word templates the museum prepares itself.
 *
 * A template is a .docx file holding tags (see lib/DocxMerger.php and the README). It is uploaded from
 * the "Document templates" screen, every upload keeps the earlier versions, and the document is
 * produced from the inspector of a record, as PDF or as Word. No type, list or element is written in
 * the code: a template names its table and record types, its tags name the fields.
 */
require_once(__DIR__.'/lib/DocumentTemplatesConfig.php');
require_once(__DIR__.'/lib/DocumentTemplatesStore.php');
require_once(__DIR__.'/lib/DocxMerger.php');
require_once(__DIR__.'/lib/DocumentTemplatesAccess.php');
require_once(__DIR__.'/lib/DocumentTemplatesResolver.php');
require_once(__DIR__.'/lib/DocumentTemplatesConverter.php');
require_once(__DIR__.'/lib/DocumentTemplatesGenerator.php');
require_once(__DIR__.'/lib/DocxEditor.php');
require_once(__DIR__.'/lib/DocumentTemplatesFields.php');

class documentTemplatesPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	/** @var DocumentTemplatesConfig */
	private $opo_config;
	/** @var string */
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Produces documents (loan agreement, list of works, condition reports) from Word templates the museum prepares itself.');
		parent::__construct();
		$this->opo_config = DocumentTemplatesConfig::instance($ps_plugin_path);
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('documentTemplates')) { IdC::registerFile('documentTemplates', $plugin_path.'/conf/documentTemplates_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return [
			'description' => $this->getDescription(),
			'errors' => [],
			'warnings' => [],
			'available' => $this->opo_config->enabled()
		];
	}
	# -------------------------------------------------------
	/** Documents waiting in the background are produced by the periodic task of CollectiveAccess */
	public function hookPeriodicTask(&$pa_params) {
		if (!$this->opo_config->enabled() || !DocumentTemplatesStore::installed()) { return true; }
		try {
			DocumentTemplatesGenerator::runJobs($this->opo_config);
		} catch (Throwable $e) {
			// the task queue must go on with the other plugins
		}
		return true;
	}
	# -------------------------------------------------------
	/** Inspector of a record: the templates of its type, each with one link per format */
	/** Remembers, in the browser, which folded blocks of the left column the user keeps open (shared by the IdéesCulture plugins) */
	const FOLD_SCRIPT = "<script type='text/javascript'>if (!window.idcFoldReady) { window.idcFoldReady = true; document.addEventListener('toggle', function(e) { var d = e.target; if (d && d.getAttribute && d.getAttribute('data-idc-fold')) { try { localStorage.setItem('idcFold.' + d.getAttribute('data-idc-fold'), d.open ? '1' : '0'); } catch (x) {} } }, true); (function() { var run = function() { Array.prototype.forEach.call(document.querySelectorAll('details[data-idc-fold]'), function(d) { try { var s = localStorage.getItem('idcFold.' + d.getAttribute('data-idc-fold')); if (s === '1') { d.open = true; } if (s === '0') { d.open = false; } } catch (x) {} }); }; if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', run); } else { run(); } })(); }</script>";
	# -------------------------------------------------------
	public function hookAppendToEditorInspector(array $pa_params = []) {
		$t_item = $pa_params['t_item'] ?? null;
		if (!$this->opo_config->enabled() || !($t_item instanceof BaseModel) || !$t_item->getPrimaryKey()) { return $pa_params; }
		if (!($o_request = $this->getRequest()) || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_use_document_templates')) { return $pa_params; }
		if (!sizeof($templates = DocumentTemplatesStore::templatesFor($t_item))) { return $pa_params; }

		$labels = ['pdf' => 'PDF', 'docx' => 'Word'];
		// folded by default: one line in the left column, so that the tabs of the record stay in sight
		$buf = "<details class='documentTemplates' data-idc-fold='documents' style='margin:4px 0;'>"
			."<summary style='cursor:pointer;font-size:12px;line-height:1.3;padding:5px 8px;border:0;border-radius:3px;background:#fff;color:#222;'>".htmlspecialchars(IdC::_t('Documents'), ENT_QUOTES)."<span style='float:right;min-width:16px;padding:0 6px;border-radius:9px;background:#1b6f7a;color:#fff;font-size:11px;text-align:center;'>".sizeof($templates)."</span></summary>";
		foreach($templates as $template) {
			$links = [];
			$pdf_allowed = DocumentTemplatesGenerator::pdfAllowed($this->opo_config, $template, $t_item);
			foreach($template['formats'] as $format) {
				if (!isset($labels[$format])) { continue; }
				if (($format === 'pdf') && !$pdf_allowed) { continue; }	// too many records under this one for a PDF
				$url = caNavUrl($o_request, 'documentTemplates', 'Templates', 'Generate', ['template_id' => (int)$template['template_id'], 'id' => (int)$t_item->getPrimaryKey(), 'format' => $format]);
				if ($template['background']) {
					// asking for a document in the background writes a request: a form sent by POST, with the token of the session
					$form_id = 'documentTemplates_'.(int)$template['template_id'].'_'.$format;
					$links[] = caFormTag($o_request, 'Generate', $form_id, 'documentTemplates/Templates', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true])
						.caHTMLHiddenInput('template_id', ['value' => (int)$template['template_id']]).caHTMLHiddenInput('id', ['value' => (int)$t_item->getPrimaryKey()]).caHTMLHiddenInput('format', ['value' => $format])
						."<button type='submit' style='display:inline-block;margin:0 0 0 4px;padding:2px 8px;border:0;border-radius:3px;background:#1b6f7a;color:#fff;font-size:11px;line-height:inherit;cursor:pointer;width:auto;min-width:0;height:auto;'>".$labels[$format]."</button></form>";
					continue;
				}
				$links[] = "<a href='".htmlspecialchars($url, ENT_QUOTES)."' target='_blank' "
					."style='display:inline-block;margin-left:4px;padding:2px 8px;border-radius:3px;background:#1b6f7a;color:#fff;font-size:11px;text-decoration:none;'>".$labels[$format]."</a>";
			}
			$buf .= "<div style='display:flex;align-items:center;justify-content:space-between;gap:6px;margin:4px 0;padding:5px 8px;border:0;border-radius:3px;font-size:12px;line-height:1.3;'>"
				."<span>".htmlspecialchars($template['name'], ENT_QUOTES).($template['background'] ? " <span style='opacity:.7'>(".htmlspecialchars(IdC::_t('in the background'), ENT_QUOTES).")</span>" : '')."</span>"
				."<span style='white-space:nowrap;display:inline-flex;align-items:center;'>".join('', $links)."</span></div>";
			if (!$pdf_allowed && in_array('pdf', $template['formats'], true)) {
				$buf .= "<div style='margin:-2px 0 4px 0;padding:0 8px;font-size:11px;line-height:1.3;color:#555;'>".htmlspecialchars(IdC::_t('No PDF: more than %1 records under this one.', (int)$this->opo_config->get('pdf_max_descendants')), ENT_QUOTES)."</div>";
			}
		}
		$buf .= "</details>".self::FOLD_SCRIPT;
		$pa_params['caEditorInspectorAppend'] = (string)($pa_params['caEditorInspectorAppend'] ?? '').$buf;
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Entry of the menu leading to the templates */
	/** Left column of the screens of the plugin (action Info of its controller) */
	public function hookRenderWidgets($pa_widgets_config) {
		if (!($this->opo_config->enabled())) { return $pa_widgets_config; }
		$pa_widgets_config['documentTemplatesInfo'] = [
			'domain' => ['module' => 'documentTemplates', 'controller' => 'Templates'],
			'handler' => ['module' => 'documentTemplates', 'controller' => 'Templates', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
	public function hookRenderMenuBar($pa_menu_bar) {
		if (!$this->opo_config->enabled() || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn()) { return $pa_menu_bar; }
		if (!$o_request->user->canDoAction('can_use_document_templates') && !$o_request->user->canDoAction('can_edit_document_templates')) { return $pa_menu_bar; }
		$menu = (string)($this->opo_config->get('menu') ?: 'idc_tools');
		// The menu shared by the plugins is created by the first one that needs it
		if (!isset($pa_menu_bar[$menu])) { $pa_menu_bar[$menu] = ['displayName' => (string)($this->opo_config->get('menu_label') ?: IdC::_t('Tools')), 'navigation' => []]; }
		if (!is_array($pa_menu_bar[$menu]['navigation'] ?? null)) { $pa_menu_bar[$menu]['navigation'] = []; }
		if (true) {
			$pa_menu_bar[$menu]['navigation']['documentTemplates'] = [
				'displayName' => IdC::_t('Document templates'),
				'default' => ['module' => 'documentTemplates', 'controller' => 'Templates', 'action' => 'Index']
			];
		}
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_use_document_templates' => [
				'label' => IdC::_t('Can produce documents from templates'),
				'description' => IdC::_t('User can produce a document (PDF or Word) from a record, with the templates of its type.')
			],
			'can_edit_document_templates' => [
				'label' => IdC::_t('Can manage document templates'),
				'description' => IdC::_t('User can create a template, upload a new version of its Word file, go back to an earlier version and delete a template.')
			]
		];
	}
	# -------------------------------------------------------
}
