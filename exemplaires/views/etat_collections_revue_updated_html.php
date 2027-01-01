<?php
/** Answer of EtatDesCollectionsController::Update(): the panel stays open, this text is shown next to the button */
print htmlspecialchars((string)($this->getVar('message') ?: IdC::_t('Saved')), ENT_QUOTES, 'UTF-8');
