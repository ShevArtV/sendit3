<?php
/**
 * №13: в ответ клиенту не уходят служебные параметры пресета (хуки, правила валидации,
 * конфигурация аутентификации/групп, параметры писем и антиспама).
 * Запуск: php tests/response-params.php
 */

class modX
{
    public function invokeEvent($name, $params = []) {}
    public function lexicon($key, $pl = []) { return $key; }
}

require_once __DIR__ . '/../core/components/sendit/src/Http/Response.php';

use SendIt\Http\Response;

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

// 1. Механизм: Response вычищает параметры из списка, оставляя нужное фронту.
$service = [
    'hooks', 'method', 'validate', 'usergroups', 'registerFields', 'updateFields',
    'passwordField', 'usernameField', 'emailTo', 'emailFrom', 'authenticateContexts', 'antispam',
];
$response = new Response(new modX(), $service);
$response->setParams([
    'hooks' => 'Identification',
    'method' => 'register',
    'validate' => 'email:required',
    'usergroups' => 'Users',
    'registerFields' => 'email',
    'passwordField' => 'pwd',
    'emailTo' => 'admin@site.ru',
    'authenticateContexts' => 'web',
    'antispam' => 1,
    'redirectUrl' => '/cabinet',
    'successMessage' => 'ok',
]);
$out = $response->success('ok');
foreach ($service as $key) {
    check(!array_key_exists($key, $out['data']), "Служебный параметр $key не должен уходить клиенту.");
}
check(($out['data']['redirectUrl'] ?? null) === '/cabinet', 'Нужные фронту параметры остаются (redirectUrl).');
check(($out['data']['successMessage'] ?? null) === 'ok', 'Нужные фронту параметры остаются (successMessage).');

// 2. Контракт: SendIt формирует список служебных параметров (SERVICE_PARAMS) с нужными ключами.
$sendItSrc = file_get_contents(__DIR__ . '/../core/components/sendit/src/SendIt.php');
check(strpos($sendItSrc, 'SERVICE_PARAMS') !== false, 'SendIt определяет список служебных параметров.');
foreach (['hooks', 'method', 'validate', 'usergroups', 'allowedUsergroups', 'registerFields',
          'updateFields', 'passwordField', 'usernameField', 'emailTo', 'emailFrom', 'antispam',
          'authenticateContexts', 'snippet'] as $key) {
    check(strpos($sendItSrc, "'$key'") !== false, "SERVICE_PARAMS должен включать $key.");
}

echo "OK response-params\n";
