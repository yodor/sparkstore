<?php
//store-demo.saturnosoft.org - the demo store: a small book shop with its seed (pages, categories, menu, contacts).
//A new site from it: php sparkstore/tools/deploy.php --manifest=sparkstore/dist/store-demo/manifest.php --folder=<empty folder> \
//    --db=<name>:<password> --admin=<email>:<password>
return array(
    "version"  => 1,
    "face"     => "store",
    "title"    => "Книжарница Демо",
    "host"     => "store-demo.saturnosoft.org",
    "locale"   => "bg-bg",
    "features" => array("shop"),
    "catalog"  => array("disabled" => array("brands", "variants")),
    "routes"   => array("news", "faq"),
    "settings" => array(
        "MAIL_ACCENT_COLOR"        => "#8a3b12",
        "DEFAULT_SERVICE_NAME"     => "Книжарница Демо",
        "DEFAULT_SERVICE_EMAIL"    => "info@store-demo.saturnosoft.org",
        "StoreConfig::ORDER_EMAIL" => "orders@store-demo.saturnosoft.org",
    ),
    "seed"     => array(
        "pages" => array(
            array("title" => "За нас", "file" => "seed/about.html", "group" => "За нас"),
            array("title" => "Общи условия", "file" => "seed/terms.html", "roles" => array("terms", "footer_page"), "group" => "Помощ"),
            array("title" => "Доставка и плащане", "file" => "seed/delivery.html", "roles" => array("footer_page"), "group" => "Помощ"),
        ),
        "categories" => array(
            "Книги" => array("Романи", "Поезия", "Детски книги"),
            "Подаръци",
        ),
        "menu" => array(
            array("title" => "Начало", "link" => "/", "seo_title" => "Книжарница Демо - книги и подаръци",
                  "seo_description" => "Примерна книжарница на SparkBox: романи, поезия, детски книги и подаръци."),
            array("title" => "Книги", "link" => "category:Книги", "items" => array(
                array("title" => "Романи", "link" => "category:Книги/Романи"),
                array("title" => "Поезия", "link" => "category:Книги/Поезия"),
            )),
            array("title" => "Подаръци", "link" => "category:Подаръци"),
            array("title" => "За нас", "link" => "page:За нас"),
            array("title" => "Контакти", "link" => "/contacts"),
        ),
        "config" => array(
            "seo" => array("meta_description" => "Примерна книжарница, направена със SparkBox."),
            "store_config" => array("phone_orders" => "0888 000 000", "email_orders" => "orders@store-demo.saturnosoft.org",
                "phone_text" => "0888 000 000", "email_text" => "info@store-demo.saturnosoft.org",
                "address_text" => "София, ул. Примерна 1", "working_hours_text" => "Пн - Пт 9:00 - 18:00"),
        ),
    ),
);
