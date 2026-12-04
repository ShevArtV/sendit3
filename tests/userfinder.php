<?php

// Юнит-проверка UserFinder без БД: вид значения и полей, порядок полей, правило нескольких пользователей.
class modX
{
    private $options;
    public function __construct(array $options = []) { $this->options = $options; }
    public function getOption($key, $options = null, $default = null, $skipEmpty = false)
    {
        $value = $this->options[$key] ?? $default;
        return ($skipEmpty && $value === '') ? $default : $value;
    }
}

require_once __DIR__ . '/../core/components/sendit/src/Auth/UserFinder.php';

use SendIt\Auth\UserFinder;

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

check(UserFinder::detectType('User@Mail.ru') === 'email', 'Значение с @ — email.');
check(UserFinder::detectType('+7 (999) 000-11-22') === 'phone', 'Номер с маской — телефон.');
check(UserFinder::detectType('89990001122') === 'phone', 'Номер с 8 — телефон.');
check(UserFinder::detectType('ivan_petrov') === 'login', 'Строка без @ и не номер — логин.');
check(UserFinder::detectType('123') === 'login', 'Короткие цифры — логин, а не телефон.');

check(UserFinder::fieldType('email') === 'email', 'Поле email.');
check(UserFinder::fieldType('mobilephone') === 'phone' && UserFinder::fieldType('phone') === 'phone', 'Поля телефонов.');
check(UserFinder::fieldType('username') === 'login', 'Поле username — логин.');

check(UserFinder::phoneDigits('8 (999) 000-11-22') === '79990001122', '8 сводится к 7.');
check(UserFinder::phoneVariants('79990001122') === ['79990001122', '89990001122'], 'Варианты 7 и 8.');
check(UserFinder::phoneVariants('12345') === ['12345'], 'Не российский номер — без вариантов.');

$modx = new modX();
$typed = new UserFinder($modx, ['email', 'phone', 'mobilephone', 'username'], 'typed');
check($typed->candidateFields('a@b.ru') === ['email'], 'typed: email ищется только в email.');
check($typed->candidateFields('+79990001122') === ['phone', 'mobilephone'], 'typed: телефон — в полях телефонов по порядку.');
check($typed->candidateFields('ivan') === ['username'], 'typed: логин — в username.');

$all = new UserFinder($modx, ['username', 'email', 'bad field', 'username'], 'all');
check($all->candidateFields('ivan') === ['username', 'email'], 'all: все поля по порядку, без дублей и мусора.');

$unknown = new UserFinder($modx, ['email'], 'whatever');
check($unknown->candidateFields('ivan') === [], 'Неизвестный режим поиска = typed.');

check(UserFinder::pick([], 'first') === '', 'Никого не нашли.');
check(UserFinder::pick(['ivan'], 'deny') === 'ivan', 'Один пользователь при deny.');
check(UserFinder::pick(['ivan', 'petr'], 'deny') === '', 'Несколько при deny — никого.');
check(UserFinder::pick(['ivan', 'petr'], 'first') === 'ivan', 'Несколько при first — первый.');
check(UserFinder::pick(['ivan', 'petr'], 'garbage') === '', 'Неизвестное правило = deny.');

$fromSetting = UserFinder::fromConfig(new modX(['si_auth_fields' => 'username,email', 'si_auth_field_match' => 'all']), []);
check($fromSetting->candidateFields('x') === ['username', 'email'], 'Поля и режим из настроек.');
$fromPreset = UserFinder::fromConfig(new modX(['si_auth_fields' => 'username,email']), ['authFields' => 'phone', 'authFieldMatch' => 'all']);
check($fromPreset->candidateFields('x') === ['phone'], 'Параметр пресета важнее настройки.');
$defaults = UserFinder::fromConfig(new modX(['si_auth_fields' => '']), []);
check($defaults->candidateFields('+79990001122') === ['phone', 'mobilephone'], 'Пустая настройка — поля по умолчанию.');

echo "OK userfinder\n";
