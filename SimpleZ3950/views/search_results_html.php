<?php
$va_files        = $this->getVar('files');
$previews        = $this->getVar('previews');
$raws            = $this->getVar('raws');
$titles          = $this->getVar('titles');
$nb_results      = (int)$this->getVar('nb_results');
$nb_total_hits   = (int)$this->getVar('nb_total_hits');
$import_disabled = (bool)$this->getVar('import_disabled');
?>

<h1><?php echo $nb_results . ' résultat' . ($nb_results > 1 ? 's' : ''); ?></h1>
<?php if ($vs_source = (string)$this->getVar('source_label')): ?>
	<p style="color:#666;font-size:12px;">Catalogue interrogé par SRU : <?php echo htmlspecialchars($vs_source, ENT_QUOTES, 'UTF-8'); ?></p>
<?php endif; ?>
<?php if ($nb_total_hits > $nb_results): ?>
	<p style="color:#666;font-size:12px;">
		<?php echo $nb_total_hits; ?> notices correspondent dans le catalogue,
		seuls les <?php echo $nb_results; ?> premiers sont affichés. Précisez la requête pour affiner.
	</p>
<?php endif; ?>

<?php if ((bool)$this->getVar('authority')): ?>
<p style="background:#eef5fa;border-left:4px solid #1f6f8b;padding:8px 12px;border-radius:4px;font-size:13px;">
	<strong>Notices d'autorité.</strong> Les notices cochées créent des fiches d'<strong>entités</strong> (personnes, collectivités), pas des notices bibliographiques.
</p>
<?php endif; ?>

<?php if ($import_disabled): ?>
<div style="background:#fcf8e3;border-left:4px solid #8a6d3b;padding:10px 14px;border-radius:4px;margin-bottom:16px;font-size:13px;">
	<strong>Mode recherche seule.</strong> L'import Z39.50 est désactivé sur cette instance (mapping <code>z3950_import_marc</code> non chargé). Les résultats sont affichés à titre informatif ; pour importer une notice, utiliser temporairement les plugins <strong>Gallica</strong> ou <strong>SUDOC</strong>.
</div>
<?php endif; ?>

<?php
// Subfields of the first field with one of these tags, read from the text preview ("214  0 $a [Paris] $c Gallimard $d DL 2013")
$idc_field = function(string $preview, array $tags, array $codes) : string {
	foreach ($tags as $tag) {
		if (preg_match('/^'.preg_quote($tag, '/').'\b(.*)$/mu', $preview, $m)) {
			$out = [];
			foreach ($codes as $code) { if (preg_match('/\$'.$code.' ([^$]*)/u', $m[1], $sm)) { $out[] = trim($sm[1], " \t,;:/"); } }
			$out = array_filter($out, 'strlen');
			if (sizeof($out)) { return join(', ', $out); }
		}
	}
	return '';
};
$idc_details = function(string $preview) use ($idc_field) : string {
	$parts = array_filter([
		$idc_field($preview, ['205', '250'], ['a']),
		$idc_field($preview, ['214', '210', '264', '260'], ['a', 'c', 'b', 'd']),
		$idc_field($preview, ['225', '490'], ['a']),
		(preg_match('/^001\s+(\S+)/m', $preview, $m) ? 'notice n° '.$m[1] : '')
	], 'strlen');
	return join(' · ', $parts);
};
// Records of the catalogue carrying one of the ISBNs of the record (hyphens and spaces left out): links to them
$idc_same_isbn = function(string $preview) : array {
	static $element_id = null;
	if ($element_id === null) { $element_id = (int)ca_metadata_elements::getElementID('isbn'); }
	if (!$element_id || !preg_match_all('/^(?:010|020)\b.*?\$a ([0-9Xx\- ]{10,20})/mu', $preview, $m)) { return []; }
	$isbns = array_values(array_unique(array_filter(array_map(fn($v) => strtoupper(preg_replace('/[^0-9Xx]/', '', $v)), $m[1]), fn($v) => in_array(strlen($v), [10, 13], true))));
	if (!sizeof($isbns)) { return []; }
	$o_db = new Db(); $out = [];
	$likes = join(' OR ', array_fill(0, sizeof($isbns), "UPPER(REPLACE(REPLACE(v.value_longtext1, '-', ''), ' ', '')) LIKE ?"));
	$qr = $o_db->query("SELECT DISTINCT o.object_id, o.idno FROM ca_attribute_values v INNER JOIN ca_attributes a ON a.attribute_id = v.attribute_id INNER JOIN ca_objects o ON o.object_id = a.row_id
		WHERE v.element_id = ? AND a.table_num = 57 AND o.deleted = 0 AND ({$likes}) LIMIT 6", array_merge([$element_id], array_map(fn($v) => '%'.$v.'%', $isbns)));
	while ($qr->nextRow()) { $out[] = "<a href='".htmlspecialchars(__CA_URL_ROOT__.'/index.php/editor/objects/ObjectEditor/Edit/object_id/'.(int)$qr->get('object_id'), ENT_QUOTES, 'UTF-8')."' target='_blank'>".htmlspecialchars((string)$qr->get('idno'), ENT_QUOTES, 'UTF-8')."</a>"; }
	return $out;
};
?>
<form action="<?php print __CA_URL_ROOT__."/index.php/SimpleZ3950/SimpleZ3950/Import"; ?>" method="post">
	<h2>Liste des résultats</h2>
	<input type="hidden" name="nb_results" value="<?php print $nb_results;?>" /><br/>
	<?php foreach($va_files as $key=>$file): ?>
	<div style="clear:both;">
		<input type="checkbox" name="file_<?php print $key; ?>" value="<?php print htmlspecialchars($file, ENT_QUOTES, 'UTF-8'); ?>" <?php if ($import_disabled): ?>disabled<?php endif; ?>> <?php print $titles[$key]; ?><br/>
<?php
		// What tells two records with the same title apart: edition, imprint, series, record number; and whether
		// a record of the catalogue already carries one of its ISBNs
		$vs_details = $idc_details((string)$previews[$key]);
		if ($vs_details !== '') { print "<small style='color:#444;'>".htmlspecialchars($vs_details, ENT_QUOTES, 'UTF-8')."</small><br/>"; }
		$va_same = $idc_same_isbn((string)$previews[$key]);
		if (sizeof($va_same)) { print "<small style='color:#a04a00;font-weight:bold;'>Déjà au catalogue (même ISBN) : ".join(', ', $va_same)."</small><br/>"; }
?>
		<a onClick="jQuery('#preview_<?php print $key; ?>').slideToggle();" style="color:gray;font-size:9px;cursor:pointer;">Afficher un aperçu</a>
	</div>
	<pre id='preview_<?php print $key; ?>' style="display:none;font-size:9px;border:1px solid gray;background:darkgray;color:white;padding:12px;"><?php print htmlspecialchars((string)$previews[$key], ENT_QUOTES, 'UTF-8');?>
	</pre>
	<?php endforeach; ?>
	<?php if (!$import_disabled): ?>
	<div style="clear:both;margin-top:20px;">
	<button type="submit">Importer</button>
	</div>
	<?php endif; ?>
</form>

<div style="height:120px;"></div>
