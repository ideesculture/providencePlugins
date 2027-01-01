<?php
/* ----------------------------------------------------------------------
 * mediaImportPlugin.php : 
 * ----------------------------------------------------------------------
 * CollectiveAccess
 * Open-source collections management software
 * ----------------------------------------------------------------------
 *
 * Software by Whirl-i-Gig (http://www.whirl-i-gig.com)
 * Copyright 2010 Whirl-i-Gig
 *
 * For more information visit http://www.CollectiveAccess.org
 *
 * This program is free software; you may redistribute it and/or modify it under
 * the terms of the provided license as published by Whirl-i-Gig
 *
 * CollectiveAccess is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTIES whatsoever, including any implied warranty of 
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  
 *
 * This source code is free and modifiable under the terms of 
 * GNU General Public License. (http://www.gnu.org/copyleft/gpl.html). See
 * the "license.txt" file for details, or visit the CollectiveAccess web site at
 * http://www.CollectiveAccess.org
 *
 * ----------------------------------------------------------------------
 */
 
	class SimpleZ3950Plugin extends BaseApplicationPlugin {
		# -------------------------------------------------------
		protected $description = 'Simple Z3950 import plugin for Collectiveaccess';
		# -------------------------------------------------------
		private $opo_config;
		private $ops_plugin_path;
		# -------------------------------------------------------
		public function __construct($ps_plugin_path) {
			$this->ops_plugin_path = $ps_plugin_path;
			$this->description = _t('Simple Z3950 import');
			parent::__construct();
			// conf/SimpleZ3950.conf, with conf/local/SimpleZ3950.conf read over it key by key
			require_once($ps_plugin_path.'/lib/SimpleZ3950Settings.php');
			$this->opo_config = SimpleZ3950Settings::load($ps_plugin_path);
		}
		# -------------------------------------------------------
		/**
		 * Override checkStatus() to return true - the statisticsViewerPlugin always initializes ok... (part to complete)
		 */
		public function checkStatus() {
			return array(
				'description' => $this->getDescription(),
				'errors' => array(),
				'warnings' => array(),
				'available' => ((bool)$this->opo_config->get('enabled'))
			);
		}
		# -------------------------------------------------------
		/**
		 * Insert activity menu
		 */	 
		public function hookRenderMenuBar($pa_menu_bar) {
			if ($o_req = $this->getRequest()) {
				// The menu entry is only shown when the plugin is enabled and the user may use it (see SimpleZ3950Settings::allowed())
				if (!$this->opo_config->allowed($o_req)) { return $pa_menu_bar; }
				
				if (isset($pa_menu_bar['Import'])) {
					$va_menu_items = $pa_menu_bar['Import']['navigation'];
					if (!is_array($va_menu_items)) { $va_menu_items = array(); }
				} else {
					$va_menu_items = array();
				}

				$va_menu_items["z3950"] = array(
					'displayName' => "Z39.50",
					"default" => [
						'module' => 'SimpleZ3950',
						'controller' => 'SimpleZ3950',
						'action' => 'Index'
					]
				);
				// SRU search, when the configuration declares at least one catalogue
				$va_sru = $this->opo_config->getAssoc('sru_servers');
				if (is_array($va_sru) && sizeof($va_sru)) {
					$va_menu_items["sru"] = array(
						'displayName' => "SRU",
						"default" => ['module' => 'SimpleZ3950', 'controller' => 'Sru', 'action' => 'Index']
					);
				}
				// Link to the scan-books application, only where the configuration turns it on (see SimpleZ3950Settings::scanBooksUrl())
				if ($this->opo_config->scanBooksUrl() !== '') {
					$va_menu_items["scan_books"] = array(
						'displayName' => (trim((string)$this->opo_config->get('scan_books_label')) ?: "Scanner un livre (code-barres)"),
						"default" => ['module' => 'SimpleZ3950', 'controller' => 'SimpleZ3950', 'action' => 'ScanBooks']
					);
				}
				if (isset($pa_menu_bar['Import'])) {
					$pa_menu_bar['Import']['navigation'] = $va_menu_items;
				} else {
					$pa_menu_bar['Import'] = array(
						'displayName' => _t('Import'),
						'navigation' => $va_menu_items
					);
				}
			} 
			
			return $pa_menu_bar;
		}
		# -------------------------------------------------------
		/**
		 * Add plugin user actions
		 */
		static function getRoleActionList() {
			return array(
				'can_use_simple_z3950_plugin' => array(
						'label' => _t('Can use SimpleZ3950 plugin'),
						'description' => _t('Can use SimpleZ3950 plugin')
					)
			);
		}
		
	}
?>
