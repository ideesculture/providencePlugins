<?php
/**
 * Tables of the plugin: the templates, every version of their Word file, and the documents asked for
 * in the background. The Word files are kept in the database: they follow its backups, and no
 * directory has to be made writable.
 */
class DocumentTemplatesStore {
	# -------------------------------------------------------
	const TEMPLATES = 'plugin_doctpl_templates';
	const VERSIONS = 'plugin_doctpl_versions';
	const JOBS = 'plugin_doctpl_jobs';
	const DRAFTS = 'plugin_doctpl_drafts';
	/** @var bool|null */
	private static $installed = null;
	# -------------------------------------------------------
	public static function installed() : bool {
		if (!is_null(self::$installed)) { return self::$installed; }
		try {
			$o_db = new Db();
			foreach([self::TEMPLATES, self::VERSIONS, self::JOBS, self::DRAFTS] as $table) {
				$qr = $o_db->query("SHOW TABLES LIKE '".$table."'");
				if (!$qr->nextRow()) { return self::$installed = false; }
			}
			return self::$installed = true;
		} catch (Throwable $e) {
			return self::$installed = false;
		}
	}
	# -------------------------------------------------------
	/** Creates the tables when missing. Additive, safe to run again. */
	public static function install() : bool {
		$o_db = new Db();
		$o_db->query("
			CREATE TABLE IF NOT EXISTS ".self::TEMPLATES." (
				template_id int unsigned NOT NULL AUTO_INCREMENT,
				name varchar(255) NOT NULL,
				table_num smallint unsigned NOT NULL,
				type_codes text NULL,
				formats varchar(50) NOT NULL DEFAULT 'pdf,docx',
				background tinyint unsigned NOT NULL DEFAULT 0,
				user_id int unsigned NULL,
				created_on int unsigned NOT NULL,
				updated_on int unsigned NOT NULL,
				deleted tinyint unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY (template_id),
				KEY i_table (table_num, deleted)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
		");
		$o_db->query("
			CREATE TABLE IF NOT EXISTS ".self::VERSIONS." (
				version_id int unsigned NOT NULL AUTO_INCREMENT,
				template_id int unsigned NOT NULL,
				version_no int unsigned NOT NULL,
				filename varchar(255) NOT NULL,
				content longblob NOT NULL,
				size int unsigned NOT NULL,
				note varchar(255) NULL,
				user_id int unsigned NULL,
				created_on int unsigned NOT NULL,
				is_current tinyint unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY (version_id),
				KEY i_template (template_id, is_current)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
		");
		$o_db->query("
			CREATE TABLE IF NOT EXISTS ".self::JOBS." (
				job_id int unsigned NOT NULL AUTO_INCREMENT,
				template_id int unsigned NOT NULL,
				version_id int unsigned NOT NULL,
				table_num smallint unsigned NOT NULL,
				row_id int unsigned NOT NULL,
				format varchar(10) NOT NULL,
				user_id int unsigned NULL,
				status varchar(10) NOT NULL DEFAULT 'queued',
				message text NULL,
				result_path varchar(1024) NULL,
				result_name varchar(255) NULL,
				created_on int unsigned NOT NULL,
				started_on int unsigned NULL,
				finished_on int unsigned NULL,
				PRIMARY KEY (job_id),
				KEY i_status (status, created_on),
				KEY i_user (user_id, created_on)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
		");
		$o_db->query("
			CREATE TABLE IF NOT EXISTS ".self::DRAFTS." (
				template_id int unsigned NOT NULL,
				content longblob NOT NULL,
				previous longblob NULL,
				changes int unsigned NOT NULL DEFAULT 0,
				user_id int unsigned NULL,
				updated_on int unsigned NOT NULL,
				PRIMARY KEY (template_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
		");
		self::$installed = null;
		return self::installed();
	}
	# -------------------------------------------------------
	private static function row(DbResult $qr) : array {
		$row = $qr->getRow();
		$codes = json_decode((string)($row['type_codes'] ?? ''), true);
		$row['type_codes'] = is_array($codes) ? $codes : [];
		$row['formats'] = array_values(array_filter(explode(',', (string)$row['formats'])));
		return $row;
	}
	# -------------------------------------------------------
	/** Templates with the description of their current version, by name. $table_num null: every table. */
	public static function templates(?int $table_num=null) : array {
		if (!self::installed()) { return []; }
		$o_db = new Db();
		$qr = $o_db->query("
			SELECT t.*, v.version_id, v.version_no, v.filename, v.size, v.created_on AS version_on, v.user_id AS version_user_id
			FROM ".self::TEMPLATES." t
			LEFT JOIN ".self::VERSIONS." v ON v.template_id = t.template_id AND v.is_current = 1
			WHERE t.deleted = 0 ".(is_null($table_num) ? '' : 'AND t.table_num = '.(int)$table_num)."
			ORDER BY t.table_num, t.name");
		$templates = [];
		while($qr->nextRow()) { $templates[(int)$qr->get('template_id')] = self::row($qr); }
		return $templates;
	}
	# -------------------------------------------------------
	public static function template(int $template_id) : ?array {
		$all = self::templates();
		return $all[$template_id] ?? null;
	}
	# -------------------------------------------------------
	/** Templates offered on a record: those of its table, open to its type */
	public static function templatesFor(BaseModel $t_record) : array {
		$type = method_exists($t_record, 'getTypeCode') ? (string)$t_record->getTypeCode() : '';
		return array_filter(self::templates((int)$t_record->tableNum()), fn($t) => $t['version_id'] && (!sizeof($t['type_codes']) || in_array($type, $t['type_codes'], true)));
	}
	# -------------------------------------------------------
	/** Creates ($template_id null) or updates a template; returns its id */
	public static function saveTemplate(?int $template_id, array $data, ?int $user_id) : int {
		$o_db = new Db();
		$values = [(string)$data['name'], json_encode(array_values($data['type_codes'] ?? [])), join(',', $data['formats'] ?? ['pdf', 'docx']), empty($data['background']) ? 0 : 1, time()];
		if ($template_id) {
			$o_db->query("UPDATE ".self::TEMPLATES." SET name = ?, type_codes = ?, formats = ?, background = ?, updated_on = ? WHERE template_id = ?", array_merge($values, [$template_id]));
			return $template_id;
		}
		$o_db->query("INSERT INTO ".self::TEMPLATES." (name, type_codes, formats, background, updated_on, table_num, user_id, created_on) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", array_merge($values, [(int)$data['table_num'], $user_id, time()]));
		return (int)$o_db->getLastInsertID();
	}
	# -------------------------------------------------------
	public static function deleteTemplate(int $template_id) : void {
		$o_db = new Db();
		$o_db->query("UPDATE ".self::TEMPLATES." SET deleted = 1, updated_on = ? WHERE template_id = ?", [time(), $template_id]);
	}
	# -------------------------------------------------------
	/** Stores a Word file as the new current version of a template */
	public static function addVersion(int $template_id, string $filename, string $content, ?int $user_id, string $note='') : int {
		$o_db = new Db();
		$qr = $o_db->query("SELECT MAX(version_no) AS n FROM ".self::VERSIONS." WHERE template_id = ?", [$template_id]);
		$number = $qr->nextRow() ? (int)$qr->get('n') + 1 : 1;
		$o_db->query("UPDATE ".self::VERSIONS." SET is_current = 0 WHERE template_id = ?", [$template_id]);
		$o_db->query("INSERT INTO ".self::VERSIONS." (template_id, version_no, filename, content, size, note, user_id, created_on, is_current) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)",
			[$template_id, $number, mb_substr($filename, 0, 255), $content, strlen($content), mb_substr($note, 0, 255), $user_id, time()]);
		return (int)$o_db->getLastInsertID();
	}
	# -------------------------------------------------------
	/** Versions of a template, newest first, without their content */
	public static function versions(int $template_id) : array {
		$o_db = new Db();
		$qr = $o_db->query("SELECT version_id, template_id, version_no, filename, size, note, user_id, created_on, is_current FROM ".self::VERSIONS." WHERE template_id = ? ORDER BY version_no DESC", [$template_id]);
		$versions = [];
		while($qr->nextRow()) { $versions[] = $qr->getRow(); }
		return $versions;
	}
	# -------------------------------------------------------
	/** A version with its content; $version_id null: the current one of the template */
	public static function version(int $template_id, ?int $version_id=null) : ?array {
		$o_db = new Db();
		$qr = $version_id
			? $o_db->query("SELECT * FROM ".self::VERSIONS." WHERE template_id = ? AND version_id = ?", [$template_id, $version_id])
			: $o_db->query("SELECT * FROM ".self::VERSIONS." WHERE template_id = ? AND is_current = 1", [$template_id]);
		return $qr->nextRow() ? $qr->getRow() : null;
	}
	# -------------------------------------------------------
	/** Makes an earlier version the current one again; nothing is erased */
	public static function restore(int $template_id, int $version_id) : bool {
		if (!self::version($template_id, $version_id)) { return false; }
		$o_db = new Db();
		$o_db->query("UPDATE ".self::VERSIONS." SET is_current = IF(version_id = ?, 1, 0) WHERE template_id = ?", [$version_id, $template_id]);
		$o_db->query("UPDATE ".self::TEMPLATES." SET updated_on = ? WHERE template_id = ?", [time(), $template_id]);
		return true;
	}
	# -------------------------------------------------------
	public static function addJob(array $template, int $table_num, int $row_id, string $format, ?int $user_id) : int {
		$o_db = new Db();
		$o_db->query("INSERT INTO ".self::JOBS." (template_id, version_id, table_num, row_id, format, user_id, status, created_on) VALUES (?, ?, ?, ?, ?, ?, 'queued', ?)",
			[(int)$template['template_id'], (int)$template['version_id'], $table_num, $row_id, $format, $user_id, time()]);
		return (int)$o_db->getLastInsertID();
	}
	# -------------------------------------------------------
	public static function job(int $job_id) : ?array {
		$o_db = new Db();
		$qr = $o_db->query("SELECT * FROM ".self::JOBS." WHERE job_id = ?", [$job_id]);
		return $qr->nextRow() ? $qr->getRow() : null;
	}
	# -------------------------------------------------------
	public static function updateJob(int $job_id, array $values) : void {
		$o_db = new Db();
		$sets = []; $params = [];
		foreach($values as $field => $value) {
			if (!in_array($field, ['status', 'message', 'result_path', 'result_name', 'started_on', 'finished_on'], true)) { continue; }
			$sets[] = "$field = ?"; $params[] = $value;
		}
		if (!sizeof($sets)) { return; }
		$params[] = $job_id;
		$o_db->query("UPDATE ".self::JOBS." SET ".join(', ', $sets)." WHERE job_id = ?", $params);
	}
	# -------------------------------------------------------
	/** Oldest documents waiting to be produced */
	public static function queuedJobs(int $limit) : array {
		if (!self::installed()) { return []; }
		$o_db = new Db();
		$qr = $o_db->query("SELECT * FROM ".self::JOBS." WHERE status = 'queued' ORDER BY created_on, job_id LIMIT ".max(1, $limit));
		$jobs = [];
		while($qr->nextRow()) { $jobs[] = $qr->getRow(); }
		return $jobs;
	}
	# -------------------------------------------------------
	/** Latest background documents of a user, with the name of their template */
	public static function jobsOf(int $user_id, int $limit=15) : array {
		if (!self::installed()) { return []; }
		$o_db = new Db();
		$qr = $o_db->query("SELECT j.*, t.name FROM ".self::JOBS." j LEFT JOIN ".self::TEMPLATES." t ON t.template_id = j.template_id WHERE j.user_id = ? ORDER BY j.job_id DESC LIMIT ".max(1, $limit), [$user_id]);
		$jobs = [];
		while($qr->nextRow()) { $jobs[] = $qr->getRow(); }
		return $jobs;
	}
	# -------------------------------------------------------
	/** Finished documents older than a number of hours: their files may be removed */
	public static function expiredJobs(int $hours) : array {
		if (!self::installed()) { return []; }
		$o_db = new Db();
		$qr = $o_db->query("SELECT * FROM ".self::JOBS." WHERE status = 'done' AND finished_on < ?", [time() - ($hours * 3600)]);
		$jobs = [];
		while($qr->nextRow()) { $jobs[] = $qr->getRow(); }
		return $jobs;
	}
	# -------------------------------------------------------
	/**
	 * Work in progress of the visual editor on a template: the Word file being edited, and its state
	 * before the last edit. Null when nothing is in progress.
	 */
	public static function draft(int $template_id) : ?array {
		$o_db = new Db();
		$qr = $o_db->query("SELECT * FROM ".self::DRAFTS." WHERE template_id = ?", [$template_id]);
		return $qr->nextRow() ? $qr->getRow() : null;
	}
	# -------------------------------------------------------
	/** Steps the visual editor can go back */
	const UNDO_DEPTH = 20;
	/** Marks the "previous" column as a pile of earlier states (it used to hold one Word file) */
	const UNDO_MARK = "IDC-UNDO-1\n";
	# -------------------------------------------------------
	/** Earlier states kept for a draft, oldest first */
	private static function undoPile(?string $previous) : array {
		if (is_null($previous) || ($previous === '')) { return []; }
		if (strpos($previous, self::UNDO_MARK) !== 0) { return [$previous]; }	// a draft written before the pile existed
		$pile = @unserialize(substr($previous, strlen(self::UNDO_MARK)), ['allowed_classes' => false]);
		return is_array($pile) ? array_values(array_filter($pile, 'is_string')) : [];
	}
	# -------------------------------------------------------
	/** Number of steps that can be undone on the draft of a template */
	public static function undoSteps(int $template_id) : int {
		$draft = self::draft($template_id);
		return $draft ? sizeof(self::undoPile($draft['previous'])) : 0;
	}
	# -------------------------------------------------------
	/** Writes the file being edited; what it replaces is piled up to be undone, step by step. $changes counts the edits. */
	public static function setDraft(int $template_id, string $content, ?int $user_id, bool $is_edit=true) : void {
		$o_db = new Db();
		if ($draft = self::draft($template_id)) {
			$pile = self::undoPile($draft['previous']);
			$pile[] = (string)$draft['content'];
			$pile = array_slice($pile, -self::UNDO_DEPTH);
			$o_db->query("UPDATE ".self::DRAFTS." SET previous = ?, content = ?, changes = changes + ?, user_id = ?, updated_on = ? WHERE template_id = ?", [self::UNDO_MARK.serialize($pile), $content, $is_edit ? 1 : 0, $user_id, time(), $template_id]);
		} else {
			$o_db->query("INSERT INTO ".self::DRAFTS." (template_id, content, previous, changes, user_id, updated_on) VALUES (?, ?, NULL, ?, ?, ?)", [$template_id, $content, $is_edit ? 1 : 0, $user_id, time()]);
		}
	}
	# -------------------------------------------------------
	/** Goes back one edit; false when there is nothing to go back to */
	public static function undoDraft(int $template_id) : bool {
		$draft = self::draft($template_id);
		$pile = $draft ? self::undoPile($draft['previous']) : [];
		if (!sizeof($pile)) { return false; }
		$content = array_pop($pile);
		$o_db = new Db();
		$o_db->query("UPDATE ".self::DRAFTS." SET content = ?, previous = ?, changes = IF(changes > 0, changes - 1, 0), updated_on = ? WHERE template_id = ?", [$content, sizeof($pile) ? self::UNDO_MARK.serialize($pile) : null, time(), $template_id]);
		return true;
	}
	# -------------------------------------------------------
	public static function clearDraft(int $template_id) : void {
		$o_db = new Db();
		$o_db->query("DELETE FROM ".self::DRAFTS." WHERE template_id = ?", [$template_id]);
	}
	# -------------------------------------------------------
}
