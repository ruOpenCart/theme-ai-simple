# Тема [OCN] AI Simple — устройство пакета

В основном проекте Docker сервис `theme-vanilla` обслуживает http://localhost:5176/ поверх оригинального магазина на 8097. Сервис `theme-re` обслуживает http://localhost:5173/ поверх Russian Edition на 8088. Из корня родительского репозитория запустите `docker compose up -d theme-vanilla theme-re`. Нужны подготовленные тома демомагазина и собранный каталог `build/staging`. Подробности в `docker/theme/README.md` родительского репозитория.

Цена на странице товара обновляется через `extension/ocn_theme_ai_simple/product/quote`. Форма отправляет идентификаторы опций, количество и тариф подписки. Окончательная проверка выполняется при добавлении в корзину. Для срока доставки расширение может передать строку `ocn_delivery_time` либо `delivery_time` в представление `product/product`. При отсутствии строки блок скрыт.

Для проверки индикации на локальном Vite создайте пустой файл `build/slow-catalog` в каталоге темы. Пока он существует, прокси на 2 секунды задерживает загрузку тестового изображения при открытии витрины, ответ при внутреннем переходе по ссылке и асинхронные GET-запросы категории. Удаление файла отключает задержку без перезапуска. POST-запросы и собранный магазин работают без задержки.

При включённой задержке добавьте к адресу страницы витрины параметр `ocn_preview=bar`, `block`, `overlay` или `none`. Режим действует для открытого документа, включая уход с него по ссылке. Следующий документ без этого параметра использует настройки магазина. Предпросмотр не меняет настройки в базе.

Запуск витрины (`npm run dev`, http://localhost:5173/) описан в [README.md](README.md). Здесь только устройство пакета и окмоды.

## Пакет

- Каталог пакета: `ocn_theme_ai_simple.ocmod`. Код расширения: `ocn_theme_ai_simple`. Код темы: `ai_simple`.
- Настройки: ключи `theme_ai_simple_*` (статус темы, `theme_ai_simple_combine` и дальше в том же префиксе).
- PHP-классы темы: `Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\...` и `Opencart\Admin\Controller\Extension\OcnThemeAiSimple\...`.
- Свои шаблоны витрины — файлами в `ocn_theme_ai_simple.ocmod/catalog/view/template/`. Это не окмод и не правка ядра.
- Свой слайдер живёт в `ocn/slider` (пакет `ocn_slider`). Модуль баннера OpenCart на карусели Bootstrap остаётся слайдером по умолчанию.
- Стена категорий и популярные категории хранятся в [modules](modules/README.md) и собираются вместе с темой.
- Поля форм хранятся в `catalog/view/template/component/`. Обработчики `src/forms.js` запускаются при первичной загрузке и после замены HTML. Для локальной проверки есть [демо](demo/README.md).

## Стили и скрипты

### История и резервные копии

Кнопка «Отменить» отменяет несохранённые правки. Вкладки «История» и «Резервные копии» видны всегда. Сначала сохраните новый экземпляр модуля, чтобы работать с его копиями.

Прежние настройки видимости вкладок игнорируются, в том числе при восстановлении старых копий. История и сохранённые копии остаются доступны.

На вкладке «История» показаны последние 100 сохранений с изменениями. Журнал содержит имя администратора, дату сервера, поля и значения до и после правки. Записи из других редакторов и прямые изменения базы сюда не попадают. На вкладке «Резервные копии» можно удалить все копии текущего экземпляра с подтверждением. История при этом сохраняется.

Копия содержит сохранённые настройки одного магазина для темы, общие настройки Privacy либо настройки одного экземпляра модуля. Изображения, товары и назначения макетов в файл не входят. Перед восстановлением отличающихся настроек создаётся автоматическая копия. Очистка истории сохраняет копии. Удалять их можно отдельно. Импорт принимает неизменённый JSON до 1 МБ для того же экземпляра на том же сайте.

Для журнала и копий используется таблица `ocn_settings_history` с префиксом базы магазина, для подписи экспорта — `ocn_backup_key`. При переносе базы сохраняйте обе таблицы. У администратора должны быть права изменения соответствующего редактора. Автономный Slider без AI Simple поддерживает только сброс.

- Обработчики событий витрины размещайте в `src/main.js` или профильном модуле. Не добавляйте в Twig атрибуты `onclick`, `onchange` и другие `on*`. Для перехода по URL выбранного варианта ставьте `data-ocn-navigate` на `<select>`. Делегированный обработчик `change` работает и после замены HTML. Сортировка комментариев остаётся без этого атрибута и обновляет только `#comment` через AJAX.
- Исключение для встроенного JavaScript в Twig — ранний выбор светлой или тёмной темы в `common/header.twig`. Скрипт задаёт `data-bs-theme` до загрузки стилей, чтобы страница не мигала при открытии.
- В разработке Vite отдаёт стили из `src/main.css` и скрипты из `src/main.js`, `src/navigation.js`, `src/bootstrap.js` и `src/storefront.js`.
- Bootstrap, Font Awesome и PhotoSwipe подключаются отдельными ссылками, не импортом из `src/main.css`.
- jQuery, `common.js` и `stylesheet.css` ядра тема не подключает. Не возвращайте их.
- Общая навигация использует Bootstrap 6 Menu и Drawer. Функция `initNavigation` из `src/navigation.js` вызывается при запуске и при замене страницы. Закрепление и ширина меню задаются в админке.

## Жёсткие ссылки

Живая копия пакета — жёсткие ссылки в `upload/extension/ocn_theme_ai_simple`. Родительский `.gitignore` эту копию игнорирует. Правьте исходник в `ocn/theme`. Если ссылка сломалась, поправьте файл в пакете и заново свяжите его с копией в `upload/extension/ocn_theme_ai_simple`.

Новый файл сам ссылкой не становится. Каталог `ocmod/` установщик в extension не копирует: XML живёт в пакете и в таблице `modification`.

## Окмод в OpenCart 4.1

Окмод снова есть. Пакет для установщика — `*.ocmod.zip`: `install.json`, файлы расширения и каталог `ocmod/*.ocmod.xml`.

При установке файлы из `ocmod/` в `extension/<код>/` не копируются. Каждый `ocmod/*.ocmod.xml` пишется в таблицу `modification` со `status = 0`. Код модификации — имя файла без `.ocmod.xml`. Пока модификацию не включат и не нажмут Refresh, она магазин не меняет.

Refresh (админка → Extensions → Modifications, либо тот же алгоритм, что `admin/controller/marketplace/modification.php`, метод `refresh`):

1. Временно включает режим обслуживания и удаляет `upload/extension/ocmod/`, кроме `index.html`.
2. Берёт включённые записи `modification` (`status = 1`). Для разработки также читает `upload/system/*.ocmod.xml`. В ядро эти xml не кладите.
3. Пишет изменённые копии в `upload/extension/ocmod/`. Исходники в `upload/admin`, `upload/catalog`, `upload/system` не трогает.
4. Возвращает прежний флаг обслуживания.

Подхват копий — событие `event/modification` и namespace `Extension\Ocmod`:

- контроллер, модель, библиотека: в копии namespace заменяется на `...\Extension\Ocmod\...`. Если такой класс есть, маршрут переписывается на `extension/ocmod/...`;
- twig и языки: если файл копии есть, маршрут тоже уходит в `extension/ocmod`.

`system/engine` так не подхватывается: `Loader` создаётся в `framework.php` из `upload/system` до любых контроллеров. Копия `extension/ocmod/system/engine/loader.php` сама не исполняется. Стартовые pre-action (`startup/extension`, `startup/startup`) вызываются через `Action::execute` и событие `controller/*/before` не проходят, поэтому окмод их не подменяет. Копию подключает свой стартовый контроллер темы `catalog/controller/startup/plain.php`: его вызывает `load->controller`, уже после регистрации автозагрузки. Он кладёт `OcnLoader` в registry вместо `load`, и к рендеру страницы `view()` уже из копии.

Кэш `upload/extension/ocmod/` в git не коммитить. Родительский `.gitignore` его игнорирует.

Повторно не ставьте тему кнопкой «Установить», если каталог `extension/ocn_theme_ai_simple` уже занят.

## Когда что использовать

- Шаблоны темы — файлы в расширении, не XML.
- Событие — поведение по своему маршруту в коде темы, если хватает `view/.../before` и своих контроллеров. В `Loader::view` непустой `$output` после `view/<маршрут>/before` уже отменяет рендер Twig.
- Окмод — точечная правка чужого PHP или Twig, когда события недостаточно. Не патчите каждый контроллер, если есть одна общая точка.

## Пример ядра

`upload/system/storage/marketplace/oc_ocmod_example.ocmod.zip`: `install.json` и `ocmod/test.ocmod.xml`. На контроллере и модели пример заменяет namespace на `Extension\Ocmod` (`Opencart\Admin\Controller\Catalog` → `Opencart\Admin\Controller\Extension\Ocmod\Catalog`) и показывает `search`/`add` с `position` `replace`, `before`, `after`.

## Окмод этой темы

Файл: `ocn_theme_ai_simple.ocmod/ocmod/ocn_theme_ai_simple.ocmod.xml`. Код модификации: `ocn_theme_ai_simple`.

Модификация предоставляет дополнительный JSON по заголовку `X-OCN-Data: 1`. Штатные переключатели темы работают независимо от этой модификации.

Патч стоит в `system/engine/loader.php`, метод `view`, сразу после `view/<маршрут>/before`. Событие темы к этому моменту уже может подменить `$route` на `extension/ocn_theme_ai_simple/...`, поэтому флаг корневого view смотрит на `$trigger` — маршрут до этой подмены.

`$ocn_root_view` истинен только если `$trigger` равен маршруту страницы без метода: `product/product` для `product/product`, `common/home`, если `route` пустой. `product/category.info` сравнивается как `product/category`. Вложенные view (`common/header`, `common/footer`, колонки, `common/content_*`, `product/thumb`, `common/cart`, модули) флаг не получают и рендерятся Twig как обычно. Иначе JSON попал бы в шапку.

На корневом view ответ — JSON исходных полей и `Content-Type: application/json`. Twig страницы не рендерится. Обычный заход без заголовка по-прежнему HTML.

Пока идут вложенные view, тот же метод складывает уже посчитанные контроллером цены (логику цен не копирует):

- `product/thumb`: `product_id`, `name`, `description`, `href`, `price`, `special`, `tax`;
- `common/cart` и `checkout/cart_list`: строки корзины (`product_id`, `cart_id`, `name`, `href`, `quantity`, `price`, `total`), итоги (`code`, `title`, `text`), у мини-корзины ещё `text_items`;
- `common/currency`: `code`, `title`, `symbol_left`, `symbol_right`, плюс список `currencies` (`code`, `title`, `symbol_left`, `symbol_right`).

На карточке `product/product` к этому добавляются `name`, `description`, `model`, `stock`, `manufacturer`, `manufacturers`, `price`, `special`, `tax`, скидки (`quantity`, `price`) и опции (`product_option_id`, `name`, `product_option_value_id`, `value`, `price`, `price_prefix`).

Для языка тот же проход собирает уже посчитанные контроллером строки, без HTML шапки и подвала:

- `language`: `code`, `lang`, `direction`, `title` (заголовок документа), `description`, `keywords`, `name` (название магазина), `label` и `image` текущего языка;
- `texts`: языковые ключи шаблона (`text_*`, `button_*`, `entry_*`, `tab_*`, `column_*`, `heading_*`) по маршруту view, уже после подстановки в `$data`;
- `links`: ссылки шапки (`home`, поиск как `search`, корзина, оформление, аккаунт и соседние), плюс `compare` и `continue` там, где они есть;
- `breadcrumbs`: `text`, `href`;
- `menu`, `refine`, `side`: название и `href` пункта, у меню и бокового списка ещё вложенные `children`; у бокового списка есть `category_id`;
- `page`: заголовок страницы, описание, `results`, поля карточки, `tags`, `attribute_groups`;
- `sorts` и `limits`: `value`, `text`, `href`; `pagination`: `first`, `prev`, `next`, `last`, `links`;
- `footer`: подписи не HTML-ом, а `links`, `informations` (`information_id`, `title`, `href`) и строка `powered`;
- `banners`: `title`, `link`, `image` по модулю; `blocks`: заголовок и HTML-содержимое модуля HTML, не шапка и не подвал.

В JSON нет HTML шапки, подвала и колонок, нет паролей и токенов (`customer_token`, `upload_token`, `review_token` тоже не отдаются).

Форма ответа:

```json
{
	"route": "common/home",
	"language": {
		"code": "ru-ru",
		"lang": "ru",
		"direction": "ltr",
		"title": "Магазин",
		"name": "Магазин",
		"label": "Русский"
	},
	"texts": { "common/header": { "text_account": "Личный кабинет" } },
	"links": {
		"home": "http://localhost:8088/ru-ru",
		"search": "http://localhost:8088/index.php?route=common/search.redirect&language=ru-ru"
	},
	"breadcrumbs": [],
	"menu": [{ "name": "Компьютеры", "href": "/ru-ru/catalog/desktops", "children": [] }],
	"currency": { "code": "RUB", "title": "Рубль", "symbol_left": "", "symbol_right": "₽" },
	"currencies": [{ "code": "RUB", "title": "Рубль", "symbol_left": "", "symbol_right": "₽" }],
	"products": [
		{
			"product_id": 40,
			"name": "iMac",
			"description": "…",
			"href": "/ru-ru/iphone",
			"price": "100₽",
			"special": false,
			"tax": false
		}
	],
	"product": null,
	"page": null,
	"footer": { "links": {}, "informations": [], "powered": "" },
	"cart": {
		"text_items": "0 item(s) - 0₽",
		"products": [],
		"totals": [{ "code": "total", "title": "Total", "text": "0₽" }]
	}
}
```

На карточке `product` — объект, а не `null`. `false` в цене значит, что контроллер цену не отдал.

## Переключение языка и валюты

После `currency.save` или `language.save` скрипт получает HTML по адресу `redirect` через `fetch`. В ответ входят вложенные шаблоны, включая список товаров в корзине и подтверждение заказа. Повторный клик блокируется до окончания запроса. При ошибке скрипт снимает блокировку и показывает сообщение.

При смене валюты `src/storefront.js` обновляет знак валюты, размеченные цены и доплаты за опции. При несовпадении структуры цен или смене языка `src/main.js` заменяет `body` и заново запускает компоненты. Скрипт переносит между соответствующими полями ввод пользователя, выбор опций и коды загруженных файлов. Ссылки, адреса форм и служебные поля поступают из новой разметки. Введённые значения не записываются в историю браузера.

Языковой адрес попадает в историю через `history.pushState`. Переходы назад и вперёд обновляют витрину, если поменялся путь или строка запроса. Изменение только якоря не затрагивает содержимое страницы.

Атрибуты в twig темы:

- `data-ocn-price` и `data-ocn-product` + `data-ocn-kind` (`price`, `special`, `tax`) — товар;
- `data-ocn-discount` — цена скидки от количества;
- `data-ocn-option` — цена значения опции;
- `data-ocn-currency-symbol` — знак активной валюты;
- `data-ocn-cart="items"` — подпись мини-корзины;
- `data-ocn-cart-id` — сумма строки корзины;
- `data-ocn-total` — итог по `code`;
- `data-ocn-i18n="маршрут.ключ"` — текст из `texts`; `data-ocn-i18n-html`, `data-ocn-i18n-title`, `data-ocn-i18n-placeholder`, `data-ocn-i18n-aria` — тот же ключ для HTML, `title`, `placeholder`, `aria-label`;
- `data-ocn-href` и `data-ocn-action` — ссылка из `links`; `data-ocn-footer` — ссылка из `footer.links`;
- `data-ocn-crumb` — хлебная крошка по индексу; `data-ocn-menu` и `data-ocn-menu-all` — пункт меню; `data-ocn-refine` — подкатегория; `data-ocn-side` — пункт бокового списка по `category_id`;
- `data-ocn-field` и `data-ocn-field-html` — скаляр или HTML из `page`; `data-ocn-alt` — `alt`/`title` из `page`;
- `data-ocn-product-name`, `data-ocn-product-desc`, `data-ocn-product-href`, `data-ocn-product-alt` — название, описание и ссылка товара;
- `data-ocn-sort`, `data-ocn-limit`, `data-ocn-page` — сортировка, лимит и страницы;
- `data-ocn-currency-title` — подпись валюты; `data-ocn-language-image` — флаг текущего языка; `data-ocn-store` — название магазина;
- `data-ocn-line`, `data-ocn-line-name` — название и ссылка строки корзины; `data-ocn-total-title` — подпись итога;
- `data-ocn-option-group`, `data-ocn-option-label` — название опции и значения; `data-ocn-tag`, `data-ocn-attr`, `data-ocn-attr-group` — метка и характеристика;
- `data-ocn-banner`, `data-ocn-banner-link` — баннер; `data-ocn-block`, `data-ocn-block-title`, `data-ocn-block-html` — HTML-модуль; `data-ocn-info` — статья в подвале; `data-ocn-powered` — строка `powered`.

Включить модификацию (`status = 1`) и нажать Refresh. Пока Refresh не выполнен, заголовок ничего не меняет: исполняется исходный `Loader`.

## Проверка правок отзывов

Для [модуля отзывов и вопросов](modules/ocn_feedback/README.md) используйте отдельный магазин и два тестовых аккаунта с одинаковым именем. Включите согласие для формы отзыва и выберите доступную на языке витрины статью. Проверьте на ширинах 320, 390 и 1440 пикселей.

1. Отправьте отзыв с фото и коротким видео. Проверьте отказ без согласия и при повреждённом файле. До одобрения даже прямая ссылка на вложение с витрины должна возвращать 404.
2. Опубликуйте отзыв в модуле. Проверьте увеличение фото, воспроизведение видео и ответ 206 на запрос диапазона байтов.
3. Измените текст, оценку и одно вложение. У гостя и второго аккаунта до одобрения должны оставаться прежние данные. Второй аккаунт не может изменить чужой отзыв даже при совпадении имени.
4. После одобрения проверьте прежний идентификатор отзыва, новый рейтинг и недоступность удалённого файла. Отклоните следующую правку и убедитесь, что опубликованная версия сохранилась.
5. Повторите правку для отзыва из штатной таблицы OpenCart, у которого ещё нет записи в `ocn_review_change`. Проверьте удаление всех вложений и показ текста при отключённом модуле.

## Проверка голосования за полезность отзывов

1. Откройте карточку с опубликованными отзывами гостем, автором и другим покупателем. Гостю доступны счётчики и вход. У автора под его отзывом доступны только счётчики.
2. С другого аккаунта нажмите «Да» дважды, затем выберите «Нет». Проверьте перенос одного голоса, сохранение выбора после обновления страницы и переключения языка. Повторите на второй странице списка отзывов.
3. Отправьте два одновременных запроса с одним выбором из одного аккаунта. В таблице `ocn_review_vote` должна остаться одна строка для пары `review_id` и `customer_id`. Голос другого аккаунта считается отдельно. Рейтинг товара не меняется.
4. Проверьте отказ при смене сессии, попытке оценить свой отзыв, снятии отзыва с публикации и отключении товара или модуля. При обновлении старой установки тексты отзывов должны быть доступны и до создания таблицы голосов.
