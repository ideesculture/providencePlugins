<?php
/**
 * Processes screen: every machine with its diagram and the number of records at each step.
 */
$machines = $this->getVar('machines');
$o_engine = $this->getVar('engine');
$can_run = (bool)$this->getVar('can_run');
$last_run = $this->getVar('last_run');
$button = function(string $action, string $label) {
	return caFormTag($this->request, $action, 'stateMachine'.$action, 'stateMachine/Machine', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true])
		."<button type='submit' class='smAdminButton'>".htmlspecialchars($label, ENT_QUOTES)."</button></form>";
};
?>
<style>
	.smAdmin { padding: 10px 20px 40px 20px; }
	.smAdmin h1 { font-size: 20px; margin: 0 0 6px 0; }
	.smAdmin h2 { font-size: 16px; margin: 34px 0 4px 0; padding-top: 14px; border-top: 1px solid #ddd; }
	.smAdmin .smMeta { color: #666; font-size: 12px; margin-bottom: 10px; }
	.smAdmin .smBar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: 10px 0 4px 0; }
	.smAdmin .smBar form { margin: 0; }
	.smAdminButton { border: 0; border-radius: 3px; background: #1b6f7a; color: #fff; padding: 7px 12px; font-size: 12px; cursor: pointer; }
	.smAdmin .smCounts { display: flex; flex-wrap: wrap; gap: 6px; margin: 8px 0 12px 0; }
	.smAdmin .smCount { border-radius: 12px; padding: 3px 10px; color: #fff; font-size: 12px; }
	.smAdmin .smCount b { margin-left: 5px; }
	.smAdmin .smDiagram { overflow-x: auto; background: #fafafa; border: 1px solid #e3e3e3; border-radius: 4px; padding: 10px; }
	.smAdmin .smDiagram svg { max-width: 100%; height: auto; }
	.smAdmin .smWarning { background: #fff3cd; border: 1px solid #e0c36a; padding: 8px 12px; border-radius: 3px; margin: 10px 0; }
	.smAdmin .smTabs { display: flex; flex-wrap: wrap; gap: 4px; margin: 18px 0 0 0; border-bottom: 2px solid #1b6f7a; }
	.smAdmin .smTab { border: 1px solid #ddd; border-bottom: 0; border-radius: 4px 4px 0 0; background: #f4f4f4; color: #333; padding: 7px 12px; font-size: 13px; cursor: pointer; }
	.smAdmin .smTab[aria-selected='true'] { background: #1b6f7a; border-color: #1b6f7a; color: #fff; }
	.smAdmin .smTab:focus-visible { outline: 2px solid #000; outline-offset: 2px; }
	.smAdmin .smTabCount { display: inline-block; min-width: 16px; margin-left: 4px; padding: 0 5px; border-radius: 9px; background: rgba(0,0,0,.12); font-size: 11px; text-align: center; }
	.smAdmin .smTab[aria-selected='true'] .smTabCount { background: rgba(255,255,255,.25); }
	.smAdmin.smTabbed .smPanel[hidden] { display: none; }
	.smAdmin.smTabbed .smPanel h2 { border-top: 0; margin-top: 12px; padding-top: 0; }
</style>
<div class="smAdmin">
	<h1><?= IdC::_t('Processes and statuses'); ?></h1>
	<div class="smMeta">
		<?= IdC::_t('Statuses are recalculated by the periodic task, a few minutes after a record is saved.'); ?>
		<?= $last_run ? IdC::_t('Last run: %1.', caGetLocalizedDate($last_run, ['dateFormat' => 'delimited'])) : IdC::_t('The periodic task has not run yet.'); ?>
		<?= IdC::_t('%1 record(s) waiting.', (int)$this->getVar('queue_length')); ?>
	</div>
<?php
	if (!$this->getVar('installed')) {
		print "<div class='smWarning'>".IdC::_t('The tables of the plugin are missing: nothing is recalculated until they are created.')."</div>";
	}
	if ($can_run) {
		print "<div class='smBar'>";
		if (!$this->getVar('installed')) { print $button('Install', IdC::_t('Create the tables')); }
		print $button('Run', IdC::_t('Recalculate now'));
		print $button('Redraw', IdC::_t('Draw the diagrams again'));
		print "</div>";
	}
	// One tab per process; without JavaScript every panel stays visible, one under the other
	$tab_id = fn($code) => 'smTab_'.preg_replace('/[^A-Za-z0-9_]/', '_', (string)$code);
	print "<div class='smTabs' role='tablist' aria-label='".htmlspecialchars(IdC::_t('Processes and statuses'), ENT_QUOTES)."'>";
	foreach($machines as $code => $info) {
		$id = $tab_id($code);
		print "<button type='button' class='smTab' role='tab' id='{$id}' aria-controls='{$id}_panel' aria-selected='false' tabindex='-1'>"
			.htmlspecialchars($info['machine']['label'], ENT_QUOTES)." <span class='smTabCount'>".(int)array_sum($info['counts'])."</span></button>";
	}
	print "</div>";
	foreach($machines as $code => $info) {
		$machine = $info['machine'];
		$id = $tab_id($code);
		print "<div class='smPanel' role='tabpanel' id='{$id}_panel' aria-labelledby='{$id}'>";
		print "<h2>".htmlspecialchars($machine['label'], ENT_QUOTES)."</h2>";
		print "<div class='smMeta'>".htmlspecialchars($machine['table'].(sizeof($machine['types']) ? ' : '.join(', ', $machine['types']) : ''), ENT_QUOTES)." — ".htmlspecialchars(basename($machine['file']), ENT_QUOTES)."</div>";
		print "<div class='smCounts'>";
		foreach($info['counts'] as $state => $count) {
			print "<span class='smCount' style='background:#".htmlspecialchars((string)($machine['states'][$state]['color'] ?? '607D8B'), ENT_QUOTES)."'>".htmlspecialchars($o_engine->stateLabel($machine, (string)$state), ENT_QUOTES)."<b>{$count}</b></span>";
		}
		print "</div>";
		print strlen($info['svg']) ? "<div class='smDiagram'>".$info['svg']."</div>" : "<div class='smMeta'>".IdC::_t('Status typed by hand: only its history is kept.')."</div>";
		print "</div>";
	}
?>
</div>
<script type="text/javascript">
	// Tabs of the processes screen: click or arrow keys; the tab shown is kept in the address (#code)
	(function() {
		var root = document.querySelector('.smAdmin'); if (!root) { return; }
		var tabs = Array.prototype.slice.call(root.querySelectorAll('.smTab')); if (!tabs.length) { return; }
		root.classList.add('smTabbed');
		function show(tab, focus) {
			tabs.forEach(function(t) {
				var on = (t === tab);
				t.setAttribute('aria-selected', on ? 'true' : 'false');
				t.tabIndex = on ? 0 : -1;
				document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
			});
			if (focus) { tab.focus(); }
			if (window.history && history.replaceState) { history.replaceState(null, '', '#' + tab.id); }
		}
		tabs.forEach(function(tab, i) {
			tab.addEventListener('click', function() { show(tab, false); });
			tab.addEventListener('keydown', function(e) {
				var to = null;
				if (e.key === 'ArrowRight') { to = tabs[(i + 1) % tabs.length]; }
				else if (e.key === 'ArrowLeft') { to = tabs[(i + tabs.length - 1) % tabs.length]; }
				else if (e.key === 'Home') { to = tabs[0]; }
				else if (e.key === 'End') { to = tabs[tabs.length - 1]; }
				if (to) { e.preventDefault(); show(to, true); }
			});
		});
		var wanted = document.getElementById((window.location.hash || '').slice(1));
		show((wanted && tabs.indexOf(wanted) >= 0) ? wanted : tabs[0], false);
	})();
</script>
