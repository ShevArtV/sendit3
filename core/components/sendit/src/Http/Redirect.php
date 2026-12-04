<?php
/**
 * Адрес перехода после отправки формы: redirectTo / afterLoginRedirectId.
 * cabinet — страница из настройки si_cabinet_page_id, число — ID ресурса, строка — готовый URL.
 */

namespace SendIt\Http;

class Redirect
{
    public const CABINET = 'cabinet';

    /**
     * @param \modX $modx
     * @param mixed $target
     * @return string пустая строка — переход не нужен
     */
    public static function url(\modX $modx, $target): string
    {
        $target = trim((string)$target);
        if ($target === self::CABINET) {
            $target = (string)(int)$modx->getOption('si_cabinet_page_id', null, 0);
        }
        if ($target === '' || $target === '0') {
            return '';
        }
        if (ctype_digit($target)) {
            return (string)$modx->makeUrl((int)$target, '', '', 'full');
        }
        return $target;
    }
}
