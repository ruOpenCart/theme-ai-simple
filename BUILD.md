# Сборка AI Simple

## Локальная сборка

Из корня репозитория темы (`ocn/theme` в форке) выполните команды с Node.js 24 или новее, npm и PHP 8.3 или новее.

```sh
npm ci
node .github/check-version.mjs
npm run build:combined
php build.php
```

Vite собирает раздельные и объединённые CSS и JavaScript. PHP копирует содержимое `ocn_theme_ai_simple.ocmod/` в `build/staging/`, создаёт и проверяет `dist/ocn_theme_ai_simple.ocmod.zip`. Каталог `build/` пересоздаётся при каждом запуске. Сборка не требует установленного магазина.

Установщик OpenCart определяет код по имени файла. Для установки используйте **ocn_theme_ai_simple.ocmod.zip**. Для хранения версии можно сохранить копию, например в PowerShell

```powershell
Copy-Item dist/ocn_theme_ai_simple.ocmod.zip dist/ocn_theme_ai_simple-4.1.0.0.ocmod.zip
```

Параметры `php build.php --version=4.1.0.1` и `php build.php 4.1.0.1` меняют только версию в `install.json` внутри тестового архива. Для выпуска обновите метаданные в исходниках.

## Сборка в GitHub Actions

[Build AI Simple](.github/workflows/build.yml) работает в самостоятельном репозитории темы. В корне этого репозитория должны находиться `package-lock.json`, `build.php` и каталог `.github/`. Публикация только ссылки на подмодуль в форке не запускает этот процесс.

Сборка запускается при отправке изменений в `main`, в запросах на слияние в `main`, при отправке тега `v*` и вручную через **Actions → Build AI Simple → Run workflow**. В разделе **Artifacts** успешного запуска доступен установочный ZIP. Срок хранения определяется настройками GitHub Actions. Процесс имеет права только на чтение содержимого репозитория и не публикует GitHub Release.

## Новая версия

1. Укажите одинаковую четырёхкомпонентную версию в `ocn_theme_ai_simple.ocmod/install.json`, `ocn_theme_ai_simple.ocmod/ocmod/ocn_theme_ai_simple.ocmod.xml` и `composer.json`. Статус Beta указывайте отдельно.
2. Обновите `CHANGELOG.md` и `README.md`, соберите тему, проверьте ZIP и зафиксируйте изменения.
3. Создайте аннотированный тег вида `v4.1.0.0` для коммита выпуска. При сборке по тегу проверяется его совпадение с версией темы.
