# The brief of the demo store

The site brief (`sparkbox/docs/site-brief.md`) filled in for store-demo.saturnosoft.org - `manifest.php` next to it is
what it became, `seed/` the page texts. Check it:
`php sparkstore/tools/deploy.php --validate --manifest=sparkstore/dist/store-demo/manifest.php`

### 1. The site

- The name: Книжарница Демо
- The address: store-demo.saturnosoft.org
- The language: Bulgarian (bg-bg)
- A store: yes - a small book shop

### 2. What the site has

- News: yes. Frequently asked questions: yes.
- Orders online: yes (the cart, the checkout, accounts). One-form orders: no.
- Brands: no. Sections: yes (the home tapes). Properties to filter by: yes. Variants: no.
- The categories:
  - Книги: Романи, Поезия, Детски книги
  - Подаръци

### 3. The pages

| Title | Text | Where it is linked |
|---|---|---|
| За нас | seed/about.html | the menu |
| Общи условия | seed/terms.html | terms, the page footer (group Помощ) |
| Доставка и плащане | seed/delivery.html | the page footer (group Помощ) |

### 4. The menu

- Начало → / (the home page: "Книжарница Демо - книги и подаръци"; "Примерна книжарница на SparkBox: романи, поезия,
  детски книги и подаръци.")
- Книги → the category Книги
  - Романи → Книги / Романи
  - Поезия → Книги / Поезия
- Подаръци → the category Подаръци
- За нас → the page За нас
- Контакти → /contacts

### 5. Contacts and mail

- The mails are sent as: Книжарница Демо, from info@store-demo.saturnosoft.org
- The orders go to: orders@store-demo.saturnosoft.org
- The colour of the mails: #8a3b12
- The phone and the e-mail for orders: 0888 000 000, orders@store-demo.saturnosoft.org
- In the footer: 0888 000 000, info@store-demo.saturnosoft.org, София, ул. Примерна 1, Пн - Пт 9:00 - 18:00

### 6. The search engines

- The description of the site: Примерна книжарница, направена със SparkBox.

### Left to the build and the admin

- The database, the administrator, the mailboxes (hPanel).
- The demo's own rules (a public demo): the database and the uploads reset on a schedule, payments in test mode only,
  the outgoing mail off or to one test mailbox.
