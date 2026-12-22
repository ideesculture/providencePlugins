<?php
/**
 * Draws the complete diagram of a machine, top to bottom, with its exits and loops, as inline SVG:
 * no library, nothing fetched from outside. The drawing only depends on the machine file; it is
 * computed once and cached until that file changes. Where a given record stands is added in the
 * browser, on the data-state attributes of the nodes.
 */
class StateMachineDiagram {
	# -------------------------------------------------------
	const NODE_W = 190;
	const NODE_H = 40;
	const STEP = 112;
	const TRUNK_X = 430;		// centre of the trunk column
	const EXIT_X = 880;			// centre of the exits column
	const BUS_X = 760;			// vertical line the arrows to an exit gather on
	const CACHE = 'stateMachineDiagrams';
	# -------------------------------------------------------
	public static function svg(StateMachineConfig $config, StateMachineEngine $o_engine, array $machine, bool $refresh=false) : string {
		$key = $config->signature($machine).'_'.IdC::locale();
		if (!$refresh && CompositeCache::contains($key, self::CACHE) && is_string($svg = CompositeCache::fetch($key, self::CACHE))) { return $svg; }
		$svg = ($machine['layout'] === 'set') ? self::drawSet($o_engine, $machine) : self::drawTrunk($o_engine, $machine);
		CompositeCache::save($key, $svg, self::CACHE);
		return $svg;
	}
	# -------------------------------------------------------
	private static function esc(string $text) : string {
		return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
	}
	# -------------------------------------------------------
	private static function node(string $state, string $label, string $color, float $cx, float $cy, bool $exit=false) : string {
		$x = $cx - self::NODE_W / 2;
		$y = $cy - self::NODE_H / 2;
		$dash = $exit ? " stroke-dasharray='5 3'" : '';
		return "<g class='sm-node".($exit ? ' sm-exit' : '')."' data-state='".self::esc($state)."'>"
			."<rect x='{$x}' y='{$y}' width='".self::NODE_W."' height='".self::NODE_H."' rx='7' fill='#".self::esc($color)."' stroke='#".self::esc($color)."'{$dash}/>"
			."<text x='{$cx}' y='".($cy + 5)."' text-anchor='middle' fill='#fff' font-size='14' font-weight='600'>".self::esc($label)."</text></g>";
	}
	# -------------------------------------------------------
	/** Text of an edge, wrapped; $anchor is start or end */
	private static function label(array $lines, float $x, float $y, string $anchor, bool $decision) : string {
		$wrapped = [];
		foreach($lines as $line) { foreach(explode("\n", wordwrap($line, 30, "\n", true)) as $part) { $wrapped[] = $part; } }
		$y -= (sizeof($wrapped) - 1) * 7;
		$out = "<text class='sm-label".($decision ? ' sm-decision' : '')."' x='{$x}' y='{$y}' text-anchor='{$anchor}' font-size='12' fill='".($decision ? '#1b4f72' : '#555')."'".($decision ? " font-weight='600'" : '').">";
		foreach($wrapped as $i => $part) { $out .= "<tspan x='{$x}' dy='".($i ? 14 : 0)."'>".self::esc($part)."</tspan>"; }
		return $out."</text>";
	}
	# -------------------------------------------------------
	/** Lines describing a transition: the button of a decision, or the conditions of an automatic one */
	private static function describe(array $transition) : array {
		if (!empty($transition['button'])) { return ['☛ '.(string)$transition['button']]; }
		$lines = array_map(fn($c, $k) => (string)($c['label'] ?? $k), $transition['when'], array_keys($transition['when']));
		return sizeof($lines) ? array_values($lines) : ['→'];
	}
	# -------------------------------------------------------
	private static function open(float $width, float $height) : string {
		return "<svg xmlns='http://www.w3.org/2000/svg' class='sm-diagram' viewBox='0 0 {$width} {$height}' width='{$width}' height='{$height}' font-family='Helvetica, Arial, sans-serif'>"
			."<defs><marker id='smArrow' viewBox='0 0 10 10' refX='9' refY='5' markerWidth='7' markerHeight='7' orient='auto-start-reverse'><path d='M0,0 L10,5 L0,10 z' fill='#777'/></marker></defs>";
	}
	# -------------------------------------------------------
	private static function drawTrunk(StateMachineEngine $o_engine, array $machine) : string {
		$trunk = StateMachineConfig::trunk($machine);
		$index = array_flip($trunk);
		$half_w = self::NODE_W / 2;
		$half_h = self::NODE_H / 2;
		$y_of = fn(string $state) => 40 + $index[$state] * self::STEP;

		// exits sit beside the first step that leads to them
		$exit_y = [];
		$taken = [];
		foreach($machine['states'] as $state => $info) {
			if (empty($info['exit'])) { continue; }
			$from = [];
			foreach($machine['transitions'] as $t) { if ((string)$t['to'] === (string)$state) { foreach($t['from'] as $f) { if (isset($index[$f])) { $from[] = $index[$f]; } } } }
			$y = 40 + (sizeof($from) ? min($from) : 0) * self::STEP;
			while(isset($taken[(string)$y])) { $y += self::NODE_H + 16; }
			$taken[(string)$y] = true;
			$exit_y[(string)$state] = $y;
		}

		$edges = '';
		$nodes = '';
		$side = 0;		// number of arcs already drawn on the left
		foreach($machine['transitions'] as $transition) {
			$to = (string)$transition['to'];
			$decision = !empty($transition['button']);
			$lines = self::describe($transition);
			if (isset($exit_y[$to])) {
				// to an exit: each origin joins a vertical line, which leads to the exit
				$ty = $exit_y[$to];
				$labelled = false;
				foreach($transition['from'] as $from) {
					if (!isset($index[$from])) { continue; }
					$fy = $y_of($from);
					$x1 = self::TRUNK_X + $half_w;
					$offset = ($fy === $ty) ? 0 : 10;		// leave the node below the row of an exit sitting beside it
					$edges .= "<path class='sm-edge' d='M{$x1},".($fy + $offset)." L".self::BUS_X.",".($fy + $offset)." L".self::BUS_X.",{$ty} L".(self::EXIT_X - $half_w).",{$ty}' fill='none' stroke='#999' stroke-width='1.3' marker-end='url(#smArrow)'/>";
					if (!$labelled) {
						$edges .= self::label($lines, self::EXIT_X, $ty + $half_h + 18, 'middle', $decision);
						$labelled = true;
					}
				}
				continue;
			}
			if (!isset($index[$to])) { continue; }
			foreach($transition['from'] as $from) {
				if (!isset($index[$from])) { continue; }
				$fy = $y_of($from);
				$ty = $y_of($to);
				if ($index[$to] === $index[$from] + 1) {
					// next step of the trunk
					$edges .= "<path class='sm-edge' d='M".self::TRUNK_X.",".($fy + $half_h)." L".self::TRUNK_X.",".($ty - $half_h)."' fill='none' stroke='#777' stroke-width='1.6' marker-end='url(#smArrow)'/>";
					$edges .= self::label($lines, self::TRUNK_X + 14, ($fy + $ty) / 2 + 4, 'start', $decision);
				} else {
					// a loop back, or a jump ahead: an arc on the left
					$bulge = 70 + 34 * $side++;
					$x = self::TRUNK_X - $half_w;
					$edges .= "<path class='sm-edge sm-loop' d='M{$x},{$fy} C".($x - $bulge).",{$fy} ".($x - $bulge).",{$ty} {$x},{$ty}' fill='none' stroke='#b26a00' stroke-width='1.4' stroke-dasharray='6 3' marker-end='url(#smArrow)'/>";
					$edges .= self::label($lines, $x - $bulge * 0.75 - 8, ($fy + $ty) / 2 + 4, 'end', $decision);
				}
			}
		}
		foreach($trunk as $state) {
			$nodes .= self::node($state, $o_engine->stateLabel($machine, $state), (string)($machine['states'][$state]['color'] ?? '607D8B'), self::TRUNK_X, $y_of($state));
		}
		foreach($exit_y as $state => $y) {
			$nodes .= self::node($state, $o_engine->stateLabel($machine, $state), (string)($machine['states'][$state]['color'] ?? 'C62828'), self::EXIT_X, $y, true);
		}
		$bottom = 40 + max(0, sizeof($trunk) - 1) * self::STEP;
		if (sizeof($exit_y)) { $bottom = max($bottom, max($exit_y) + 40); }
		$width = sizeof($exit_y) ? self::EXIT_X + $half_w + 20 : self::TRUNK_X + $half_w + 260;
		$height = $bottom + $half_h + 46;
		$legend = "<text x='20' y='".($height - 12)."' font-size='12' fill='#666'>".self::esc(IdC::_t('☛ decision taken by a button — other steps happen by themselves once every condition is met — dashed: way back'))."</text>";
		return self::open($width, $height).$edges.$nodes.$legend."</svg>";
	}
	# -------------------------------------------------------
	/** States without order: a column of nodes and the reason why there are no arrows */
	private static function drawSet(StateMachineEngine $o_engine, array $machine) : string {
		$nodes = '';
		$i = 0;
		foreach($machine['states'] as $state => $info) {
			$nodes .= self::node((string)$state, $o_engine->stateLabel($machine, (string)$state), (string)($info['color'] ?? '607D8B'), 20 + self::NODE_W / 2, 40 + 56 * $i++);
		}
		$height = 40 + 56 * max(0, $i - 1) + 60;
		$note = ($machine['kind'] === 'derived')
			? IdC::_t('No fixed order: the state follows the most recent record of the history that is still running.')
			: IdC::_t('No fixed order between these states.');
		$text = '';
		foreach(explode("\n", wordwrap($note, 46, "\n", true)) as $n => $line) {
			$text .= "<text x='".(self::NODE_W + 50)."' y='".(44 + 16 * $n)."' font-size='12' fill='#666'>".self::esc($line)."</text>";
		}
		return self::open(self::NODE_W + 360, $height).$nodes.$text."</svg>";
	}
	# -------------------------------------------------------
}
