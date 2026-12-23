<?php
/**
 * @var \modX $modx
 */

use SendIt\SendIt;
use SendIt\Session\SessionManager;
use SendIt\Session\TokenTtl;

$corePath = $modx->getOption('core_path', null, MODX_CORE_PATH);
require_once $corePath . 'components/sendit/vendor/autoload.php';

$sessionManager = new SessionManager($modx);

// Secure выставляем только по https, иначе кука не уедет на http-стендах.
$secureCookie = ($modx->getOption('server_protocol') === 'https')
    || (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off');

switch ($modx->event->name) {
    case 'OnHandleRequest':
        if (!($_COOKIE['siSession'] ?? '')) {
            $_COOKIE['siSession'] = $sessionManager->generateId();
            $expires = time() + $modx->getOption('si_storage_time', '', 86400);
            setcookie('siSession', $_COOKIE['siSession'], [
                'expires' => $expires,
                'path' => '/',
                'secure' => $secureCookie,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        break;
    case 'OnMODXInit':
        if (!$modx->services->has('scheduler')) {
            $sessionManager->clear();
        }
        break;
    case 'OnManagerPageInit':
    case 'OnWebPageInit':
        $alias = !empty($_REQUEST['q']) ? explode('.', basename($_REQUEST['q'])) : [];
        if (isset($alias[1]) && $alias[1] !== 'html') {
            return;
        }

        $modx->lexicon->load('sendit:default');
        $jsConfigPath = $modx->getOption('si_js_config_path', '', '../configs/modules.inc.js');
        $cookies = !empty($_COOKIE['SendIt']) ? json_decode($_COOKIE['SendIt'], true) : [];

        $powChallenge = bin2hex(random_bytes(16));
        $behaviorKey = bin2hex(random_bytes(16));
        // Токен живёт si_token_ttl, а не одну страницу: новый на каждой странице ломал фоновые
        // запросы, отправленные одновременно с другой загрузкой страницы той же сессии.
        $token = TokenTtl::issue($modx, $sessionManager->get());

        $data = array_merge(TokenTtl::cookieData($modx, $token), [
            'simsgantispam' => $modx->lexicon('si_msg_trusted_err'),
            'sitrusted' => '0',
            'sijsconfigpath' => $jsConfigPath,
            'sipowchallenge' => $powChallenge,
            'sibehaviorkey' => $behaviorKey,
        ]);
        // Лимиты отправки на загрузке страницы НЕ обнуляем — иначе антиспам сбрасывался
        // простой перезагрузкой. Их хранит отдельная запись лимитов (класс siRateLimit).
        $sessionManager->set(array_merge($token, [
            'powChallenge' => $powChallenge,
            'powTimestamp' => time(),
            'behaviorKey' => $behaviorKey,
        ]));

        $data = array_merge($cookies, $data);
        // Кука SendIt читается фронтендом (не HttpOnly), но получает Secure (по https) и SameSite.
        setcookie('SendIt', json_encode($data), [
            'expires' => 0,
            'path' => '/',
            'secure' => $secureCookie,
            'httponly' => false,
            'samesite' => 'Lax',
        ]);

        break;
    case 'OnLoadWebDocument':
        $SendIt = new SendIt($modx);
        $SendIt->loadCssJs();
        break;
}
