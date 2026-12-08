<h1>Вход</h1>
<?php if ($error): ?><p class="err box" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" action="/login" class="narrow">
  <?= Csrf::field() ?>
  <div class="field"><label for="login">Логин</label>
    <input type="text" id="login" name="login" value="<?= e($login) ?>" autocomplete="username" autofocus></div>
  <div class="field"><label for="password">Пароль</label>
    <input type="password" id="password" name="password" autocomplete="current-password"></div>
  <p class="actions"><button class="btn" type="submit">Войти</button></p>
  <p class="muted">Учебные учётные записи перечислены в README проекта.</p>
</form>
