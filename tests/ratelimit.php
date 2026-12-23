<?php
/**
 * Лимиты отправки форм: на сессию, на получателя, на адрес.
 * Запуск: php tests/ratelimit.php
 */

class modX
{
    private array $options;
    public function __construct(array $options = []) { $this->options = $options; }
    public function getOption($key, $options = null, $default = null) { return $this->options[$key] ?? $default; }
    public function invokeEvent($name, $params = []) {}
    public function lexicon($key, $pl = []) { return $key; }
}

require_once __DIR__ . '/../core/components/sendit/src/Security/ClientIp.php';
require_once __DIR__ . '/../core/components/sendit/src/Session/SessionManager.php';
require_once __DIR__ . '/../core/components/sendit/src/Security/RateLimit.php';

use SendIt\Security\RateLimit;
use SendIt\Session\SessionManager;

class MemSessionManager extends SessionManager
{
    public array $store = [];
    public function __construct() {}
    public function get(string $sessionId = '', string $className = 'SendIt'): array
    {
        return $this->store[$className . '|' . $sessionId] ?? [];
    }
    public function set(array $values = [], string $sessionId = '', string $className = 'SendIt'): void
    {
        $k = $className . '|' . $sessionId;
        $this->store[$k] = array_merge($this->store[$k] ?? [], $values);
    }
}

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

function env($modx) { return new MemSessionManager(); }
$make = static fn ($modx, $env, string $sid, string $to = '') => new RateLimit($modx, $env, $sid, $to);
$put = static function ($modx, $env, string $key, array $data): void {
    $env->set($data, $key, 'siRateLimit');
};

$_SERVER['REMOTE_ADDR'] = '203.0.113.77';
unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_COOKIE['siSession']);

/* ── квота на сессию, ключ — имя пресета ── */
$modx = new modX();
$env = env($modx);
$a = $make($modx, $env, 'sid-a', 'a@example.com');
check($a->check('register', 2, 0)[0] === '', 'Первая отправка разрешена.');
$a->hit('register');
check($a->check('register', 2, 60)[0] === 'pause', 'Пауза между отправками соблюдается.');
$a->hit('register');
check($a->check('register', 2, 0) === ['count', 2], 'Третья отправка отклонена.');
check($a->check('feedback', 2, 0)[0] === '', 'Другой пресет — свой счётчик.');

/* ── посетители за одним адресом друг другу не мешают ── */
$b = $make($modx, $env, 'sid-b', 'b@example.com');
check($b->check('register', 2, 60)[0] === '', 'Другой посетитель с того же адреса не заблокирован.');

/* ── смена сессии: действует лимит получателя ── */
for ($i = 0; $i < 3; $i++) {
    $make($modx, $env, 'sid-r' . $i, 'A@example.com ')->hit('register');
}
check($make($modx, $env, 'sid-new', 'a@example.com')->check('register', 2, 0)[0] === 'count', 'Лимит получателя не зависит от сессии и регистра.');

/* ── смена сессии и получателя: действует потолок адреса ── */
$modx = new modX();
$env = env($modx);
for ($i = 0; $i < 20; $i++) {
    $c = $make($modx, $env, 's' . $i, "u$i@example.com");
    check($c->check('register', 2, 0)[0] === '', "Отправка $i с общего адреса разрешена.");
    $c->hit('register');
}
check($make($modx, $env, 's-x', 'x@example.com')->check('register', 2, 0)[0] === 'count', 'Потолок адреса действует.');

/* ── за неописанным прокси потолок адреса выше ── */
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.4';
check($make($modx, $env, 's-y', 'y@example.com')->check('register', 2, 0)[0] === '', 'Общий адрес прокси не останавливает форму.');
unset($_SERVER['HTTP_X_FORWARDED_FOR']);

/* ── ошибка валидации не расходует квоту посетителя ── */
$modx = new modX();
$env = env($modx);
$d = $make($modx, $env, 'sid-d', 'd@example.com');
for ($i = 0; $i < 5; $i++) {
    $d->hit('register');
    $d->refund('register');
}
check($d->check('register', 2, 30)[0] === '', 'Ошибки заполнения не блокируют посетителя.');

/* ── старые отметки вне окна не считаются ── */
$old = array_fill(0, 9, time() - 3601);
$put($modx, $env, 'rate_' . md5('session|sid-o'), ['limits' => ['register' => $old]]);
check($make($modx, $env, 'sid-o')->check('register', 2, 0)[0] === '', 'Квота восстанавливается через час.');

unset($_SERVER['REMOTE_ADDR']);
echo "OK ratelimit\n";
