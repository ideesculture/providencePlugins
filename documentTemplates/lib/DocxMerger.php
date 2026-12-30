<?php
/**
 * Fills a Word document (.docx) used as a template. Knows nothing of CollectiveAccess: values come
 * from a resolver (see DocxMergerResolver).
 *
 * A tag is written in the document in one of two forms, which may be mixed:
 *   - text between double braces, typed in Word:  {{ca_loans.idno}}
 *   - a Word content control whose "Tag" property starts with "ca:" :  ca:ca_loans.idno
 *     (what a visual editor inserts; it survives formatting changes made in Word)
 *
 * Tags:
 *   {{<field or display template>}}      a value
 *   {{image [version] [width=4cm] [height=3cm]}}   a picture
 *   {{repeat <what> [key=value ...]}} ... {{/repeat}}   a part repeated for each row the resolver returns
 *
 * A repeated part is a table row when both markers stand in the same row, the rows from one marker to
 * the other when they stand in two rows of the same table, the paragraphs between the markers
 * otherwise. As a content control, the repeated part is what the control wraps. Repeats do not nest.
 */
interface DocxMergerResolver {
	/** Text of a tag, for the main record ($context null) or for one row of a repeated part */
	public function value(string $spec, ?array $context) : string;
	/** Rows of a repeated part: one context per row, handed back to value() and image() */
	public function rows(string $spec) : array;
	/** Picture of a tag: ['path' => file, 'width' => px, 'height' => px], or null when there is none */
	public function image(string $spec, ?array $context) : ?array;
}

class DocxMerger {
	# -------------------------------------------------------
	const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
	const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	const REL = 'http://schemas.openxmlformats.org/package/2006/relationships';
	const TAG = '/\{\{(.+?)\}\}/su';
	const SDT_PREFIX = 'ca:';
	const BLOCK_ATTR = 'ca-block';
	/** English keywords, and the French ones a museum may type */
	const REPEAT_WORDS = ['repeat', 'repeter', 'répéter'];

	/** @var string path of the template */
	private $source;
	/** @var array problems met while reading the template */
	private $errors = [];
	/** @var array [block number => spec] for the part being processed */
	private $blocks = [];
	/** @var int */
	private $image_count = 0;
	/** @var array pictures to add to the package: [name in word/media => path] */
	private $media = [];
	/** @var array relationships to add, per part: [part => [[id, target]]] */
	private $relationships = [];
	# -------------------------------------------------------
	public function __construct(string $docx_path) {
		$this->source = $docx_path;
	}
	# -------------------------------------------------------
	public function errors() : array {
		return $this->errors;
	}
	# -------------------------------------------------------
	/** Parts of the package that may hold tags */
	private function parts(ZipArchive $zip) : array {
		$parts = [];
		for($i = 0; $i < $zip->numFiles; $i++) {
			$name = $zip->getNameIndex($i);
			if (preg_match('!^word/(document|header\d*|footer\d*|footnotes|endnotes)\.xml$!', $name)) { $parts[] = $name; }
		}
		sort($parts);
		return $parts;
	}
	# -------------------------------------------------------
	private function load(string $xml) : ?DOMDocument {
		$dom = new DOMDocument();
		$dom->preserveWhiteSpace = true;
		return @$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE) ? $dom : null;
	}
	# -------------------------------------------------------
	private function xpath(DOMDocument $dom) : DOMXPath {
		$xp = new DOMXPath($dom);
		$xp->registerNamespace('w', self::W);
		return $xp;
	}
	# -------------------------------------------------------
	/** What Word autocorrection does to a tag typed by hand is undone: curly quotes, non-breaking spaces */
	public static function clean(string $spec) : string {
		$spec = strtr($spec, ["\u{201C}" => '"', "\u{201D}" => '"', "\u{00AB}" => '"', "\u{00BB}" => '"', "\u{2018}" => "'", "\u{2019}" => "'", "\u{00A0}" => ' ', "\u{202F}" => ' ']);
		return trim(preg_replace('/\s+/u', ' ', $spec));
	}
	# -------------------------------------------------------
	/** Splits a tag into ['kind' => field|image|repeat|end, 'spec' => text after the keyword] */
	public static function parse(string $spec) : array {
		$spec = self::clean($spec);
		$word = mb_strtolower((string)strtok($spec, ' '));
		$rest = trim(mb_substr($spec, mb_strlen($word)));
		if (in_array($word, self::REPEAT_WORDS, true)) { return ['kind' => 'repeat', 'spec' => $rest]; }
		if (($word[0] ?? '') === '/' && in_array(mb_substr($word, 1), self::REPEAT_WORDS, true)) { return ['kind' => 'end', 'spec' => '']; }
		if ($word === 'image') { return ['kind' => 'image', 'spec' => $rest]; }
		return ['kind' => 'field', 'spec' => $spec];
	}
	# -------------------------------------------------------
	/** key=value options at the end of a tag: ['words' => [...], 'options' => [...]] */
	public static function options(string $spec) : array {
		$words = []; $options = [];
		preg_match_all('/([\p{L}_]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|(\S+))|(\S+)/u', $spec, $matches, PREG_SET_ORDER);
		foreach($matches as $m) {
			if (strlen($m[1])) { $options[mb_strtolower($m[1])] = strlen($m[2] ?? '') ? $m[2] : (strlen($m[3] ?? '') ? $m[3] : ($m[4] ?? '')); }
			else { $words[] = $m[5]; }
		}
		return ['words' => $words, 'options' => $options];
	}
	# -------------------------------------------------------
	private function paragraphOf(DOMNode $node) : ?DOMElement {
		for($n = $node->parentNode; $n; $n = $n->parentNode) {
			if (($n instanceof DOMElement) && ($n->namespaceURI === self::W) && ($n->localName === 'p')) { return $n; }
		}
		return null;
	}
	# -------------------------------------------------------
	private function ancestor(DOMNode $node, string $name) : ?DOMElement {
		for($n = $node->parentNode; $n; $n = $n->parentNode) {
			if (($n instanceof DOMElement) && ($n->namespaceURI === self::W) && ($n->localName === $name)) { return $n; }
		}
		return null;
	}
	# -------------------------------------------------------
	/** Content controls carrying a tag become plain tags, or mark the part they wrap as repeated */
	private function unwrapControls(DOMDocument $dom) : void {
		$xp = $this->xpath($dom);
		while(true) {
			// innermost first, so that a control found inside a repeated part is settled before its wrapper
			$found = $xp->query("//w:sdt[w:sdtPr/w:tag[starts-with(@w:val, '".self::SDT_PREFIX."')]][not(.//w:sdt[w:sdtPr/w:tag[starts-with(@w:val, '".self::SDT_PREFIX."')]])]");
			if (!$found->length) { break; }
			$sdt = $found->item(0);
			$spec = self::clean(substr($xp->query('w:sdtPr/w:tag', $sdt)->item(0)->getAttributeNS(self::W, 'val'), strlen(self::SDT_PREFIX)));
			$content = $xp->query('w:sdtContent', $sdt)->item(0);
			$parsed = self::parse($spec);
			if ($content && ($parsed['kind'] === 'repeat')) {
				$number = sizeof($this->blocks) + 1;
				$this->blocks[$number] = $parsed['spec'];
				foreach($content->childNodes as $child) {
					if ($child instanceof DOMElement) { $child->setAttribute(self::BLOCK_ATTR, (string)$number); }
				}
			} elseif ($content) {
				// the tag takes the place of the sample text, in the formatting of its first run
				$runs = $xp->query('.//w:r', $content);
				if ($runs->length) {
					$first = $runs->item(0);
					foreach(iterator_to_array($runs) as $i => $run) { if ($i > 0) { $run->parentNode->removeChild($run); } }
					foreach(iterator_to_array($first->childNodes) as $child) {
						if (!(($child instanceof DOMElement) && ($child->localName === 'rPr'))) { $first->removeChild($child); }
					}
					$t = $dom->createElementNS(self::W, 'w:t');
					$t->appendChild($dom->createTextNode('{{'.$spec.'}}'));
					$first->appendChild($t);
				} else {
					$run = $dom->createElementNS(self::W, 'w:r');
					$t = $dom->createElementNS(self::W, 'w:t');
					$t->appendChild($dom->createTextNode('{{'.$spec.'}}'));
					$run->appendChild($t);
					$paragraphs = $xp->query('.//w:p', $content);
					($paragraphs->length ? $paragraphs->item(0) : $content)->appendChild($run);
				}
			}
			if ($content) {
				while($content->firstChild) { $sdt->parentNode->insertBefore($content->firstChild, $sdt); }
			}
			$sdt->parentNode->removeChild($sdt);
		}
	}
	# -------------------------------------------------------
	/** Text nodes of a paragraph, in reading order, those of nested paragraphs (text boxes) left out */
	private function textNodes(DOMXPath $xp, DOMElement $paragraph) : array {
		$nodes = [];
		foreach($xp->query('.//w:t', $paragraph) as $t) {
			if ($this->paragraphOf($t) === $paragraph) { $nodes[] = $t; }
		}
		return $nodes;
	}
	# -------------------------------------------------------
	/**
	 * Word cuts a typed text into several runs (spelling marks, formatting, edits): a tag found across
	 * runs is brought back whole into the run where it starts, and takes its formatting.
	 */
	private function gatherTags(DOMDocument $dom) : void {
		$xp = $this->xpath($dom);
		foreach($xp->query('//w:p') as $paragraph) {
			$nodes = $this->textNodes($xp, $paragraph);
			if (sizeof($nodes) < 2) { continue; }
			$joined = ''; $spans = [];
			foreach($nodes as $i => $t) { $spans[$i] = [strlen($joined), strlen($joined) + strlen($t->textContent)]; $joined .= $t->textContent; }
			if ((strpos($joined, '{{') === false) || !preg_match_all(self::TAG, $joined, $matches, PREG_OFFSET_CAPTURE)) { continue; }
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
	private function setText(DOMElement $t, string $text) : void {
		while($t->firstChild) { $t->removeChild($t->firstChild); }
		$t->appendChild($t->ownerDocument->createTextNode($text));
		$t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
	}
	# -------------------------------------------------------
	private function isEmpty(DOMXPath $xp, DOMElement $element) : bool {
		if ($xp->query('.//w:drawing | .//w:pict | .//w:object', $element)->length) { return false; }
		$text = '';
		foreach($xp->query('.//w:t', $element) as $t) { $text .= $t->textContent; }
		return trim($text) === '';
	}
	# -------------------------------------------------------
	/** Siblings from one node to another, both included; null when they are not siblings in that order */
	private function siblings(DOMElement $from, DOMElement $to) : ?array {
		$nodes = [];
		for($n = $from; $n; $n = $n->nextSibling) {
			if ($n instanceof DOMElement) { $nodes[] = $n; }
			if ($n === $to) { return $nodes; }
		}
		return null;
	}
	# -------------------------------------------------------
	/** Pairs of repeat markers typed as text mark what stands between them as a repeated part */
	private function markRepeats(DOMDocument $dom, string $part) : void {
		$xp = $this->xpath($dom);
		$open = null;
		foreach(iterator_to_array($xp->query('//w:t[contains(., "{{")]')) as $t) {
			if (!preg_match_all(self::TAG, $t->textContent, $matches, PREG_SET_ORDER)) { continue; }
			foreach($matches as $m) {
				$parsed = self::parse($m[1]);
				if ($parsed['kind'] === 'repeat') {
					if ($open) { $this->errors[] = ['part' => $part, 'error' => 'nested', 'tag' => self::clean($m[1])]; }
					$open = ['node' => $t, 'text' => $m[0], 'spec' => $parsed['spec']];
					continue;
				}
				if ($parsed['kind'] !== 'end') { continue; }
				if (!$open) { $this->errors[] = ['part' => $part, 'error' => 'end_without_start', 'tag' => self::clean($m[1])]; continue; }
				$start = $open; $open = null;
				$p_start = $this->paragraphOf($start['node']); $p_end = $this->paragraphOf($t);
				// the markers leave the text
				$this->setText($start['node'], implode('', explode($start['text'], $start['node']->textContent, 2)));
				$this->setText($t, implode('', explode($m[0], $t->textContent, 2)));
				if (!$p_start || !$p_end) { continue; }
				$row_start = $this->ancestor($p_start, 'tr'); $row_end = $this->ancestor($p_end, 'tr');
				$nodes = null;
				if ($row_start && $row_end && ($row_start->parentNode === $row_end->parentNode)) {
					$nodes = $this->siblings($row_start, $row_end);
					if ($nodes && (sizeof($nodes) > 1)) {
						// a row that only carried a marker is not part of the document
						foreach([$row_start, $row_end] as $row) {
							if ($this->isEmpty($xp, $row) && (sizeof($nodes) > 1)) { $nodes = array_values(array_filter($nodes, fn($n) => $n !== $row)); $row->parentNode->removeChild($row); }
						}
					}
				} elseif ($p_start->parentNode === $p_end->parentNode) {
					$nodes = $this->siblings($p_start, $p_end);
					if ($nodes && (sizeof($nodes) > 1)) {
						foreach([$p_start, $p_end] as $p) {
							if ($this->isEmpty($xp, $p) && (sizeof($nodes) > 1)) { $nodes = array_values(array_filter($nodes, fn($n) => $n !== $p)); $p->parentNode->removeChild($p); }
						}
					}
				}
				if (!$nodes) { $this->errors[] = ['part' => $part, 'error' => 'markers_apart', 'tag' => 'repeat '.$start['spec']]; continue; }
				$number = sizeof($this->blocks) + 1;
				$this->blocks[$number] = $start['spec'];
				foreach($nodes as $node) { $node->setAttribute(self::BLOCK_ATTR, (string)$number); }
			}
		}
		if ($open) { $this->errors[] = ['part' => $part, 'error' => 'start_without_end', 'tag' => 'repeat '.$open['spec']]; }
	}
	# -------------------------------------------------------
	/** Brings a part to its working form: every tag is text held by one run, repeated parts are marked */
	private function prepare(string $xml, string $part) : ?DOMDocument {
		if (!($dom = $this->load($xml))) { $this->errors[] = ['part' => $part, 'error' => 'unreadable', 'tag' => '']; return null; }
		$this->blocks = [];
		$this->unwrapControls($dom);
		$this->gatherTags($dom);
		$this->markRepeats($dom, $part);
		return $dom;
	}
	# -------------------------------------------------------
	/**
	 * Tags of the template, in reading order:
	 * [['part' => file, 'kind' => field|image|repeat, 'spec' => ..., 'repeat' => spec of the repeated part it stands in, or null]]
	 */
	public function scan() : array {
		$zip = new ZipArchive();
		if ($zip->open($this->source) !== true) { $this->errors[] = ['part' => '', 'error' => 'not_a_docx', 'tag' => '']; return []; }
		$tags = [];
		foreach($this->parts($zip) as $part) {
			if (!($dom = $this->prepare((string)$zip->getFromName($part), $part))) { continue; }
			$xp = $this->xpath($dom);
			$seen = [];
			foreach($xp->query('//w:t[contains(., "{{")]') as $t) {
				if (!preg_match_all(self::TAG, $t->textContent, $matches, PREG_SET_ORDER)) { continue; }
				$block = null;
				for($n = $t->parentNode; $n instanceof DOMElement; $n = $n->parentNode) {
					if ($n->hasAttribute(self::BLOCK_ATTR)) { $block = (int)$n->getAttribute(self::BLOCK_ATTR); break; }
				}
				if ($block && !isset($seen[$block])) {
					$seen[$block] = true;
					$tags[] = ['part' => $part, 'kind' => 'repeat', 'spec' => $this->blocks[$block], 'repeat' => null];
				}
				foreach($matches as $m) {
					$parsed = self::parse($m[1]);
					if (in_array($parsed['kind'], ['repeat', 'end'], true)) { continue; }
					$tags[] = ['part' => $part, 'kind' => $parsed['kind'], 'spec' => $parsed['spec'], 'repeat' => $block ? $this->blocks[$block] : null];
				}
			}
			foreach($this->blocks as $number => $spec) {
				if (!isset($seen[$number])) { $tags[] = ['part' => $part, 'kind' => 'repeat', 'spec' => $spec, 'repeat' => null]; }
			}
		}
		$zip->close();
		return $tags;
	}
	# -------------------------------------------------------
	/**
	 * Options of a repeated part that shape each copy once it is filled:
	 *   indent=0.6cm   every paragraph of the copy is pushed to the right by that length for each level under
	 *                  the first one (rows that carry a level: the descendants of a record)
	 *   compact=1      a paragraph of the copy left without any text or picture is taken out (a field the
	 *                  record does not have leaves no blank line)
	 */
	private function shape(DOMXPath $xp, DOMElement $clone, array $context, array $options) : void {
		$paragraphs = (($clone->namespaceURI === self::W) && ($clone->localName === 'p')) ? [$clone] : iterator_to_array($xp->query('.//w:p', $clone));
		if (!empty($options['compact'])) {
			foreach($paragraphs as $i => $paragraph) {
				// only a paragraph standing on its own goes: one inside a table cell keeps the cell valid
				$alone = !(($paragraph->parentNode instanceof DOMElement) && ($paragraph->parentNode->localName === 'tc'));
				if ($alone && (trim($paragraph->textContent, " \t\n\r\u{00A0}") === '') && !$xp->query('.//w:drawing|.//w:pict', $paragraph)->length && $paragraph->parentNode) {
					$paragraph->parentNode->removeChild($paragraph); unset($paragraphs[$i]);
				}
			}
		}
		$level = (int)($context['level'] ?? 0);
		if (($level > 1) && preg_match('/^([0-9]+(?:[.,][0-9]+)?)\s*(cm|mm|pt)?$/i', trim((string)($options['indent'] ?? '')), $m)) {
			// lengths of a Word document are counted in twentieths of a point
			$step = (float)str_replace(',', '.', $m[1]) * ['cm' => 566.93, 'mm' => 56.693, 'pt' => 20][strtolower($m[2] ?? '') ?: 'cm'];
			$shift = (int)round($step * ($level - 1));
			foreach($paragraphs as $paragraph) {
				if (!$paragraph->parentNode) { continue; }
				$properties = $xp->query('./w:pPr', $paragraph)->item(0);
				if (!$properties) { $properties = $paragraph->insertBefore($paragraph->ownerDocument->createElementNS(self::W, 'w:pPr'), $paragraph->firstChild); }
				$indent = $xp->query('./w:ind', $properties)->item(0);
				if (!$indent) {
					// the properties of a paragraph come in a fixed order: the indent goes before those that follow it
					$after = $xp->query('./w:contextualSpacing|./w:mirrorIndents|./w:suppressOverlap|./w:jc|./w:textDirection|./w:textAlignment|./w:textboxTightWrap|./w:outlineLvl|./w:divId|./w:cnfStyle|./w:rPr|./w:sectPr|./w:pPrChange', $properties)->item(0);
					$indent = $properties->insertBefore($paragraph->ownerDocument->createElementNS(self::W, 'w:ind'), $after);
				}
				$indent->setAttributeNS(self::W, 'w:left', (string)((int)$indent->getAttributeNS(self::W, 'left') + $shift));
			}
		}
	}
	# -------------------------------------------------------
	/** Fills the template and writes the result. Returns false when the template cannot be read. */
	public function merge(DocxMergerResolver $resolver, string $output_path, ?callable $closing_note=null) : bool {
		if (!@copy($this->source, $output_path)) { $this->errors[] = ['part' => '', 'error' => 'not_writable', 'tag' => '']; return false; }
		$zip = new ZipArchive();
		if ($zip->open($output_path) !== true) { $this->errors[] = ['part' => '', 'error' => 'not_a_docx', 'tag' => '']; return false; }
		$this->media = []; $this->relationships = [];
		$filled = [];
		foreach($this->parts($zip) as $part) {
			if (!($dom = $this->prepare((string)$zip->getFromName($part), $part))) { continue; }
			$xp = $this->xpath($dom);
			foreach($this->blocks as $number => $spec) {
				$nodes = iterator_to_array($xp->query('//*[@'.self::BLOCK_ATTR.'="'.$number.'"]'));
				if (!sizeof($nodes)) { continue; }
				$position = 0;
				$options = self::options($spec)['options'];
				$rows = $resolver->rows($spec);
				if (sizeof($rows)) { $this->dropUnreadableColumns($xp, $nodes, $resolver, $rows[0]); }
				foreach($rows as $context) {
					$context['position'] = ++$position;
					foreach($nodes as $node) {
						$clone = $node->cloneNode(true);
						$clone->removeAttribute(self::BLOCK_ATTR);
						$nodes[0]->parentNode->insertBefore($clone, $nodes[0]);
						$this->fill($dom, $xp, $clone, $resolver, $context, $part);
						$this->shape($xp, $clone, $context, $options);
					}
				}
				foreach($nodes as $node) { $node->parentNode->removeChild($node); }
			}
			$this->dropUnreadableLabels($xp, $resolver);
			$this->fill($dom, $xp, $dom->documentElement, $resolver, null, $part);
			$filled[$part] = $dom;
		}
		// the note is asked for once every part is filled: it may depend on what was met while filling
		if ($closing_note && isset($filled['word/document.xml']) && strlen($note = trim((string)$closing_note()))) {
			$this->appendNote($filled['word/document.xml'], $note);
		}
		foreach($filled as $part => $dom) { $zip->addFromString($part, $dom->saveXML()); }
		$this->writeMedia($zip);
		$zip->close();
		return true;
	}
	# -------------------------------------------------------
	/**
	 * A table column whose repeated cell only holds fields the user may not read leaves the table, heading
	 * included: an empty column would still tell that the value exists. Its width goes to the widest
	 * column left. Only for resolvers that can tell (method readable()), and tables without vertical merges.
	 */
	private function dropUnreadableColumns(DOMXPath $xp, array $nodes, DocxMergerResolver $resolver, array $context) : void {
		if (!method_exists($resolver, 'readable')) { return; }
		$rows = array_values(array_filter($nodes, fn($n) => ($n instanceof DOMElement) && ($n->localName === 'tr')));
		if (!sizeof($rows) || !($table = $rows[0]->parentNode) || ($table->localName !== 'tbl')) { return; }
		if ($xp->query('w:tr/w:tc/w:tcPr/w:vMerge', $table)->length) { return; }
		$span = fn(DOMElement $cell) => max(1, (int)(($g = $xp->query('w:tcPr/w:gridSpan', $cell)->item(0)) ? $g->getAttributeNS(self::W, 'val') : 1));
		$drop = [];
		foreach($rows as $row) {
			$column = 0;
			foreach($xp->query('w:tc', $row) as $cell) {
				$width = $span($cell);
				preg_match_all(self::TAG, $cell->textContent, $matches);
				$fields = array_filter(array_map(fn($tag) => self::parse($tag), $matches[1]), fn($parsed) => in_array($parsed['kind'], ['field', 'image'], true));
				if (($width === 1) && sizeof($fields) && !sizeof(array_filter($fields, fn($parsed) => $resolver->readable($parsed['spec'], $context)))) { $drop[$column] = true; }
				$column += $width;
			}
		}
		if (!sizeof($drop)) { return; }
		$grid = iterator_to_array($xp->query('w:tblGrid/w:gridCol', $table));
		if (sizeof($drop) >= sizeof($grid)) { return; }		// nothing would be left of the table
		$freed = 0; $widest = null;
		foreach($grid as $i => $col) {
			$w = (int)$col->getAttributeNS(self::W, 'w');
			if (isset($drop[$i])) { $freed += $w; continue; }
			if (is_null($widest) || ($w > (int)$grid[$widest]->getAttributeNS(self::W, 'w'))) { $widest = $i; }
		}
		foreach($xp->query('w:tr', $table) as $row) {
			$column = 0;
			foreach(iterator_to_array($xp->query('w:tc', $row)) as $cell) {
				$width = $span($cell);
				$tcw = $xp->query('w:tcPr/w:tcW', $cell)->item(0);
				$fixed = $tcw && ($tcw->getAttributeNS(self::W, 'type') === 'dxa');
				$gone = 0; $lost = 0;
				for($i = $column; $i < $column + $width; $i++) { if (isset($drop[$i])) { $gone++; $lost += (int)$grid[$i]->getAttributeNS(self::W, 'w'); } }
				$gain = (($widest >= $column) && ($widest < $column + $width)) ? $freed : 0;
				if ($gone === $width) { $row->removeChild($cell); }
				else {
					if ($gone) { $xp->query('w:tcPr/w:gridSpan', $cell)->item(0)->setAttributeNS(self::W, 'w:val', (string)($width - $gone)); }
					if ($fixed && ($gain - $lost)) { $tcw->setAttributeNS(self::W, 'w:w', (string)max(1, (int)$tcw->getAttributeNS(self::W, 'w') + $gain - $lost)); }
				}
				$column += $width;
			}
		}
		$grid[$widest]->setAttributeNS(self::W, 'w:w', (string)((int)$grid[$widest]->getAttributeNS(self::W, 'w') + $freed));
		foreach(array_keys($drop) as $i) { $grid[$i]->parentNode->removeChild($grid[$i]); }
	}
	# -------------------------------------------------------
	/**
	 * Outside repeated parts, a table often pairs a label cell with a value cell. When the value cell only
	 * holds fields the user may not read, the label on its left is emptied too: a label in front of an
	 * empty cell would still tell that the value exists. Called once the repeated parts are filled, so the
	 * tags left are those of the main record.
	 */
	private function dropUnreadableLabels(DOMXPath $xp, DocxMergerResolver $resolver) : void {
		if (!method_exists($resolver, 'readable')) { return; }
		foreach(iterator_to_array($xp->query('//w:tc[.//w:t[contains(., "{{")]]')) as $cell) {
			if ($xp->query('.//w:tbl', $cell)->length) { continue; }		// a cell holding a table of its own
			preg_match_all(self::TAG, $cell->textContent, $matches);
			$fields = array_filter(array_map(fn($tag) => self::parse($tag), $matches[1]), fn($parsed) => in_array($parsed['kind'], ['field', 'image'], true));
			if (!sizeof($fields) || sizeof(array_filter($fields, fn($parsed) => $resolver->readable($parsed['spec'], null)))) { continue; }
			$label = $cell->previousSibling;
			while($label && !(($label instanceof DOMElement) && ($label->localName === 'tc'))) { $label = $label->previousSibling; }
			if (!$label || (strpos($label->textContent, '{{') !== false)) { continue; }
			foreach(iterator_to_array($xp->query('.//w:t', $label)) as $t) { $this->setText($t, ''); }
		}
	}
	# -------------------------------------------------------
	/** Adds a small paragraph at the very end of the document body */
	private function appendNote(DOMDocument $dom, string $note) : void {
		$xp = $this->xpath($dom);
		if (!($body = $xp->query('/w:document/w:body')->item(0))) { return; }
		$p = $dom->createElementNS(self::W, 'w:p');
		$ppr = $p->appendChild($dom->createElementNS(self::W, 'w:pPr'));
		$spacing = $ppr->appendChild($dom->createElementNS(self::W, 'w:spacing'));
		$spacing->setAttributeNS(self::W, 'w:before', '360');
		$run = $p->appendChild($dom->createElementNS(self::W, 'w:r'));
		$rpr = $run->appendChild($dom->createElementNS(self::W, 'w:rPr'));
		$rpr->appendChild($dom->createElementNS(self::W, 'w:i'));
		$color = $rpr->appendChild($dom->createElementNS(self::W, 'w:color'));
		$color->setAttributeNS(self::W, 'w:val', '666666');
		$size = $rpr->appendChild($dom->createElementNS(self::W, 'w:sz'));
		$size->setAttributeNS(self::W, 'w:val', '16');
		$t = $run->appendChild($dom->createElementNS(self::W, 'w:t'));
		$t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
		$t->appendChild($dom->createTextNode($note));
		// the section properties must stay the last child of the body
		$section = $xp->query('w:sectPr', $body)->item(0);
		if ($section) { $body->insertBefore($p, $section); } else { $body->appendChild($p); }
	}
	# -------------------------------------------------------
	/** Replaces the tags found under a node by their values */
	private function fill(DOMDocument $dom, DOMXPath $xp, DOMElement $root, DocxMergerResolver $resolver, ?array $context, string $part) : void {
		foreach(iterator_to_array($xp->query('.//w:t[contains(., "{{")]', $root)) as $t) {
			$pieces = preg_split(self::TAG, $t->textContent, -1, PREG_SPLIT_DELIM_CAPTURE);
			if (sizeof($pieces) < 2) { continue; }
			$run = $t->parentNode;
			foreach($pieces as $i => $piece) {
				if ($i % 2 === 0) { $this->appendText($dom, $run, $t, $piece); continue; }
				$parsed = self::parse($piece);
				if ($parsed['kind'] === 'image') {
					if (($image = $resolver->image($parsed['spec'], $context)) && ($drawing = $this->drawing($dom, $image, $parsed['spec'], $part))) { $run->insertBefore($drawing, $t); }
					continue;
				}
				if ($parsed['kind'] !== 'field') { continue; }	// a marker left alone by an error reported elsewhere
				$this->appendText($dom, $run, $t, $resolver->value($parsed['spec'], $context));
			}
			$run->removeChild($t);
		}
	}
	# -------------------------------------------------------
	/** Adds a text before a node of a run; line breaks of the text become line breaks of Word */
	private function appendText(DOMDocument $dom, DOMNode $run, DOMNode $before, string $text) : void {
		if ($text === '') { return; }
		// characters XML 1.0 refuses would make Word reject the whole file
		$text = preg_replace('/[^\x{9}\x{A}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', str_replace(["\r\n", "\r"], "\n", $text));
		foreach(explode("\n", $text) as $i => $line) {
			if ($i > 0) { $run->insertBefore($dom->createElementNS(self::W, 'w:br'), $before); }
			if ($line === '') { continue; }
			$t = $dom->createElementNS(self::W, 'w:t');
			$t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
			$t->appendChild($dom->createTextNode($line));
			$run->insertBefore($t, $before);
		}
	}
	# -------------------------------------------------------
	/** Length given as "4cm", "40mm", "1.5in" or a number of pixels, in EMU; null when unreadable */
	private function emu(?string $length) : ?int {
		if (!preg_match('/^([0-9]+(?:[.,][0-9]+)?)\s*(cm|mm|in|px)?$/i', trim((string)$length), $m)) { return null; }
		$value = (float)str_replace(',', '.', $m[1]);
		switch(strtolower($m[2] ?? 'px')) {
			case 'cm': return (int)round($value * 360000);
			case 'mm': return (int)round($value * 36000);
			case 'in': return (int)round($value * 914400);
			default: return (int)round($value * 9525);
		}
	}
	# -------------------------------------------------------
	private function drawing(DOMDocument $dom, array $image, string $spec, string $part) : ?DOMNode {
		$path = (string)($image['path'] ?? '');
		if (!is_readable($path) || !($size = @getimagesize($path))) { return null; }
		$extensions = [IMAGETYPE_JPEG => 'jpeg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'];
		if (!isset($extensions[$size[2]])) { return null; }
		$options = self::options($spec)['options'];
		$ratio = $size[1] / max(1, $size[0]);
		$cx = $this->emu($options['width'] ?? ($options['largeur'] ?? null)); $cy = $this->emu($options['height'] ?? ($options['hauteur'] ?? null));
		if ($cx && !$cy) { $cy = (int)round($cx * $ratio); }
		elseif ($cy && !$cx) { $cx = (int)round($cy / $ratio); }
		elseif (!$cx && !$cy) { $cx = min(5400000, $size[0] * 9525); $cy = (int)round($cx * $ratio); }	// 15 cm at most
		$n = ++$this->image_count;
		$name = 'ca_image_'.$n.'.'.$extensions[$size[2]];
		$rel_id = 'rIdCaImage'.$n;
		$this->media[$name] = $path;
		$this->relationships[$part][] = [$rel_id, 'media/'.$name];
		$xml = '<w:drawing xmlns:w="'.self::W.'" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture" xmlns:r="'.self::R.'">'
			.'<wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="'.$cx.'" cy="'.$cy.'"/><wp:docPr id="'.(9000 + $n).'" name="'.$name.'"/>'
			.'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic>'
			.'<pic:nvPicPr><pic:cNvPr id="'.(9000 + $n).'" name="'.$name.'"/><pic:cNvPicPr/></pic:nvPicPr>'
			.'<pic:blipFill><a:blip r:embed="'.$rel_id.'"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
			.'<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
			.'</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing>';
		$fragment = new DOMDocument();
		if (!@$fragment->loadXML($xml)) { return null; }
		return $dom->importNode($fragment->documentElement, true);
	}
	# -------------------------------------------------------
	/** Adds the pictures to the package, with their relationships and content types */
	private function writeMedia(ZipArchive $zip) : void {
		if (!sizeof($this->media)) { return; }
		foreach($this->media as $name => $path) { $zip->addFile($path, 'word/media/'.$name); }
		foreach($this->relationships as $part => $list) {
			$rels_name = 'word/_rels/'.basename($part).'.rels';
			$rels = $this->load((string)$zip->getFromName($rels_name) ?: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="'.self::REL.'"/>');
			if (!$rels) { continue; }
			foreach($list as [$id, $target]) {
				$rel = $rels->createElementNS(self::REL, 'Relationship');
				$rel->setAttribute('Id', $id);
				$rel->setAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/image');
				$rel->setAttribute('Target', $target);
				$rels->documentElement->appendChild($rel);
			}
			$zip->addFromString($rels_name, $rels->saveXML());
		}
		if ($types = $this->load((string)$zip->getFromName('[Content_Types].xml'))) {
			$have = [];
			foreach($types->documentElement->childNodes as $node) {
				if (($node instanceof DOMElement) && ($node->localName === 'Default')) { $have[strtolower($node->getAttribute('Extension'))] = true; }
			}
			foreach(['jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif'] as $extension => $mime) {
				if (isset($have[$extension])) { continue; }
				$default = $types->createElementNS($types->documentElement->namespaceURI, 'Default');
				$default->setAttribute('Extension', $extension);
				$default->setAttribute('ContentType', $mime);
				$types->documentElement->insertBefore($default, $types->documentElement->firstChild);
			}
			$zip->addFromString('[Content_Types].xml', $types->saveXML());
		}
	}
	# -------------------------------------------------------
}
