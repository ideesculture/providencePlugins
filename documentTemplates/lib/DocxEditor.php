<?php
/**
 * Edits made to a template from the visual editor: the Word file stays the source, every edit is
 * written in it.
 *
 * The editor shows the document rendered in the browser and names a place by the rank of its
 * paragraph in the body and a number of characters, spaces left out: the browser and Word do not
 * agree on tabs and spaces, they agree on everything else. Each edit carries the text of the
 * paragraph as the browser saw it, spaces left out: when it differs from the text of the file, the
 * edit is refused rather than written at the wrong place.
 */
class DocxEditor {
	# -------------------------------------------------------
	const W = DocxMerger::W;
	/** Characters ignored when counting: the same list is used by the editor script */
	const SPACES = " \t\n\r\u{00A0}\u{202F}\u{2009}\u{200B}\u{2002}\u{2003}\u{FEFF}";
	/** @var DOMDocument */
	private $dom;
	/** @var DOMXPath */
	private $xp;
	/** @var DOMElement[] paragraphs of the body, in reading order */
	private $paragraphs = [];
	/** @var array ranks of the paragraphs whose text was compared with what the browser saw */
	private $checked = [];
	# -------------------------------------------------------
	public static function strip(string $text) : string {
		return str_replace(preg_split('//u', self::SPACES, -1, PREG_SPLIT_NO_EMPTY), '', $text);
	}
	# -------------------------------------------------------
	private static function isSpace(string $char) : bool {
		return ($char !== '') && (mb_strpos(self::SPACES, $char) !== false);
	}
	# -------------------------------------------------------
	/**
	 * Applies edits to a .docx and returns the new file content, or null with $error set.
	 * An edit is one of:
	 *   ['kind' => 'text', 'part' => body|header|footer, 'p' => paragraph rank in that part, 'start' => n, 'end' => n, 'after_space' => bool, 'check' => text, 'text' => replacement]
	 *   ['kind' => 'block', 'p' => paragraph rank, 'check' => text, 'spec' => what is repeated]   an empty repeated part after the paragraph
	 * Without edits the file is only brought to the form the editor works on (tags held by one run).
	 */
	public static function apply(string $content, array $edits, string $work_dir, ?string &$error=null) : ?string {
		$file = tempnam($work_dir, 'edit');
		file_put_contents($file, $content);
		$zip = new ZipArchive();
		if ($zip->open($file) !== true) { @unlink($file); $error = 'not_a_docx'; return null; }
		// edits are grouped by where they go: the body, a header or a footer
		$groups = ['body' => []];
		foreach($edits as $edit) { $groups[in_array($edit['part'] ?? 'body', ['header', 'footer'], true) ? $edit['part'] : 'body'][] = $edit; }
		foreach($groups as $part => $part_edits) {
			if ($part === 'body') {
				$xml = self::editPart((string)$zip->getFromName('word/document.xml'), $part_edits, '/w:document/w:body//w:p', $error);
				if (is_null($xml)) { $zip->close(); @unlink($file); return null; }
				$zip->addFromString('word/document.xml', $xml);
				continue;
			}
			// The browser shows one header and one footer; the file may hold several (first page, even
			// pages). The edit goes to every one whose paragraph reads the same, so that they stay alike.
			$done = 0;
			for($i = 0; $i < $zip->numFiles; $i++) {
				$name = $zip->getNameIndex($i);
				if (!preg_match('!^word/'.$part.'\d*\.xml$!', $name)) { continue; }
				$ignored = null;
				$xml = self::editPart((string)$zip->getFromName($name), $part_edits, '//w:p', $ignored);
				if (!is_null($xml)) { $zip->addFromString($name, $xml); $done++; }
			}
			if (!$done) { $zip->close(); @unlink($file); $error = 'place_not_found'; return null; }
		}
		$zip->close();
		$result = file_get_contents($file);
		@unlink($file);
		return $result;
	}
	# -------------------------------------------------------
	/** Applies edits to one part of the package; returns its new XML, or null with $error set */
	private static function editPart(string $xml, array $edits, string $paragraphs, ?string &$error) : ?string {
		$editor = new DocxEditor();
		$editor->dom = new DOMDocument();
		$editor->dom->preserveWhiteSpace = true;
		if (!@$editor->dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) { $error = 'unreadable'; return null; }
		$editor->xp = new DOMXPath($editor->dom);
		$editor->xp->registerNamespace('w', self::W);
		$editor->gather($paragraphs);
		$editor->paragraphs = iterator_to_array($editor->xp->query($paragraphs));
		// from the end of the part to its start, so that an edit never moves the place of the next one
		usort($edits, fn($a, $b) => [(int)$b['p'], (int)($b['start'] ?? 0)] <=> [(int)$a['p'], (int)($a['start'] ?? 0)]);
		foreach($edits as $edit) {
			if (!$editor->edit($edit)) { $error = 'place_not_found'; return null; }
		}
		return $editor->dom->saveXML();
	}
	# -------------------------------------------------------
	private function paragraphOf(DOMNode $node) : ?DOMElement {
		for($n = $node->parentNode; $n; $n = $n->parentNode) {
			if (($n instanceof DOMElement) && ($n->namespaceURI === self::W) && ($n->localName === 'p')) { return $n; }
		}
		return null;
	}
	# -------------------------------------------------------
	private function textNodes(DOMElement $paragraph) : array {
		$nodes = [];
		foreach($this->xp->query('.//w:t', $paragraph) as $t) {
			if ($this->paragraphOf($t) === $paragraph) { $nodes[] = $t; }
		}
		return $nodes;
	}
	# -------------------------------------------------------
	private function setText(DOMElement $t, string $text) : void {
		while($t->firstChild) { $t->removeChild($t->firstChild); }
		$t->appendChild($this->dom->createTextNode($text));
		$t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
	}
	# -------------------------------------------------------
	/** A tag cut across runs by Word is brought back into the run where it starts */
	private function gather(string $paragraphs) : void {
		foreach($this->xp->query($paragraphs) as $paragraph) {
			$nodes = $this->textNodes($paragraph);
			if (sizeof($nodes) < 2) { continue; }
			$joined = ''; $spans = [];
			foreach($nodes as $i => $t) { $spans[$i] = [strlen($joined), strlen($joined) + strlen($t->textContent)]; $joined .= $t->textContent; }
			if ((strpos($joined, '{{') === false) || !preg_match_all(DocxMerger::TAG, $joined, $matches, PREG_OFFSET_CAPTURE)) { continue; }
			foreach(array_reverse($matches[0]) as [$text, $offset]) {
				$end = $offset + strlen($text);
				$first = $last = null;
				foreach($spans as $i => [$from, $to]) {
					if (is_null($first) && ($offset < $to) && ($to > $from)) { $first = $i; }
					if (($end > $from) && ($to > $from)) { $last = $i; }
				}
				if (is_null($first) || is_null($last) || ($first === $last)) { continue; }
				$head = substr($nodes[$first]->textContent, 0, $offset - $spans[$first][0]);
				$tail = substr($nodes[$last]->textContent, $end - $spans[$last][0]);
				$this->setText($nodes[$first], $head.$text);
				for($i = $first + 1; $i < $last; $i++) { $this->setText($nodes[$i], ''); }
				$this->setText($nodes[$last], $tail);
			}
		}
	}
	# -------------------------------------------------------
	/**
	 * Place reached after $count characters that are not spaces: [index of the text node, offset in
	 * characters]. With $skip_spaces the spaces that follow are passed too.
	 */
	private function locate(array $nodes, int $count, bool $skip_spaces) : ?array {
		$seen = 0; $place = ($count === 0) ? [0, 0] : null;
		foreach($nodes as $i => $t) {
			$chars = preg_split('//u', $t->textContent, -1, PREG_SPLIT_NO_EMPTY);
			foreach($chars as $j => $char) {
				if ($place && $skip_spaces && self::isSpace($char)) { $place = [$i, $j + 1]; continue; }
				if ($place) { return $place; }
				if (!self::isSpace($char)) { $seen++; }
				if ($seen === $count) { $place = [$i, $j + 1]; if (!$skip_spaces) { return $place; } }
			}
		}
		return $place;
	}
	# -------------------------------------------------------
	private function edit(array $edit) : bool {
		$paragraph = $this->paragraphs[(int)$edit['p']] ?? null;
		if (!$paragraph) { return false; }
		$nodes = $this->textNodes($paragraph);
		$text = '';
		foreach($nodes as $t) { $text .= $t->textContent; }
		// compared once per paragraph: a second edit of the same paragraph finds the text already changed
		if (!isset($this->checked[(int)$edit['p']]) && (self::strip($text) !== self::strip((string)($edit['check'] ?? '')))) { return false; }
		$this->checked[(int)$edit['p']] = true;

		if (($edit['kind'] ?? 'text') === 'block') {
			$spec = DocxMerger::clean((string)$edit['spec']);
			$next = $paragraph->nextSibling;
			foreach(['{{repeat '.$spec.'}}', '', '{{/repeat}}'] as $line) {
				$p = $this->dom->createElementNS(self::W, 'w:p');
				if ($line !== '') {
					$r = $this->dom->createElementNS(self::W, 'w:r');
					$t = $this->dom->createElementNS(self::W, 'w:t');
					$this->setText($t, $line);
					$r->appendChild($t); $p->appendChild($r);
				}
				$paragraph->parentNode->insertBefore($p, $next);
			}
			return true;
		}

		$replacement = (string)($edit['text'] ?? '');
		$start = (int)$edit['start']; $end = max($start, (int)($edit['end'] ?? $start));
		if (!sizeof($nodes)) {
			// an empty paragraph receives a run of its own
			if (($start !== 0) || ($replacement === '')) { return $replacement === ''; }
			$r = $this->dom->createElementNS(self::W, 'w:r');
			$t = $this->dom->createElementNS(self::W, 'w:t');
			$this->setText($t, $replacement);
			$r->appendChild($t); $paragraph->appendChild($r);
			return true;
		}
		$from = $this->locate($nodes, $start, !empty($edit['after_space']));
		$to = ($end > $start) ? $this->locate($nodes, $end, false) : $from;
		if (!$from || !$to) { return false; }
		$chars = fn($t) => preg_split('//u', $t->textContent, -1, PREG_SPLIT_NO_EMPTY);
		$head = join('', array_slice($chars($nodes[$from[0]]), 0, $from[1]));
		$tail = join('', array_slice($chars($nodes[$to[0]]), $to[1]));
		if ($from[0] === $to[0]) {
			$this->setText($nodes[$from[0]], $head.$replacement.$tail);
		} else {
			$this->setText($nodes[$from[0]], $head.$replacement);
			for($i = $from[0] + 1; $i < $to[0]; $i++) { $this->setText($nodes[$i], ''); }
			$this->setText($nodes[$to[0]], $tail);
		}
		return true;
	}
	# -------------------------------------------------------
}
