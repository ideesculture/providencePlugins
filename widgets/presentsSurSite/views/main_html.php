<?php
/* ----------------------------------------------------------------------
 * app/widgets/links/views/main_html.php : 
 * ----------------------------------------------------------------------
 * CollectiveAccess
 * Open-source collections management software
 * ----------------------------------------------------------------------
 *
 * Software by Whirl-i-Gig (http://www.whirl-i-gig.com)
 * Copyright 2010-2018 Whirl-i-Gig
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

<div class="dashboardWidgetContentContainer">
Objets et archives présents sur site<br/>
<div id="widget_présents">
</div>
<style>
	#widget_présents .browseSelectPanelHeader,
	#widget_présents .browseSelectPanelListGroupHeading {
		display:none;
	}
	</style>
<script>
	$(document).ready(function() {
		$.when($.ajax("<?php print __CA_URL_ROOT__; ?>/index.php/find/BrowseObjects/clearCriteria")).then(function (resp1) {
			console.log(resp1);
			$.get( "<?php print __CA_URL_ROOT__; ?>/index.php/find/BrowseObjects/getFacet/facet/est_present_sur_site_facet/clear/0", function( data ) {
				
			  $( "#widget_présents" ).html( data );
			});
			//this callback will be fired once all ajax calls have finished.
		});
	});
</script>
</div>
