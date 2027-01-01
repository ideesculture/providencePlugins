<?php
/* ----------------------------------------------------------------------
 * SimpleSudocController.php
 * ----------------------------------------------------------------------
 * CollectiveAccess
 *
 * Contrôleur du plugin d'import SUDOC (ABES).
 * Utilise l'API SRU publique du SUDOC en demandant des notices UNIMARC
 * (le schéma Dublin Core ne contient pas le PPN, indispensable pour
 * créer une fiche unique).
 *
 * Identifiants acceptés : PPN, ISBN-10/13, ISSN.
 * Modes de recherche : par identifiant ou par texte libre (titre/auteur).
 * ----------------------------------------------------------------------
 */

require_once(__CA_LIB_DIR__ . '/Configuration.php');
require_once(__CA_MODELS_DIR__ . '/ca_objects.php');
require_once(__CA_MODELS_DIR__ . '/ca_locales.php');
require_once(__CA_MODELS_DIR__ . '/ca_metadata_elements.php');

class SimpleSudocController extends ActionController {
	# -------------------------------------------------------
	protected $opo_config;
	protected $opb_denied = true; // true when the current user may not use the plugin

	const SRU_URL = 'https://www.sudoc.abes.fr/cbs/sru';

	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths = null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$this->opo_config = self::loadConfig();

		// Every action requires the plugin to be enabled and a logged in user holding the plugin action.
		// The constructor cannot stop the dispatch by itself: each action checks $this->opb_denied first.
		$this->opb_denied = (
			!$this->opo_config->get('enabled')
			|| !$this->request->isLoggedIn()
			|| !$this->request->user->canDoAction('can_use_simple_sudoc_plugin')
		);
		if ($this->opb_denied) {
			$this->response->setRedirect($this->request->config->get('error_display_url') . '/n/2320?r=' . urlencode($this->request->getFullUrlPath()));
		}
	}

	# -------------------------------------------------------
	# Shared helpers: configuration, access, locale, field mapping
	# -------------------------------------------------------
	/**
	 * Loads the plugin configuration; a file in conf/local/ replaces the delivered one.
	 */
	public static function loadConfig() {
		$base = __CA_APP_DIR__ . '/plugins/SimpleSudoc/conf/';
		return Configuration::load(file_exists($base . 'local/SimpleSudoc.conf') ? $base . 'local/SimpleSudoc.conf' : $base . 'SimpleSudoc.conf');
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

	/**
	 * Copies the values of a source record to the metadata elements named in the
	 * "field_mapping" setting (source field = element code). Fields without a target,
	 * unknown elements and refused values are skipped and reported, never fatal.
	 * @return array human readable list of what was left out
	 */
	private function _applyFieldMapping($t_object, array $rec, $locale_id) {
		$mapping = $this->opo_config->getAssoc('field_mapping');
		$left_out = [];
		if (!is_array($mapping)) { return $left_out; }
		foreach ($mapping as $rec_key => $element_code) {
			$element_code = trim((string)$element_code);
			$value = isset($rec[$rec_key]) ? trim((string)$rec[$rec_key]) : '';
			if ($element_code === '' || $value === '') { continue; }
			if (!ca_metadata_elements::getElementID($element_code)) {
				$left_out[] = _t('%1 : champ « %2 » absent de la base', $rec_key, $element_code);
				continue;
			}
			// One save per field: a refused value (ex. a date CollectiveAccess cannot read) only loses that field
			$t_object->addAttribute([$element_code => $value, 'locale_id' => $locale_id], $element_code);
			$t_object->update();
			if ($t_object->numErrors()) {
				$left_out[] = _t('%1 : valeur refusée (%2)', $rec_key, join(', ', $t_object->getErrors()));
				$t_object->clearErrors();
				$t_object->load($t_object->getPrimaryKey());
				$t_object->setMode(ACCESS_WRITE);
			}
		}
		return $left_out;
	}

	# -------------------------------------------------------
	public function Index() {
		if ($this->opb_denied) { return; }
		$this->view->setVar('max_results', (int)$this->opo_config->get('max_results') ?: 20);
		$this->render('index_html.php');
	}

	# -------------------------------------------------------
	# Search — interrogation SRU SUDOC
	# -------------------------------------------------------
	public function Search() {
		if ($this->opb_denied) { return; }
		$ps_mode   = $this->request->getParameter('mode',   pString); // 'id' | 'text'
		$ps_search = trim((string)$this->request->getParameter('search', pString));

		if ($ps_search === '') {
			$this->view->setVar('error', _t('Veuillez saisir un identifiant (PPN, ISBN, ISSN) ou des termes de recherche.'));
			$this->render('error_html.php');
			return;
		}

		$records = [];
		$failed  = [];

		if ($ps_mode === 'id') {
			$ids = preg_split('/[\s,;]+/', $ps_search, -1, PREG_SPLIT_NO_EMPTY);
			$first = true;
			foreach ($ids as $id) {
				$index = $this->_detectIdIndex($id);
				if (!$index) { $failed[] = $id; continue; }
				if (!$first) { $this->_rateLimit(); }
				$first = false;
				$clean = preg_replace('/[\s\-]/', '', strtoupper($id));
				$found = $this->_sru($index . '=' . $clean, 1);
				if ($found === false) {
					$this->view->setVar('error', _t('Erreur lors de la communication avec le SUDOC (SRU).'));
					$this->render('error_html.php');
					return;
				}
				if (empty($found)) { $failed[] = $id; continue; }
				$records[] = $found[0];
			}
			if (empty($records)) {
				$this->view->setVar('error', _t('Aucune notice SUDOC trouvée pour : %1', join(', ', $failed)));
				$this->render('error_html.php');
				return;
			}
		} else {
			$max = (int)$this->opo_config->get('max_results') ?: 20;
			$cql = sprintf('(mti all "%1$s" or aut all "%1$s")', addslashes($ps_search));
			$found = $this->_sru($cql, $max);
			if ($found === false) {
				$this->view->setVar('error', _t('Erreur lors de la communication avec le SUDOC (SRU).'));
				$this->render('error_html.php');
				return;
			}
			if (empty($found)) {
				$this->view->setVar('error', _t('Aucun résultat SUDOC pour : %1', htmlspecialchars($ps_search)));
				$this->render('error_html.php');
				return;
			}
			$records = $found;
		}

		// Détection des doublons (PPN déjà présent dans ca_objects.idno)
		$existing = [];
		foreach ($records as $r) {
			if (!empty($r['ppn']) && $this->_ppnExists($r['ppn'])) {
				$existing[] = $r['ppn'];
			}
		}

		$this->view->setVar('records',       $records);
		$this->view->setVar('existing_ppns', $existing);
		$this->view->setVar('mode',          $ps_mode);
		$this->view->setVar('search',        $ps_search);
		$this->render('search_results_html.php');
	}

	# -------------------------------------------------------
	# Import — création des ca_objects
	# -------------------------------------------------------
	public function Import() {
		if ($this->opb_denied) { return; }
		$ps_json    = (string)$this->request->getParameter('records_json', pString);
		$va_records = json_decode($ps_json, true);

		if (empty($va_records) || !is_array($va_records)) {
			$this->view->setVar('error', _t('Aucune notice sélectionnée pour l\'import.'));
			$this->render('error_html.php');
			return;
		}

		$vn_locale_id = $this->_localeId();
		$vs_default_type = (string)$this->opo_config->get('default_type') ?: 'book';
		$va_type_mapping = $this->opo_config->getAssoc('type_mapping');

		$results = [];
		foreach ($va_records as $rec) {
			$ppn   = isset($rec['ppn'])   ? trim((string)$rec['ppn'])   : '';
			$title = isset($rec['title']) ? trim((string)$rec['title']) : '';
			if (!$title) { $title = '(sans titre)'; }

			if (!preg_match('/^[0-9]{4,9}[0-9Xx]?$/', $ppn)) { $ppn = ''; }
			if ($ppn === '') {
				$results[] = ['ppn' => '', 'title' => $title, 'status' => 'error', 'message' => _t('PPN manquant')];
				continue;
			}

			if ($this->_ppnExists($ppn)) {
				$results[] = ['ppn' => $ppn, 'title' => $title, 'status' => 'skip', 'message' => _t('Déjà importé (PPN %1)', $ppn)];
				continue;
			}

			$t_object = new ca_objects();
			$t_object->setMode(ACCESS_WRITE);
			// Bibliographic level of the UNIMARC leader (m = monograph, s = serial...) picks the record type
			$level = strtolower(substr((string)($rec['type'] ?? ''), 1, 1));
			$type_code = (is_array($va_type_mapping) && $level !== '' && !empty($va_type_mapping[$level])) ? $va_type_mapping[$level] : $vs_default_type;
			$t_object->set('type_id',   $type_code);
			$t_object->set('locale_id', $vn_locale_id);
			$t_object->set('idno',      $ppn);
			$t_object->insert();

			if ($t_object->numErrors()) {
				$results[] = [
					'ppn'     => $ppn,
					'title'   => $title,
					'status'  => 'error',
					'message' => _t('Erreur création fiche : %1', join(', ', $t_object->getErrors())),
				];
				continue;
			}

			$t_object->addLabel(['name' => $title], $vn_locale_id, null, true);

			// Source fields are copied to the elements named in the configuration (field_mapping)
			$left_out = $this->_applyFieldMapping($t_object, $rec, $vn_locale_id);

			$t_object->update();

			if ($t_object->numErrors()) {
				$results[] = [
					'ppn'     => $ppn,
					'title'   => $title,
					'status'  => 'error',
					'message' => _t('Erreur mise à jour attributs : %1', join(', ', $t_object->getErrors())),
				];
				continue;
			}

			$results[] = [
				'ppn'       => $ppn,
				'title'     => $title,
				'status'    => 'ok',
				'message'   => _t('Fiche créée — id %1', $t_object->getPrimaryKey()) . (sizeof($left_out) ? ' — ' . _t('non repris : %1', join(' ; ', $left_out)) : ''),
				'object_id' => $t_object->getPrimaryKey(),
			];
		}

		$this->view->setVar('results', $results);
		$this->render('import_html.php');
	}

	# -------------------------------------------------------
	# Méthodes privées
	# -------------------------------------------------------

	/**
	 * Recherche SRU SUDOC en récupérant des notices UNIMARC.
	 * Reçoit une expression CQL (ex. `ppn=123`, `mti all "guerre"`).
	 * Retourne un tableau de notices "DC-like" parsées (incluant le PPN),
	 * un tableau vide si aucun résultat, ou false en cas d'erreur HTTP.
	 */
	private function _sru($cql, $max) {
		$params = [
			'version'        => '1.1',
			'operation'      => 'searchRetrieve',
			'query'          => $cql,
			'recordSchema'   => 'unimarc',
			'maximumRecords' => $max,
		];
		$url = self::SRU_URL . '?' . http_build_query($params);
		$xml_string = $this->_httpGet($url);
		if ($xml_string === false) { return false; }

		libxml_use_internal_errors(true);
		$xml = simplexml_load_string($xml_string);
		if ($xml === false) { return false; }

		$xml->registerXPathNamespace('srw', 'http://www.loc.gov/zing/srw/');

		$nodes = $xml->xpath('//srw:record/srw:recordData/record');
		if (!is_array($nodes)) { return []; }
		$out = [];
		foreach ($nodes as $rec_node) {
			$rec = $this->_parseUnimarcRecord($rec_node);
			if ($rec) { $out[] = $rec; }
		}
		return $out;
	}

	/**
	 * Parse un node UNIMARC <record> et le projette sur une structure
	 * DC-like utilisée par les vues et la méthode Import().
	 */
	private function _parseUnimarcRecord($rec) {
		// PPN = controlfield 001
		$ppn = '';
		foreach ($rec->controlfield as $cf) {
			if ((string)$cf['tag'] === '001') { $ppn = trim((string)$cf); break; }
		}

		// Helper pour récupérer les sous-champs d'un datafield donné
		$getSub = function($tag, $code, $first_only = false) use ($rec) {
			$out = [];
			foreach ($rec->datafield as $df) {
				if ((string)$df['tag'] !== (string)$tag) { continue; }
				foreach ($df->subfield as $sf) {
					if ((string)$sf['code'] === (string)$code) {
						$v = trim((string)$sf);
						if ($v !== '') {
							$out[] = $v;
							if ($first_only) { return $out; }
						}
					}
				}
			}
			return $out;
		};

		// Titre : 200$a (+ 200$e sous-titre éventuel)
		$titles_a = $getSub('200', 'a');
		$titles_e = $getSub('200', 'e');
		$title = trim(implode(' — ', array_filter([implode(' / ', $titles_a), implode(' / ', $titles_e)])));

		// Auteurs : on collecte sur 700/701/702 (personnes) et 710/711/712 (collectivités)
		$authors = [];
		foreach (['700', '701', '702', '710', '711', '712'] as $tag) {
			foreach ($rec->datafield as $df) {
				if ((string)$df['tag'] !== $tag) { continue; }
				$a = $b = '';
				foreach ($df->subfield as $sf) {
					if ((string)$sf['code'] === 'a') { $a = trim((string)$sf); }
					if ((string)$sf['code'] === 'b') { $b = trim((string)$sf); }
				}
				$full = trim($a . ($b ? ', ' . $b : ''));
				if ($full !== '') { $authors[] = $full; }
			}
		}

		// Édition : 210$a (lieu), 210$c (éditeur), 210$d (date)
		// (214 replaces 210 in records catalogued under RDA-FR)
		$pub_tag = sizeof($getSub('210', 'a')) || sizeof($getSub('210', 'c')) || sizeof($getSub('210', 'd')) ? '210' : '214';
		$pub_a = array_unique($getSub($pub_tag, 'a'));
		$pub_c = array_unique($getSub($pub_tag, 'c'));
		$pub_d = array_unique($getSub($pub_tag, 'd'));
		$publisher = trim(implode(', ', array_filter([
			implode(' ; ', $pub_a),
			implode(' ; ', $pub_c),
		])));
		$date = implode(' / ', $pub_d);

		// Description : 330$a (résumé) et 300$a (notes)
		$desc_330 = $getSub('330', 'a');
		$desc_300 = $getSub('300', 'a');
		$description = trim(implode("\n\n", array_merge($desc_330, $desc_300)));

		// Sujets : 606$a (sujet matière), 610$a (mots-clés libres), 600/601/602/607
		$subjects = [];
		foreach (['606', '607', '610', '600', '601', '602'] as $tag) {
			$subjects = array_merge($subjects, $getSub($tag, 'a'));
		}
		$subject = implode('; ', array_unique(array_filter($subjects)));

		// Source / cote : 035$a (numéro source) — surtout pour info
		$source_035 = $getSub('035', 'a');
		$source = implode('; ', $source_035);

		// URL : 856$u si présent, sinon URL canonique sudoc
		$url_856 = $getSub('856', 'u');
		$url = !empty($url_856) ? $url_856[0] : ($ppn ? 'https://www.sudoc.fr/' . $ppn : '');

		// ISBN : 010$a ; ISSN : 011$a
		$isbn = implode(' ; ', $getSub('010', 'a'));
		$issn = implode(' ; ', $getSub('011', 'a'));

		// Type de document UNIMARC : leader[6] = type, leader[7] = niveau bibliographique
		$leader = (string)$rec->leader;
		$type_marc = strlen($leader) > 7 ? substr($leader, 6, 2) : '';

		if ($ppn === '' && $title === '') { return null; }

		return [
			'ppn'         => $ppn,
			'title'       => $title !== '' ? $title : '(sans titre)',
			'creator'     => implode('; ', $authors),
			'date'        => $date,
			'description' => $description,
			'publisher'   => $publisher,
			'subject'     => $subject,
			'source'      => $source,
			'url'         => $url,
			'type'        => $type_marc,
			'isbn'        => $isbn,
			'issn'        => $issn,
		];
	}

	/**
	 * Détecte le type d'identifiant et renvoie l'index CQL SUDOC associé.
	 * - 8 caractères (7 chiffres + chiffre/X)            → ISSN (`isn`)
	 * - 10 ou 13 caractères (chiffres + X possible final) → ISBN (`isb`)
	 * - 5-9 chiffres (avec X final possible)              → PPN  (`ppn`)
	 * Renvoie null si non reconnu.
	 */
	private function _detectIdIndex($id) {
		$clean = strtoupper(preg_replace('/[\s\-]/', '', $id));
		if (preg_match('/^\d{7}[\dX]$/', $clean)) { return 'isn'; }
		if (preg_match('/^\d{9}[\dX]$/', $clean) || preg_match('/^\d{12}[\dX]$/', $clean)) { return 'isb'; }
		if (preg_match('/^\d{4,9}[\dX]?$/', $clean)) { return 'ppn'; }
		return null;
	}

	private function _ppnExists($ppn) {
		$db = new Db();
		$res = $db->query(
			"SELECT object_id FROM ca_objects WHERE idno = ? AND deleted = 0 LIMIT 1",
			[$ppn]
		);
		return ($res && $res->nextRow());
	}

	private function _rateLimit() {
		$delay = (int)$this->opo_config->get('rate_limit_delay');
		if ($delay < 1) { $delay = 1; }
		sleep($delay);
	}

	private function _httpGet($url) {
		$ua = (string)$this->opo_config->get('user_agent') ?: 'CollectiveAccess/SimpleSudocPlugin';
		if (function_exists('curl_init')) {
			$ch = curl_init($url);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_TIMEOUT, 30);
			curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
			curl_setopt($ch, CURLOPT_USERAGENT, $ua);
			$data = curl_exec($ch);
			$err  = curl_error($ch);
			curl_close($ch);
			return ($err || $data === false) ? false : $data;
		}
		$ctx = stream_context_create(['http' => [
			'timeout'         => 30,
			'user_agent'      => $ua,
			'follow_location' => true,
		]]);
		$data = @file_get_contents($url, false, $ctx);
		return ($data === false) ? false : $data;
	}
}
