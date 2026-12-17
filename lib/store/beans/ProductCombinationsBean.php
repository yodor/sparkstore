<?php
include_once("beans/DBTableBean.php");

/**
 * The combinations of the values of a product that have a stock of their own (M / Черен - 3 pieces): the stock and
 * the code (SKU / barcode) of each. 'combination' - the voIDs of its values, sorted, '-' joined (12-37); the product's
 * stock_amount is their sum (ProductCombinations::SyncStock)
 */
class ProductCombinationsBean extends DBTableBean
{
    protected string $createString = "CREATE TABLE `product_combinations` (
  `pcmID` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `prodID` int(11) unsigned NOT NULL,
  `combination` varchar(255) NOT NULL,
  `stock_amount` int(11) NOT NULL DEFAULT 0,
  `sku` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`pcmID`),
  UNIQUE KEY `prodID_combination` (`prodID`,`combination`),
  CONSTRAINT `product_combinations_ibfk_1` FOREIGN KEY (`prodID`) REFERENCES `products` (`prodID`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    public function __construct()
    {
        parent::__construct("product_combinations");
    }
}
