## 1. Код

- [x] 1.1 `updateFields`, `allowedValues()`, служебные поля — tests/updatefields.php
- [x] 1.2 `uid` только при mgr + `save_user`, ошибка без входа — tests/updatefields.php

## 2. Проверка

- [x] 2.1 Новый тест падает на 3.2.1 и проходит на 3.2.2
- [x] 2.2 Проверка POST-ами на живом MODX 3 (демо): свой uid, чужой uid, без входа, менеджер

## 3. Релиз

- [x] 3.1 changelog, версия 3.2.2-pl
- [x] 3.2 Сборка, сверка состава zip, тег v3.2.2-pl, pkg-publish, modstore, обновление демо
