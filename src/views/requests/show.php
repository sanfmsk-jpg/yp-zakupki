<h1>Заявка № <?= (int) $r['id'] ?>: <?= e($r['title']) ?> <?= View::badge($r['status']) ?></h1>
<p class="muted">Подразделение: <?= e($r['department']) ?> · Автор: <?= e($r['author']) ?> · Обновлена: <?= e(View::dt($r['updated_at'])) ?></p>
<?php if ($r['description'] !== ''): ?><p><?= e($r['description']) ?></p><?php endif; ?>
<?php if ($canEdit): ?>
<p class="actions"><a class="btn alt" href="/requests/<?= (int) $r['id'] ?>/edit">Изменить</a> <a class="btn bad" href="/requests/<?= (int) $r['id'] ?>/delete">Удалить</a></p>
<?php endif; ?>
<h2>Позиции</h2>
<table class="stack">
  <thead><tr><th scope="col">Наименование</th><th scope="col" class="num">Количество</th><th scope="col" class="num">Цена, руб.</th><th scope="col" class="num">Сумма, руб.</th></tr></thead>
  <tbody>
  <?php foreach ($r['items'] as $i): ?>
    <tr>
      <td data-label="Наименование"><?= e($i['name']) ?></td>
      <td data-label="Количество" class="num"><?= (int) $i['quantity'] ?></td>
      <td data-label="Цена, руб." class="num"><?= Money::fmt($i['unit_price_kop']) ?></td>
      <td data-label="Сумма, руб." class="num"><?= Money::fmt($i['quantity'] * $i['unit_price_kop']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
  <tfoot><tr><th scope="row" colspan="3">Итого</th><td class="num"><strong><?= Money::fmt($r['total_kop']) ?></strong></td></tr></tfoot>
</table>
<h2>Журнал решений</h2>
<?php if (!$r['log']): ?><p class="empty">Записей пока нет.</p><?php else: ?>
<table class="stack">
  <thead><tr><th scope="col">Время</th><th scope="col">Кто</th><th scope="col">Действие</th><th scope="col">Комментарий</th></tr></thead>
  <tbody>
  <?php $labels = ['submit' => 'Отправлена', 'approve' => 'Согласована', 'reject' => 'Отклонена', 'deny' => 'Согласование запрещено']; ?>
  <?php foreach ($r['log'] as $l): ?>
    <tr><td data-label="Время"><?= e(View::dt($l['created_at'])) ?></td><td data-label="Кто"><?= e($l['full_name']) ?></td>
        <td data-label="Действие"><?= e($labels[$l['action']] ?? $l['action']) ?></td><td data-label="Комментарий"><?= e($l['comment']) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<p><a href="/requests">← К списку заявок</a></p>
