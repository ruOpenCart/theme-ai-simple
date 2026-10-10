# AI Simple для OpenCart 4

Тема витрины AI Simple для OpenCart 4. Шаблоны лежат в пакете `ocn_theme_ai_simple.ocmod`. Bootstrap, иконки Font Awesome и свои стили подключаются тремя отдельными файлами, скрипты — тоже по одному тегу. Шапка не подключает таблицу стилей ядра `stylesheet.css`. jQuery и `common.js` не подключаются. Свои стили пишутся в `src/main.css`, без импорта Bootstrap и Font Awesome. Страницы собраны классами Bootstrap: меню — navbar, аккаунт и язык — dropdown, корзина — offcanvas. Фото товара открывает PhotoSwipe.

Код пакета: `ocn_theme_ai_simple`. Версия в `ocn_theme_ai_simple.ocmod/install.json` сейчас `4.1.0.0`. Совместимость: OpenCart 4.1.0.0+.

Структура пакета и окмоды: [AGENTS.md](AGENTS.md).

Пакеты темы: Bootstrap `5.3.8`, Font Awesome `@fortawesome/fontawesome-free` `7.2.0` — те же версии, что лежат в ядре.

## Как открыть магазин в разработке

Из каталога `ocn/theme`:

```text
npm install
npm run dev
```

Сайт: http://localhost:5173/ . Vite проксирует витрину с http://localhost:8088/ .

Пока работает `npm run dev`, в каталоге пакета есть файл `hot` с адресом Vite. Порт из этого файла, в шаблоне он не зашит. В шапке три ссылки, каждую отдаёт Vite: `bootstrap.min.css`, `all.min.css` Font Awesome и `/src/main.css`. В подвале отдельные теги: `bootstrap.bundle.min.js`, клиент Vite и `src/main.js`. У библиотек в query стоит версия из `package.json` (`?v=5.3.8`, `?v=7.2.0`). У `main.css` и `main.js` — метка времени файла, её пишет `dev.json`. Правка `src/main.css` меняет эту метку у ссылки и обновляет стили без перезагрузки и без второй копии Bootstrap.

Сохранение twig или php в `ocn_theme_ai_simple.ocmod` перезагружает страницу.

## Как собирать

Из каталога `ocn/theme`, затем из корня форка:

```text
npm run build
npm run build:combined
php ocn/theme/build.php
```

`npm run build` копирует из `node_modules` отдельные файлы пакета и связывает их жёсткой ссылкой с `upload/extension/ocn_theme_ai_simple`:

- `catalog/view/stylesheet/bootstrap.min.css`
- `catalog/view/stylesheet/fontawesome.min.css` и шрифты в `catalog/view/webfonts/` (как в `url(../webfonts/...)`)
- `catalog/view/stylesheet/theme.css` — только `src/main.css`
- `catalog/view/javascript/bootstrap.bundle.min.js`
- `catalog/view/javascript/theme.js`

`npm run build:combined` сначала делает то же самое, затем собирает один `catalog/view/stylesheet/combined.css` и один `catalog/view/javascript/combined.js`.

Флаг объединения — настройка `theme_ai_simple_combine`. По умолчанию её нет, это `0`: шапка и подвал выводят отдельные ссылки. Если выставить `1`, шаблон переключается на заранее собранные `combined.css` и `combined.js`. В админку эта настройка не вынесена. Версии библиотек лежат в `assets.json` (из `package.json`). Версия `theme.css` и `theme.js` в проде — время изменения файла.

`php ocn/theme/build.php` пишет архив `ocn/theme/dist/ocn_theme_ai_simple.ocmod.zip`. Версия внутри архива берётся из `install.json` (сейчас `4.1.0.0`), код пакета — `ocn_theme_ai_simple`. Другую версию можно передать аргументом, рабочее дерево при этом не меняется: `php ocn/theme/build.php --version=4.1.0.0`.

Когда dev-сервер остановлен и файла `hot` нет, шапка подключает собранные отдельные css, подвал — отдельные js. Старые `plain.css` и `plain.js` в этом режиме не используются.

## Куда класть правки

- Свои стили: `ocn/theme/src/main.css`
- Свои скрипты: `ocn/theme/src/main.js`
- Пакеты темы: `ocn/theme/package.json`
- Шаблоны: `ocn/theme/ocn_theme_ai_simple.ocmod/catalog/view/template`

Файлы пакета уже связаны жёсткими ссылками с `upload/extension/ocn_theme_ai_simple`. Сохранение шаблона сразу видно контейнеру.

Циклы `style`, `script` и `link` в шапке и подвале сохранены. Из них убираются jQuery, `common.js` и Magnific Popup, если страница пытается их добавить.

## Принципы

Проект открытый: без IonCube, ключей на домен, пробных ограничений и кодирования исходников.

## Чего не делать

- Не ставьте тему повторно кнопкой «Установить», если каталог `extension/ocn_theme_ai_simple` уже занят.
- Не открывайте в разработке голый http://localhost:8088/ , если нужен Vite HMR своих стилей. Для своих стилей нужен http://localhost:5173/ .
