<?php
/**
 * Обработка формы, интеграция с FormIt.
 * Rate-limiting (пауза между отправками, лимит на сессию).
 */

namespace SendIt\Form;

use SendIt\Http\Redirect;
use SendIt\Http\Response;
use SendIt\Security\RateLimit;
use SendIt\Session\SessionManager;

class FormProcessor
{
    private \modX $modx;
    private object $parser;
    private Response $response;
    private SessionManager $sessionManager;

    public function __construct(\modX $modx, object $parser, Response $response)
    {
        $this->modx = $modx;
        $this->parser = $parser;
        $this->response = $response;
    }

    /**
     * @param SessionManager $sessionManager
     * @return void
     */
    public function setSessionManager(SessionManager $sessionManager): void
    {
        $this->sessionManager = $sessionManager;
    }

    /**
     * @param array $config
     * @return array|string
     */
    public function process(array $config)
    {
        $params = $config['params'];
        $hooks = $config['hooks'];
        $session = $config['session'];
        $formName = $config['formName'];
        // Лимит привязываем к имени пресета (проверяется сервером), а не к formName из заголовка:
        // сменой formName квоту не обнулить. Пустой пресет — на formName как запасной ключ.
        $limitKey = (string)($config['presetName'] ?? '') ?: $formName;
        $sendIt = $config['sendIt'] ?? null;

        // Нормализуем порядок: хуки сохранения формы и писем идут после хуков аутентификации,
        // поэтому секретные поля (пароль) снимаются до сохранения при любом порядке в пресете сайта.
        $hooks = self::orderHooks($hooks);
        $params['hooks'] = implode(',', $hooks);

        $result = $this->checkPossibilityWork($params, $hooks, $session, $limitKey);

        $this->modx->invokeEvent('OnCheckPossibilityWork', [
            'formName' => $formName,
            'result' => $result,
        ]);

        $eventResponse = isset($this->modx->event->returnedValues)
            && !empty($this->modx->event->returnedValues['result'])
            ? $this->modx->event->returnedValues['result']
            : '';

        if (!empty($eventResponse)) {
            $result = $eventResponse;
        }

        if (!$result['success']) {
            return $result;
        }

        $rateLimit = in_array('FormItAutoResponder', $hooks) || !empty($params['antispam'])
            ? $this->rateLimit($params, $hooks, $session)
            : null;
        $rateLimit?->hit($limitKey);

        $snippet = !empty($params['snippet']) ? $params['snippet'] : 'FormIt';

        if ($snippet !== 'FormIt') {
            if (!empty($params['validate'])) {
                $this->runSnippet('FormIt', $params);
                $result = $this->handleFormIt($params);
                if (!$result['success']) {
                    $rateLimit?->refund($limitKey);
                    return $this->response->error($result['message'], $result['data']);
                }
            }
            $params['SendIt'] = $sendIt;
            return $this->runSnippet($snippet, $params);
        }

        $this->runSnippet('FormIt', $params);
        $result = $this->handleFormIt($params);
        if (!$result['success']) {
            $rateLimit?->refund($limitKey);
        }
        $status = $result['success'] ? 'success' : 'error';

        return $this->response->$status($result['message'], $result['data']);
    }

    /**
     * @param string $snippet
     * @param array $params
     * @return mixed
     */
    private function runSnippet(string $snippet, array $params): mixed
    {
        return $this->parser->runSnippet($snippet, $params);
    }

    /**
     * @param array $params
     * @return array
     */
    private function handleFormIt(array $params): array
    {
        $plPrefix = ($params['placeholderPrefix'] ?? 'fi.') . 'error.';
        $data = [];

        foreach ($this->modx->placeholders as $pls => $v) {
            if (!str_contains($pls, $plPrefix)) {
                continue;
            }
            $v = strip_tags(trim($v));
            preg_match('/[^\s]/', $v, $matches);
            if (empty($matches)) {
                continue;
            }
            if ($k = str_replace($plPrefix, '', $pls)) {
                $data['errors'][$k] = $v;
            }
        }

        $params['aliases'] = [];
        if (!empty($params['fieldNames'])) {
            $fields = explode(',', $params['fieldNames']);
            foreach ($fields as $field) {
                $items = explode('==', $field);
                $params['aliases'][$items[0]] = $items[1];
            }
        }

        if (!empty($data['errors'])) {
            return [
                'success' => false,
                'message' => $params['validationErrorMessage'] ?? '',
                'data' => $data,
            ];
        }

        $data['redirectTimeout'] = $params['redirectTimeout'] ?? 2000;
        $data['redirectUrl'] = Redirect::url($this->modx, $params['redirectTo'] ?? '');
        if (!$data['redirectUrl'] && !empty($params['reloadPage'])) {
            $data['redirectUrl'] = $_SERVER['HTTP_REFERER'] ?? '';
        }

        return [
            'success' => true,
            'message' => $params['successMessage'] ?? '',
            'data' => $data,
        ];
    }

    /**
     * @param array $params
     * @param array $hooks
     * @param array $session
     * @param string $formName
     * @return array
     */
    private function checkPossibilityWork(array $params, array $hooks, array $session, string $limitKey): array
    {
        if (!in_array('email', $hooks)
            && !in_array('FormItAutoResponder', $hooks)
            && empty($params['pauseBetweenSending'])
            && empty($params['sendingPerSession'])
        ) {
            return $this->response->success();
        }

        $pause = $params['pauseBetweenSending']
            ?? $this->modx->getOption('si_pause_between_sending', '', 30);
        $maxSendingCount = $params['sendingPerSession']
            ?? $this->modx->getOption('si_max_sending_per_session', '', 2);

        [$reason, $value] = $this->rateLimit($params, $hooks, $session)->check($limitKey, (int)$maxSendingCount, (int)$pause);
        if ($reason === 'count') {
            return $this->response->error('si_msg_count_sending_err', [], ['count' => $value]);
        }
        if ($reason === 'pause') {
            return $this->response->error('si_msg_pause_err', [], ['left' => $value]);
        }

        return $this->response->success();
    }

    /**
     * @param array $params
     * @param array $hooks
     * @param array $session
     * @return RateLimit
     */
    private function rateLimit(array $params, array $hooks, array $session): RateLimit
    {
        $recipient = '';
        if (in_array('FormItAutoResponder', $hooks)) {
            $recipient = $_POST[($params['fiarToField'] ?? '') ?: 'email'] ?? '';
        }
        return new RateLimit(
            $this->modx,
            $this->sessionManager,
            (string)($session['session_id'] ?? ''),
            is_scalar($recipient) ? (string)$recipient : ''
        );
    }

    /** Хуки, сохраняющие форму/отправляющие письма: всегда после хуков аутентификации. */
    private const DEFERRED_HOOKS = ['FormItSaveForm', 'email', 'FormItAutoResponder'];

    /**
     * Переносит хуки сохранения формы и писем в конец, сохраняя порядок остальных.
     * @param array|string $hooks
     * @return array
     */
    public static function orderHooks(array|string $hooks): array
    {
        $list = is_array($hooks)
            ? $hooks
            : array_values(array_filter(array_map('trim', explode(',', (string)$hooks)), 'strlen'));

        $front = [];
        $deferred = [];
        foreach ($list as $hook) {
            if (in_array($hook, self::DEFERRED_HOOKS, true)) {
                $deferred[] = $hook;
            } else {
                $front[] = $hook;
            }
        }

        return array_merge($front, $deferred);
    }
}
