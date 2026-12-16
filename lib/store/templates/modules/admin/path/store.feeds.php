<?php
include_once("store/templates/modules/admin/content/ProductFeeds.php");

//the addresses of the product feeds (Google Merchant Center, Meta)
$config = TemplateConfig::Factory();
$config->contentClass = ProductFeeds::class;
$config->title = tr("Product Feeds");
$config->clearNavigation = true;
