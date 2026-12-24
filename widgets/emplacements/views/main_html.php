<?php
/* ----------------------------------------------------------------------
 * app/widgets/links/views/main_html.php : 
 * ----------------------------------------------------------------------
 * CollectiveAccess
 * Open-source collections management software
 * ----------------------------------------------------------------------
 *
 * Software by Whirl-i-Gig (http://www.whirl-i-gig.com)
 * Copyright 2010-2014 Whirl-i-Gig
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
 
 	$po_request			= $this->getVar('request');
?>

<link rel='stylesheet' href='/gestion/assets/fontawesome/css/font-awesome.min.css' type='text/css' media='all'/>
<script src='/gestion/assets/jquery/jquery.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/jquery-migrate-1.1.1.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/superfish.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/hoverIntent.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/jquery.json.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/jquery.cookie.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/jquery.cookiejar.pack.js' type='text/javascript'></script>
<script src='/gestion/assets/ca/ca.utils.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/jquery.jgrowl.min.js' type='text/javascript'></script>
<script src='/gestion/assets/videojs/video.js' type='text/javascript'></script>
<link rel='stylesheet' href='/gestion/assets/videojs/video-js.css' type='text/css' media='all'/>
<script src='/gestion/assets/jquery/jquery-ui/jquery-ui-1.9.2.custom.min.js' type='text/javascript'></script>
<link rel='stylesheet' href='/gestion/assets/jquery/jquery-ui/smoothness/jquery-ui-1.9.2.custom.css' type='text/css' media='all'/>
<script src='/gestion/assets/jquery/jquery-ui/jquery.ui.autocomplete.html.js' type='text/javascript'></script>
<script src='/gestion/assets/ca/ca.bookreader.js' type='text/javascript'></script>
<script src='/gestion/assets/DV/viewer.js' type='text/javascript'></script>
<script src='/gestion/assets/DV/templates.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/jquery.mousewheel.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/circular-slider/circular-slider.js' type='text/javascript'></script>
<link rel='stylesheet' href='/gestion/assets/jquery/circular-slider/circular-slider.css' type='text/css' media='all'/>
<script src='/gestion/assets/jquery/jquery-tileviewer/jquery.tileviewer.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/jquery.searchlight.js' type='text/javascript'></script>
<script src='/gestion/assets/mediaelement/mediaelement-and-player.min.js' type='text/javascript'></script>
<link rel='stylesheet' href='/gestion/assets/mediaelement/mediaelementplayer.min.css' type='text/css' media='all'/>
<script src='/gestion/assets/ck/ckeditor.js' type='text/javascript'></script>
<script src='/gestion/assets/misc/hammer.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/jquery.jcarousel.js' type='text/javascript'></script>
<script src='/gestion/assets/pdf/pdfobject.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/jquery.hotkeys.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/jquery.blockUI.js' type='text/javascript'></script>
<script src='/gestion/assets/ca/ca.displaytemplateparser.js' type='text/javascript'></script>
<script src='/gestion/assets/misc/quantities.js' type='text/javascript'></script>
<script src='/gestion/assets/timelinejs/js/timeline.js' type='text/javascript'></script>
<link rel='stylesheet' href='/gestion/assets/timelinejs/css/timeline.css' type='text/css' media='all'/>
<script src='/gestion/assets/timelinejs/js/storyjs-embed.js' type='text/javascript'></script>
<script src='/gestion/assets/ca/ca.genericpanel.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/jquery.tools.js' type='text/javascript'></script>
<script src='/gestion/assets/ca/ca.imagescroller.js' type='text/javascript'></script>
<script src='/gestion/assets/jquery/jquery.scrollto.min.js' type='text/javascript'></script>
<script src='/gestion/assets/ca/ca.hierbrowser.js' type='text/javascript'></script>
<script src='/gestion/assets/ca/ca.browsepanel.js' type='text/javascript'></script>

<div class="dashboardWidgetContentContainer">
	<a style="text-align:right;display:block;padding-right:20px;cursor:pointer !important;" onClick='jQuery("#mainContentFull").prepend(jQuery("#hierarchyBrowser").clone());jQuery(".dashboard").hide();jQuery("#hierarchyBrowser").css("height","800px");jQuery("#dashboardControls").hide();' ><i class="fa fa-expand pullright"></i> Agrandir</a>
	<div id="hierarchyBrowser" class='hierarchyBrowser'>
					<!-- Content for hierarchy browser is dynamically inserted here by ca.hierbrowser -->
	</div><!-- end hierarchyBrowser -->
</div><!-- end browse -->
			<script type="text/javascript">
				var oHierBrowser;
				var stateCookieJar = jQuery.cookieJar('caCookieJar');
				
				jQuery(document).ready(function() {
					
					jQuery('#browseTypeMenu .sf-hier-menu .sf-menu a').click(function() { 
						jQuery(document).attr('location', jQuery(this).attr('href') + oHierBrowser.getSelectedItemID());	
						return false;
					});	
					
					oHierBrowser = caUI.initHierBrowser('hierarchyBrowser', {
						levelDataUrl: '/gestion/index.php/lookup/StorageLocation/GetHierarchyLevel/noInline/1',
						initDataUrl: '/gestion/index.php/lookup/StorageLocation/GetHierarchyAncestorList/noInline/1',
						//http://
						editUrl: '/gestion/index.php/editor/storage_locations/StorageLocationEditor/Edit/location_id/',
						editButtonIcon: ">",
						disabledButtonIcon: ".",

						disabledItems: 'full',
						
						initItemID: '0',
						indicatorUrl: '',
						typeMenuID: 'browseTypeMenu',
						disabledItems: 'full',
						
						currentSelectionDisplayID: 'browseCurrentSelection'
					});
					
					jQuery('#BasicSearchInput').autocomplete(
						{
							minLength: 3, delay: 800, html: true,
							source: '/gestion/index.php/lookup/StorageLocation/Get/noInline/1',
							select: function(event, ui) {
								if (parseInt(ui.item.id) > 0) {
									oHierBrowser.setUpHierarchy(ui.item.id);	// jump browser to selected item
									if (stateCookieJar.get('ca_storage_locationsBrowserIsClosed') == 1) {
										jQuery("#browseToggle").click();
									}
								}
								event.preventDefault();
								jQuery('#BasicSearchInput').val('');
							}
						}
					);
					jQuery("#browseToggle").click(function() {
						jQuery("#browse").slideToggle(350, function() { 
							stateCookieJar.set('ca_storage_locationsBrowserIsClosed', (this.style.display == 'block') ? 0 : 1); 
							jQuery("#browseToggle").html((this.style.display == 'block') ? '<span class="form-button">Fermer l\'affichage de la hiérarchie</span>' : '<span class="form-button">Afficher la hiérarchie</span>');
						}); 
						return false;
					});
					
					if (true) {
						jQuery("#browseToggle").html('<span class="form-button">Fermer l\'affichage de la hiérarchie</span>');
					} else {
						jQuery("#browse").hide();
						jQuery("#browseToggle").html('<span class="form-button">Afficher la hiérarchie</span>');
					}
				});
				
					
				function caOpenBrowserWith(id) {
					if (stateCookieJar.get('ca_storage_locationsBrowserIsClosed') == 1) {
						jQuery("#browseToggle").click();
					}
					oHierBrowser.setUpHierarchy(id);
				}
				function caCloseBrowser() {
					if (!stateCookieJar.get('ca_storage_locationsBrowserIsClosed')) {
						jQuery("#browseToggle").click();
					}
				}
				function _navigateToNewForm(type_id) {
					document.location = '/gestion/index.php/editor/storage_locations/StorageLocationEditor/Edit/location_id/0/type_id/' + type_id + '/parent_id/' + oHierBrowser.getSelectedItemID();
				}
			</script>
				<!--- END HIERARCHY BROWSER --->
<style>
	.dashboardWidgetContentContainer #hierarchyBrowser {
		margin-left:-19px !important;
		 zoom: 0.96;
		 -moz-transform: scale(0.96);
	}
	.dashboardWidgetContentContainer .hierarchyBrowser {
		width: auto !important;
</style>