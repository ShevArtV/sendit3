<?php
/**
 * @var \modX $modx
 * @var object $validator
 * @var string $key
 * @var mixed $value
 * @var string $param
 * @var array $scriptProperties
 */

$param = $param ?: 'email';
$prefixes = [
    'username' => 'modUser.',
    'email' => 'Profile.',
    'phone' => 'Profile.',
    'mobilephone' => 'Profile.',
];
$keyName = ($prefixes[$param] ?? '') . $param;
$q = $modx->newQuery(\MODX\Revolution\modUser::class);
$q->leftJoin(\MODX\Revolution\modUserProfile::class, 'Profile');
$q->select($modx->getSelectColumns(\MODX\Revolution\modUser::class, 'modUser', '', ['id']));
$q->where([$keyName => $value, 'modUser.id:!=' => $modx->user->get('id')]);
$userId = [];
if ($q->prepare() && $q->stmt->execute()) {
    $userId = $q->stmt->fetchAll(\PDO::FETCH_COLUMN);
}

// Дубликат при регистрации блокируем всегда, но в режиме «не раскрывать учётку» сообщение
// нейтральное — оно не подтверждает, что такой пользователь уже есть.
$hide = isset($scriptProperties['authHideUser']) && $scriptProperties['authHideUser'] !== ''
    ? (bool)$scriptProperties['authHideUser']
    : (bool)$modx->getOption('si_auth_hide_user', null, true);

if (!empty($userId)) {
    $default = $hide ? 'Проверьте правильность введённых данных.' : 'Пользователь уже существует.';
    $msg = $scriptProperties[$key . '.vTextUserExists'] ?? $default;
    $validator->addError($key, $msg);
}
return true;
