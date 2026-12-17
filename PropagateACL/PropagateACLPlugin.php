<?php
/**
 * PropagateACL — propage une exception d'accès (utilisateur ou groupe) d'un objet à toute sa descendance,
 * ou la retire. Porté en CollectiveAccess 2.0 (décembre 2026).
 * La copie automatique de l'ACL du parent à la création d'un enfant (hookAfterBundleInsert de la 1.7) est retirée :
 * la 2.0 l'assure nativement (ca_objects_acl_inherit_from_parent_default).
 */
class PropagateACLPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	protected $description = null;
	private $opo_config;
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('propagateACL Plugin');
		parent::__construct();
		$conf = $ps_plugin_path.'/conf/local/propagateACL.conf';
		if (!file_exists($conf)) { $conf = $ps_plugin_path.'/conf/propagateACL.conf'; }
		$this->opo_config = Configuration::load($conf);
	}
	# -------------------------------------------------------
	/**
	 * Ajoute, sous chaque exception d'accès utilisateur ou groupe de l'écran d'accès d'un objet,
	 * les boutons « Propager les droits » et « Supprimer cette exception » (formulaires POST avec jeton CSRF).
	 */
	public function hookAppendToEditorInspector(array $va_params = array()) {
		$t_item = $va_params["t_item"] ?? null;
		if (!$t_item) { return $va_params; }
		$vs_buf = $va_params["caEditorInspectorAppend"] ?? ($va_params["vs_buf_append"] ?? "");

		if (($t_item->tableName() === "ca_objects") && ($vn_item_id = (int)$t_item->getPrimaryKey())) {
			$base = json_encode(__CA_URL_ROOT__."/index.php/PropagateACL/Do/");
			$lbl_prop = json_encode(_t("Propager les droits"));
			$lbl_rem = json_encode(_t("Supprimer cette exception"));
			$vs_buf .= <<<JS
<script>
jQuery(function($) {
	var base = {$base}, itemId = {$vn_item_id};
	function token() { return $('input[name=csrfToken]').first().val() || ''; }
	function form(action, kind, id, access, label) {
		var f = $('<form method="post" class="propagateACLForm" style="display:inline-block;margin:2px 6px 2px 0"></form>').attr('action', base + action + '/id/' + itemId);
		f.append($('<input type="hidden">').attr('name', kind).val(id));
		f.append($('<input type="hidden" name="item_id">').val(itemId));
		if (access !== null) { f.append($('<input type="hidden" name="access">').val(access)); }
		f.append($('<input type="hidden" name="csrfToken">').val(token()));
		f.append($('<button type="submit"></button>').text(label));
		return f;
	}
	function decorate() {
		$('input.lookupBg[id*="_user_autocomplete"], input.lookupBg[id*="_group_autocomplete"]').each(function() {
			var cell = $(this).parent();
			if (cell.find('.propagateACL').length) { return; }
			var kind = (this.id.indexOf('_group_autocomplete') > -1) ? 'group' : 'user';
			var id = cell.find('input[type=hidden][id*="_id"]').val();
			if (!id || !/^[0-9]+$/.test(id)) { return; }
			var access = cell.find('select[id*="_access_"]').val();
			var box = $('<div class="propagateACL"></div>');
			box.append(form('Object', kind, id, access, {$lbl_prop}));
			box.append(form('RemoveExceptionObject', kind, id, null, {$lbl_rem}));
			cell.append(box);
		});
	}
	decorate();
	new MutationObserver(function() { decorate(); }).observe(document.body, {childList: true, subtree: true});
});
</script>
JS;
		}
		$va_params["caEditorInspectorAppend"] = $vs_buf;
		return $va_params;
	}
	# -------------------------------------------------------
	public function checkStatus() {
		return array(
			'description' => $this->getDescription(),
			'errors' => array(),
			'warnings' => array(),
			'available' => ((bool)$this->opo_config->get('enabled'))
		);
	}
	# -------------------------------------------------------
}
