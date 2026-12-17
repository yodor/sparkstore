# The brief of the demo store

The site brief (`sparkbox/docs/site-brief.md`) filled in for store-demo.saturnosoft.org - `manifest.php` next to it is
what it became, `seed/` the page texts. Check it:
`php sparkstore/tools/deploy.php --validate --manifest=sparkstore/dist/store-demo/manifest.php`

### 1. The site

- The name: Демо Магазин
- The address: store-demo.saturnosoft.org
- The language: Bulgarian (bg-bg)
- A store: yes - books, clothes and gifts: every part of the catalog, to show it all

### 2. What the site has

- News: yes. Frequently asked questions: yes.
- Orders online: yes (the cart, the checkout, accounts). One-form orders: yes.
- Brands: yes. Sections: yes (the home tapes). Properties: yes. Variants: yes.
- The categories (a banner each at the top):
  - Книги: Романи, Поезия, Детски книги
  - Дрехи: Тениски, Суитшърти, Шапки
  - Подаръци

### 2a. The catalog (`seed.brands`, `sections`, `options`, `classes`, `products`)

- Brands: Перо, Синя птица (books), Северен вятър (clothes), Ателие Глина (gifts) - each with a line of text.
- Sections: Нови, Промоции, Препоръчани.
- The option of every product (a main option): Опаковка - Стандартна, Подаръчна.
- Classes:
  - Книга - the properties Автор, Страници (стр.), Година; the option Корица (Мека, Твърда).
  - Дреха - the properties Материя, Пране (°C); the options Размер (XS - XXL) and Цвят (6 colours).
- Products (19): 8 books (the cover as the photo, Корица, some with Опаковка), 7 clothes (a size and a colour, a
  photo for each colour), 4 gifts without a class - the mug has an option of its own (Рисунка) with a photo for each
  drawing; the tee with the logo has its own option (Надпис) next to the ones of its class.
- The photos are drawn for the demo: `seed/catalog/*.webp`.

### 3. The pages

| Title | Text | Where it is linked |
|---|---|---|
| За нас | seed/about.html | the menu |
| Общи условия | seed/terms.html | terms, the page footer (group Помощ) |
| Доставка и плащане | seed/delivery.html | the page footer (group Помощ) |

### 4. The menu

- Начало → / (the home page: "Демо Магазин - книги, дрехи и подаръци"; "Примерен магазин на SparkBox: книги, дрехи с
  размери и цветове, подаръци.")
- Книги → the category Книги (Романи, Поезия, Детски книги under it)
- Дрехи → the category Дрехи (Тениски, Суитшърти, Шапки under it)
- Подаръци → the category Подаръци
- За нас → the page За нас
- Контакти → /contacts

### 5. Contacts and mail

- The mails are sent as: Демо Магазин, from info@store-demo.saturnosoft.org
- The orders go to: orders@store-demo.saturnosoft.org
- The colour of the mails: #8a3b12
- The phone and the e-mail for orders: 0888 000 000, orders@store-demo.saturnosoft.org
- In the footer: 0888 000 000, info@store-demo.saturnosoft.org, София, ул. Примерна 1, Пн - Пт 9:00 - 18:00

### 6. The search engines

- The description of the site: Примерен магазин, направен със SparkBox: книги, дрехи и подаръци.

### Left to the build and the admin

- The database, the administrator, the mailboxes (hPanel).
- The demo's own rules (a public demo): the database and the uploads reset on a schedule, payments in test mode only,
  the outgoing mail off or to one test mailbox.
