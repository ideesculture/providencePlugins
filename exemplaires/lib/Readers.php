<?php
/**
 * Readers of the library.
 *
 * A reader is a public account of CollectiveAccess (class 1: no access to the cataloguing application), so that
 * the stock lending desk and the reading room find it as they are. The account is active: its owner may be
 * given access to the public site later. Its card number is its user name, which is what the stock lookup of
 * the desk searches. What a library keeps about a reader (category, subscription, blocking) is in a table of
 * this plugin, one row per account.
 */
class Readers {
	const TABLE = 'idc_lecteurs';
	# -------------------------------------------------------
	private $settings;
	private $o_db;
	# -------------------------------------------------------
	public function __construct(array $settings) {
		$this->settings = $settings;
		$this->o_db = new Db();
	}
	# -------------------------------------------------------
	/** Creates the table when missing. Additive, safe to run again; called from the screens of the readers only. */
	public function ensureTable() : void {
		$this->o_db->query("
			CREATE TABLE IF NOT EXISTS ".self::TABLE." (
				user_id int unsigned NOT NULL PRIMARY KEY,
				category varchar(60) NOT NULL DEFAULT '',
				registered_on date NULL,
				subscribed_until date NULL,
				blocked tinyint unsigned NOT NULL DEFAULT 0,
				block_reason varchar(255) NOT NULL DEFAULT '',
				note text NULL,
				updated_on int unsigned NOT NULL DEFAULT 0
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}
	# -------------------------------------------------------
	public function tableExists() : bool {
		return in_array(self::TABLE, $this->o_db->getTables(), true);
	}
	# -------------------------------------------------------
	/** Categories of readers: [code => ['label' => text, 'quota' => loans at a time, 0 for no limit]] */
	public function categories() : array {
		$out = [];
		foreach((array)($this->settings['reader_categories'] ?? []) as $code => $category) {
			if (!is_array($category)) { continue; }
			$out[(string)$code] = ['label' => (string)($category['label'] ?? $code), 'quota' => max(0, (int)($category['quota'] ?? 0))];
		}
		return $out;
	}
	# -------------------------------------------------------
	/** Loans of each reader that are out now; the copies read on the spot (mirrors of the reading room) do not count */
	public function loansOut(array $user_ids) : array {
		$out = array_fill_keys(array_map('intval', $user_ids), 0);
		if (!sizeof($out)) { return $out; }
		$mirror = in_array('idc_consultations', $this->o_db->getTables(), true) ? " AND c.checkout_id NOT IN (SELECT native_checkout_id FROM idc_consultations WHERE native_checkout_id IS NOT NULL)" : "";
		$qr = $this->o_db->query("SELECT c.user_id, COUNT(*) n FROM ca_object_checkouts c WHERE c.user_id IN (?) AND c.checkout_date IS NOT NULL AND c.return_date IS NULL AND c.deleted = 0{$mirror} GROUP BY c.user_id", [array_keys($out)]);
		while($qr->nextRow()) { $out[(int)$qr->get('user_id')] = (int)$qr->get('n'); }
		return $out;
	}
	# -------------------------------------------------------
	/** Readers, by name. $q narrows to a card number, a name or an e-mail. Returns ['total' => n, 'rows' => [...]] */
	public function rows(string $q='', int $limit=100, int $offset=0) : array {
		$where = "u.userclass = 1"; $params = [];
		if (($q = trim($q)) !== '') {
			$like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
			$where .= " AND (u.user_name LIKE ? OR u.lname LIKE ? OR u.fname LIKE ? OR u.email LIKE ? OR CONCAT(u.fname, ' ', u.lname) LIKE ?)";
			$params = [$like, $like, $like, $like, $like];
		}
		$from = "FROM ".self::TABLE." r INNER JOIN ca_users u ON u.user_id = r.user_id WHERE {$where}";
		$qr = $this->o_db->query("SELECT COUNT(*) n {$from}", $params);
		$total = $qr->nextRow() ? (int)$qr->get('n') : 0;
		$rows = [];
		$qr = $this->o_db->query("SELECT u.user_id, u.user_name, u.fname, u.lname, u.email, u.active, r.category, r.registered_on, r.subscribed_until, r.blocked, r.block_reason, r.note {$from} ORDER BY u.lname, u.fname, u.user_id LIMIT ".max(1, $limit)." OFFSET ".max(0, $offset), $params);
		while($qr->nextRow()) { $rows[(int)$qr->get('user_id')] = $qr->getRow(); }
		$out = $this->loansOut(array_keys($rows));
		foreach($rows as $id => $row) { $rows[$id]['loans_out'] = $out[$id] ?? 0; }
		return ['total' => $total, 'rows' => array_values($rows)];
	}
	# -------------------------------------------------------
	public function get(int $user_id) : ?array {
		$qr = $this->o_db->query("SELECT u.user_id, u.user_name, u.fname, u.lname, u.email, u.active, r.category, r.registered_on, r.subscribed_until, r.blocked, r.block_reason, r.note FROM ".self::TABLE." r INNER JOIN ca_users u ON u.user_id = r.user_id WHERE r.user_id = ? AND u.userclass = 1", [$user_id]);
		if (!$qr->nextRow()) { return null; }
		$row = $qr->getRow(); $row['loans_out'] = $this->loansOut([$user_id])[$user_id] ?? 0;
		return $row;
	}
	# -------------------------------------------------------
	/** Next free card number, after the highest one made of the configured prefix and digits */
	public function nextCardNumber() : string {
		$prefix = (string)($this->settings['reader_card_prefix'] ?? 'L'); $digits = max(3, (int)($this->settings['reader_card_digits'] ?? 6));
		$qr = $this->o_db->query("SELECT user_name FROM ca_users WHERE user_name REGEXP ? ORDER BY LENGTH(user_name) DESC, user_name DESC LIMIT 1", ['^'.preg_quote($prefix, '/').'[0-9]+$']);
		$n = $qr->nextRow() ? (int)substr((string)$qr->get('user_name'), strlen($prefix)) : 0;
		return $prefix.str_pad((string)($n + 1), $digits, '0', STR_PAD_LEFT);
	}
	# -------------------------------------------------------
	/** A day typed as 31/12/2027 or 2027-12-31, as Y-m-d; '' when empty, null when not a date */
	public static function day(string $text) : ?string {
		$text = trim($text);
		if ($text === '') { return ''; }
		if (preg_match('!^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$!', $text, $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) { return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]); }
		if (preg_match('!^(\d{4})-(\d{2})-(\d{2})$!', $text, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) { return $text; }
		return null;
	}
	# -------------------------------------------------------
	/**
	 * Creates ($user_id = 0) or changes a reader. Returns [user id or 0, error texts by field].
	 * $values: card, lname, fname, email, category, registered_on, subscribed_until, blocked, block_reason, note
	 */
	public function save(int $user_id, array $values) : array {
		$errors = [];
		$text = fn($key) => trim((string)($values[$key] ?? ''));
		$card = $text('card'); $lname = $text('lname'); $email = $text('email');
		if ($lname === '') { $errors['lname'] = IdC::_t('The name is missing.'); }
		if ($card === '') { $card = $this->nextCardNumber(); }
		if (!preg_match('/^[A-Za-z0-9._-]{2,60}$/', $card)) { $errors['card'] = IdC::_t('A card number is made of letters, digits, dots and hyphens.'); }
		if (($email !== '') && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors['email'] = IdC::_t('This e-mail address is not valid.'); }
		$categories = $this->categories(); $category = $text('category');
		if (!isset($categories[$category])) { $category = (string)(array_key_first($categories) ?? ''); }
		$days = [];
		foreach(['registered_on', 'subscribed_until'] as $key) { if (($days[$key] = self::day($text($key))) === null) { $errors[$key] = IdC::_t('This date is not valid (expected: 31/12/2027).'); } }
		// a card number is the user name of the account: it cannot be the one of another account
		$qr = $this->o_db->query("SELECT user_id FROM ca_users WHERE user_name = ? AND user_id <> ?", [$card, $user_id]);
		if ($qr->nextRow()) { $errors['card'] = IdC::_t('This card number is already used.'); }
		if (sizeof($errors)) { return [0, $errors]; }

		$t_user = new ca_users(); $t_user->setMode(ACCESS_WRITE);
		if ($user_id) {
			if (!$t_user->load($user_id) || ((int)$t_user->get('userclass') !== 1) || !$this->get($user_id)) { return [0, ['card' => IdC::_t('This reader does not exist.')]]; }
		}
		// without an address of his own, the reader gets one that reaches nobody: the account needs one
		$t_user->set(['user_name' => $card, 'fname' => $text('fname'), 'lname' => $lname, 'email' => ($email !== '') ? $email : strtolower($card).'@lecteur.invalid']);
		if (!$user_id) {
			// active public account: no access to the cataloguing application; its password is random until the
			// reader asks for one of his own on the public site
			$t_user->set(['userclass' => 1, 'active' => 1, 'password' => bin2hex(random_bytes(24))]);
			$t_user->insert();
		} else {
			$t_user->update();
		}
		if ($t_user->numErrors()) { return [0, ['card' => join('; ', $t_user->getErrors())]]; }
		$user_id = (int)$t_user->getPrimaryKey();
		$this->o_db->query("INSERT INTO ".self::TABLE." (user_id, category, registered_on, subscribed_until, blocked, block_reason, note, updated_on) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
			ON DUPLICATE KEY UPDATE category = VALUES(category), registered_on = VALUES(registered_on), subscribed_until = VALUES(subscribed_until), blocked = VALUES(blocked), block_reason = VALUES(block_reason), note = VALUES(note), updated_on = VALUES(updated_on)",
			[$user_id, $category, ($days['registered_on'] !== '') ? $days['registered_on'] : date('Y-m-d'), ($days['subscribed_until'] !== '') ? $days['subscribed_until'] : null, empty($values['blocked']) ? 0 : 1, mb_substr($text('block_reason'), 0, 255), $text('note'), time()]);
		return [$user_id, []];
	}
	# -------------------------------------------------------
	/**
	 * Removes a reader who has nothing out: his past loans go to the anonymous reader, his row is deleted and
	 * his account is closed. Returns an error text, or '' when done.
	 */
	public function remove(int $user_id) : string {
		if (!($reader = $this->get($user_id))) { return IdC::_t('This reader does not exist.'); }
		$qr = $this->o_db->query("SELECT COUNT(*) n FROM ca_object_checkouts WHERE user_id = ? AND return_date IS NULL AND deleted = 0", [$user_id]);
		if ($qr->nextRow() && ((int)$qr->get('n') > 0)) { return IdC::_t('This reader still has loans or reservations: check them in or cancel them first.'); }
		if (in_array('idc_consultations', $this->o_db->getTables(), true)) {
			$qr = $this->o_db->query("SELECT COUNT(*) n FROM idc_consultations WHERE user_id = ? AND state IN ('requested', 'granted', 'out')", [$user_id]);
			if ($qr->nextRow() && ((int)$qr->get('n') > 0)) { return IdC::_t('This reader still has documents asked for or out in the reading room: close these requests first.'); }
		}
		if (!($anonymous_id = exemplairesPlugin::anonymousUserId($this->settings))) { return IdC::_t('The anonymous reader account could not be created.'); }
		$this->o_db->query("UPDATE ca_object_checkouts SET user_id = ?, checkout_notes = '', return_notes = '' WHERE user_id = ?", [$anonymous_id, $user_id]);
		if (in_array('idc_consultations', $this->o_db->getTables(), true)) { $this->o_db->query("UPDATE idc_consultations SET user_id = ? WHERE user_id = ?", [$anonymous_id, $user_id]); }
		$this->o_db->query("DELETE FROM ".self::TABLE." WHERE user_id = ?", [$user_id]);
		$t_user = new ca_users($user_id); $t_user->setMode(ACCESS_WRITE); $t_user->delete();
		return $t_user->numErrors() ? join('; ', $t_user->getErrors()) : '';
	}
	# -------------------------------------------------------
	/** What the desk should know before lending to a reader: texts, empty when nothing stands in the way */
	public function warnings(int $user_id, bool $tell_unregistered=false) : array {
		if (!$this->tableExists()) { return []; }
		if (!($reader = $this->get($user_id))) {
			// the stock desk also finds the accounts of the staff: lending to one of them leaves the reader out of the file
			return $tell_unregistered ? [IdC::_t('This account is not in the file of readers: it has no card, category nor subscription. Register the reader (Tools > Library > Readers) to follow his loans.')] : [];
		}
		$out = [];
		if ((int)$reader['blocked']) { $out[] = (trim((string)$reader['block_reason']) !== '') ? IdC::_t('This reader is blocked: %1.', trim((string)$reader['block_reason'])) : IdC::_t('This reader is blocked.'); }
		if (($until = (string)$reader['subscribed_until']) && ($until < date('Y-m-d'))) { $out[] = IdC::_t('The subscription of this reader ended on %1.', date('d/m/Y', strtotime($until))); }
		$category = $this->categories()[(string)$reader['category']] ?? null;
		if ($category && ($category['quota'] > 0) && ((int)$reader['loans_out'] >= $category['quota'])) { $out[] = IdC::_t('This reader already has %1 loan(s) out, the limit of the category %2 being %3.', (int)$reader['loans_out'], $category['label'], $category['quota']); }
		return $out;
	}
	# -------------------------------------------------------
}
