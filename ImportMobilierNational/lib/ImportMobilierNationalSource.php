<?php
/**
 * Source: public JSON API of collection.mobilier-national.fr for the Mobilier national.
 *   search : <api_base>/artworks?q=<text>&size=<n>&from=<rank>
 *   notice : <api_base>/artworks/<_id>
 * Gives the engine a normalised notice (see ImportMobilierNationalEngine::run()).
 */
class ImportMobilierNationalSource {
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
	/** ['notices' => [...], 'total' => n, 'page' => n, 'more' => bool], or null and $error. The service returns 25 notices a page. */
	public function search(string $text, int $page, &$error=null) : ?array {
		$page = max(1, $page);
		$data = $this->readJSON($this->settings['api_base'].'/search?q='.rawurlencode(trim($text)).'&page='.$page, $error);
		if (!$data) { return null; }
		return ['notices' => array_values(array_filter((array)($data['hits'] ?? []), 'is_array')), 'total' => (int)($data['totalHits'] ?? 0), 'page' => $page, 'more' => (bool)($data['hasMore'] ?? false)];
	}
	# -------------------------------------------------------
	/** Full notice by its identifier at the source (GMT-12467-001), or null */
	public function notice($id, &$error=null) : ?array {
		if (!preg_match('!^[A-Za-z0-9-]+$!', (string)$id)) { $error = IdC::_t('Invalid notice identifier.'); return null; }
		$data = $this->readJSON($this->settings['api_base'].'/product/'.$id, $error);
		if (!is_array($data['product'] ?? null)) { $error = $error ?: IdC::_t('Notice not found at the Mobilier national.'); return null; }
		return $data['product'];
	}
	# -------------------------------------------------------
	/** Address of the public page of a notice */
	public function publicUrl($id) : string {
		return $this->settings['public_url'].rawurlencode((string)$id);
	}
	# -------------------------------------------------------
	/** Address of a picture of a notice, or '' (pictures are shown, never imported) */
	public static function pictureUrl($base, $media) : string {
		$base = (string)$base;
		if (!preg_match('!^https://!', $base) || !is_array($media) || (trim((string)($media['path'] ?? '')) === '')) { return ''; }
		return $base.rawurlencode((string)$media['path']);
	}
	# -------------------------------------------------------
	/** GMT-12467-001 -> "GMT 12467/1", GMT-4057-000 -> "GMT 4057": the number as it is written on an inventory */
	public static function number(string $id) : string {
		if (preg_match('!^([A-Z]+)-(\d+)-(\d+)$!', $id, $m)) { return $m[1].' '.$m[2].(((int)$m[3] > 0) ? '/'.(int)$m[3] : ''); }
		return trim(str_replace('-', ' ', $id));
	}
	# -------------------------------------------------------
	/** Number of the set a notice belongs to: GMT-12467-001 -> "GMT 12467" */
	public static function root(string $id) : string {
		return preg_match('!^([A-Z]+)-(\d+)(?:-\d+)?$!', $id, $m) ? $m[1].' '.$m[2] : '';
	}
	# -------------------------------------------------------
	/** True when the notice describes a set (suffix 000 or none), not a numbered element */
	public static function isSet(string $id) : bool {
		return (bool)preg_match('!^[A-Z]+-\d+(?:-0+)?$!', $id);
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
	public function normalise(array $p) : array {
		$id = (string)($p['inventory_id'] ?? '');
		$used = ['inventory_id', 'title_or_designation', 'denomination', 'product_types', 'description', 'historic', 'conception_year', 'period_name', 'style', 'materials',
			'length_or_diameter', 'depth_or_width', 'height_or_thickness', 'authors'];
		$technical = ['id', 'formatted_inventory_id', 'inventory_id_as_keyword', 'conception_year_as_text', 'period_start_year', 'period_end_year', 'image_quality_score', 'formatted_dimensions'];
		// denominations: the most precise type of the source first, then its denomination
		$types = array_values(array_filter((array)($p['product_types'] ?? []), 'is_array'));
		usort($types, fn($a, $b) => substr_count((string)($b['mapping_key'] ?? ''), '>') - substr_count((string)($a['mapping_key'] ?? ''), '>'));
		$denominations = array_map(fn($t) => (string)($t['name'] ?? ''), $types);
		array_splice($denominations, sizeof($denominations) ? 1 : 0, 0, [(string)($p['denomination'] ?? '')]);
		// description: description, history, period and style, as plain text
		$description = [];
		foreach(['description' => '', 'historic' => IdC::_t('History: ')] as $key => $prefix) { if (($text = trim(strip_tags((string)($p[$key] ?? '')))) !== '') { $description[] = $prefix.$text; } }
		if (($period = trim((string)($p['period_name'] ?? ''))) !== '') { $description[] = IdC::_t('Period: ').$period; }
		if (is_array($p['style'] ?? null) && (($style = trim((string)($p['style']['name'] ?? ''))) !== '')) { $description[] = IdC::_t('Style: ').$style; }
		// date: year of conception, or else the period; "20e siècle, 2e quart" is brought back to the century
		$date = trim((string)($p['conception_year'] ?? ''));
		if ($date === '') { $date = $period; }
		if (preg_match('!^(\d{1,2})e siècle\b!u', $date, $m) && !preg_match('!^\d{4}!', $date)) {
			$roman = [1=>'I',2=>'II',3=>'III',4=>'IV',5=>'V',6=>'VI',7=>'VII',8=>'VIII',9=>'IX',10=>'X',11=>'XI',12=>'XII',13=>'XIII',14=>'XIV',15=>'XV',16=>'XVI',17=>'XVII',18=>'XVIII',19=>'XIX',20=>'XX',21=>'XXI'];
			if (isset($roman[(int)$m[1]])) { $date = $roman[(int)$m[1]].'e siècle'; }
		}
		// materials: the leaves of the tree of the source
		$materials = [];
		foreach((array)($p['materials'] ?? []) as $material) { if (is_array($material) && !empty($material['is_leaf'])) { $materials[] = trim(str_replace(' > ', ' / ', (string)($material['mapping_key'] ?? $material['name'] ?? ''))); } }
		// dimensions of the source are in metres: height, length (width of the record), depth
		$dimensions = [];
		foreach(['height' => 'height_or_thickness', 'width' => 'length_or_diameter', 'depth' => 'depth_or_width'] as $key => $field) {
			if (is_numeric($p[$field] ?? null) && ((float)$p[$field] > 0)) { $dimensions[$key] = (float)$p[$field]; }
		}
		$authors = [];
		foreach((array)($p['authors'] ?? []) as $author) {
			if (!is_array($author)) { continue; }
			$surname = trim((string)($author['last_name'] ?? '')); $forename = trim((string)($author['first_name'] ?? ''));
			if (($surname === '') && ($forename === '')) { continue; }
			$authors[] = ['surname' => ($surname !== '') ? $surname : $forename, 'forename' => ($surname !== '') ? $forename : '', 'group' => ($forename === '') || ($surname === '')];
		}
		$not_taken = self::remaining($p, $used, $technical);
		$names = ['about_author' => 'note on the author', 'bibliography' => 'bibliography', 'acquisition_origin' => 'origin of the acquisition', 'acquisition_date' => 'date of acquisition',
			'acquisition_mode' => 'acquisition mode', 'production_origin' => 'place of production', 'legacy_inventory_number' => 'former number / marks', 'images' => 'pictures'];
		foreach($not_taken as $i => $line) {
			if ($line[0] === 'images') { $not_taken[$i][1] = IdC::_t('%1 picture(s) at the source', sizeof((array)($p['images'] ?? []))); $not_taken[$i][2] = IdC::_t('pictures are not imported'); }
			if (isset($names[$line[0]])) { $not_taken[$i][0] = IdC::_t($names[$line[0]]).' ('.$line[0].')'; }
		}
		return [
			'number' => self::number($id),
			'root' => self::root($id),
			'is_set' => self::isSet($id),
			'title' => trim((string)($p['title_or_designation'] ?? '')),
			'denominations' => array_values(array_unique(array_filter(array_map('trim', $denominations), 'strlen'))),
			'description' => join("\n", $description),
			'date' => $date,
			'materials' => join(', ', array_unique(array_filter($materials, 'strlen'))),
			'dimensions' => $dimensions,
			'authors' => $authors,
			'not_taken' => $not_taken,
			'source' => 'Mobilier national '.$id
		];
	}
	# -------------------------------------------------------
}
