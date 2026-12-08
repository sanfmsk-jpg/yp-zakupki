<h1>Заявки на закупку</h1>
<?php if (!$rows): ?>
  <p class="empty">Заявок не найдено.</p>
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
  <?php if ($page > 1): ?><a href="?page=<?= $page - 1 ?>" rel="prev">‹ Назад</a><?php endif; ?>
  <?php for ($p = 1; $p <= $pages; $p++): ?>
    <?php if ($p === $page): ?><span class="cur" aria-current="page"><?= $p ?></span><?php else: ?><a href="?page=<?= $p ?>"><?= $p ?></a><?php endif; ?>
  <?php endfor; ?>
  <?php if ($page < $pages): ?><a href="?page=<?= $page + 1 ?>" rel="next">Вперёд ›</a><?php endif; ?>
</nav>
<?php endif; ?>
