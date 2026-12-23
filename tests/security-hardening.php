<?php
/**
 * Автотесты усиления безопасности 3.2.3: критичные находки №1 (удаление каталогов),
 * №2 (служебные поля/группы при регистрации), №3 (одноразовый секрет ссылки).
 * Пьюр-логика без рантайма MODX. Запуск: php tests/security-hardening.php
 */

error_reporting(E_ALL & ~E_DEPRECATED);

if (!class_exists('modX')) {
    class modX
    {
        public function getOption($k, $o = null, $d = null) { return $d; }
    }
}

$base = dirname(__DIR__) . '/core/components/sendit/src/';
spl_autoload_register(static function (string $class) use ($base): void {
    if (str_starts_with($class, 'SendIt\\')) {
        $f = $base . str_replace('\\', '/', substr($class, 7)) . '.php';
        if (is_file($f)) {
            require_once $f;
        }
    }
});
// Логгер тянет \modX в сигнатурах — в этих тестах не вызывается, но автозагрузка не должна падать.

use SendIt\Auth\Identification;
use SendIt\Auth\CodeGenerator;
use SendIt\Session\SessionManager;
use SendIt\Util\FileSystem;

$fail = 0;
$check = static function (bool $ok, string $msg) use (&$fail): void {
    if (!$ok) {
        $fail++;
        fwrite(STDERR, "FAIL: $msg\n");
    }
};

/* ── №2: служебные поля не проходят даже через whitelist updateFields/registerFields ── */
$in = ['email' => 'a@b.c', 'fullname' => 'A', 'sudo' => 1, 'active' => 1, 'blocked' => 0, 'groups' => [['usergroup' => 2]], 'primary_group' => 2, 'class_key' => 'x'];
$all = Identification::allowedValues($in, '');
foreach (['sudo', 'active', 'blocked', 'groups', 'primary_group', 'class_key'] as $f) {
    $check(!array_key_exists($f, $all), "allowedValues(пусто) пропустил служебное поле $f");
}
$check(($all['email'] ?? null) === 'a@b.c' && ($all['fullname'] ?? null) === 'A', 'allowedValues потерял обычные поля профиля');

$wl = Identification::allowedValues($in, 'email,sudo,active,groups');
$check(array_key_exists('email', $wl), 'whitelist потерял email');
foreach (['sudo', 'active', 'groups'] as $f) {
    $check(!array_key_exists($f, $wl), "whitelist открыл служебное поле $f (должно быть запрещено всегда)");
}

/* ── №2: extended из формы не задаёт служебные ключи ── */
$ext = Identification::stripServiceExtended([
    'city' => 'NN', 'autologin' => ['x'], 'authenticateContexts' => 'mgr',
    'activate_before' => 1, 'reset_token' => 'h', 'temp_password' => 'p', 'activate_token' => 't',
]);
$check(($ext['city'] ?? null) === 'NN', 'stripServiceExtended потерял пользовательский ключ');
foreach (['autologin', 'authenticateContexts', 'activate_before', 'reset_token', 'temp_password', 'activate_token'] as $k) {
    $check(!array_key_exists($k, $ext), "stripServiceExtended пропустил служебный ключ $k");
}

/* ── №2: usergroupsField — группа из формы только из allowedUsergroups ── */
$mk = static function (array $config, array $values): Identification {
    $hook = new class ($values) {
        public array $fields;
        public function __construct(array $v) { $this->fields = $v; }
        public function getValues(): array { return $this->fields; }
        public function setValue($k, $v) { $this->fields[$k] = $v; }
        public function addError($k, $v) {}
    };
    return new Identification(new modX(), $hook, $config);
};
$ref = new ReflectionMethod(Identification::class, 'resolveRegisterGroups');
$ref->setAccessible(true);

// поле формы задаёт Administrator, allowedUsergroups пуст → форма не принимается,
// назначаются доверенные usergroups пресета (не «совсем без группы»)
$g = $ref->invoke($mk(['usergroupsField' => 'ug', 'usergroups' => 'Users'], ['ug' => 'Administrator']));
$check(array_column($g, 'usergroup') === ['Users'], 'usergroupsField без allowedUsergroups не откатился к доверенным группам: ' . json_encode(array_column($g, 'usergroup')));

// allowedUsergroups=Customers → Administrator отвергнут, Customers принят
$g = $ref->invoke($mk(['usergroupsField' => 'ug', 'allowedUsergroups' => 'Customers'], ['ug' => 'Administrator,Customers']));
$check(array_column($g, 'usergroup') === ['Customers'], 'allowedUsergroups не отфильтровал Administrator: ' . json_encode(array_column($g, 'usergroup')));

// совпадений с белым списком нет → доверенные usergroups пресета
$g = $ref->invoke($mk(['usergroupsField' => 'ug', 'allowedUsergroups' => 'Customers', 'usergroups' => 'Users'], ['ug' => 'Administrator']));
$check(array_column($g, 'usergroup') === ['Users'], 'нет совпадений — не откатился к доверенным: ' . json_encode(array_column($g, 'usergroup')));

// роль и ранг берутся из конфига пресета, а НЕ из присланной строки формы
$g = $ref->invoke($mk(['usergroupsField' => 'ug', 'allowedUsergroups' => 'Customers:2:7'], ['ug' => 'Customers:99:99']));
$check($g === [['usergroup' => 'Customers', 'role' => '2', 'rank' => '7']], 'роль/ранг взяты из формы, а не из пресета: ' . json_encode($g));

// доверенный usergroups пресета применяется всегда
$g = $ref->invoke($mk(['usergroups' => 'Users'], []));
$check(array_column($g, 'usergroup') === ['Users'], 'usergroups пресета не применился');

/* ── замечание 3: порядок хуков — сохранение формы и письма после аутентификации ── */
$ord = \SendIt\Form\FormProcessor::orderHooks('FormItSaveForm,Identification,email');
$check($ord === ['Identification', 'FormItSaveForm', 'email'], 'orderHooks не вынес сохранение/письмо после auth: ' . json_encode($ord));
$ord = \SendIt\Form\FormProcessor::orderHooks('SetUserFields,Identification,FormItSaveForm');
$check(array_search('Identification', $ord) < array_search('FormItSaveForm', $ord), 'Identification не раньше FormItSaveForm');

/* ── №3: одноразовый секрет — hash_equals, пустой/неверный не проходит ── */
$secret = CodeGenerator::secret();
$hash = CodeGenerator::hashSecret($secret);
$check($hash !== $secret && strlen($hash) === 64, 'hashSecret не SHA-256 или равен секрету');
$check(Identification::secretValid($secret, $hash), 'верный секрет отклонён');
$check(!Identification::secretValid('', $hash), 'пустой секрет принят');
$check(!Identification::secretValid('wrong', $hash), 'неверный секрет принят');
$check(!Identification::secretValid($secret, ''), 'секрет принят при отсутствии хеша в профиле');
$check(CodeGenerator::secret() !== CodeGenerator::secret(), 'secret() не случаен');

/* ── №1: формат session_id — `../` и точки отвергаются ── */
foreach (['../../../etc', 'a/b', 'a.b', 'a\\b', str_repeat('x', 200), ''] as $bad) {
    $check(!SessionManager::isValidId($bad), "isValidId принял недопустимый id: '$bad'");
}
foreach (['abcdef0123456789abcd', md5('x'), 'q1w2e3r4t5y6u7i8o9p0', 'sid-1', 'code_' . md5('y')] as $good) {
    $check(SessionManager::isValidId($good), "isValidId отверг корректный id: '$good'");
}

/* ── №1: removeDir не выходит за каталог загрузок ── */
$modxStub = new class extends modX {
    public function getOption($k, $o = null, $d = null) { return $k === 'si_allow_dirs' ? 'uploaded_files' : $d; }
};
$tmp = sys_get_temp_dir() . '/si-rd-' . bin2hex(random_bytes(4));
$up = $tmp . '/assets/uploaded_files';
$victim = $tmp . '/victim';
mkdir($up . '/sess1', 0777, true);
mkdir($victim, 0777, true);
file_put_contents($victim . '/keep.txt', 'x');
file_put_contents($up . '/sess1/f.txt', 'x');

// попытка выхрда через `../` в session_id, base = каталог загрузок
FileSystem::removeDir($up . '/' . '../../victim', $modxStub, $up);
$check(is_dir($victim) && is_file($victim . '/keep.txt'), 'removeDir с base вышел за каталог загрузок и удалил чужое');

// легальное удаление своего каталога сессии работает
FileSystem::removeDir($up . '/sess1', $modxStub, $up);
$check(!is_dir($up . '/sess1'), 'removeDir не удалил собственный каталог сессии');

// уборка
FileSystem::removeDir($up, $modxStub);
@unlink($victim . '/keep.txt'); @rmdir($victim);
@rmdir($tmp . '/assets'); @rmdir($tmp);

if ($fail) {
    fwrite(STDERR, "\n$fail проверок провалено\n");
    exit(1);
}
echo "OK security-hardening (№1,№2,№3)\n";
