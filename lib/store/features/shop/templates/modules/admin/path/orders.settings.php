<?php
include_once("store/features/shop/forms/OrdersConfigForm.php");
include_once("templates/content/ConfigEditor.php");

//the orders e-mail and phone, the stock setting (section store_config - Content > Config of a catalog has the first two)
$config = ConfigEditor::Configure("store_config", OrdersConfigForm::class);
$config->title = tr("Order Settings");
$config->clearNavigation = true;
