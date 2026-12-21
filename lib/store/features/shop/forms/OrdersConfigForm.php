<?php
include_once("forms/InputForm.php");
include_once("input/DataInputFactory.php");
include_once("store/utils/ProductPageSettings.php");

/**
 * Orders > Settings of a shop (section store_config - the same keys a catalog has in Content > Config > Enquiries):
 * where the orders, the enquiries and the fast orders go, the phone of the phone order button, what an order does to
 * the stock.
 */
class OrdersConfigForm extends InputForm
{
    public function __construct()
    {
        parent::__construct();

        $group = new InputGroup("orders", "Orders");
        $group->setDescription("Where the orders, the enquiries and the fast orders go. The phone is also the one of the phone order button.");
        $this->addGroup($group);

        $field = DataInputFactory::Create(InputType::TEXT, "email_orders", "Email (For receiving orders)", 0);
        $this->addInput($field, $group);

        $field = DataInputFactory::Create(InputType::TEXT, "phone_orders", "Phone (For receiving orders)", 0);
        $this->addInput($field, $group);

        $field = DataInputFactory::Create(InputType::CHECKBOX, ProductPageSettings::ORDERS_TAKE_STOCK, "Take the ordered pieces off the stock", 0);
        $field->setValue(0);
        $this->addInput($field, $group);
    }
}
