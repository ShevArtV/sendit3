<?php
/**
 * Аутентификация, регистрация, обновление профиля, восстановление пароля.
 */

namespace SendIt\Auth;

use SendIt\Log\Logger;

class Identification
{
    private \modX $modx;
    private array $config;
    private object $hook;
    private array $values;

    /**
     * @param \modX $modx
     * @param object $hook
     * @param array $config
     */
    public function __construct(\modX $modx, object $hook, array $config = [])
    {
        $this->modx = $modx;
        $this->config = $config;
        $this->hook = $hook;
        $this->values = $hook->getValues();
    }

    /**
     * @return string
     */
    public function generateUsername(): string
    {
        return 'user_' . time() . '_' . CodeGenerator::generate($this->modx, 'code', 4);
    }

    /**
     * @return bool
     */
    public function register(): bool
    {
        $email = $this->values['email'] ?? '';
        $passwordField = !empty($this->config['passwordField']) ? $this->config['passwordField'] : 'password';
        $usernameField = !empty($this->config['usernameField']) ? $this->config['usernameField'] : 'username';

        if ($usernameField === 'username' && empty($this->values[$usernameField])) {
            $this->values[$usernameField] = $this->generateUsername();
        } else {
            $this->values['username'] = $this->values[$usernameField];
        }

        if (empty($this->values['email'])) {
            $this->values['email'] = ($this->values[$usernameField] ?? time()) . '@' . $this->modx->getOption('http_host');
        }

        $activation = $this->config['activation'] ?? false;
        $moderate = $this->config['moderate'] ?? false;
        $activationResourceId = $this->config['activationResourceId'] ?? $this->modx->getOption('site_start', '', 1);
        $userGroupsField = $this->config['usergroupsField'] ?? '';
        $defaultUserGroups = explode(',', $this->config['usergroups'] ?? '');

        $this->modx->user = $this->modx->getObject(\MODX\Revolution\modUser::class, 1);

        $userGroups = !empty($userGroupsField) && array_key_exists($userGroupsField, $this->values)
            ? $this->values[$userGroupsField]
            : $defaultUserGroups;

        if (is_string($userGroups)) {
            $userGroups = explode(',', $userGroups);
        }

        if (!empty($userGroups)) {
            foreach ($userGroups as $k => $group) {
                $group = explode(':', $group);
                $this->values['groups'][] = [
                    'usergroup' => $group[0],
                    'role' => $group[1] ?? 1,
                    'rank' => $group[2] ?? $k,
                ];
            }
        }

        if (empty($this->values[$passwordField])) {
            $this->values[$passwordField] = CodeGenerator::generate($this->modx, 'pass', 10);
        }

        $this->values['passwordgenmethod'] = 'none';
        $this->values['specifiedpassword'] = $this->values[$passwordField];
        $this->hook->setValue('password', $this->values[$passwordField]);
        $this->hook->setValue('username', $this->values[$usernameField]);
        $this->values['confirmpassword'] = $this->values[$passwordField];
        $this->values['passwordnotifymethod'] = 's';

        if (!$activation) {
            $this->values['active'] = 1;
        }

        if ($moderate) {
            $this->values['blocked'] = 1;
        }

        $extended = !empty($this->values['extended']) ? str_replace('&quot;', '"', $this->values['extended']) : '';
        $extended = $extended ? json_decode($extended, true) : [];

        if ($this->config['autoLogin']) {
            $extended['autologin'] = [
                'rememberme' => $this->config['rememberme'] ?? 1,
                'authenticateContexts' => $this->config['authenticateContexts'] ?? 'web',
                'afterLoginRedirectId' => $this->config['afterLoginRedirectId'] ?? '',
            ];
        }

        $this->values['extended'] = $extended;

        $response = $this->modx->runProcessor('Security/User/Create', $this->values);

        if ($errors = $response->getFieldErrors()) {
            foreach ($errors as $error) {
                $key = $error->getField();
                if ($error->getField() === 'username') {
                    $key = $usernameField;
                }
                if (in_array($error->getField(), ['password', 'specifiedpassword'])) {
                    $key = $passwordField;
                }
                $this->hook->addError($key, $error->getMessage());
            }
            return false;
        }

        $this->modx->user = $this->modx->getObject(\MODX\Revolution\modUser::class, $response->response['object']['id']);

        if ($activation && !empty($email) && !empty($activationResourceId)) {
            $confirmUrl = $this->getConfirmUrl((int)$activationResourceId);
            $this->hook->setValue('confirmUrl', $confirmUrl);
        }

        if ($this->config['autoLogin'] == true && !$activation && !$moderate) {
            return $this->login();
        }

        return true;
    }

    /**
     * @param string $username
     * @param \modX $modx
     * @param array $properties
     * @return bool
     */
    public static function loginWithoutPass(string $username, \modX $modx, array $properties = []): bool
    {
        $lifetime = (int)$modx->getOption('session_cookie_lifetime', null, 0);
        $contexts = !empty($properties['authenticateContexts'])
            ? explode(',', $properties['authenticateContexts'])
            : ['web'];

        $q = $modx->newQuery(\MODX\Revolution\modUser::class);
        $q->leftJoin(\MODX\Revolution\modUserProfile::class, 'Profile');
        $q->select($modx->getSelectColumns(\MODX\Revolution\modUser::class, 'modUser', '', ['id', 'username', 'active']));
        $q->select($modx->getSelectColumns(\MODX\Revolution\modUserProfile::class, 'Profile', '', ['blocked']));
        $q->where(['modUser.username' => $username, 'modUser.active' => 1, 'Profile.blocked' => 0]);
        $user = $modx->getObject(\MODX\Revolution\modUser::class, $q);

        if (!$user) {
            (new Logger($modx))->write('Пользователь не существует, не активирован или заблокирован', ['username' => $username], 'warning', 'auth');
            return false;
        }

        $session_id = session_id();
        foreach ($contexts as $ctx) {
            $user->addSessionContext($ctx);
            $_SESSION['modx.' . $ctx . '.session.cookie.lifetime'] = ($properties['rememberme'] ?? 0) ? $lifetime : 0;
        }
        $modx->user = $user;

        $modx->invokeEvent('OnWebLogin', [
            'user' => $user,
            'attributes' => $properties['rememberme'] ?? 0,
            'lifetime' => $modx->getOption('session_gc_maxlifetime'),
            'loginContext' => $modx->context->key,
            'addContexts' => $properties['authenticateContexts'] ?? '',
            'session_id' => $session_id,
        ]);

        $user = $modx->getObject(\MODX\Revolution\modUser::class, $q);
        $profile = $user->getOne('Profile');
        $extended = $profile->get('extended');
        unset($extended['autologin']);
        $profile->set('extended', $extended);
        $profile->save();

        return true;
    }

    /**
     * @return bool
     */
    public function login(): bool
    {
        $passwordField = !empty($this->config['passwordField']) ? $this->config['passwordField'] : 'password';
        $usernameField = !empty($this->config['usernameField']) ? $this->config['usernameField'] : 'username';
        $errorField = $this->config['errorFieldName'] ?? 'errorLogin';

        if (!($this->values[$usernameField] ?? '') || !($this->values[$passwordField] ?? '')) {
            (new Logger($this->modx))->write('Не заполнен логин или пароль при авторизации', [
                'usernameField' => $usernameField,
                'passwordField' => $passwordField,
            ], 'debug', 'auth');
            $this->hook->addError($errorField, $this->modx->lexicon('si_msg_login_err'));
            return false;
        }

        if (!$username = $this->getUsername($usernameField, $this->values[$usernameField])) {
            $this->hook->addError($errorField, $this->modx->lexicon(self::hideUser($this->modx, $this->config) ? 'si_msg_auth_failed' : 'si_msg_username_err'));
            return false;
        }

        if ($error = $this->authenticate($username, (string)$this->values[$passwordField])) {
            $this->hook->addError($errorField, $error);
            return false;
        }
        return true;
    }

    /**
     * Вход по паролю процессором MODX (его же блокировка по failed_login_attempts).
     * @param string $username
     * @param string $password
     * @return string текст ошибки или пустая строка при успехе
     */
    public function authenticate(string $username, string $password): string
    {
        $c = [
            'login_context' => $this->modx->context->key,
            'add_contexts' => $this->config['authenticateContexts'] ?? '',
            'username' => $username,
            'password' => $password,
            'rememberme' => $this->values['rememberme'] ?? 0,
        ];
        $response = $this->modx->runProcessor('Security/Login', $c);
        if (!$response->isError()) {
            return '';
        }
        // «заблокирован», «не активирован» и т.п. выдают, что аккаунт существует
        return self::hideUser($this->modx, $this->config) ? $this->modx->lexicon('si_msg_auth_failed') : (string)$response->getMessage();
    }

    /**
     * Сообщения не раскрывают, есть ли пользователь: параметр пресета authHideUser важнее настройки si_auth_hide_user.
     * @param \modX $modx
     * @param array $config
     * @return bool
     */
    public static function hideUser(\modX $modx, array $config): bool
    {
        if (isset($config['authHideUser']) && $config['authHideUser'] !== '') {
            return (bool)$config['authHideUser'];
        }
        return (bool)$modx->getOption('si_auth_hide_user', null, true);
    }

    /**
     * Пользователь по одному полю (usernameField пресета); телефон сравнивается цифрами.
     * @param string $key
     * @param mixed $value
     * @return string|false username или пустая строка
     */
    public function getUsername(string $key, mixed $value): string|false
    {
        return (new UserFinder($this->modx, [$key], UserFinder::MATCH_ALL, UserFinder::MULTIPLE_FIRST))->find((string)$value)[0] ?? '';
    }

    /**
     * @param string $className
     * @return string[]
     */
    public function getTableColumns(string $className): array
    {
        $tableName = $this->modx->getTableName($className);
        $tableName = str_replace('`', '\'', $tableName);
        $sql = "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = $tableName";
        $stmt = $this->modx->prepare($sql);
        $stmt->execute();

        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** Служебные поля modUser/modUserProfile: из формы пишутся, только если названы в updateFields. */
    private const SYSTEM_FIELDS = [
        'id', 'internalKey', 'sudo', 'primary_group', 'class_key', 'hash_class', 'salt', 'cachepwd',
        'remote_key', 'remote_data', 'session_stale', 'sessionid', 'createdon',
    ];

    /**
     * Правка своего профиля. Пишутся только поля из updateFields пресета (пусто — все поля формы, кроме служебных).
     * Чужой профиль (поле uid) правит только менеджер с правом save_user; без входа — ошибка.
     * @return bool
     */
    public function update(): bool
    {
        $errorField = $this->config['errorFieldName'] ?? 'errors';
        if (!$this->modx->user->isAuthenticated($this->modx->context->get('key'))) {
            $this->hook->addError($errorField, $this->modx->lexicon('si_msg_not_authenticated'));
            return false;
        }

        $user = $this->modx->user;
        if (!empty($this->values['uid']) && (int)$this->values['uid'] !== (int)$user->get('id')) {
            if (!$this->canEditUsers()) {
                $this->hook->addError($errorField, $this->modx->lexicon('si_msg_uid_denied'));
                return false;
            }
            $user = $this->modx->getObject(\MODX\Revolution\modUser::class, (int)$this->values['uid']);
            if (!$user) {
                $this->hook->addError($errorField, $this->modx->lexicon('si_msg_user_not_found'));
                return false;
            }
        }

        $values = self::allowedValues($this->values, $this->config['updateFields'] ?? '');
        $profile = $user->getOne('Profile');
        $profileData = $profile->toArray();
        if (array_key_exists('extended', $values)) {
            $extended = !empty($values['extended']) ? str_replace('&quot;', '"', $values['extended']) : '';
            $extended = $extended ? json_decode($extended, true) : [];
            $values['extended'] = array_merge($profileData['extended'] ?? [], (array)$extended);
        }
        // пароль сменили вручную — гасим ещё живую ссылку восстановления, иначе она откатит пароль
        if (!empty($values['password'])) {
            $values['extended'] = $values['extended'] ?? ($profileData['extended'] ?? []);
            unset($values['extended']['activate_pass_before'], $values['extended']['temp_password']);
        }
        if (array_key_exists('dob', $values)) {
            $values['dob'] = !empty($values['dob']) ? strtotime($values['dob']) : $profile->get('dob');
        }
        $userData = $user->toArray();
        unset($userData['password'], $userData['cachepwd']);

        $user->fromArray(array_merge($userData, $values));
        $profile->fromArray(array_merge($profileData, $values));
        $user->save();
        $profile->save();

        $this->modx->invokeEvent('siOnUserUpdate', [
            'user' => $user,
            'profile' => $profile,
            'data' => $values,
        ]);
        return true;
    }

    /**
     * @return bool вошёл в админку и может сохранять пользователей
     */
    private function canEditUsers(): bool
    {
        $mgr = $this->modx->user->hasSessionContext('mgr') ? $this->modx->getContext('mgr') : null;
        return $mgr && $mgr->checkPolicy('save_user');
    }

    /**
     * Значения формы, разрешённые к записи в modUser/modUserProfile: uid не пишется никогда.
     * @param array $values
     * @param mixed $fields список через запятую; пусто — все значения, кроме SYSTEM_FIELDS
     * @return array
     */
    public static function allowedValues(array $values, mixed $fields): array
    {
        unset($values['uid']);
        $fields = array_values(array_filter(array_map('trim', explode(',', (string)$fields)), 'strlen'));
        return $fields
            ? array_intersect_key($values, array_flip($fields))
            : array_diff_key($values, array_flip(self::SYSTEM_FIELDS));
    }

    /**
     * @return bool
     */
    public function logout(): bool
    {
        $contexts = $this->config['authenticateContexts'] ?? '';
        $response = $this->modx->runProcessor('Security/Logout', [
            'login_context' => $this->modx->context->key,
            'add_contexts' => $contexts,
        ]);

        if ($response->isError()) {
            $this->hook->addError($this->config['errorFieldName'], $response->getMessage());
            return false;
        }

        return true;
    }

    /**
     * @return bool
     */
    public function forgot(): bool
    {
        $usernameField = $this->config['usernameField'] ?? 'username';
        $username = $this->values[$usernameField];

        if ($usernameField !== 'username') {
            $username = $this->getUsername($usernameField, $this->values[$usernameField]);
        }

        $activationResourceId = $this->config['activationResourceId']
            ?? $this->modx->getOption('site_start', '', 1);
        $user = $this->modx->getObject(\MODX\Revolution\modUser::class, ['username' => $username]);

        if ($user) {
            $profile = $user->getOne('Profile');
            if (!$profile->get('email')) {
                $this->hook->addError($this->config['errorFieldName'], $this->modx->lexicon('si_msg_no_email_err'));
                return false;
            }

            $extended = $profile->get('extended');
            $extended['activate_pass_before'] = time() + ($this->config['activationUrlTime'] ?: 60 * 60 * 3);
            $extended['temp_password'] = CodeGenerator::generate($this->modx);

            if ($this->config['autoLogin']) {
                $extended['autologin'] = [
                    'rememberme' => $this->config['rememberme'] ?? 1,
                    'authenticateContexts' => $this->config['authenticateContexts'] ?? 'web',
                    'afterLoginRedirectId' => $this->config['afterLoginRedirectId'] ?? '',
                ];
            }

            $profile->set('extended', $extended);
            $profile->save();

            $confirmUrl = $this->modx->makeUrl(
                $activationResourceId,
                '',
                'rp=' . CodeGenerator::base64urlEncode($user->get('username')),
                'full'
            );

            $this->hook->setValue('password', $extended['temp_password']);
            $this->hook->setValue('email', $profile->get('email'));
            $this->hook->setValue('confirmUrl', $confirmUrl);
        }

        return true;
    }

    /**
     * @param int $activationResourceId
     * @return string
     */
    public function getConfirmUrl(int $activationResourceId): string
    {
        $profile = $this->modx->user->getOne('Profile');
        $extended = $profile->get('extended');
        $extended['activate_before'] = time() + ($this->config['activationUrlTime'] ?? 60 * 60 * 3);
        $profile->set('extended', $extended);
        $profile->save();

        $args = 'lu=' . CodeGenerator::base64urlEncode($this->modx->user->get('username'));

        return $this->modx->makeUrl($activationResourceId, '', $args, 'full');
    }

    /**
     * @param string $username
     * @param \modX $modx
     * @param string $toPls
     * @return array
     */
    public static function activateUser(string $username, \modX $modx, string $toPls = ''): array
    {
        $userData = [];
        $user = $modx->getObject(\MODX\Revolution\modUser::class, ['username' => $username]);

        if (!$user) {
            return $userData;
        }

        $profile = $user->getOne('Profile');
        $extended = $profile->get('extended');

        if (!$user->get('active') && ($extended['activate_before'] ?? 0) - time() <= 0) {
            $user->remove();
            return $userData;
        }

        $userData = array_merge($profile->toArray(), $user->toArray());

        if (($extended['activate_before'] ?? 0) - time() > 0) {
            $user->set('active', 1);
            $user->save();
            unset($extended['activate_before']);
            $profile->set('extended', $extended);
            $profile->save();
        }

        $modx->invokeEvent('OnUserActivate', [
            'user' => $user,
            'profile' => $profile,
            'data' => $userData,
        ]);

        if ($toPls && $userData) {
            $modx->setPlaceholder($toPls, $userData);
        }

        return $userData;
    }

    /**
     * @param string $username
     * @param \modX $modx
     * @param string $toPls
     * @return array
     */
    public static function resetPassword(string $username, \modX $modx, string $toPls = ''): array
    {
        $user = $modx->getObject(\MODX\Revolution\modUser::class, ['username' => $username]);
        if (!$user) {
            return [];
        }

        $profile = $user->getOne('Profile');
        $extended = $profile->get('extended');
        $password = $extended['temp_password'] ?? '';
        $activateBefore = $extended['activate_pass_before'] ?? 0;

        // срок ссылки истёк: временный пароль больше не нужен, чистим профиль
        if ($activateBefore - time() <= 0) {
            if (isset($extended['activate_pass_before']) || isset($extended['temp_password'])) {
                unset($extended['activate_pass_before'], $extended['temp_password']);
                $profile->set('extended', $extended);
                $profile->save();
            }
            return [];
        }

        if (!$password) {
            return [];
        }

        $user->set('password', $password);
        // пароль не сохранён (например, событие OnUserBeforeSave) — ссылку не гасим, переход можно повторить
        if (!$user->save()) {
            return [];
        }

        // временный пароль остаётся в профиле до истечения срока ссылки:
        // повторный переход (предпросмотр письма, антивирус почты) выставит тот же пароль
        $userData = array_merge($profile->toArray(), $user->toArray());

        if ($toPls && $userData) {
            $modx->setPlaceholder($toPls, $userData);
        }

        return $userData;
    }

    // ========== Deprecated proxies ==========

    /**
     * @deprecated Используйте CodeGenerator::generate($modx, $type, $length)
     */
    public static function generateCode(\modX $modx, string $type = 'pass', int $length = 0): string
    {
        return CodeGenerator::generate($modx, $type, $length);
    }

    /**
     * @deprecated Используйте CodeGenerator::base64urlEncode($str)
     */
    public function base64url_encode(string $str): string
    {
        return CodeGenerator::base64urlEncode($str);
    }

    /**
     * @deprecated Используйте CodeGenerator::base64urlDecode($str)
     */
    public static function base64url_decode(string $str): string
    {
        return CodeGenerator::base64urlDecode($str);
    }
}
