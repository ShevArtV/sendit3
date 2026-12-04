<?php
/**
 * Хук FormIt: вход одной формой — логин (email, телефон, username) и код или пароль.
 *
 * @var \modX $modx
 * @var object $hook
 * @var array $scriptProperties
 */

use SendIt\Auth\Login;

$corePath = $modx->getOption('core_path', null, MODX_CORE_PATH);
require_once $corePath . 'components/sendit/vendor/autoload.php';

return (new Login($modx, $hook, $scriptProperties))->login();
