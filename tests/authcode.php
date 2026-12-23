<?php

// Юнит-проверка SendIt\Auth\AuthCode без БД: выпуск, задержка, лимит, проверка, сгорание, скрытая отправка.
// modX подменён заглушкой, si_sessions — массивом в памяти.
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
    public $events = [];
    public $eventReturn = null;
    public $logs = [];
    public $store = [];
    private $options;

    public function __construct(array $options = [])
    {
        $this->options = $options;
        $this->lexicon = new class {
            public function load(...$args) {}
        };
        $this->services = new class {
            public function has($name) { return false; }
            public function get($name) { return null; }
        };
    }
    public function getOption($key, $options = null, $default = null, $skipEmpty = false) { return $this->options[$key] ?? $default; }
    public function lexicon($key, $placeholders = []) { return $key . ($placeholders ? json_encode($placeholders) : ''); }
    public function log($level, $msg) { $this->logs[] = $msg; }
    public function invokeEvent($name, $params)
    {
        $this->events[] = [$name, $params];
        $this->event = (object)['returnedValues' => $this->eventReturn];
    }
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
    public static $fail = false;
    public function __construct($modx, array $params) {}
    public function send(string $recipient, string $code, array $params): bool
    {
        if (self::$fail) {
            return false;
        }
        self::$sent[] = [$recipient, $code];
        return true;
    }
    public function getError(): string { return ''; }
}

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

check(AuthCode::normalize('+7 (999) 000-11-22') === '79990001122', 'Телефон сводится к цифрам.');
check(AuthCode::normalize('8 999 000 11 22') === '79990001122', 'Российский номер с 8 сводится к 7.');
check(AuthCode::normalize(' User@Mail.RU ') === 'user@mail.ru', 'Email — к нижнему регистру.');

$modx = new modX(['si_code_sender' => TestSender::class]);
$codes = new AuthCode($modx, ['codeLength' => 6, 'codeAttempts' => 2, 'codeHourlyLimit' => 2, 'codeResendDelay' => 0]);
check($codes->getLength() === 6, 'Длина кода из параметров.');
check((new AuthCode($modx, ['codeLength' => 50]))->getLength() === 10, 'Длина кода не больше 10.');
check(!$codes->hasActive('89990001122'), 'До выпуска активного кода нет.');

check($codes->issue('8 (999) 000-11-22'), 'Код выпущен.');
check(count(TestSender::$sent) === 1 && strlen(TestSender::$sent[0][1]) === 6 && ctype_digit(TestSender::$sent[0][1]), 'Отправщик получил 6 цифр.');
$code = TestSender::$sent[0][1];
check($modx->events[0][0] === 'siOnBeforeSendCode', 'Перед отправкой вызвано siOnBeforeSendCode.');
check($codes->hasActive('+79990001122'), 'Код активен для любой записи номера.');
check(!array_filter($modx->store, fn($row) => strpos($row['data'], $code) !== false), 'Код в si_sessions не хранится открыто.');

check($codes->verify('79990001122', $code), 'Верный код принят без погашения.');
check($codes->verify('79990001122', $code, true), 'Верный код принят с погашением.');
check(!$codes->verify('79990001122', $code) && $codes->getError() === 'si_msg_code_expired_err', 'Погашенный код больше не принимается.');

// Неверный ввод расходует попытки, после последней код сгорает
check($codes->issue('79990001122'), 'Второй код выпущен.');
$code = TestSender::$sent[1][1];
$wrong = str_pad((string)(((int)$code + 1) % 1000000), 6, '0', STR_PAD_LEFT);
check(!$codes->verify('79990001122', $wrong) && $codes->getError() === 'si_msg_code_wrong_err', 'Неверный код — ошибка, попытка списана.');
check(!$codes->verify('79990001122', $wrong) && $codes->getError() === 'si_msg_code_expired_err', 'Последняя попытка сжигает код.');
check(!$codes->verify('79990001122', $code), 'Сгоревший код не принимается даже верным.');

check(!$codes->issue('79990001122') && $codes->getError() === 'si_msg_code_limit_err', 'Лимит отправок в час.');

// Задержка повторной отправки
$delayed = new AuthCode($modx, ['codeResendDelay' => 60]);
check($delayed->issue('user@mail.ru'), 'Код на email выпущен.');
check(!$delayed->issue('USER@mail.ru') && strpos($delayed->getError(), 'si_msg_code_delay_err') === 0, 'Повтор раньше задержки отклонён.');

// Скрытая отправка: учёт как обычно, отправщик не вызывается
$before = count(TestSender::$sent);
check($codes->issue('unknown@mail.ru', false) && count(TestSender::$sent) === $before, 'deliver=false — код не уходит, ответ успешный.');
check($codes->hasActive('unknown@mail.ru'), 'deliver=false — хэш сохранён, ввод проверяется как обычно.');

// Событие подменяет код или отменяет отправку
$modx->eventReturn = ['code' => '424242'];
check($codes->issue('a@b.ru') && end(TestSender::$sent)[1] === '424242' && $codes->verify('a@b.ru', '424242'), 'siOnBeforeSendCode подменяет код.');
$modx->eventReturn = ['error' => 'Запрещено'];
check(!$codes->issue('c@d.ru') && $codes->getError() === 'Запрещено', 'siOnBeforeSendCode отменяет отправку.');
$modx->eventReturn = null;

// Отправщик не найден / не доставил
check(!(new AuthCode(new modX([]), []))->issue('e@f.ru'), 'Без отправщика код не выпускается.');
check(!(new AuthCode(new modX(['si_code_sender' => 'stdClass']), []))->issue('e@f.ru'), 'Класс без интерфейса отклонён.');
TestSender::$fail = true;
check(!$codes->issue('g@h.ru') && $codes->getError() === 'si_msg_code_send_err', 'Отправщик не доставил — ошибка отправки.');
check(!$codes->hasActive('g@h.ru'), 'Недоставленный код не сохраняется.');
TestSender::$fail = false;

check(class_exists(AuthCode::BUILTIN_SENDERS['siEmailCodeSender']), 'Встроенный siEmailCodeSender находится по короткому имени.');

echo "OK authcode\n";
