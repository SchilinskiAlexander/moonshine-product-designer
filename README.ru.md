# moonshine-product-designer

[English](README.md) | [Deutsch](README.de.md) | **Русский**

Конструктор дизайна товаров для магазина MoonShine (`schilinskialexander/moonshine-shop`), MoonShine v5 / Laravel 13: перед заказом клиенты оформляют товары (например, браслеты с печатью) текстом, логотипами, цветами и символами.

![moonshine-product-designer: Снимок экрана 1](https://raw.githubusercontent.com/SchilinskiAlexander/moonshine-product-designer/main/docs/images/product-designer.png)

![moonshine-product-designer: Снимок экрана 2](https://raw.githubusercontent.com/SchilinskiAlexander/moonshine-product-designer/main/docs/images/product-designer-template.png)

## Возможности

- **Шаблоны** (админ-панель, «Каталог» → «Конструктор дизайна»): размеры в мм (вылет под обрез, безопасный отступ, радиус углов), набор функций для каждого шаблона (текст, логотипы, основной цвет/фон, символы, обратная сторона), цветовая палитра или произвольный цвет, шрифты, максимальное количество логотипов, размер загружаемых файлов.
- **Где используется:** шаблон привязывается к товарам (один шаблон на товар) и включается для отдельных магазинов. Только там конструктор заменяет форму заказа на странице товара.
- **Библиотека символов** (админ-панель): SVG файлом или кодом, сохраняется в очищенном виде.
- **Дизайны:** один JSON-документ с данными по каждой стороне, принадлежит личному кабинету или сессии гостя; при входе дизайны гостя переходят в личный кабинет. Каждое сохранение проверяется на соответствие шаблону.
- **Загрузка логотипов:** PNG, JPG или SVG в пределах лимита шаблона, на приватном диске, тип определяется по содержимому, SVG очищается, требуется подтверждение прав на использование.
- **Корзина:** без сохраненного дизайна добавить товар в корзину нельзя. Позиция получает размер и номер дизайна как опции, а также `meta.design_id`.
- **Заказ:** дизайн связывается с позицией заказа и становится доступным только для чтения; повторный заказ работает с копией.
- **Очистка:** `php artisan designer:prune` (по расписанию ежедневно в 03:30) удаляет незаказанные дизайны и неиспользуемые загрузки по истечении `retention_days` (по умолчанию 30), если они не находятся в корзине.

## Редактор

Редактор (`resources/editor/designer.js`, ES-модуль без фреймворка, и `designer.css`) отдается прямо из пакета, с параметром версии и CSP-nonce (`shop_csp_nonce()`); сборка и публикация не нужны. Он подключается к элементу `[data-product-designer]` представления `configurator`.

- Размер, лицевая/обратная сторона, выбор, перемещение, масштабирование и поворот элементов (мышь, касания, клавиши со стрелками), слои, отмена/повтор (Ctrl+Z / Ctrl+Y).
- Текст с выбором шрифта, полужирным/курсивным начертанием, выравниванием и цветом; загрузка логотипа с индикатором прогресса и предупреждением при разрешении ниже 300 dpi; символы; основной цвет.
- Сохраняет автоматически (с задержкой) и перед отправкой формы; корзина получает номер дизайна.
- Из корзины ссылка «Редактировать дизайн» ведет на страницу товара с `?gestaltung={uuid}`. Заказанные дизайны редактируются дальше как новый дизайн.
- Цвета настраиваются через CSS-переменные, например `.mpd { --mpd-accent: #1d1d1b; }`: `--mpd-accent`, `--mpd-accent-contrast`, `--mpd-border`, `--mpd-muted`, `--mpd-surface`, `--mpd-field` (поля ввода, кнопки), `--mpd-danger`, `--mpd-danger-bg`, `--mpd-danger-line`, `--mpd-warning`, `--mpd-warning-bg`, `--mpd-radius`.

**Одинаковая верстка текста:** редактор и сервер верстают текст одинаково (текст заполняет рамку, межстрочный интервал 1.2, без кернинга) по метрикам шрифтов из пакета (`resources/fonts`, SIL OFL 1.1). Предпросмотр и файлы для печати создает `Support\DesignRenderer`: текст в виде контуров, логотипы встроены, печать с вылетом под обрез.

## Предпросмотр и файлы для печати

- Корзина, оформление заказа и страница заказа показывают предпросмотр каждой стороны (`moonshine-shop.line_item_partials`, регистрируется автоматически).
- Админ-панель, страница заказа → «Дизайны»: предпросмотр, файл для печати по каждой стороне (SVG в мм с вылетом под обрез) и ZIP со всеми файлами для печати и исходными логотипами. Маршруты `{moonshine-prefix}/designer/gestaltungen/…` требуют сессии MoonShine.

## Интерфейс (для каждого магазина, с его префиксом)

| Метод | Путь | Назначение |
|---|---|---|
| GET | `designer/produkt/{product}` | Конфигурация редактора для включенного шаблона |
| POST | `designer/gestaltungen` | Создать дизайн (`product_id`, `size_id`, `document`) |
| GET/PUT | `designer/gestaltungen/{uuid}` | Загрузить/изменить дизайн (только владелец; заказан → 409) |
| POST | `designer/logos` | Загрузить логотип (`product_id`, `file`, `rights`) |
| GET | `designer/logos/{uuid}` | Выдать логотип (только владелец) |
| GET | `designer/gestaltungen/{uuid}/vorschau/{side}.svg` | Изображение предпросмотра, `side` = front или back (только владелец) |
| GET | `designer/editor/{file}` | Файлы редактора `designer.js` и `designer.css` |
| GET | `designer/schriften/{font}/{variant}.ttf` | Файл шрифта (только настроенные шрифты) |

Документ:

```json
{ "sides": { "front": { "background": "#ffffff", "elements": [
  { "type": "text", "x": 10, "y": 4, "width": 80, "height": 8, "rotation": 0, "text": "Sommerfest", "font": "lato", "color": "#1d1d1b", "bold": true, "italic": false, "align": "center" },
  { "type": "logo", "x": 120, "y": 2, "width": 20, "height": 11, "asset": "<uuid>" },
  { "type": "symbol", "x": 150, "y": 3, "width": 9, "height": 9, "symbol": 4, "color": "#c00000" } ] } } }
```

Размеры в мм от левого верхнего угла обрезного формата.

## Интеграция с магазином

- `Contracts\ProductConfigurator` → `Support\DesignerConfigurator`
- `Events\CartItemConvertedToOrderItem` → `Listeners\LockOrderedDesign`
- `Contracts\OrderAdminExtension` → `MoonShine\OrderDesignsExtension`
- `moonshine-shop.line_item_partials` → `moonshine-product-designer::line-preview`
- С `moonshine-order-files`: `Contracts\ProofGenerator` → `Integrations\DesignProofGenerator` (макет на согласование из изображений предпросмотра дизайнов)
- С `moonshine-quotes`: `Contracts\QuoteLineHook` → `Integrations\DesignQuoteHook` (коммерческое предложение получает заблокированную копию дизайна; при его принятии клиент получает редактируемую копию, загруженные другими лицами логотипы также копируются)
- Поля персонализации (например, макет на согласование из `moonshine-product-options`) выводятся в форме конструктора через `moonshine-shop::partials.option-fields`.

## Установка

```bash
composer require schilinskialexander/moonshine-product-designer
php artisan migrate
```

### Адаптация (необязательно)

```bash
php artisan vendor:publish --tag=moonshine-product-designer-config
php artisan vendor:publish --tag=moonshine-product-designer-lang
php artisan vendor:publish --tag=moonshine-product-designer-views
```

Диск для загрузок (`disk`) должен быть приватным.

## Разработка

```bash
composer install
composer test      # Pest
composer lint      # Pint
composer analyse   # Larastan
```

## Связанные пакеты

| Пакет | Назначение | Связь |
|---|---|---|
| [moonshine-shop](https://github.com/SchilinskiAlexander/moonshine-shop/blob/main/README.ru.md) | Магазин: каталог, корзина, оформление, заказы, личный кабинет | обязателен |
| [moonshine-translatable](https://github.com/SchilinskiAlexander/moonshine-translatable/blob/main/README.ru.md) | Переводимые поля, slug и языковые префиксы | обязателен |
| [moonshine-order-files](https://github.com/SchilinskiAlexander/moonshine-order-files/blob/main/README.ru.md) | Файлы и макеты на согласование в заказах | необязателен |
| [moonshine-quotes](https://github.com/SchilinskiAlexander/moonshine-quotes/blob/main/README.ru.md) | Коммерческие предложения в PDF из корзины | необязателен |

Все пакеты предназначены для MoonShine 5: [обзор на Packagist](https://packagist.org/users/SchilinskiAlexander/packages/).

## Поддержать проект

Если этот пакет экономит вам время, вы можете сказать спасибо через [GitHub Sponsors](https://github.com/sponsors/SchilinskiAlexander). Я коплю на парусный катамаран. ⛵

## Лицензия

MIT, см. [LICENSE](LICENSE).
