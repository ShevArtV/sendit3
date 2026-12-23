<?php
/**
 * CRUD операции с таблицей si_sessions.
 * Очистка просроченных сессий, генерация ID.
 */

namespace SendIt\Session;

use SendIt\Log\Logger;
use SendIt\Util\FileSystem;

class SessionManager
{
    private \modX $modx;

    public function __construct(\modX $modx)
    {
        $this->modx = $modx;
        $this->ensurePackage();
    }

    private function ensurePackage(): void
    {
        if (!isset($this->modx->packages['sendit'])) {
            $corePath = $this->modx->getOption('core_path', null, MODX_CORE_PATH);
            $this->modx->addPackage('sendit', $corePath . 'components/sendit/model/');
        }
    }

    /**
     * @param array $values
     * @param string $sessionId
     * @param string $className
     * @return void
     */
    public function set(array $values = [], string $sessionId = '', string $className = 'SendIt'): void
    {
        $sessionId = $sessionId ?: ($_COOKIE['siSession'] ?? '');
        if (!$sessionId || !self::isValidId($sessionId)) {
            return;
        }

        $session = $this->modx->getObject('siSession', [
            'session_id' => $sessionId,
            'class_name' => $className,
        ]);

        if (!$session) {
            $session = $this->modx->newObject('siSession');
        }

        if (!$session) {
            (new Logger($this->modx))->write('Таблица si_sessions не найдена', [], 'error', 'session');
            return;
        }

        $item = $session->get('data') ? json_decode($session->get('data'), true) : [];
        $item = array_merge($item, $values);

        $session->fromArray([
            'session_id' => $sessionId,
            'data' => $item ? json_encode($item) : '',
            'class_name' => $className,
            'createdon' => time(),
        ]);
        $session->save();
    }

    /**
     * @param string $sessionId
     * @param string $className
     * @return array
     */
    public function get(string $sessionId = '', string $className = 'SendIt'): array
    {
        $sessionId = $sessionId ?: ($_COOKIE['siSession'] ?? '');
        if (!$sessionId) {
            return [];
        }

        $session = $this->modx->getObject('siSession', [
            'session_id' => $sessionId,
            'class_name' => $className,
        ]);

        if (!$session) {
            return [];
        }

        $sessionData = $session->get('data') ? json_decode($session->get('data'), true) : [];
        $sessionData['session_id'] = $sessionId;

        return $sessionData;
    }

    /**
     * @param string $className
     * @return void
     */
    public function clear(string $className = 'SendIt'): void
    {
        $assetsPath = $this->modx->getOption('assets_path', null, '');
        $uploaddir = $this->modx->getOption('si_uploaddir', '', '[[+assetsUrl]]components/sendit/uploaded_files/');
        $uploaddir = str_replace('[[+assetsUrl]]', $assetsPath, $uploaddir);
        $storageTime = $this->modx->getOption('si_storage_time', '', 86400);
        $max = date('Y-m-d H:i:s', time() - $storageTime);

        $sessions = $this->modx->getIterator('siSession', [
            'class_name' => $className,
            'createdon:<' => $max,
        ]);

        foreach ($sessions as $session) {
            $sessionId = (string)$session->get('session_id');
            // файлы удаляем только для записей корректного вида; недопустимый id — чистим лишь строку
            if ($className === 'SendIt' && self::isValidId($sessionId)) {
                FileSystem::removeDir($uploaddir . $sessionId, $this->modx, $uploaddir);
            }
            $session->remove();
        }

        // Служебные записи лимитов (антиспам по IP/сессии) чистим вместе с основными сессиями.
        if ($className === 'SendIt') {
            $this->modx->removeCollection('siSession', [
                'class_name' => 'siRateLimit',
                'createdon:<' => $max,
            ]);
        }
    }

    /**
     * Допустимый session_id/ключ сессии: буквы, цифры, запятая, дефис, подчёркивание
     * (PHP session_id, md5 при si_use_custom_session_id, внутренние ключи вида `code_<md5>`),
     * но без `/`, `.`, `\` — путь `../` в каталог загрузок не выйдет.
     * @param string $id
     * @return bool
     */
    public static function isValidId(string $id): bool
    {
        return (bool)preg_match('/^[A-Za-z0-9,_\-]{1,128}$/', $id);
    }

    /**
     * @return string
     */
    public function generateId(): string
    {
        if ($this->modx->getOption('si_use_custom_session_id', '', false)) {
            // Идентификатор сессии всегда криптослучайный: по нему нельзя предсказать чужой.
            return bin2hex(random_bytes(16));
        }

        return session_id();
    }
}
