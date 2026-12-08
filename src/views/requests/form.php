<h1><?= e($heading) ?></h1>
<?php if ($errors): ?><p class="err" role="alert">Форма не сохранена: исправьте отмеченные поля.</p><?php endif; ?>
<form method="post" action="<?= e($action) ?>" novalidate>
  <?= Csrf::field() ?>
  <div class="field">
    <label for="title">Название</label>
    <input type="text" id="title" name="title" value="<?= e($form['title']) ?>" maxlength="200"<?= isset($errors['title']) ? ' class="invalid" aria-invalid="true" aria-describedby="e-title"' : '' ?>>
    <?php if (isset($errors['title'])): ?><div class="err" id="e-title"><?= e($errors['title']) ?></div><?php endif; ?>
  </div>
  <div class="field">
    <label for="department_id">Подразделение</label>
    <select id="department_id" name="department_id"<?= isset($errors['department_id']) ? ' class="invalid" aria-invalid="true"' : '' ?>>
      <option value="">– выберите –</option>
      <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"<?= (int) $form['department_id'] === (int) $d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
    </select>
    <?php if (isset($errors['department_id'])): ?><div class="err"><?= e($errors['department_id']) ?></div><?php endif; ?>
  </div>
  <div class="field">
    <label for="description">Описание</label>
    <textarea id="description" name="description"<?= isset($errors['description']) ? ' class="invalid"' : '' ?>><?= e($form['description']) ?></textarea>
    <?php if (isset($errors['description'])): ?><div class="err"><?= e($errors['description']) ?></div><?php endif; ?>
  </div>
  <fieldset class="field" style="border:0;padding:0;margin:0 0 14px">
    <legend><strong>Позиции</strong></legend>
    <?php $rows = $form['items'] ?: []; while (count($rows) < 3) { $rows[] = ['name' => '', 'qty_raw' => '', 'price_raw' => '', 'errors' => []]; } ?>
    <table class="stack items" id="items">
      <thead><tr><th scope="col">Наименование</th><th scope="col">Количество</th><th scope="col">Цена за единицу, руб.</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $k => $row): $n = $k + 1; ?>
        <tr>
          <td data-label="Наименование"><label class="sr" for="n<?= $n ?>">Наименование, позиция <?= $n ?></label>
            <input type="text" id="n<?= $n ?>" name="item_name[]" value="<?= e($row['name']) ?>"<?= isset($row['errors']['name']) ? ' class="invalid" aria-invalid="true"' : '' ?>>
            <?php if (isset($row['errors']['name'])): ?><div class="err"><?= e($row['errors']['name']) ?></div><?php endif; ?></td>
          <td data-label="Количество"><label class="sr" for="q<?= $n ?>">Количество, позиция <?= $n ?></label>
            <input type="text" inputmode="numeric" id="q<?= $n ?>" name="item_qty[]" value="<?= e($row['qty_raw']) ?>"<?= isset($row['errors']['qty']) ? ' class="invalid" aria-invalid="true"' : '' ?>>
            <?php if (isset($row['errors']['qty'])): ?><div class="err"><?= e($row['errors']['qty']) ?></div><?php endif; ?></td>
          <td data-label="Цена"><label class="sr" for="p<?= $n ?>">Цена за единицу, позиция <?= $n ?></label>
            <input type="text" inputmode="decimal" id="p<?= $n ?>" name="item_price[]" value="<?= e($row['price_raw']) ?>"<?= isset($row['errors']['price']) ? ' class="invalid" aria-invalid="true"' : '' ?>>
            <?php if (isset($row['errors']['price'])): ?><div class="err"><?= e($row['errors']['price']) ?></div><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php if (isset($errors['items'])): ?><div class="err"><?= e($errors['items']) ?></div><?php endif; ?>
    <p class="muted">Пустые строки не сохраняются. Нулевые значения допустимы в черновике, но такую заявку нельзя согласовать.</p>
  </fieldset>
  <p class="actions"><button class="btn ok" type="submit">Сохранить</button> <a class="btn alt" href="/requests">Отмена</a></p>
</form>
