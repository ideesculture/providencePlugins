<?php
/**
 * Tables of the plugin: the queue of records to recompute, and the log the engine relies on.
 *
 * The queue is a table of its own rather than a metadata element so that flagging a record, possibly
 * another one than the record being saved, saves nothing and fires no hook.
 *
 * The log mirrors the history container written on the records, with codes instead of labels. The
 * engine reads it to know how a record reached its state (automatic, decision, manual entry) and how
 * many times it looped; the container remains what users see and search.
 */
class StateMachineStore {
	# -------------------------------------------------------
	const QUEUE = 'plugin_statemachine_queue';
	const LOG = 'plugin_statemachine_log';
	/** @var bool|null */
	private static $installed = null;
	# -------------------------------------------------------
	public static function installed() : bool {
		if (!is_null(self::$installed)) { return self::$installed; }
		try {
			$o_db = new Db();
			$qr = $o_db->query("SHOW TABLES LIKE '".self::QUEUE."'");
			$queue = (bool)$qr->nextRow();
			$qr = $o_db->query("SHOW TABLES LIKE '".self::LOG."'");
			return self::$installed = ($queue && (bool)$qr->nextRow());
		} catch (Throwable $e) {
			return self::$installed = false;
		}
	}
	# -------------------------------------------------------
	/**
	 * Creates the tables when missing. Additive, safe to run again. Never called from a save hook:
	 * creating a table would commit the transaction of the record being saved.
	 */
	public static function install() : bool {
		$o_db = new Db();
		$o_db->query("
			CREATE TABLE IF NOT EXISTS ".self::QUEUE." (
				table_num smallint unsigned NOT NULL,
				row_id int unsigned NOT NULL,
				depth tinyint unsigned NOT NULL DEFAULT 0,
				propagate tinyint unsigned NOT NULL DEFAULT 1,
				origin_table_num smallint unsigned NULL,
				origin_row_id int unsigned NULL,
				queued_at int unsigned NOT NULL,
				PRIMARY KEY (table_num, row_id),
				KEY i_queued_at (queued_at)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
		");
		$o_db->query("
			CREATE TABLE IF NOT EXISTS ".self::LOG." (
				log_id int unsigned NOT NULL AUTO_INCREMENT,
				table_num smallint unsigned NOT NULL,
				row_id int unsigned NOT NULL,
				machine varchar(100) NOT NULL,
				from_state varchar(100) NULL,
				to_state varchar(100) NOT NULL,
				transition varchar(100) NULL,
				mode varchar(10) NOT NULL,
				is_loop tinyint unsigned NOT NULL DEFAULT 0,
				origin_table_num smallint unsigned NULL,
				origin_row_id int unsigned NULL,
				user_id int unsigned NULL,
				logged_at int unsigned NOT NULL,
				PRIMARY KEY (log_id),
				KEY i_row (table_num, row_id, log_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
		");
		self::$installed = null;
		return self::installed();
	}
	# -------------------------------------------------------
	/**
	 * Flags a record as "to recompute". A record already queued keeps its place; it is only made to
	 * propagate, or brought closer to the user's action, when the new request asks for more.
	 * Failures are silent: a missing table must never prevent a record from being saved.
	 */
	public static function push(int $table_num, int $row_id, int $depth=0, bool $propagate=true, ?int $origin_table_num=null, ?int $origin_row_id=null) : void {
		if (!$table_num || !$row_id) { return; }
		try {
			$o_db = new Db();
			$o_db->query("
				INSERT INTO ".self::QUEUE." (table_num, row_id, depth, propagate, origin_table_num, origin_row_id, queued_at)
				VALUES (?, ?, ?, ?, ?, ?, ?)
				ON DUPLICATE KEY UPDATE depth = LEAST(depth, VALUES(depth)), propagate = GREATEST(propagate, VALUES(propagate))
			", [$table_num, $row_id, $depth, $propagate ? 1 : 0, $origin_table_num, $origin_row_id, time()]);
		} catch (Throwable $e) {
			// table missing (plugin not installed yet) or database busy: the periodic sweep will catch up
		}
	}
	# -------------------------------------------------------
	/** Name of the lock of the queue: MariaDB locks are server-wide, hence the database name */
	private static function lockName() : string {
		return 'idc_statemachine_queue_'.__CA_DB_DATABASE__;
	}
	# -------------------------------------------------------
	/** Takes the lock of the queue, waiting at most $wait seconds. False when another worker holds it. */
	public static function lock(int $wait) : bool {
		try {
			$o_db = new Db();
			$qr = $o_db->query("SELECT GET_LOCK(?, ?) l", [self::lockName(), max(0, $wait)]);
			return $qr->nextRow() && ((int)$qr->get('l') === 1);
		} catch (Throwable $e) {
			return false;
		}
	}
	# -------------------------------------------------------
	public static function unlock() : void {
		try {
			$o_db = new Db();
			$o_db->query("SELECT RELEASE_LOCK(?)", [self::lockName()]);
		} catch (Throwable $e) {
			// the lock goes with the connection anyway
		}
	}
	# -------------------------------------------------------
	/** Oldest queued records */
	public static function next(int $limit) : array {
		$o_db = new Db();
		$qr = $o_db->query("SELECT * FROM ".self::QUEUE." ORDER BY queued_at, table_num, row_id LIMIT ".max(1, $limit));
		$rows = [];
		while($qr->nextRow()) { $rows[] = $qr->getRow(); }
		return $rows;
	}
	# -------------------------------------------------------
	public static function remove(int $table_num, int $row_id) : void {
		$o_db = new Db();
		$o_db->query("DELETE FROM ".self::QUEUE." WHERE table_num = ? AND row_id = ?", [$table_num, $row_id]);
	}
	# -------------------------------------------------------
	public static function isQueued(int $table_num, int $row_id) : bool {
		if (!self::installed()) { return false; }
		$o_db = new Db();
		$qr = $o_db->query("SELECT 1 FROM ".self::QUEUE." WHERE table_num = ? AND row_id = ?", [$table_num, $row_id]);
		return (bool)$qr->nextRow();
	}
	# -------------------------------------------------------
	public static function queueLength() : int {
		if (!self::installed()) { return 0; }
		$o_db = new Db();
		$qr = $o_db->query("SELECT count(*) c FROM ".self::QUEUE);
		return $qr->nextRow() ? (int)$qr->get('c') : 0;
	}
	# -------------------------------------------------------
	public static function log(array $entry) : void {
		$o_db = new Db();
		$o_db->query("
			INSERT INTO ".self::LOG." (table_num, row_id, machine, from_state, to_state, transition, mode, is_loop, origin_table_num, origin_row_id, user_id, logged_at)
			VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
		", [
			(int)$entry['table_num'], (int)$entry['row_id'], (string)$entry['machine'], $entry['from'] ?? null, (string)$entry['to'],
			$entry['transition'] ?? null, (string)$entry['mode'], empty($entry['loop']) ? 0 : 1,
			$entry['origin_table_num'] ?? null, $entry['origin_row_id'] ?? null, $entry['user_id'] ?? null, time()
		]);
	}
	# -------------------------------------------------------
	/** Log of a record, oldest first */
	public static function logOf(int $table_num, int $row_id) : array {
		if (!self::installed()) { return []; }
		$o_db = new Db();
		$qr = $o_db->query("SELECT * FROM ".self::LOG." WHERE table_num = ? AND row_id = ? ORDER BY log_id", [$table_num, $row_id]);
		$rows = [];
		while($qr->nextRow()) { $rows[] = $qr->getRow(); }
		return $rows;
	}
	# -------------------------------------------------------
}
