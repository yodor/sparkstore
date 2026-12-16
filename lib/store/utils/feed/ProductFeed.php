<?php
include_once("store/beans/SellableProducts.php");
include_once("store/beans/ProductPhotosBean.php");
include_once("store/utils/url/ProductURL.php");
include_once("store/utils/StoreImageSize.php");
include_once("storage/StorageItem.php");

/**
 * The product feed of the store for the shopping channels - an RSS 2.0 file with the Google product fields (g:),
 * the format Google Merchant Center and Meta Commerce Manager (Facebook / Instagram catalogs) both read from an
 * address on their own schedule: /feeds/google.xml, /feeds/facebook.xml (the main module of the store).
 *
 * The products on sale only (visible, a price above 0), in the order of their ids; read in parts - a big catalog
 * does not fill the memory. The prices are those the visitors see (promotions included: sale_price).
 */
class ProductFeed
{
    const array CHANNELS = array("google", "facebook");
    const string NS = "http://base.google.com/ns/1.0";

    protected string $channel;

    /**
     * @param string $channel one of CHANNELS
     * @throws Exception
     */
    public function __construct(string $channel)
    {
        if (!in_array($channel, ProductFeed::CHANNELS, true)) throw new Exception("Unknown feed channel");
        $this->channel = $channel;
    }

    /**
     * The address of the feed of '$channel'
     */
    public static function FeedURL(string $channel) : string
    {
        return (new URL(Spark::Get(Config::LOCAL) . "/feeds/" . $channel . ".xml"))->fullURL()->toString();
    }

    /**
     * The feed to the output (with its headers)
     * @throws Exception
     */
    public function send() : void
    {
        while (ob_get_level() > 0) ob_end_clean();
        header("Content-Type: application/xml; charset=UTF-8");
        //the channels fetch it once a day - an hour is enough
        header("Cache-Control: public, max-age=3600");
        header("X-Robots-Tag: noindex");

        $xml = new XMLWriter();
        $xml->openURI("php://output");
        $this->write($xml);
        $xml->flush();
    }

    /**
     * The feed into '$xml' (opened)
     * @throws Exception
     */
    public function write(XMLWriter $xml) : void
    {
        $currency = (string)(Spark::Get(StoreConfig::DEFAULT_CURRENCY) ?: "EUR");
        $siteTitle = (string)Spark::Get(Config::SITE_TITLE);

        $xml->startDocument("1.0", "UTF-8");
        $xml->startElement("rss");
        $xml->writeAttribute("version", "2.0");
        $xml->writeAttribute("xmlns:g", ProductFeed::NS);
        $xml->startElement("channel");
        $xml->writeElement("title", $siteTitle);
        $xml->writeElement("link", (new URL(Spark::Get(Config::LOCAL) . "/"))->fullURL()->toString());
        $xml->writeElement("description", $siteTitle);

        $last = 0;
        do {
            $rows = $this->products($last, 500);
            $photos = $this->photos(array_keys($rows));
            foreach ($rows as $id => $row) {
                $this->writeItem($xml, $row, $photos[$id] ?? array(), $currency, $siteTitle);
                $last = $id;
            }
            $xml->flush();
        } while (count($rows) === 500);

        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();
    }

    /**
     * The next '$count' products on sale after the id '$after' - prodID => row
     * @throws Exception
     */
    protected function products(int $after, int $count) : array
    {
        $bean = new SellableProducts();
        $query = $bean->query("prodID", "product_name", "product_description", "seo_description", "brand_name",
                              "price", "sell_price", "stock_amount", "visible");
        $query->stmt->where()->expression("prodID > $after AND visible = 1 AND sell_price > 0");
        $query->stmt->group_by = " prodID ";
        $query->stmt->order("prodID", OrderDirection::ASC);
        $query->stmt->limit($count);
        $query->exec();
        $rows = array();
        while ($row = $query->next()) $rows[(int)$row["prodID"]] = $row;
        $query->free();
        if (count($rows) < 1) return $rows;

        //the category with its parents (Books > Fiction) - the product type
        $ids = implode(",", array_keys($rows));
        $paths = new SelectQuery(SQLSelect::Table("products p"), "prodID");
        $paths->stmt->columns("p.prodID");
        $paths->stmt->alias("(SELECT GROUP_CONCAT(parent.category_name ORDER BY parent.lft SEPARATOR ' > ')
            FROM product_categories node JOIN product_categories parent ON node.lft BETWEEN parent.lft AND parent.rgt
            WHERE node.catID = p.catID)", "category_path");
        $paths->stmt->where()->expression("p.prodID IN ($ids)");
        $paths->exec();
        while ($row = $paths->next()) $rows[(int)$row["prodID"]]["category_path"] = (string)$row["category_path"];
        $paths->free();
        return $rows;
    }

    /**
     * The photos of the products '$ids' in their order, up to 11 each - prodID => array of ppID
     * @throws Exception
     */
    protected function photos(array $ids) : array
    {
        if (count($ids) < 1) return array();
        $bean = new ProductPhotosBean();
        $query = $bean->query($bean->key(), "prodID");
        $query->stmt->where()->expression("prodID IN (" . implode(",", array_map("intval", $ids)) . ")");
        $query->stmt->order("prodID", OrderDirection::ASC);
        $query->stmt->order("position", OrderDirection::ASC);
        $query->exec();
        $photos = array();
        while ($row = $query->next()) {
            $id = (int)$row["prodID"];
            if (count($photos[$id] ?? array()) < 11) $photos[$id][] = (int)$row[$bean->key()];
        }
        $query->free();
        return $photos;
    }

    protected function writeItem(XMLWriter $xml, array $row, array $photos, string $currency, string $siteTitle) : void
    {
        $id = (int)$row["prodID"];
        $name = trim((string)$row["product_name"]);
        $description = Spark::PlainText((string)$row["product_description"]);
        if ($description === "") $description = trim((string)$row["seo_description"]);
        if ($description === "") $description = $name;

        $url = new ProductURL();
        $url->setData(array("prodID" => $id, "product_name" => $name));

        $price = (float)$row["price"];
        $sellPrice = (float)$row["sell_price"];

        $xml->startElement("item");
        $this->g($xml, "id", (string)$id);
        $xml->writeElement("title", mb_substr($name, 0, 150));
        $xml->writeElement("description", mb_substr($description, 0, 5000));
        $xml->writeElement("link", $url->fullURL()->toString());
        foreach ($photos as $index => $ppID) {
            $href = (new StorageItem($ppID, ProductPhotosBean::class))->hrefImage(StoreImageSize::Large->value)->fullURL()->toString();
            $this->g($xml, ($index === 0) ? "image_link" : "additional_image_link", $href);
        }
        $this->g($xml, "availability", ((int)$row["stock_amount"] > 0) ? "in_stock" : "out_of_stock");
        $this->g($xml, "condition", "new");
        //the price, and the promotion as the sale price
        if ($price > 0 && $sellPrice < $price) {
            $this->g($xml, "price", ProductFeed::Amount($price, $currency));
            $this->g($xml, "sale_price", ProductFeed::Amount($sellPrice, $currency));
        }
        else {
            $this->g($xml, "price", ProductFeed::Amount($sellPrice, $currency));
        }
        //Meta needs a brand - the store's name when the product has none
        $brand = trim((string)$row["brand_name"]);
        $this->g($xml, "brand", ($brand !== "") ? $brand : $siteTitle);
        //no GTIN / MPN in the store
        $this->g($xml, "identifier_exists", "no");
        if (($row["category_path"] ?? "") !== "") $this->g($xml, "product_type", (string)$row["category_path"]);
        $xml->endElement();
    }

    protected function g(XMLWriter $xml, string $name, string $value) : void
    {
        $xml->writeElementNs("g", $name, null, $value);
    }

    /**
     * '12.50 EUR' - the price format of the feeds
     */
    public static function Amount(float $amount, string $currency) : string
    {
        return number_format($amount, 2, ".", "") . " " . $currency;
    }
}
