<?php
/* ----------------------------------------------------------------------
 * app/plugins/ImportCnapPlugin.php : 
 * ----------------------------------------------------------------------
 */
 
	class ImportCnapPlugin extends BaseApplicationPlugin {
		# -------------------------------------------------------
		/**
		 *
		 */
		protected $description = null;
		
		/**
		 *
		 */
		private $opo_config;
		
		/**
		 *
		 */
		private $ops_plugin_path;
		# -------------------------------------------------------
		public function __construct($ps_plugin_path) {
			$this->ops_plugin_path = $ps_plugin_path;
			$this->description = _t('ImportCnap');
			
			parent::__construct();
			
			$this->opo_config = Configuration::load($ps_plugin_path.'/conf/ImportCnap.conf');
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
				//if (!$o_req->user->canDoAction('can_ImportMobilierNational')) { return $pa_menu_bar; }
				// Mantis 0053055 : entree affichee seulement pour les comptes portant l'action controle_action (conf du plugin)
				if (($vs_action = trim((string)$this->opo_config->get('controle_action'))) === '' || !$o_req->user->canDoAction($vs_action)) { return $pa_menu_bar; }
				if(!(bool)$this->opo_config->get('enabled')) { return $pa_menu_bar; }
				
				if (isset($pa_menu_bar['Import'])) {
					$va_menu_items = $pa_menu_bar['Import']['navigation'];
					if (!is_array($va_menu_items)) { $va_menu_items = array(); }
				} else {
					$va_menu_items = array();
				}
				
				$va_menu_items['ImportCnap_import'] = array(
					'displayName' => _t('ImportCnap'),
					"default" => array(
						'module' => 'ImportCnap', 
						'controller' => 'Import', 
						'action' => 'Index'
					)
				);	
				
				if (isset($pa_menu_bar['Import'])) {
					$pa_menu_bar['Import']['navigation'] = $va_menu_items;
				} else {
					$pa_menu_bar['Import'] = array(
						'displayName' => _t('Import'),
						'navigation' => $va_menu_items
					);
				}
				//var_dump($pa_menu_bar);die();
			} 
			
			return $pa_menu_bar;
		}
		# -------------------------------------------------------
		/**
		 * Add plugin user actions
		 */
		static function getRoleActionList() {
			return array();
		}
		# -------------------------------------------------------
	}
