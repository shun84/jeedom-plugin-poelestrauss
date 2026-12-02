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

/**
 * Protocole local Tuya, version 3.3 : trames 0x55AA sur TCP 6668, charge utile chiffrée en AES-128-ECB avec la clé locale.
 * Lecture seule pour l'instant : seule la demande d'état (DP_QUERY) est envoyée.
 */
class poelestraussProtocol {
  const PORT = 6668;
  const PREFIX = 0x000055AA;
  const SUFFIX = 0x0000AA55;
  const CONTROL = 0x07;
  const DP_QUERY = 0x0A;
  const STATUS = 0x08;
  const DP_QUERY_NEW = 0x10;
  const MAX_FRAME = 4096;

  public static function checkDeviceId($_id) {
    if (!is_string($_id) || !preg_match('/^[A-Za-z0-9]{10,32}$/D', $_id)) {
      throw new Exception(__('Identifiant de l\'appareil invalide', __FILE__));
    }
    return $_id;
  }

  public static function checkLocalKey($_key) {
    if (!is_string($_key) || strlen($_key) != 16 || !preg_match('/^[\x21-\x7E]{16}$/D', $_key)) {
      throw new Exception(__('Clé locale invalide : 16 caractères attendus', __FILE__));
    }
    return $_key;
  }

  public static function checkHost($_host) {
    $host = trim((string) $_host);
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
      throw new Exception(__('Adresse IP invalide (attendu : 192.168.1.50)', __FILE__));
    }
    return $host;
  }

  public static function encrypt($_plain, $_key) {
    return openssl_encrypt($_plain, 'AES-128-ECB', $_key, OPENSSL_RAW_DATA);
  }

  public static function decrypt($_data, $_key) {
    $plain = openssl_decrypt($_data, 'AES-128-ECB', $_key, OPENSSL_RAW_DATA);
    if ($plain === false) {
      throw new Exception(__('Réponse indéchiffrable : clé locale incorrecte ?', __FILE__));
    }
    return $plain;
  }

  public static function frame($_seq, $_cmd, $_payload) {
    $head = pack('N4', self::PREFIX, $_seq, $_cmd, strlen($_payload) + 8) . $_payload;
    return $head . pack('N', crc32($head) & 0xFFFFFFFF) . pack('N', self::SUFFIX);
  }

  /** Découpe une trame complète ; null si incomplète ; exception si invalide. Retour : [cmd, charge utile, longueur]. */
  public static function parse($_buffer) {
    if (strlen($_buffer) < 16) {
      return null;
    }
    $h = unpack('Nprefix/Nseq/Ncmd/Nlength', substr($_buffer, 0, 16));
    if ($h['prefix'] != self::PREFIX || $h['length'] < 8 || $h['length'] > self::MAX_FRAME) {
      throw new Exception(__('Trame Tuya invalide', __FILE__));
    }
    $total = 16 + $h['length'];
    if (strlen($_buffer) < $total) {
      return null;
    }
    $crc = unpack('N', substr($_buffer, $total - 8, 4))[1];
    $suffix = unpack('N', substr($_buffer, $total - 4, 4))[1];
    if ($suffix != self::SUFFIX || $crc != (crc32(substr($_buffer, 0, $total - 8)) & 0xFFFFFFFF)) {
      throw new Exception(__('Trame Tuya corrompue', __FILE__));
    }
    return array($h['cmd'], substr($_buffer, 16, $h['length'] - 8), $total);
  }

  /** Charge utile reçue de l'appareil -> tableau JSON, ou null si vide (simple accusé). */
  public static function decode($_payload, $_key) {
    // Code retour sur 4 octets en tête des messages de l'appareil
    if (strlen($_payload) >= 4 && substr($_payload, 0, 3) === "\0\0\0") {
      $_payload = substr($_payload, 4);
    }
    // En-tête de version « 3.3 » + 12 octets sur les messages poussés
    if (substr($_payload, 0, 3) === '3.3') {
      $_payload = substr($_payload, 15);
    }
    if ($_payload === '') {
      return null;
    }
    $plain = self::decrypt($_payload, $_key);
    if (stripos($plain, 'data unvalid') !== false) {
      return array('unvalid' => true);
    }
    $json = json_decode($plain, true);
    if (!is_array($json)) {
      throw new Exception(__('Réponse illisible', __FILE__));
    }
    return $json;
  }

  private static function open($_host, $_timeout, $_port) {
    $socket = @stream_socket_client('tcp://' . self::checkHost($_host) . ':' . (int) $_port, $errno, $error, 3);
    if ($socket === false) {
      throw new Exception(__('Appareil injoignable', __FILE__) . ' : ' . $error);
    }
    stream_set_timeout($socket, $_timeout);
    return $socket;
  }

  /**
   * Envoie un ordre [n° => valeur]. Retourne les points renvoyés aussitôt par l'appareil, ou null :
   * l'appelant relit ensuite l'état pour confirmer. Le port ne change que pour les tests.
   */
  public static function control($_host, $_deviceId, $_localKey, $_dps, $_timeout = 3, $_port = self::PORT) {
    $id = self::checkDeviceId($_deviceId);
    $key = self::checkLocalKey($_localKey);
    $socket = self::open($_host, $_timeout, $_port);
    try {
      $body = array('devId' => $id, 'uid' => $id, 't' => (string) time(), 'dps' => $_dps);
      try {
        // Les ordres 3.3 portent un en-tête de version en clair
        $dps = self::exchange($socket, 3, self::CONTROL, $body, $key, $_timeout, '3.3' . str_repeat("\0", 12));
      } catch (Exception $e) {
        // L'appareil peut fermer la connexion après avoir appliqué l'ordre : la relecture tranchera
        $dps = null;
      }
      return is_array($dps) ? $dps : null;
    } finally {
      fclose($socket);
    }
  }

  /** Demande l'état et retourne les points de données [n° => valeur]. Le port ne change que pour les tests. */
  public static function status($_host, $_deviceId, $_localKey, $_timeout = 5, $_port = self::PORT) {
    $id = self::checkDeviceId($_deviceId);
    $key = self::checkLocalKey($_localKey);
    $socket = self::open($_host, $_timeout, $_port);
    try {
      $t = (string) time();
      $dps = self::exchange($socket, 1, self::DP_QUERY, array('gwId' => $id, 'devId' => $id, 'uid' => $id, 't' => $t), $key, $_timeout);
      if ($dps === 'unvalid') {
        // Certains appareils (« device22 ») veulent la liste des points demandés
        $dps = self::exchange($socket, 2, self::DP_QUERY_NEW, array('devId' => $id, 'uid' => $id, 't' => $t, 'dps' => array('1' => null)), $key, $_timeout);
      }
      if (!is_array($dps)) {
        throw new Exception(__('Pas de réponse de l\'appareil', __FILE__));
      }
      return $dps;
    } finally {
      fclose($socket);
    }
  }

  private static function exchange($_socket, $_seq, $_cmd, $_body, $_key, $_timeout, $_header = '') {
    if (fwrite($_socket, self::frame($_seq, $_cmd, $_header . self::encrypt(json_encode($_body), $_key))) === false) {
      throw new Exception(__('Envoi impossible', __FILE__));
    }
    $buffer = '';
    $end = microtime(true) + $_timeout;
    while (microtime(true) < $end) {
      while (($frame = self::parse($buffer)) !== null) {
        $buffer = substr($buffer, $frame[2]);
        $json = self::decode($frame[1], $_key);
        if (isset($json['unvalid'])) {
          return 'unvalid';
        }
        if (isset($json['dps']) && is_array($json['dps'])) {
          return $json['dps'];
        }
      }
      $chunk = fread($_socket, 2048);
      if ($chunk === false || ($chunk === '' && feof($_socket))) {
        throw new Exception(__('Connexion fermée par l\'appareil (une autre connexion est peut-être ouverte)', __FILE__));
      }
      $buffer .= $chunk;
      if (strlen($buffer) > 4 * self::MAX_FRAME) {
        throw new Exception(__('Réponse trop longue', __FILE__));
      }
    }
    return null;
  }
}
