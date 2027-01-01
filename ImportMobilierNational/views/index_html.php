<?php
/** Search form */
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/ImportMobilierNationalView.php');
print ImportMobilierNationalView::style();
?>
<div class="imnPage">
	<h1><?= ImportMobilierNationalView::e(IdC::_t('Mobilier national import')); ?></h1>
	<?= ImportMobilierNationalView::searchForm($this->request, (string)$this->getVar('search'), IdC::_t('Search the online collection of the Mobilier national: inventory number (e.g. GMT 14231), author or words (e.g. fauteuil acajou).')); ?>
</div>
