<?php
include_once("store/beans/SellableProducts.php");
include_once("store/beans/ProductPhotosBean.php");
include_once("store/utils/url/ProductURL.php");
include_once("store/utils/StoreImageSize.php");
include_once("storage/StorageItem.php");
include_once("store/beans/ProductFeedsBean.php");
include_once("store/utils/ProductsListQuery.php");
include_once("store/utils/ProductCombinations.php");
include_once("store/beans/ProductCombinationsBean.php");
include_once("store/beans/ProductVariantPhotosBean.php");
include_once("utils/url/URLParameter.php");
include_once("sql/SQLSelect.php");
include_once("iterators/SelectQuery.php");

/**
 * The product feed of the store for the shopping channels - an RSS 2.0 file with the Google product fields (g:),
 * the format Google Merchant Center and Meta Commerce Manager (Facebook / Instagram catalogs) both read from an
 * address on their own schedule: /feeds/google.xml, /feeds/facebook.xml (the main module of the store).
 *
 * The products on sale only (visible, a price above 0), in the order of their ids; read in parts - a big catalog
 * does not fill the memory. The photos at 1280px (StoreImageSize::Zoom - a smaller original as it is). The prices
 * are those the visitors see (promotions included: sale_price).
 *
 * Besides those of all the products (CHANNELS), the feeds made in the products list (ProductFeedsBean):
 * /feeds/<name>.xml - a fixed list of products, or those of a filter of the list (the feed follows the catalog).
 *
 * A product with a stock per combination (ProductCombinations - the variants page) is one item per combination: the
 * id '<prodID>-<the voIDs of the values>', item_group_id the product, the values in the title, the price with the
 * amounts they add, the stock of the combination, the photo of a value first, the colour / size / material /
 * pattern of the options named so (VARIANT_ATTRIBUTES), the link with the values chosen (?o_<option>=<value>, the
 * product page picks them). A product with values but no combinations stays one item.
 */
class ProductFeed
{
    const array CHANNELS = array("google", "facebook");
    const string NS = "http://base.google.com/ns/1.0";
    //the name of a feed - its file name (/feeds/<name>.xml)
    const string NAME_PATTERN = "[a-z0-9][a-z0-9\\-]{0,63}";

    /**
     * The Google fields of the variants by the name of an option (lower case) - another option is in the title only
     * @var array<string, string>
     */
    public static array $VariantAttributes = array(
        "цвят" => "color", "цвета" => "color", "color" => "color", "colour" => "color",
        "размер" => "size", "size" => "size", "номер" => "size",
        "материя" => "material", "материал" => "material", "material" => "material",
        "десен" => "pattern", "шарка" => "pattern", "pattern" => "pattern",
    );

    protected string $name;
    protected string $title = "";
    //the products of a made feed (null: all on sale)
    protected ?array $only = null;

    /**
     * @param string $name one of CHANNELS, or the name of a made feed (ProductFeedsBean)
     * @throws Exception an unknown feed
     */
    public function __construct(string $name)
    {
        $this->name = $name;
        if (in_array($name, ProductFeed::CHANNELS, true)) return;

        if (!ProductFeed::ValidName($name)) throw new Exception("Unknown feed");
        $row = (new ProductFeedsBean())->getResult("feed_name", $name, "title", "filter", "products");
        if (!is_array($row)) throw new Exception("Unknown feed");
        $this->title = trim((string)$row["title"]);
        $ids = ProductFeedsBean::ProductIDs($row);
        $this->only = (count($ids) > 0) ? $ids : ProductsListQuery::ProductIDs(ProductFeedsBean::FilterValues($row));
    }

    /**
     * A name a feed can have: NAME_PATTERN (lower case letters, digits, '-')
     */
    public static function ValidName(string $name) : bool
    {
        return (bool)preg_match("/^" . ProductFeed::NAME_PATTERN . "$/", $name);
    }

    /**
     * The address of the feed '$name'
     */
    public static function FeedURL(string $name) : string
    {
        return (new URL(Spark::Get(Config::LOCAL) . "/feeds/" . $name . ".xml"))->fullURL()->toString();
    }

    /**
     * The products the feed can have (null: all on sale) - those on sale of them are in it
     */
    public function productIDs() : ?array
    {
        return $this->only;
    }

    /**
     * The count of the products in the feed (on sale)
     * @throws Exception
     */
    public function count() : int
    {
        if (is_array($this->only) && count($this->only) < 1) return 0;
        $query = (new SellableProducts())->query("prodID");
        $query->stmt->where()->expression("visible = 1 AND sell_price > 0");
        if (is_array($this->only)) {
            $query->stmt->where()->expression("prodID IN (" . implode(",", array_map("intval", $this->only)) . ")");
        }
        $query->stmt->group_by = " prodID ";
        return $query->count();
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
        $xml->writeElement("title", ($this->title !== "") ? $this->title : $siteTitle);
        $xml->writeElement("link", (new URL(Spark::Get(Config::LOCAL) . "/"))->fullURL()->toString());
        $xml->writeElement("description", $siteTitle);

        $last = 0;
        do {
            $rows = $this->products($last, 500);
            $photos = $this->photos(array_keys($rows));
            $variants = $this->variants(array_keys($rows));
            foreach ($rows as $id => $row) {
                if (isset($variants[$id])) {
                    foreach ($variants[$id]["combinations"] as $combination) {
                        $this->writeItem($xml, $row, $photos[$id] ?? array(), $currency, $siteTitle, $combination, $variants[$id]);
                    }
                }
                else {
                    $this->writeItem($xml, $row, $photos[$id] ?? array(), $currency, $siteTitle);
                }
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
        if (is_array($this->only)) {
            if (count($this->only) < 1) return array();
            $query->stmt->where()->expression("prodID IN (" . implode(",", array_map("intval", $this->only)) . ")");
        }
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

    /**
     * The products of '$ids' with combinations: prodID => array("combinations" => the combinations (Load), "addons"
     * => option name => value => the amount it adds, "photos" => option name => value => the first pvpID)
     * @throws Exception
     */
    protected function variants(array $ids) : array
    {
        if (count($ids) < 1) return array();
        $in = implode(",", array_map("intval", $ids));

        //which have combinations - one query for the part (most products have none)
        $with = array();
        $query = (new ProductCombinationsBean())->query("prodID");
        $query->stmt->where()->expression("prodID IN ($in)");
        $query->stmt->group_by = " prodID ";
        $query->exec();
        while ($row = $query->next()) $with[] = (int)$row["prodID"];
        $query->free();
        if (count($with) < 1) return array();
        $in = implode(",", $with);

        $result = array();
        foreach ($with as $prodID) {
            $combinations = ProductCombinations::Load($prodID);
            if (count($combinations) > 0) $result[$prodID] = array("combinations" => $combinations, "addons" => array(), "photos" => array());
        }
        if (count($result) < 1) return $result;

        //the amounts the values add, the first photo of each value
        $select = SQLSelect::Table("product_variants pv JOIN variant_options vo ON vo.voID = pv.voID");
        $select->columns("pv.pvID", "pv.prodID", "pv.variant_price", "vo.option_name", "vo.option_value");
        $select->alias("(SELECT pvp.pvpID FROM product_variant_photos pvp WHERE pvp.pvID = pv.pvID ORDER BY pvp.position ASC LIMIT 1)", "photo");
        $select->where()->expression("pv.prodID IN ($in)");
        $query = new SelectQuery($select, "pvID");
        $query->exec();
        while ($row = $query->next()) {
            $prodID = (int)$row["prodID"];
            if (!isset($result[$prodID])) continue;
            $name = (string)$row["option_name"];
            $value = (string)$row["option_value"];
            $result[$prodID]["addons"][$name][$value] = (float)$row["variant_price"];
            if (!is_null($row["photo"])) $result[$prodID]["photos"][$name][$value] = (int)$row["photo"];
        }
        $query->free();
        return $result;
    }

    /**
     * An item of the feed: the product, or one combination of its values ('$combination' of ProductCombinations::Load,
     * '$variants' of variants())
     */
    protected function writeItem(XMLWriter $xml, array $row, array $photos, string $currency, string $siteTitle, ?array $combination = null, array $variants = array()) : void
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
        $stock = (int)$row["stock_amount"];
        $title = $name;
        $itemID = (string)$id;
        //the photos: StorageItem of the product photos, the photo of a value first
        $images = array();
        foreach ($photos as $ppID) $images[] = new StorageItem($ppID, ProductPhotosBean::class);
        $attributes = array();

        if (is_array($combination)) {
            $itemID = $id . "-" . $combination["key"];
            $title = $name . " - " . implode(", ", $combination["values"]);
            $stock = (int)$combination["stock"];
            $addon = 0.0;
            $first = null;
            foreach ($combination["values"] as $option => $value) {
                $addon += (float)($variants["addons"][$option][$value] ?? 0);
                $url->add(new URLParameter("o_" . str_replace(" ", "_", (string)$option), (string)$value));
                if (is_null($first) && isset($variants["photos"][$option][$value])) {
                    $first = new StorageItem($variants["photos"][$option][$value], ProductVariantPhotosBean::class);
                }
                $field = ProductFeed::$VariantAttributes[mb_strtolower(trim((string)$option))] ?? "";
                if ($field !== "" && !isset($attributes[$field])) $attributes[$field] = mb_substr((string)$value, 0, 100);
            }
            if ($first instanceof StorageItem) array_unshift($images, $first);
            if ($price > 0) $price += $addon;
            $sellPrice += $addon;
        }

        $xml->startElement("item");
        $this->g($xml, "id", $itemID);
        if (is_array($combination)) $this->g($xml, "item_group_id", (string)$id);
        $xml->writeElement("title", mb_substr($title, 0, 150));
        $xml->writeElement("description", mb_substr($description, 0, 5000));
        $xml->writeElement("link", $url->fullURL()->toString());
        foreach (array_slice($images, 0, 11) as $index => $image) {
            $href = $image->hrefImage(StoreImageSize::Zoom->value)->fullURL()->toString();
            $this->g($xml, ($index === 0) ? "image_link" : "additional_image_link", $href);
        }
        $this->g($xml, "availability", ($stock > 0) ? "in_stock" : "out_of_stock");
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
        foreach ($attributes as $field => $value) $this->g($xml, $field, $value);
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
