# sparkstore

The e-commerce layer of [SparkBox](https://github.com/yodor/sparkbox): products, cart, checkout, accounts and the
store admin, on the SparkBox module engine (`lib/store`, the public files in `storefront`).

## A new store site

From the checkouts on the server (sparkbox next to sparkstore), into an empty folder:

```
php sparkstore/tools/deploy.php --title="My Shop" --folder=/home/<user>/sites/myshop \
    --db=<name>:<password> --admin=<email>:<password>
```

The core site of `sparkbox/tools/deploy.php` with the store: the products module, the store features
(`--features=shop,fast_order` - the default; `--features=` a catalog), `config/include.php` and `config/store.php`, the store frame (`StoreFrame` in `class/templates/init.php`), the
`storefront` link, every table of the store beans. `--update --folder=<site root>` brings the SparkBox part of an
existing store site up to date (a dry run without `--write`). See the SparkBox README, "Setting up a site".

## Features

The catalog (products, the product page, admin Store) is the store layer itself. The rest are features a site
enables in `config/include.php` after `include_once("sparkstore.php")` (see "Features" in the SparkBox
`docs/module-engine.md`):

- `shop` (`lib/store/features/shop`): the checkout and the account modules, admin Orders (the delivery settings,
  the courier offices) and Clients, the order and account mails. The data model (orders, cart, delivery, couriers)
  stays in the store library.
- `fast_order` (`lib/store/features/fast_order`): the Fast Order button of the product page - a name and a phone
  mailed to the shop, no stored order; the checkout guest page offers it too.

A feature folder holds its templates, mails, language pack (`lang/`) and the classes only it uses (`forms`,
`mailers`, `responders`, `components`); the data model (beans, cart, delivery, `OrderProcessor`, `OrderMailData`)
stays in the store library.

```php
Features::Enable("shop", "fast_order");   // a shop
Features::Enable("fast_order");           // a catalog with fast orders
                                          // nothing: a catalog
```

## Catalog parts

Brands, sections, classes (with their attributes) and variants (options) are optional parts of the product data, all
on by default. A site switches off the ones it does not use in its site init (`class/templates/init.php`):

```php
CatalogParts::Disable(CatalogParts::BRANDS, CatalogParts::VARIANTS);   // the bookshop
```

A disabled part leaves the admin as a whole: its pages answer 404 and leave the menu, the products list has none of
its columns, filters, search columns or row actions, the product editor none of its inputs. A site still chooses and
orders the list columns with `listFields` - columns of a disabled part are dropped. The storefront follows the data.
`lib/store/utils/CatalogParts.php` lists what each part covers.

## A site's own product pages

The products module's path files (home, category, promos, search, details) are the store's; a site with its own
list or product content (a subclass of `ProductListContent` / `ProductDetailsContent`) names it in its site init -
the class name and its file, included only when a products page uses it:

```php
ProductListContent::Use("BookshopProductList", "class/templates/modules/products/content/BookshopProductList.php");
ProductDetailsContent::Use("BookshopProductDetails", "class/templates/modules/products/content/BookshopProductDetails.php");
```

The admin product editor is the store's `ProductInputForm` (with the catalog parts of the site); a site changes it in
its `store.products` path file with an observer (mobilevrati: the brand labelled 'Partner', a buy price input).
Ctrl+S / Cmd+S saves the editor.

## The page width and the product grids

The store CSS (`storefront/css/store.css`, `:root`) has the sizes a site changes in its own CSS - no store CSS edited:

```css
:root {
    --store-page-width: 1200px;        /* the page in the middle; 100% - the whole window (full width) */
    --store-page-gutter: 0px;          /* the space on both sides when the window is narrower, or with full width */
    --store-product-min-width: 208px;  /* the product lists: as many columns as fit (3 in 1200px with the side column) */
    --store-tape-min-width: 230px;     /* the product tapes (the home sections, 'more products'): 4 in a row in 1200px */
    --store-tape-max-width: 320px;     /* a short tape stays in the middle of a wide page */
}
```

A full width store: `:root { --store-page-width: 100%; --store-page-gutter: 1em; }` - the lists show more columns, the
tapes stay centred. The phones keep two products in a row (the lists below 570px, the tapes below 640px).

## The products view and promotions

The storefront reads the products from the view `sellable_products` (`SellableProducts`), built from `ProductsSQL`
in small parts - `base()`, `photo()`, `promotion()`, `sellPrice()`, `parts()` (the enabled catalog parts),
`extend()`. A site changes one part by overriding its method in a subclass set with
`SellableProducts::SetProductsSelect()` in its site init (mobilevrati: `extend()` adds the brand of the product).
The view carries the version of its select as a column name (`view_version_<hash>`) and is recreated by itself at the
first page request after the select changes - a store update, the site class, a catalog part switched on or off.

Promotions (Store > Promotions, `store_promos`): a discount in percent on a category (with its sub categories) or a
section, from the start date to the end date, both days included. The best active one counts; it wins over the
product's own promo price - never both.

## Courier offices (Speedy, Econt)

The checkout office step chooses the office from a local copy of the couriers' office lists (`courier_offices`):
offices only (no lockers), the ones accepting cash. The admin refreshes the lists: Orders > Delivery > Courier
Offices > "Обнови офисите" (a failed answer keeps the old list).

- Econt: public list, no account needed.
- Speedy: the API account in Orders > Delivery (or, until it is set there, the site's `config/speedy.php` - not in git):

```php
<?php
return array("username" => "...", "password" => "...");
```

A store site from before the office lists runs `courier-offices-migration.sql` once (the patch notes).
