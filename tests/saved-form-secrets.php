<?php
/**
 * №4: снимок полей (поле `fields`, его сохраняет FormItSaveForm) не содержит пароль и служебные
 * антиспам-поля. На старом коде пароль попадал в таблицу форм через этот снимок.
 * Запуск: php tests/saved-form-secrets.php
 */

require_once __DIR__ . '/../core/components/sendit/src/Form/ValidationManager.php';

use SendIt\Form\ValidationManager;

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

$m = new ReflectionMethod(ValidationManager::class, 'stripSecretSnapshot');
$m->setAccessible(true);

$post = [
    'email' => 'a@b.ru', 'fullname' => 'Имя',
    'password' => 'Secret12345', 'password_confirm' => 'Secret12345',
    'confirmpassword' => 'Secret12345', 'specifiedpassword' => 'Secret12345', 'passwordconfirm' => 'Secret12345',
    '_pow_nonce' => '123', '_behavior_signature' => 'abcd', 'isBot' => '0',
];
$out = $m->invoke(null, $post);

foreach (['password', 'password_confirm', 'confirmpassword', 'specifiedpassword', 'passwordconfirm',
          '_pow_nonce', '_behavior_signature', 'isBot'] as $k) {
    check(!array_key_exists($k, $out), "Снимок не должен содержать $k.");
}
check(strpos(json_encode($out), 'Secret12345') === false, 'В снимке не должно быть значения пароля.');
check(($out['email'] ?? null) === 'a@b.ru' && ($out['fullname'] ?? null) === 'Имя', 'Обычные поля в снимке остаются.');

// контракт: resetPassword/activateUser раздают плейсхолдеры через setPlaceholders (а не одним массивом)
$src = file_get_contents(__DIR__ . '/../core/components/sendit/src/Auth/Identification.php');
check(strpos($src, 'setPlaceholders($userData, $toPls)') !== false, 'toPls должен раздаваться через setPlaceholders.');
check(strpos($src, 'setPlaceholder($toPls, $userData)') === false, 'Нет вызова setPlaceholder с массивом.');

echo "OK saved-form-secrets\n";
