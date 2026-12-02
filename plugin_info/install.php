<?php
require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

function tuyalocal_install() {
}

function tuyalocal_update() {
  foreach (eqLogic::byType('tuyalocal') as $eqLogic) {
    $eqLogic->migratePreset();
    $eqLogic->save();
  }
}

function tuyalocal_remove() {
}
