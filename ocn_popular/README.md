# OCN Popular Categories

Популярные категории как отдельный модуль для OpenCart 4: стена блоков категорий (картинка, название, список отмеченных подкатегорий, ссылка «Все категории»). Блоки собираются вручную в админке: категория, свой заголовок блока, чекбоксы подкатегорий, порядок сортировки. В тему не входит: ставится на макет сам, как и слайдер.

Каталог пакета: `ocn_popular.ocmod`. Код расширения: `ocn_popular`. Модуль в админке: Extensions → Modules → OCN: Популярные категории.

## Настройки модуля

- название модуля;
- заголовок на витрине по языкам (вкладки с флагами; пусто — без заголовка);
- блоки категорий: вкладка на блок — категория из дерева, заголовок блока (пусто — название категории), чекбоксы подкатегорий (подгружаются по AJAX), порядок сортировки; кнопки «Добавить новый блок категории» и «Удалить этот блок»;
- вид: подкатегории под изображением или справа от него;
- ширина и высота картинки для ресайза (пикс.);
- число колонок по брейкпоинтам: смартфон, планшет, ноутбук, десктоп, десктоп FullHD (1–6);
- статус.

## Жёсткие ссылки

Контейнер монтирует только `upload`. Живая копия — жёсткие ссылки в `upload/extension/ocn_popular`. Родительский `.gitignore` эту копию игнорирует. Правьте файлы в `ocn/theme/ocn_popular/ocn_popular.ocmod`.

Новый файл сам ссылкой не становится. Из каталога `ocn/theme/ocn_popular` в PowerShell:

```powershell
$src = (Resolve-Path '.\ocn_popular.ocmod').Path
$dst = (Resolve-Path '..\..\..\upload\extension').Path + '\ocn_popular'
Get-ChildItem $src -Recurse -File | ForEach-Object {
  $rel = $_.FullName.Substring($src.Length).TrimStart('\')
  $target = Join-Path $dst $rel
  $dir = Split-Path $target
  if (!(Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
  if (Test-Path $target) { Remove-Item -LiteralPath $target -Force }
  New-Item -ItemType HardLink -Path $target -Target $_.FullName | Out-Null
}
```

Если каталог `upload/extension/ocn_popular` уже есть, установщик напишет, что путь занят. Повторно пакет через загрузку не ставьте: запись уже лежит в `oc_extension_install`, модуль — в `oc_extension`.

Для ручной установки в БД не хватает ещё одной записи, которую при обычной установке пишет установщик: маршрут `extension/ocn_popular/module/popular` должен быть в правах группы админов — `oc_user_group.permission`, в массивах `access` (открытие страницы) и `modify` (сохранение) группы 1 (Administrator). Без него админка отдаёт «У вас недостаточно прав» на странице редактирования модуля.

## Сборка zip

Архив для установщика появляется рядом с пакетом: `dist/ocn_popular.ocmod.zip`. В корне архива `install.json`, без обёртки `upload/`.

```text
php ocn/theme/ocn_popular/build.php
php build.php
```

Вручную, если PHP нет: зайти в `ocn_popular.ocmod` и упаковать его содержимое так, чтобы `install.json` лежал в корне zip, а не во вложенной папке.

## Пример на главной

Модуль записан в `oc_module` (код `ocn_popular.popular`, экземпляр «OCN Popular Categories») и подключён к макету главной: `oc_layout_module`, `layout_id = 1`, позиция `content_top`, `sort_order = 6` (после стены категорий). Правится в админке: Design → Layouts → Home → Content Top.
