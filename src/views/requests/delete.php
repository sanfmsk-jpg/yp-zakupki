<h1>Удалить заявку № <?= (int) $r['id'] ?>?</h1>
<p>Будет удалена заявка «<?= e($r['title']) ?>» вместе с её позициями (<?= count($r['items']) ?>) и записями журнала (<?= count($r['log']) ?>). Действие нельзя отменить.</p>
<form method="post" action="/requests/<?= (int) $r['id'] ?>/delete" class="actions">
  <?= Csrf::field() ?>
  <button class="btn bad" type="submit">Да, удалить</button>
  <a class="btn alt" href="/requests/<?= (int) $r['id'] ?>">Отмена</a>
</form>
