<?php
require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

function poelestrauss_install() {
}

function poelestrauss_update() {
  foreach (eqLogic::byType('poelestrauss') as $eqLogic) {
    $eqLogic->migratePreset();
    $eqLogic->save();
  }
}

function poelestrauss_remove() {
}
