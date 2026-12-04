<!-- Вход по одноразовому коду: «Получить код» шлёт форму пресетом code_send, «Войти» — пресетом code_auth.
     Для регистрации: data-si-preset="code_register" у формы, code_send_register у кнопки и поле fullname. -->
<form data-si-form="codeAuthForm" data-si-preset="code_auth" data-si-nosave>
    <input type="hidden" name="errorLogin">
    <p>Вход по коду.</p>
    <p data-si-error="errorLogin"></p>
    <label>
        <input type="tel" name="phone" placeholder="Телефон">
        <p data-si-error="phone"></p>
    </label>
    <label>
        <input type="text" name="code" placeholder="Код" inputmode="numeric" autocomplete="one-time-code">
        <p data-si-error="code"></p>
    </label>
    <div>
        <button type="button" data-si-preset="code_send" data-si-event="click">Получить код</button>
        <button type="submit">Войти</button>
    </div>
</form>
