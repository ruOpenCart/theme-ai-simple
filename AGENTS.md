# Тема AI Simple — заметки для агентов

Запуск витрины (`npm run dev`, http://localhost:5173/) описан в [README.md](README.md). Здесь только устройство пакета и окмоды.

## Пакет

- Каталог пакета: `ocn_theme_ai_simple.ocmod`. Код расширения: `ocn_theme_ai_simple`. Код темы: `ai_simple`.
- Настройки: ключи `theme_ai_simple_*` (статус темы, `theme_ai_simple_combine` и дальше в том же префиксе).
- PHP-классы темы: `Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\...` и `Opencart\Admin\Controller\Extension\OcnThemeAiSimple\...`.
- Свои шаблоны витрины — файлами в `ocn_theme_ai_simple.ocmod/catalog/view/template/`. Это не окмод и не правка ядра.

## Стили и скрипты

- Свои стили: `src/main.css`. Свои скрипты: `src/main.js`. В разработке их отдаёт Vite.
- Bootstrap, Font Awesome и PhotoSwipe подключаются отдельными ссылками, не импортом из `src/main.css`.
- jQuery, `common.js` и `stylesheet.css` ядра тема не подключает. Не возвращайте их.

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

Заголовок запроса зафиксирован: `X-OCN-Data: 1`.

Патч стоит в `system/engine/loader.php`, метод `view`, сразу после `view/<маршрут>/before`. Событие темы к этому моменту уже может подменить `$route` на `extension/ocn_theme_ai_simple/...`, поэтому флаг корневого view смотрит на `$trigger` — маршрут до этой подмены.

`$ocn_root_view` истинен только если `$trigger` равен маршруту страницы без метода: `product/product` для `product/product`, `common/home`, если `route` пустой. `product/category.info` сравнивается как `product/category`. Вложенные view (`common/header`, `common/footer`, колонки, `common/content_*`, `product/thumb`, `common/cart`, модули) флаг не получают и рендерятся Twig как обычно. Иначе JSON попал бы в шапку.

На корневом view ответ — JSON исходных полей и `Content-Type: application/json`. Twig страницы не рендерится. Обычный заход без заголовка по-прежнему HTML.

Пока идут вложенные view, тот же метод складывает уже посчитанные контроллером цены (логику цен не копирует):

- `product/thumb`: `product_id`, `price`, `special`, `tax`;
- `common/cart` и `checkout/cart_list`: строки корзины (`product_id`, `cart_id`, `quantity`, `price`, `total`), итоги (`code`, `title`, `text`), у мини-корзины ещё `text_items`;
- `common/currency`: `code`, `title`, `symbol_left`, `symbol_right`.

На карточке `product/product` к этому добавляются `price`, `special`, `tax`, скидки (`quantity`, `price`) и цены опций (`product_option_value_id`, `price`, `price_prefix`).

В JSON нет HTML шапки, подвала и колонок, нет паролей и токенов (`upload_token` тоже не отдаётся).

Форма ответа:

```json
{
  "route": "common/home",
  "currency": {"code": "RUB", "title": "Рубль", "symbol_left": "", "symbol_right": "₽"},
  "products": [{"product_id": 40, "price": "100₽", "special": false, "tax": false}],
  "product": null,
  "cart": {
    "text_items": "0 item(s) - 0₽",
    "products": [],
    "totals": [{"code": "total", "title": "Total", "text": "0₽"}]
  }
}
```

На карточке `product` — объект, а не `null`. `false` в цене значит, что контроллер цену не отдал.

`src/main.js` после успешного `currency.save` запрашивает тот же адрес с `X-OCN-Data: 1` и `Accept: application/json` (адрес `:8088` заменяется на текущий origin) и пишет значения в уже размеченные узлы. Полной перезагрузки и `location.assign` для успешной валюты нет. Язык по-прежнему грузит страницу целиком. Затемнение, блокировка повторного клика и закрытие меню валют остаются.

Атрибуты в twig темы:

- `data-ocn-price` и `data-ocn-product` + `data-ocn-kind` (`price`, `special`, `tax`) — товар;
- `data-ocn-discount` — цена скидки от количества;
- `data-ocn-option` — цена значения опции;
- `data-ocn-currency-symbol` — знак активной валюты;
- `data-ocn-cart="items"` — подпись мини-корзины;
- `data-ocn-cart-id` — сумма строки корзины;
- `data-ocn-total` — итог по `code`.

Включить модификацию (`status = 1`) и нажать Refresh. Пока Refresh не выполнен, заголовок ничего не меняет: исполняется исходный `Loader`.
