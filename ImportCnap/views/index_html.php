<?php
/** Search form */
require_once(__CA_APP_DIR__.'/plugins/ImportCnap/lib/ImportCnapView.php');
print ImportCnapView::style();
?>
<div class="icnPage">
	<h1><?= ImportCnapView::e(IdC::_t('Cnap import')); ?></h1>
	<?= ImportCnapView::searchForm($this->request, (string)$this->getVar('search'), IdC::_t('Search the online collection of the Centre national des arts plastiques: inventory number (e.g. FNAC 93192), author or words (e.g. fauteuil starck).')); ?>
</div>
