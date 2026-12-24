<?php
/* ----------------------------------------------------------------------
 * app/widgets/emplacements/views/main_html.php :
 * navigateur hiérarchique des emplacements de stockage
 * ----------------------------------------------------------------------
 * Widget pour CollectiveAccess Providence, par idéesculture
 * (https://www.ideesculture.com). GNU General Public License, comme le cœur.
 * ----------------------------------------------------------------------
 *
 * Toutes les adresses sont calculées à partir de la requête : le widget suit l'instance, que la gestion
 * soit servie sous /gestion, à la racine ou ailleurs. Aucune bibliothèque n'est rechargée.
 */
	$vs_id			= 'caEmplacements'.preg_replace('![^A-Za-z0-9_]!', '', (string)$this->getVar('widget_id'));
	$vs_assets		= $this->request->getAssetsUrlPath();

	$vs_level_url	= caNavUrl($this->request, 'lookup', 'StorageLocation', 'GetHierarchyLevel', array('noInline' => 1));
	$vs_init_url	= caNavUrl($this->request, 'lookup', 'StorageLocation', 'GetHierarchyAncestorList', array('noInline' => 1));
	// l'identifiant de l'emplacement est ajouté par le navigateur, à la fin de l'adresse
	$vs_edit_url	= caNavUrl($this->request, 'editor/storage_locations', 'StorageLocationEditor', 'Edit').'/location_id/';
?>
<div class="dashboardWidgetContentContainer caEmplacementsWidget">
	<a href="#" class="caEmplacementsAgrandir" id="<?php print $vs_id; ?>Agrandir"><?php print _t('Agrandir'); ?></a>
	<div id="<?php print $vs_id; ?>" class="hierarchyBrowser">
		<!-- le contenu est posé ici par ca.hierbrowser.js -->
	</div>
</div>

<script type="text/javascript">
	jQuery(document).ready(function() {
		var id = <?php print json_encode($vs_id); ?>;
		var assets = <?php print json_encode($vs_assets); ?>;

		var monter = function() {
			caUI.initHierBrowser(id, {
				levelDataUrl: <?php print json_encode($vs_level_url); ?>,
				initDataUrl: <?php print json_encode($vs_init_url); ?>,
				editUrl: <?php print json_encode($vs_edit_url); ?>,
				editButtonIcon: ">",
				disabledButtonIcon: ".",
				disabledItems: 'full',
				initItemID: '0'
			});
		};

		// Au chargement normal du tableau de bord, la page a déjà tout ce qu'il faut. Si le widget vient d'être
		// ajouté sans rechargement, on va chercher ce qui manque, une fois, à l'adresse de l'instance.
		var charger = function(present, fichier, suite) {
			if (present()) { suite(); return; }
			jQuery.ajax({ url: assets + fichier, dataType: 'script', cache: true }).done(suite);
		};
		charger(function() { return !!jQuery.fn.scrollTo; }, '/jquery/jquery.scrollto.min.js', function() {
			charger(function() { return !!(window.caUI && caUI.initHierBrowser); }, '/ca/ca.hierbrowser.js', monter);
		});

		// « Agrandir » : le navigateur lui-même est déplacé en tête de la page, avec ses gestionnaires
		// (une copie par clone() serait inerte). On revient au tableau de bord en rechargeant la page.
		jQuery('#' + id + 'Agrandir').on('click', function(e) {
			e.preventDefault();
			var cible = jQuery('#mainContentFull');
			if (!cible.length) { cible = jQuery('#mainContent'); }
			if (!cible.length) { return; }
			jQuery('#' + id).addClass('caEmplacementsAgrandi').prependTo(cible);
			jQuery('.dashboard, #dashboardControls').hide();
		});
	});
</script>

<style>
	.caEmplacementsWidget .caEmplacementsAgrandir {
		display: block;
		text-align: right;
		padding-right: 20px;
	}
	.caEmplacementsWidget .hierarchyBrowser {
		width: auto !important;
	}
	.hierarchyBrowser.caEmplacementsAgrandi {
		width: auto !important;
		height: 800px;
	}
</style>
