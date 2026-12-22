## Why

Поручение Тимлида от 22.12.2026 (QW tako, закрытие дыр): в master 3.2.1-pl вошедший пользователь может
через `uid` править чужой профиль и пароль. Требования постановки: перенести из 2.13.0 обязательный вход,
право `save_user` на чужой `uid`, белый список полей; тесты на чужой и свой `uid`; после выпуска обновить
демо `sendit-modx3.art-sites.ru`.

## What Changes

- **BREAKING**: чужой `uid` — только сессия mgr с правом `save_user`, иначе ошибка.
- Без входа — ошибка `si_msg_not_authenticated` вместо молчаливого успеха.
- Параметр пресета `updateFields` — белый список полей; без него служебные поля не пишутся.
- `siOnUserUpdate` получает только записанные поля.
- Версия 3.2.2-pl, changelog.

Не входит: установка на боевые сайты, кабинет покупателя. Пакетные пресеты `dataedit` и `editpass` без
`updateFields`, как в 2.13.0: список полей у каждого сайта свой, иначе поля сайта молча перестали бы сохраняться.

## Capabilities

### New Capabilities
- `profile-update`: правка профиля хуком Identification.

### Modified Capabilities

## Impact

`src/Auth/Identification.php`, `lexicon/ru/default.inc.php`, `tests/updatefields.php`.
