<?php
//the products list - the site's list content when it has one (ProductContent::Use)
include_once("store/templates/modules/products/content/ProductListContent.php");
$class = ProductListContent::ContentClass();
$config = $class::Configure();
