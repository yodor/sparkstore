<?php
include_once("templates/content/BeanEditor.php");
include_once("store/beans/ProductFeedsBean.php");
include_once("store/forms/ProductFeedInputForm.php");
include_once("store/templates/modules/admin/content/ProductFeeds.php");

//the product feeds: the addresses of those of all the products (Google Merchant Center, Meta) and the feeds made in
//the products list - their names and titles (editID)
if (URL::Current()->contains("editID")) {
    $config = BeanEditor::Configure(ProductFeedsBean::class, ProductFeedInputForm::class);
    $config->title = tr("Product Feed");
}
else {
    $config = BeanConfig::Factory();
    $config->contentClass = ProductFeeds::class;
    $config->title = tr("Product Feeds");
    $config->clearNavigation = true;
}
