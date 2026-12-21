<?php
include_once("store/utils/SellableItem.php");

/**
 * A button of the product page that a plugin adds (ProductButtons) - the credit buttons (sparkplugins: unicredit,
 * tbi). isEnabled(): its account is set and the product can be bought this way; checkStockPrice() throws when the
 * product can not (no stock - the button is not shown); renderButton() writes its HTML.
 */
abstract class CreditPaymentButton
{
    protected bool $enabled = false;
    protected SellableItem $sellable;

    public function __construct(SellableItem $item)
    {
        $this->enabled = false;
        $this->sellable = $item;
    }

    public function isEnabled() : bool
    {
        return $this->enabled;
    }

    public function checkStockPrice()
    {
        if ($this->sellable->getStockAmount()<1) {
            throw new Exception(tr("Not enough stock amount"));
        }

    }
    abstract public function renderButton();

}
