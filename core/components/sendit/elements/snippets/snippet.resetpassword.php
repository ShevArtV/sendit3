<?php
/**
 * @var \modX $modx
 * @var array $scriptProperties
 */

use SendIt\Auth\CodeGenerator;
use SendIt\Auth\Identification;

$rp = $_GET['rp'] ?? false;
$rt = (string)($_GET['rt'] ?? '');
if ($rp && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
    $corePath = $modx->getOption('core_path', null, MODX_CORE_PATH);
    require_once $corePath . 'components/sendit/vendor/autoload.php';

    $toPls = $scriptProperties['toPls'] ?? false;
    $userdata = Identification::resetPassword(CodeGenerator::base64urlDecode($rp), $modx, $toPls, $rt);

    if (!empty($userdata['extended']['autologin'])) {
        if (Identification::loginWithoutPass($userdata['username'], $modx, $userdata['extended']['autologin'])
            && $userdata['extended']['autologin']['afterLoginRedirectId']
        ) {
            $url = \SendIt\Http\Redirect::url($modx, $userdata['extended']['autologin']['afterLoginRedirectId']);
            if ($url) {
                $modx->sendRedirect($url);
            }
        }
    } else {
        return $userdata;
    }
}
