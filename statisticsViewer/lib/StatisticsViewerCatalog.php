<?php
/**
 * The reports declared in the XML files, one file per universe:
 *
 *   <statistics>
 *     <title>Objects</title>
 *     <statistics_group>
 *       <title>Types</title>
 *       <statistic>
 *         <id>1</id> <title>…</title> <comment>…</comment>
 *         <sql>select … where year(…) = ^year</sql>
 *         <parameter><name>year</name><label>Year</label><type>year</type><default>current</default></parameter>
 *         <columns>Type,Number</columns> <total_columns>Number</total_columns>
 *         <charting>pie</charting> <charting_columns>Type,Number</charting_columns>
 *       </statistic>
 *     </statistics_group>
 *   </statistics>
 */
class StatisticsViewerCatalog {
	# -------------------------------------------------------
	const CHART_TYPES = ['pie', 'column', 'bar', 'line', 'area', 'step', 'none'];
	const PARAMETER_TYPES = ['integer', 'year', 'date', 'text'];
	# -------------------------------------------------------
	/** @var array code => ['code', 'title', 'groups' => [['title', 'reports' => [id => report]]]] */
	private $universes = [];
	# -------------------------------------------------------
	/**
	 * @param array $folders Folders read in order; a later file replaces an earlier one of the same name
	 * @param array $allowed Universe codes to keep, in display order; empty keeps every file found
	 */
	public function __construct(array $folders, array $allowed=[]) {
		$files = [];
		foreach($folders as $folder) {
			foreach((is_dir($folder) ? (glob($folder.'/*.xml') ?: []) : []) as $file) {
				$code = basename($file, '.xml');
				if (preg_match('!^[A-Za-z0-9_\-]+$!', $code)) { $files[$code] = $file; }
			}
		}
		ksort($files);
		if (sizeof($allowed)) {
			$ordered = [];
			foreach($allowed as $code) { if (isset($files[$code])) { $ordered[$code] = $files[$code]; } }
			$files = $ordered;
		}
		foreach($files as $code => $file) {
			if ($universe = self::read($code, $file)) { $this->universes[$code] = $universe; }
		}
	}
	# -------------------------------------------------------
	private static function read(string $code, string $file) : ?array {
		$previous = libxml_use_internal_errors(true);
		$xml = simplexml_load_file($file);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		if (!$xml) { return ['code' => $code, 'title' => $code, 'groups' => [], 'error' => true]; }

		$universe = ['code' => $code, 'title' => trim((string)$xml->title) ?: $code, 'groups' => [], 'error' => false];
		foreach($xml->statistics_group as $xml_group) {
			$group = ['title' => trim((string)$xml_group->title), 'reports' => []];
			foreach($xml_group->statistic as $xml_report) {
				$id = trim((string)$xml_report->id);
				if (!preg_match('!^[A-Za-z0-9_]+$!', $id)) { continue; }
				$chart = strtolower(trim((string)$xml_report->charting));
				$parameters = [];
				foreach($xml_report->parameter as $xml_parameter) {
					$name = trim((string)$xml_parameter->name);
					if (!preg_match('!^[A-Za-z_][A-Za-z0-9_]*$!', $name)) { continue; }
					$type = strtolower(trim((string)$xml_parameter->type));
					$parameters[$name] = [
						'name' => $name,
						'label' => trim((string)$xml_parameter->label) ?: $name,
						'type' => in_array($type, self::PARAMETER_TYPES, true) ? $type : 'text',
						'default' => trim((string)$xml_parameter->default)
					];
				}
				$group['reports'][$id] = [
					'universe' => $code,
					'id' => $id,
					'title' => trim((string)$xml_report->title) ?: $id,
					'comment' => trim((string)$xml_report->comment),
					'sql' => trim((string)$xml_report->sql),
					'parameters' => $parameters,
					'columns' => self::names((string)$xml_report->columns),
					'total_columns' => self::names((string)$xml_report->total_columns),
					'chart' => in_array($chart, self::CHART_TYPES, true) ? $chart : '',
					'chart_columns' => self::names((string)$xml_report->charting_columns)
				];
			}
			if (sizeof($group['reports'])) { $universe['groups'][] = $group; }
		}
		return $universe;
	}
	# -------------------------------------------------------
	private static function names(string $list) : array {
		return array_values(array_filter(array_map('trim', explode(',', $list)), 'strlen'));
	}
	# -------------------------------------------------------
	public function universes() : array { return $this->universes; }
	# -------------------------------------------------------
	public function report(string $universe, string $id) : ?array {
		foreach(($this->universes[$universe]['groups'] ?? []) as $group) {
			if (isset($group['reports'][$id])) { return $group['reports'][$id] + ['universe_title' => $this->universes[$universe]['title'], 'group_title' => $group['title']]; }
		}
		return null;
	}
	# -------------------------------------------------------
}
