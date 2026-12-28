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

		$conf_file       = __CA_APP_DIR__.'/plugins/SimpleZ3950/conf/SimpleZ3950.conf';
		$conf_file_local = __CA_APP_DIR__.'/plugins/SimpleZ3950/conf/local/SimpleZ3950.conf';
		if (file_exists($conf_file_local)) { $conf_file = $conf_file_local; }
		$this->opo_config = Configuration::load($conf_file);

		// Every action requires the plugin to be enabled and a logged in user holding the plugin action.
		// The constructor cannot stop the dispatch by itself: each action checks $this->opb_denied first.
		$this->opb_denied = (
			!$this->opo_config->get('enabled')
			|| !$this->request->isLoggedIn()
			|| !$this->request->user->canDoAction('can_use_simple_z3950_plugin')
		);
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

	# -------------------------------------------------------
	# Functions to render views
	# -------------------------------------------------------
	public function Index($type="") {
		if ($this->opb_denied) { return; }
		// GET : $opa_stat=$this->request->getParameter('stat', pString);
		// SET : $this->view->setVar('queryparameters', $opa_queryparameters);
		if(!function_exists("yaz_connect")) {
			//var_dump("test");die();
			$this->view->setVar("message","L'extension PHP Yaz n'est pas disponible sur ce serveur.");
			$this->render('error_html.php');
		} else {
			$servers = $this->opo_config->get("servers");
			$this->view->setVar("servers",$servers);
			$this->render('index_html.php');
		}
	}

	# -------------------------------------------------------
	public function Lot($type="") {
		if ($this->opb_denied) { return; }
		// GET : $opa_stat=$this->request->getParameter('stat', pString);
		// SET : $this->view->setVar('queryparameters', $opa_queryparameters);
		$this->render('lot_html.php');
	}

	public function Search() {
		if ($this->opb_denied) { return; }
		$servers = $this->opo_config->get("servers");

		$ps_serveur=$this->request->getParameter('serveur', pString);
		$ps_action=$this->request->getParameter('action', pString);
		$ps_search=$this->request->getParameter('search', pString);
		
		// The search is placed between quotes in the RPN query: quotes and backslashes are removed from it
		$ps_search = trim(str_replace(['"', '\\'], ' ', (string)$ps_search));
		if (!is_array($servers) || !isset($servers[$ps_serveur]) || $ps_search === '') {
			$this->view->setVar("message", _t("Choisissez un serveur et saisissez une recherche."));
			$this->render('error_html.php');
			return;
		}
		$va_server = $servers[$ps_serveur];

		if(!function_exists("yaz_connect")) {
			$this->view->setVar("message","L'extension PHP Yaz n'est pas disponible sur ce serveur.");
			$this->render('error_html.php');
		} else {
			if($va_server["user"]) {
				$va_yaz_options=["user"=>$va_server["user"],"password"=>$va_server["password"]];	
			} else {
				$va_yaz_options= null;
			}
			
			$vs_zurl=$va_server["url"];
			if (!$va_yaz_options) {
				$vo_yaz_ressource = yaz_connect($vs_zurl);
			} else {
				$vo_yaz_ressource = yaz_connect($vs_zurl, $va_yaz_options);
			}
			yaz_syntax($vo_yaz_ressource, "unimarc");
			yaz_range($vo_yaz_ressource, 1, 10);

			$request = "@attr 1=".$va_server["attribute"]." "." \"". $ps_search . "\"";

			yaz_search($vo_yaz_ressource, "rpn", $request);
			yaz_wait();
	
			$error = yaz_error($vo_yaz_ressource);

			$files = $previews = $raws = $titles = [];
			$nb_hits = 0;

			if (!empty($error)) {
				$this->view->setVar('message', _t("Erreur Z39.50 : %1", $error));
				$this->render('error_html.php');
				return;
			}

			$nb_hits = yaz_hits($vo_yaz_ressource);
			// `yaz_range(1, 10)` plus haut limite à 10 enregistrements téléchargés ;
			// on borne donc explicitement la boucle pour éviter de demander des
			// records vides (ce qui, avec un `continue` sans `$i++`, aboutissait
			// à une boucle infinie → memory limit → 500).
			$max = min($nb_hits, 10);

			for ($i = 1; $i <= $max; $i++) {
				$rec         = yaz_record($vo_yaz_ressource, $i, "raw");
				$rec_display = yaz_record($vo_yaz_ressource, $i, "string");
				if (empty($rec)) { continue; }

				$target_file = __CA_APP_DIR__."/tmp/z3950_".str_replace([" ",",","!","/","\\"],"",$ps_search)."_".$i.".pan";
				file_put_contents($target_file, $rec);
				$files[] = $target_file;

				$marc = new File_MARC($rec, File_MARC::SOURCE_STRING);
				$first_record_inside_marc = $marc->next();

				$preview = $va_server["preview"];
				preg_match_all("/\^([0-9][0-9][0-9])\/([a-z])/", $va_server["preview"], $matches);
				$fieldcodes    = $matches[1];
				$subfieldcodes = $matches[2];
				$matches       = $matches[0];

				if ($first_record_inside_marc) {
					foreach ($matches as $key => $match) {
						$fields = $first_record_inside_marc->getFields($fieldcodes[$key]);
						foreach ($fields as $f) {
							$subf = $f->getSubfield($subfieldcodes[$key]);
							if (is_bool($subf)) {
								$preview = str_replace($match, "", $preview);
							} else {
								$preview = str_replace($match, htmlspecialchars($subf->getData(), ENT_QUOTES, 'UTF-8'), $preview);
							}
						}
					}
				}
				$previews[] = $rec_display;
				// Placeholders left without a value are dropped from the title line
				$preview = preg_replace("/\\^[0-9]{3}\\/[a-z]/", "", $preview);

				// Cleanup preview before sending
				$preview = preg_replace('/(\s*,)+/', ',', $preview);
				$preview = trim($preview, ", ");
				$preview = str_replace(",", ", ", $preview);
				$preview = preg_replace('/\s{2,}/', ' ', $preview);
				$titles[] = $preview;

				$raws[] = $rec;
			}

			$this->view->setVar("nb_results",      count($files));
			$this->view->setVar("nb_total_hits",   $nb_hits);
			$this->view->setVar("files",           $files);
			$this->view->setVar("previews",        $previews);
			$this->view->setVar("raws",            $raws);
			$this->view->setVar("titles",          $titles);
			$this->view->setVar("import_disabled", (bool)$this->opo_config->get('import_disabled'));
			$this->render('search_results_html.php');
		}

	}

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

		$mappings = $this->opo_config->getAssoc('mappings');
		if (is_array($mappings) && !empty($mappings)) {
			return $this->_importViaConfMapping($files, $mappings);
		}
		// Backward compat : ancien comportement via caUtils + mapping XLSX externe
		return $this->_importViaCaUtils($files);
	}

	# -------------------------------------------------------
	# Import — voie historique (caUtils + mapping XLSX `z3950_import_marc`)
	# -------------------------------------------------------
	private function _importViaCaUtils($files) {
		$commands = [];
		$outputs  = [];
		foreach ($files as $filepath) {
			$command = "cd ".__CA_BASE_DIR__."/support && ./bin/caUtils import-data -s ".$this->_idcArgShell($filepath)." -m z3950_import_marc -f marc -l . -d DEBUG";
			exec($command, $output, $return_var);
			$commands[] = $command;
			$outputs[]  = $output;
		}
		$this->view->setVar('outputs',  $outputs);
		$this->view->setVar('commands', $commands);
		$this->render('import_html.php');
	}

	# -------------------------------------------------------
	# Import — voie conf-driven : parsing UNIMARC en PHP + application
	# des règles déclarées dans `mappings.unimarc` (ou `marc21`) du conf
	# -------------------------------------------------------
	private function _importViaConfMapping($files, $mappings) {
		$vn_locale_id = $this->_localeId();

		$vs_default_type = (string)$this->opo_config->get('default_type') ?: 'object';
		// Z39.50 notices are asked for in UNIMARC. A notice fetched by SRU says its format in its file name
		// (z3950_sru-marc21-...): the mapping of that format is then applied.
		$rules_by_format = [];
		foreach (['unimarc', 'marc21'] as $vs_known) { if (isset($mappings[$vs_known]) && is_array($mappings[$vs_known]) && !empty($mappings[$vs_known])) { $rules_by_format[$vs_known] = $mappings[$vs_known]; } }

		$results = [];
		foreach ($files as $filepath) {
			if (!file_exists($filepath)) {
				$results[] = ['file' => $filepath, 'status' => 'error', 'message' => _t("Fichier introuvable")];
				continue;
			}
			$vs_format = preg_match('/^z3950_sru-(unimarc|marc21)-/', basename($filepath), $va_m) ? $va_m[1] : 'unimarc';
			if (!isset($rules_by_format[$vs_format])) {
				$results[] = ['file' => $filepath, 'status' => 'error', 'message' => _t("Aucun mapping configuré pour le format %1 dans `mappings`.", $vs_format)];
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

			$extract = $this->_applyMappingRules($marc_record, $rules, $vs_format);

			// Dédup par idno si le mapping en fournit un
			if (!empty($extract['idno']) && $this->_idnoExists('ca_objects', $extract['idno'])) {
				$results[] = [
					'file'    => $filepath,
					'idno'    => $extract['idno'],
					'title'   => $extract['preferred_label'],
					'status'  => 'skip',
					'message' => _t("Déjà importé (idno %1)", $extract['idno']),
				];
				continue;
			}

			$t_object = new ca_objects();
			$t_object->setMode(ACCESS_WRITE);
			$t_object->set('type_id',   $vs_default_type);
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

			$title = $extract['preferred_label'] !== '' ? $extract['preferred_label'] : '(sans titre)';
			$t_object->addLabel(['name' => $title], $vn_locale_id, null, true);

			// One save per field: an unknown element or a refused value (ex. a date CollectiveAccess
			// cannot read) only loses that field, the record is still created.
			$left_out = [];
			foreach ($extract['attributes'] as $element_code => $value) {
				if (trim($value) === '') { continue; }
				if (!ca_metadata_elements::getElementID($element_code)) {
					$left_out[] = _t("champ « %1 » absent de la base", $element_code);
					continue;
				}
				$t_object->addAttribute([$element_code => $value, 'locale_id' => $vn_locale_id], $element_code);
				$t_object->update();
				if ($t_object->numErrors()) {
					$left_out[] = _t("%1 : valeur refusée (%2)", $element_code, join(', ', $t_object->getErrors()));
					$t_object->clearErrors();
					$t_object->load($t_object->getPrimaryKey());
					$t_object->setMode(ACCESS_WRITE);
				}
			}

			foreach ($extract['containers'] as $block) {
				if (!ca_metadata_elements::getElementID($block['element'])) {
					$left_out[] = _t("champ « %1 » absent de la base", $block['element']);
					continue;
				}
				$t_object->addAttribute(array_merge($block['values'], ['locale_id' => $vn_locale_id]), $block['element']);
				$t_object->update();
				if ($t_object->numErrors()) {
					$left_out[] = _t("%1 : valeur refusée (%2)", $block['element'], join(', ', $t_object->getErrors()));
					$t_object->clearErrors();
					$t_object->load($t_object->getPrimaryKey());
					$t_object->setMode(ACCESS_WRITE);
				}
			}

			$rank_element = (string)$this->opo_config->get('responsibility_rank_element');
			$entity_msgs = [];
			foreach ($extract['entity_relations'] as $rel) {
				$entity_id = $this->_findOrCreateEntity($rel['name'], $rel['entity_type'], $rel['auth_idno'], $vn_locale_id);
				if ($entity_id) {
					$ok = $t_object->addRelationship('ca_entities', $entity_id, $rel['rel_type']);
					if ($ok) {
						$entity_msgs[] = $rel['name'];
						// rank of the responsibility (main, other main, secondary), kept on the relationship itself
						if ($rank_element !== '' && !empty($rel['rank']) && is_object($ok) && ca_metadata_elements::getElementID($rank_element)) {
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
			}

			$msg = _t("Fiche créée — id %1", $t_object->getPrimaryKey());
			if (!empty($entity_msgs)) {
				$msg .= ' — ' . _t("entités liées : %1", join(', ', $entity_msgs));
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
				'object_id' => $t_object->getPrimaryKey(),
			];
		}

		$this->view->setVar('results', $results);
		$this->render('import_html.php');
	}

	# -------------------------------------------------------
	# Helpers : parsing du mapping et extraction MARC
	# -------------------------------------------------------

	/**
	 * Applique les règles de mapping à une notice MARC parsée.
	 * Retourne une structure : [idno, preferred_label, attributes, entity_relations].
	 */
	private function _applyMappingRules($marc_record, $rules, $format='unimarc') {
		$extract = [
			'idno'             => null,
			'preferred_label'  => '',
			'attributes'       => [],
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

			$occurrences = $this->_extractMarcOccurrences($marc_record, $src['tag']);
			foreach ($occurrences as $occ_index => $occ) {
				if ($tgt['table'] === 'ca_objects' && !empty($tgt['container'])) {
					// One value of the block per occurrence of the MARC field: the sub-fields of a same
					// occurrence, whatever the rule they come from, land in the same value
					$value = $this->_buildOccurrenceValue($occ, $src['subcodes'], ' ');
					if ($value === '') { continue; }
					$key = $src['tag'].'#'.$occ_index.'#'.$tgt['container'];
					if (!isset($extract['containers'][$key])) { $extract['containers'][$key] = ['element' => $tgt['container'], 'values' => []]; }
					$extract['containers'][$key]['values'][$tgt['field']] = $value;
					foreach ($tgt['fixed'] as $sub_code => $sub_value) { $extract['containers'][$key]['values'][$sub_code] = $sub_value; }
					continue;
				}
				if ($tgt['table'] === 'ca_entities') {
					// "surname, forename": _findOrCreateEntity() splits a person name on the comma
					$name = $this->_buildOccurrenceValue($occ, $src['subcodes'], ', ');
					if ($name === '') { continue; }
					$auth_idno = isset($occ['3']) && $occ['3'] !== '' ? 'ppn:' . $occ['3'] : '';
					$function = isset($occ['4']) ? trim(explode(' ', $occ['4'])[0]) : '';
					$extract['entity_relations'][] = [
						'entity_type' => $tgt['entity_type'] ?? 'ind',
						'rel_type'    => (is_array($function_relations) && $function !== '' && !empty($function_relations[$function])) ? $function_relations[$function] : $tgt['rel_type'],
						'name'        => $name,
						'auth_idno'   => $auth_idno,
						'rank'        => (is_array($responsibility_ranks) && !empty($responsibility_ranks[$src['tag']])) ? $responsibility_ranks[$src['tag']] : '',
					];
					continue;
				}
				if ($tgt['table'] !== 'ca_objects') { continue; }

				if ($tgt['field'] === 'preferred_labels') {
					$value = $this->_buildOccurrenceValue($occ, $src['subcodes'], ' ');
					if ($value === '') { continue; }
					if ($tgt['modifier'] === 'append' && $extract['preferred_label'] !== '') {
						$extract['preferred_label'] .= ' ' . $value;
					} else {
						$extract['preferred_label'] = $value;
					}
				} elseif ($tgt['field'] === 'idno') {
					$value = $this->_buildOccurrenceValue($occ, $src['subcodes'], '');
					if ($extract['idno'] === null && $value !== '') {
						$extract['idno'] = $value;
					}
				} else {
					$value = $this->_buildOccurrenceValue($occ, $src['subcodes'], ' ');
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
		if (preg_match('/^ca_entities(?:\[([a-z0-9_]+)\])?%relation:([a-zA-Z0-9_]+)$/', $spec, $m)) {
			return [
				'table'       => 'ca_entities',
				'entity_type' => $m[1] !== '' ? $m[1] : 'ind',
				'rel_type'    => $m[2],
			];
		}
		// "ca_objects.<block>.<sub-field>", optionally followed by fixed sub-field values: "%<sub-field>:<value>"
		if (preg_match('/^ca_objects\.([a-zA-Z0-9_]+)\.([a-zA-Z0-9_]+)((?:%[a-zA-Z0-9_]+:[a-zA-Z0-9_]+)*)$/', $spec, $m)) {
			$fixed = [];
			if (preg_match_all('/%([a-zA-Z0-9_]+):([a-zA-Z0-9_]+)/', $m[3], $mm, PREG_SET_ORDER)) { foreach ($mm as $f) { $fixed[$f[1]] = $f[2]; } }
			return ['table' => 'ca_objects', 'container' => $m[1], 'field' => $m[2], 'fixed' => $fixed, 'modifier' => null];
		}
		if (preg_match('/^ca_objects\.([a-zA-Z0-9_]+)(?::([a-z]+))?$/', $spec, $m)) {
			return [
				'table'    => 'ca_objects',
				'field'    => $m[1],
				'modifier' => $m[2] ?? null,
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
			$sub_map = [];
			if ($field instanceof File_MARC_Control_Field) {
				$sub_map[''] = trim($field->getData());
			} else {
				foreach ($field->getSubfields() as $sf) {
					$code = $sf->getCode();
					$val  = trim($sf->getData());
					if ($val === '') { continue; }
					$sub_map[$code] = isset($sub_map[$code]) ? $sub_map[$code] . ' ' . $val : $val;
				}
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
