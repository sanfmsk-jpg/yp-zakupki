<h1>Заявки на закупку</h1>
<form method="get" action="/requests" class="filter" role="search">
  <div class="field grow"><label for="q">Поиск по названию и описанию</label>
    <input type="search" id="q" name="q" value="<?= e($f['q']) ?>" maxlength="100"></div>
  <div class="field"><label for="status">Статус</label>
    <select id="status" name="status"><option value="">Все</option>
      <?php foreach (View::STATUS as $k => $label): if ($k === 'draft' && $user['role'] === 'approver') { continue; } ?>
        <option value="<?= e($k) ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?></select></div>
  <div class="field"><button class="btn" type="submit">Найти</button></div>
</form>
<p class="muted">Найдено заявок: <?= (int) $total ?></p>
<?php if (!$rows): ?>
  <p class="empty">Заявок не найдено. <?php if ($f['q'] !== '' || $f['status'] !== ''): ?>Измените условия поиска или <a href="/requests">сбросьте фильтр</a>.<?php elseif ($user['role'] === 'requester'): ?><a href="/requests/new">Создайте заявку</a>.<?php endif; ?></p>
<?php else: ?>
<table class="stack">
  <thead><tr><th scope="col" class="id">№</th><th scope="col">Название</th><th scope="col">Подразделение</th><th scope="col">Статус</th><th scope="col" class="num">Сумма, руб.</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td data-label="№" class="id"><?= (int) $r['id'] ?></td>
      <td data-label="Название"><a href="/requests/<?= (int) $r['id'] ?>"><?= e($r['title']) ?></a></td>
      <td data-label="Подразделение"><?= e($r['department']) ?></td>
      <td data-label="Статус"><?= View::badge($r['status']) ?></td>
      <td data-label="Сумма, руб." class="num"><?= Money::fmt($r['total_kop']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<?php if ($pages > 1): ?>
<nav class="pager" aria-label="Страницы списка">
  <?php if ($page > 1): ?><a href="?<?= e(http_build_query(array_filter(["q" => $f["q"], "status" => $f["status"], "page" => $page - 1], fn ($v) => $v !== ""))) ?>" rel="prev">‹ Назад</a><?php endif; ?>
  <?php for ($p = 1; $p <= $pages; $p++): ?>
    <?php if ($p === $page): ?><span class="cur" aria-current="page"><?= $p ?></span><?php else: ?><a href="?<?= e(http_build_query(array_filter(["q" => $f["q"], "status" => $f["status"], "page" => $p], fn ($v) => $v !== ""))) ?>"><?= $p ?></a><?php endif; ?>
  <?php endfor; ?>
  <?php if ($page < $pages): ?><a href="?<?= e(http_build_query(array_filter(["q" => $f["q"], "status" => $f["status"], "page" => $page + 1], fn ($v) => $v !== ""))) ?>" rel="next">Вперёд ›</a><?php endif; ?>
</nav>
<?php endif; ?>
