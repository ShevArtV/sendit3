<?php
/**
 * №16: валидаторы userNotExists/userExists не раскрывают существование учётки в режиме
 * si_auth_hide_user (перечисление пользователей через forgot/регистрацию).
 * Запуск: php tests/enum-validators.php
 */

class QueryStub
{
    public $stmt;
    public function __construct(array $rows) { $this->stmt = new StmtStub($rows); }
    public function leftJoin(...$a) { return $this; }
    public function select(...$a) { return $this; }
    public function where(...$a) { return $this; }
    public function prepare() { return true; }
}

class StmtStub
{
    private array $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function execute() { return true; }
    public function fetchAll($mode = 0) { return $this->rows; }
}

class UserStub
{
    public function get($k) { return 7; }
}

class modX
{
    public UserStub $user;
    public array $rows = [];
    private array $options;
    public function __construct(array $options = []) { $this->options = $options; $this->user = new UserStub(); }
    public function getOption($key, $options = null, $default = null) { return $this->options[$key] ?? $default; }
    public function newQuery($class) { return new QueryStub($this->rows); }
    public function getSelectColumns(...$a) { return []; }
}

class ValidatorStub
{
    public array $errors = [];
    public function addError($key, $msg) { $this->errors[$key] = $msg; }
}

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

require_once __DIR__ . '/../core/components/sendit/src/Auth/Identification.php';
require_once __DIR__ . '/../core/components/sendit/src/Auth/ExistingAccount.php';

$dir = __DIR__ . '/../core/components/sendit/elements/snippets/validators/';

$runValidator = static function (string $file, array $rows, array $options, array $scriptProperties): ValidatorStub {
    $modx = new modX($options);
    $modx->rows = $rows;
    $validator = new ValidatorStub();
    $key = 'email';
    $value = 'user@mail.ru';
    $param = 'email';
    require $file;
    return $validator;
};

/* ── userNotExists: пользователь НЕ найден ── */
// hide=1 (по умолчанию): не сообщаем, что пользователя нет — единый ответ даёт forgot.
$v = $runValidator($dir . 'validator.usernotexists.php', [], ['si_auth_hide_user' => true], []);
check(empty($v->errors), 'userNotExists + hide: отсутствие пользователя не раскрывается.');

// hide=0: сайт осознанно раскрывает — ошибка «не найден».
$v = $runValidator($dir . 'validator.usernotexists.php', [], ['si_auth_hide_user' => false], []);
check(isset($v->errors['email']), 'userNotExists + hide=0: сообщение «не найден» возвращается.');

// Параметр пресета authHideUser важнее настройки.
$v = $runValidator($dir . 'validator.usernotexists.php', [], ['si_auth_hide_user' => false], ['authHideUser' => '1']);
check(empty($v->errors), 'userNotExists: authHideUser пресета включает скрытие.');

/* ── userExists: пользователь найден (дубликат при регистрации) ── */
// Блокируем всегда, но в hide-режиме сообщение нейтральное.
$v = $runValidator($dir . 'validator.userexists.php', [[5]], ['si_auth_hide_user' => true], []);
check(isset($v->errors['email']), 'userExists: дубликат блокируется.');
check($v->errors['email'] === 'Проверьте правильность введённых данных.', 'userExists + hide: сообщение не подтверждает существование.');

$v = $runValidator($dir . 'validator.userexists.php', [[5]], ['si_auth_hide_user' => false], []);
check($v->errors['email'] === 'Пользователь уже существует.', 'userExists + hide=0: прежнее сообщение.');

/* ── userExists в регистрации с письмом активации: занятость почты не показывается ── */
$register = ['method' => 'register', 'activation' => 1, 'fiarTpl' => 'siActivateEmail',
    'hooks' => 'Identification,FormItSaveForm,FormItAutoResponder', 'email.vTextUserExists' => 'Почта занята.'];
$v = $runValidator($dir . 'validator.userexists.php', [[5]], ['si_auth_hide_user' => true], $register);
check(empty($v->errors), 'userExists: регистрация с письмом не сообщает о занятой почте.');
$v = $runValidator($dir . 'validator.userexists.php', [[5]], ['si_auth_hide_user' => false], $register);
check(isset($v->errors['email']), 'userExists + hide=0: сайт осознанно показывает ошибку.');
$v = $runValidator($dir . 'validator.userexists.php', [[5]], ['si_auth_hide_user' => true], ['activation' => 0] + $register);
check(isset($v->errors['email']), 'userExists: без активации дубликат блокируется.');

echo "OK enum-validators\n";
