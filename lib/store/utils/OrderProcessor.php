<?php
include_once("store/utils/ProductCombinations.php");
// $GLOBALS["DEBUG_OUTPUT"] = 1;

include_once("store/utils/cart/Cart.php");
include_once("store/beans/OrdersBean.php");
include_once("store/beans/OrderItemsBean.php");
include_once("store/courier/CourierOffices.php");
include_once("store/beans/ClientAddressesBean.php");
include_once("store/forms/DeliveryAddressForm.php");
include_once("store/forms/ClientAddressInputForm.php");
include_once("store/beans/ProductsBean.php");
include_once("store/utils/CheckStockState.php");

include_once("beans/ConfigBean.php");

class OrderProcessor
{

    protected $orderID = -1;

    /**
     * @var bool flag to enable lowering the stock amount of the purchased product
     */
    protected $manage_stock_amount = false;

    /**
     * @var bool flag to enable increasing the order counter of the purchased product
     */
    protected $manage_order_counter = true;

    public function __construct()
    {

    }

    public function setManageStockAmount(bool $mode)
    {
        $this->manage_stock_amount = $mode;
    }

    public function setManageOrderCount(bool $mode)
    {
        $this->manage_order_counter = $mode;
    }

    public function getOrderID() : int
    {
        return $this->orderID;
    }

    /**
     * Create the order of the cart for the client '$userID' (the authorized client of the checkout module)
     * @param int $userID
     * @return void
     * @throws Exception
     */
    public function createOrder(int $userID)
    {


        $cart = Cart::Instance();

        if ($cart->itemsCount() < 1) throw new Exception(tr("Your cart is empty"));
        if (is_null($cart->getDelivery()->getSelectedCourier())) throw new Exception(tr("No courier chosen"));
        if (is_null($cart->getDelivery()->getSelectedCourier()->getSelectedOption())) throw new Exception(tr("No delivery address chosen"));

        if ($userID < 1) {
            Debug::ErrorLog("Login required ... ");
            throw new Exception(tr("Needs a registered user"));
        }

        Debug::ErrorLog("Using userID='$userID'");

        $db = DBManager::Driver();

        $this->orderID = -1;

        try {

            $db->transaction();

            $orders = new OrdersBean();

            $items = $cart->items();

            $order = array();

            $courier = $cart->getDelivery()->getSelectedCourier();
            $option = $courier->getSelectedOption();

            $order["delivery_price"] = $option->getPrice();

            $order["delivery_courier"] = $courier->getID();

            $order["delivery_option"] = $option->getID();

            $uab = new ClientAddressesBean();

            if ($option->getID() == DeliveryOption::USER_ADDRESS) {

                $uabrow = $uab->getResult("userID", $userID);

                $form = new ClientAddressInputForm();
                $form->loadBeanData($uabrow[$uab->key()], $uab);

                $order["delivery_address"] = $form->serializeXML();

            }
            else if ($option->getID() == DeliveryOption::COURIER_OFFICE) {
                //the office of the list of the courier: its text and its key (the shipments need the key)
                $office = CourierOffices::Chosen($userID, $courier->getID());
                if (is_null($office)) throw new Exception(tr("The delivery address is not available"));
                $order["delivery_address"] = $office["office"];
                $order["delivery_office"] = $office["office_key"];

            }
            else {
                throw new Exception(tr("The delivery method is not available"));
            }

            $order["note"] = $cart->getNote();
            $order["require_invoice"] = (int)$cart->getRequireInvoice();
            $order["userID"] = $userID;

            $order_total = (float)0;

            foreach ($items as $itemHash => $cartEntry) {
                if (!$cartEntry instanceof CartEntry) continue;
                $order_total = $order_total + $cartEntry->getLineTotal();
            }

            $discount_amount = $cart->getDiscount()->amount();
            $order["discount_amount"] = $discount_amount;
            $order_total = $order_total - $discount_amount;

            $order_total = $order_total + ( ($option->getPrice()>0) ? $option->getPrice() : 0);
            $order["total"] = $order_total;

            Debug::ErrorLog("Going to insert orderID: {$this->orderID} - for clientID: $userID");

            $this->orderID = $orders->insert($order, $db);
            if ($this->orderID < 1) throw new Exception("Unable to insert order: " . $db->getError());

            Debug::ErrorLog("Created orderID: {$this->orderID} - for clientID: $userID - Filling order items ...");

            $order_items = new OrderItemsBean();

            $amounts = array();

            $pos = 1;
            foreach ($items as $itemHash => $cartEntry) {

                if (!$cartEntry instanceof CartEntry) continue;


                $prodID = $cartEntry->getItem()->getProductID();

                $item = $cartEntry->getItem();
                $description =  tr("Product").": ".$item->getTitle() . "//";
                $description.=  tr("Code").": ".$item->getProductID() . "//";

                $variants = $item->getVariantNames();
                foreach ($variants as $idx=>$variantName) {
                    $variantItem = $item->getVariant($variantName);
                    if ($variantItem instanceof VariantItem) {
                        $description.=tr($variantName).": ".$variantItem->getSelected()."//";
                    }
                }

                //the stock per combination: its code in the order, its pieces off its stock (the product's stock is
                //their sum - updateCounterStock)
                $combination = $item->selectedCombination();
                if (is_array($combination)) {
                    if ($combination["sku"] !== "") $description .= tr("SKU") . ": " . $combination["sku"] . "//";
                    if ($this->manage_stock_amount) ProductCombinations::Decrement((int)$combination["pcmID"], $cartEntry->getQuantity());
                }

                $item_photo = "";
                try {
                    Debug::ErrorLog("Doing copy of product photos to order ");


                    $sitem = $cartEntry->getItem()->getMainPhoto();
                    if ($sitem instanceof StorageItem) {
                        $photo_class = new $sitem->className();
                        if ($photo_class instanceof DBTableBean) {
                            $result = $photo_class->getByID($sitem->id, "photo");
                            $item_photo = (string)$result["photo"];
                        }
                    }

                }
                catch (Exception $e) {
                    Debug::ErrorLog("Unable to copy source product photos. ProdID=$prodID | Exception: " . $e->getMessage());
                }

                $order_item = array();

                $order_item["qty"] = $cartEntry->getQuantity();
                $order_item["price"] = $cartEntry->getPrice();
                $order_item["position"] = $pos;
                $order_item["orderID"] = $this->orderID;
                $order_item["product"] = $description;
                $order_item["prodID"] = $prodID;
                $order_item["photo"] = $item_photo;

                $itemID = $order_items->insert($order_item, $db);
                if ($itemID < 1) throw new Exception("Unable to insert order item: " . $db->getError());

                //ordered amount per product - several cart lines (variants) of one product add up
                $amounts[$prodID] = (int)($amounts[$prodID] ?? 0) + $cartEntry->getQuantity();

                $pos++;
            }

            Debug::ErrorLog("OrderProcessor::createOrder() finalizing transaction for orderID='{$this->orderID}' ... ");
            $db->commit();

            $cart->clear();
            $cart->store();

            if ($this->manage_order_counter || $this->manage_stock_amount) {
                foreach ($amounts as $prodID => $amount) {
                    @$this->updateCounterStock($prodID, $amount);
                }
            }


            Debug::ErrorLog("OrderProcessor::createOrder() completed for orderID='{$this->orderID}' ... ");
        }
        catch (Exception $e) {

            Debug::ErrorLog("Exception for orderID='{$this->orderID}' ... ".$e->getTraceAsString());

            $this->orderID = -1;
            $db->rollback();

            throw new Exception($e->getMessage());

        }
        return $this->orderID;
    }

    protected function updateCounterStock(int $prodID, int $amount=1) : void
    {
        if ($this->manage_stock_amount) {
            try {
                //a product with combinations: its stock is their sum (the pieces are off the combinations already)
                $synced = ProductCombinations::SyncStock($prodID);
                if (is_array($synced)) {
                    [$old_stock_amount, $stock_amount] = $synced;
                }
                else {
                    $products = new ProductsBean();
                    $old_stock_amount = (int)($products->getByID($prodID, "stock_amount")["stock_amount"] ?? 0);

                    //not below zero
                    $update = SQLUpdate::Table("products p");
                    $update->column("p.stock_amount")->set("GREATEST(p.stock_amount - :amount, 0)")->bind(":amount", $amount);
                    $update->where()->match("p.prodID", $prodID);

                    $query = new DBQuery();
                    $query->exec($update);
                    $stock_amount = max($old_stock_amount - $amount, 0);
                }

                //sold out by this order - the same stock state handling as a change in the admin product editor
                $check = new CheckStockState($prodID, "");
                $check->process($stock_amount, $old_stock_amount);
            }
            catch (Exception $e) {
                Debug::ErrorLog("Unable to decrease stock_amount: ".$e->getMessage());
            }
        }
        //independent of the stock management
        if ($this->manage_order_counter) {
            try {
                $update = SQLUpdate::Table("product_view_log pvl");
                $update->column("pvl.order_counter")->set("pvl.order_counter + :amount")->bind(":amount", $amount);
                $update->where()->match("pvl.prodID", $prodID);

                $query = new DBQuery();
                $query->exec($update);
            }
            catch (Exception $e) {
                Debug::ErrorLog("Unable to increment order_counter: " . $e->getMessage());
            }
        }
    }

}