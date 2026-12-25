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

class statisticsViewerPlugin extends BaseApplicationPlugin
{
	# -------------------------------------------------------
	protected $description = 'Statistics plugin for CollectiveAccess';
	# -------------------------------------------------------
	private $opo_config;
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path)
	{
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Allows to visualize tables and lists with optional charts (prestored SQL requests).');
		parent::__construct();
		$this->opo_config = Configuration::load($ps_plugin_path . '/conf/statisticsViewer.conf');
	}
	# -------------------------------------------------------
	/**
	 * Override checkStatus() to return true - the statisticsViewerPlugin always initializes ok... (part to complete)
	 */
	public function checkStatus()
	{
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
	public function hookRenderMenuBar($pa_menu_bar)
	{
		if ($o_req = $this->getRequest()) {
			//if (!$o_req->user->canDoAction('can_use_media_import_plugin')) { return true; }

			if (isset($pa_menu_bar['statisticsViewer_menu'])) {
				$va_menu_items = $pa_menu_bar['statisticsViewer_menu']['navigation'];
				if (!is_array($va_menu_items)) {
					$va_menu_items = array();
				}
			} else {
				$va_menu_items = array();
			}

			if (is_array($va_universes = $this->opo_config->getAssoc('AvailableUniversesForStats'))) {
				// if the conf variable AvailableUniversesFor stats is defined
				//echo "here.";
			}

			$va_menu_items["bilan_etat_annuel"] = array(
				'displayName' => ucfirst("Nombre de contributions"),
				"default" => array(
					'module' => 'statisticsViewer',
					'controller' => 'Statistics',
					'action' => 'NbContributions'
				)
			);
			$va_menu_items["NbFichesCataloguees"] = array(
				'displayName' => ucfirst("Nombre de fiches cataloguées"),
				"default" => array(
					'module' => 'statisticsViewer',
					'controller' => 'Statistics',
					'action' => 'NbFichesCataloguees'
				)
			);

			// The entry sits in the "Tools" menu shared by the IdéesCulture plugins (key
			// idc_tools), created here when no other plugin or navigation file has.
			// Set menu = statisticsViewer_menu in the configuration to get the former
			// top-level "Statistiques" menu back.
			$menu = (string)($this->opo_config->get('menu') ?: 'idc_tools');
			if ($menu === 'statisticsViewer_menu') {
				$pa_menu_bar['statisticsViewer_menu'] = array(
					'displayName' => _t('Statistiques'),
					'navigation' => $va_menu_items
				);
			} else {
				if (!isset($pa_menu_bar[$menu])) { $pa_menu_bar[$menu] = array('displayName' => (string)($this->opo_config->get('menu_label') ?: _t('Tools')), 'navigation' => array()); }
				if (!is_array($pa_menu_bar[$menu]['navigation'] ?? null)) { $pa_menu_bar[$menu]['navigation'] = array(); }
				// The reports stay one level down, as a submenu of the single "Statistiques" entry.
				// AppNavigation only links a submenu item that carries is_enabled.
				foreach ($va_menu_items as $vs_key => $va_item) { $va_menu_items[$vs_key]['is_enabled'] = 1; }
				$pa_menu_bar[$menu]['navigation']['statisticsViewer'] = array(
					'displayName' => _t('Statistiques'),
					'default' => $va_menu_items['NbFichesCataloguees']['default'],
					'submenu' => array('type' => 'static', 'navigation' => $va_menu_items)
				);
			}
		}

		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	/**
	 * Left column of the screens of the plugin
	 */
	public function hookRenderWidgets($pa_widgets_config)
	{
		$pa_widgets_config['statisticsViewerInfo'] = array(
			'domain' => array('module' => 'statisticsViewer', 'controller' => 'Statistics'),
			'handler' => array('module' => 'statisticsViewer', 'controller' => 'Statistics', 'action' => 'Info', 'isplugin' => true),
			'requires' => array(),
			'parameters' => array()
		);
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
	/**
	 * Add plugin user actions
	 */
	static function getRoleActionList()
	{
		return array(
			'can_use_statistics_viewer_plugin' => array(
				'label' => _t('Can use statistics viewer functions'),
				'description' => _t('User can use all statistics viewer plugin functionality.')
			)
		);
	}
}
