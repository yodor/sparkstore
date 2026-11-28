<?php
//a category of the list: /products/category/<catID>/<slug>/ - the site's list content when it has one (ProductContent::Use)
include_once("store/templates/modules/products/content/ProductListContent.php");
$class = ProductListContent::ContentClass();
$config = $class::Configure();
