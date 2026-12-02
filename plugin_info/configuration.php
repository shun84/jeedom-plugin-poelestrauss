<?php
require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect()) {
  include_file('desktop', '404', 'php');
  die();
}
?>
<form class="form-horizontal">
  <div class="alert alert-info">{{Aucun compte n'est nécessaire : renseignez dans chaque équipement l'adresse IP, l'identifiant et la clé locale de l'appareil (visibles par exemple dans les diagnostics de Tuya Local). }}</div>
</form>
