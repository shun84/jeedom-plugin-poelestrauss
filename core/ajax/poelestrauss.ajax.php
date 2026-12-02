<?php
try {
  require_once __DIR__ . '/../../../../core/php/core.inc.php';
  include_file('core', 'authentification', 'php');
  if (!isConnect('admin')) {
    throw new Exception(__('401 - Accès non autorisé', __FILE__));
  }
  ajax::init();
  require_once __DIR__ . '/../class/poelestrauss.class.php';

  if (init('action') == 'test') {
    $eqLogic = eqLogic::byId(init('id'));
    // Clé laissée vide dans le formulaire : celle déjà enregistrée
    $key = init('localKey') != '' ? init('localKey') : (is_object($eqLogic) && $eqLogic->getEqType_name() == 'poelestrauss' ? $eqLogic->getConfiguration('localKey') : '');
    $dps = poelestraussProtocol::status(init('host'), init('deviceId'), $key);
    ajax::success(count($dps));
  }

  throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . init('action'));
} catch (Exception $e) {
  ajax::error(displayException($e), $e->getCode());
}
