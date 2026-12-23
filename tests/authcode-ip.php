<?php
/**
 * №10/11: лимит отправок/попыток кода по адресу клиента (сверх лимита по получателю).
 * Счётчик попыток атомарен (сериализован локом; без соединения выполняется напрямую).
 * Запуск: php tests/authcode-ip.php
 */
const MODX_CORE_PATH = '/tmp/';
const MODX_BASE_PATH = '/tmp/';

class modX
{
    public const LOG_LEVEL_ERROR = 1;
    public $lexicon;
    public $services;
    public $packages = ['sendit' => true];
    public $site_id = 'test-site';
    public $event = null;
    public $store = [];
    private $options;

    public function __construct(array $options = [])
    {
        $this->options = $options;
        $this->lexicon = new class { public function load(...$a) {} };
        $this->services = new class {
            public function has($n) { return false; }
            public function get($n) { return null; }
        };
    }
    public function getOption($key, $options = null, $default = null, $skipEmpty = false) { return $this->options[$key] ?? $default; }
    public function lexicon($key, $pl = []) { return $key; }
    public function log($l, $m) {}
    public function invokeEvent($name, $params) { $this->event = (object)['returnedValues' => null]; }
    public function removeCollection($class, $criteria) { return true; }
    public function getObject($class, $criteria)
    {
        $key = $criteria['class_name'] . '|' . $criteria['session_id'];
        return isset($this->store[$key]) ? new StubSession($this, $this->store[$key]) : null;
    }
    public function newObject($class) { return new StubSession($this, []); }
}

class StubSession
{
    private $modx;
    private $row;
    public function __construct($modx, $row) { $this->modx = $modx; $this->row = $row; }
    public function get($k) { return $this->row[$k] ?? null; }
    public function fromArray($a) { $this->row = array_merge($this->row, $a); }
    public function save() { $this->modx->store[$this->row['class_name'] . '|' . $this->row['session_id']] = $this->row; return true; }
}

$src = __DIR__ . '/../core/components/sendit/src/';
foreach (['Log/Logger.php', 'Util/FileSystem.php', 'Session/SessionManager.php', 'Security/ClientIp.php', 'Auth/CodeSenderInterface.php', 'Auth/Senders/EmailCodeSender.php', 'Auth/AuthCode.php'] as $file) {
    require_once $src . $file;
}

use SendIt\Auth\AuthCode;
use SendIt\Auth\CodeSenderInterface;

class TestSender implements CodeSenderInterface
{
    public static $sent = [];
    public function __construct($modx, array $params) {}
    public function send(string $recipient, string $code, array $params): bool { self::$sent[] = [$recipient, $code]; return true; }
    public function getError(): string { return ''; }
}

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

$_SERVER['REMOTE_ADDR'] = '203.0.113.200';
unset($_SERVER['HTTP_X_FORWARDED_FOR']);

/* ── Лимит отправок по адресу: разные получатели, один адрес ── */
$modx = new modX(['si_code_sender' => TestSender::class, 'si_trusted_proxies' => '']);
$codes = new AuthCode($modx, ['ipHourlyLimit' => 2, 'ipAttempts' => 50, 'codeResendDelay' => 0, 'codeHourlyLimit' => 50]);
check($codes->issue('a@mail.ru'), 'Первая отправка проходит.');
check($codes->issue('b@mail.ru'), 'Вторая отправка (другой получатель) проходит.');
check(!$codes->issue('c@mail.ru') && $codes->getError() === 'si_msg_code_limit_err', 'Третья отправка с того же адреса отклонена лимитом по IP.');

/* ── Без определимого адреса лимит по IP не блокирует (только по получателю) ── */
unset($_SERVER['REMOTE_ADDR']);
$modx2 = new modX(['si_code_sender' => TestSender::class]);
$codes2 = new AuthCode($modx2, ['ipHourlyLimit' => 1, 'codeResendDelay' => 0, 'codeHourlyLimit' => 50]);
check($codes2->issue('x@mail.ru'), 'Без адреса — первая отправка проходит.');
check($codes2->issue('y@mail.ru'), 'Без адреса IP-лимит не применяется — отправка по другому получателю проходит.');

/* ── Лимит неверных попыток по адресу ── */
$_SERVER['REMOTE_ADDR'] = '203.0.113.201';
$modx3 = new modX(['si_code_sender' => TestSender::class]);
$codes3 = new AuthCode($modx3, ['ipAttempts' => 2, 'codeAttempts' => 50, 'codeResendDelay' => 0, 'codeHourlyLimit' => 50]);
TestSender::$sent = [];
check($codes3->issue('login@mail.ru'), 'Код для проверки попыток выпущен.');
$good = TestSender::$sent[0][1];
$bad = str_pad((string)(((int)$good + 7) % 10000), 4, '0', STR_PAD_LEFT);
check(!$codes3->verify('login@mail.ru', $bad), 'Первый неверный ввод отклонён.');
check(!$codes3->verify('login@mail.ru', $bad), 'Второй неверный ввод отклонён.');
check(!$codes3->verify('login@mail.ru', $good), 'После лимита попыток по IP верный код тоже отклоняется.');

unset($_SERVER['REMOTE_ADDR']);
echo "OK authcode-ip\n";
