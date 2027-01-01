<?php
/* ----------------------------------------------------------------------
 * plugins/statisticsViewer/controllers/StatisticsController.php :
 * ----------------------------------------------------------------------
 * CollectiveAccess
 * Open-source collections management software
 * ----------------------------------------------------------------------
 *
 * Software by Whirl-i-Gig (http://www.whirl-i-gig.com)
 * Copyright 2010 Whirl-i-Gig
 *
 * For more information visit http://www.CollectiveAccess.org
 *
 * This program is free software; you may redistribute it and/or modify it under
 * the terms of the provided license as published by Whirl-i-Gig
 *
 * CollectiveAccess is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTIES whatsoever, including any implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * This source code is free and modifiable under the terms of
 * GNU General Public License. (http://www.gnu.org/copyleft/gpl.html). See
 * the "license.txt" file for details, or visit the CollectiveAccess web site at
 * http://www.CollectiveAccess.org
 *
 * ----------------------------------------------------------------------
 */

require_once(__CA_LIB_DIR__.'/TaskQueue.php');
require_once(__CA_LIB_DIR__.'/Configuration.php');
require_once(__CA_MODELS_DIR__.'/ca_lists.php');
require_once(__CA_MODELS_DIR__.'/ca_objects.php');
require_once(__CA_MODELS_DIR__.'/ca_object_representations.php');
require_once(__CA_MODELS_DIR__.'/ca_locales.php');
require_once(__CA_MODELS_DIR__.'/ca_entities.php');
require_once(__CA_MODELS_DIR__.'/ca_places.php');
require_once(__CA_MODELS_DIR__.'/ca_metadata_elements.php');

require_once(__CA_BASE_DIR__."/vendor/pear/file_marc/File/MARC.php");

class SimpleZ3950Controller extends ActionController {
	# -------------------------------------------------------
	protected $opo_config;		// plugin configuration file
	protected $pa_parameters;
	protected $opb_denied = true; // true when the current user may not use the plugin

	# -------------------------------------------------------
	# Constructor
	# -------------------------------------------------------

	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);

		// conf/SimpleZ3950.conf, with conf/local/SimpleZ3950.conf read over it key by key
		require_once(__CA_APP_DIR__.'/plugins/SimpleZ3950/lib/SimpleZ3950Settings.php');
		$this->opo_config = SimpleZ3950Settings::load(__CA_APP_DIR__.'/plugins/SimpleZ3950');

		// Every action requires the plugin to be enabled and a user allowed to use it (see SimpleZ3950Settings::allowed()).
		// The constructor cannot stop the dispatch by itself: each action checks $this->opb_denied first.
		$this->opb_denied = !$this->opo_config->allowed($this->request);
		if ($this->opb_denied) {
			$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
		}
	}

	/**
	 * Locale for created records: "locale" holds a locale code (ex. fr_FR);
	 * "locale_id" (numeric) is still read for older configurations.
	 */
	private function _localeId() {
		$code = trim((string)$this->opo_config->get('locale'));
		if ($code !== '' && ($id = (int)ca_locales::codeToID($code))) { return $id; }
		if ($id = (int)$this->opo_config->get('locale_id')) { return $id; }
		return (int)ca_locales::getDefaultCataloguingLocaleID();
	}

	/** True when a server of the configuration returns authority records (entities), not bibliographic ones */
	public static function isAuthorityServer($server) : bool {
		return is_array($server) && ((strtolower((string)($server['table'] ?? '')) === 'ca_entities') || (strtolower((string)($server['record_type'] ?? '')) === 'authority'));
	}

	# -------------------------------------------------------
	# Functions to render views
	# -------------------------------------------------------
	public function Index($type="") {
		if ($this->opb_denied) { return; }
		if(!function_exists("yaz_connect")) {
			$this->view->setVar("message","L'extension PHP Yaz n'est pas disponible sur ce serveur.");
			$this->render('error_html.php');
		} else {
			$this->view->setVar("servers", $this->opo_config->getAssoc("servers"));
			$this->render('index_html.php');
		}
	}

	# -------------------------------------------------------
	/** Sends to the scan-books application: a menu entry of Providence cannot point to an outside address by itself */
	public function ScanBooks() {
		if ($this->opb_denied) { return; }
		$url = $this->opo_config->scanBooksUrl();
		if ($url === '') { $this->Index(); return; }
		$this->response->setRedirect($url);
	}

	# -------------------------------------------------------
	/** Batch import, form: one search per line (ISBN, most of the time), the first notice found for each is imported */
	public function Lot($type="") {
		if ($this->opb_denied) { return; }
		if(!function_exists("yaz_connect")) {
			$this->view->setVar("message","L'extension PHP Yaz n'est pas disponible sur ce serveur.");
			$this->render('error_html.php');
			return;
		}
		$this->view->setVar("servers", $this->opo_config->getAssoc("servers"));
		$this->view->setVar("max_lines", $this->_batchMaxLines());
		$this->view->setVar("import_disabled", (bool)$this->opo_config->get('import_disabled'));
		$this->render('lot_html.php');
	}

	private function _batchMaxLines() : int {
		$n = (int)$this->opo_config->get('batch_max_lines');
		return ($n > 0) ? min($n, 500) : 50;
	}

	# -------------------------------------------------------
	/** Batch import, run (POST): each line is searched on the server chosen, its first notice is imported */
	public function LotImport() {
		if ($this->opb_denied) { return; }
		$servers = $this->opo_config->getAssoc("servers");
		$ps_serveur = (string)$this->request->getParameter('serveur', pString);
		$lines = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/u', (string)$this->request->getParameter('search', pString))), 'strlen')));
		if ((strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') || !isset($servers[$ps_serveur]) || !sizeof($lines) || !function_exists("yaz_connect")) {
			$this->view->setVar("message", _t("Choisissez un serveur et saisissez au moins une recherche, une par ligne."));
			$this->render('error_html.php');
			return;
		}
		if ((bool)$this->opo_config->get('import_disabled')) {
			$this->view->setVar('message', _t("L'import Z39.50 est désactivé sur cette instance. La recherche reste disponible."));
			$this->render('error_html.php');
			return;
		}
		$max = $this->_batchMaxLines();
		$notes = [];
		if (sizeof($lines) > $max) {
			$notes[] = ['status' => 'skip', 'title' => _t("%1 lignes reçues", sizeof($lines)), 'message' => _t("Seules les %1 premières sont traitées dans un même lot.", $max)];
			$lines = array_slice($lines, 0, $max);
		}
		@set_time_limit(900);
		$files = [];
		foreach ($lines as $line) {
			$found = $this->_z3950Search($servers[$ps_serveur], $line, 1);
			if ($found['error'] !== '') { $notes[] = ['status' => 'error', 'title' => $line, 'message' => _t("Erreur Z39.50 : %1", $found['error'])]; continue; }
			if (!sizeof($found['files'])) { $notes[] = ['status' => 'error', 'title' => $line, 'message' => _t("Aucune notice trouvée sur ce serveur.")]; continue; }
			$files[] = $found['files'][0];
		}
		$this->view->setVar('back', 'Lot');
		return $this->_importFiles($files, $notes);
	}

	# -------------------------------------------------------
	/**
	 * Searches a Z39.50 server and writes the notices found to app/tmp, one file each.
	 * Returns ['error' => message or '', 'hits' => total found, 'files' => [], 'previews' => [], 'raws' => [], 'titles' => []].
	 * The file name tells the import what the notice is: "z3950__aut__..." for an authority record.
	 */
	private function _z3950Search(array $va_server, string $ps_search, int $pn_max) : array {
		$out = ['error' => '', 'hits' => 0, 'files' => [], 'previews' => [], 'raws' => [], 'titles' => []];
		// The search is placed between quotes in the RPN query: quotes and backslashes are removed from it
		$ps_search = trim(str_replace(['"', '\\'], ' ', $ps_search));
		if ($ps_search === '') { return $out; }

		$va_yaz_options = !empty($va_server["user"]) ? ["user" => $va_server["user"], "password" => (string)($va_server["password"] ?? '')] : null;
		$vs_zurl = (string)($va_server["url"] ?? '');
		$vo_yaz_ressource = $va_yaz_options ? yaz_connect($vs_zurl, $va_yaz_options) : yaz_connect($vs_zurl);
		if (!$vo_yaz_ressource) { $out['error'] = _t("connexion impossible"); return $out; }
		yaz_syntax($vo_yaz_ressource, "unimarc");
		$pn_max = max(1, min($pn_max, 50));
		yaz_range($vo_yaz_ressource, 1, $pn_max);

		// the attribute comes from the configuration, never from the form; it is kept to digits all the same
		$request = "@attr 1=".preg_replace('/[^0-9]/', '', (string)($va_server["attribute"] ?? ''))." "." \"". $ps_search . "\"";
		yaz_search($vo_yaz_ressource, "rpn", $request);
		yaz_wait();

		$error = yaz_error($vo_yaz_ressource);
		if (!empty($error)) { $out['error'] = (string)$error; return $out; }

		$out['hits'] = (int)yaz_hits($vo_yaz_ressource);
		// The loop is bounded by what yaz_range() asked for: asking for a record that was not fetched returns nothing
		$max = min($out['hits'], $pn_max);
		$vs_stem = (self::isAuthorityServer($va_server) ? '_aut__' : '').substr(preg_replace('/[^A-Za-z0-9-]/', '', $ps_search), 0, 60);
		$vs_template = (string)($va_server["preview"] ?? '');

		for ($i = 1; $i <= $max; $i++) {
			$rec         = yaz_record($vo_yaz_ressource, $i, "raw");
			$rec_display = yaz_record($vo_yaz_ressource, $i, "string");
			if (empty($rec)) { continue; }

			$target_file = __CA_APP_DIR__."/tmp/z3950_".$vs_stem."_".$i.".pan";
			file_put_contents($target_file, $rec);
			$out['files'][] = $target_file;

			$marc = new File_MARC($rec, File_MARC::SOURCE_STRING);
			$first_record_inside_marc = $marc->next();

			$preview = $vs_template;
			preg_match_all("/\^([0-9][0-9][0-9])\/([a-z0-9])/", $vs_template, $matches);
			$fieldcodes    = $matches[1];
			$subfieldcodes = $matches[2];
			$matches       = $matches[0];

			if ($first_record_inside_marc) {
				foreach ($matches as $key => $match) {
					$fields = $first_record_inside_marc->getFields($fieldcodes[$key]);
					foreach ($fields as $f) {
						if (!($f instanceof File_MARC_Data_Field)) { continue; }
						$subf = $f->getSubfield($subfieldcodes[$key]);
						if (is_bool($subf)) {
							$preview = str_replace($match, "", $preview);
						} else {
							$preview = str_replace($match, htmlspecialchars($subf->getData(), ENT_QUOTES, 'UTF-8'), $preview);
						}
					}
				}
			}
			$out['previews'][] = $rec_display;
			// Placeholders left without a value are dropped from the title line, with the brackets left empty around them
			$preview = preg_replace("/\\^[0-9]{3}\\/[a-z0-9]/", "", $preview);
			$preview = preg_replace('/\(\s*\)|\[\s*\]/', '', $preview);

			// Cleanup preview before sending
			$preview = preg_replace('/(\s*,)+/', ',', $preview);
			$preview = trim($preview, ", ");
			$preview = str_replace(",", ", ", $preview);
			$preview = preg_replace('/\s{2,}/', ' ', $preview);
			$out['titles'][] = $preview;

			$out['raws'][] = $rec;
		}
		return $out;
	}

	# -------------------------------------------------------
	public function Search() {
		if ($this->opb_denied) { return; }
		$servers = $this->opo_config->getAssoc("servers");

		$ps_serveur = (string)$this->request->getParameter('serveur', pString);
		$ps_search = trim(str_replace(['"', '\\'], ' ', (string)$this->request->getParameter('search', pString)));
		if (!isset($servers[$ps_serveur]) || $ps_search === '') {
			$this->view->setVar("message", _t("Choisissez un serveur et saisissez une recherche."));
			$this->render('error_html.php');
			return;
		}
		$va_server = $servers[$ps_serveur];

		if(!function_exists("yaz_connect")) {
			$this->view->setVar("message","L'extension PHP Yaz n'est pas disponible sur ce serveur.");
			$this->render('error_html.php');
			return;
		}
		// number of notices shown: 10, or "max_records" of the server
		$found = $this->_z3950Search($va_server, $ps_search, ((int)($va_server['max_records'] ?? 0) > 0) ? (int)$va_server['max_records'] : 10);
		if ($found['error'] !== '') {
			$this->view->setVar('message', _t("Erreur Z39.50 : %1", $found['error']));
			$this->render('error_html.php');
			return;
		}

		$this->view->setVar("nb_results",      count($found['files']));
		$this->view->setVar("nb_total_hits",   $found['hits']);
		$this->view->setVar("files",           $found['files']);
		$this->view->setVar("previews",        $found['previews']);
		$this->view->setVar("raws",            $found['raws']);
		$this->view->setVar("titles",          $found['titles']);
		$this->view->setVar("authority",       self::isAuthorityServer($va_server));
		$this->view->setVar("import_disabled", (bool)$this->opo_config->get('import_disabled'));
		$this->render('search_results_html.php');
	}

	# -------------------------------------------------------
	public function Import() {
		if ($this->opb_denied) { return; }
		if ((bool)$this->opo_config->get('import_disabled')) {
			$this->view->setVar('message', _t("L'import Z39.50 est désactivé sur cette instance (mapping z3950_import_marc non chargé). La recherche reste disponible."));
			$this->render('error_html.php');
			return;
		}

		$vn_results = $this->request->getParameter('nb_results', pInteger);
		$files = [];
		for ($i = 0; $i < $vn_results; $i++) {
			$filepath = $this->request->getParameter('file_'.$i, pString);
			$filepath = $this->_idcNoticeValide($filepath);	// IdéesCulture 25/12/2026 : seulement une notice z3950_*.pan de app/tmp
			if ($filepath !== '') { $files[] = $filepath; }
		}
		if (empty($files)) {
			$this->view->setVar('message', _t("Aucune notice sélectionnée."));
			$this->render('error_html.php');
			return;
		}
		return $this->_importFiles($files);
	}

	# -------------------------------------------------------
	/** True when a notice file written by a search holds an authority record: its name says so */
	private static function _isAuthorityFile(string $filepath) : bool {
		return (bool)preg_match('/^z3950_(_aut__|sru-(unimarc|marc21)-aut_)/', basename($filepath));
	}

	/** Format of a notice file: a notice fetched by SRU says it in its name, Z39.50 notices are asked for in UNIMARC */
	private static function _fileFormat(string $filepath) : string {
		return preg_match('/^z3950_sru-(unimarc|marc21)-/', basename($filepath), $m) ? $m[1] : 'unimarc';
	}

	/**
	 * Imports notice files. Bibliographic notices become objects, authority notices become entities.
	 * For each kind and format: the mapping written in the configuration when there is one
	 * ("mappings.unimarc", "mappings.marc21"; "mappings.unimarc_authority", "mappings.marc21_authority"),
	 * else, for UNIMARC, the historic way: caUtils with an import mapping loaded in the base.
	 */
	private function _importFiles(array $files, array $notes=[]) {
		$mappings = $this->opo_config->getAssoc('mappings');
		$results = $notes; $outputs = $commands = [];
		foreach (['ca_objects' => '', 'ca_entities' => '_authority'] as $table => $suffix) {
			$kind_files = array_values(array_filter($files, fn($f) => self::_isAuthorityFile($f) === ($table === 'ca_entities')));
			if (!sizeof($kind_files)) { continue; }
			$rules_by_format = [];
			foreach (['unimarc', 'marc21'] as $format) { if (is_array($mappings[$format.$suffix] ?? null) && !empty($mappings[$format.$suffix])) { $rules_by_format[$format] = $mappings[$format.$suffix]; } }
			// each format goes its own way: a base may map MARC 21 in the configuration and keep its UNIMARC mapping loaded in the base
			$legacy_files = array_values(array_filter($kind_files, fn($f) => (self::_fileFormat($f) === 'unimarc') && !isset($rules_by_format['unimarc'])));
			$conf_files = array_values(array_diff($kind_files, $legacy_files));
			if (sizeof($conf_files)) {
				$results = array_merge($results, $this->_importViaConfMapping($conf_files, $rules_by_format, $table));
			}
			if (sizeof($legacy_files)) {
				// Backward compat : ancien comportement via caUtils + mapping externe chargé en base
				[$kind_commands, $kind_outputs] = $this->_importViaCaUtils($legacy_files, $table);
				$commands = array_merge($commands, $kind_commands); $outputs = array_merge($outputs, $kind_outputs);
			}
		}
		$this->view->setVar('results', $results);
		$this->view->setVar('outputs', $outputs);
		$this->view->setVar('commands', $commands);
		$this->render('import_html.php');
	}

	# -------------------------------------------------------
	# Import — voie historique (caUtils + mapping chargé en base : `z3950_import_marc` pour les objets,
	# `z3950_import_marc_entite` pour les notices d'autorité ; noms réglables par legacy_mapping et legacy_entity_mapping)
	# -------------------------------------------------------
	private function _importViaCaUtils($files, $table='ca_objects') {
		$commands = [];
		$outputs  = [];
		$mapping = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$this->opo_config->get(($table === 'ca_entities') ? 'legacy_entity_mapping' : 'legacy_mapping'));
		if ($mapping === '') { $mapping = ($table === 'ca_entities') ? 'z3950_import_marc_entite' : 'z3950_import_marc'; }
		// without that mapping in the base caUtils only answers with an error of its own: said here in plain words
		$qr = (new Db())->query("SELECT importer_id FROM ca_data_importers WHERE importer_code = ? AND deleted = 0", [$mapping]);
		if (!$qr->nextRow()) {
			return [[''], [[_t("Aucune correspondance pour ces notices : écrivez « %1 » dans la clé mappings de la configuration, ou chargez en base la correspondance d'import « %2 ».", ($table === 'ca_entities') ? 'unimarc_authority' : 'unimarc', $mapping)]]];
		}
		foreach ($files as $filepath) {
			$output = [];
			$command = "cd ".__CA_BASE_DIR__."/support && ./bin/caUtils import-data -s ".$this->_idcArgShell($filepath)." -m ".$this->_idcArgShell($mapping)." -f marc -l ".$this->_idcArgShell(__CA_APP_DIR__.'/log')." -d DEBUG";	// "." was support/, which the web server may not write to: the import then failed without a word
			exec($command, $output, $return_var);
			$commands[] = $command;
			$outputs[]  = $output;
		}
		return [$commands, $outputs];
	}

	# -------------------------------------------------------
	# Import — voie conf-driven : parsing MARC en PHP + application des règles déclarées dans `mappings`.
	# $table = ca_objects (notices bibliographiques) ou ca_entities (notices d'autorité).
	# -------------------------------------------------------
	private function _importViaConfMapping($files, $rules_by_format, $table='ca_objects') {
		$vn_locale_id = $this->_localeId();
		$is_entity = ($table === 'ca_entities');
		$vs_default_type = $is_entity ? ((string)$this->opo_config->get('default_entity_type') ?: 'ind') : ((string)$this->opo_config->get('default_type') ?: 'object');

		$results = [];
		foreach ($files as $filepath) {
			if (!file_exists($filepath)) {
				$results[] = ['file' => $filepath, 'status' => 'error', 'message' => _t("Fichier introuvable")];
				continue;
			}
			$vs_format = self::_fileFormat($filepath);
			if (!isset($rules_by_format[$vs_format])) {
				$results[] = ['file' => $filepath, 'status' => 'error', 'message' => _t("Aucun mapping configuré pour le format %1 dans `mappings`.", $vs_format.($is_entity ? '_authority' : ''))];
				continue;
			}
			$rules = $rules_by_format[$vs_format];
			$rec = file_get_contents($filepath);
			$marc = new File_MARC($rec, File_MARC::SOURCE_STRING);
			$marc_record = $marc->next();
			if (!$marc_record) {
				$results[] = ['file' => $filepath, 'status' => 'error', 'message' => _t("Notice MARC illisible")];
				continue;
			}

			$extract = $this->_applyMappingRules($marc_record, $rules, $vs_format, $table);

			// the name of an entity: its parts when the mapping gives them, else the single value mapped to preferred_labels
			$label = null;
			if ($is_entity) {
				$parts = array_filter(array_map('trim', $extract['label_parts']), 'strlen');
				if (!sizeof($parts) && ($extract['preferred_label'] !== '')) { $parts = ['displayname' => $extract['preferred_label'], 'surname' => $extract['preferred_label']]; }
				if (sizeof($parts)) {
					if (empty($parts['displayname'])) { $parts['displayname'] = trim(($parts['forename'] ?? '').' '.($parts['surname'] ?? '')); }
					if (empty($parts['surname']) && empty($parts['forename'])) { $parts['surname'] = $parts['displayname']; }
					$label = $parts;
				}
				if (!$label) {
					$results[] = ['file' => $filepath, 'status' => 'error', 'message' => _t("Notice d'autorité sans nom : la correspondance ne donne rien pour preferred_labels.")];
					continue;
				}
			}

			// Dédup par idno si le mapping en fournit un
			if (!empty($extract['idno']) && $this->_idnoExists($table, $extract['idno'])) {
				$results[] = [
					'file'    => $filepath,
					'idno'    => $extract['idno'],
					'title'   => $is_entity ? $label['displayname'] : $extract['preferred_label'],
					'status'  => 'skip',
					'message' => _t("Déjà importé (idno %1)", $extract['idno']),
				];
				continue;
			}

			// an authority record says what it describes by the tag of its heading (UNIMARC: 200 person, 210 body, 220 family)
			$vs_type = $vs_default_type;
			if ($is_entity) {
				$type_by_tag = $this->opo_config->getAssoc('authority_types'.(($vs_format === 'marc21') ? '_marc21' : '')) ?: (($vs_format === 'marc21') ? ['100' => 'ind', '110' => 'org', '111' => 'org'] : ['200' => 'ind', '210' => 'org', '220' => 'fam']);
				foreach ($type_by_tag as $tag => $type_code) { if (sizeof($marc_record->getFields((string)$tag))) { $vs_type = (string)$type_code; break; } }
			}
			$t_object = $is_entity ? new ca_entities() : new ca_objects();
			$t_object->setMode(ACCESS_WRITE);
			$t_object->set('type_id',   $vs_type);
			$t_object->set('locale_id', $vn_locale_id);
			if (!empty($extract['idno'])) { $t_object->set('idno', $extract['idno']); }
			$t_object->insert();
			if ($t_object->numErrors()) {
				$results[] = [
					'file'    => $filepath,
					'idno'    => $extract['idno'],
					'status'  => 'error',
					'message' => _t("Erreur création fiche : %1", join(', ', $t_object->getErrors())),
				];
				continue;
			}

			if ($is_entity) {
				$title = $label['displayname'];
				$t_object->addLabel($label, $vn_locale_id, null, true);
			} else {
				$title = $extract['preferred_label'] !== '' ? $extract['preferred_label'] : '(sans titre)';
				$t_object->addLabel(['name' => $title], $vn_locale_id, null, true);
			}

			// One save per field: an unknown element or a refused value (ex. a date CollectiveAccess
			// cannot read) only loses that field, the record is still created.
			$left_out = [];
			$save = function(array $values, string $element_code) use ($t_object, $vn_locale_id, &$left_out) {
				if (!ca_metadata_elements::getElementID($element_code)) {
					$left_out[] = _t("champ « %1 » absent de la base", $element_code);
					return;
				}
				$t_object->addAttribute(array_merge($values, ['locale_id' => $vn_locale_id]), $element_code);
				$t_object->update();
				if ($t_object->numErrors()) {
					$left_out[] = _t("%1 : valeur refusée (%2)", $element_code, join(', ', $t_object->getErrors()));
					$t_object->clearErrors();
					$t_object->load($t_object->getPrimaryKey());
					$t_object->setMode(ACCESS_WRITE);
				}
			};
			foreach ($extract['attributes'] as $element_code => $value) {
				if (trim($value) !== '') { $save([$element_code => $value], $element_code); }
			}
			// repeatable field: one value of the field per value read
			foreach ($extract['repeats'] as [$element_code, $value]) { $save([$element_code => $value], $element_code); }
			foreach ($extract['containers'] as $block) { $save($block['values'], $block['element']); }

			$rank_element = (string)$this->opo_config->get('responsibility_rank_element');
			$entity_msgs = [];
			foreach ($extract['entity_relations'] as $rel) {
				$is_place = (($rel['table'] ?? 'ca_entities') === 'ca_places');
				$related_id = $is_place ? $this->_findOrCreatePlace($rel['name'], $rel['entity_type'], $vn_locale_id) : $this->_findOrCreateEntity($rel['name'], $rel['entity_type'], $rel['auth_idno'], $vn_locale_id);
				if (!$related_id) { $left_out[] = _t("%1 : fiche liée non créée", $rel['name']); continue; }
				$ok = $t_object->addRelationship($is_place ? 'ca_places' : 'ca_entities', $related_id, $rel['rel_type']);
				if ($ok) {
					$entity_msgs[] = $rel['name'];
					// rank of the responsibility (main, other main, secondary), kept on the relationship itself
					if (!$is_place && $rank_element !== '' && !empty($rel['rank']) && is_object($ok) && ca_metadata_elements::getElementID($rank_element)) {
						$ok->setMode(ACCESS_WRITE);
						$ok->addAttribute([$rank_element => $rel['rank']], $rank_element);
						$ok->update();
					}
				}
				else {
					$left_out[] = _t("%1 : lien non créé (%2)", $rel['name'], join(', ', $t_object->getErrors()));
					$t_object->clearErrors();
				}
			}

			$msg = _t("Fiche créée — id %1", $t_object->getPrimaryKey());
			if (!empty($entity_msgs)) {
				$msg .= ' — ' . _t("fiches liées : %1", join(', ', $entity_msgs));
			}
			if (!empty($left_out)) {
				$msg .= ' — ' . _t("non repris : %1", join(' ; ', $left_out));
			}
			$results[] = [
				'file'      => $filepath,
				'idno'      => $extract['idno'],
				'title'     => $title,
				'status'    => 'ok',
				'message'   => $msg,
				'table'     => $table,
				'object_id' => $t_object->getPrimaryKey(),
			];
		}
		return $results;
	}

	# -------------------------------------------------------
	# Helpers : parsing du mapping et extraction MARC
	# -------------------------------------------------------

	/**
	 * Applique les règles de mapping à une notice MARC parsée. $main est la table de la fiche créée :
	 * ca_objects (notice bibliographique) ou ca_entities (notice d'autorité).
	 * Retourne : [idno, preferred_label, label_parts, attributes, repeats, containers, entity_relations].
	 */
	private function _applyMappingRules($marc_record, $rules, $format='unimarc', $main='ca_objects') {
		$extract = [
			'idno'             => null,
			'preferred_label'  => '',
			'label_parts'      => [],
			'attributes'       => [],
			'repeats'          => [],
			'containers'       => [],
			'entity_relations' => [],
		];
		// UNIMARC function code ($4) => relationship type, and tag => rank of responsibility (list value)
		// MARC 21 has its own function codes (aut, trl...) and its own tags (100 main, 700 added): keys suffixed _marc21
		$suffix = ($format === 'marc21') ? '_marc21' : '';
		$function_relations = $this->opo_config->getAssoc('function_relations'.$suffix);
		$responsibility_ranks = $this->opo_config->getAssoc('responsibility_ranks'.$suffix);

		// A source may feed several targets: "210d" = [ca_objects.date, ca_objects.address.address_date]
		$pairs = [];
		foreach ($rules as $source_key => $target_specs) {
			foreach ((is_array($target_specs) ? $target_specs : [$target_specs]) as $target_spec) { $pairs[] = [$source_key, $target_spec]; }
		}
		foreach ($pairs as [$source_key, $target_spec]) {
			$src = $this->_parseSourceKey($source_key);
			if (!$src) { continue; }
			$tgt = $this->_parseTargetSpec($target_spec);
			if (!$tgt) { continue; }
			// value of an occurrence for this rule, after the "transforms" written for the target
			$value_of = fn($occ, $separator) => $this->_transform((string)$target_spec, $this->_buildOccurrenceValue($occ, $src['subcodes'], $separator));

			$occurrences = $this->_extractMarcOccurrences($marc_record, $src['tag']);
			foreach ($occurrences as $occ_index => $occ) {
				if (!empty($tgt['relation'])) {
					// related entities and places are created for a bibliographic notice only
					if ($main !== 'ca_objects') { continue; }
					if (!empty($tgt['split'])) {
						// a string holding several names ("Gallimard ; Seuil"): one related record per name
						// (a sub-field repeated in the occurrence gives as many strings to cut)
						$strings = [];
						foreach ($src['subcodes'] ?: [''] as $code) { foreach (($code === '') ? [$occ[''] ?? ''] : ($occ['#all'][$code] ?? []) as $one) { $strings[] = $this->_transform((string)$target_spec, (string)$one); } }
						foreach ($strings as $string) {
							foreach ($this->_splitNames($string) as $name) {
								$relation = ['table' => $tgt['table'], 'entity_type' => $tgt['entity_type'], 'rel_type' => $tgt['rel_type'], 'name' => $name, 'auth_idno' => '', 'rank' => ''];
								if (!in_array($relation, $extract['entity_relations'], true)) { $extract['entity_relations'][] = $relation; }
							}
						}
						continue;
					}
					// "surname, forename": _findOrCreateEntity() splits a person name on the comma
					$name = $value_of($occ, ($tgt['table'] === 'ca_places') ? ' ' : ', ');
					if ($name === '') { continue; }
					$auth_idno = isset($occ['3']) && $occ['3'] !== '' ? 'ppn:' . $occ['3'] : '';
					$function = isset($occ['4']) ? trim(explode(' ', $occ['4'])[0]) : '';
					$extract['entity_relations'][] = [
						'table'       => $tgt['table'],
						'entity_type' => $tgt['entity_type'],
						'rel_type'    => (($tgt['table'] === 'ca_entities') && $function !== '' && !empty($function_relations[$function])) ? $function_relations[$function] : $tgt['rel_type'],
						'name'        => $name,
						'auth_idno'   => ($tgt['table'] === 'ca_entities') ? $auth_idno : '',
						'rank'        => !empty($responsibility_ranks[$src['tag']]) ? $responsibility_ranks[$src['tag']] : '',
					];
					continue;
				}
				// a target of the other table (ca_entities.* in a bibliographic mapping, or the reverse) is not for this record
				if ($tgt['table'] !== $main) { continue; }

				if (!empty($tgt['container']) && ($tgt['container'] === 'preferred_labels')) {
					// parts of the name of an entity: forename, surname, displayname... the first value read wins
					$value = $value_of($occ, ' ');
					if (($value !== '') && !isset($extract['label_parts'][$tgt['field']])) { $extract['label_parts'][$tgt['field']] = $value; }
					continue;
				}
				if (!empty($tgt['container'])) {
					// One value of the block per occurrence of the MARC field: the sub-fields of a same
					// occurrence, whatever the rule they come from, land in the same value.
					// Nothing read, nothing written: a block is never created empty, fixed values alone do not create it.
					$value = $value_of($occ, ' ');
					if ($value === '') { continue; }
					$key = $src['tag'].'#'.$occ_index.'#'.$tgt['container'];
					if (!isset($extract['containers'][$key])) { $extract['containers'][$key] = ['element' => $tgt['container'], 'values' => []]; }
					$extract['containers'][$key]['values'][$tgt['field']] = $value;
					foreach ($tgt['fixed'] as $sub_code => $sub_value) { $extract['containers'][$key]['values'][$sub_code] = $sub_value; }
					continue;
				}

				if ($tgt['field'] === 'preferred_labels') {
					$value = $value_of($occ, ' ');
					if ($value === '') { continue; }
					if ($tgt['modifier'] === 'append' && $extract['preferred_label'] !== '') {
						$extract['preferred_label'] .= ' ' . $value;
					} else {
						$extract['preferred_label'] = $value;
					}
				} elseif ($tgt['field'] === 'idno') {
					$value = $value_of($occ, '');
					if ($extract['idno'] === null && $value !== '') {
						$extract['idno'] = $value;
					}
				} elseif ($tgt['modifier'] === 'repeat') {
					// repeatable field: each sub-field read, of each occurrence, is a value of its own
					foreach ($src['subcodes'] ?: [''] as $code) {
						foreach (($code === '') ? [$occ[''] ?? ''] : ($occ['#all'][$code] ?? []) as $one) {
							$one = $this->_transform((string)$target_spec, (string)$one);
							if (($one !== '') && !in_array([$tgt['field'], $one], $extract['repeats'], true)) { $extract['repeats'][] = [$tgt['field'], $one]; }
						}
					}
				} else {
					$value = $value_of($occ, ' ');
					if ($value === '') { continue; }
					$key = $tgt['field'];
					if (!empty($extract['attributes'][$key])) {
						$extract['attributes'][$key] .= '; ' . $value;
					} else {
						$extract['attributes'][$key] = $value;
					}
				}
			}
		}
		return $extract;
	}

	/**
	 * Rewrites a value before it is stored, with the rules of the key "transforms" written for its target:
	 *   transforms = { "ca_objects.isbn" = { "-" = "" }, "ca_entities.vie.naissance" = { " [0-9]+$" = "" } }
	 * Each rule is a regular expression and its replacement, applied in the order written.
	 */
	private function _transform(string $target_spec, string $value) : string {
		static $transforms = null;
		if ($transforms === null) { $transforms = $this->opo_config->getAssoc('transforms'); }
		$rules = $transforms[trim($target_spec)] ?? null;
		if (($value === '') || !is_array($rules)) { return $value; }
		foreach ($rules as $pattern => $replacement) {
			// a configuration file keeps a backslash only when it is doubled: "\\\\d" is read here as \\d
			$pattern = str_replace(['\\\\', '/'], ['\\', '\\/'], (string)$pattern);
			$replaced = @preg_replace('/'.$pattern.'/u', (string)$replacement, $value);
			if ($replaced !== null) { $value = $replaced; }
		}
		return trim($value);
	}

	/**
	 * Names held in one string ("Gallimard ; Seuil", "[Paris] ; Bruxelles"): cut on "split_delimiters" (";" by default),
	 * square brackets taken off, and the values of "split_ignore" (s.n., s.l.... by default) left out.
	 */
	private function _splitNames(string $value) : array {
		$delimiters = $this->opo_config->getList('split_delimiters') ?: [';'];
		$ignore = array_map('mb_strtolower', $this->opo_config->getList('split_ignore') ?: ['s.n.', 's.l.', 's.d.', 'sn', 'sl']);
		$parts = [$value];
		foreach ($delimiters as $delimiter) {
			if ((string)$delimiter === '') { continue; }
			$next = []; foreach ($parts as $part) { $next = array_merge($next, explode((string)$delimiter, $part)); } $parts = $next;
		}
		$out = [];
		foreach ($parts as $part) {
			$part = trim(str_replace(['[', ']'], '', $part), " \t,:;");
			if (($part === '') || in_array(mb_strtolower($part), $ignore, true) || in_array($part, $out, true)) { continue; }
			$out[] = $part;
		}
		return $out;
	}

	/**
	 * Parse une clé source MARC. Exemples :
	 *  - "001"   → ['tag' => '001', 'subcodes' => []]
	 *  - "200a"  → ['tag' => '200', 'subcodes' => ['a']]
	 *  - "700ab" → ['tag' => '700', 'subcodes' => ['a', 'b']]
	 */
	private function _parseSourceKey($key) {
		$key = trim($key);
		if (!preg_match('/^([0-9]{3})([a-z0-9]*)$/i', $key, $m)) { return null; }
		return [
			'tag'      => $m[1],
			'subcodes' => $m[2] !== '' ? str_split(strtolower($m[2])) : [],
		];
	}

	/**
	 * Parse une spec de cible. Exemples :
	 *  - "ca_objects.preferred_labels"          → ca_objects + preferred_labels
	 *  - "ca_objects.preferred_labels:append"   → idem + modifier 'append'
	 *  - "ca_objects.auteurs"                   → ca_objects + element_code 'auteurs'
	 *  - "ca_entities[ind]%relation:author"     → ca_entities, type ind, rel author
	 *  - "ca_entities%relation:author"          → ca_entities, type ind (défaut)
	 */
	private function _parseTargetSpec($spec) {
		$spec = trim((string)$spec);
		// related record: "ca_entities[org]%relation:editeur", "ca_places[city]%relation:lieu_edition", with "%split"
		// when the sub-field holds several names to cut
		if (preg_match('/^(ca_entities|ca_places)(?:\[([a-z0-9_]+)\])?%relation:([a-zA-Z0-9_]+)(%split)?$/', $spec, $m)) {
			return [
				'table'       => $m[1],
				'relation'    => true,
				'entity_type' => ($m[2] !== '') ? $m[2] : (($m[1] === 'ca_places') ? '' : 'ind'),
				'rel_type'    => $m[3],
				'split'       => !empty($m[4]),
			];
		}
		// "<table>.<block>.<sub-field>", optionally followed by fixed sub-field values: "%<sub-field>:<value>"
		// ("ca_entities.preferred_labels.forename" is a part of the name of the entity)
		if (preg_match('/^(ca_objects|ca_entities)\.([a-zA-Z0-9_]+)\.([a-zA-Z0-9_]+)((?:%[a-zA-Z0-9_]+:[a-zA-Z0-9_]+)*)$/', $spec, $m)) {
			$fixed = [];
			if (preg_match_all('/%([a-zA-Z0-9_]+):([a-zA-Z0-9_]+)/', $m[4], $mm, PREG_SET_ORDER)) { foreach ($mm as $f) { $fixed[$f[1]] = $f[2]; } }
			return ['table' => $m[1], 'container' => $m[2], 'field' => $m[3], 'fixed' => $fixed, 'modifier' => null];
		}
		if (preg_match('/^(ca_objects|ca_entities)\.([a-zA-Z0-9_]+)(?::([a-z]+))?$/', $spec, $m)) {
			return [
				'table'    => $m[1],
				'field'    => $m[2],
				'modifier' => $m[3] ?? null,
			];
		}
		return null;
	}

	/**
	 * Pour un tag UNIMARC donné, extrait toutes les occurrences sous forme
	 * d'un tableau de maps (subfield_code → valeur). Pour les controlfields
	 * (sans sous-champs), la valeur est rangée sous la clé vide ''.
	 */
	private function _extractMarcOccurrences($record, $tag) {
		$out = [];
		$fields = $record->getFields($tag);
		if (empty($fields)) { return $out; }
		foreach ($fields as $field) {
			$sub_map = []; $all = [];
			if ($field instanceof File_MARC_Control_Field) {
				$sub_map[''] = trim($field->getData());
			} else {
				foreach ($field->getSubfields() as $sf) {
					$code = $sf->getCode();
					// coded data (1XX) is read by position: its leading spaces are kept
					$val  = (substr((string)$tag, 0, 1) === '1') ? rtrim($sf->getData()) : trim($sf->getData());
					if (trim($val) === '') { continue; }
					$sub_map[$code] = isset($sub_map[$code]) ? $sub_map[$code] . ' ' . $val : $val;
					// every value of a repeated sub-field, for the targets that keep them apart (":repeat")
					$all[(string)$code][] = $val;
				}
				if (!empty($sub_map)) { $sub_map['#all'] = $all; }
			}
			if (!empty($sub_map)) { $out[] = $sub_map; }
		}
		return $out;
	}

	/**
	 * Concatène les sous-champs demandés d'une occurrence. Pour un controlfield
	 * (subcodes vide), retourne la valeur unique stockée sous la clé ''.
	 */
	private function _buildOccurrenceValue($occurrence, $subcodes, $separator) {
		if (empty($subcodes)) {
			return $occurrence[''] ?? '';
		}
		$parts = [];
		foreach ($subcodes as $code) {
			if (!empty($occurrence[$code])) { $parts[] = $occurrence[$code]; }
		}
		return implode($separator, $parts);
	}

	# -------------------------------------------------------
	# Helpers : entités liées et déduplication
	# -------------------------------------------------------

	/**
	 * Cherche une `ca_entities` par idno autorité (ex. ppn:029787335) puis par
	 * label préféré exact. Si rien trouvé, crée la fiche avec le type donné.
	 * Retourne l'entity_id ou null en cas d'échec.
	 */
	private function _findOrCreateEntity($name, $entity_type_code, $auth_idno, $locale_id) {
		$name = trim($name);
		if ($name === '') { return null; }

		if ($auth_idno !== '') {
			$db = new Db();
			$res = $db->query("SELECT entity_id FROM ca_entities WHERE idno = ? AND deleted = 0 LIMIT 1", [$auth_idno]);
			if ($res && $res->nextRow()) { return (int)$res->get('entity_id'); }
		}

		// A person is displayed "forename surname"; an organisation keeps its name as is
		$label = ['displayname' => $name, 'surname' => $name];
		if (($entity_type_code ?: 'ind') === 'ind' && preg_match('/^([^,]+),\s*(.+)$/', $name, $m)) {
			$label = ['surname' => trim($m[1]), 'forename' => trim($m[2]), 'displayname' => trim($m[2]).' '.trim($m[1])];
			// "person_displayname = surname_first": the names of the base are written "Surname, Forename"
			if ((string)$this->opo_config->get('person_displayname') === 'surname_first') { $label['displayname'] = $label['surname'].', '.$label['forename']; }
			// a person already in the base is found by surname and forename, however its display name is written
			$res = (new Db())->query("SELECT e.entity_id FROM ca_entities e JOIN ca_entity_labels l ON e.entity_id = l.entity_id
				WHERE l.surname = ? AND l.forename = ? AND l.is_preferred = 1 AND e.deleted = 0 ORDER BY e.entity_id LIMIT 1", [$label['surname'], $label['forename']]);
			if ($res && $res->nextRow()) { return (int)$res->get('entity_id'); }
		}
		$name = $label['displayname'];

		$db = new Db();
		$res = $db->query(
			"SELECT e.entity_id FROM ca_entities e
			 JOIN ca_entity_labels l ON e.entity_id = l.entity_id
			 WHERE l.displayname = ? AND l.is_preferred = 1 AND e.deleted = 0
			 LIMIT 1",
			[$name]
		);
		if ($res && $res->nextRow()) { return (int)$res->get('entity_id'); }

		$t = new ca_entities();
		$t->setMode(ACCESS_WRITE);
		$t->set('type_id',   $entity_type_code ?: 'ind');
		$t->set('locale_id', $locale_id);
		if ($auth_idno !== '') { $t->set('idno', $auth_idno); }
		$t->insert();
		if ($t->numErrors()) { return null; }

		$t->addLabel($label, $locale_id, null, true);

		return $t->getPrimaryKey() ? (int)$t->getPrimaryKey() : null;
	}

	/**
	 * Cherche un lieu par son nom exact, le crée sinon : sous la racine de la hiérarchie "place_hierarchy"
	 * (code d'un élément de la liste place_hierarchies ; à défaut la première), avec le type donné par la
	 * règle ou par "default_place_type". Retourne le place_id ou null.
	 */
	private function _findOrCreatePlace($name, $type_code, $locale_id) {
		$name = trim((string)$name);
		if ($name === '') { return null; }
		$db = new Db();
		$res = $db->query("SELECT p.place_id FROM ca_places p JOIN ca_place_labels l ON l.place_id = p.place_id WHERE l.name = ? AND l.is_preferred = 1 AND p.deleted = 0 AND p.parent_id IS NOT NULL LIMIT 1", [$name]);
		if ($res && $res->nextRow()) { return (int)$res->get('place_id'); }

		$t_list = new ca_lists();
		$hierarchy_code = trim((string)$this->opo_config->get('place_hierarchy'));
		$hierarchy_id = ($hierarchy_code !== '') ? (int)$t_list->getItemIDFromList('place_hierarchies', $hierarchy_code) : 0;
		if (!$hierarchy_id) {
			$res = $db->query("SELECT hierarchy_id, place_id FROM ca_places WHERE parent_id IS NULL AND deleted = 0 ORDER BY place_id LIMIT 1");
			if (!$res || !$res->nextRow()) { return null; }
			$hierarchy_id = (int)$res->get('hierarchy_id');
		}
		$res = $db->query("SELECT place_id FROM ca_places WHERE parent_id IS NULL AND hierarchy_id = ? AND deleted = 0 LIMIT 1", [$hierarchy_id]);
		if (!$res || !$res->nextRow()) { return null; }
		$root_id = (int)$res->get('place_id');

		$type_code = ($type_code !== '') ? $type_code : trim((string)$this->opo_config->get('default_place_type'));
		$t = new ca_places();
		$t->setMode(ACCESS_WRITE);
		if ($type_code !== '') { $t->set('type_id', $type_code); }
		$t->set('locale_id', $locale_id);
		$t->set('hierarchy_id', $hierarchy_id);
		$t->set('parent_id', $root_id);
		$t->insert();
		if ($t->numErrors()) { return null; }
		$t->addLabel(['name' => $name], $locale_id, null, true);
		return $t->getPrimaryKey() ? (int)$t->getPrimaryKey() : null;
	}

	private function _idnoExists($table, $idno) {
		static $col_map = ['ca_objects' => 'object_id', 'ca_entities' => 'entity_id'];
		if (!isset($col_map[$table]) || $idno === '' || $idno === null) { return false; }
		$col = $col_map[$table];
		$db = new Db();
		$res = $db->query("SELECT $col FROM $table WHERE idno = ? AND deleted = 0 LIMIT 1", [$idno]);
		return ($res && $res->nextRow());
	}
	# -------------------------------------------------------
	# -------------------------------------------------------
	# IdéesCulture 25/12/2026 — le chemin de la notice et le nom du mapping viennent du formulaire,
	# donc du navigateur : ils partaient tels quels dans une commande shell.
	# -------------------------------------------------------
	/**
	 * N'accepte qu'une notice écrite par Search() : un fichier « z3950_*.pan » placé directement
	 * dans app/tmp. Rend son chemin réel, ou une chaîne vide.
	 */
	private function _idcNoticeValide($ps_chemin) {
		$vs_tmp = realpath(__CA_APP_DIR__.'/tmp');
		$vs_reel = realpath((string)$ps_chemin);
		if (!$vs_reel || !$vs_tmp || !is_file($vs_reel) || (dirname($vs_reel) !== $vs_tmp)) { return ''; }
		if (!preg_match('/^z3950_[^\/]*\.pan$/', basename($vs_reel))) { return ''; }
		return $vs_reel;
	}
	/**
	 * Cite un argument pour le shell, octet pour octet (escapeshellarg() retire les caractères
	 * accentués quand la locale du processus n'est pas en UTF-8).
	 */
	private function _idcArgShell($ps_valeur) {
		return "'".str_replace("'", "'\\''", (string)$ps_valeur)."'";
	}
}
?>
