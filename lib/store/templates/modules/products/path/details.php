<?php
//a product: /products/<prodID>/<slug>/ - the site's product content when it has one (ProductContent::Use)
include_once("store/templates/modules/products/content/ProductDetailsContent.php");
$class = ProductDetailsContent::ContentClass();
$config = $class::Configure();
$config->requireAuth = false;
