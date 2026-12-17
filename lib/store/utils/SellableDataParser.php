<?php
include_once("store/utils/PriceInfo.php");
include_once("store/utils/VariantItem.php");
include_once("store/utils/SellableItem.php");
include_once("store/utils/SellableDataParser.php");

include_once("store/beans/ProductCategoriesBean.php");
include_once("store/beans/ProductPhotosBean.php");
include_once("store/beans/ProductVariantsBean.php");
include_once("store/utils/ProductCombinations.php");
include_once("store/beans/SellableProducts.php");
include_once("objects/data/LinkedData.php");
include_once("store/utils/cart/DeliveryPolicy.php");

class SellableDataParser
{
    protected $product_photos = null;
    protected $product_variants = null;
    protected $product_categories = null;

    public function __construct()
    {
        //$this->product_color_photos = new ProductColorPhotosBean();
        $this->product_photos = new ProductPhotosBean();
        $this->product_variants = new ProductVariantsBean();
        $this->product_categories = new ProductCategoriesBean();
    }

    /**
     * Populate sellable item properties using data from db result record
     * @param SellableItem $item
     * @param RawResult $result
     * @throws Exception
     */
    public function parse(SellableItem $item, RawResult $result) : void
    {

        $item->setProductID($result->get("prodID"));

        $catID = $result->get("catID");
        $item->setCategoryID($catID);

        //$category_result = $this->product_categories->getByID($catID, "category_name");
        $item->setCategoryName($result->get("category_name"));

        $parent_categories = $this->product_categories->getParentNodes($catID, array("category_name"));
        $categories = array();
        foreach ($parent_categories as $idx=>$category_result) {
            $categories[] = $category_result["category_name"];
        }

        $item->setCategoryPath($categories);

        if ($result->isSet("product_name")) {
            $item->setTitle($result->get("product_name"));
        }

        if ($result->isSet("brand_name")) {
            $item->setBrandName($result->get("brand_name"));
        }

        if ($result->isSet("model")) {
            $item->setModel($result->get("model"));
        }

        if ($result->isSet("class_name")) {
            $item->setClassName($result->get("class_name"));
        }

        if ($result->isSet("product_description")) {
            $item->setDescription($result->get("product_description"));
        }

        if ($result->isSet("seo_title")) {
            $item->setSeoTitle((string)$result->get("seo_title"));
        }
        if ($result->isSet("seo_description")) {
            $item->setSeoDescription($result->get("seo_description"));
        }

        if ($result->isSet("keywords")) {
            $item->setKeywords($result->get("keywords"));
        }

        if ($result->isSet("stock_amount")) {
            $item->setStockAmount($result->get("stock_amount"));
        }

        if ($result->isSet("product_attributes")) {
            $attributes_text = $result->get("product_attributes");
            $pairs = explode("|", $attributes_text);
            foreach ($pairs as $pair) {
                if ($pair) {
                    list($name, $value) = explode(":", $pair);
                    $name = trim($name);
                    $value = trim($value);
                    $item->setAttribute($name, $value);
                }
            }
        }

        if ($result->isSet("product_variants")) {
            //the amounts and the photos of the values: one query each for the product (not one a value)
            $addons = array();
            $photos = array();
            $prodID = $item->getProductID();
            if (trim((string)$result->get("product_variants")) !== "") {
                $query = $this->product_variants->queryProduct($prodID);
                $query->exec();
                while ($row = $query->nextResult()) {
                    $price = (float)$row->get("variant_price");
                    if ($price != 0.0) $addons[$row->get("option_name") . "\0" . $row->get("option_value")] = $price;
                }
                $query->free();
                $query = $this->product_variants->queryPhotos($prodID);
                $query->exec();
                while ($row = $query->nextResult()) {
                    $photos[$row->get("option_name") . "\0" . $row->get("option_value")][] = (int)$row->get("pvpID");
                }
                $query->free();
            }

            $variants_text = (string)$result->get("product_variants");
            $pairs = ($variants_text !== "") ? explode("|", $variants_text) : array();
            foreach ($pairs as $pair) {
                if (!str_contains($pair, ":")) continue;
                list($name, $value) = explode(":", $pair, 2);
                $name = trim($name);
                $value = trim($value);
                $vitem = null;
                if ($item->haveVariant($name)) {
                    $vitem = $item->getVariant($name);
                }
                else {
                    $vitem = new VariantItem($name);
                }
                $vitem->addParameter($value);
                $key = $name . "\0" . $value;
                if (isset($addons[$key])) $vitem->setPriceAddon($value, $addons[$key]);
                foreach ($photos[$key] ?? array() as $pvpID) {
                    $si = new StorageItem();
                    $si->className = "ProductVariantPhotosBean";
                    $si->id = $pvpID;
                    $si->setType(StorageItem::TYPE_IMAGE);
                    $vitem->addGalleryItem($value, $si);
                }
                $item->setVariant($vitem);
            }
            //the stock per combination (a product with them)
            if ($item->variantsCount() > 0) {
                $item->setCombinations(ProductCombinations::Load($prodID));
            }
        }

        //sell price from productssql is set already to the promo price
        $priceInfo = new PriceInfo((float)$result->get("sell_price"), (float)$result->get("price"),  (int)$result->get("discount_percent"));
        $item->setPriceInfo($priceInfo);

        //attach default photo as single color gallery
        $qry = $this->product_photos->query("ppID");
        $qry->stmt->where()->match("prodID", $item->getProductID());
        $qry->stmt->order("position", OrderDirection::ASC);
        $qry->exec();

        $main_photo = null;
        while ($row = $qry->next()) {

            $sitem = new StorageItem($row["ppID"], get_class($this->product_photos));
            $item->addGalleryItem($sitem);

            if (is_null($main_photo)) {
                $main_photo = $sitem;
            }
        }
        if ($main_photo instanceof StorageItem) {
            $item->setMainPhoto($main_photo);
        }

    }

    public function linkedData(SellableItem $item, ?URL $productURL=null) : LinkedData
    {

        $product = new LinkedData("Product");
        $product->set("sku", $item->getProductID());
        $product->set("name", $item->getTitle());
        $description = $item->getDescription();
        $seoDescription = $item->getSeoDescription();
        if ($seoDescription) $description = $seoDescription;
        $product->set("description", Spark::PlainText((string)$description));

        if (!is_null($productURL)) {
            $product->set("url", $productURL->fullURL());
        }
        $product->set("category", $item->getCategoryName());

        if ($item->getBrandName()) {
            $brand = new LinkedData("Brand");
            $brand->set("name", $item->getBrandName());
            $product->set("brand", $brand->toArray());
        }

        $photos = $item->galleryItems();
        $urls = array();
        foreach ($photos as $si) {
            if ($si instanceof StorageItem) {
                //the slug name of the gallery photos - one address per photo
                $photo = clone $si;
                $photo->setName($item->getTitle());
                $urls[] = $photo->hrefFull()->fullURL()->toString();
            }
        }
        $product->set("image", $urls);

        $offer = new LinkedData("Offer");
        $availability = "https://schema.org/OutOfStock";
        if ($item->getStockAmount()>0) {
            $availability = "https://schema.org/InStock";
        }
        $offer->set("availability", $availability);
        $offer->set("itemCondition", "https://schema.org/NewCondition");
        if (!is_null($productURL)) {
            $offer->set("url", $productURL->fullURL());
        }

        $offer->set("price", sprintf("%0.2f", $item->getPriceInfo()->getSellPrice()));
        $offer->set("priceCurrency", Spark::Get(StoreConfig::DEFAULT_CURRENCY));

        $priceValidUntil = date("Y-m-d", strtotime("+1 year"));
        $offer->set("priceValidUntil", $priceValidUntil);

        //the delivery and return terms (DeliveryPolicy - the admin delivery settings)
        $offer->set("hasMerchantReturnPolicy", DeliveryPolicy::ReturnPolicy());
        $shipping = DeliveryPolicy::ShippingDetails(Spark::Get(StoreConfig::DEFAULT_CURRENCY));
        if (count($shipping) > 0) $offer->set("shippingDetails", $shipping);

        $product->set("offers", $offer->toArray());

        return $product;
    }

}