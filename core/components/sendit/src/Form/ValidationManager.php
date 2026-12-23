<?php
/**
 * Парсинг и настройка правил валидации.
 * Санитизация POST-данных, управление кастомными валидаторами.
 * Подготовка файлов для email.
 */

namespace SendIt\Form;

use SendIt\Security\Sanitizer;
use SendIt\Upload\PathGuard;

class ValidationManager
{
    private \modX $modx;

    /** @var string[] */
    private array $defaultValidators = [
        'blank', 'required', 'password_confirm', 'email',
        'minLength', 'maxLength', 'minValue', 'maxValue',
        'contains', 'strip', 'stripTags', 'allowTags',
        'isNumber', 'allowSpecialChars', 'isDate', 'regexp', 'checkbox',
    ];

    public function __construct(\modX $modx)
    {
        $this->modx = $modx;
    }

    /**
     * @param string $validate
     * @return array<string, array<int, string>>
     */
    public function parseValidation(string $validate = ''): array
    {
        $output = [];
        if (!$validate) {
            return $output;
        }

        $validate = str_replace(["\r", "\n", ', '], ['', '', ','], $validate);
        $validates = explode(',', $validate);

        foreach ($validates as $v) {
            $v = trim($v);
            $items = explode(':', $v);
            $key = $items[0];
            unset($items[0]);
            $output[$key] = $items;
        }

        return $output;
    }

    /**
     * @param array<string, array<int, string>> $validates
     * @return string
     */
    public function serializeValidation(array $validates): string
    {
        $output = [];
        foreach ($validates as $fieldName => $validators) {
            $output[] = $fieldName . ':' . implode(':', $validators);
        }

        return implode(',', $output);
    }

    /**
     * Пресеты аутентификации/регистрации/кода/правки профиля: в них строгий режим обязателен
     * всегда, независимо от strictValidation — валидатор нельзя снять пропуском поля.
     */
    private const STRICT_HOOKS = ['Identification', 'siCodeIdentification', 'siLogin', 'SetUserFields'];

    /**
     * Валидаторы пароля/кода: их нельзя терять при отсутствии поля даже в частичной правке
     * профиля (на пустом значении они не срабатывают, но смену пароля без подтверждения ловят).
     */
    private const SECRET_VALIDATORS = [
        'checkPassLength', 'passwordConfirm', 'password_confirm', 'CheckCode', 'siCheckCode', 'minLength',
    ];

    /**
     * Снимать валидаторы отсутствующего поля — поведение по умолчанию (один пресет на разные формы).
     * Строгий режим (параметр strictValidation=1 или пресет с хуком аутентификации) оставляет
     * валидаторы и подставляет пустое значение, чтобы обязательность, длина/подтверждение пароля и
     * проверка кода срабатывали серверно. Частичная правка профиля (метод update) не требует
     * неизменяемых полей, но валидаторы пароля сохраняет.
     *
     * @param array $validates
     * @param array $params
     * @return void
     */
    public function prepareValidation(array &$validates, array &$params): void
    {
        $allValidators = [];
        $hooks = array_map('trim', explode(',', (string)($params['hooks'] ?? '')));
        $strict = !empty($params['strictValidation']) || (bool)array_intersect(self::STRICT_HOOKS, $hooks);
        $partialEdit = ($params['method'] ?? '') === 'update';

        foreach ($validates as $fieldName => &$validators) {
            $allValidators = array_merge($allValidators, $validators);

            if (!isset($_POST[$fieldName]) && !in_array('checkbox', $validators)) {
                if ($strict && $this->mustKeepValidators($validators, $partialEdit)) {
                    // валидаторы остаются, значение пустое — required/код/пароль проверятся серверно
                    $_POST[$fieldName] = '';
                } else {
                    unset($validates[$fieldName]);
                }
            }

            $k = array_search('checkbox', $validators);
            if ($k !== false) {
                unset($validators[$k]);
                if (!isset($_POST[$fieldName])) {
                    $_POST[$fieldName] = '';
                }
            }
        }
        unset($validators);

        $custom = $this->detectCustomValidators(array_unique($allValidators));
        if ($custom) {
            $params['customValidators'] = $custom;
        }
    }

    /**
     * Оставлять ли валидаторы отсутствующего поля в строгом режиме.
     * @param array $validators
     * @param bool $partialEdit частичная правка профиля (required на неизменяемые поля не требуется)
     * @return bool
     */
    private function mustKeepValidators(array $validators, bool $partialEdit): bool
    {
        $names = array_map(static fn ($v) => explode('=', (string)$v)[0], $validators);
        if (array_intersect(self::SECRET_VALIDATORS, $names)) {
            return true;
        }
        return !$partialEdit && in_array('required', $names, true);
    }

    /**
     * @param array $validates
     * @param object $sendIt
     * @return void
     */
    public function sanitizePost(array &$validates, object $sendIt): void
    {
        // Ключи с модификатором вида `поле:allowTags` (FormIt разбирает имя по ':') отключают
        // экранирование чужого валидатора. Пропускаем только поля, объявленные в validate пресета;
        // остальные ключи с ':' отбрасываем до передачи в FormIt.
        foreach (array_keys($_POST) as $k) {
            if (is_string($k) && strpos($k, ':') !== false && !isset($validates[$k])) {
                unset($_POST[$k]);
            }
        }

        foreach ($_POST as $k => $v) {
            $this->processValue($v, $k, $validates, $sendIt);
            if (is_array($v)) {
                $_POST[$k] = json_encode($v);
            }
        }

        $_POST['fields'] = json_encode(self::stripSecretSnapshot($_POST));
    }

    /**
     * Снимок полей (поле `fields`) сохраняет FormItSaveForm в БД и отдаётся фронту для восстановления.
     * Пароль и служебные антиспам-поля в него попадать не должны — иначе пароль уедет в таблицу форм
     * даже со старым пресетом/чанком сайта.
     * @param array $post
     * @return array
     */
    private static function stripSecretSnapshot(array $post): array
    {
        $secret = [
            'password', 'password_confirm', 'confirmpassword', 'specifiedpassword', 'passwordconfirm',
            '_pow_nonce', '_behavior_signature', 'isBot',
        ];
        foreach ($secret as $k) {
            unset($post[$k]);
        }

        return $post;
    }

    /**
     * @param array $params
     * @return void
     */
    public function setFieldsAliases(array $params): void
    {
        if (empty($params['fieldNames'])) {
            return;
        }

        $fields = explode(',', $params['fieldNames']);
        $result = [];
        foreach ($fields as $field) {
            $f = explode('==', trim($field));
            if (!isset($f[1])) {
                continue;
            }
            $result[$f[0]] = $f[1];
        }

        $_POST['fieldsAliases'] = json_encode($result, JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param array $params
     * @param array $session
     * @param string $uploaddir
     * @return void
     */
    public function attachFiles(array $params, array $session, string $uploaddir): void
    {
        if (empty($params['attachFilesToEmail']) || empty($params['allowFiles'])) {
            return;
        }

        $fileList = $_POST[$params['allowFiles']] ?? '';
        $fieldKey = $params['attachFilesToEmail'];

        $fileList = is_string($fileList) ? explode(',', $fileList) : (array)$fileList;
        if (empty($fileList)) {
            return;
        }
        $_FILES[$fieldKey] = [
            'name' => [],
            'type' => [],
            'tmp_name' => [],
            'error' => [],
            'size' => [],
        ];

        $sessionDirectory = PathGuard::sessionDirectory($uploaddir, $session);
        if ($sessionDirectory === '') {
            return;
        }

        foreach ($fileList as $path) {
            $fullpath = PathGuard::resolve($sessionDirectory, str_replace('\\', '/', trim((string)$path)));
            if ($fullpath === '' || !is_file($fullpath)) {
                continue;
            }
            $_FILES[$fieldKey]['name'][] = basename($fullpath);
            $_FILES[$fieldKey]['type'][] = filetype($fullpath);
            $_FILES[$fieldKey]['tmp_name'][] = $fullpath;
            $_FILES[$fieldKey]['error'][] = 0;
            $_FILES[$fieldKey]['size'][] = filesize($fullpath);
        }
    }

    /**
     * @param string[] $allValidators
     * @return string
     */
    private function detectCustomValidators(array $allValidators): string
    {
        $custom = [];
        foreach ($allValidators as $validator) {
            $items = explode('=', $validator);
            if (!in_array($items[0], $this->defaultValidators)) {
                $custom[] = $items[0];
            }
        }

        return implode(',', array_unique($custom));
    }

    /**
     * @param mixed $value
     * @param string $key
     * @param array $validates
     * @param object $sendIt
     * @return void
     */
    private function processValue(mixed $value, string $key, array &$validates, object $sendIt): void
    {
        if ($key === 'fields') {
            return;
        }

        if (!is_array($value)) {
            if (Sanitizer::isSqlInjection($value)) {
                $sendIt->markSqlInjection($key);
            }
            $sendIt->newValue = Sanitizer::process($value);

            $this->modx->invokeEvent('senditOnSetValue', [
                'key' => $key,
                'value' => $value,
                'SendIt' => $sendIt,
            ]);

            $_POST[$key] = $sendIt->newValue;
            $k = preg_replace('/\[\d*?\]/', '[*]', $key);
            if (!empty($validates[$k]) && !isset($validates[$key])) {
                $validates[$key] = $validates[$k];
            }
        } else {
            $_POST[$key . '[]'] = implode(', ', $value);
            foreach ($value as $k => $v) {
                $this->processValue($v, $key . '[' . $k . ']', $validates, $sendIt);
            }
        }
    }
}
