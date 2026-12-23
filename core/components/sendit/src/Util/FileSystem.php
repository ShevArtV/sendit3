<?php
/**
 * Утилита для работы с файловой системой.
 * Рекурсивное удаление директорий с проверкой allowDirs.
 */

namespace SendIt\Util;

class FileSystem
{
    /**
     * @param string $dir
     * @param \modX $modx
     * @return void
     */
    public static function removeDir(string $dir, \modX $modx, string $base = ''): void
    {
        $allowDirs = $modx->getOption('si_allow_dirs', '', 'uploaded_files');
        $allowDirs = explode(',', $allowDirs);
        $dirParts = explode('/', $dir);

        if (empty(array_intersect($allowDirs, $dirParts))) {
            return;
        }

        // путь обязан лежать строго внутри каталога загрузок: `../` в session_id не даёт выйти наружу
        if ($base !== '') {
            $canonBase = rtrim(self::canonical($base), '/');
            $canonDir = self::canonical($dir);
            if ($canonBase === '' || $canonDir === '' || $canonDir === $canonBase
                || !str_starts_with($canonDir . '/', $canonBase . '/')) {
                return;
            }
        }

        if (!str_ends_with($dir, '/')) {
            $dir .= '/';
        }

        if (!is_dir($dir)) {
            return;
        }

        $objects = scandir($dir);
        foreach ($objects as $object) {
            if ($object === '.' || $object === '..') {
                continue;
            }

            $path = $dir . $object;
            if (is_dir($path) && !is_link($path)) {
                self::removeDir($path, $modx, $base);
            } elseif (file_exists($path)) {
                unlink($path);
            }
        }

        if (file_exists($dir) && is_dir($dir)) {
            rmdir($dir);
        }
    }

    /**
     * Канонизация пути без обращения к ФС: убирает `.`/`..`, не идёт по симлинкам.
     * @param string $path
     * @return string
     */
    public static function canonical(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $absolute = str_starts_with($path, '/');
        $result = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($result);
                continue;
            }
            $result[] = $part;
        }

        return ($absolute ? '/' : '') . implode('/', $result);
    }
}
