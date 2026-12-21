# sparkstore

The e-commerce layer of [SparkBox](https://github.com/yodor/sparkbox): the product catalog and its storefront, the
cart and the checkout, client accounts, orders, the store admin, product feeds. It is a layer on the SparkBox module
engine: its code is in `lib/store` (with `lib/sparkstore.php` and `lib/storeconfig.php`), its public files (css, js,
images, fonts) in `storefront`.

```
site                 class/, config/, css/, index.php (front controller)
  └─ sparkstore      lib/store - catalog, storefront, cart, checkout, store admin; storefront/ (css, js, images)
      └─ sparkbox    lib - modules, pages, components, forms, DB, storage; sparkfront/
```

The SparkBox README is the base of this one: setting up a site, the request, components, forms, the database,
storage and images, the runtime rules. `docs/module-engine.md` there explains layers, path files, contents, frames,
features and the CSS layers. A site built on the store is described in its `docs/site-recipe.md`.


## What is where

| Folder (`lib/store`) | What |
|---|---|
| `beans/` | one `DBTableBean` per table - the schema is their create strings (products, categories, photos, brands, sections, classes, attributes, options, variants, combinations, promotions, feeds, orders, clients ...) |
| `utils/` | the catalog's logic: `ProductsSQL` / `SellableProducts` (the products view), `SellableItem` (a product on the page and in the cart), `ProductCombinations`, `CatalogParts`, `ProductPageSettings`, `StoreImageSize`, `StoreLogo`, `OrderProcessor`, the cart (`utils/cart`), the feeds (`utils/feed`), the export / import (`utils/export`), the addresses (`utils/url`), `ProductButtons` (the product page buttons of plugins) |
| `components/` | storefront parts: the frame (`components/frame`: `StoreFrame` and its sections), `CatalogFilters`, `ProductListFilter`, `SellableImageGallery`, `DetailsSidePane`, `ProductsTape`, the category / section navigation, the item renderers (`components/renderers`) |
| `templates/modules/` | the store's modules: `products` (lists, search, promotions, the product page), `main` (home, contacts, feeds, sitemap), `pages`, `news`, `faq`, and the store part of `admin` |
| `features/` | `shop` (checkout, account, orders, clients) and `fast_order` - see Features |
| `forms/`, `input/`, `responders/` | the admin forms (the product editor `ProductInputForm`, the config form), their processors, the JSON responders (cart, product query, fast order ...) |
| `courier/` | the couriers (`ICourier`: Econt, Speedy) and their office lists |
| `mails/`, `mailers/` | the store's mails (the in-stock notice) and their previews; the order mails are the shop's |
| `deploy/` | `StoreDeployment` (`tools/deploy.php` of a store site) and `StoreSeed` (the catalog of a manifest) |
| `lang/` | the language pack of the store (`bg`); a feature has its own |

`storefront/css` holds one stylesheet per part in the `store` CSS layer; `storefront/js` the scripts of the
product page (`ProductDetailsItem.js`), the lists (`product_list.js`), the cart and the checkout.


## A new store site

From the checkouts on the server (sparkbox next to sparkstore), into an empty folder:

```
php sparkstore/tools/deploy.php --title="My Shop" --folder=/home/<user>/sites/myshop \
    --db=<name>:<password> --admin=<email>:<password>
```

It is the core site of `sparkbox/tools/deploy.php` with the store:
- the products module;
- the store features (`--features=shop,fast_order`, the default; `--features=` for a catalog);
- `config/include.php` and `config/store.php`;
- the store frame (`StoreFrame` in `class/templates/init.php`);
- the `storefront` link;
- the tables of the store beans and of the enabled features;
- the store's defaults for a new database (`databaseDefaults()`: an order takes its pieces off the stock).

The mail goes through SMTP (PHPMailer): `config/mailer.php` is written with `--smtp=<host>[:<port>]` (the default is
Hostinger's) and `--smtp-password=` (the mailbox of the site's e-mail). Without it, mails go with `mail()` and are logged.

`--manifest=<file>` builds the site from a manifest instead of the options, with its seed: pages, menu, categories,
config, and on a store the catalog (brands, sections, options, classes, products with photos and variants).
`--validate --manifest=<file>` checks a manifest and builds nothing. `--install --folder=<checkout>` builds a site
from its own repository. `--update --folder=<site root>` brings an existing site up to date; it is a dry run unless
`--write` is given. The demo store is `dist/store-demo/` (`brief.md` → `manifest.php`, photos in `seed/`). The
SparkBox README, "Setting up a site", has the details.


## The catalog

**Products** have a name, a category (a tree, Store > Categories), photos (the first is the cover), a price, a promo
price, a stock amount, a description, SEO fields, a visibility flag, and the optional parts below.

**Catalog parts** - brands, sections, classes (with their attributes) and variants (options) - are all on by default.
A site switches off the ones it does not use in its site init (`class/templates/init.php`):

```php
CatalogParts::Disable(CatalogParts::BRANDS, CatalogParts::VARIANTS);   // the bookshop
```

A disabled part leaves the admin as a whole:
- its pages answer 404 and leave the menu;
- the products list has none of its columns, filters, search columns or row actions;
- the product editor has none of its inputs.

The storefront follows the data, so it needs no switch. `listFields` still orders the list columns; the columns of a
disabled part are dropped. `lib/store/utils/CatalogParts.php` lists what each part covers.

- **Brands** (Store > Brands): a brand with its logo; optional on a product (No brand). Content > Config shows it on
  the product page and in the lists (two checkboxes).
- **Sections** (Store > Sections): groups across categories (New, Sale ...), with banners. A product is in any number of them.
- **Classes and attributes** (Store > Classes): a class groups products described the same way. Its attributes are
  the extra fields of its products (a book: pages, publisher). The page shows a card per class with its attributes,
  a new one added with its unit, and its options. All the attributes are listed under the classes (rename, unit,
  remove the unused ones).
- **Options and variants** (Store > Options): an option (Size, Colour) with its values, in one of three scopes:
  - main: every product;
  - a class: the products of that class;
  - a product: that product only (the Options action in Products).

  The page shows a card per option. Values can be added several at once and removed; each shows the number of
  products sold in it.

  The **variants** of a product (Products > Variants) are the values it is sold in:
  - a card per option with its values to toggle;
  - an amount a value adds to the price (XXL +2.00);
  - photos per value (the gallery follows the chosen value).
- **Stock per combination** (the same page, `ProductCombinations`): the options to combine (Size × Colour), each
  combination with its stock and code (SKU). Size × Colour is shown as a table.
  - The product's stock is the sum of its combinations.
  - The product page crosses out the combinations without stock.
  - The cart and the fast order take only a combination in stock, and an order takes its pieces off it.
- **Promotions** (Store > Promotions, `store_promos`): a percentage on a category (with its sub categories) or a
  section, from the start date to the end date, both days included. The best active one counts. It wins over the
  product's own promo price - never both.

**The products view.** The storefront reads the products from the view `sellable_products` (`SellableProducts`),
built from `ProductsSQL` in parts: `base()`, `photo()`, `promotion()`, `sellPrice()`, `parts()` (the enabled catalog
parts), `extend()`. A site changes one part by overriding its method in a subclass, set with
`SellableProducts::SetProductsSelect()` in its site init (mobilevrati: `extend()` adds the product's brand). The view
carries the version of its select in a column name (`view_version_<hash>`). It is recreated by itself at the first
request after the select changes (a store update, the site class, a catalog part switched on or off).


## The storefront

The modules and their addresses (`Features::LayerRoutes("admin", "pages", "products")` - every store site has them):

| Address | What |
|---|---|
| `/` (main) | the home (`StoreHome`): the header line, then the top categories with their banners and product tapes |
| `/products/` | all the products; `/products/category/<catID>/<slug>/` a category, `/products/promos/...` the promotions, `/products/search/...` the search |
| `/products/<prodID>/<slug>/` | the product page (`ProductURL`); `?o_<option>=<value>` chooses values (the feed links) |
| `/pages/...` | the dynamic pages (Content > Pages), the terms |
| `/contacts` | the contacts page and its form (Content > Addresses) |
| `/feeds/<name>.xml` | the product feeds (see Feeds) |
| `/sitemap.xml`, `/logo` | the sitemap; the store logo (`?v=` its version) |
| `/checkout/...`, `/account/...` | the shop feature |

**The frame.** `StorePage` is drawn by the sections of `StoreFrame`: header (the logo, the search, the cart), menu,
page footer (the pages of the `footer_page` place, the contacts of the addresses marked for it), footer (the round
buttons), cookies. A site sets them
up in its site init:

```php
StoreFrame::Stylesheet(Spark::Get(Config::LOCAL) . "/css/site.css");   // the site css of the frame
StoreFrame::Disable(StoreFrame::PAGE_FOOTER);
StoreFrame::Use(StoreFrame::HEADER, MyHeader::class);                  // a section of its own (a subclass)
```

**The menu** (Content > Menu) has plain links and items drawn from the catalog (`StoreMenuServices`, the Type of an
item):
- one category, optionally with its sub categories as the sub menu (`{category:<catID>:sub}`);
- all the top categories, which replace the item (`{categories}`);
- the sections (`{sections}`);
- the brands (`{brands}`).

A manifest seeds them as `{category:<name>/<sub>:sub}`.

**Product lists** (`ProductListContent`): a grid of `ProductListItem` (photo, name, price, colour swatches of the
variant photos), the category navigation, paging and ordering, and the filters.
- **The filters** (`CatalogFilters`) are the brand, every attribute and every option the products on sale have. Each
  shows only the values of the products in the list and hides when it narrows nothing.
- Store > Filters chooses how each is shown: a select (the default), radio buttons, checkboxes, chips, or not at all.
  With checkboxes and chips the visitor picks several values (the products with any of them; `?o_Size=M|L`).
- Content > Config switches all the filters off.
- A site with filters of its own overrides `createProductFilters()` (the bookshop).

**The product page** (`ProductDetailsContent`, `DetailsSidePane`):
- the gallery (`SellableImageGallery`, on the core `ImageSlider`) and the variant choices;
- the price with the add-ons of the chosen values;
- the buttons, set in Content > Config: query, in-stock notice, phone order, and Fast Order / Buy from the features;
- the buttons of plugins (`ProductButtons::Register()` from a plugin's `templates/init.php`) - the credit buttons
  of UniCredit and tbi bank are plugins (sparkplugins: `unicredit`, `tbi`), set in Settings > Plugins;
- the stock (optional) and a note under the buttons;
- the attributes, the description, 'more from the category'.

Administrators also see products not on sale (a preview bar, noindex).

**A site's own product pages** - the products module's path files are the store's. A site with its own list or
product content (a subclass of `ProductListContent` / `ProductDetailsContent`) names it in its site init. The file is
included only when a products page uses it:

```php
ProductListContent::Use("BookshopProductList", "class/templates/modules/products/content/BookshopProductList.php");
ProductDetailsContent::Use("BookshopProductDetails", "class/templates/modules/products/content/BookshopProductDetails.php");
```

**The search engines.** Products, categories and pages have SEO fields. The page head carries Open Graph (the product
photo at 1280px) and JSON-LD: Product with its offers, the shipping and return terms (`DeliveryPolicy`, from Orders >
Delivery), CollectionPage, Organization. `/sitemap.xml` lists the menu, the products and the categories.


## Features

The catalog is the store layer itself. The rest are features a site enables in `config/include.php` after
`include_once("sparkstore.php")` (see "Features" in the SparkBox `docs/module-engine.md`):

```php
Features::Enable("shop", "fast_order");   // a shop
Features::Enable("fast_order");           // a catalog with fast orders
                                          // nothing: a catalog
```

- **`shop`** (`lib/store/features/shop`): the cart and the checkout, the client accounts, admin Orders (with the
  delivery settings and the courier offices) and Clients, the order and account mails. Its tables (orders, clients'
  addresses, couriers ...) are created only when it is enabled.
- **`fast_order`** (`lib/store/features/fast_order`): the Fast Order button of the product page - a name and a phone
  mailed to the shop, no stored order. The checkout guest page offers it too.

A feature folder holds its templates, mails, language pack (`lang/`) and the classes only it uses (`forms`,
`mailers`, `responders`, `components`). The data model (beans, cart, delivery, `OrderProcessor`) stays in the store
library.


## The order flow (shop)

1. **The cart** (`Cart`, in the session from its first change): the product with its chosen values (`CartEntry`,
   `SellableItem`). An option with values must be chosen, a combination must be in stock.
2. **The checkout** (`/checkout/`):
   - cart;
   - the login or the guest page;
   - delivery: the option, then a courier office or an address (`delivery.*`);
   - the invoice details (optional);
   - confirm, finalize, complete.

   The delivery options and their prices are Orders > Delivery (`DeliveryOption`, `DeliveryCourier`). The courier
   offices are a local copy of the couriers' lists.
3. **The order** (`OrderProcessor::createOrder`, one transaction):
   - the order and its items, with the chosen values and the combination's SKU in the item description;
   - the order counters of the products;
   - with the setting 'Take the ordered pieces off the stock' (Orders > Settings): the stock of
     the product, or of its combination. A product sold out by the order goes through the same in-stock handling as
     a change in the editor.
4. **The mails**: the confirmation to the client and to the shop (`StoreConfig::ORDER_EMAIL`, or the orders e-mail
   of Orders > Settings), an error mail to the shop if something failed.
5. **The admin** (Orders): Processing, Sent, Completed, Canceled. A status change mails the client
   (`order_status`). The details page shows the order with its delivery and invoice.

**Accounts** (`/account/`): registration with an activation mail, login, a password reset by a link, the profile, the
addresses, the invoice details, the orders.


## Mails

Each mail is a template (`mails/<name>.php`, `features/<f>/mails/`) in the SparkBox mail frame (the logo, the accent
colour `MAIL_ACCENT_COLOR`, the footer). Settings > Mails shows a preview of each and sends a test.
- The store: `instock` - the product is in stock again, to those who asked.
- The shop: `order_confirmation` and its admin copy (both with the `order_summary` part), `order_status`,
  `order_error_admin`, `register_activation`.
- The fast order: `fast_order_admin`.


## The admin

The store sections come first in the menu, the core ones (Content, Settings) after them, and the features' after
those (Orders, Clients). Every page has its help (the ? of the page: `templates/modules/admin/help/<language>/`).

- **Store**:
  - Sections, Brands, Categories (a tree, drag and drop), Classes, Options;
  - Products - the list with the selection, filters and columns; the editor; Gallery, Variants;
  - Filters, Promotions, Feeds.
- **Products**:
  - the row actions: edit, photo gallery, sections, options, variants, preview;
  - the selection: delete, show / hide, create a feed;
  - Export / Import: the catalog archive (ZIP of `products.csv` and the photos), the edit CSV (`;`, UTF-8) and
    'Import changes' with a preview before anything is written.
- **Content > Config** - the store's settings in tabs (`SparkStoreConfigForm`, section `store_config`), one Save:
  - Store: the header line, the home banner, the chat;
  - Enquiries (a catalog): the e-mail and phone of the enquiries and fast orders;
  - Product page: buttons, stock, brand, note, how to order;
  - Product lists: filters, brand, the text under all products;
  - Social links: the round buttons of the footer.

  Also under Content: Photo Gallery, Logo (`StoreLogo`), Addresses - the contacts page and, marked 'Show in the page
  footer', the contacts under every page (phone, e-mail, address, working hours).
- **Orders > Settings** (a shop): the orders e-mail and phone, 'Take the ordered pieces off the stock'. Orders >
  Delivery: the delivery options and prices, the courier offices.
- **Settings > Marketing**: the tracking IDs (Google Analytics, Google Ads, the Facebook Pixel) and the conversions.

The card pages (Options, Classes, Filters, the variants of a product) are `StoreBoard` contents: small forms that
post an action and come back to the card. Their look is `.StoreCards` in `storefront/css/AdminTemplatePageBase.css`.


## Configuration

**Code settings** (`config/store.php` of the site, the manifest block; `StoreConfig` in `lib/storeconfig.php`):
`ORDER_EMAIL`, `ORDER_ERROR_EMAIL`, `DEFAULT_CURRENCY`, `DEFAULT_CURRENCY_SYMBOL`, `LOGO_NAME`, `LOGO_PATH`,
`STORE_LOCAL`.

**Admin settings** (`ConfigBean`, section `store_config`, Content > Config): the keys of the form inputs. The product
page ones are named in `ProductPageSettings` (`product_button_query`, `product_show_stock`, `product_list_filters`,
`orders_take_stock`, `product_page_note` ...). The filter styles are `product_list_filter_styles` (JSON, Store >
Filters).

**Image sizes** (`StoreImageSize`, enabled next to the core ones):
- Item 275: the list items and the cart;
- Large 640: the product page;
- Zoom 1280: the 2x of the product page, the feeds, the shares.

Every photo offers the larger enabled sizes as its srcset (SparkBox README, "Storage and caching"). Phones and HiDPI
screens get the sharper files; a 1x screen gets the size it asked for.

**The page width and the product grids** - the store CSS (`storefront/css/store.css`, `:root`) has the sizes a site
changes in its own CSS:

```css
:root {
    --store-page-width: 75rem;            /* the page in the middle (1200px at 16px); 100% - the whole window */
    --store-page-gutter: 0px;             /* the space on both sides when the window is narrower, or with full width */
    --store-product-min-width: 13rem;     /* the product lists: as many columns as fit (3 in 75rem with the side column) */
    --store-tape-min-width: 14.375rem;    /* the product tapes (the home sections, 'more products'): 4 in a row */
    --store-tape-max-width: 20rem;        /* a short tape stays in the middle of a wide page */
}
```

The sizes are in rem, so they follow the theme's text size (`--theme-font-size`). Up to a 1920px window that is
16px, and it grows to 125% at 3840px, so a wide screen shows the same page larger. A full width store:
`:root { --store-page-width: 100%; --store-page-gutter: 1em; }`. The phones keep two products in a row.


## Feeds

`/feeds/google.xml` and `/feeds/facebook.xml` list the products on sale (visible, with a price), in RSS with the `g:`
fields:
- the price and the sale price as the visitors see them;
- availability, brand, category;
- the photos at 1280px.

Feeds of their own are made in the products list: Create a feed, from the current filter (it follows the catalog) or
from the selected products (a fixed list). They are served at `/feeds/<name>.xml`, and Store > Feeds lists them all.

A product with stock per combination is one item per combination:
- the id is `<prodID>-<the value ids>` and `item_group_id` is the product;
- the values are in the title;
- the price includes their add-ons, and the stock is the combination's;
- the photo of the value comes first;
- `g:color`, `g:size`, `g:material` and `g:pattern` come from the options with those names
  (`ProductFeed::$VariantAttributes`);
- the link opens the product with the values chosen.


## Courier offices (Speedy, Econt)

The checkout office step chooses the office from a local copy of the couriers' office lists (`courier_offices`):
offices only (no lockers), the ones accepting cash. The admin refreshes the lists in Orders > Delivery > Courier
Offices, "Обнови офисите". A failed answer keeps the old list.

- Econt: a public list, no account needed.
- Speedy: the API account in Orders > Delivery (or, until it is set there, the site's `config/speedy.php`, not in git):

```php
<?php
return array("username" => "...", "password" => "...");
```


## Checks

- `php sparkbox/tests/run.php` - the core tests (they cover the store's includes too);
  `php sparkbox/tests/run.php --dir=<site>/tests` - a site's tests.
- `php sparkbox/tests/check_includes.php <site root> sparkstore/lib` - every class a file uses is included.
- `php sparkbox/tools/lang.php bg --store=sparkstore/lib [--site=<site root>]` - every text has its translation.
