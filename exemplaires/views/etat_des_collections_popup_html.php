<?php
/**
 * etat_des_collections_popup_html.php
 *
 * Formulaire d'édition d'un champ HTML riche (CKEditor 4), affiché dans un caMediaPanel.
 * Paramétrable par champ :
 *   - "etat_collections_revue" (type « Etat des collections ») -> titre « État des collections »
 *   - "notes_dossiersdoc"      (type « Documentation publicitaire ») -> titre « Description du contenu »
 *
 * Variables fournies par EtatDesCollectionsController::Index() :
 *   - id      : object_id de la notice
 *   - element : code de l'element de metadonnees a editer (liste blanche cote controleur)
 */

	$vn_id = (int)$this->getVar('id');

	$vs_element = (string)$this->getVar('element');
	if ($vs_element === '') { $vs_element = 'etat_collections_revue'; }

	$va_titles = array(
		'etat_collections_revue' => 'État des collections',
		'notes_dossiersdoc'      => 'Description du contenu',
	);
	$vs_title = isset($va_titles[$vs_element]) ? $va_titles[$vs_element] : 'État des collections';

	$t_object = new ca_objects($vn_id);
	$vb_exists = ($vn_id && $t_object->getPrimaryKey());

	$vs_current = $vb_exists ? (string)$t_object->get('ca_objects.'.$vs_element) : '';
	$vs_update_url = __CA_URL_ROOT__."/index.php/exemplaires/EtatDesCollections/Update/id/".$vn_id."/element/".$vs_element;
?>
<style type="text/css">
	/* couvre le gap transparent de 40px du content area pour ce popup */
	#caMediaPanelContentArea { margin-top:0 !important; background-color:#fff !important; }
</style>
<div id="etatDesCollPanel" style="padding:15px;background:#fff;position:relative;min-height:100%;">
	<a id="etatDesCollClose" class="close" href="#" title="Fermer" style="position:absolute;top:8px;right:12px;font-size:22px;line-height:1;color:#888;text-decoration:none;cursor:pointer;">&times;</a>
	<script type="text/javascript">
		jQuery('#etatDesCollClose').on('click', function(e) {
			e.preventDefault();
			if (typeof caMediaPanel !== 'undefined') { caMediaPanel.hidePanel(); }
		});
	</script>
<?php
	if (!$vb_exists) {
?>
	<p style="color:#b00;">Notice introuvable (id <?= $vn_id; ?>).</p>
<?php
	} else {
?>
	<h2 style="margin-top:0;"><?= htmlspecialchars($vs_title); ?></h2>

	<form id="etatDesCollForm" action="<?= htmlspecialchars($vs_update_url); ?>" method="post">
		<textarea name="value" id="etat_collections_revue" rows="15" style="width:100%;"><?= htmlspecialchars($vs_current); ?></textarea>

		<div style="margin-top:12px;text-align:right;">
			<span id="etatDesCollMsg" style="color:#2a7d2a;margin-right:12px;"></span>
			<a id="etatDesCollSave" href="#" style="color:white;background-color:#59b2c5;border-radius:5px;padding:8px 16px;text-decoration:none;cursor:pointer;">Enregistrer</a>
		</div>
	</form>

	<script type="text/javascript" src="<?= __CA_URL_ROOT__; ?>/assets/ck/ckeditor.js"></script>
	<script type="text/javascript">
		(function() {
			var ckElement = <?= json_encode($vs_element); ?>;

			if (CKEDITOR.instances['etat_collections_revue']) {
				CKEDITOR.instances['etat_collections_revue'].destroy(true);
			}
			// allowedContent: true => desactive l'Advanced Content Filter de CKEditor.
			// Sans cela, l'ACF par defaut supprime les bordures de tableau collees depuis
			// Excel en CSS inline (style="border:...") -- ce que produit Chrome -- alors que
			// Firefox les colle via l'attribut border="1" (conserve par l'ACF). Resultat :
			// bordures perdues uniquement sous Chrome. On preserve tout le contenu colle.
			CKEDITOR.replace('etat_collections_revue', {
				allowedContent: true
			});

			var oEd = CKEDITOR.instances['etat_collections_revue'];

			// --- Nettoyage du collage depuis Excel (correctif cross-navigateur) ---------
			// En copiant une plage Excel, Windows place DEUX choses dans le presse-papier :
			// (1) le tableau HTML, et (2) une IMAGE bitmap de la plage. Selon le navigateur
			// (Chrome/Edge surtout), CKEditor colle cette image en base64 -- plusieurs Mo --
			// ce qui fait exploser le POST au-dela de post_max_size (8 Mo) : PHP jette alors
			// tout le $_POST, l'enregistrement echoue silencieusement ("faux" succes).
			// On retire les images collees et les residus Office : on ne garde que le tableau.
			oEd.on('paste', function(evt) {
				var html = evt.data.dataValue || '';
				// images (bitmap Excel / data URI) : cause n1 du POST qui explose
				html = html.replace(/<img\b[^>]*>/gi, '');
				// residus Office eventuels (commentaires conditionnels, <style>, balises o:/w:)
				html = html.replace(/<!--\[if[\s\S]*?<!\[endif\]-->/gi, '');
				html = html.replace(/<style[\s\S]*?<\/style>/gi, '');
				html = html.replace(/<\/?(?:o|w|m|v):[^>]*>/gi, '');
				// BORDURES : Chrome serialise chaque cellule Excel avec un quartet longhand
				// (border-width:medium;border-style:none;border-color:currentcolor;border-image:initial)
				// place APRES le "border:...solid..." -- en CSS la derniere regle gagne, donc
				// border-style:none ANNULE la bordure => bordures invisibles sous Chrome.
				// On retire ce quartet pour laisser le shorthand "border:...solid..." s'appliquer.
				html = html.replace(/;?\s*border-width:\s*medium;\s*border-style:\s*none;\s*border-color:\s*currentcolor;\s*border-image:\s*initial/gi, '');
				evt.data.dataValue = html;
			});

			jQuery('#etatDesCollSave').on('click', function(e) {
				e.preventDefault();
				// synchronise le contenu CKEditor vers le <textarea>
				oEd.updateElement();

				var $btn = jQuery(this);
				$btn.css('pointer-events', 'none').css('opacity', 0.6);
				jQuery('#etatDesCollMsg').css('color', '#888').text('Enregistrement…');

				jQuery.ajax({
					url: jQuery('#etatDesCollForm').attr('action'),
					type: 'POST',
					dataType: 'text',
					data: { element: ckElement, value: jQuery('#etat_collections_revue').val() }
				}).done(function() {
					jQuery('#etatDesCollMsg').css('color', '#2a7d2a').text('Enregistré ✓');
				}).fail(function(xhr) {
					var msg = (xhr && xhr.responseText) ? xhr.responseText : 'Erreur lors de l\'enregistrement';
					jQuery('#etatDesCollMsg').css('color', '#b00').text(msg);
				}).always(function() {
					$btn.css('pointer-events', '').css('opacity', 1);
				});
			});
		})();
	</script>
<?php
	}
?>
</div>
