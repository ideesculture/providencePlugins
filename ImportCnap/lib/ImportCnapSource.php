<?php
/**
 * Source: public JSON API of navigart for the Cnap.
 *   search : <api_base>/artworks?q=<text>&size=<n>&from=<rank>
 *   notice : <api_base>/artworks/<_id>
 * Gives the engine a normalised notice (see ImportCnapEngine::run()).
 */
class ImportCnapSource {
	# -------------------------------------------------------
	/** @var array */
	private $settings;
	# -------------------------------------------------------
	public function __construct(array $settings) {
		$this->settings = $settings;
	}
	# -------------------------------------------------------
	/** Lowercase text without accents nor punctuation, to compare names */
	public static function normalize($text) : string {
		$s = mb_strtolower(trim(strip_tags((string)$text)), 'UTF-8');
		$s = strtr($s, ['à'=>'a','â'=>'a','ä'=>'a','á'=>'a','ç'=>'c','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','î'=>'i','ï'=>'i','ô'=>'o','ö'=>'o','ù'=>'u','û'=>'u','ü'=>'u','ÿ'=>'y','œ'=>'oe','æ'=>'ae','’'=>"'"]);
		return trim(preg_replace('![^a-z0-9]+!', ' ', $s));
	}
	# -------------------------------------------------------
	/** Reads a JSON address; null and a readable message on failure */
	public function readJSON(string $url, &$error=null) : ?array {
		$o_curl = curl_init($url);
		curl_setopt_array($o_curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_HTTPHEADER => ['Accept: application/json'], CURLOPT_USERAGENT => (string)$this->settings['user_agent']]);
		$body = curl_exec($o_curl);
		$code = (int)curl_getinfo($o_curl, CURLINFO_HTTP_CODE);
		$curl_error = curl_error($o_curl);
		curl_close($o_curl);
		if (($body === false) || ($code >= 400)) { $error = IdC::_t('The remote service does not answer properly (%1).', $curl_error ?: 'HTTP '.$code); return null; }
		$data = json_decode($body, true);
		if (!is_array($data)) { $error = IdC::_t('The answer of the remote service cannot be read.'); return null; }
		return $data;
	}
	# -------------------------------------------------------
	/** ['notices' => [...], 'total' => n, 'page' => n, 'more' => bool], or null and $error */
	public function search(string $text, int $page, &$error=null) : ?array {
		$page = max(1, $page); $per_page = (int)$this->settings['results_per_page'];
		$data = $this->readJSON($this->settings['api_base'].'/artworks?q='.rawurlencode(trim($text)).'&size='.$per_page.'&from='.(($page - 1) * $per_page), $error);
		if (!$data) { return null; }
		$total = (int)($data['filteredCount'] ?? 0);
		return ['notices' => (array)($data['results'] ?? []), 'total' => $total, 'page' => $page, 'more' => ($page * $per_page) < $total];
	}
	# -------------------------------------------------------
	/** Full notice of a work by its navigart identifier, or null */
	public function notice($id, &$error=null) : ?array {
		if (!preg_match('!^\d+$!', (string)$id)) { $error = IdC::_t('Invalid notice identifier.'); return null; }
		$data = $this->readJSON($this->settings['api_base'].'/artworks/'.$id, $error);
		$ua = $data['results'][0]['_source']['ua'] ?? null;
		if (!is_array($ua) || !is_array($ua['artwork'] ?? null)) { $error = $error ?: IdC::_t('Notice not found at the Cnap.'); return null; }
		return $ua;
	}
	# -------------------------------------------------------
	/** Address of the public page of a notice */
	public function publicUrl($id) : string {
		return $this->settings['public_url'].rawurlencode((string)$id);
	}
	# -------------------------------------------------------
	/** Address of the first picture of a notice at a given width, or '' (pictures are shown, never imported) */
	public static function pictureUrl($media, int $size) : string {
		if (!is_array($media) || !isset($media['file_name'], $media['url_template'])) { return ''; }
		$url = str_replace(['{size}', '{file_name}'], [(string)$size, $media['file_name']], (string)$media['url_template']);
		return preg_match('!^https://!', $url) ? $url : '';
	}
	# -------------------------------------------------------
	/** "STARCK Philippe" -> surname STARCK, forename Philippe (leading words in capitals = surname) */
	public static function splitName(string $name) : array {
		$surname = []; $forename = [];
		foreach (preg_split('!\s+!u', trim($name)) as $word) {
			if (!sizeof($forename) && ($word === mb_strtoupper($word, 'UTF-8')) && preg_match('!\p{L}!u', $word)) { $surname[] = $word; } else { $forename[] = $word; }
		}
		if (!sizeof($surname)) { return ['surname' => trim($name), 'forename' => '']; }
		return ['surname' => join(' ', $surname), 'forename' => join(' ', $forename)];
	}
	# -------------------------------------------------------
	/** Root of a set: "FNAC 04-611 (1 à 3)" -> "FNAC 04-611" */
	public static function root($inventory) : string {
		return trim(preg_replace('!\s*\(.*$!u', '', (string)$inventory));
	}
	# -------------------------------------------------------
	/** True when the notice describes a set: "(1 à 3)", or a number without an element in brackets */
	public static function isSet($inventory) : bool {
		$s = trim((string)$inventory);
		return (strpos($s, '(') === false) || (bool)preg_match('!\(\s*\d+\s*(à|a|-)\s*\d+\s*\)!u', $s);
	}
	# -------------------------------------------------------
	/** True when the notice "(1)" is the only element of its set published by the Cnap: it then stands for the set. False on an API error. */
	public function onlyPublishedElement($inventory) : bool {
		$root = self::root($inventory);
		$data = $this->readJSON($this->settings['api_base'].'/artworks?q='.rawurlencode('"'.$root.'"').'&size=50&from=0', $error);
		if (!$data) { return false; }
		$numbers = [];
		foreach ((array)($data['results'] ?? []) as $hit) {
			$number = trim((string)($hit['_source']['ua']['artwork']['inventory'] ?? ''));
			if (self::root($number) === $root) { $numbers[$number] = true; }
		}
		return sizeof($numbers) === 1;
	}
	# -------------------------------------------------------
	private static function toMetres($number, $unit) : float {
		$n = (float)str_replace(',', '.', $number);
		switch (mb_strtolower($unit)) {
			case 'mm': return $n / 1000;
			case 'm':  return $n;
			default:   return $n / 100;
		}
	}
	# -------------------------------------------------------
	/**
	 * navigart dimensions: "66 x 72 x 76 cm" (height x width x depth) or lines "hauteur: 44 cm".
	 * Diameter goes to depth, thickness to height. Returns [dimensions in metres, text not read].
	 */
	public static function dimensions($text) : array {
		$s = trim(strip_tags((string)$text));
		$dimensions = []; $left = [];
		if ($s === '') { return [$dimensions, '']; }
		$nb = '(\d+(?:[.,]\d+)?)';
		foreach (preg_split('!\r?\n!', $s) as $line) {
			$line = trim($line);
			if ($line === '') { continue; }
			if (preg_match('!^'.$nb.'\s*x\s*'.$nb.'(?:\s*x\s*'.$nb.')?\s*(mm|cm|m)\b!iu', $line, $m)) {
				$dimensions['height'] = self::toMetres($m[1], $m[4]);
				$dimensions['width'] = self::toMetres($m[2], $m[4]);
				if ($m[3] !== '') { $dimensions['depth'] = self::toMetres($m[3], $m[4]); }
			} elseif (preg_match('!^(hauteur|largeur|longueur|profondeur|diam[eè]tre|[ée]paisseur)\s*:?\s*'.$nb.'\s*(mm|cm|m)\b!iu', $line, $m)) {
				$keys = ['hauteur' => 'height', 'largeur' => 'width', 'longueur' => 'depth', 'profondeur' => 'depth'];
				$key = $keys[mb_strtolower($m[1])] ?? (preg_match('!^diam!iu', $m[1]) ? 'depth' : 'height');
				if (isset($dimensions[$key])) { $left[] = $line; continue; }
				$dimensions[$key] = self::toMetres($m[2], $m[3]);
			} else {
				$left[] = $line;
			}
		}
		return [$dimensions, join(' ; ', $left)];
	}
	# -------------------------------------------------------
	/** Non-empty fields of the source that were not used: [field, value, reason] */
	private static function remaining(array $source, array $used, array $technical) : array {
		$out = [];
		foreach ($source as $key => $value) {
			// identifiers and repeats of the service (recap_*) are of no use to the reader
			if (in_array($key, $used, true) || in_array($key, $technical, true) || (strpos((string)$key, 'recap_') === 0)) { continue; }
			if (is_array($value)) {
				$flat = [];
				array_walk_recursive($value, function($v, $k) use (&$flat) { if ((in_array($k, ['name', 'notice', 'path', 'file_name'], true) || is_int($k)) && is_scalar($v) && (trim((string)$v) !== '')) { $flat[] = trim((string)$v); } });
				$value = join(' ; ', array_unique($flat));
			} else {
				$value = trim(strip_tags((string)$value));
			}
			if (($value === '') || ($value === '[]')) { continue; }
			$out[] = [$key, mb_substr($value, 0, 300).(mb_strlen($value) > 300 ? '…' : ''), IdC::_t('no matching field in the object record')];
		}
		return $out;
	}
	# -------------------------------------------------------
	/** Normalised notice for the engine */
	public function normalise(array $ua) : array {
		$a = $ua['artwork'];
		$used = ['inventory', 'title_notice', 'description', 'domain_deno', 'domain_leaf', 'domain', 'domain_denomination', 'mst', 'date_creation', 'dimensions', 'authors_notice'];
		$technical = ['_id', 'type', 'title_list', 'collection_department_label_case', 'author_in_common', 'domain_description_mst', 'domain_deno_for_grid',
			'authors_list', 'authors_key', 'inventory_for_grid', 'slug', 'author', 'artwork_ref', 'nb_images', 'medias', 'ensemble_id', 'nb_elements', 'related', 'is_dissoc'];

		// candidates for the denomination, from the most precise to the most general
		$denominations = [(string)($a['domain_deno'] ?? ''), preg_replace('!\s*\[[^\]]*\]\s*$!', '', (string)($a['domain_leaf'] ?? ''))];
		foreach (array_reverse(explode('/', (string)($a['domain'] ?? ''))) as $domain) { $denominations[] = $domain; }

		list($dimensions, $dimensions_left) = self::dimensions($a['dimensions'] ?? '');

		// authors: "STARCK Philippe"; groups are flagged, "sans auteur" and anonymous ones are left out
		$authors = [];
		foreach ((array)($ua['authors'] ?? []) as $author) {
			$name = trim((string)($author['name']['notice'] ?? ''));
			$type = (string)($author['type'] ?? '');
			if (($name === '') || (self::normalize($name) === 'sans auteur') || ($type === 'anonyme')) { continue; }
			$authors[] = self::splitName($name) + ['group' => in_array($type, ['groupe', 'collectif', 'organisation'], true)];
		}
		if (!sizeof($authors) && (($notice = trim((string)($a['authors_notice'] ?? ''))) !== '') && !preg_match('!^anonyme!i', $notice)) {
			// authors_notice reads "First name NAME"
			$surname = []; $forename = [];
			foreach (preg_split('!\s+!u', $notice) as $word) { if (($word === mb_strtoupper($word, 'UTF-8')) && preg_match('!\p{L}!u', $word)) { $surname[] = $word; } else { $forename[] = $word; } }
			$authors[] = ['surname' => join(' ', $surname) ?: $notice, 'forename' => join(' ', $forename), 'group' => !sizeof($forename)];
		}

		$not_taken = self::remaining($a, $used, $technical);
		if ($dimensions_left !== '') { $not_taken[] = [IdC::_t('dimensions'), $dimensions_left, IdC::_t('form of dimension not recognised')]; }
		if ((int)($a['nb_images'] ?? 0) > 0) { $not_taken[] = [IdC::_t('pictures'), IdC::_t('%1 picture(s) at the source', (int)$a['nb_images']), IdC::_t('pictures are not imported: add them by hand in the media screen if needed')]; }
		$names = ['acquisition' => 'acquisition', 'acquisition_mode' => 'acquisition mode', 'acquisition_year' => 'year of acquisition', 'collection' => 'collection',
			'collection_department' => 'department', 'title_collection' => 'collection / series', 'collaborators_design' => 'collaborators', 'tirage_design' => 'edition',
			'expositions' => 'exhibitions', 'bibliography' => 'bibliography', 'copyright' => 'copyright', 'rights_management_leaf' => 'rights', 'artw_reproduction_rights' => 'reproduction rights',
			'tirage' => 'edition', 'collaborators' => 'collaborators', 'production_circumstances' => 'circumstances of production', 'authors_name_complement' => 'note on the author', 'authors_nationality' => 'nationality of the author', 'authors_birth_death' => 'dates of the author', 'live_and_work' => 'place of life of the author'];
		foreach ($not_taken as $i => $row) { if (isset($names[$row[0]])) { $not_taken[$i][0] = IdC::_t($names[$row[0]]).' ('.$row[0].')'; } }

		$inventory = trim((string)($a['inventory'] ?? ''));
		return [
			'number' => $inventory,
			'root' => self::root($inventory),
			'is_set' => self::isSet($inventory) || (preg_match('!\(\s*1\s*\)$!u', $inventory) && $this->onlyPublishedElement($inventory)),
			'title' => trim((string)($a['title_notice'] ?? '')),
			'denominations' => array_values(array_unique(array_filter(array_map('trim', $denominations), 'strlen'))),
			'description' => trim(strip_tags((string)($a['description'] ?? ''))),
			'date' => trim(preg_replace('!\s*/\s*!', ' - ', (string)($a['date_creation'] ?? ''))),
			'materials' => trim((string)($a['mst'] ?? '')),
			'dimensions' => $dimensions,
			'authors' => $authors,
			'not_taken' => $not_taken,
			'source' => 'Cnap '.$inventory.' (navigart '.($a['_id'] ?? '').')'
		];
	}
	# -------------------------------------------------------
}
