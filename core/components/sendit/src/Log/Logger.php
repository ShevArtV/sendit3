<?php
/**
 * Логирование SendIt через mxLogger — единственный приёмник.
 * Включено из коробки (si_debug), минимальный уровень — si_log_level (по умолчанию error).
 * mxLogger не установлен — одно предупреждение в журнал MODX за запрос, дальше тишина.
 *
 * Пример: (new Logger($modx))->write('Путь к пресетам не задан', [], 'error', 'preset');
 */

namespace SendIt\Log;

class Logger
{
    public const TAG = 'sendit';
    public const CHAIN_TAG = 'forms';
    public const LEVELS = [
        'debug' => 10,
        'info' => 20,
        'warning' => 30,
        'error' => 40,
    ];

    private static bool $warned = false;

    private \modX $modx;
    private bool $debug;
    private string $minLevel;
    private ?string $processUid = null;

    public function __construct(\modX $modx, ?bool $debug = null, ?string $minLevel = null)
    {
        $this->modx = $modx;
        $this->debug = $debug ?? (bool)$modx->getOption('si_debug', null, true);
        $this->minLevel = self::normalizeLevel($minLevel ?? (string)$modx->getOption('si_log_level', null, 'error'));
    }

    public static function normalizeLevel(string $level): string
    {
        $level = strtolower($level);
        return isset(self::LEVELS[$level]) ? $level : 'debug';
    }

    public function levelEnabled(string $level): bool
    {
        return self::LEVELS[self::normalizeLevel($level)] >= self::LEVELS[$this->minLevel];
    }

    public function setProcess(?string $uid): void
    {
        $this->processUid = ($uid !== null && $uid !== '') ? $uid : null;
    }

    /**
     * @param string $msg
     * @param array $data
     * @param string $level debug|info|warning|error
     * @param string|array $tags доп. тэг(и) к базовым sendit / forms
     */
    public function write(string $msg, array $data = [], string $level = 'info', string|array $tags = []): void
    {
        if (!$this->debug || !$this->levelEnabled($level)) {
            return;
        }
        $logger = $this->resolve();
        if ($logger === null) {
            return;
        }

        $allTags = [self::TAG, self::CHAIN_TAG];
        foreach ((array)$tags as $tag) {
            $tag = (string)$tag;
            if ($tag !== '' && !in_array($tag, $allTags, true)) {
                $allTags[] = $tag;
            }
        }

        $options = ['skip_classes' => [self::class]];
        if ($this->processUid !== null) {
            $options['process_uid'] = $this->processUid;
        }
        $logger->log($allTags, self::normalizeLevel($level), $msg, $data, $options);
    }

    /**
     * Сервис mxLogger для MODX 3 (регистрируется его bootstrap.php).
     * @return object|null
     */
    private function resolve(): ?object
    {
        $services = $this->modx->services;
        if ($services->has('mxlogger')) {
            $logger = $services->get('mxlogger');
            if (is_object($logger) && method_exists($logger, 'log')) {
                return $logger;
            }
        }
        if (!self::$warned) {
            self::$warned = true;
            $this->modx->log(\modX::LOG_LEVEL_ERROR, '[SendIt] Установите mxLogger или отключите логирование (настройка si_debug).');
        }
        return null;
    }
}
