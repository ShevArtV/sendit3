<?php
/**
 * Хук FormIt: вход (method=login) или регистрация (method=register) по одноразовому коду.
 *
 * @var \modX $modx
 * @var object $hook
 * @var array $scriptProperties
 */

use SendIt\Auth\CodeIdentification;

$corePath = $modx->getOption('core_path', null, MODX_CORE_PATH);
require_once $corePath . 'components/sendit/vendor/autoload.php';

$method = $scriptProperties['method'] ?? '';
if (!in_array($method, ['login', 'register'], true)) {
    return false;
}
return (new CodeIdentification($modx, $hook, $scriptProperties))->$method();
