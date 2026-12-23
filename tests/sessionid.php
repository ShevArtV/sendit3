<?php
/**
 * №12: SessionManager::generateId при si_use_custom_session_id — криптослучайный, не md5(IP+UA+time).
 * Запуск: php tests/sessionid.php
 */

const MODX_CORE_PATH = '/tmp/';

class modX
{
    public const LOG_LEVEL_ERROR = 1;
    public array $packages = ['sendit' => true];
    private array $options;
    public function __construct(array $options = []) { $this->options = $options; }
    public function getOption($key, $options = null, $default = null) { return $this->options[$key] ?? $default; }
    public function addPackage($name, $path) { return true; }
}

require_once __DIR__ . '/../core/components/sendit/src/Log/Logger.php';
require_once __DIR__ . '/../core/components/sendit/src/Util/FileSystem.php';
require_once __DIR__ . '/../core/components/sendit/src/Session/SessionManager.php';

use SendIt\Session\SessionManager;

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$_SERVER['HTTP_USER_AGENT'] = 'TestAgent/1.0';

$sm = new SessionManager(new modX(['si_use_custom_session_id' => true]));

$id1 = $sm->generateId();
$id2 = $sm->generateId();

check((bool)preg_match('/^[a-f0-9]{32}$/', $id1), 'ID — 32 hex-символа.');
check($id1 !== $id2, 'Два вызова дают разные ID (не предсказуемы).');

// Предсказуемая формула прошлого (md5(IP+UA+time)) не должна совпадать с результатом.
$predict = md5(($_SERVER['REMOTE_ADDR'] ?? '') . ($_SERVER['HTTP_USER_AGENT'] ?? '') . time());
check($id1 !== $predict, 'ID не выводится из IP+UA+времени.');

// Формат проходит валидацию session_id пакета.
check(SessionManager::isValidId($id1), 'Случайный ID проходит isValidId.');

echo "OK sessionid\n";
