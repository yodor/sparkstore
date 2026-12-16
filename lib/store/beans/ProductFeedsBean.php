<?php
include_once("beans/DBTableBean.php");

/**
 * The feeds made in the products list (Admin > Store > Feeds) - besides the feeds of all the products on sale
 * (google, facebook): /feeds/<feed_name>.xml. The products of a feed: 'products' (ids, comma separated - a fixed
 * list, made from a selection) when set, else those of 'filter' (the values of the list's filter, JSON - the
 * feed follows the catalog, ProductsListQuery); the products on sale only (ProductFeed).
 */
class ProductFeedsBean extends DBTableBean
{
    protected string $createString = "CREATE TABLE `product_feeds` (
  `pfID` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `feed_name` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL DEFAULT '',
  `filter` text DEFAULT NULL,
  `products` mediumtext DEFAULT NULL,
  `date_created` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`pfID`),
  UNIQUE KEY `feed_name` (`feed_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    public function __construct()
    {
        parent::__construct("product_feeds");
    }

    /**
     * The ids of a fixed list ('products') - empty: the feed follows its filter
     * @return int[]
     */
    public static function ProductIDs(array $row) : array
    {
        $ids = array_filter(array_map("intval", preg_split("/[^0-9]+/", (string)($row["products"] ?? ""))), fn($id) => $id > 0);
        return array_values(array_unique($ids));
    }

    /**
     * The filter values of a feed following the catalog (ProductsListQuery::Values)
     */
    public static function FilterValues(array $row) : array
    {
        $values = json_decode((string)($row["filter"] ?? ""), true);
        return is_array($values) ? $values : array();
    }
}
