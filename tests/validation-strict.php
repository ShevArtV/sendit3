<?php
/**
 * №5: ValidationManager::prepareValidation — строгий режим не снимает обязательность/пароль/код
 * пропуском поля. №7: sanitizePost отбрасывает ключи POST с модификатором `поле:allowTags`.
 * Запуск: php tests/validation-strict.php
 */

class modX
{
    public array $events = [];
    public function getOption($key, $options = null, $default = null) { return $default; }
    public function invokeEvent($name, $params = []) { $this->events[] = $name; }
}

require_once __DIR__ . '/../core/components/sendit/src/Security/Sanitizer.php';
require_once __DIR__ . '/../core/components/sendit/src/Upload/PathGuard.php';
require_once __DIR__ . '/../core/components/sendit/src/Form/ValidationManager.php';

use SendIt\Form\ValidationManager;

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

$modx = new modX();
$manager = new ValidationManager($modx);

/* ── №5: обычная форма (без strict) — отсутствующее поле снимает валидаторы (как было) ── */
$_POST = [];
$validates = $manager->parseValidation('name:required');
$params = ['hooks' => '', 'method' => ''];
$manager->prepareValidation($validates, $params);
check(!isset($validates['name']), 'Обычная форма: отсутствующее поле снимает валидаторы (поведение по умолчанию).');

/* ── №5: strictValidation=1 — required остаётся, значение подставляется пустым ── */
$_POST = [];
$validates = $manager->parseValidation('name:required,email:email:required');
$params = ['hooks' => '', 'method' => '', 'strictValidation' => 1];
$manager->prepareValidation($validates, $params);
check(isset($validates['name']) && in_array('required', $validates['name']), 'strict: required отсутствующего поля не снимается.');
check(($_POST['name'] ?? null) === '', 'strict: отсутствующему обязательному полю подставляется пустое значение.');

/* ── №5: пресет с хуком аутентификации — строгий режим всегда, даже без параметра ── */
$_POST = ['phone' => '79990001122']; // код не прислан
$validates = $manager->parseValidation('phone:required,code:required:siCheckCode');
$params = ['hooks' => 'siCodeIdentification', 'method' => 'login'];
$manager->prepareValidation($validates, $params);
check(isset($validates['code']) && in_array('siCheckCode', $validates['code']), 'auth-пресет: проверка кода не снимается пропуском поля.');
check(($_POST['code'] ?? null) === '', 'auth-пресет: отсутствующему коду подставляется пустое значение (проверка провалится).');

/* ── №5: пресет register-типа — подтверждение пароля не обойти пропуском поля ── */
$_POST = ['email' => 'a@b.c', 'password' => 'secret123']; // password_confirm не прислан
$validates = $manager->parseValidation('email:required,password:checkPassLength=^8^,password_confirm:passwordConfirm=^password^');
$params = ['hooks' => 'Identification', 'method' => 'register'];
$manager->prepareValidation($validates, $params);
check(isset($validates['password_confirm']), 'register: passwordConfirm не снимается пропуском поля.');
check(($_POST['password_confirm'] ?? null) === '', 'register: отсутствующему подтверждению подставляется пустое значение.');

/* ── №5: частичная правка профиля — неизменяемые поля не требуются, но пароль-подтверждение остаётся ── */
$_POST = ['phone' => '79990001122']; // email (required) не прислан — поле не меняется
$validates = $manager->parseValidation('email:required:email,password_confirm:password_confirm=^password^');
$params = ['hooks' => 'Identification', 'method' => 'update'];
$manager->prepareValidation($validates, $params);
check(!isset($validates['email']), 'Частичная правка: неизменяемое обязательное поле не требуется.');
check(isset($validates['password_confirm']), 'Частичная правка: валидатор подтверждения пароля сохраняется.');

/* ── чекбокс по-прежнему обрабатывается (пустое значение для required) ── */
$_POST = [];
$validates = $manager->parseValidation('politics:checkbox:required');
$params = ['hooks' => '', 'method' => ''];
$manager->prepareValidation($validates, $params);
check(($_POST['politics'] ?? null) === '', 'Чекбокс: отсутствующему полю подставляется пустое значение.');

/* ── №7: ключ `поле:allowTags` вне validate пресета отбрасывается ── */
$sendIt = new class {
    public mixed $newValue = null;
    public function markSqlInjection($k) {}
};
$_POST = [
    'name' => 'Ivan',
    'comment:allowTags' => '<script>alert(1)</script>',
    'email:allowSpecialChars' => '"><img>',
];
$validates = $manager->parseValidation('name:required,email:required');
$manager->sanitizePost($validates, $sendIt);
check(!array_key_exists('comment:allowTags', $_POST), '№7: необъявленный ключ с модификатором :allowTags отброшен.');
check(!array_key_exists('email:allowSpecialChars', $_POST), '№7: необъявленный ключ с :allowSpecialChars отброшен.');
check(($_POST['name'] ?? null) === 'Ivan', '№7: обычное поле сохранено.');

$_POST = [];
echo "OK validation-strict\n";
