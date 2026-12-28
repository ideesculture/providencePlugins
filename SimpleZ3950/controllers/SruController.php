<?php
/**
 * Search of library catalogues by SRU (Search/Retrieve via URL, over HTTP), import through the mapping of SimpleZ3950.
 *   Index  (GET)        form: catalogue, index, words
 *   Search (GET, POST)  notices found; those ticked are sent to SimpleZ3950/Import
 * A notice is written to app/tmp as a MARC record (ISO 2709), as the Z39.50 search does, with its format
 * (UNIMARC or MARC 21) in its file name: the import then applies the mapping of that format.
 */
require_once(__CA_LIB_DIR__.'/Configuration.php');

class SruController extends ActionController {
	# -------------------------------------------------------
	const MAX_RECORDS = 10;	// notices shown, unless the catalogue has its own "max_records"
	protected $opo_config;
	protected $opb_denied = true;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		// conf/SimpleZ3950.conf, with conf/local/SimpleZ3950.conf read over it key by key
		require_once(__CA_APP_DIR__.'/plugins/SimpleZ3950/lib/SimpleZ3950Settings.php');
		$this->opo_config = SimpleZ3950Settings::load(__CA_APP_DIR__.'/plugins/SimpleZ3950');
		// same rule as the Z39.50 screens: plugin enabled and user allowed to use it
		$this->opb_denied = !$this->opo_config->allowed($this->request);
		if ($this->opb_denied) {
			$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
		}
	}
	# -------------------------------------------------------
	/** Catalogues of the configuration that have an address and at least one index */
	private function _servers() : array {
		$servers = $this->opo_config->getAssoc('sru_servers');
		$out = [];
		foreach (is_array($servers) ? $servers : [] as $code => $server) {
			if (!is_array($server) || !preg_match('!^https?://!', (string)($server['url'] ?? '')) || !is_array($server['indexes'] ?? null) || !sizeof($server['indexes'])) { continue; }
			$server['format'] = (strtolower((string)($server['format'] ?? '')) === 'marc21') ? 'marc21' : 'unimarc';
			// a catalogue of authority records: its notices become entities ("table = ca_entities" or "record_type = authority")
			$server['authority'] = ((strtolower((string)($server['table'] ?? '')) === 'ca_entities') || (strtolower((string)($server['record_type'] ?? '')) === 'authority'));
			$out[(string)$code] = $server;
		}
		return $out;
	}
	# -------------------------------------------------------
	public function Index() {
		if ($this->opb_denied) { return; }
		$this->view->setVar('servers', $this->_servers());
		$this->view->setVar('index_labels', $this->_indexLabels());
		$this->render('sru_index_html.php');
	}
	# -------------------------------------------------------
	private function _indexLabels() : array {
		return ['isbn' => _t('ISBN'), 'title' => _t('Mots du titre'), 'author' => _t('Auteur'), 'name' => _t('Nom'), 'any' => _t('Tous les mots')];
	}
	# -------------------------------------------------------
	/** Reads an address; null and a readable message on failure */
	private function _fetch(string $url, &$error=null) : ?string {
		$o_curl = curl_init($url);
		curl_setopt_array($o_curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 40,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_USERAGENT => 'CollectiveAccess (SimpleZ3950 SRU)']);
		$body = curl_exec($o_curl);
		$code = (int)curl_getinfo($o_curl, CURLINFO_HTTP_CODE);
		$curl_error = curl_error($o_curl);
		curl_close($o_curl);
		if (($body === false) || ($code >= 400)) { $error = _t("Le catalogue ne répond pas correctement (%1).", $curl_error ?: 'HTTP '.$code); return null; }
		return (string)$body;
	}
	# -------------------------------------------------------
	/** First child element of a node with a local name, whatever its namespace */
	private static function _children(DOMNode $node, string $local_name) : array {
		$out = [];
		foreach ($node->childNodes as $child) { if (($child instanceof DOMElement) && ($child->localName === $local_name)) { $out[] = $child; } }
		return $out;
	}
	# -------------------------------------------------------
	/** MARC 21 cataloguing ends a sub-field with the ISBD sign of the next one ("Title /", "Paris :"): taken off */
	private static function _clean(string $value, string $format, string $tag) : string {
		// UNIMARC coded data (1XX) is read by position: its spaces are kept as they come
		if (($format === 'unimarc') && (substr($tag, 0, 1) === '1')) { return rtrim($value, "\r\n"); }
		$value = trim(preg_replace('/\s+/u', ' ', $value));
		if (($format === 'marc21') && preg_match('/^(1|2|3|4|7)\d\d$/', $tag)) { $value = trim(preg_replace('!\s*[/:;,=]$!u', '', $value)); }
		return $value;
	}
	# -------------------------------------------------------
	/** MARC records of an SRU answer, whatever the namespace of the MARC XML (MARCXML, MarcXchange...) */
	private function _records(string $xml, string $format, &$total, &$error) : array {
		$total = 0;
		$dom = new DOMDocument();
		if (!@$dom->loadXML($xml, LIBXML_NONET)) { $error = _t("La réponse du catalogue n'est pas lisible."); return []; }
		$xpath = new DOMXPath($dom);
		$node = $xpath->query('//*[local-name()="numberOfRecords"]')->item(0);
		$total = $node ? (int)$node->textContent : 0;
		if (!$total && ($diagnostic = $xpath->query('//*[local-name()="diagnostic"]/*[local-name()="message"]')->item(0))) { $error = _t("Le catalogue refuse la recherche : %1", trim($diagnostic->textContent)); return []; }
		$records = [];
		foreach ($xpath->query('//*[local-name()="recordData"]//*[local-name()="record"][*[local-name()="datafield"] or *[local-name()="controlfield"]]') as $node) {
			$record = new File_MARC_Record();
			$leader = self::_children($node, 'leader');
			if (sizeof($leader) && (strlen($leader[0]->textContent) === 24)) { $record->setLeader($leader[0]->textContent); }
			foreach (self::_children($node, 'controlfield') as $field) {
				$tag = (string)$field->getAttribute('tag');
				if (preg_match('/^\d{3}$/', $tag)) { $record->appendField(new File_MARC_Control_Field($tag, trim($field->textContent))); }
			}
			foreach (self::_children($node, 'datafield') as $field) {
				$tag = (string)$field->getAttribute('tag');
				if (!preg_match('/^\d{3}$/', $tag)) { continue; }
				$subfields = [];
				foreach (self::_children($field, 'subfield') as $subfield) {
					$code = (string)$subfield->getAttribute('code');
					$value = self::_clean($subfield->textContent, $format, $tag);
					if (($code !== '') && (trim($value) !== '')) { $subfields[] = new File_MARC_Subfield(substr($code, 0, 1), $value); }
				}
				if (!sizeof($subfields)) { continue; }
				$ind = fn($name) => (strlen($v = (string)$field->getAttribute($name)) === 1) ? $v : ' ';
				$record->appendField(new File_MARC_Data_Field($tag, $subfields, $ind('ind1'), $ind('ind2')));
			}
			$records[] = $record;
		}
		return $records;
	}
	# -------------------------------------------------------
	/** Title line of a notice from the preview template of its catalogue ("^245/c, <i>^245/a</i>") */
	private static function _title(File_MARC_Record $record, string $template) : string {
		$title = preg_replace_callback('/\^([0-9]{3})\/([a-z0-9])/', function($m) use ($record) {
			foreach ($record->getFields($m[1]) as $field) {
				if (($field instanceof File_MARC_Data_Field) && ($subfield = $field->getSubfield($m[2]))) { return htmlspecialchars($subfield->getData(), ENT_QUOTES, 'UTF-8'); }
			}
			return '';
		}, $template);
		$title = preg_replace('/(\s*,)+/', ',', (string)$title);
		return trim(preg_replace('/\s{2,}/', ' ', str_replace(',', ', ', trim($title, ', '))));
	}
	# -------------------------------------------------------
	public function Search() {
		if ($this->opb_denied) { return; }
		$servers = $this->_servers();
		$code = (string)$this->request->getParameter('serveur', pString);
		$index = (string)$this->request->getParameter('index', pString);
		// the words go between quotes in the CQL query: quotes and backslashes are taken out of them
		$search = trim(str_replace(['"', '\\'], ' ', (string)$this->request->getParameter('search', pString)));
		if (!isset($servers[$code]) || ($search === '') || !isset($servers[$code]['indexes'][$index])) {
			$this->view->setVar('message', _t("Choisissez un catalogue, ce que vous cherchez, et saisissez une recherche."));
			$this->render('error_html.php');
			return;
		}
		$server = $servers[$code];
		if ($index === 'isbn') { $search = preg_replace('/[^0-9Xx-]/', '', $search); }
		$max_records = ((int)($server['max_records'] ?? 0) > 0) ? min((int)$server['max_records'], 50) : self::MAX_RECORDS;
		$query = str_replace('{q}', '"'.$search.'"', (string)$server['indexes'][$index]);
		$url = $server['url'].((strpos($server['url'], '?') === false) ? '?' : '&').http_build_query([
			'version' => (string)($server['version'] ?? '1.2'), 'operation' => 'searchRetrieve', 'query' => $query,
			'recordSchema' => (string)($server['schema'] ?? 'marcxml'), 'maximumRecords' => $max_records, 'startRecord' => 1
		]);
		$error = null;
		if (($xml = $this->_fetch($url, $error)) === null) { $this->view->setVar('message', $error); $this->render('error_html.php'); return; }
		$total = 0;
		$records = $this->_records($xml, $server['format'], $total, $error);
		if ($error) { $this->view->setVar('message', $error); $this->render('error_html.php'); return; }
		$files = $previews = $titles = [];
		$stamp = substr(md5($code.$index.$search), 0, 10);
		$template = (string)($server['preview'] ?? (($server['format'] === 'marc21') ? '^100/a, <i>^245/a</i>, ^260/a, ^260/b, ^260/c' : '^200/f, <i>^200/a</i>, ^210/a, ^210/c, ^210/d'));
		foreach (array_slice($records, 0, $max_records) as $i => $record) {
			$file = __CA_APP_DIR__.'/tmp/z3950_sru-'.$server['format'].'-'.($server['authority'] ? 'aut_' : '').preg_replace('/[^a-z0-9]/', '', strtolower($code)).$stamp.'_'.($i + 1).'.pan';
			if (@file_put_contents($file, $record->toRaw()) === false) { continue; }
			$files[] = $file;
			// subfields shown as librarians write them: "$a Title" rather than the "_aTitle" of the MARC library
			$previews[] = preg_replace('/^(.{7})_(\S)/mu', '$1\$$2 ', (string)$record);
			$titles[] = self::_title($record, $template) ?: _t('(notice sans titre)');
		}
		$this->view->setVar('nb_results', sizeof($files));
		$this->view->setVar('nb_total_hits', $total);
		$this->view->setVar('files', $files);
		$this->view->setVar('previews', $previews);
		$this->view->setVar('raws', []);
		$this->view->setVar('titles', $titles);
		$this->view->setVar('import_disabled', (bool)$this->opo_config->get('import_disabled'));
		$this->view->setVar('source_label', (string)($server['label'] ?? $code));
		$this->view->setVar('authority', (bool)$server['authority']);
		$this->render('search_results_html.php');
	}
	# -------------------------------------------------------
}
