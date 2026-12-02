<?php
/*
 * Plugin Poêle Strauss pour Jeedom
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/poelestraussProtocol.class.php';

class poelestrauss extends eqLogic {
  // Points du poêle Strauss Egra (profil « eurom_wifi_thermostat » de Tuya Local, corrigé : le point 6 est le verrouillage du panneau, vérifié sur le poêle)
  // n° => [logicalId, nom, sous-type, unité, conversion, visible, historisée]
  public static $_profile = array(
    '1' => array('power', 'Marche', 'binary', '', 'bool', 1, 1),
    '2' => array('target', 'Consigne', 'numeric', '°C', 'int', 1, 1),
    '3' => array('temperature', 'Température', 'numeric', '°C', 'int', 1, 1),
    // Mode d'après l'ordre des fonctions Tuya (le poêle ne l'envoie qu'à son changement) : à confirmer
    '4' => array('mode', 'Mode', 'string', '', 'mode', 1, 1),
    // ECO d'après l'ordre des fonctions Tuya (Power 1, TempSet 2, Mode 4, ECO 5, ChildLock 6) : à confirmer sur le poêle
    '5' => array('eco', 'ECO', 'binary', '', 'bool', 1, 1),
    '6' => array('lock', 'Verrouillage', 'binary', '', 'bool', 1, 1),
    // stallset (P1 à P5) : vérifié en changeant la puissance à la télécommande
    '101' => array('level', 'Puissance', 'numeric', '', 'level', 1, 1),
    '102' => array('dp102', 'DP 102 (inconnu)', 'string', '', 'raw', 0, 1)
  );

  /*     * ***************************Tâches******************************* */

  public static function cron() {
    foreach (eqLogic::byType('poelestrauss', true) as $eqLogic) {
      if ($eqLogic->getConfiguration('host') == '' || $eqLogic->getConfiguration('deviceId') == '' || $eqLogic->getConfiguration('localKey') == '') {
        continue;
      }
      try {
        $eqLogic->refreshData();
      } catch (Throwable $e) {
        log::add('poelestrauss', 'debug', $eqLogic->getHumanName() . ' : ' . $e->getMessage());
      }
    }
  }

  /*     * ****************************Clé locale**************************** */

  // La clé locale est chiffrée en base
  public function encrypt() {
    $this->setConfiguration('localKey', utils::encrypt($this->getConfiguration('localKey')));
  }

  public function decrypt() {
    $this->setConfiguration('localKey', utils::decrypt($this->getConfiguration('localKey')));
  }

  /*     * *********************Méthodes d'instance************************* */

  // Actions, créées seulement si la commande est autorisée : logicalId => [nom, sous-type, point, valeur, confirmation]
  public static $_actions = array(
    'power_on' => array('Allumer', 'other', '1', true, 1),
    'power_off' => array('Eteindre', 'other', '1', false, 1),
    'set_target' => array('Régler la consigne', 'slider', '2', null, 0),
    'set_level' => array('Régler la puissance', 'select', '101', null, 0),
    'set_mode' => array('Choisir le mode', 'select', '4', null, 0),
    'eco_on' => array('ECO marche', 'other', '5', true, 0),
    'eco_off' => array('ECO arrêt', 'other', '5', false, 0),
    'lock_on' => array('Verrouiller', 'other', '6', true, 0),
    'lock_off' => array('Déverrouiller', 'other', '6', false, 0)
  );
  // Modes Tuya du poêle => libellé (temp2 = thermostat, vérifié sur le poêle)
  public static $_modes = array('manual' => 'Manuel', 'temp1' => 'Temp', 'temp2' => 'Thermostat', 'week' => 'Programme hebdomadaire');

  public static function modeList() {
    $list = array();
    foreach (self::$_modes as $code => $label) {
      $list[] = $code . '|' . $label;
    }
    return implode(';', $list);
  }
  const TARGET_MIN = 18; // plage officielle Tuya du poêle (temp_set : 18 à 30 °C)
  const TARGET_MAX = 30;

  public function preSave() {
    foreach (array('host' => 'checkHost', 'deviceId' => 'checkDeviceId', 'localKey' => 'checkLocalKey') as $key => $check) {
      $value = trim((string) $this->getConfiguration($key));
      $this->setConfiguration($key, $value == '' ? '' : poelestraussProtocol::$check($value));
    }
    // Autre appareil : la commande doit être autorisée à nouveau
    $previous = $this->getId() == '' ? null : eqLogic::byId($this->getId());
    if (is_object($previous) && ($previous->getConfiguration('host') != $this->getConfiguration('host') || $previous->getConfiguration('deviceId') != $this->getConfiguration('deviceId'))) {
      $this->setConfiguration('control', 0);
    }
  }

  /** 0.3.0 : le point 6 était pris pour un préréglage Eco/Confort, c'est le verrouillage. 0.3.1 : le point 101 est la puissance. */
  public function migratePreset() {
    // Libellés des modes à jour
    $mode = $this->getCmd('action', 'set_mode');
    if (is_object($mode) && $mode->getConfiguration('listValue') != self::modeList()) {
      $mode->setConfiguration('listValue', self::modeList());
      $mode->save();
    }
    // Garde l'historique : même commande, renommée
    foreach (array('dp101' => array('level', 'Puissance', 'numeric'), 'dp5' => array('eco', 'ECO', 'binary')) as $from => $to) {
      $old = $this->getCmd('info', $from);
      if (is_object($old) && !is_object($this->getCmd('info', $to[0]))) {
        $old->setLogicalId($to[0]);
        $old->setName($to[1]);
        $old->setSubType($to[2]);
        $old->setIsVisible(1);
        $old->save();
      }
    }
    foreach (array('preset', 'preset_eco', 'preset_comfort') as $id) {
      foreach ($this->getCmd(null, $id, null, true) as $cmd) {
        $cmd->remove();
      }
    }
  }

  public function postSave() {
    $this->ensureCmd('online', 'Connecté', 'info', 'binary', '', 1, 0);
    $this->ensureCmd('refresh', 'Rafraîchir', 'action', 'other', '', 1, 0);
    if ($this->getConfiguration('control', 0) != 1) {
      return;
    }
    foreach (self::$_actions as $id => $definition) {
      if (is_object($this->getCmd('action', $id))) {
        continue;
      }
      $this->ensureCmd($id, $definition[0], 'action', $definition[1], $definition[1] == 'slider' ? '°C' : '', 1, 0);
      $cmd = $this->getCmd('action', $id);
      if ($definition[1] == 'select' && $id == 'set_mode') {
        $cmd->setConfiguration('listValue', self::modeList());
      }
      if ($definition[1] == 'select' && $id == 'set_level') {
        $cmd->setConfiguration('listValue', '1|P1;2|P2;3|P3;4|P4;5|P5');
        $info = $this->getCmd('info', 'level');
        if (is_object($info)) {
          $cmd->setValue($info->getId());
        }
      }
      if ($definition[1] == 'slider') {
        $cmd->setConfiguration('minValue', self::TARGET_MIN);
        $cmd->setConfiguration('maxValue', self::TARGET_MAX);
        $info = $this->getCmd('info', 'target');
        if (is_object($info)) {
          $cmd->setValue($info->getId());
        }
      }
      // Confirmation demandée par Jeedom avant d'allumer ou d'éteindre
      if ($definition[4] == 1) {
        $cmd->setConfiguration('actionConfirm', 1);
      }
      $cmd->save();
    }
  }

  /** Un seul échange à la fois avec l'appareil : il n'accepte qu'une connexion. */
  private function withLock($_callback) {
    $lock = fopen(jeedom::getTmpFolder('poelestrauss') . '/device_' . intval($this->getId()), 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
      throw new Exception(__('Verrou indisponible', __FILE__));
    }
    try {
      return $_callback();
    } finally {
      flock($lock, LOCK_UN);
      fclose($lock);
    }
  }

  /** Points à écrire pour une action ; exception si l'action ou la valeur est invalide. */
  public static function buildOrder($_action, $_value = null) {
    if (!isset(self::$_actions[$_action])) {
      throw new Exception(__('Action inconnue', __FILE__));
    }
    list(, $subType, $dp, $value) = self::$_actions[$_action];
    if ($subType == 'slider') {
      if (filter_var($_value, FILTER_VALIDATE_INT) === false || (int) $_value < self::TARGET_MIN || (int) $_value > self::TARGET_MAX) {
        throw new Exception(__('Consigne hors limites', __FILE__) . ' (' . self::TARGET_MIN . ' - ' . self::TARGET_MAX . ' °C)');
      }
      $value = (int) $_value;
    }
    if ($_action == 'set_mode') {
      if (!is_string($_value) || !isset(self::$_modes[$_value])) {
        throw new Exception(__('Mode inconnu', __FILE__));
      }
      return array($dp => $_value);
    }
    if ($subType == 'select') {
      // Le poêle attend la puissance sous forme de texte : « 1 » à « 5 »
      if (!is_scalar($_value) || !preg_match('/^[1-5]$/D', (string) $_value)) {
        throw new Exception(__('Puissance hors limites (1 - 5)', __FILE__));
      }
      $value = (string) $_value;
    }
    return array($dp => $value);
  }

  /** Envoie l'ordre, puis relit l'appareil pour confirmer. */
  public function order($_action, $_value = null) {
    if ($this->getIsEnable() != 1 || $this->getConfiguration('control', 0) != 1) {
      throw new Exception(__('Commande désactivée sur cet équipement', __FILE__));
    }
    $dps = self::buildOrder($_action, $_value);
    log::add('poelestrauss', 'info', $this->getHumanName() . ' : ' . __('ordre', __FILE__) . ' ' . json_encode($dps));
    $this->withLock(function () use ($dps) {
      // Réponse poussée par l'appareil juste après l'ordre : elle confirme les points absents de sa lecture normale (le mode, par exemple)
      $echo = poelestraussProtocol::control($this->getConfiguration('host'), $this->getConfiguration('deviceId'), $this->getConfiguration('localKey'), $dps, 3, $this->getConfiguration('port', poelestraussProtocol::PORT));
      $echo = is_array($echo) ? $echo : array();
      if (count($echo) > 0) {
        $this->applyDps($echo);
        // Un état créé par cette réponse (le mode, par exemple) : menu relié tout de suite
        $this->linkActions();
      }
      $read = array();
      for ($i = 0; $i < 3; $i++) {
        sleep(1);
        try {
          $read = poelestraussProtocol::status($this->getConfiguration('host'), $this->getConfiguration('deviceId'), $this->getConfiguration('localKey'), 5, $this->getConfiguration('port', poelestraussProtocol::PORT));
        } catch (Exception $e) {
          continue;
        }
        $this->applyDps($read);
        $ok = true;
        foreach ($dps as $dp => $value) {
          // La lecture fait foi ; à défaut, la réponse à l'ordre
          $seen = array_key_exists($dp, $read) ? $read[$dp] : (array_key_exists($dp, $echo) ? $echo[$dp] : null);
          $ok = $ok && $seen === $value;
        }
        if ($ok) {
          return;
        }
      }
      $message = __('Ordre non confirmé par l\'appareil', __FILE__) . ' ' . json_encode($dps);
      log::add('poelestrauss', 'error', $this->getHumanName() . ' : ' . $message);
      throw new Exception($message);
    });
  }

  private function ensureCmd($_logicalId, $_name, $_type, $_subType, $_unit, $_visible, $_history) {
    if (is_object($this->getCmd($_type, $_logicalId))) {
      return;
    }
    if (is_object(cmd::byEqLogicIdCmdName($this->getId(), $_name))) {
      $_name .= ' (' . $_logicalId . ')';
    }
    $cmd = new poelestraussCmd();
    $cmd->setEqLogic_id($this->getId());
    $cmd->setEqType('poelestrauss');
    $cmd->setLogicalId($_logicalId);
    $cmd->setName($_name);
    $cmd->setType($_type);
    $cmd->setSubType($_subType);
    $cmd->setUnite($_unit);
    $cmd->setIsVisible($_visible);
    $cmd->setIsHistorized($_history);
    $cmd->save();
  }

  public static function convert($_value, $_type) {
    switch ($_type) {
      case 'bool':
        return is_bool($_value) ? ($_value ? 1 : 0) : null;
      case 'int':
        return is_numeric($_value) ? (int) $_value : null;
      case 'mode':
        // Libellé ; un mode inconnu est affiché tel quel
        return is_string($_value) ? (isset(self::$_modes[$_value]) ? self::$_modes[$_value] : mb_substr($_value, 0, 30)) : null;
      case 'level':
        return is_scalar($_value) && preg_match('/^[1-5]$/D', (string) $_value) ? (int) $_value : null;
      case 'raw':
        return is_scalar($_value) ? (is_bool($_value) ? ($_value ? 'true' : 'false') : mb_substr((string) $_value, 0, 100)) : null;
    }
    return null;
  }

  /** Applique les points reçus ; un point inconnu devient une commande « DP n », masquée. */
  public function applyDps($_dps) {
    foreach ($_dps as $dp => $value) {
      $dp = (string) $dp;
      if (!preg_match('/^\d{1,3}$/D', $dp)) {
        continue;
      }
      $definition = isset(self::$_profile[$dp]) ? self::$_profile[$dp] : array('dp' . $dp, 'DP ' . $dp, 'string', '', 'raw', 0, 0);
      list($logicalId, $name, $subType, $unit, $conversion, $visible, $history) = $definition;
      $converted = self::convert($value, $conversion);
      if ($converted === null) {
        continue;
      }
      $this->ensureCmd($logicalId, $name, 'info', $subType, $unit, $visible, $history);
      $this->checkAndUpdateCmd($logicalId, $converted);
    }
  }

  /** Widget JavaScript (desktop/js/widget.js) dans le cadre standard de Jeedom, bureau et mobile */
  public function toHtml($_version = 'dashboard') {
    $replace = $this->preToHtml($_version);
    if (!is_array($replace)) {
      return $replace;
    }
    $version = jeedom::versionAlias($_version);
    $data = array('info' => array(), 'actions' => array(), 'modes' => array(), 'min' => self::TARGET_MIN, 'max' => self::TARGET_MAX, 'mobile' => $version == 'mobile');
    foreach ($this->getCmd('info') as $cmd) {
      $data['info'][$cmd->getLogicalId()] = array('id' => intval($cmd->getId()), 'value' => $cmd->execCmd(), 'history' => $cmd->getIsHistorized() == 1);
    }
    // Commandes seulement si autorisées et si l'utilisateur peut exécuter
    if ($this->getConfiguration('control', 0) == 1 && $this->hasRight('x')) {
      foreach (array_keys(self::$_actions) as $action) {
        $cmd = $this->getCmd('action', $action);
        if (is_object($cmd)) {
          $data['actions'][$action] = intval($cmd->getId());
        }
      }
    }
    foreach (self::$_modes as $code => $label) {
      $data['modes'][] = array('code' => $code, 'label' => $label);
    }
    $id = 'poelestraussW' . $this->getId() . '_' . mt_rand();
    $replace['#cmd#'] = '<div class="tls" id="' . $id . '"></div><script>' . file_get_contents(__DIR__ . '/../../desktop/js/widget.js')
      . "\npoelestraussStove.init(" . json_encode($id) . ', ' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP) . ')</script>';
    $replace['#eqLogic_class#'] = 'eqLogic_layout_default';
    return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $version, 'eqLogic')));
  }

  /** Relie curseur et liste à leur état, une fois celui-ci créé par une lecture. */
  private function linkActions() {
    foreach (array('set_target' => 'target', 'set_level' => 'level', 'set_mode' => 'mode') as $action => $info) {
      $cmd = $this->getCmd('action', $action);
      $state = $this->getCmd('info', $info);
      if (is_object($cmd) && is_object($state) && $cmd->getValue() != $state->getId()) {
        $cmd->setValue($state->getId());
        $cmd->save();
      }
    }
  }

  public function refreshData() {
    try {
      $dps = $this->withLock(function () {
        return poelestraussProtocol::status($this->getConfiguration('host'), $this->getConfiguration('deviceId'), $this->getConfiguration('localKey'), 5, $this->getConfiguration('port', poelestraussProtocol::PORT));
      });
    } catch (Exception $e) {
      $this->setOffline($e->getMessage());
      throw $e;
    }
    $this->applyDps($dps);
    $this->linkActions();
    if ($this->getCache('offline', 0) == 1) {
      log::add('poelestrauss', 'info', $this->getHumanName() . ' : ' . __('de nouveau joignable', __FILE__));
      $this->setCache('offline', 0);
    }
    $this->checkAndUpdateCmd('online', 1);
  }

  private function setOffline($_message) {
    if ($this->getCache('offline', 0) == 1) {
      return;
    }
    $this->setCache('offline', 1);
    log::add('poelestrauss', 'warning', $this->getHumanName() . ' : ' . $_message);
    $this->checkAndUpdateCmd('online', 0);
  }
}

class poelestraussCmd extends cmd {
  public function execute($_options = array()) {
    if ($this->getLogicalId() == 'refresh') {
      $this->getEqLogic()->refreshData();
      return;
    }
    if (isset(poelestrauss::$_actions[$this->getLogicalId()])) {
      $keys = array('slider' => 'slider', 'select' => 'select');
      $key = isset($keys[$this->getSubType()]) ? $keys[$this->getSubType()] : '';
      $this->getEqLogic()->order($this->getLogicalId(), $key != '' && isset($_options[$key]) ? $_options[$key] : null);
    }
  }
}
