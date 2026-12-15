# OCN Wall Categories

Стена категорий как отдельный модуль для OpenCart 4: сетка карточек категорий верхнего уровня (картинка, название, ссылка на категорию). В тему не входит: ставится на макет сами, как и слайдер.

Каталог пакета: `ocn_wall.ocmod`. Код расширения: `ocn_wall`. Модуль в админке: Extensions → Modules → OCN: Стена категорий.

## Настройки модуля

- название модуля;
- заголовок блока (пусто — без заголовка);
- лимит категорий (0 — все категории верхнего уровня);
- число колонок (1–6, на узких экранах колонок меньше);
- ширина и высота картинки для ресайза;
- статус.

## Жёсткие ссылки

Контейнер монтирует только `upload`. Живая копия — жёсткие ссылки в `upload/extension/ocn_wall`. Родительский `.gitignore` эту копию игнорирует. Правьте файлы в `ocn/theme/ocn_wall/ocn_wall.ocmod`.

Новый файл сам ссылкой не становится. Из каталога `ocn/theme/ocn_wall` в PowerShell:

```powershell
$src = (Resolve-Path '.\ocn_wall.ocmod').Path
$dst = (Resolve-Path '..\..\..\upload\extension').Path + '\ocn_wall'
Get-ChildItem $src -Recurse -File | ForEach-Object {
  $rel = $_.FullName.Substring($src.Length).TrimStart('\')
  $target = Join-Path $dst $rel
  $dir = Split-Path $target
  if (!(Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
  if (Test-Path $target) { Remove-Item -LiteralPath $target -Force }
  New-Item -ItemType HardLink -Path $target -Target $_.FullName | Out-Null
}
```

Если каталог `upload/extension/ocn_wall` уже есть, установщик напишет, что путь занят. Повторно пакет через загрузку не ставьте: запись уже лежит в `oc_extension_install`, модуль — в `oc_extension`.

Для ручной установки в БД не хватает ещё одной записи, которую при обычной установке пишет установщик: маршрут `extension/ocn_wall/module/wall` должен быть в правах группы админов — `oc_user_group.permission`, массив `access` группы 1 (Administrator). Без него админка отдаёт «У вас недостаточно прав» на странице редактирования модуля.

## Сборка zip

Архив для установщика появляется рядом с пакетом: `dist/ocn_wall.ocmod.zip`. В корне архива `install.json`, без обёртки `upload/`.

```text
php ocn/theme/ocn_wall/build.php
php build.php
```

Вручную, если PHP нет: зайти в `ocn_wall.ocmod` и упаковать его содержимое так, чтобы `install.json` лежал в корне zip, а не во вложенной папке.

## Пример на главной

Модуль записан в `oc_module` (код `ocn_wall.wall`, экземпляр «OCN Wall Categories») и подключён к макету главной: `oc_layout_module`, `layout_id = 1`, позиция `content_top`. Правится в админке: Design → Layouts → Home → Content Top.
