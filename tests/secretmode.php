<?php

// Юнит-проверка SecretMode: код или пароль в общем поле.
require_once __DIR__ . '/../core/components/sendit/src/Auth/SecretMode.php';

use SendIt\Auth\SecretMode;

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

check(SecretMode::detect('auto', '1234', 4, true) === 'code', 'auto: цифры длины кода при активном коде — код.');
check(SecretMode::detect('auto', ' 1234 ', 4, true) === 'code', 'auto: пробелы по краям не мешают.');
check(SecretMode::detect('auto', '1234', 4, false) === 'password', 'auto: код не запрашивали — пароль.');
check(SecretMode::detect('auto', '12345', 4, true) === 'password', 'auto: другая длина — пароль.');
check(SecretMode::detect('auto', '12a4', 4, true) === 'password', 'auto: не только цифры — пароль.');
check(SecretMode::detect('', '1234', 4, true) === 'code', 'Пустой режим = auto.');
check(SecretMode::detect('code', 'secret', 4, false) === 'code', 'code: всегда код.');
check(SecretMode::detect('password', '1234', 4, true) === 'password', 'password: всегда пароль.');
check(SecretMode::detect('both', 'secret', 4, true) === 'both', 'both: при активном коде — сначала код.');
check(SecretMode::detect('both', '1234', 4, false) === 'password', 'both: без кода — сразу пароль.');

echo "OK secretmode\n";
