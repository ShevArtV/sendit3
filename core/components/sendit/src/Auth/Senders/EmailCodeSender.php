<?php
/**
 * Одноразовый код письмом через штатную почту MODX (сервис mail, modPHPMailer).
 *
 * Подключение: si_code_sender = siEmailCodeSender (или параметр пресета codeSender), путь не нужен.
 * Ввели email — письмо уходит на него; ввели телефон или логин — на email найденного пользователя
 * (username приходит в параметре codeUsername от siSendCode).
 * Тема — параметр codeEmailSubject или настройка si_code_email_subject, чанк — codeEmailTpl или
 * si_code_email_tpl (по умолчанию siCodeEmail). В чанке: {$code}, {$ttl} (минуты), {$recipient}, {$site_name}.
 */

namespace SendIt\Auth\Senders;

use MODX\Revolution\Mail\modMail;
use MODX\Revolution\Mail\modPHPMailer;
use MODX\Revolution\modUser;
use SendIt\Auth\CodeSenderInterface;
use SendIt\Log\Logger;

class EmailCodeSender implements CodeSenderInterface
{
    private \modX $modx;
    private array $params;
    private string $error = '';

    public function __construct(\modX $modx, array $params = [])
    {
        $this->modx = $modx;
        $this->params = $params;
        $this->modx->lexicon->load('sendit:default');
    }

    public function send(string $recipient, string $code, array $params): bool
    {
        $params = array_merge($this->params, $params);
        $email = $this->resolveEmail($recipient, (string)($params['codeUsername'] ?? ''));
        if ($email === '') {
            return $this->fail('Нет email для отправки кода', ['recipient' => $recipient]);
        }

        $siteName = (string)$this->modx->getOption('site_name');
        $data = [
            'code' => $code,
            'ttl' => (int)ceil((int)($params['codeTtl'] ?? 300) / 60),
            'recipient' => $recipient,
            'site_name' => $siteName,
        ];
        $tpl = $this->option($params, 'codeEmailTpl', 'si_code_email_tpl') ?: 'siCodeEmail';
        $parser = $this->modx->services->has('pdoTools') ? $this->modx->services->get('pdoTools') : $this->modx;
        $body = (string)$parser->getChunk($tpl, $data);
        if (trim($body) === '') {
            return $this->fail('Пустое письмо с кодом: чанк не найден', ['tpl' => $tpl]);
        }
        $subject = $this->option($params, 'codeEmailSubject', 'si_code_email_subject');
        $subject = $subject !== ''
            ? str_replace('{site_name}', $siteName, $subject)
            : $this->modx->lexicon('si_code_email_subject', ['site_name' => $siteName]);

        // В MODX 3 сервис mail не зарегистрирован заранее — getService создаёт его, как modUser::sendEmail
        $mail = $this->modx->services->has('mail')
            ? $this->modx->services->get('mail')
            : $this->modx->getService('mail', modPHPMailer::class);
        if (!$mail instanceof modPHPMailer) {
            return $this->fail('Почтовый сервис MODX недоступен');
        }
        $mail->set(modMail::MAIL_BODY, $body);
        $mail->set(modMail::MAIL_FROM, $this->modx->getOption('emailsender'));
        $mail->set(modMail::MAIL_FROM_NAME, $siteName);
        $mail->set(modMail::MAIL_SUBJECT, $subject);
        $mail->address('to', $email);
        $mail->setHTML(true);
        $sent = $mail->send();
        $error = $sent ? '' : (string)$mail->mailer->ErrorInfo;
        $mail->reset();
        if (!$sent) {
            return $this->fail('Письмо с кодом не отправлено', ['error' => $error]);
        }
        return true;
    }

    public function getError(): string
    {
        return $this->error;
    }

    private function resolveEmail(string $recipient, string $username): string
    {
        $recipient = trim($recipient);
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return $recipient;
        }
        if ($username === '' || !$user = $this->modx->getObject(modUser::class, ['username' => $username])) {
            return '';
        }
        $profile = $user->getOne('Profile');
        $email = $profile ? trim((string)$profile->get('email')) : '';
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    private function option(array $params, string $param, string $setting): string
    {
        $value = trim((string)($params[$param] ?? ''));
        return $value !== '' ? $value : trim((string)$this->modx->getOption($setting, null, ''));
    }

    private function fail(string $log, array $data = []): bool
    {
        (new Logger($this->modx))->write($log, $data, 'error', 'auth');
        $this->error = $this->modx->lexicon('si_msg_code_send_err');
        return false;
    }
}
