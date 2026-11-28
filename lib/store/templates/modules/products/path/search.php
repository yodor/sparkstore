<?php
//the keyword search (noindex): /products/search/[<catID>/<slug>/] - the site's list content when it has one
include_once("store/templates/modules/products/content/ProductListContent.php");
include_once("store/templates/modules/products/content/ProductListConfig.php");
$class = ProductListContent::ContentClass();
$config = $class::Configure(ProductListConfig::LIST_SEARCH);
