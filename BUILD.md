# Сборка темы

`build.php` в корне этого репозитория собирает пакет темы для OpenCart 4. Каркас — каталог `ocn_theme_ai_simple.ocmod` рядом со скриптом. В архив попадают файлы пакета: шаблоны и собранные css/js. Исходники Vite (`src`), `node_modules` и файл `hot` в архив не копируются.

Перед запуском нужен собранный фронт: `npm install`, затем `npm run build`. Команда раскладывает отдельные файлы: `bootstrap.min.css`, `fontawesome.min.css`, `theme.css`, `bootstrap.bundle.min.js`, `theme.js` и шрифты в `catalog/view/webfonts/`. Общий бандл — отдельная команда `npm run build:combined`, она добавляет `combined.css` и `combined.js`.

Готовый архив появляется в `dist/ocn_theme_ai_simple.ocmod.zip`. Каталоги `dist/` и `build/` в git не попадают.

## Запуск

Скрипт запускается из корня форка OpenCart или из этого каталога (в форке это `ocn/theme`).

Без аргументов версия для `install.json` внутри архива читается из `ocn_theme_ai_simple.ocmod/install.json`:

```text
php ocn/theme/build.php
php build.php
```

Версию архива можно передать позиционным аргументом или флагом. Рабочее дерево при этом не меняется, другая версия попадает только в zip:

```text
php build.php 0.1.0
php ocn/theme/build.php --version=0.1.0
```

Нужен один позиционный аргумент — сама версия. Пустая строка и строка из пробелов не подставляются. Справка: `php build.php --help`.

Параметры пакета в `install.json`: имя, описание, код, версия, автор, ссылка. Совместимость с OpenCart 4.1.0.0+ указана в `README.md`.
