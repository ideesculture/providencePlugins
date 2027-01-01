<?php
/**
 * Runs the SQL of one report. The SQL comes from a file on the server, never from the browser;
 * what the user types only ever reaches the database as a bound value.
 *
 * Markers understood in the SQL:
 *   ^TABLENUM(ca_objects)  number of a table of the data model
 *   ^LOCALE                locale_id of the interface language of the user
 *   ^name                  value of the parameter "name" declared in the report
 */
class StatisticsViewerQuery {
	# -------------------------------------------------------
	private $report;
	private $max_rows;
	private $error = '';
	private $values = [];
	# -------------------------------------------------------
	public function __construct(array $report, int $max_rows=5000) {
		$this->report = $report;
		$this->max_rows = max(1, $max_rows);
		foreach($report['parameters'] as $name => $parameter) { $this->values[$name] = self::normalize($parameter, $parameter['default']); }
	}
	# -------------------------------------------------------
	/** Value of a parameter in its canonical form, or null when it is not acceptable */
	private static function normalize(array $parameter, $value) {
		$value = trim((string)$value);
		switch($parameter['type']) {
			case 'year':
				if (($value === '') || ($value === 'current')) { return (int)date('Y'); }
				if (preg_match('!^(current)?([+-]\d{1,3})$!', $value, $m) && ($m[1] || ($m[2][0] === '-') || ($m[2][0] === '+'))) { return (int)date('Y') + (int)$m[2]; }
				return preg_match('!^\d{4}$!', $value) ? (int)$value : null;
			case 'integer':
				return preg_match('!^-?\d{1,15}$!', $value) ? (int)$value : null;
			case 'date':
				if ($value === 'today') { return date('Y-m-d'); }
				return (preg_match('!^(\d{4})-(\d{2})-(\d{2})$!', $value, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) ? $value : null;
			default:
				return (mb_strlen($value) <= 255) ? $value : null;
		}
	}
	# -------------------------------------------------------
	/** Takes the value typed by the user; an unacceptable value leaves the default in place */
	public function setParameter(string $name, $value) : bool {
		if (!isset($this->report['parameters'][$name]) || ($value === null) || ($value === '')) { return false; }
		if (($normalized = self::normalize($this->report['parameters'][$name], $value)) === null) { return false; }
		$this->values[$name] = $normalized;
		return true;
	}
	# -------------------------------------------------------
	public function parameterValues() : array { return $this->values; }
	# -------------------------------------------------------
	public function error() : string { return $this->error; }
	# -------------------------------------------------------
	/**
	 * Only one reading statement is accepted. This is a guard against a careless report file, not
	 * a security boundary: whoever can write the files can already read the whole database.
	 */
	private static function readOnly(string $sql) : bool {
		if (!preg_match('!^\s*(select|with)\b!i', $sql)) { return false; }
		if (strpos($sql, ';') !== false) { return false; }
		return !preg_match('!\binto\s+(outfile|dumpfile)\b|\bload_file\s*\(|\bsleep\s*\(|\bbenchmark\s*\(!i', $sql);
	}
	# -------------------------------------------------------
	/**
	 * @return array|null ['columns' => [name], 'rows' => [[value]], 'totals' => [name => sum], 'truncated' => bool]
	 */
	public function run() : ?array {
		global $g_ui_locale, $g_ui_locale_id;
		$sql = rtrim(trim($this->report['sql']), "; \t\n\r");
		if (!self::readOnly($sql)) { $this->error = 'not_read_only'; return null; }

		$bound = []; $unknown = [];
		$values = $this->values;
		$sql = preg_replace_callback('!\^([A-Za-z_][A-Za-z0-9_]*)(?:\(([A-Za-z0-9_]*)\))?!', function($m) use (&$bound, &$unknown, $values, $g_ui_locale_id) {
			if (($m[1] === 'TABLENUM') && isset($m[2])) {
				$num = Datamodel::getTableNum($m[2]);
				if (!$num) { $unknown[] = $m[0]; return 'NULL'; }
				return (string)(int)$num;
			}
			if ($m[1] === 'LOCALE') { return (string)(int)$g_ui_locale_id; }
			if (!array_key_exists($m[1], $values) || ($values[$m[1]] === null)) { $unknown[] = $m[0]; return 'NULL'; }
			$bound[] = $values[$m[1]];
			return '?';
		}, $sql);
		if (sizeof($unknown)) { $this->error = 'unknown_marker'; return null; }

		$o_db = new Db();
		$o_db->dieOnError(false);
		// month and day names in the language of the interface
		if (preg_match('!^[a-z]{2}_[A-Z]{2}$!', (string)$g_ui_locale)) { $o_db->query("SET lc_time_names = '".$g_ui_locale."'"); }
		try {
			$qr = sizeof($bound) ? $o_db->query($sql, $bound) : $o_db->query($sql);
		} catch(Throwable $e) {
			$qr = null;
		}
		if (!$qr || $o_db->numErrors()) { $this->error = 'sql_error'; return null; }

		$rows = []; $columns = null; $truncated = false;
		foreach(($qr->getAllRows() ?: []) as $row) {
			if ($columns === null) { $columns = array_values(array_filter(array_keys($row), 'is_string')); }
			if (sizeof($rows) >= $this->max_rows) { $truncated = true; break; }
			$line = [];
			foreach($columns as $column) { $line[] = $row[$column]; }
			$rows[] = $line;
		}
		if ($columns === null) { $columns = []; }

		// the report may show only some of the columns, in its own order
		if (sizeof($this->report['columns']) && sizeof($columns)) {
			$keep = [];
			foreach($this->report['columns'] as $name) { if (($i = array_search($name, $columns, true)) !== false) { $keep[$name] = $i; } }
			if (sizeof($keep)) {
				$rows = array_map(function($line) use ($keep) { $out = []; foreach($keep as $i) { $out[] = $line[$i]; } return $out; }, $rows);
				$columns = array_keys($keep);
			}
		}

		$totals = [];
		foreach($this->report['total_columns'] as $name) {
			if (($i = array_search($name, $columns, true)) === false) { continue; }
			$sum = 0;
			foreach($rows as $line) { if (is_numeric($line[$i])) { $sum += $line[$i] + 0; } }
			$totals[$name] = $sum;
		}
		return ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'truncated' => $truncated];
	}
	# -------------------------------------------------------
}
